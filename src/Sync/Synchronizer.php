<?php
/**
 * Synchronisation des adhérents depuis HelloAsso, sans WordPress.
 *
 * Deux chemins :
 *   - syncAll() : relit tous les formulaires d'adhésion retenus (bouton
 *     « Synchroniser maintenant » et tâche planifiée deux fois par jour) ;
 *   - handleNotification() : HelloAsso prévient d'une commande ou d'un paiement.
 *     Le contenu de la notification n'est JAMAIS cru sur parole (les notifications
 *     envoyées aux associations ne sont pas signées) : on n'en garde que les numéros
 *     d'articles, et on relit chacun d'eux par l'API avec nos propres identifiants.
 */

namespace KafeStudio\HelloAsso\Sync;

use KafeStudio\HelloAsso\Api\ApiException;
use KafeStudio\HelloAsso\Api\HelloAssoClient;
use KafeStudio\HelloAsso\Domain\ItemMapper;

defined( 'ABSPATH' ) || exit;

final class Synchronizer {

	/** Au-delà, une notification est tronquée (une commande d'adhésion en compte rarement plus de 10). */
	public const MAX_ITEMS_PER_NOTIFICATION = 25;

	/**
	 * @param array<string,array> $forms Règles par formulaire (clé : slug), voir FormRules.
	 */
	public function __construct(
		private HelloAssoClient $client,
		private MemberStore $store,
		private array $forms,
		private \DateTimeZone $tz
	) {
	}

	/** @return array<string,array> Règles à jour (à enregistrer par l'appelant). */
	public function forms(): array {
		return $this->forms;
	}

	private function org(): string {
		return $this->client->config()->organizationSlug;
	}

	// ------------------------------------------------------------------ formulaires

	/**
	 * Relit la liste des formulaires d'adhésion et leur validité. Les réglages déjà
	 * faits (formulaire retenu ou non, règle de validité) sont gardés ; un nouveau
	 * formulaire est retenu d'office.
	 *
	 * @return array<string,array>
	 */
	public function discoverForms(): array {
		$found = [];
		foreach ( $this->client->forms( $this->org(), [ 'Membership' ] ) as $form ) {
			$slug = (string) ( $form['formSlug'] ?? '' );
			// HelloAsso filtre déjà par type ; une boutique ou le « Checkout » glissé dans la liste reste écarté.
			if ( '' === $slug || 'Membership' !== ( $form['formType'] ?? 'Membership' ) ) {
				continue;
			}
			$previous = $this->forms[ $slug ] ?? [];
			$public   = [];
			try {
				$public = $this->client->formPublic( $this->org(), 'Membership', $slug );
			} catch ( ApiException $e ) {
				if ( $e->isTemporary() ) {
					throw $e;
				}
			}
			$found[ $slug ] = FormRules::merge(
				$previous,
				[
					'slug'          => $slug,
					'type'          => 'Membership',
					'title'         => (string) ( $form['title'] ?? $public['title'] ?? $slug ),
					'url'           => (string) ( $form['url'] ?? $public['url'] ?? '' ),
					'state'         => (string) ( $form['state'] ?? '' ),
					'validity_type' => (string) ( $public['validityType'] ?? $form['validityType'] ?? '' ),
					'start'         => (string) ( $public['startDate'] ?? $form['startDate'] ?? '' ),
					'end'           => (string) ( $public['endDate'] ?? $form['endDate'] ?? '' ),
				]
			);
		}
		// Un formulaire supprimé chez HelloAsso reste listé (ses adhérents aussi), marqué disparu.
		foreach ( $this->forms as $slug => $rule ) {
			if ( ! isset( $found[ $slug ] ) ) {
				$found[ $slug ] = [ 'missing' => true ] + $rule;
			}
		}
		$this->forms = $found;
		return $found;
	}

	// ------------------------------------------------------------------ synchronisation complète

	/**
	 * @return array{forms:int,items:int,created:int,updated:int,unchanged:int,skipped:int}
	 * @throws ApiException
	 */
	public function syncAll(): array {
		$report = [ 'forms' => 0, 'items' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0 ];
		$this->discoverForms();
		foreach ( $this->forms as $slug => $rule ) {
			if ( empty( $rule['enabled'] ) || ! empty( $rule['missing'] ) ) {
				continue;
			}
			$report['forms']++;
			foreach ( $this->client->formItems( $this->org(), 'Membership', (string) $slug ) as $item ) {
				$this->saveItem( $item, $rule, $report );
			}
		}
		return $report;
	}

	private function saveItem( array $item, array $rule, array &$report ): void {
		$membership = ItemMapper::map( $item, $rule, $this->tz );
		if ( null === $membership ) {
			$report['skipped']++;
			return;
		}
		$report['items']++;
		$result = $this->store->saveMembership( $membership );
		$report[ $result['status'] ] = ( $report[ $result['status'] ] ?? 0 ) + 1;
	}

	// ------------------------------------------------------------------ notifications

	/**
	 * @param array $payload Corps JSON reçu de HelloAsso ({ eventType, data }).
	 * @return array{result:string,items:int} result : done, ignored:<raison>.
	 * @throws ApiException Panne passagère : répondre en erreur pour que HelloAsso renvoie.
	 */
	public function handleNotification( array $payload ): array {
		$event = (string) ( $payload['eventType'] ?? '' );
		$data  = is_array( $payload['data'] ?? null ) ? $payload['data'] : [];
		if ( 'Order' === $event ) {
			$order = $data;
		} elseif ( 'Payment' === $event ) {
			$order = is_array( $data['order'] ?? null ) ? $data['order'] : [];
		} else {
			return [ 'result' => 'ignored:event', 'items' => 0 ];
		}

		if ( ( $order['organizationSlug'] ?? '' ) !== $this->org() ) {
			return [ 'result' => 'ignored:organization', 'items' => 0 ];
		}
		if ( ( $order['formType'] ?? '' ) !== 'Membership' ) {
			return [ 'result' => 'ignored:form_type', 'items' => 0 ];
		}

		$slug = (string) ( $order['formSlug'] ?? '' );
		if ( '' === $slug ) {
			return [ 'result' => 'ignored:form', 'items' => 0 ];
		}
		if ( ! isset( $this->forms[ $slug ] ) ) {
			$this->discoverForms(); // Formulaire créé depuis la dernière synchronisation.
		}
		$rule = $this->forms[ $slug ] ?? null;
		if ( ! $rule || empty( $rule['enabled'] ) ) {
			return [ 'result' => 'ignored:form', 'items' => 0 ];
		}

		$ids = [];
		foreach ( (array) ( $data['items'] ?? [] ) as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) && is_numeric( $item['id'] ) ) {
				$ids[ (int) $item['id'] ] = true;
			}
		}
		$ids    = array_slice( array_keys( $ids ), 0, self::MAX_ITEMS_PER_NOTIFICATION );
		$report = [ 'items' => 0, 'skipped' => 0 ];
		$count  = 0;
		foreach ( $ids as $id ) {
			try {
				$item = $this->client->item( $id );
			} catch ( ApiException $e ) {
				if ( 404 === $e->status ) {
					continue; // Numéro inventé ou article d'une autre association.
				}
				throw $e;
			}
			// L'article relu doit bien appartenir à ce formulaire de cette association.
			$itemOrder = is_array( $item['order'] ?? null ) ? $item['order'] : [];
			if ( ( $itemOrder['organizationSlug'] ?? $this->org() ) !== $this->org() || ( $itemOrder['formSlug'] ?? $slug ) !== $slug ) {
				continue;
			}
			$this->saveItem( $item, $rule, $report );
			$count++;
		}
		return [ 'result' => 'done', 'items' => $count ];
	}
}

<?php
/**
 * Liste de tous les formulaires HelloAsso de l'association (adhésions, billetteries,
 * dons, boutiques…), gardée une heure, pour les proposer dans le bloc et sur la page
 * « Afficher un formulaire ».
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Api\ApiException;

defined( 'ABSPATH' ) || exit;

final class FormsCatalog {

	private const CACHE = 'ksha_forms_catalog';

	/** @return array<string,string> HelloAsso form type => label. */
	public static function typeLabels(): array {
		return [
			'Membership'   => _x( 'Membership', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'Event'        => _x( 'Ticketing', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'Donation'     => _x( 'Donation', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'Shop'         => _x( 'Shop', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'CrowdFunding' => _x( 'Crowdfunding', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'PaymentForm'  => _x( 'Sale', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
			'Checkout'     => _x( 'Payment', 'HelloAsso form type', 'kafestudio-helloasso-adhesions' ),
		];
	}

	public static function typeLabel( string $type ): string {
		return self::typeLabels()[ $type ] ?? $type;
	}

	/**
	 * @return list<array{title:string,type:string,url:string,state:string}>
	 * @throws ApiException
	 */
	public static function fetch( bool $refresh = false ): array {
		$cached = get_transient( self::CACHE );
		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}
		$config = Settings::config();
		$list   = [];
		foreach ( SyncService::client()->forms( $config->organizationSlug ) as $form ) {
			$type = (string) ( $form['formType'] ?? '' );
			if ( 'Checkout' === $type || empty( $form['url'] ) ) {
				continue; // Les paiements « checkout » ne s'intègrent pas en widget.
			}
			$list[] = [
				'title' => (string) ( $form['title'] ?? $form['formSlug'] ?? '' ),
				'type'  => $type,
				'url'   => (string) $form['url'],
				'state' => (string) ( $form['state'] ?? '' ),
			];
		}
		set_transient( self::CACHE, $list, HOUR_IN_SECONDS );
		return $list;
	}

	/** Formulaires déjà en cache (jamais d'appel à HelloAsso au chargement de l'éditeur). */
	public static function cachedChoices(): array {
		$cached = get_transient( self::CACHE );
		$out    = [];
		foreach ( is_array( $cached ) ? $cached : [] as $form ) {
			if ( in_array( $form['state'], [ 'Public', 'Private' ], true ) ) {
				$out[] = [ 'label' => $form['title'] . ' (' . self::typeLabel( (string) $form['type'] ) . ')', 'value' => $form['url'] ];
			}
		}
		return $out;
	}

	public static function forget(): void {
		delete_transient( self::CACHE );
	}
}

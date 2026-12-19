<?php
/**
 * Adresse qui reçoit les notifications de HelloAsso :
 *   POST /wp-json/ksha/v1/helloasso/{clé secrète}
 *
 * HelloAsso ne signe pas les notifications envoyées aux associations (la signature
 * est réservée aux partenaires). D'où deux protections :
 *   - une clé secrète de 32 caractères dans l'adresse : sans elle, rien n'est traité ;
 *   - le contenu n'est jamais enregistré tel quel : chaque adhésion est relue par
 *     l'API HelloAsso avec les identifiants de l'association (Sync\Synchronizer).
 */

namespace KafeStudio\HelloAsso\Wp;

defined( 'ABSPATH' ) || exit;

final class NotificationEndpoint {

	/** Taille maximale acceptée : une notification de commande fait quelques Ko. */
	private const MAX_BODY = 262144;

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	public function routes(): void {
		register_rest_route(
			'ksha/v1',
			'/helloasso/(?P<key>[a-zA-Z0-9]{32})',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'receive' ],
				// Route publique voulue : l'appelant est HelloAsso, pas un utilisateur connecté.
				// Contrôle d'accès : la clé secrète aléatoire de 32 caractères de l'adresse
				// (comparée en temps constant) ; sans elle, la requête est refusée (401/403).
				// Et le contenu n'est jamais cru : chaque adhésion est relue auprès de l'API
				// HelloAsso avant tout enregistrement (SyncService::notify). Voir le readme,
				// section « External services ».
				'permission_callback' => [ $this, 'checkKey' ],
			]
		);
	}

	public function checkKey( \WP_REST_Request $request ): bool {
		return hash_equals( Settings::notifyKey(), (string) $request->get_param( 'key' ) );
	}

	public function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY ) {
			return new \WP_REST_Response( [ 'ok' => false ], 413 );
		}
		$payload = json_decode( $body, true );
		if ( ! is_array( $payload ) ) {
			return new \WP_REST_Response( [ 'ok' => false ], 400 );
		}
		$code = SyncService::notify( $payload );
		return new \WP_REST_Response( [ 'ok' => 200 === $code ], $code );
	}
}

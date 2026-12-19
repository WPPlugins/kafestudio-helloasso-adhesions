<?php
/**
 * Jeton HelloAsso gardé (chiffré) dans une option WordPress, pour le réutiliser
 * d'une requête à l'autre : l'API d'authentification est limitée à 50 appels par heure.
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Api\TokenStore;

defined( 'ABSPATH' ) || exit;

final class OptionTokenStore implements TokenStore {

	private const OPTION = 'ksha_token';

	public function get(): ?array {
		$data = json_decode( Crypto::decrypt( (string) get_option( self::OPTION, '' ) ), true );
		return is_array( $data ) && isset( $data['access'], $data['refresh'], $data['expires'], $data['refresh_expires'] ) ? $data + [ 'owner' => '' ] : null;
	}

	public function save( array $token ): void {
		update_option( self::OPTION, Crypto::encrypt( (string) wp_json_encode( $token ) ), false );
	}

	public function clear(): void {
		delete_option( self::OPTION );
	}
}

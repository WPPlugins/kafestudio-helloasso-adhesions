<?php
/**
 * Chiffrement des secrets stockés en base (secret client HelloAsso, jetons).
 *
 * Clé dérivée des clés secrètes de WordPress (wp-config.php) : une copie de la base
 * seule ne suffit pas à lire les secrets. libsodium est toujours disponible (PHP 7.2+
 * ou la bibliothèque sodium_compat livrée avec WordPress).
 */

namespace KafeStudio\HelloAsso\Wp;

defined( 'ABSPATH' ) || exit;

final class Crypto {

	private const PREFIX = 'ksha1:';

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function decrypt( string $stored ): string {
		if ( '' === $stored || 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);
		// Clés de WordPress changées depuis l'enregistrement : le secret est à ressaisir.
		return false === $plain ? '' : $plain;
	}

	private static function key(): string {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|ksha-helloasso', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}

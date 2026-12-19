<?php
/**
 * Erreur renvoyée par HelloAsso (ou réseau), avec un message compréhensible.
 */

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

final class ApiException extends \RuntimeException {

	public function __construct( string $message, public int $status = 0, public string $detail = '' ) {
		parent::__construct( $message, $status );
	}

	public static function network( string $detail ): self {
		return new self( __( 'Could not reach HelloAsso.', 'kafestudio-helloasso-adhesions' ), 0, $detail );
	}

	public static function fromResponse( HttpResponse $response, string $context ): self {
		$json   = $response->json() ?? [];
		$detail = (string) ( $json['error_description'] ?? $json['message'] ?? $json['error'] ?? '' );
		if ( '' === $detail && isset( $json['errors'][0]['message'] ) ) {
			$detail = (string) $json['errors'][0]['message'];
		}
		if ( '' === $detail ) {
			$detail = substr( self::plain( $response->body ), 0, 200 );
		}
		/* translators: 1: what failed (e.g. "HelloAsso connection refused"), 2: reason of the error */
		return new self( sprintf( __( '%1$s: %2$s', 'kafestudio-helloasso-adhesions' ), $context, self::explain( $response->status ) ), $response->status, $detail );
	}

	/** Une panne passagère : HelloAsso réessaiera (notification) ou la prochaine synchronisation. */
	public function isTemporary(): bool {
		return 0 === $this->status || 429 === $this->status || $this->status >= 500;
	}

	public static function explain( int $status ): string {
		if ( 400 === $status || 401 === $status ) {
			return __( 'credentials rejected', 'kafestudio-helloasso-adhesions' );
		}
		if ( 403 === $status ) {
			return __( 'access to this organization is not allowed', 'kafestudio-helloasso-adhesions' );
		}
		if ( 404 === $status ) {
			return __( 'not found', 'kafestudio-helloasso-adhesions' );
		}
		if ( 429 === $status ) {
			return __( 'too many requests, HelloAsso asks you to wait', 'kafestudio-helloasso-adhesions' );
		}
		if ( $status >= 500 ) {
			return __( 'HelloAsso is temporarily unavailable', 'kafestudio-helloasso-adhesions' );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'unexpected response (HTTP %d)', 'kafestudio-helloasso-adhesions' ), $status );
	}

	/** Texte d'erreur sans balises (page HTML d'un proxy, par exemple). */
	private static function plain( string $text ): string {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) ?? '' );
	}
}

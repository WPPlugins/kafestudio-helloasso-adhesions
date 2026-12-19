<?php
/**
 * Accès à l'API HelloAsso : identifiants de l'association et environnement.
 */

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

final class Config {

	public const PRODUCTION = 'production';
	public const SANDBOX    = 'sandbox';

	private const HOSTS = [
		self::PRODUCTION => 'https://api.helloasso.com',
		self::SANDBOX    => 'https://api.helloasso-sandbox.com',
	];

	public function __construct(
		public string $clientId,
		public string $clientSecret,
		public string $organizationSlug = '',
		public string $environment = self::PRODUCTION
	) {
		$this->clientId         = trim( $clientId );
		$this->clientSecret     = trim( $clientSecret );
		$this->organizationSlug = self::cleanSlug( $organizationSlug );
		if ( ! isset( self::HOSTS[ $this->environment ] ) ) {
			$this->environment = self::PRODUCTION;
		}
	}

	public function host(): string {
		return self::HOSTS[ $this->environment ];
	}

	public function apiBase(): string {
		return $this->host() . '/v5';
	}

	public function tokenUrl(): string {
		return $this->host() . '/oauth2/token';
	}

	public function hasCredentials(): bool {
		return '' !== $this->clientId && '' !== $this->clientSecret;
	}

	/**
	 * Empreinte des identifiants : un jeton obtenu avec d'autres identifiants ou sur
	 * un autre environnement n'est jamais réutilisé.
	 */
	public function fingerprint(): string {
		return substr( hash( 'sha256', $this->host() . '|' . $this->clientId . '|' . $this->clientSecret ), 0, 16 );
	}

	/**
	 * Accepte le « slug » seul ou une adresse HelloAsso complète
	 * (https://www.helloasso.com/associations/mon-asso/adhesions/…).
	 */
	public static function cleanSlug( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '~/associations/([a-z0-9-]+)~i', $value, $m ) ) {
			$value = $m[1];
		}
		$value = strtolower( $value );
		return preg_match( '/^[a-z0-9][a-z0-9-]*$/', $value ) ? $value : '';
	}
}

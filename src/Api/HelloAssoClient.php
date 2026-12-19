<?php
/**
 * Client de l'API HelloAsso v5 (OAuth2 « client credentials »), sans WordPress.
 *
 * Documentation : https://dev.helloasso.com — base https://api.helloasso.com/v5,
 * bac à sable https://api.helloasso-sandbox.com/v5.
 *
 * Jetons : le jeton d'accès vit 30 minutes, le jeton de renouvellement 30 jours, et
 * chaque renouvellement en donne un nouveau (l'ancien est révoqué). L'API
 * d'authentification est limitée à 10 appels / 10 s, 20 / 10 min et 50 / heure :
 * on garde donc le jeton (TokenStore) et on ne redemande des identifiants qu'en
 * dernier recours.
 */

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

final class HelloAssoClient {

	/** Marge avant expiration : un jeton qui expire dans moins d'une minute est renouvelé. */
	private const MARGIN = 60;

	/** Garde-fou contre une pagination qui ne finirait pas. */
	private const MAX_PAGES = 500;

	/** @var callable():int */
	private $clock;

	public function __construct(
		private Config $config,
		private HttpClient $http,
		private TokenStore $tokens,
		?callable $clock = null
	) {
		$this->clock = $clock ?? 'time';
	}

	public function config(): Config {
		return $this->config;
	}

	// ------------------------------------------------------------------ jetons

	public function accessToken(): string {
		$now   = ( $this->clock )();
		$owner = $this->config->fingerprint();
		$token = $this->tokens->get();
		if ( $token && ( $token['owner'] ?? '' ) !== $owner ) {
			$token = null; // Identifiants ou environnement changés depuis.
		}
		if ( $token && $token['expires'] - self::MARGIN > $now ) {
			return $token['access'];
		}
		if ( $token && '' !== $token['refresh'] && $token['refresh_expires'] - self::MARGIN > $now ) {
			try {
				return $this->requestToken( [ 'grant_type' => 'refresh_token', 'refresh_token' => $token['refresh'] ] );
			} catch ( ApiException $e ) {
				if ( $e->isTemporary() ) {
					throw $e;
				}
				// Jeton de renouvellement révoqué : on repart des identifiants.
			}
		}
		return $this->requestToken(
			[
				'grant_type'    => 'client_credentials',
				'client_id'     => $this->config->clientId,
				'client_secret' => $this->config->clientSecret,
			]
		);
	}

	/** @param array<string,string> $form */
	private function requestToken( array $form ): string {
		if ( ! $this->config->hasCredentials() ) {
			throw new ApiException( __( 'HelloAsso credentials are missing.', 'kafestudio-helloasso-adhesions' ), 401 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
		}
		$response = $this->http->send(
			'POST',
			$this->config->tokenUrl(),
			[
				'Content-Type' => 'application/x-www-form-urlencoded',
				'Accept'       => 'application/json',
			],
			http_build_query( $form, '', '&', PHP_QUERY_RFC1738 )
		);
		$json = $response->json();
		if ( 200 !== $response->status || ! is_array( $json ) || empty( $json['access_token'] ) ) {
			$this->tokens->clear();
			throw ApiException::fromResponse( $response, __( 'HelloAsso connection refused', 'kafestudio-helloasso-adhesions' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
		}
		$now = ( $this->clock )();
		$this->tokens->save(
			[
				'access'          => (string) $json['access_token'],
				'refresh'         => (string) ( $json['refresh_token'] ?? '' ),
				'expires'         => $now + max( 60, (int) ( $json['expires_in'] ?? 1800 ) ),
				// Valable 30 jours selon la documentation ; un peu moins par prudence.
				'refresh_expires' => $now + 29 * 86400,
				'owner'           => $this->config->fingerprint(),
			]
		);
		return (string) $json['access_token'];
	}

	// ------------------------------------------------------------------ appels

	/**
	 * @param array<string,scalar|list<scalar>> $query Les listes sont répétées (tierTypes=A&tierTypes=B).
	 */
	public function get( string $path, array $query = [] ): array {
		$url = $this->config->apiBase() . $path . self::query( $query );
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$response = $this->http->send(
				'GET',
				$url,
				[
					'Authorization' => 'Bearer ' . $this->accessToken(),
					'Accept'        => 'application/json',
				]
			);
			if ( 401 === $response->status && 0 === $attempt ) {
				$this->tokens->clear(); // Jeton révoqué côté HelloAsso : un nouveau, une seule fois.
				continue;
			}
			if ( $response->status < 200 || $response->status >= 300 ) {
				throw ApiException::fromResponse( $response, 'HelloAsso' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
			}
			$json = $response->json();
			if ( null === $json ) {
				throw new ApiException( __( 'HelloAsso: unreadable response.', 'kafestudio-helloasso-adhesions' ), $response->status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
			}
			return $json;
		}
		throw new ApiException( __( 'HelloAsso: credentials rejected.', 'kafestudio-helloasso-adhesions' ), 401 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
	}

	/** @param array<string,scalar|list<scalar>> $query */
	public static function query( array $query ): string {
		$parts = [];
		foreach ( $query as $key => $value ) {
			foreach ( (array) $value as $v ) {
				if ( is_bool( $v ) ) {
					$v = $v ? 'true' : 'false';
				}
				if ( null === $v || '' === $v ) {
					continue;
				}
				$parts[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $v );
			}
		}
		return $parts ? '?' . implode( '&', $parts ) : '';
	}

	/**
	 * Parcourt une liste paginée par « continuationToken » jusqu'à la dernière page.
	 *
	 * @param array<string,scalar|list<scalar>> $query
	 * @return \Generator<int,array>
	 */
	public function paginate( string $path, array $query = [] ): \Generator {
		$query['pageSize'] = $query['pageSize'] ?? 100;
		$token             = '';
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$json = $this->get( $path, $query + ( '' !== $token ? [ 'continuationToken' => $token ] : [] ) );
			$data = is_array( $json['data'] ?? null ) ? $json['data'] : [];
			foreach ( $data as $row ) {
				if ( is_array( $row ) ) {
					yield $row;
				}
			}
			$next = (string) ( $json['pagination']['continuationToken'] ?? '' );
			if ( [] === $data || '' === $next || $next === $token ) {
				return;
			}
			$token = $next;
		}
	}

	// ------------------------------------------------------------------ points d'API utilisés

	/**
	 * Associations accessibles avec ces identifiants (pour retrouver le « slug » tout seul).
	 *
	 * @return list<array{slug:string,name:string}>
	 */
	public function myOrganizations(): array {
		$json = $this->get( '/users/me/organizations' );
		$list = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
		$out  = [];
		foreach ( $list as $org ) {
			if ( is_array( $org ) && ! empty( $org['organizationSlug'] ) ) {
				$out[] = [ 'slug' => (string) $org['organizationSlug'], 'name' => (string) ( $org['name'] ?? $org['organizationSlug'] ) ];
			}
		}
		return $out;
	}

	/**
	 * Formulaires de l'association (tous types si $types est vide).
	 *
	 * @param list<string> $types Membership, Event, Donation, Shop, CrowdFunding, PaymentForm…
	 * @return list<array>
	 */
	public function forms( string $org, array $types = [] ): array {
		$query = [ 'states' => [ 'Public', 'Private', 'Draft', 'Disabled' ] ];
		if ( $types ) {
			$query['formTypes'] = $types;
		}
		return iterator_to_array( $this->paginate( '/organizations/' . rawurlencode( $org ) . '/forms', $query ), false );
	}

	/** Détail public d'un formulaire : type de validité, dates, tarifs. */
	public function formPublic( string $org, string $type, string $slug ): array {
		return $this->get( '/organizations/' . rawurlencode( $org ) . '/forms/' . rawurlencode( $type ) . '/' . rawurlencode( $slug ) . '/public' );
	}

	/**
	 * Articles vendus dans un formulaire, avec les champs complémentaires.
	 *
	 * @return \Generator<int,array>
	 */
	public function formItems( string $org, string $type, string $slug ): \Generator {
		return $this->paginate(
			'/organizations/' . rawurlencode( $org ) . '/forms/' . rawurlencode( $type ) . '/' . rawurlencode( $slug ) . '/items',
			[ 'withDetails' => true ]
		);
	}

	public function item( int $id ): array {
		return $this->get( '/items/' . $id, [ 'withDetails' => true ] );
	}
}

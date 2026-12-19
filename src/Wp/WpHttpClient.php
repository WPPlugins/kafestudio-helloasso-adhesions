<?php
/**
 * Transport HTTP de production : API HTTP de WordPress.
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Api\ApiException;
use KafeStudio\HelloAsso\Api\HttpClient;
use KafeStudio\HelloAsso\Api\HttpResponse;

defined( 'ABSPATH' ) || exit;

final class WpHttpClient implements HttpClient {

	public function send( string $method, string $url, array $headers = [], string $body = '' ): HttpResponse {
		$response = wp_remote_request(
			$url,
			[
				'method'      => $method,
				'headers'     => $headers,
				'body'        => '' === $body ? null : $body,
				'timeout'     => 20,
				'redirection' => 0,
				'user-agent'  => 'KafeStudio-HelloAsso-Adhesions/' . KSHA_VERSION . '; WordPress',
			]
		);
		if ( is_wp_error( $response ) ) {
			throw ApiException::network( $response->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- texte brut, échappé là où il est affiché.
		}
		$out = [];
		foreach ( (array) wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$out[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return new HttpResponse( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ), $out );
	}
}

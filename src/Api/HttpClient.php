<?php
/**
 * Transport HTTP minimal, pour pouvoir tester le client HelloAsso sans réseau.
 * En production : Wp\WpHttpClient (wp_remote_request). En test : un faux client.
 */

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

interface HttpClient {

	/**
	 * @param array<string,string> $headers
	 * @throws ApiException Erreur réseau (toujours considérée comme temporaire).
	 */
	public function send( string $method, string $url, array $headers = [], string $body = '' ): HttpResponse;
}

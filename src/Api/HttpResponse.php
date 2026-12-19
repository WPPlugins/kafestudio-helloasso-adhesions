<?php

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

final class HttpResponse {

	/**
	 * @param array<string,string> $headers En-têtes, noms en minuscules.
	 */
	public function __construct(
		public int $status,
		public string $body = '',
		public array $headers = []
	) {
	}

	public function json(): ?array {
		$data = json_decode( $this->body, true );
		return is_array( $data ) ? $data : null;
	}
}

<?php
/**
 * Où ranger le jeton HelloAsso entre deux requêtes.
 *
 * HelloAsso limite fortement l'API d'authentification (50 appels par heure) : le
 * jeton d'accès (30 minutes) et le jeton de renouvellement (30 jours) doivent être
 * gardés et réutilisés, jamais redemandés à chaque appel.
 */

namespace KafeStudio\HelloAsso\Api;

defined( 'ABSPATH' ) || exit;

interface TokenStore {

	/**
	 * @return array{access:string,refresh:string,expires:int,refresh_expires:int,owner:string}|null
	 */
	public function get(): ?array;

	/**
	 * @param array{access:string,refresh:string,expires:int,refresh_expires:int,owner:string} $token
	 */
	public function save( array $token ): void;

	public function clear(): void;
}

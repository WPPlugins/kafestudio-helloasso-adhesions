<?php
/**
 * Réglages de l'extension (options WordPress).
 *
 *   ksha_settings     connexion à HelloAsso (secret chiffré) et options générales
 *   ksha_forms        règles par formulaire d'adhésion (voir Sync\FormRules)
 *   ksha_sync_status  résultat de la dernière synchronisation
 *   ksha_last_notice  dernière notification reçue de HelloAsso
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Api\Config;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION        = 'ksha_settings';
	public const FORMS         = 'ksha_forms';
	public const SYNC_STATUS   = 'ksha_sync_status';
	public const LAST_NOTICE   = 'ksha_last_notice';
	public const CONNECTION_OK = 'ksha_connection_ok';

	private const DEFAULTS = [
		'environment'   => Config::PRODUCTION,
		'client_id'     => '',
		'client_secret' => '', // Chiffré (Crypto).
		'org_slug'      => '',
		'org_name'      => '',
		'notify_key'    => '',
		'delete_data'   => false,
		'language'      => 'site', // See I18n.
	];

	public static function all(): array {
		$saved = get_option( self::OPTION, [] );
		return ( is_array( $saved ) ? $saved : [] ) + self::DEFAULTS;
	}

	/** @return mixed */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	public static function update( array $values ): void {
		update_option( self::OPTION, array_intersect_key( $values + self::all(), self::DEFAULTS ), false );
	}

	public static function secret(): string {
		return Crypto::decrypt( (string) self::get( 'client_secret' ) );
	}

	public static function config(): Config {
		$s = self::all();
		return new Config(
			(string) $s['client_id'],
			self::secret(),
			(string) $s['org_slug'],
			(string) $s['environment']
		);
	}

	public static function isConnected(): bool {
		$c = self::config();
		return $c->hasCredentials() && '' !== $c->organizationSlug;
	}

	// ------------------------------------------------------------------ formulaires

	/** @return array<string,array> */
	public static function forms(): array {
		$forms = get_option( self::FORMS, [] );
		return is_array( $forms ) ? $forms : [];
	}

	public static function saveForms( array $forms ): void {
		update_option( self::FORMS, $forms, false );
	}

	/** @return array<string,string> slug => titre, pour les listes déroulantes. */
	public static function formTitles(): array {
		$out = [];
		foreach ( self::forms() as $slug => $rule ) {
			$out[ $slug ] = (string) ( $rule['title'] ?? $slug );
		}
		return $out;
	}

	// ------------------------------------------------------------------ notifications

	/** Clé secrète de l'adresse de notification (créée au premier besoin). */
	public static function notifyKey(): string {
		$key = (string) self::get( 'notify_key' );
		if ( ! preg_match( '/^[a-zA-Z0-9]{32}$/', $key ) ) {
			$key = wp_generate_password( 32, false, false );
			self::update( [ 'notify_key' => $key ] );
		}
		return $key;
	}

	public static function notifyUrl(): string {
		return rest_url( 'ksha/v1/helloasso/' . self::notifyKey() );
	}

	public static function resetNotifyKey(): void {
		self::update( [ 'notify_key' => '' ] );
		self::notifyKey();
	}

	// ------------------------------------------------------------------ état

	/** @return array{at:int,ok:bool,report?:array,error?:string,trigger?:string}|null */
	public static function syncStatus(): ?array {
		$s = get_option( self::SYNC_STATUS );
		return is_array( $s ) ? $s : null;
	}

	/** @return array{at:int,result:string,items:int}|null */
	public static function lastNotice(): ?array {
		$s = get_option( self::LAST_NOTICE );
		return is_array( $s ) ? $s : null;
	}

	/** Dernier test de connexion réussi, pour ces identifiants-là. */
	public static function connectionTested(): bool {
		return get_option( self::CONNECTION_OK ) === self::config()->fingerprint();
	}
}

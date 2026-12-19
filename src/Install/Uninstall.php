<?php
/**
 * Désinstallation. Les adhérents ne sont effacés que si l'association l'a demandé
 * (case « Effacer les données à la désinstallation ») : supprimer l'extension par
 * erreur ne doit pas faire perdre le fichier des membres.
 */

namespace KafeStudio\HelloAsso\Install;

use KafeStudio\HelloAsso\Wp\Cron;
use KafeStudio\HelloAsso\Wp\Settings;

defined( 'ABSPATH' ) || exit;

final class Uninstall {

	public static function run(): void {
		Cron::unschedule();
		self::clearScheduledHooks();
		delete_option( 'ksha_token' );
		if ( empty( Settings::get( 'delete_data' ) ) ) {
			return;
		}
		global $wpdb;
		Schema::drop();
		// Toute autre table au préfixe de l'extension (ksha_…).
		$like = $wpdb->esc_like( $wpdb->prefix . 'ksha_' ) . '%';
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) as $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tables de l'extension.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- tables de l'extension.
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ksha\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- options de l'extension.
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'ksha\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- préférences de l'extension.
	}

	/**
	 * Tâches planifiées de l'extension (crochets ksha_…). WordPress n'a pas de fonction
	 * publique qui liste toutes les tâches : _get_cron_array() est la lecture habituelle
	 * de l'option « cron » ; chaque crochet est ensuite retiré par wp_clear_scheduled_hook().
	 */
	private static function clearScheduledHooks(): void {
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'ksha_' ) ) {
					wp_clear_scheduled_hook( (string) $hook );
				}
			}
		}
	}
}

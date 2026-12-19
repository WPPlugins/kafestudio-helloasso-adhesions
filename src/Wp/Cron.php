<?php
/**
 * Synchronisation complète deux fois par jour, en filet de sécurité derrière les
 * notifications (site injoignable pendant plus de 27 heures, notification perdue…).
 */

namespace KafeStudio\HelloAsso\Wp;

defined( 'ABSPATH' ) || exit;

final class Cron {

	public const HOOK = 'ksha_sync';

	public function register(): void {
		add_action( self::HOOK, [ $this, 'run' ] );
		// Tâche perdue (restauration de base, extension de nettoyage…) : on la remet.
		add_action( 'admin_init', [ self::class, 'schedule' ] );
	}

	public function run(): void {
		SyncService::run( 'cron' );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}

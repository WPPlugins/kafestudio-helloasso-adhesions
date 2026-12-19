<?php
/**
 * Lance la synchronisation dans WordPress : verrou, enregistrement du résultat,
 * traitement des notifications.
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Api\ApiException;
use KafeStudio\HelloAsso\Api\HelloAssoClient;
use KafeStudio\HelloAsso\Storage\MemberRepository;
use KafeStudio\HelloAsso\Sync\Synchronizer;

defined( 'ABSPATH' ) || exit;

final class SyncService {

	private const LOCK = 'ksha_sync_lock';

	public static function client(): HelloAssoClient {
		return new HelloAssoClient( Settings::config(), new WpHttpClient(), new OptionTokenStore() );
	}

	public static function synchronizer(): Synchronizer {
		return new Synchronizer( self::client(), new MemberRepository(), Settings::forms(), wp_timezone() );
	}

	/**
	 * Synchronisation complète. Un seul passage à la fois (verrou de 10 minutes).
	 *
	 * @param string $trigger manual, cron ou setup.
	 * @return array Résultat enregistré dans ksha_sync_status.
	 */
	public static function run( string $trigger = 'manual' ): array {
		if ( ! Settings::isConnected() ) {
			return self::record( false, [], __( 'The connection to HelloAsso is not set up yet.', 'kafestudio-helloasso-adhesions' ), $trigger );
		}
		if ( get_transient( self::LOCK ) ) {
			return [ 'at' => time(), 'ok' => false, 'error' => __( 'A sync is already running. Please try again in a few minutes.', 'kafestudio-helloasso-adhesions' ) ];
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged -- relecture complète des adhésions ; interdit sur certains hébergements.
		}
		$sync = self::synchronizer();
		try {
			$report = $sync->syncAll();
			Settings::saveForms( $sync->forms() );
			$result = self::record( true, $report, '', $trigger );
		} catch ( ApiException $e ) {
			// Les formulaires relus avant l'erreur sont gardés.
			if ( $sync->forms() ) {
				Settings::saveForms( $sync->forms() );
			}
			$result = self::record( false, [], $e->getMessage() . ( '' !== $e->detail ? ' (' . $e->detail . ')' : '' ), $trigger );
		} finally {
			delete_transient( self::LOCK );
		}
		do_action( 'ksha_after_sync', $result );
		return $result;
	}

	private static function record( bool $ok, array $report, string $error, string $trigger ): array {
		$status = [ 'at' => time(), 'ok' => $ok, 'report' => $report, 'error' => $error, 'trigger' => $trigger ];
		update_option( Settings::SYNC_STATUS, $status, false );
		return $status;
	}

	/**
	 * Notification de HelloAsso.
	 *
	 * @return int Code HTTP à renvoyer : 200, ou 503 pour que HelloAsso réessaie plus tard.
	 */
	public static function notify( array $payload ): int {
		if ( ! Settings::isConnected() ) {
			return 200; // Rien à faire : inutile que HelloAsso insiste.
		}
		$sync = self::synchronizer();
		try {
			$result = $sync->handleNotification( $payload );
			Settings::saveForms( $sync->forms() );
			$code = 200;
		} catch ( ApiException $e ) {
			$result = [ 'result' => 'error:' . $e->getMessage(), 'items' => 0 ];
			$code   = $e->isTemporary() ? 503 : 200;
		}
		update_option(
			Settings::LAST_NOTICE,
			[ 'at' => time(), 'result' => (string) $result['result'], 'items' => (int) $result['items'], 'event' => sanitize_key( (string) ( $payload['eventType'] ?? '' ) ) ],
			false
		);
		return $code;
	}
}

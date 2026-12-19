<?php
/**
 * Tables de l'extension.
 *
 *   ksha_members      une ligne par personne (clé : prénom + nom + e-mail), avec un
 *                     résumé recalculé à chaque synchronisation (paid_until…)
 *   ksha_memberships  une ligne par adhésion HelloAsso (clé : identifiant d'article)
 */

namespace KafeStudio\HelloAsso\Install;

use KafeStudio\HelloAsso\Wp\Cron;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const VERSION = '1';
	private const OPTION = 'ksha_db_version';

	public static function members(): string {
		global $wpdb;
		return $wpdb->prefix . 'ksha_members';
	}

	public static function memberships(): string {
		global $wpdb;
		return $wpdb->prefix . 'ksha_memberships';
	}

	public static function activate(): void {
		self::install();
		Cron::schedule();
	}

	public static function deactivate(): void {
		Cron::unschedule();
	}

	public static function maybeUpgrade(): void {
		if ( get_option( self::OPTION ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::members() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				member_key char(40) NOT NULL,
				first_name varchar(100) NOT NULL DEFAULT '',
				last_name varchar(100) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(50) NOT NULL DEFAULT '',
				birth_date date DEFAULT NULL,
				address varchar(255) NOT NULL DEFAULT '',
				zip_code varchar(20) NOT NULL DEFAULT '',
				city varchar(100) NOT NULL DEFAULT '',
				country varchar(3) NOT NULL DEFAULT '',
				paid_until date DEFAULT NULL,
				last_order_date datetime DEFAULT NULL,
				last_tier varchar(190) NOT NULL DEFAULT '',
				last_form varchar(190) NOT NULL DEFAULT '',
				last_amount int(11) NOT NULL DEFAULT 0,
				card_url varchar(500) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY member_key (member_key),
				KEY email (email),
				KEY paid_until (paid_until)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::memberships() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				item_id bigint(20) unsigned NOT NULL,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				member_id bigint(20) unsigned NOT NULL,
				form_slug varchar(190) NOT NULL DEFAULT '',
				tier_name varchar(190) NOT NULL DEFAULT '',
				tier_id bigint(20) unsigned NOT NULL DEFAULT 0,
				amount int(11) NOT NULL DEFAULT 0,
				state varchar(30) NOT NULL DEFAULT '',
				order_date datetime DEFAULT NULL,
				valid_from date DEFAULT NULL,
				valid_until date DEFAULT NULL,
				payer_name varchar(200) NOT NULL DEFAULT '',
				payer_email varchar(190) NOT NULL DEFAULT '',
				custom_fields longtext,
				card_url varchar(500) NOT NULL DEFAULT '',
				hash char(40) NOT NULL DEFAULT '',
				synced_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY item_id (item_id),
				KEY member_id (member_id),
				KEY valid_until (valid_until),
				KEY form_slug (form_slug)
			) $charset;"
		);

		update_option( self::OPTION, self::VERSION );
	}

	public static function drop(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::memberships() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- tables de l'extension.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::members() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- tables de l'extension.
		delete_option( self::OPTION );
	}
}

<?php
/**
 * Menu « Adhérents », feuilles de style et actions de l'administration.
 */

namespace KafeStudio\HelloAsso\Admin;

use KafeStudio\HelloAsso\Api\ApiException;
use KafeStudio\HelloAsso\Api\Config;
use KafeStudio\HelloAsso\Storage\MemberRepository;
use KafeStudio\HelloAsso\Sync\FormRules;
use KafeStudio\HelloAsso\Wp\Crypto;
use KafeStudio\HelloAsso\Wp\FormsCatalog;
use KafeStudio\HelloAsso\Wp\I18n;
use KafeStudio\HelloAsso\Wp\Settings;
use KafeStudio\HelloAsso\Wp\SyncService;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const MENU       = 'ksha';
	public const CONNECTION = 'ksha-helloasso';
	public const FORMS      = 'ksha-formulaires';

	/** Droit nécessaire pour voir les adhérents et régler l'extension. */
	public static function capability(): string {
		return (string) apply_filters( 'ksha_capability', 'manage_options' );
	}

	public static function url( string $page = self::MENU, array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( KSHA_FILE ), [ $this, 'actionLinks' ] );
		foreach ( [ 'save_connection', 'test_connection', 'sync_now', 'save_forms', 'refresh_forms', 'reset_notify', 'save_options', 'delete_member', 'refresh_catalog' ] as $action ) {
			add_action( 'admin_post_ksha_' . $action, [ $this, 'handle' ] );
		}
		add_action( 'admin_notices', [ $this, 'setupNotice' ] );
		add_action( 'admin_post_ksha_hide_setup_notice', [ $this, 'hideSetupNotice' ] );
	}

	public function menu(): void {
		$cap = self::capability();
		add_menu_page( __( 'Members', 'kafestudio-helloasso-adhesions' ), __( 'Members', 'kafestudio-helloasso-adhesions' ), $cap, self::MENU, [ new MembersPage(), 'render' ], 'dashicons-groups', 26 );
		// Même adresse que le menu principal : pas de seconde fonction d'affichage (sinon la page sortirait deux fois).
		add_submenu_page( self::MENU, __( 'Members', 'kafestudio-helloasso-adhesions' ), __( 'Member list', 'kafestudio-helloasso-adhesions' ), $cap, self::MENU );
		add_submenu_page( self::MENU, __( 'Connect to HelloAsso', 'kafestudio-helloasso-adhesions' ), __( 'HelloAsso connection', 'kafestudio-helloasso-adhesions' ), $cap, self::CONNECTION, [ new ConnectionPage(), 'render' ] );
		add_submenu_page( self::MENU, __( 'Show a HelloAsso form', 'kafestudio-helloasso-adhesions' ), __( 'Show a form', 'kafestudio-helloasso-adhesions' ), 'edit_posts', self::FORMS, [ new FormsPage(), 'render' ] );
	}

	public function assets( string $hook ): void {
		// Écrans de l'extension : le menu « Adhérents » et ses sous-pages.
		if ( false === strpos( $hook, 'ksha' ) && false === strpos( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ), 'ksha' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- simple test d'écran.
			return;
		}
		wp_enqueue_style( 'ksha-admin', KSHA_URL . 'assets/admin.css', [], KSHA_VERSION );
		wp_enqueue_script( 'ksha-admin', KSHA_URL . 'assets/admin.js', [], KSHA_VERSION, true );
	}

	public function actionLinks( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( self::CONNECTION ) ) . '">' . esc_html__( 'Settings', 'kafestudio-helloasso-adhesions' ) . '</a>' );
		return $links;
	}

	private const HIDE_SETUP = 'ksha_hide_setup_notice';

	/**
	 * Rappel discret tant que la connexion n'est pas faite, sur la liste des extensions
	 * seulement. La croix le ferme pour la page ; « Do not show again » le masque pour
	 * de bon (préférence de l'utilisateur).
	 */
	public function setupNotice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::capability() ) || Settings::isConnected() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::HIDE_SETUP, true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a> · <a href="%s">%s</a></p></div>',
			esc_html__( 'Kafé Memberships for HelloAsso: connect your HelloAsso account to see your members in WordPress.', 'kafestudio-helloasso-adhesions' ),
			esc_url( self::url( self::CONNECTION ) ),
			esc_html__( 'Get started (5 minutes)', 'kafestudio-helloasso-adhesions' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ksha_hide_setup_notice' ), 'ksha_hide_setup_notice' ) ),
			esc_html__( 'Do not show again', 'kafestudio-helloasso-adhesions' )
		);
	}

	public function hideSetupNotice(): void {
		if ( ! current_user_can( self::capability() ) || ! check_admin_referer( 'ksha_hide_setup_notice' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'kafestudio-helloasso-adhesions' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::HIDE_SETUP, 1 );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	// ------------------------------------------------------------------ messages

	public static function redirect( string $page, string $msg, array $args = [] ): void {
		wp_safe_redirect( self::url( $page, [ 'ksha_msg' => $msg ] + $args ) );
		exit;
	}

	/** Message passé dans l'adresse après une action, ou détail rangé en transitoire. */
	public static function notice(): void {
		$msg = sanitize_key( wp_unslash( $_GET['ksha_msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- simple affichage.
		if ( '' === $msg ) {
			return;
		}
		$detail = get_transient( 'ksha_msg_' . get_current_user_id() );
		delete_transient( 'ksha_msg_' . get_current_user_id() );
		$known = [
			'saved'         => [ 'success', __( 'Settings saved.', 'kafestudio-helloasso-adhesions' ) ],
			'forms_saved'   => [ 'success', __( 'Forms saved and members recalculated.', 'kafestudio-helloasso-adhesions' ) ],
			'notify_reset'  => [ 'warning', __( 'New address created. Copy it into HelloAsso: the old one no longer works.', 'kafestudio-helloasso-adhesions' ) ],
			'member_erased' => [ 'success', __( 'Member record deleted. It will not be recreated by the next syncs.', 'kafestudio-helloasso-adhesions' ) ],
		];
		if ( is_array( $detail ) ) {
			[ $type, $text ] = $detail;
		} elseif ( isset( $known[ $msg ] ) ) {
			[ $type, $text ] = $known[ $msg ];
		} else {
			return;
		}
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	private static function flash( string $type, string $text ): void {
		set_transient( 'ksha_msg_' . get_current_user_id(), [ $type, $text ], 120 );
	}

	// ------------------------------------------------------------------ actions

	public function handle(): void {
		$action = sanitize_key( substr( current_action(), strlen( 'admin_post_ksha_' ) ) );
		$cap    = 'refresh_catalog' === $action ? 'edit_posts' : self::capability();
		if ( ! current_user_can( $cap ) || ! check_admin_referer( 'ksha_' . $action ) ) {
			wp_die( esc_html__( 'Action not allowed.', 'kafestudio-helloasso-adhesions' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié ci-dessus.
		switch ( $action ) {
			case 'save_connection':
				$this->saveConnection();
				break;
			case 'test_connection':
				$this->afterTest( self::testConnection() );
				break;
			case 'sync_now':
				$result = SyncService::run( 'manual' );
				self::flashSync( $result );
				self::redirect( sanitize_key( wp_unslash( $_POST['back'] ?? self::MENU ) ) ?: self::MENU, 'sync' );
				break;
			case 'save_forms':
				Settings::saveForms( FormRules::applyChoices( Settings::forms(), self::formChoices() ) );
				$result = SyncService::run( 'manual' );
				$result['ok'] ? self::flash( 'success', __( 'Forms saved and members recalculated.', 'kafestudio-helloasso-adhesions' ) ) : self::flashSync( $result );
				self::redirect( self::CONNECTION, 'forms_saved' );
				break;
			case 'refresh_forms':
				$result = SyncService::run( 'manual' );
				self::flashSync( $result );
				self::redirect( self::CONNECTION, 'sync' );
				break;
			case 'reset_notify':
				Settings::resetNotifyKey();
				delete_option( Settings::LAST_NOTICE );
				self::redirect( self::CONNECTION, 'notify_reset' );
				break;
			case 'save_options':
				$values   = [ 'delete_data' => ! empty( $_POST['delete_data'] ) ];
				$language = sanitize_text_field( wp_unslash( $_POST['language'] ?? '' ) );
				if ( isset( I18n::choiceLabels()[ $language ] ) ) {
					$values['language'] = $language;
				}
				Settings::update( $values );
				self::redirect( self::CONNECTION, 'saved' );
				break;
			case 'delete_member':
				( new MemberRepository() )->delete( absint( wp_unslash( $_POST['member'] ?? 0 ) ) );
				self::redirect( self::MENU, 'member_erased' );
				break;
			case 'refresh_catalog':
				try {
					FormsCatalog::fetch( true );
					self::flash( 'success', __( 'Form list updated.', 'kafestudio-helloasso-adhesions' ) );
				} catch ( ApiException $e ) {
					self::flash( 'error', $e->getMessage() );
				}
				self::redirect( self::FORMS, 'catalog' );
				break;
		}
		// phpcs:enable
	}

	private function saveConnection(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié dans handle().
		$env    = sanitize_key( wp_unslash( $_POST['environment'] ?? Config::PRODUCTION ) );
		$values = [
			'environment' => Config::SANDBOX === $env ? Config::SANDBOX : Config::PRODUCTION,
			'client_id'   => sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) ),
			'org_slug'    => Config::cleanSlug( sanitize_text_field( wp_unslash( $_POST['org_slug'] ?? '' ) ) ),
		];
		// Le secret n'est jamais réaffiché : champ vide = on garde celui enregistré.
		$secret = sanitize_text_field( wp_unslash( $_POST['client_secret'] ?? '' ) );
		if ( '' !== $secret ) {
			$values['client_secret'] = Crypto::encrypt( $secret );
		}
		// phpcs:enable
		$before = Settings::config()->fingerprint() . Settings::get( 'org_slug' );
		Settings::update( $values );
		if ( Settings::config()->fingerprint() . Settings::get( 'org_slug' ) !== $before ) {
			FormsCatalog::forget();
		}
		$this->afterTest( self::testConnection() );
	}

	/**
	 * Teste la connexion et retrouve l'association. Au premier succès, lance la
	 * première synchronisation pour que la liste se remplisse sans autre clic.
	 *
	 * @return array{ok:bool,msg:string,first?:bool}
	 */
	public static function testConnection(): array {
		$config = Settings::config();
		if ( ! $config->hasCredentials() ) {
			return [ 'ok' => false, 'msg' => __( 'Enter the client ID and the client secret of your HelloAsso API key.', 'kafestudio-helloasso-adhesions' ) ];
		}
		try {
			$orgs = SyncService::client()->myOrganizations();
		} catch ( ApiException $e ) {
			delete_option( Settings::CONNECTION_OK );
			return [ 'ok' => false, 'msg' => self::diagnose( $e ) ];
		}
		$slugs = array_column( $orgs, 'slug' );
		$slug  = $config->organizationSlug;
		if ( '' === $slug && 1 === count( $orgs ) ) {
			$slug = $orgs[0]['slug'];
		}
		if ( '' === $slug ) {
			/* translators: %s: list of organizations */
			return [ 'ok' => false, 'msg' => sprintf( __( 'This key gives access to several organizations (%s). Say which one in the "Organization" field.', 'kafestudio-helloasso-adhesions' ), implode( ', ', $slugs ) ) ];
		}
		if ( $slugs && ! in_array( $slug, $slugs, true ) ) {
			/* translators: 1: organization, 2: list of organizations */
			return [ 'ok' => false, 'msg' => sprintf( __( 'This key does not give access to the organization "%1$s". Organizations available: %2$s.', 'kafestudio-helloasso-adhesions' ), $slug, implode( ', ', $slugs ) ) ];
		}
		$name = '';
		foreach ( $orgs as $org ) {
			if ( $org['slug'] === $slug ) {
				$name = $org['name'];
			}
		}
		Settings::update( [ 'org_slug' => $slug, 'org_name' => $name ] );
		$first = ! Settings::connectionTested() && ! Settings::forms();
		update_option( Settings::CONNECTION_OK, Settings::config()->fingerprint(), false );
		/* translators: %s: organization name */
		return [ 'ok' => true, 'msg' => sprintf( __( 'Connection successful: "%s".', 'kafestudio-helloasso-adhesions' ), '' !== $name ? $name : $slug ), 'first' => $first ];
	}

	private function afterTest( array $test ): void {
		if ( ! $test['ok'] ) {
			self::flash( 'error', $test['msg'] );
			self::redirect( self::CONNECTION, 'test' );
		}
		if ( ! empty( $test['first'] ) ) {
			$result = SyncService::run( 'setup' );
			if ( $result['ok'] ) {
				$n = (int) ( $result['report']['items'] ?? 0 );
				/* translators: %d: number of memberships */
				self::flash( 'success', $test['msg'] . ' ' . sprintf( _n( 'First sync done: %d membership found.', 'First sync done: %d memberships found.', $n, 'kafestudio-helloasso-adhesions' ), $n ) );
			} else {
				self::flashSync( $result );
			}
		} else {
			self::flash( 'success', $test['msg'] );
		}
		self::redirect( self::CONNECTION, 'test' );
	}

	private static function flashSync( array $result ): void {
		if ( ! $result['ok'] ) {
			/* translators: %s: error message */
			self::flash( 'error', sprintf( __( 'The sync failed: %s', 'kafestudio-helloasso-adhesions' ), (string) ( $result['error'] ?? '' ) ) );
			return;
		}
		self::flash( 'success', self::syncSummary( $result ) );
	}

	public static function syncSummary( array $result ): string {
		$r = $result['report'] ?? [];
		return sprintf(
			/* translators: 1: number of forms, 2: number of memberships read, 3: new ones, 4: updated ones */
			__( 'Sync complete: %1$d form(s), %2$d membership(s) read, including %3$d new and %4$d updated.', 'kafestudio-helloasso-adhesions' ),
			(int) ( $r['forms'] ?? 0 ),
			(int) ( $r['items'] ?? 0 ),
			(int) ( $r['created'] ?? 0 ),
			(int) ( $r['updated'] ?? 0 )
		);
	}

	/** Explication d'un échec, selon la réponse de HelloAsso. */
	public static function diagnose( ApiException $e ): string {
		if ( 0 === $e->status ) {
			return __( 'Your site cannot reach HelloAsso. Try again in a few minutes; if it keeps happening, ask your web host whether it blocks outgoing connections.', 'kafestudio-helloasso-adhesions' ) . ( '' !== $e->detail ? ' (' . $e->detail . ')' : '' );
		}
		if ( 400 === $e->status || 401 === $e->status ) {
			return __( 'HelloAsso rejects this key. Copy the client ID and the client secret again, with no space before or after. Also check the environment: a sandbox key does not work in production, and vice versa.', 'kafestudio-helloasso-adhesions' );
		}
		if ( 403 === $e->status ) {
			return __( 'The key is recognized but has no access to this data. It must be created from the organization\'s account (My account › Integrations and API), by an administrator of the organization.', 'kafestudio-helloasso-adhesions' );
		}
		if ( 429 === $e->status ) {
			return __( 'Too many attempts in a short time: HelloAsso asks you to wait. Try again in an hour.', 'kafestudio-helloasso-adhesions' );
		}
		return $e->getMessage() . ( '' !== $e->detail ? ' (' . $e->detail . ')' : '' );
	}

	/**
	 * Choix de l'écran des formulaires (étape 3), lus champ par champ :
	 * forms[slug][enabled|mode|until|season_end]. Les valeurs sont ensuite validées
	 * une à une par FormRules::applyChoices().
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function formChoices(): array {
		// Appelée par handle(), après check_admin_referer() ; chaque valeur est nettoyée ci-dessous.
		$raw = isset( $_POST['forms'] ) && is_array( $_POST['forms'] ) ? wp_unslash( $_POST['forms'] ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = [];
		foreach ( $raw as $slug => $choice ) {
			if ( ! is_array( $choice ) ) {
				continue;
			}
			$row = [];
			foreach ( [ 'enabled', 'mode', 'until', 'season_end' ] as $key ) {
				if ( isset( $choice[ $key ] ) && is_scalar( $choice[ $key ] ) ) {
					$row[ $key ] = sanitize_text_field( (string) $choice[ $key ] );
				}
			}
			$out[ sanitize_text_field( (string) $slug ) ] = $row;
		}
		return $out;
	}

	/** Balises permises dans un bouton d'action (voir button()). */
	public const BUTTON_TAGS = [
		'form'   => [ 'method' => true, 'action' => true, 'class' => true, 'data-ksha-confirm' => true ],
		'input'  => [ 'type' => true, 'id' => true, 'name' => true, 'value' => true ],
		'button' => [ 'type' => true, 'class' => true ],
	];

	/** Affiche un bouton d'action (voir button()). */
	public static function printButton( string $action, string $label, string $class = 'button', array $fields = [], string $confirm = '' ): void {
		echo wp_kses( self::button( $action, $label, $class, $fields, $confirm ), self::BUTTON_TAGS );
	}

	/** Bouton d'action protégé par un jeton (formulaire POST vers admin-post.php). */
	public static function button( string $action, string $label, string $class = 'button', array $fields = [], string $confirm = '' ): string {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ksha-inline-form"' . ( '' !== $confirm ? ' data-ksha-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>'
			. wp_nonce_field( 'ksha_' . $action, '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="ksha_' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html . '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/** « 3 hours ago », « on 2026-11-14 at 09:12 » (« il y a 3 heures », « le 14/11/2026 à 09:12 »). */
	public static function when( int $timestamp ): string {
		if ( time() - $timestamp < DAY_IN_SECONDS ) {
			/* translators: %s: duration, e.g. "3 hours" */
			return sprintf( __( '%s ago', 'kafestudio-helloasso-adhesions' ), human_time_diff( $timestamp ) );
		}
		/* translators: %s: date and time */
		return sprintf( __( 'on %s', 'kafestudio-helloasso-adhesions' ), I18n::dateTime( $timestamp ) );
	}
}

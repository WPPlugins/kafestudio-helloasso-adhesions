<?php
/**
 * Plugin Name:       Kafé Memberships for HelloAsso
 * Description:       Show your HelloAsso forms and get your up-to-date members in WordPress automatically, without copying any list.
 * Version:           1.0.2
 * Author:            Kafé Studio
 * Author URI:        https://kafestudio.fr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kafestudio-helloasso-adhesions
 * Requires at least: 6.2
 * Requires PHP:      8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'KSHA_VERSION', '1.0.2' );
define( 'KSHA_FILE', __FILE__ );
define( 'KSHA_DIR', plugin_dir_path( __FILE__ ) );
define( 'KSHA_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'KafeStudio\\HelloAsso\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = KSHA_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, [ \KafeStudio\HelloAsso\Install\Schema::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \KafeStudio\HelloAsso\Install\Schema::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ \KafeStudio\HelloAsso\Plugin::class, 'boot' ], 20 );

register_uninstall_hook( __FILE__, [ \KafeStudio\HelloAsso\Install\Uninstall::class, 'run' ] );
add_action( 'plugins_loaded', [ \KafeStudio\HelloAsso\Admin\Upgrade::class, 'boot' ], 20 );

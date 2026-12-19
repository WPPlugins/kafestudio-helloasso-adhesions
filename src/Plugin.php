<?php
/**
 * Point d'entrée : branche les modules.
 */

namespace KafeStudio\HelloAsso;

use KafeStudio\HelloAsso\Admin\Admin;
use KafeStudio\HelloAsso\Front\Embed;
use KafeStudio\HelloAsso\Install\Schema;
use KafeStudio\HelloAsso\Wp\Cron;
use KafeStudio\HelloAsso\Wp\I18n;
use KafeStudio\HelloAsso\Wp\NotificationEndpoint;
use KafeStudio\HelloAsso\Wp\Privacy;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const TEXT_DOMAIN = 'kafestudio-helloasso-adhesions';

	public static function boot(): void {
		Schema::maybeUpgrade();
		I18n::register();

		( new Cron() )->register();
		( new NotificationEndpoint() )->register();
		( new Privacy() )->register();
		( new Embed() )->register();
		if ( is_admin() ) {
			( new Admin() )->register();
		}
	}
}

<?php
/**
 * Plugin language: English by default, translated by WordPress, with a setting to force it.
 *
 * Setting « language » (ksha_settings): 'site' (default: the site / user language), 'en',
 * or the locale of an installed translation (e.g. 'fr_FR'). The languages offered are
 * found from the translation files actually present: language packs from
 * translate.wordpress.org (wp-content/languages/plugins/), then the plugin's own
 * languages/ folder if it has one. There is no fixed list of languages.
 *
 * WordPress 6.5+ looks a translation up in the bucket of the *current* locale
 * (WP_Translation_Controller). To force another language on an English site, its file
 * is therefore loaded under the current locale; to force English, the text domain
 * is replaced by an empty translation set so that just-in-time loading never kicks in.
 * After switch_to_locale() / restore_current_locale(), WordPress unloads every
 * text domain: the « change_locale » hook loads ours again.
 */

namespace KafeStudio\HelloAsso\Wp;

defined( 'ABSPATH' ) || exit;

final class I18n {

	public const DOMAIN = 'kafestudio-helloasso-adhesions';

	/** Folders searched for a translation (tests may replace them). @var list<string>|null */
	public static $dirs = null;

	public static function register(): void {
		add_filter( 'plugin_locale', [ self::class, 'pluginLocale' ], 10, 2 );
		add_action( 'init', [ self::class, 'load' ], 0 );
		add_action( 'change_locale', [ self::class, 'load' ] );
	}

	/** @return list<string> Language pack from translate.wordpress.org first, then the plugin's own folder. */
	private static function dirs(): array {
		return self::$dirs ?? [ WP_LANG_DIR . '/plugins/', KSHA_DIR . 'languages/' ];
	}

	/** Translation file (.mo path) of a locale, or '' when none is installed. */
	public static function file( string $locale ): string {
		$base = self::DOMAIN . '-' . $locale;
		foreach ( self::dirs() as $dir ) {
			if ( is_file( $dir . $base . '.mo' ) || is_file( $dir . $base . '.l10n.php' ) ) {
				return $dir . $base . '.mo';
			}
		}
		return '';
	}

	/** @return list<string> Locales of the translations present on this site, sorted (e.g. de_DE, fr_FR). */
	public static function installed(): array {
		$locales = [];
		foreach ( self::dirs() as $dir ) {
			foreach ( [ '.mo', '.l10n.php' ] as $ext ) {
				foreach ( (array) glob( $dir . self::DOMAIN . '-*' . $ext ) as $file ) {
					$locale = substr( basename( (string) $file ), strlen( self::DOMAIN ) + 1, - strlen( $ext ) );
					if ( preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $locale ) && 0 !== strpos( $locale, 'en_' ) ) {
						$locales[ $locale ] = true;
					}
				}
			}
		}
		$locales = array_keys( $locales );
		sort( $locales );
		return $locales;
	}

	/** Saved choice: 'site', 'en' or an installed locale ('site' if its translation is gone). */
	public static function choice(): string {
		$c = (string) Settings::get( 'language' );
		if ( 'site' === $c || 'en' === $c ) {
			return $c;
		}
		foreach ( self::installed() as $locale ) {
			// Exact locale, or a two-letter value saved by an earlier version (« fr »).
			if ( $locale === $c || 0 === strpos( $locale, $c . '_' ) ) {
				return $locale;
			}
		}
		return 'site';
	}

	/**
	 * Labels of the setting: site language, English, then each installed translation,
	 * named in its own language when PHP can tell (intl extension), by its code otherwise.
	 *
	 * @return array<string,string>
	 */
	public static function choiceLabels(): array {
		$labels = [
			'site' => __( 'Site language (default)', 'kafestudio-helloasso-adhesions' ),
			'en'   => 'English',
		];
		foreach ( self::installed() as $locale ) {
			$labels[ $locale ] = self::languageName( $locale );
		}
		return $labels;
	}

	private static function languageName( string $locale ): string {
		if ( class_exists( '\Locale' ) ) {
			$name = (string) \Locale::getDisplayLanguage( $locale, $locale );
			if ( '' !== $name && strtolower( $name ) !== strtolower( $locale ) ) {
				return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name );
			}
		}
		return $locale;
	}

	/** Locale forced by the setting, or '' for the site language. */
	public static function forcedLocale(): string {
		$c = self::choice();
		return 'site' === $c ? '' : ( 'en' === $c ? 'en_US' : $c );
	}

	/** Locale used by the plugin's texts. */
	public static function locale(): string {
		$forced = self::forcedLocale();
		if ( '' !== $forced ) {
			return $forced;
		}
		// During switch_to_locale(), determine_locale() still gives the admin user's language.
		return is_locale_switched() ? get_locale() : determine_locale();
	}

	/** Two-letter language of the plugin's texts ('en', 'fr', 'de'…), e.g. for the checkout page. */
	public static function lang(): string {
		$lang = strtolower( substr( self::locale(), 0, 2 ) );
		return preg_match( '/^[a-z]{2}$/', $lang ) ? $lang : 'en';
	}

	/** Amount in euros in the plugin's language: « €1,234.50 », « 1 234,50 € », « 1.234,50 € ». */
	public static function money( int $cents ): string {
		$lang = self::lang();
		if ( 'en' === $lang ) {
			return '€' . number_format( $cents / 100, 2, '.', ',' );
		}
		$thousands = 'fr' === $lang ? "\u{202F}" : '.';
		return number_format( $cents / 100, 2, ',', $thousands ) . "\u{00A0}€";
	}

	/** @param string $locale */
	public static function pluginLocale( $locale, $domain = '' ) {
		return self::DOMAIN === $domain ? self::locale() : $locale;
	}

	/** Loads the translation of the wanted locale (none for English). */
	public static function load(): void {
		global $l10n;

		unload_textdomain( self::DOMAIN );
		$target = self::locale();

		if ( 0 !== strpos( $target, 'en_' ) ) {
			// Lookups are made in the current locale bucket (WordPress 6.5+).
			$current = class_exists( 'WP_Translation_Controller' )
				? \WP_Translation_Controller::get_instance()->get_locale()
				: $target;
			$mo = self::file( $target );
			if ( '' !== $mo && load_textdomain( self::DOMAIN, $mo, $current ) ) {
				return;
			}
		}

		// English (or no file): keep the source strings, and stop just-in-time loading.
		$l10n[ self::DOMAIN ] = new \NOOP_Translations();
	}

	/** Date and time of a timestamp, in the site's time zone. */
	public static function dateTime( int $timestamp ): string {
		/* translators: PHP date format of a date and time (no month names). */
		return wp_date( _x( 'Y-m-d \a\t H:i', 'date and time format', 'kafestudio-helloasso-adhesions' ), $timestamp );
	}
}

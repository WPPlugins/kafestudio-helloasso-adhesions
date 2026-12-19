<?php
/**
 * Règles par formulaire d'adhésion : retenu ou non, et jusqu'à quand l'adhésion vaut.
 *
 * Une règle :
 *   slug, type, title, url, state           ce que dit HelloAsso
 *   validity_type, start, end               validité déclarée dans HelloAsso
 *   enabled                                 formulaire pris en compte
 *   mode                                    auto | year | season | until | unlimited
 *   until                                   date de fin (mode until), Y-m-d
 *   season_end                              fin de saison (mode season), MM-JJ
 */

namespace KafeStudio\HelloAsso\Sync;

use KafeStudio\HelloAsso\Domain\Validity;

defined( 'ABSPATH' ) || exit;

final class FormRules {

	public const MODES = [ Validity::AUTO, Validity::YEAR, Validity::SEASON, Validity::UNTIL, Validity::UNLIMITED ];

	/** Garde les choix de l'association, met à jour ce qui vient de HelloAsso. */
	public static function merge( array $previous, array $fresh ): array {
		$rule = $fresh + [
			'enabled'    => $previous['enabled'] ?? true,
			'mode'       => $previous['mode'] ?? Validity::AUTO,
			'until'      => $previous['until'] ?? '',
			'season_end' => $previous['season_end'] ?? '08-31',
		];
		unset( $rule['missing'] );
		return $rule;
	}

	/**
	 * Applique les choix saisis dans l'administration (formulaire retenu, règle).
	 *
	 * @param array<string,array> $forms
	 * @param array<string,array> $input Valeurs brutes postées, par slug.
	 * @return array<string,array>
	 */
	public static function applyChoices( array $forms, array $input ): array {
		foreach ( $forms as $slug => $rule ) {
			$choice          = is_array( $input[ $slug ] ?? null ) ? $input[ $slug ] : [];
			$rule['enabled'] = ! empty( $choice['enabled'] );
			$mode            = (string) ( $choice['mode'] ?? Validity::AUTO );
			$rule['mode']    = in_array( $mode, self::MODES, true ) ? $mode : Validity::AUTO;
			$until           = trim( (string) ( $choice['until'] ?? '' ) );
			$rule['until']   = Validity::isDate( $until ) ? $until : '';
			$season          = trim( (string) ( $choice['season_end'] ?? '' ) );
			$rule['season_end'] = preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $season ) ? $season : '08-31';
			if ( Validity::UNTIL === $rule['mode'] && '' === $rule['until'] ) {
				$rule['mode'] = Validity::AUTO; // Date absente ou invalide : on revient à HelloAsso.
			}
			$forms[ $slug ] = $rule;
		}
		return $forms;
	}

	/** Ce que fait la règle, en clair, pour l'écran des réglages. */
	public static function describe( array $rule, \DateTimeZone $tz ): string {
		$mode = (string) ( $rule['mode'] ?? Validity::AUTO );
		if ( Validity::UNTIL === $mode && '' !== ( $rule['until'] ?? '' ) ) {
			/* translators: %s: end date */
			return sprintf( __( 'Valid until %s.', 'kafestudio-helloasso-adhesions' ), self::displayDate( (string) $rule['until'] ) );
		}
		if ( Validity::YEAR === $mode ) {
			return __( 'Valid for one year from payment.', 'kafestudio-helloasso-adhesions' );
		}
		if ( Validity::SEASON === $mode ) {
			/* translators: %s: day and month of the end of season (e.g. August 31) */
			return sprintf( __( 'Valid until the next %s after payment.', 'kafestudio-helloasso-adhesions' ), self::monthDay( (string) ( $rule['season_end'] ?? '08-31' ) ) );
		}
		if ( Validity::UNLIMITED === $mode ) {
			return __( 'Valid with no end date.', 'kafestudio-helloasso-adhesions' );
		}
		$type = (string) ( $rule['validity_type'] ?? '' );
		$end  = Validity::calendarDate( (string) ( $rule['end'] ?? '' ) );
		if ( 'Illimited' === $type ) {
			return __( 'According to HelloAsso: no end date.', 'kafestudio-helloasso-adhesions' );
		}
		if ( 'Custom' === $type && $end ) {
			/* translators: %s: end date of the form period */
			return sprintf( __( 'According to HelloAsso: until %s (end of the form period).', 'kafestudio-helloasso-adhesions' ), self::displayDate( $end ) );
		}
		if ( 'MovingYear' === $type ) {
			return __( 'According to HelloAsso: one year from payment.', 'kafestudio-helloasso-adhesions' );
		}
		if ( $end ) {
			/* translators: %s: end date of the form */
			return sprintf( __( 'Until %s (end of the form).', 'kafestudio-helloasso-adhesions' ), self::displayDate( $end ) );
		}
		return __( 'One year from payment (HelloAsso does not give a duration).', 'kafestudio-helloasso-adhesions' );
	}

	/**
	 * Date Y-m-d affichée dans la langue de l'extension (même format que Wp\I18n::date,
	 * repris ici car cette classe fonctionne sans WordPress).
	 */
	public static function displayDate( string $date ): string {
		if ( Validity::FOREVER === $date ) {
			return __( 'no end date', 'kafestudio-helloasso-adhesions' );
		}
		if ( ! Validity::isDate( $date ) ) {
			return $date;
		}
		/* translators: PHP date format of a date (no month names). */
		$format = _x( 'Y-m-d', 'date format', 'kafestudio-helloasso-adhesions' );
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
		return $parsed ? $parsed->format( $format ) : $date;
	}

	/** Jour et mois (MM-JJ) en toutes lettres : « August 31 », « 1er septembre ». */
	private static function monthDay( string $md ): string {
		[ $m, $d ] = array_pad( explode( '-', $md ), 2, '' );
		$months    = [
			'01' => _x( 'January', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'02' => _x( 'February', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'03' => _x( 'March', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'04' => _x( 'April', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'05' => _x( 'May', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'06' => _x( 'June', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'07' => _x( 'July', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'08' => _x( 'August', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'09' => _x( 'September', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'10' => _x( 'October', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'11' => _x( 'November', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
			'12' => _x( 'December', 'month name in a date', 'kafestudio-helloasso-adhesions' ),
		];
		$month = $months[ $m ] ?? $months['08'];
		if ( 1 === (int) $d ) {
			/* translators: %s: month name. First day of that month (French: « 1er %s »). */
			return sprintf( _x( '%s 1', 'first day of a month', 'kafestudio-helloasso-adhesions' ), $month );
		}
		/* translators: 1: day of the month (2 to 31), 2: month name */
		return sprintf( _x( '%2$s %1$d', 'day and month', 'kafestudio-helloasso-adhesions' ), (int) $d, $month );
	}
}

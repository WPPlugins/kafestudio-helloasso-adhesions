<?php
/**
 * Jusqu'à quand une adhésion est-elle valable ?
 *
 * HelloAsso ne donne pas de date de fin par adhésion, seulement le type de validité
 * du formulaire (champ validityType de /forms/{type}/{slug}/public) :
 *   - MovingYear : un an à partir du paiement ;
 *   - Custom     : période fixe, celle du formulaire (startDate → endDate) ;
 *   - Illimited  : sans fin.
 * L'association peut imposer sa propre règle formulaire par formulaire (réglage
 * « Valable jusqu'au »), par exemple quand la saison ne suit pas les dates du formulaire.
 */

namespace KafeStudio\HelloAsso\Domain;

defined( 'ABSPATH' ) || exit;

final class Validity {

	public const AUTO      = 'auto';
	public const YEAR      = 'year';
	public const UNTIL     = 'until';
	public const SEASON    = 'season';
	public const UNLIMITED = 'unlimited';

	/** Date de fin des adhésions sans limite, pour les tris et comparaisons. */
	public const FOREVER = '9999-12-31';

	/**
	 * @param array $rule Règle du formulaire (voir FormRule) : mode, until, season_end, validity_type, end.
	 * @return string Date de fin incluse (Y-m-d), ou FOREVER.
	 */
	public static function until( array $rule, \DateTimeImmutable $orderDate ): string {
		$mode = (string) ( $rule['mode'] ?? self::AUTO );

		if ( self::UNTIL === $mode && self::isDate( (string) ( $rule['until'] ?? '' ) ) ) {
			return (string) $rule['until'];
		}
		if ( self::UNLIMITED === $mode ) {
			return self::FOREVER;
		}
		if ( self::YEAR === $mode ) {
			return self::oneYear( $orderDate );
		}
		if ( self::SEASON === $mode ) {
			return self::seasonEnd( $orderDate, (string) ( $rule['season_end'] ?? '08-31' ) );
		}

		// Automatique : ce que dit HelloAsso.
		$type = (string) ( $rule['validity_type'] ?? '' );
		$end  = self::calendarDate( (string) ( $rule['end'] ?? '' ) );
		if ( 'Illimited' === $type ) {
			return self::FOREVER;
		}
		if ( 'Custom' === $type && null !== $end ) {
			return $end;
		}
		if ( 'MovingYear' === $type ) {
			return self::oneYear( $orderDate );
		}
		// Type inconnu : la fin du formulaire si elle existe, sinon un an.
		return $end ?? self::oneYear( $orderDate );
	}

	/** Un an moins un jour : payé le 15/09/2026, valable jusqu'au 14/09/2027 inclus. */
	public static function oneYear( \DateTimeImmutable $date ): string {
		return $date->modify( '+1 year' )->modify( '-1 day' )->format( 'Y-m-d' );
	}

	/**
	 * Fin de saison : le prochain « mois-jour » (31 août par défaut) à partir du paiement.
	 * Payé le 15/09/2026 → 31/08/2027 ; payé le 10/06/2027 → 31/08/2027.
	 */
	public static function seasonEnd( \DateTimeImmutable $date, string $monthDay ): string {
		if ( ! preg_match( '/^(\d{2})-(\d{2})$/', $monthDay, $m ) || ! checkdate( (int) $m[1], (int) $m[2], 2024 ) ) {
			$monthDay = '08-31';
		}
		$year      = (int) $date->format( 'Y' );
		$candidate = sprintf( '%04d-%s', $year, $monthDay );
		if ( ! self::isDate( $candidate ) ) {
			$candidate = sprintf( '%04d-02-28', $year ); // 29 février une année non bissextile.
		}
		if ( $candidate < $date->format( 'Y-m-d' ) ) {
			$candidate = sprintf( '%04d-%s', $year + 1, $monthDay );
			if ( ! self::isDate( $candidate ) ) {
				$candidate = sprintf( '%04d-02-28', $year + 1 );
			}
		}
		return $candidate;
	}

	/**
	 * Date du calendrier envoyée par HelloAsso (fin de formulaire, date de naissance) :
	 * le jour tel qu'il est écrit, sans changement de fuseau. HelloAsso écrit la fin
	 * d'une saison « 2027-08-31T00:00:00+00:00 » : convertie à l'heure de Montréal,
	 * elle tomberait le 30 août.
	 */
	public static function calendarDate( string $iso ): ?string {
		$iso = trim( $iso );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})(?:$|[T ])/', $iso, $m ) && self::isDate( $m[1] ) ) {
			return $m[1];
		}
		return null;
	}

	/** Instant ISO 8601 de HelloAsso (avec fuseau) → date locale Y-m-d. */
	public static function localDate( string $iso, \DateTimeZone $tz ): ?string {
		$date = self::parse( $iso, $tz );
		return $date ? $date->format( 'Y-m-d' ) : null;
	}

	public static function parse( string $iso, \DateTimeZone $tz ): ?\DateTimeImmutable {
		$iso = trim( $iso );
		if ( '' === $iso ) {
			return null;
		}
		// .NET renvoie jusqu'à 7 décimales de secondes : PHP n'en lit que 6.
		$iso = (string) preg_replace( '/(\.\d{6})\d+/', '$1', $iso );
		try {
			return ( new \DateTimeImmutable( $iso, $tz ) )->setTimezone( $tz );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	public static function isDate( string $value ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}

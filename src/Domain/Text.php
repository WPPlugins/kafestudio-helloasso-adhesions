<?php
/**
 * Petits outils de texte, sans WordPress.
 */

namespace KafeStudio\HelloAsso\Domain;

defined( 'ABSPATH' ) || exit;

final class Text {

	private const ACCENTS = [
		'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
		'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
		'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
		'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'œ' => 'oe', 'ø' => 'o',
		'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
	];

	/** Minuscules, sans accents ni espaces superflus : « Élodie  Dupont-Léger » → « elodie dupont-leger ». */
	public static function fold( string $text ): string {
		$text = mb_strtolower( trim( $text ), 'UTF-8' );
		$text = strtr( $text, self::ACCENTS );
		return (string) preg_replace( '/\s+/u', ' ', $text );
	}

	/** Prénom ou nom tel qu'on l'affiche : « jean-PIERRE » → « Jean-Pierre ». */
	public static function name( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' === $text ) {
			return '';
		}
		// On ne touche qu'aux saisies tout en minuscules ou tout en majuscules.
		if ( $text !== mb_strtolower( $text, 'UTF-8' ) && $text !== mb_strtoupper( $text, 'UTF-8' ) ) {
			return $text;
		}
		return (string) preg_replace_callback(
			'/(^|[\s\'’-])(\p{L})/u',
			static fn( array $m ): string => $m[1] . mb_strtoupper( $m[2], 'UTF-8' ),
			mb_strtolower( $text, 'UTF-8' )
		);
	}

	public static function email( string $text ): string {
		$text = strtolower( trim( $text ) );
		return filter_var( $text, FILTER_VALIDATE_EMAIL ) ? $text : '';
	}
}

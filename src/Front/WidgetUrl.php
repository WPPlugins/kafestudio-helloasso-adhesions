<?php
/**
 * Adresse du widget HelloAsso à intégrer, à partir de l'adresse d'un formulaire.
 *
 * L'association colle simplement l'adresse de sa page HelloAsso, par exemple
 * https://www.helloasso.com/associations/mon-club/adhesions/adhesion-2026-2027
 * et choisit un affichage ; on en déduit l'adresse du widget correspondant.
 * Seuls les sites helloasso.com et helloasso-sandbox.com sont acceptés : le bloc
 * ne peut pas servir à intégrer une page quelconque.
 */

namespace KafeStudio\HelloAsso\Front;

defined( 'ABSPATH' ) || exit;

final class WidgetUrl {

	/** Affichage => [suffixe d'adresse, hauteur par défaut]. Largeur maximale : assets/front.css. */
	public const MODES = [
		'formulaire'           => [ '/widget', 750 ],
		'bouton'               => [ '/widget-bouton', 70 ],
		'vignette'             => [ '/widget-vignette', 450 ],
		'vignette-horizontale' => [ '/widget-vignette-horizontale', 300 ],
		'compteur'             => [ '/widget-compteur', 300 ],
	];

	/** Affichage => libellé traduit (même ordre que MODES). */
	public static function labels(): array {
		return [
			'formulaire'           => __( 'Full form', 'kafestudio-helloasso-adhesions' ),
			'bouton'               => __( 'Button', 'kafestudio-helloasso-adhesions' ),
			'vignette'             => __( 'Vertical card', 'kafestudio-helloasso-adhesions' ),
			'vignette-horizontale' => __( 'Horizontal card', 'kafestudio-helloasso-adhesions' ),
			'compteur'             => __( 'Counter (fundraising)', 'kafestudio-helloasso-adhesions' ),
		];
	}

	private const HOSTS = [ 'www.helloasso.com', 'www.helloasso-sandbox.com' ];

	/**
	 * Adresse de la page publique du formulaire, nettoyée, ou '' si ce n'est pas un formulaire HelloAsso.
	 */
	public static function formPage( string $url ): string {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return '';
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( 'helloasso.com' === $host ) {
			$host = 'www.helloasso.com';
		}
		if ( ! in_array( $host, self::HOSTS, true ) ) {
			return '';
		}
		$path = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		$path = (string) preg_replace( '~/widget(-[a-z-]+)?$~', '', $path );
		if ( ! preg_match( '~^/associations/[a-z0-9-]+/[a-z0-9-]+/[a-z0-9-]+$~i', $path ) ) {
			return '';
		}
		return 'https://' . $host . strtolower( $path );
	}

	public static function widget( string $url, string $mode ): string {
		$page = self::formPage( $url );
		if ( '' === $page ) {
			return '';
		}
		$mode = isset( self::MODES[ $mode ] ) ? $mode : 'formulaire';
		return $page . self::MODES[ $mode ][0];
	}

	public static function mode( string $mode ): string {
		$mode = strtolower( trim( $mode ) );
		$aliases = [ 'form' => 'formulaire', 'button' => 'bouton', 'widget' => 'formulaire', 'counter' => 'compteur', 'horizontale' => 'vignette-horizontale' ];
		$mode = $aliases[ $mode ] ?? $mode;
		return isset( self::MODES[ $mode ] ) ? $mode : 'formulaire';
	}
}

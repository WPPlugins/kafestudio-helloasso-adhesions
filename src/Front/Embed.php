<?php
/**
 * Affichage des formulaires et billetteries HelloAsso : bloc « Formulaire HelloAsso »
 * et code court [ksha_formulaire].
 *
 *   [ksha_formulaire url="https://www.helloasso.com/associations/mon-club/adhesions/adhesion-2026-2027"]
 *   [ksha_formulaire url="…" affichage="bouton"]
 *   affichage : formulaire (par défaut), bouton, vignette, vignette-horizontale, compteur
 *   hauteur   : hauteur de départ en pixels (le formulaire complet s'ajuste ensuite seul)
 *   conseil   : « oui » pour afficher l'encart sur la contribution volontaire à HelloAsso
 *   titre     : titre lu par les lecteurs d'écran
 */

namespace KafeStudio\HelloAsso\Front;

use KafeStudio\HelloAsso\Wp\FormsCatalog;

defined( 'ABSPATH' ) || exit;

final class Embed {

	public const SHORTCODE = 'ksha_formulaire';
	public const BLOCK     = 'kafestudio/helloasso-formulaire';

	public function register(): void {
		add_shortcode( self::SHORTCODE, [ $this, 'shortcode' ] );
		add_action( 'init', [ $this, 'block' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'registerAssets' ] );
	}

	public function registerAssets(): void {
		wp_register_script( 'ksha-widget', KSHA_URL . 'assets/widget.js', [], KSHA_VERSION, [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_register_style( 'ksha-front', KSHA_URL . 'assets/front.css', [], KSHA_VERSION );
	}

	public function block(): void {
		wp_register_script(
			'ksha-block',
			KSHA_URL . 'assets/block.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ],
			KSHA_VERSION,
			true
		);
		$modes = [];
		foreach ( WidgetUrl::labels() as $value => $label ) {
			$modes[] = [ 'label' => $label, 'value' => $value ];
		}
		$i18n = [
			'title'        => self::blockTitle(),
			'description'  => self::blockDescription(),
			'keywords'     => self::blockKeywords(),
			'modes'        => $modes,
			'chooseForm'   => __( '— Choose a form —', 'kafestudio-helloasso-adhesions' ),
			'form'         => __( 'Form', 'kafestudio-helloasso-adhesions' ),
			'orAddress'    => __( 'Or HelloAsso page address', 'kafestudio-helloasso-adhesions' ),
			'address'      => __( 'HelloAsso page address', 'kafestudio-helloasso-adhesions' ),
			'addressHelp'  => __( 'Copy the address of the form from HelloAsso, for example https://www.helloasso.com/associations/my-club/adhesions/membership-2026-2027', 'kafestudio-helloasso-adhesions' ),
			'display'      => _x( 'Display', 'how the HelloAsso form is shown', 'kafestudio-helloasso-adhesions' ),
			'displayType'  => __( 'Display type', 'kafestudio-helloasso-adhesions' ),
			'tip'          => __( 'Explain the voluntary contribution to HelloAsso', 'kafestudio-helloasso-adhesions' ),
			'tipHelp'      => __( 'Adds a box above the form: the contribution suggested by HelloAsso can be changed or set to zero.', 'kafestudio-helloasso-adhesions' ),
			'height'       => __( 'Starting height (pixels)', 'kafestudio-helloasso-adhesions' ),
			'heightHelp'   => __( 'Leave 0: the full form adjusts to its content by itself.', 'kafestudio-helloasso-adhesions' ),
			'instructions' => __( 'Choose the form to display.', 'kafestudio-helloasso-adhesions' ),
		];
		wp_add_inline_script( 'ksha-block', 'window.kshaBlock = ' . wp_json_encode( [ 'forms' => FormsCatalog::cachedChoices(), 'i18n' => $i18n ] ) . ';', 'before' );
		register_block_type(
			self::BLOCK,
			[
				'api_version'     => 3,
				'title'           => self::blockTitle(),
				'description'     => self::blockDescription(),
				'keywords'        => self::blockKeywords(),
				'category'        => 'embed',
				'icon'            => 'heart',
				'editor_script'   => 'ksha-block',
				'render_callback' => [ $this, 'renderBlock' ],
				'attributes'      => [
					'url'       => [ 'type' => 'string', 'default' => '' ],
					'affichage' => [ 'type' => 'string', 'default' => 'formulaire' ],
					'hauteur'   => [ 'type' => 'number', 'default' => 0 ],
					'conseil'   => [ 'type' => 'boolean', 'default' => false ],
				],
			]
		);
	}

	private static function blockTitle(): string {
		return __( 'HelloAsso form', 'kafestudio-helloasso-adhesions' );
	}

	private static function blockDescription(): string {
		return __( 'HelloAsso membership, event tickets, donation or shop, right in the page.', 'kafestudio-helloasso-adhesions' );
	}

	/** Mots de recherche du bloc dans l'éditeur. */
	private static function blockKeywords(): array {
		return [
			'helloasso',
			_x( 'membership', 'block search keyword', 'kafestudio-helloasso-adhesions' ),
			_x( 'tickets', 'block search keyword', 'kafestudio-helloasso-adhesions' ),
			_x( 'donation', 'block search keyword', 'kafestudio-helloasso-adhesions' ),
			_x( 'membership fee', 'block search keyword', 'kafestudio-helloasso-adhesions' ),
		];
	}

	public function renderBlock( array $attributes ): string {
		return $this->render(
			(string) ( $attributes['url'] ?? '' ),
			(string) ( $attributes['affichage'] ?? 'formulaire' ),
			(int) ( $attributes['hauteur'] ?? 0 ),
			! empty( $attributes['conseil'] ),
			''
		);
	}

	/** @param array|string $atts */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'url' => '', 'affichage' => 'formulaire', 'hauteur' => 0, 'conseil' => '', 'titre' => '' ], (array) $atts, self::SHORTCODE );
		return $this->render(
			(string) $atts['url'],
			(string) $atts['affichage'],
			(int) $atts['hauteur'],
			in_array( strtolower( (string) $atts['conseil'] ), [ 'oui', '1', 'true', 'yes' ], true ),
			(string) $atts['titre']
		);
	}

	public function render( string $url, string $mode, int $height, bool $tip, string $title ): string {
		$mode   = WidgetUrl::mode( $mode );
		$widget = WidgetUrl::widget( $url, $mode );
		if ( '' === $widget ) {
			// Message visible seulement de ceux qui peuvent corriger la page.
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="ksha-widget-error">' . esc_html__( 'HelloAsso form: paste the address of the form page, for example https://www.helloasso.com/associations/my-club/adhesions/membership-2026-2027', 'kafestudio-helloasso-adhesions' ) . '</p>';
			}
			return '';
		}
		$defaultHeight = WidgetUrl::MODES[ $mode ][1];
		$height = $height >= 50 && $height <= 5000 ? $height : $defaultHeight;
		$title  = '' !== trim( $title ) ? $title : self::blockTitle();

		if ( ! wp_script_is( 'ksha-widget', 'registered' ) ) {
			$this->registerAssets();
		}
		wp_enqueue_script( 'ksha-widget' );
		wp_enqueue_style( 'ksha-front' );

		$html = '<div class="ksha-widget ksha-widget--' . esc_attr( $mode ) . '">';
		if ( $tip ) {
			$html .= '<div class="ksha-widget__tip"><p><strong>' . esc_html__( 'Good to know before you pay', 'kafestudio-helloasso-adhesions' ) . '</strong></p><p>'
				. esc_html__( 'HelloAsso takes no commission from the organization: it lives on a voluntary contribution, added to your basket by default. You can change it, or set it to zero, by clicking “Modifier” (edit) next to its amount before you confirm.', 'kafestudio-helloasso-adhesions' )
				. '</p></div>';
		}
		$html .= sprintf(
			// Largeur maximale selon l'affichage : assets/front.css ; hauteur ajustée ensuite par assets/widget.js.
			'<iframe class="ksha-widget__frame" src="%s" title="%s" width="100%%" height="%d" loading="lazy" allowtransparency="true" scrolling="auto" data-ksha-widget></iframe>',
			esc_url( $widget ),
			esc_attr( $title ),
			$height
		);
		if ( 'formulaire' === $mode ) {
			$html .= '<p class="ksha-widget__fallback"><a href="' . esc_url( WidgetUrl::formPage( $url ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Form not showing? Open it on HelloAsso', 'kafestudio-helloasso-adhesions' ) . '</a></p>';
		}
		return $html . '</div>';
	}
}

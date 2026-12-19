<?php
/**
 * Version gratuite : page « Upgrade to Pro » du menu, qui présente la Pro
 * (fonctions, prix, lien d'achat), rien d'autre. Aucun code de la Pro n'est dans la gratuite.
 *
 * Règles du répertoire WordPress.org respectées :
 * - rien n'est verrouillé : tout ce que contient la version gratuite fonctionne ;
 * - aucun code n'est téléchargé ni installé depuis un autre serveur (règle 8) ;
 * - ni bandeau ni avis promotionnel : la Pro n'est présentée que sur cette page (règle 11) ;
 * - styles dans assets/admin.css, chargé par Admin::assets() sur ces écrans.
 */

namespace KafeStudio\HelloAsso\Admin;

defined( 'ABSPATH' ) || exit;

final class Upgrade {

	public const SLUG = 'ksha-pro';

	/** Produit et plan payant, pour le lien d'achat. */
	private const PRODUCT_ID = '44951';
	private const PLAN_ID    = '79244';

	/** Chargée par le fichier principal quand la version Pro n'est pas là. */
	public static function boot(): void {
		if ( is_admin() ) {
			( new self() )->register();
		}
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ], 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( KSHA_FILE ), [ $this, 'actionLink' ], 20 );
	}

	public static function url( array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/** Page d'achat, dans la langue de l'extension. */
	public static function pricingUrl(): string {
		return 'https://checkout.freemius.com/mode/page/plugin/' . self::PRODUCT_ID . '/plan/' . self::PLAN_ID
			. '/?billing_cycle=annual&currency=eur&language=' . \KafeStudio\HelloAsso\Wp\I18n::lang();
	}

	public function menu(): void {
		add_submenu_page(
			Admin::MENU,
			__( 'Kafé Memberships for HelloAsso Pro', 'kafestudio-helloasso-adhesions' ),
			__( 'Upgrade to Pro', 'kafestudio-helloasso-adhesions' ),
			Admin::capability(),
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	public function actionLink( array $links ): array {
		$links[] = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Upgrade to Pro', 'kafestudio-helloasso-adhesions' ) . '</a>';
		return $links;
	}

	// ------------------------------------------------------------------ page

	public function render(): void {
		?>
		<div class="wrap ksha-up">
			<h1><?php esc_html_e( 'Kafé Memberships for HelloAsso Pro', 'kafestudio-helloasso-adhesions' ); ?></h1>

			<div class="ksha-up__hero">
				<h2><?php esc_html_e( 'Your up-to-date members finally get their own space on your site', 'kafestudio-helloasso-adhesions' ); ?></h2>
				<p><?php esc_html_e( 'The free version already knows who is up to date with their membership fee. The Pro version puts it to use: only up-to-date members log in, read the pages and download the documents reserved for them. Latecomers get a reminder before their membership ends, without any volunteer having to think about it.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<ul class="ksha-up__prices">
					<li><?php esc_html_e( '€49 a year for 1 site', 'kafestudio-helloasso-adhesions' ); ?></li>
					<li><?php esc_html_e( '€119 a year for 5 sites', 'kafestudio-helloasso-adhesions' ); ?></li>
					<li><?php esc_html_e( '€290 a year for unlimited sites', 'kafestudio-helloasso-adhesions' ); ?></li>
				</ul>
				<p class="ksha-up__price"><?php esc_html_e( 'Updates and support included.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( self::pricingUrl() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See prices and buy', 'kafestudio-helloasso-adhesions' ); ?></a>
			</div>

			<div class="ksha-up__cols">
				<section class="ksha-up__card">
					<h3><?php esc_html_e( 'What the Pro version adds', 'kafestudio-helloasso-adhesions' ); ?></h3>
					<ul class="ksha-up__list">
						<li><?php esc_html_e( 'Member area: each member logs in with a simple link received by email, with no password to remember, and finds their membership and their card.', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'Pages, posts and documents reserved for up-to-date members: just tick a box.', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'Automatic renewal reminders by email, before and after the end date, with the link to your HelloAsso form.', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'Member directory, visible only to members, with their consent.', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'Export for your federation or insurer (spreadsheet), with the right columns.', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'A step-by-step setup guide to get everything in place.', 'kafestudio-helloasso-adhesions' ); ?></li>
					</ul>
				</section>
				<section class="ksha-up__card">
					<h3><?php esc_html_e( 'Already included in your free version', 'kafestudio-helloasso-adhesions' ); ?></h3>
					<ul class="ksha-up__list ksha-up__list--free">
						<li><?php esc_html_e( 'HelloAsso forms and event tickets in your pages', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'Members synced automatically', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'New memberships in real time', 'kafestudio-helloasso-adhesions' ); ?></li>
						<li><?php esc_html_e( 'List of up-to-date members, history for each person', 'kafestudio-helloasso-adhesions' ); ?></li>
					</ul>
					<p class="description"><?php esc_html_e( 'None of this goes away: the Pro version installs over this one and keeps your members and your settings.', 'kafestudio-helloasso-adhesions' ); ?></p>
				</section>
			</div>

			<section class="ksha-up__card ksha-up__install">
				<h3><?php esc_html_e( 'After your purchase', 'kafestudio-helloasso-adhesions' ); ?></h3>
				<ol class="ksha-up__steps">
					<li>
						<strong><?php esc_html_e( 'Download the Pro version', 'kafestudio-helloasso-adhesions' ); ?></strong>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: address of the customer area */
								__( 'The link is in the email you received after your purchase, or in your <a href="%s" target="_blank" rel="noopener">customer area</a>.', 'kafestudio-helloasso-adhesions' ),
								'https://users.freemius.com/'
							),
							[ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ]
						);
						?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Install it in place of this one', 'kafestudio-helloasso-adhesions' ); ?></strong>
						<?php esc_html_e( 'Plugins › Add New Plugin › Upload Plugin, then “Replace current with uploaded”. Your members and settings are kept.', 'kafestudio-helloasso-adhesions' ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Activate the Pro version', 'kafestudio-helloasso-adhesions' ); ?></strong>
						<?php esc_html_e( 'The Pro version asks for the key received by email, then a setup guide helps you open your member area.', 'kafestudio-helloasso-adhesions' ); ?>
					</li>
				</ol>
				<p class="ksha-up__warn">
					<?php esc_html_e( 'Do not delete this plugin before installing the Pro version: replace it. If the option “Delete the members and the settings when the plugin is deleted” is ticked, deleting it would erase your list.', 'kafestudio-helloasso-adhesions' ); ?>
				</p>
			</section>
		</div>
		<?php
	}
}

<?php
/**
 * Page « Afficher un formulaire » : comment mettre un formulaire HelloAsso dans une
 * page, avec les codes prêts à copier pour chaque formulaire de l'association.
 */

namespace KafeStudio\HelloAsso\Admin;

use KafeStudio\HelloAsso\Api\ApiException;
use KafeStudio\HelloAsso\Front\Embed;
use KafeStudio\HelloAsso\Front\WidgetUrl;
use KafeStudio\HelloAsso\Wp\FormsCatalog;
use KafeStudio\HelloAsso\Wp\Settings;

defined( 'ABSPATH' ) || exit;

final class FormsPage {

	public function render(): void {
		?>
		<div class="wrap ksha">
			<h1><?php esc_html_e( 'Display a HelloAsso form', 'kafestudio-helloasso-adhesions' ); ?></h1>
			<?php Admin::notice(); ?>

			<section class="ksha-card">
				<h2><?php esc_html_e( 'In the page editor', 'kafestudio-helloasso-adhesions' ); ?></h2>
				<ol class="ksha-guide__list">
					<li><?php esc_html_e( 'Open the page where the form should appear (for example “Join us”).', 'kafestudio-helloasso-adhesions' ); ?></li>
					<li><?php echo wp_kses( __( 'Add the <strong>HelloAsso form</strong> block (+ button, then type “HelloAsso”).', 'kafestudio-helloasso-adhesions' ), [ 'strong' => [] ] ); ?></li>
					<li><?php esc_html_e( 'Choose the form from the list, or paste the address of its HelloAsso page.', 'kafestudio-helloasso-adhesions' ); ?></li>
					<li><?php esc_html_e( 'In the right-hand panel, choose the display: full form, button or card.', 'kafestudio-helloasso-adhesions' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'The full form adjusts to the height of its content by itself: no scroll bar in the page. Payment stays with HelloAsso: no bank details go through your site.', 'kafestudio-helloasso-adhesions' ); ?></p>
			</section>

			<section class="ksha-card">
				<h2><?php esc_html_e( 'Your forms', 'kafestudio-helloasso-adhesions' ); ?></h2>
				<p><?php esc_html_e( 'With another page builder (Elementor, Divi…), paste the shortcode into a “Shortcode” or “Text” module.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<?php $this->catalog(); ?>
			</section>

			<section class="ksha-card">
				<h2><?php esc_html_e( 'Make a shortcode', 'kafestudio-helloasso-adhesions' ); ?></h2>
				<p><label for="ksha-gen-url"><?php esc_html_e( 'Address of the form\'s HelloAsso page', 'kafestudio-helloasso-adhesions' ); ?></label><br>
					<input type="url" id="ksha-gen-url" class="large-text code" placeholder="https://www.helloasso.com/associations/mon-club/adhesions/adhesion-2026-2027"></p>
				<p><label for="ksha-gen-mode"><?php echo esc_html_x( 'Display', 'how the HelloAsso form is shown', 'kafestudio-helloasso-adhesions' ); ?></label><br>
					<select id="ksha-gen-mode">
						<?php foreach ( WidgetUrl::labels() as $mode => $label ) : ?>
							<option value="<?php echo esc_attr( $mode ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label><input type="checkbox" id="ksha-gen-tip"> <?php esc_html_e( 'Explain the voluntary contribution to HelloAsso', 'kafestudio-helloasso-adhesions' ); ?></label>
				</p>
				<div class="ksha-copy">
					<input type="text" id="ksha-gen-out" class="large-text code" readonly data-ksha-generator="<?php echo esc_attr( Embed::SHORTCODE ); ?>">
					<button type="button" class="button" data-ksha-copy="ksha-gen-out"><?php esc_html_e( 'Copy', 'kafestudio-helloasso-adhesions' ); ?></button>
					<span class="ksha-copied" hidden><?php esc_html_e( 'Copied.', 'kafestudio-helloasso-adhesions' ); ?></span>
				</div>
				<p class="ksha-error" id="ksha-gen-error" hidden><?php esc_html_e( 'This address is not the address of a HelloAsso form. It looks like: https://www.helloasso.com/associations/…/…/…', 'kafestudio-helloasso-adhesions' ); ?></p>
			</section>
		</div>
		<?php
	}

	private function catalog(): void {
		if ( ! Settings::isConnected() ) {
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'Connect your HelloAsso account to see all your forms here, with their code ready to copy.', 'kafestudio-helloasso-adhesions' ),
				esc_url( Admin::url( Admin::CONNECTION ) ),
				esc_html__( 'Connect HelloAsso', 'kafestudio-helloasso-adhesions' )
			);
			return;
		}
		try {
			$forms = FormsCatalog::fetch();
		} catch ( ApiException $e ) {
			echo '<p class="ksha-error">' . esc_html( Admin::diagnose( $e ) ) . '</p>';
			return;
		}
		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'No forms found on HelloAsso.', 'kafestudio-helloasso-adhesions' ) . '</p>';
		} else {
			echo '<table class="widefat striped ksha-catalog"><thead><tr><th>' . esc_html__( 'Form', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Type', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Shortcode', 'kafestudio-helloasso-adhesions' ) . '</th></tr></thead><tbody>';
			foreach ( $forms as $i => $form ) {
				$code = '[' . Embed::SHORTCODE . ' url="' . WidgetUrl::formPage( $form['url'] ) . '"]';
				$open = in_array( $form['state'], [ 'Public', 'Private' ], true );
				printf(
					'<tr><td><strong>%s</strong>%s<br><a href="%s" target="_blank" rel="noopener" class="ksha-muted">%s</a></td><td>%s</td><td><div class="ksha-copy"><input type="text" id="ksha-code-%d" class="large-text code" value="%s" readonly><button type="button" class="button" data-ksha-copy="ksha-code-%d">%s</button><span class="ksha-copied" hidden>%s</span></div></td></tr>',
					esc_html( $form['title'] ),
					$open ? '' : ' <span class="ksha-muted">(' . esc_html__( 'closed or draft', 'kafestudio-helloasso-adhesions' ) . ')</span>',
					esc_url( $form['url'] ),
					esc_html__( 'View on HelloAsso', 'kafestudio-helloasso-adhesions' ),
					esc_html( FormsCatalog::typeLabel( (string) $form['type'] ) ),
					(int) $i,
					esc_attr( $code ),
					(int) $i,
					esc_html__( 'Copy', 'kafestudio-helloasso-adhesions' ),
					esc_html__( 'Copied.', 'kafestudio-helloasso-adhesions' )
				);
			}
			echo '</tbody></table>';
			echo '<p class="description">' . esc_html__( 'Add affichage="bouton" to the code for a simple button, or conseil="oui" for the box about the voluntary contribution.', 'kafestudio-helloasso-adhesions' ) . '</p>';
		}
		Admin::printButton( 'refresh_catalog', __( 'Refresh the list', 'kafestudio-helloasso-adhesions' ) );
	}
}

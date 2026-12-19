<?php
/**
 * Écran « Adhérents » : chiffres clés, liste filtrable, fiche détaillée.
 */

namespace KafeStudio\HelloAsso\Admin;

use KafeStudio\HelloAsso\Domain\ItemMapper;
use KafeStudio\HelloAsso\Storage\MemberRepository;
use KafeStudio\HelloAsso\Sync\FormRules;
use KafeStudio\HelloAsso\Wp\Settings;

defined( 'ABSPATH' ) || exit;

final class MembersPage {

	/** État HelloAsso d'une commande => libellé traduit. */
	private static function states(): array {
		return [
			'Processed'  => _x( 'Paid', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Registered' => _x( 'Entered by the organization', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Waiting'    => _x( 'Payment pending', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Canceled'   => _x( 'Canceled or refunded', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Refused'    => _x( 'Payment refused', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Abandoned'  => _x( 'Abandoned', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Deleted'    => _x( 'Deleted', 'membership state', 'kafestudio-helloasso-adhesions' ),
			'Unknown'    => _x( 'Unknown', 'membership state', 'kafestudio-helloasso-adhesions' ),
		];
	}

	public function render(): void {
		$id = absint( wp_unslash( $_GET['membre'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification -- simple affichage.
		if ( $id ) {
			$this->detail( $id );
			return;
		}
		$counts = ( new MemberRepository() )->counts();
		$status = Settings::syncStatus();
		$table  = new MembersTable();
		$table->prepare_items();
		?>
		<div class="wrap ksha">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Members', 'kafestudio-helloasso-adhesions' ); ?></h1>
			<?php do_action( 'ksha_members_heading_actions' ); ?>
			<hr class="wp-header-end">
			<?php Admin::notice(); ?>

			<div class="ksha-stats">
				<div class="ksha-stat ksha-stat--ok"><span class="ksha-stat__n"><?php echo (int) $counts['current']; ?></span><span class="ksha-stat__l"><?php echo esc_html( _n( 'member up to date', 'members up to date', (int) $counts['current'], 'kafestudio-helloasso-adhesions' ) ); ?></span></div>
				<div class="ksha-stat"><span class="ksha-stat__n"><?php echo (int) $counts['expired']; ?></span><span class="ksha-stat__l"><?php echo esc_html( _n( 'membership expired or unpaid', 'memberships expired or unpaid', (int) $counts['expired'], 'kafestudio-helloasso-adhesions' ) ); ?></span></div>
				<div class="ksha-stat ksha-stat--sync">
					<span class="ksha-stat__l">
						<?php
						if ( ! Settings::isConnected() ) {
							echo '<a href="' . esc_url( Admin::url( Admin::CONNECTION ) ) . '">' . esc_html__( 'Connect HelloAsso', 'kafestudio-helloasso-adhesions' ) . '</a>';
						} elseif ( $status ) {
							echo $status['ok']
								/* translators: %s: when the last sync happened (e.g. "5 mins ago") */
								? esc_html( sprintf( __( 'Synced %s', 'kafestudio-helloasso-adhesions' ), Admin::when( (int) $status['at'] ) ) )
								/* translators: 1: when the sync failed, 2: error message */
								: '<span class="ksha-error">' . esc_html( sprintf( __( 'Sync failed %1$s: %2$s', 'kafestudio-helloasso-adhesions' ), Admin::when( (int) $status['at'] ), $status['error'] ?? '' ) ) . '</span>';
						}
						?>
					</span>
					<?php
					if ( Settings::isConnected() ) {
						Admin::printButton( 'sync_now', __( 'Sync now', 'kafestudio-helloasso-adhesions' ), 'button button-small' );
					}
					?>
				</div>
			</div>

			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::MENU ); ?>">
				<input type="hidden" name="statut" value="<?php echo esc_attr( MembersTable::status() ); ?>">
				<?php $table->search_box( __( 'Search members', 'kafestudio-helloasso-adhesions' ), 'ksha-search' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	private function detail( int $id ): void {
		$repo   = new MemberRepository();
		$member = $repo->find( $id );
		echo '<div class="wrap ksha">';
		echo '<p><a href="' . esc_url( Admin::url() ) . '">← ' . esc_html__( 'All members', 'kafestudio-helloasso-adhesions' ) . '</a></p>';
		if ( ! $member ) {
			echo '<h1>' . esc_html__( 'Member record not found', 'kafestudio-helloasso-adhesions' ) . '</h1></div>';
			return;
		}
		$name   = trim( $member['first_name'] . ' ' . $member['last_name'] );
		$today  = MemberRepository::today();
		$titles = Settings::formTitles();
		$states = self::states();
		echo '<h1>' . esc_html( $name ) . ' ' . wp_kses_post( MembersTable::badge( (string) ( $member['paid_until'] ?? '' ), $today ) ) . '</h1>';
		Admin::notice();

		$rows = [
			__( 'Email', 'kafestudio-helloasso-adhesions' )         => '' !== $member['email'] ? '<a href="mailto:' . esc_attr( $member['email'] ) . '">' . esc_html( $member['email'] ) . '</a>' : '—',
			__( 'Phone', 'kafestudio-helloasso-adhesions' )         => esc_html( $member['phone'] ?: '—' ),
			__( 'Date of birth', 'kafestudio-helloasso-adhesions' ) => esc_html( $member['birth_date'] ? FormRules::displayDate( (string) $member['birth_date'] ) : '—' ),
			__( 'Address', 'kafestudio-helloasso-adhesions' )       => esc_html( trim( $member['address'] . ' ' . $member['zip_code'] . ' ' . $member['city'] ) ?: '—' ),
			__( 'Membership valid until', 'kafestudio-helloasso-adhesions' ) => esc_html( $member['paid_until'] ? FormRules::displayDate( (string) $member['paid_until'] ) : '—' ),
		];
		if ( '' !== $member['card_url'] ) {
			$rows[ __( 'Membership card', 'kafestudio-helloasso-adhesions' ) ] = '<a href="' . esc_url( $member['card_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on HelloAsso', 'kafestudio-helloasso-adhesions' ) . '</a>';
		}
		echo '<section class="ksha-card"><table class="ksha-facts">';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
		}
		echo '</table>';
		/** Crochet pour ajouter des informations à la fiche. */
		do_action( 'ksha_member_detail', $member );
		echo '</section>';

		echo '<h2>' . esc_html__( 'Memberships', 'kafestudio-helloasso-adhesions' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Form and option', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Amount', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Valid', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html_x( 'Status', 'payment state', 'kafestudio-helloasso-adhesions' ) . '</th><th>' . esc_html__( 'Form answers', 'kafestudio-helloasso-adhesions' ) . '</th></tr></thead><tbody>';
		foreach ( $repo->memberships( $id ) as $m ) {
			$fields = '';
			foreach ( $m['custom_fields'] as $q => $a ) {
				/* translators: %s: question of the HelloAsso form, followed by the answer */
				$fields .= '<div><span class="ksha-muted">' . esc_html( sprintf( __( '%s:', 'kafestudio-helloasso-adhesions' ), (string) $q ) ) . '</span> ' . esc_html( (string) $a ) . '</div>';
			}
			/* translators: %s: name of the person who paid */
			$payer = '' !== $m['payer_name'] && $m['payer_name'] !== $name ? '<br><span class="ksha-muted">' . esc_html( sprintf( __( 'paid by %s', 'kafestudio-helloasso-adhesions' ), $m['payer_name'] ) ) . '</span>' : '';
			printf(
				'<tr><td>%s</td><td>%s<br><span class="ksha-muted">%s</span>%s</td><td>%s</td><td>%s → %s</td><td>%s</td><td>%s</td></tr>',
				esc_html( FormRules::displayDate( substr( (string) $m['order_date'], 0, 10 ) ) ),
				esc_html( $titles[ $m['form_slug'] ] ?? $m['form_slug'] ),
				esc_html( $m['tier_name'] ),
				wp_kses_post( $payer ),
				esc_html( MembersTable::money( (int) $m['amount'] ) ),
				esc_html( FormRules::displayDate( (string) $m['valid_from'] ) ),
				esc_html( FormRules::displayDate( (string) $m['valid_until'] ) ),
				ItemMapper::isValidState( $m['state'] ) ? esc_html( $states[ $m['state'] ] ) : '<span class="ksha-error">' . esc_html( $states[ $m['state'] ] ?? $m['state'] ) . '</span>',
				wp_kses_post( $fields ?: '—' )
			);
		}
		echo '</tbody></table>';

		echo '<section class="ksha-card ksha-danger"><h2>' . esc_html__( 'Delete this member record', 'kafestudio-helloasso-adhesions' ) . '</h2><p>' . esc_html__( 'Only do this if the person asks for it (right to erasure). The record disappears from the site and is no longer recreated by syncs; their memberships stay on HelloAsso.', 'kafestudio-helloasso-adhesions' ) . '</p>';
		Admin::printButton( 'delete_member', __( 'Delete permanently', 'kafestudio-helloasso-adhesions' ), 'button button-link-delete', [ 'member' => $id ], __( 'Permanently delete this member record from the site? This cannot be undone.', 'kafestudio-helloasso-adhesions' ) );
		echo '</section></div>';
	}
}

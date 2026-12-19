<?php
/**
 * Données personnelles : branchement sur les outils de WordPress (Outils › Exporter
 * les données personnelles / Effacer les données personnelles) et texte proposé pour
 * la politique de confidentialité.
 */

namespace KafeStudio\HelloAsso\Wp;

use KafeStudio\HelloAsso\Storage\MemberRepository;
use KafeStudio\HelloAsso\Sync\FormRules;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'exporters' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'erasers' ] );
		add_action( 'admin_init', [ $this, 'policy' ] );
	}

	public function exporters( array $exporters ): array {
		$exporters['kafestudio-helloasso-adhesions'] = [
			'exporter_friendly_name' => __( 'Kafé Memberships for HelloAsso', 'kafestudio-helloasso-adhesions' ),
			'callback'               => [ $this, 'export' ],
		];
		return $exporters;
	}

	public function erasers( array $erasers ): array {
		$erasers['kafestudio-helloasso-adhesions'] = [
			'eraser_friendly_name' => __( 'Kafé Memberships for HelloAsso', 'kafestudio-helloasso-adhesions' ),
			'callback'             => [ $this, 'erase' ],
		];
		return $erasers;
	}

	public function export( string $email ): array {
		$repo = new MemberRepository();
		$data = [];
		foreach ( $repo->findByEmail( $email ) as $member ) {
			$fields = [
				[ 'name' => __( 'First name', 'kafestudio-helloasso-adhesions' ), 'value' => $member['first_name'] ],
				[ 'name' => __( 'Last name', 'kafestudio-helloasso-adhesions' ), 'value' => $member['last_name'] ],
				[ 'name' => __( 'Email', 'kafestudio-helloasso-adhesions' ), 'value' => $member['email'] ],
				[ 'name' => __( 'Phone', 'kafestudio-helloasso-adhesions' ), 'value' => $member['phone'] ],
				[ 'name' => __( 'Date of birth', 'kafestudio-helloasso-adhesions' ), 'value' => FormRules::displayDate( (string) $member['birth_date'] ) ],
				[ 'name' => __( 'Address', 'kafestudio-helloasso-adhesions' ), 'value' => trim( $member['address'] . ' ' . $member['zip_code'] . ' ' . $member['city'] ) ],
				[ 'name' => __( 'Membership valid until', 'kafestudio-helloasso-adhesions' ), 'value' => FormRules::displayDate( (string) $member['paid_until'] ) ],
			];
			foreach ( $repo->memberships( (int) $member['id'] ) as $m ) {
				$fields[] = [
					/* translators: %s: date of the membership payment */
					'name'  => sprintf( __( 'Membership of %s', 'kafestudio-helloasso-adhesions' ), FormRules::displayDate( substr( (string) $m['order_date'], 0, 10 ) ) ),
					'value' => $m['tier_name'] . ' — ' . self::money( (int) $m['amount'] ),
				];
			}
			$data[] = [
				'group_id'    => 'ksha-adherent',
				'group_label' => __( 'Member record', 'kafestudio-helloasso-adhesions' ),
				'item_id'     => 'ksha-member-' . $member['id'],
				'data'        => $fields,
			];
		}
		return [ 'data' => $data, 'done' => true ];
	}

	/** Montant en euros dans la langue de l'extension. */
	private static function money( int $cents ): string {
		return I18n::money( $cents );
	}

	public function erase( string $email ): array {
		$repo    = new MemberRepository();
		$removed = 0;
		foreach ( $repo->findByEmail( $email ) as $member ) {
			$repo->delete( (int) $member['id'] );
			$removed++;
		}
		return [
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => $removed ? [ __( 'Member record deleted from the site. Remember to also delete the person in HelloAsso if they ask for it.', 'kafestudio-helloasso-adhesions' ) ] : [],
			'done'           => true,
		];
	}

	public function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Kafé Memberships for HelloAsso', 'kafestudio-helloasso-adhesions' ),
			'<p>' . esc_html__( 'Memberships are paid on HelloAsso. This site keeps a copy to know who is up to date with their membership fee: last name, first name, email, contact details and answers to the questions of the membership form, chosen option, amount and validity dates. This information is only visible to the site administrators. No bank details are received or stored by this site.', 'kafestudio-helloasso-adhesions' ) . '</p>'
		);
	}
}

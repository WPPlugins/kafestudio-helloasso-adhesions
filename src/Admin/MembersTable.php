<?php
/**
 * Tableau des adhérents (écran Adhérents › Liste des adhérents).
 */

namespace KafeStudio\HelloAsso\Admin;

use KafeStudio\HelloAsso\Domain\Validity;
use KafeStudio\HelloAsso\Storage\MemberRepository;
use KafeStudio\HelloAsso\Sync\FormRules;
use KafeStudio\HelloAsso\Wp\I18n;
use KafeStudio\HelloAsso\Wp\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class MembersTable extends \WP_List_Table {

	private string $today;
	private array $formTitles;

	public function __construct() {
		parent::__construct( [ 'singular' => 'adherent', 'plural' => 'adherents', 'ajax' => false ] );
		$this->today      = MemberRepository::today();
		$this->formTitles = Settings::formTitles();
	}

	public function get_columns(): array {
		$columns = [
			'name'       => __( 'Member', 'kafestudio-helloasso-adhesions' ),
			'tier'       => __( 'Option', 'kafestudio-helloasso-adhesions' ),
			'last'       => __( 'Last membership', 'kafestudio-helloasso-adhesions' ),
			'paid_until' => __( 'Valid until', 'kafestudio-helloasso-adhesions' ),
			'status'     => __( 'Status', 'kafestudio-helloasso-adhesions' ),
		];
		/** Colonnes du tableau des adhérents (filtrables). */
		return (array) apply_filters( 'ksha_members_columns', $columns );
	}

	protected function get_sortable_columns(): array {
		return [
			'name'       => [ 'name', false ],
			'last'       => [ 'last_order_date', true ],
			'paid_until' => [ 'paid_until', true ],
		];
	}

	protected function get_views(): array {
		$counts  = ( new MemberRepository() )->counts();
		$current = self::status();
		$labels  = [
			MemberRepository::CURRENT => __( 'Up to date', 'kafestudio-helloasso-adhesions' ),
			MemberRepository::EXPIRED => __( 'Membership expired', 'kafestudio-helloasso-adhesions' ),
			MemberRepository::ALL     => _x( 'All', 'members', 'kafestudio-helloasso-adhesions' ),
		];
		$views = [];
		foreach ( $labels as $key => $label ) {
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( Admin::url( Admin::MENU, [ 'statut' => $key ] ) ),
				$key === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				(int) $counts[ $key ]
			);
		}
		return $views;
	}

	public static function status(): string {
		$status = sanitize_key( wp_unslash( $_GET['statut'] ?? MemberRepository::CURRENT ) ); // phpcs:ignore WordPress.Security.NonceVerification -- filtre d'affichage.
		return in_array( $status, [ MemberRepository::CURRENT, MemberRepository::EXPIRED, MemberRepository::ALL ], true ) ? $status : MemberRepository::CURRENT;
	}

	/** @return array Filtres de l'écran. */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification -- filtres d'affichage.
		return [
			'status'  => self::status(),
			'search'  => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
			'form'    => sanitize_text_field( wp_unslash( $_GET['formulaire'] ?? '' ) ),
			'orderby' => sanitize_key( wp_unslash( $_GET['orderby'] ?? 'name' ) ),
			'order'   => sanitize_key( wp_unslash( $_GET['order'] ?? 'asc' ) ),
		];
		// phpcs:enable
	}

	public function prepare_items(): void {
		$perPage = $this->get_items_per_page( 'ksha_members_per_page', 50 );
		$result  = ( new MemberRepository() )->search( self::filters() + [ 'per_page' => $perPage, 'page' => $this->get_pagenum() ] );
		$this->items = $result['rows'];
		$this->set_pagination_args( [ 'total_items' => $result['total'], 'per_page' => $perPage ] );
		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'name' ];
	}

	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which || ! $this->formTitles ) {
			return;
		}
		$current = self::filters()['form'];
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="ksha-form-filter">' . esc_html__( 'Form', 'kafestudio-helloasso-adhesions' ) . '</label>';
		echo '<select name="formulaire" id="ksha-form-filter"><option value="">' . esc_html__( 'All forms', 'kafestudio-helloasso-adhesions' ) . '</option>';
		foreach ( $this->formTitles as $slug => $title ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $current, $slug, false ), esc_html( $title ) );
		}
		echo '</select>';
		submit_button( __( 'Filter', 'kafestudio-helloasso-adhesions' ), '', 'filter_action', false );
		echo '</div>';
		/** Crochet pour des boutons à côté du filtre. */
		do_action( 'ksha_members_tablenav', self::filters() );
	}

	public function no_items(): void {
		if ( ! Settings::isConnected() ) {
			printf(
				'%s <a href="%s">%s</a>',
				esc_html__( 'No members yet.', 'kafestudio-helloasso-adhesions' ),
				esc_url( Admin::url( Admin::CONNECTION ) ),
				esc_html__( 'Connect your HelloAsso account to get them.', 'kafestudio-helloasso-adhesions' )
			);
			return;
		}
		esc_html_e( 'No members match this search.', 'kafestudio-helloasso-adhesions' );
	}

	protected function column_name( array $item ): string {
		$url  = Admin::url( Admin::MENU, [ 'membre' => (int) $item['id'] ] );
		$name = trim( $item['first_name'] . ' ' . $item['last_name'] );
		$html = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( '' !== $name ? $name : '—' ) . '</a></strong>';
		if ( '' !== $item['email'] ) {
			$html .= '<br><a href="mailto:' . esc_attr( $item['email'] ) . '" class="ksha-muted">' . esc_html( $item['email'] ) . '</a>';
		}
		return $html;
	}

	protected function column_tier( array $item ): string {
		$form = $this->formTitles[ $item['last_form'] ] ?? $item['last_form'];
		return esc_html( (string) $item['last_tier'] ) . ( '' !== $form ? '<br><span class="ksha-muted">' . esc_html( $form ) . '</span>' : '' );
	}

	protected function column_last( array $item ): string {
		if ( empty( $item['last_order_date'] ) ) {
			return '—';
		}
		return esc_html( FormRules::displayDate( substr( (string) $item['last_order_date'], 0, 10 ) ) ) . '<br><span class="ksha-muted">' . esc_html( self::money( (int) $item['last_amount'] ) ) . '</span>';
	}

	protected function column_paid_until( array $item ): string {
		return empty( $item['paid_until'] ) ? '—' : esc_html( FormRules::displayDate( (string) $item['paid_until'] ) );
	}

	protected function column_status( array $item ): string {
		return self::badge( (string) ( $item['paid_until'] ?? '' ), $this->today );
	}

	/** @param array $item */
	protected function column_default( $item, $column_name ) {
		/** Contenu d'une colonne ajoutée par le filtre ksha_members_columns. */
		return wp_kses_post( (string) apply_filters( 'ksha_members_column_' . $column_name, '', $item ) );
	}

	public static function badge( string $paidUntil, string $today ): string {
		if ( '' === $paidUntil ) {
			return '<span class="ksha-badge ksha-badge--none">' . esc_html__( 'No valid payment', 'kafestudio-helloasso-adhesions' ) . '</span>';
		}
		if ( $paidUntil >= $today ) {
			$soon = Validity::FOREVER !== $paidUntil && $paidUntil <= gmdate( 'Y-m-d', strtotime( $today . ' +30 days' ) );
			return '<span class="ksha-badge ksha-badge--ok">' . esc_html__( 'Up to date', 'kafestudio-helloasso-adhesions' ) . '</span>'
				. ( $soon ? '<br><span class="ksha-muted">' . esc_html__( 'renew soon', 'kafestudio-helloasso-adhesions' ) . '</span>' : '' );
		}
		return '<span class="ksha-badge ksha-badge--late">' . esc_html_x( 'Expired', 'membership status', 'kafestudio-helloasso-adhesions' ) . '</span>';
	}

	/** Montant en euros dans la langue de l'extension : « €12.50 », « 12,50 € » (voir Wp\I18n::money). */
	public static function money( int $cents ): string {
		return I18n::money( $cents );
	}
}

<?php
/**
 * Adhérents et adhésions en base WordPress.
 */

namespace KafeStudio\HelloAsso\Storage;

use KafeStudio\HelloAsso\Domain\ItemMapper;
use KafeStudio\HelloAsso\Install\Schema;
use KafeStudio\HelloAsso\Sync\MemberStore;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables propres à l'extension, noms internes.

final class MemberRepository implements MemberStore {

	public const CURRENT = 'current';
	public const EXPIRED = 'expired';
	public const ALL     = 'all';

	public static function today(): string {
		return current_time( 'Y-m-d' );
	}

	/** États valables, prêts pour une clause SQL IN (…). */
	private static function validStates(): string {
		return "'" . implode( "','", ItemMapper::VALID_STATES ) . "'";
	}

	// ------------------------------------------------------------------ écriture

	public function saveMembership( array $m ): array {
		global $wpdb;
		$members     = Schema::members();
		$memberships = Schema::memberships();
		$now         = current_time( 'mysql', true );
		$hash        = sha1( (string) wp_json_encode( $m ) );

		// Adhésion effacée à la demande de la personne (RGPD) : on ne la recrée pas.
		if ( in_array( (int) $m['item_id'], self::erasedItems(), true ) ) {
			return [ 'member_id' => 0, 'status' => 'unchanged' ];
		}

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, member_id, hash FROM %i WHERE item_id = %d", $memberships, $m['item_id'] ), ARRAY_A );
		if ( $existing && $existing['hash'] === $hash ) {
			return [ 'member_id' => (int) $existing['member_id'], 'status' => 'unchanged' ];
		}

		// Une adhésion déjà connue garde sa fiche, même si le nom a été corrigé chez HelloAsso.
		$memberId = $existing ? (int) $existing['member_id'] : $this->findOrCreateMember( $m, $now );

		$row = [
			'item_id'       => $m['item_id'],
			'order_id'      => $m['order_id'],
			'member_id'     => $memberId,
			'form_slug'     => $m['form_slug'],
			'tier_name'     => $m['tier_name'],
			'tier_id'       => $m['tier_id'],
			'amount'        => $m['amount'],
			'state'         => $m['state'],
			'order_date'    => $m['order_date'],
			'valid_from'    => $m['valid_from'],
			'valid_until'   => $m['valid_until'],
			'payer_name'    => $m['payer_name'],
			'payer_email'   => $m['payer_email'],
			'custom_fields' => (string) wp_json_encode( $m['custom_fields'], JSON_UNESCAPED_UNICODE ),
			'card_url'      => $m['card_url'],
			'hash'          => $hash,
			'synced_at'     => $now,
		];
		if ( $existing ) {
			$wpdb->update( $memberships, $row, [ 'id' => (int) $existing['id'] ] );
		} else {
			$wpdb->insert( $memberships, $row );
		}

		$this->refreshMember( $memberId, $m );
		$status = $existing ? 'updated' : 'created';

		/**
		 * Une adhésion vient d'être créée ou modifiée (crochet pour d'autres extensions).
		 *
		 * @param int    $memberId Fiche de l'adhérent.
		 * @param string $status   created ou updated.
		 * @param array  $m        Adhésion (voir ItemMapper::map).
		 */
		do_action( 'ksha_membership_saved', $memberId, $status, $m );
		return [ 'member_id' => $memberId, 'status' => $status ];
	}

	private function findOrCreateMember( array $m, string $now ): int {
		global $wpdb;
		$table = Schema::members();
		$key   = ItemMapper::memberKey( $m['first_name'], $m['last_name'], $m['email'] );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE member_key = %s", $table, $key ) );
		if ( $id ) {
			return $id;
		}
		$wpdb->insert(
			$table,
			[
				'member_key' => $key,
				'first_name' => $m['first_name'],
				'last_name'  => $m['last_name'],
				'email'      => $m['email'],
				'created_at' => $now,
				'updated_at' => $now,
			]
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Recalcule le résumé de la fiche : fin de la meilleure adhésion valable, dernière
	 * formule, et coordonnées de l'adhésion la plus récente (si elles sont renseignées).
	 */
	private function refreshMember( int $memberId, array $m ): void {
		global $wpdb;
		$memberships = Schema::memberships();
		$valid       = self::validStates();

		$paidUntil = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(valid_until) FROM %i WHERE member_id = %d AND state IN ($valid)", $memberships, $memberId ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- liste fixe d'états (ItemMapper::VALID_STATES), aucune donnée saisie.
		$last      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE member_id = %d ORDER BY (state IN ($valid)) DESC, order_date DESC LIMIT 1", $memberships, $memberId ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- liste fixe d'états (ItemMapper::VALID_STATES), aucune donnée saisie.

		$data = [
			'paid_until'      => $paidUntil ?: null,
			'last_order_date' => $last['order_date'] ?? null,
			'last_tier'       => (string) ( $last['tier_name'] ?? '' ),
			'last_form'       => (string) ( $last['form_slug'] ?? '' ),
			'last_amount'     => (int) ( $last['amount'] ?? 0 ),
			'card_url'        => (string) ( $last['card_url'] ?? '' ),
			'updated_at'      => current_time( 'mysql', true ),
		];
		// Coordonnées : seulement si cette adhésion est la plus récente.
		if ( $last && (int) $last['item_id'] === (int) $m['item_id'] ) {
			foreach ( [ 'phone', 'address', 'zip_code', 'city', 'country' ] as $field ) {
				if ( '' !== (string) $m[ $field ] ) {
					$data[ $field ] = $m[ $field ];
				}
			}
			if ( '' !== $m['birth_date'] ) {
				$data['birth_date'] = $m['birth_date'];
			}
		}
		$wpdb->update( Schema::members(), $data, [ 'id' => $memberId ] );
	}

	// ------------------------------------------------------------------ lecture

	/** @return array{current:int,expired:int,all:int} */
	public function counts(): array {
		global $wpdb;
		$table = Schema::members();
		$today = self::today();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS total, SUM(paid_until >= %s) AS current FROM %i',
				$today,
				$table
			),
			ARRAY_A
		);
		$all     = (int) ( $row['total'] ?? 0 );
		$current = (int) ( $row['current'] ?? 0 );
		return [ self::CURRENT => $current, self::EXPIRED => $all - $current, self::ALL => $all ];
	}

	/**
	 * @param array{status?:string,search?:string,form?:string,orderby?:string,order?:string,per_page?:int,page?:int} $args
	 * @return array{rows:list<array>,total:int}
	 */
	public function search( array $args = [] ): array {
		global $wpdb;
		$table = Schema::members();
		[ $where, $params ] = $this->where( $args );

		$orderable = [ 'name' => 'last_name %1$s, first_name %1$s', 'paid_until' => 'paid_until %1$s, last_name ASC', 'last_order_date' => 'last_order_date %1$s' ];
		$orderby   = $orderable[ $args['orderby'] ?? '' ] ?? $orderable['name'];
		$order     = 'desc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'DESC' : 'ASC';
		$perPage   = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$offset    = max( 0, ( (int) ( $args['page'] ?? 1 ) - 1 ) * $perPage );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", array_merge( [ $table ], $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- clauses fixes construites par where(), valeurs passées en paramètres.
		$sql   = "SELECT * FROM %i WHERE $where ORDER BY " . sprintf( $orderby, $order ) . ' LIMIT %d OFFSET %d';
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $table ], $params, [ $perPage, $offset ] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- clauses fixes construites par where(), valeurs passées en paramètres.
		return [ 'rows' => $rows ?: [], 'total' => $total ];
	}

	/** @return array{0:string,1:list<scalar>} */
	private function where( array $args ): array {
		global $wpdb;
		$where  = [ '1=1' ];
		$params = [];
		$today  = (string) ( $args['date'] ?? self::today() );
		$status = (string) ( $args['status'] ?? self::ALL );
		if ( self::CURRENT === $status ) {
			$where[]  = 'paid_until >= %s';
			$params[] = $today;
		} elseif ( self::EXPIRED === $status ) {
			$where[]  = '(paid_until IS NULL OR paid_until < %s)';
			$params[] = $today;
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(first_name LIKE %s OR last_name LIKE %s OR email LIKE %s OR CONCAT(first_name, " ", last_name) LIKE %s)';
			$params   = array_merge( $params, [ $like, $like, $like, $like ] );
		}
		$form = (string) ( $args['form'] ?? '' );
		if ( '' !== $form ) {
			$memberships = Schema::memberships();
			$where[]     = 'id IN (SELECT member_id FROM %i WHERE form_slug = %s)';
			$params[]    = $memberships;
			$params[]    = $form;
		}
		return [ implode( ' AND ', $where ), $params ];
	}

	public function find( int $id ): ?array {
		global $wpdb;
		$table = Schema::members();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, $id ), ARRAY_A );
		return $row ?: null;
	}

	/** @return list<array> */
	public function findByEmail( string $email ): array {
		global $wpdb;
		$table = Schema::members();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE email = %s ORDER BY paid_until DESC", $table, strtolower( trim( $email ) ) ), ARRAY_A ) ?: [];
	}

	/** @return list<array> Historique des adhésions d'une fiche, la plus récente d'abord. */
	public function memberships( int $memberId ): array {
		global $wpdb;
		$table = Schema::memberships();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE member_id = %d ORDER BY order_date DESC", $table, $memberId ), ARRAY_A ) ?: [];
		foreach ( $rows as &$row ) {
			$row['custom_fields'] = json_decode( (string) $row['custom_fields'], true ) ?: [];
		}
		return $rows;
	}

	// ------------------------------------------------------------------ données personnelles (RGPD)

	private const ERASED = 'ksha_erased_items';

	/** @return list<int> Numéros d'articles HelloAsso effacés (aucune donnée personnelle). */
	public static function erasedItems(): array {
		return array_map( 'intval', (array) get_option( self::ERASED, [] ) );
	}

	/**
	 * Efface une fiche et ses adhésions. Les numéros d'articles sont retenus pour que la
	 * synchronisation suivante ne recrée pas la fiche depuis HelloAsso.
	 */
	public function delete( int $memberId ): void {
		global $wpdb;
		$table = Schema::memberships();
		$items = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM %i WHERE member_id = %d", $table, $memberId ) ) );
		update_option( self::ERASED, array_values( array_unique( array_merge( self::erasedItems(), $items ) ) ), false );
		$wpdb->delete( Schema::memberships(), [ 'member_id' => $memberId ] );
		$wpdb->delete( Schema::members(), [ 'id' => $memberId ] );
		do_action( 'ksha_member_deleted', $memberId );
	}
}

<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Individual tickets (one per guest): codes, table assignment, check-in.
 */
final class Tickets {

	/**
	 * Called inside the event lock from Orders::create().
	 *
	 * @param string[] $guests
	 */
	public static function create_for_order( $event, int $order_id, int $qty, array $guests ): void {
		global $wpdb;
		$t = Install::table( 'tickets' );

		// Ticket numbers are never reused, so numbers of cancelled tickets stay unique (raffles).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$next = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(ticket_number), 0) FROM {$t} WHERE event_id = %d", $event->id ) );

		for ( $i = 0; $i < $qty; $i++ ) {
			for ( $attempt = 0; $attempt < 10; $attempt++ ) {
				$ok = $wpdb->insert(
					$t,
					array(
						'order_id'      => $order_id,
						'event_id'      => (int) $event->id,
						'ticket_number' => $next,
						'code'          => TicketCode::generate(),
						'guest_name'    => $guests[ $i ] ?? '',
						'status'        => 'active',
					)
				);
				if ( $ok ) {
					break;
				}
			}
			++$next;
		}
	}

	/**
	 * @return object[]
	 */
	public static function for_order( int $order_id ): array {
		global $wpdb;
		$t = Install::table( 'tickets' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY ticket_number ASC", $order_id ) );
		return array_map( array( self::class, 'cast' ), $rows ?: array() );
	}

	/**
	 * Active tickets of an event joined with order and table data.
	 *
	 * @param bool $paid_only Only tickets of paid orders.
	 * @return object[]
	 */
	public static function for_event( int $event_id, bool $paid_only = false ): array {
		global $wpdb;
		$t   = Install::table( 'tickets' );
		$o   = Install::table( 'orders' );
		$tb  = Install::table( 'tables' );
		$sql = "SELECT t.*, o.buyer_name, o.vs, o.status AS order_status, o.seating_note, o.quantity AS order_quantity, tb.name AS table_name
			FROM {$t} t
			JOIN {$o} o ON o.id = t.order_id
			LEFT JOIN {$tb} tb ON tb.id = t.table_id
			WHERE t.event_id = %d AND t.status = 'active'" . ( $paid_only ? " AND o.status = 'paid'" : " AND o.status IN ('paid','pending')" ) . '
			ORDER BY t.order_id ASC, t.ticket_number ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $event_id ) );
		return array_map( array( self::class, 'cast' ), $rows ?: array() );
	}

	/**
	 * @return object|null Ticket with order/table data.
	 */
	public static function get_by_code( string $code ) {
		global $wpdb;
		$t  = Install::table( 'tickets' );
		$o  = Install::table( 'orders' );
		$tb = Install::table( 'tables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT t.*, o.buyer_name, o.vs, o.status AS order_status, o.quantity AS order_quantity, tb.name AS table_name
				FROM {$t} t JOIN {$o} o ON o.id = t.order_id LEFT JOIN {$tb} tb ON tb.id = t.table_id
				WHERE t.code = %s LIMIT 1",
				$code
			)
		);
		return $row ? self::cast( $row ) : null;
	}

	public static function set_status_for_order( int $order_id, string $status ): void {
		global $wpdb;
		$data = array( 'status' => $status );
		if ( 'void' === $status ) {
			$data['table_id'] = null;
		}
		$wpdb->update( Install::table( 'tickets' ), $data, array( 'order_id' => $order_id ) );
	}

	/**
	 * Assign tickets to a table (null = unassign). Only tickets of the given event are touched.
	 *
	 * @param int[] $ticket_ids
	 */
	public static function assign_table( int $event_id, array $ticket_ids, ?int $table_id ): int {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ticket_ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$t            = Install::table( 'tickets' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table_sql    = null === $table_id ? 'NULL' : (string) (int) $table_id;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET table_id = {$table_sql} WHERE event_id = %d AND id IN ({$placeholders})", array_merge( array( $event_id ), $ids ) ) );
	}

	/**
	 * @param array<int,string> $names ticket_id => guest name.
	 */
	public static function rename( int $order_id, array $names ): void {
		global $wpdb;
		foreach ( $names as $ticket_id => $name ) {
			$wpdb->update(
				Install::table( 'tickets' ),
				array( 'guest_name' => sanitize_text_field( (string) $name ) ),
				array(
					'id'       => (int) $ticket_id,
					'order_id' => $order_id,
				)
			);
		}
	}

	/**
	 * Atomically check a ticket in.
	 *
	 * @param string|null $at UTC datetime (for offline check-ins synced later).
	 * @return bool True if this call checked the ticket in, false if it already was.
	 */
	public static function check_in( int $ticket_id, int $user_id, ?string $at = null ): bool {
		global $wpdb;
		$t = Install::table( 'tickets' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t} SET checked_in_at = %s, checked_in_by = %d WHERE id = %d AND checked_in_at IS NULL",
				$at ?: current_time( 'mysql', true ),
				$user_id,
				$ticket_id
			)
		);
	}

	public static function undo_check_in( int $ticket_id ): void {
		global $wpdb;
		$wpdb->update(
			Install::table( 'tickets' ),
			array(
				'checked_in_at' => null,
				'checked_in_by' => null,
			),
			array( 'id' => $ticket_id )
		);
	}

	/**
	 * @return array{0:int,1:int} [checked-in tickets of the order, all active tickets of the order]
	 */
	public static function order_progress( int $order_id ): array {
		global $wpdb;
		$t = Install::table( 'tickets' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(checked_in_at IS NOT NULL) AS checked FROM {$t} WHERE order_id = %d AND status = 'active'", $order_id ) );
		return array( (int) ( $row->checked ?? 0 ), (int) ( $row->total ?? 0 ) );
	}

	/**
	 * Display name of a guest – falls back to "Host (buyer name)".
	 */
	public static function label( $ticket, $order = null ): string {
		if ( '' !== trim( (string) $ticket->guest_name ) ) {
			return $ticket->guest_name;
		}
		$buyer = $order ? $order->buyer_name : ( $ticket->buyer_name ?? '' );
		return 'Host – ' . $buyer;
	}

	public static function number( $ticket ): string {
		return str_pad( (string) $ticket->ticket_number, 3, '0', STR_PAD_LEFT );
	}

	public static function payload( $ticket ): string {
		return TicketCode::payload( $ticket->code, Settings::secret() );
	}

	private static function cast( $row ) {
		foreach ( array( 'id', 'order_id', 'event_id', 'ticket_number' ) as $f ) {
			$row->$f = (int) $row->$f;
		}
		$row->table_id = null === $row->table_id ? null : (int) $row->table_id;
		return $row;
	}
}

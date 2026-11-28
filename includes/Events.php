<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Events and their tables (seating).
 */
final class Events {

	/**
	 * @return object|null
	 */
	public static function get( int $id ) {
		global $wpdb;
		$t = Install::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
		return $row ? self::cast( $row ) : null;
	}

	/**
	 * @return object[]
	 */
	public static function all(): array {
		global $wpdb;
		$t = Install::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY event_start DESC, id DESC" );
		return array_map( array( self::class, 'cast' ), $rows ?: array() );
	}

	/**
	 * Upcoming (or most recent) event – used as default on the check-in screen.
	 *
	 * @return object|null
	 */
	public static function default_event() {
		$events = self::all();
		if ( ! $events ) {
			return null;
		}
		$today    = wp_date( 'Y-m-d 00:00:00' );
		$upcoming = array_filter(
			$events,
			static function ( $e ) use ( $today ) {
				return $e->event_start && $e->event_start >= $today;
			}
		);
		if ( $upcoming ) {
			usort(
				$upcoming,
				static function ( $a, $b ) {
					return strcmp( $a->event_start, $b->event_start );
				}
			);
			return $upcoming[0];
		}
		return $events[0];
	}

	/**
	 * @param array<string,mixed> $data
	 */
	public static function save( array $data, int $id = 0 ): int {
		global $wpdb;
		$t   = Install::table( 'events' );
		$row = array(
			'title'         => sanitize_text_field( (string) ( $data['title'] ?? '' ) ),
			'event_start'   => self::parse_datetime( (string) ( $data['event_start'] ?? '' ) ),
			'venue'         => sanitize_text_field( (string) ( $data['venue'] ?? '' ) ),
			'description'   => wp_kses_post( (string) ( $data['description'] ?? '' ) ),
			'price'         => max( 0, (int) ( $data['price'] ?? 0 ) ),
			'capacity'      => max( 0, (int) ( $data['capacity'] ?? 0 ) ),
			'max_per_order' => max( 1, (int) ( $data['max_per_order'] ?? 12 ) ),
			'hold_days'     => max( 1, (int) ( $data['hold_days'] ?? 5 ) ),
			'sales_open'    => empty( $data['sales_open'] ) ? 0 : 1,
			'allow_bank'    => empty( $data['allow_bank'] ) ? 0 : 1,
			'allow_stripe'  => empty( $data['allow_stripe'] ) ? 0 : 1,
			'page_id'       => max( 0, (int) ( $data['page_id'] ?? 0 ) ),
		);

		if ( $id > 0 ) {
			$wpdb->update( $t, $row, array( 'id' => $id ) );
			return $id;
		}
		$row['created_at'] = current_time( 'mysql', true );
		$wpdb->insert( $t, $row );
		return (int) $wpdb->insert_id;
	}

	public static function set_sales_open( int $id, bool $open ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'events' ), array( 'sales_open' => $open ? 1 : 0 ), array( 'id' => $id ) );
	}

	/**
	 * Number of tickets held by pending or paid orders.
	 */
	public static function tickets_taken( int $event_id ): int {
		global $wpdb;
		$t = Install::table( 'tickets' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE event_id = %d AND status = 'active'", $event_id ) );
	}

	public static function remaining( $event ): int {
		return max( 0, (int) $event->capacity - self::tickets_taken( (int) $event->id ) );
	}

	/**
	 * Aggregated numbers for the admin dashboard.
	 *
	 * @return array<string,int>
	 */
	public static function stats( int $event_id ): array {
		global $wpdb;
		$o = Install::table( 'orders' );
		$k = Install::table( 'tickets' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT status, COUNT(*) AS orders, SUM(quantity) AS tickets, SUM(total) AS total FROM {$o} WHERE event_id = %d GROUP BY status", $event_id )
		);
		$checked = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$k} t JOIN {$o} o ON o.id = t.order_id WHERE t.event_id = %d AND t.status = 'active' AND o.status = 'paid' AND t.checked_in_at IS NOT NULL", $event_id )
		);
		// phpcs:enable

		$stats = array(
			'paid_orders'     => 0,
			'paid_tickets'    => 0,
			'paid_total'      => 0,
			'pending_orders'  => 0,
			'pending_tickets' => 0,
			'pending_total'   => 0,
			'checked_in'      => $checked,
		);
		foreach ( $rows ?: array() as $r ) {
			if ( in_array( $r->status, array( 'paid', 'pending' ), true ) ) {
				$stats[ $r->status . '_orders' ]  = (int) $r->orders;
				$stats[ $r->status . '_tickets' ] = (int) $r->tickets;
				$stats[ $r->status . '_total' ]   = (int) $r->total;
			}
		}
		return $stats;
	}

	/* ------------------------------------------------------------------ Tables */

	/**
	 * @return object[]
	 */
	public static function tables( int $event_id ): array {
		global $wpdb;
		$t = Install::table( 'tables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE event_id = %d ORDER BY sort_order ASC, id ASC", $event_id ) );
		foreach ( $rows ?: array() as $r ) {
			$r->id         = (int) $r->id;
			$r->event_id   = (int) $r->event_id;
			$r->seats      = (int) $r->seats;
			$r->sort_order = (int) $r->sort_order;
		}
		return $rows ?: array();
	}

	public static function add_table( int $event_id, string $name, int $seats ): int {
		global $wpdb;
		$t = Install::table( 'tables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$max = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) FROM {$t} WHERE event_id = %d", $event_id ) );
		$wpdb->insert(
			$t,
			array(
				'event_id'   => $event_id,
				'name'       => sanitize_text_field( $name ),
				'seats'      => max( 0, $seats ),
				'sort_order' => $max + 1,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update_table( int $table_id, string $name, int $seats ): void {
		global $wpdb;
		$wpdb->update(
			Install::table( 'tables' ),
			array(
				'name'  => sanitize_text_field( $name ),
				'seats' => max( 0, $seats ),
			),
			array( 'id' => $table_id )
		);
	}

	/**
	 * Delete a table; its guests become unassigned.
	 */
	public static function delete_table( int $table_id ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'tickets' ), array( 'table_id' => null ), array( 'table_id' => $table_id ) );
		$wpdb->delete( Install::table( 'tables' ), array( 'id' => $table_id ) );
	}

	/**
	 * @return object|null
	 */
	public static function get_table( int $table_id ) {
		global $wpdb;
		$t = Install::table( 'tables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $table_id ) ) ?: null;
	}

	/* ------------------------------------------------------------------ Helpers */

	/**
	 * URL of the public sales page (page with the shortcode).
	 */
	public static function page_url( $event ): string {
		$page_id = $event ? self::page_id( $event ) : 0;
		$url     = $page_id ? get_permalink( $page_id ) : false;
		return $url ?: home_url( '/' );
	}

	/**
	 * Sales page of the event: the configured one, otherwise a published page containing the
	 * shortcode (found automatically and remembered).
	 */
	public static function page_id( $event ): int {
		$configured = (int) ( $event->page_id ?? 0 );
		if ( $configured && 'publish' === get_post_status( $configured ) ) {
			return $configured;
		}
		$found = self::find_shortcode_page( (int) $event->id );
		if ( $found && $found !== $configured ) {
			self::set_page( (int) $event->id, $found );
			$event->page_id = $found;
		}
		return $found;
	}

	public static function set_page( int $event_id, int $page_id ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'events' ), array( 'page_id' => $page_id ), array( 'id' => $event_id ) );
	}

	private static function find_shortcode_page( int $event_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s ORDER BY post_type = 'page' DESC, ID DESC LIMIT 20",
				'%' . $wpdb->esc_like( '[' . Frontend::SHORTCODE ) . '%'
			)
		);
		foreach ( $rows ?: array() as $row ) {
			if ( preg_match_all( '/\[' . Frontend::SHORTCODE . '\b([^\]]*)\]/', $row->post_content, $m ) ) {
				foreach ( $m[1] as $attrs ) {
					$atts = shortcode_parse_atts( $attrs );
					if ( is_array( $atts ) && (int) ( $atts['akce'] ?? 0 ) === $event_id ) {
						return (int) $row->ID;
					}
				}
			}
		}
		return 0;
	}

	public static function format_start( $event ): string {
		if ( empty( $event->event_start ) ) {
			return '';
		}
		$ts = ( new \DateTimeImmutable( $event->event_start, wp_timezone() ) )->getTimestamp();
		return wp_date( 'j. n. Y \v G:i', $ts );
	}

	/**
	 * Erase personal data of all orders for an event (GDPR clean-up after the event).
	 */
	public static function anonymize( int $event_id ): int {
		global $wpdb;
		$o = Install::table( 'orders' );
		$k = Install::table( 'tickets' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->query(
			$wpdb->prepare( "UPDATE {$o} SET buyer_name = 'anonymizováno', email = '', phone = '', seating_note = '', admin_note = '' WHERE event_id = %d", $event_id )
		);
		$wpdb->query( $wpdb->prepare( "UPDATE {$k} SET guest_name = '' WHERE event_id = %d", $event_id ) );
		// phpcs:enable
		return $count;
	}

	private static function parse_datetime( string $value ): ?string {
		$value = trim( str_replace( 'T', ' ', $value ) );
		if ( '' === $value ) {
			return null;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', substr( $value, 0, 16 ), wp_timezone() );
		return $dt ? $dt->format( 'Y-m-d H:i:00' ) : null;
	}

	private static function cast( $row ) {
		foreach ( array( 'id', 'price', 'capacity', 'max_per_order', 'hold_days', 'sales_open', 'allow_bank', 'allow_stripe', 'page_id' ) as $f ) {
			$row->$f = (int) $row->$f;
		}
		return $row;
	}
}

<?php
namespace HostinShop;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Orders: creation (with capacity locking), payment, cancellation, expiry.
 */
final class Orders {

	public const STATUSES = array(
		'pending'   => 'Čeká na platbu',
		'paid'      => 'Zaplaceno',
		'expired'   => 'Propadlo',
		'cancelled' => 'Zrušeno',
	);

	public const METHODS = array(
		'bank'   => 'QR platba / bankovní převod',
		'stripe' => 'Platební karta (Stripe)',
		'cash'   => 'Hotově / jinak (zadáno ručně)',
	);

	/* ------------------------------------------------------------------ Reads */

	/**
	 * @return object|null
	 */
	public static function get( int $id ) {
		return self::get_by( 'id', $id );
	}

	/**
	 * @return object|null
	 */
	public static function get_by_token( string $token ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		return self::get_by( 'token', $token );
	}

	/**
	 * @return object|null
	 */
	public static function get_by_stripe_session( string $session_id ) {
		return '' === $session_id ? null : self::get_by( 'stripe_session_id', $session_id );
	}

	/**
	 * @param array<string,mixed> $filters event_id, status, search.
	 * @return object[]
	 */
	public static function query( array $filters ): array {
		global $wpdb;
		$t      = Install::table( 'orders' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['event_id'] ) ) {
			$where[]  = 'event_id = %d';
			$params[] = (int) $filters['event_id'];
		}
		if ( ! empty( $filters['status'] ) && isset( self::STATUSES[ $filters['status'] ] ) ) {
			$where[]  = 'status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[]  = '(buyer_name LIKE %s OR email LIKE %s OR phone LIKE %s OR vs LIKE %s OR id IN (SELECT order_id FROM ' . Install::table( 'tickets' ) . ' WHERE guest_name LIKE %s OR code LIKE %s))';
			$params   = array_merge( $params, array( $like, $like, $like, $like, $like, str_replace( '-', '', $like ) ) );
		}

		$sql = "SELECT * FROM {$t} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $params ? $wpdb->prepare( $sql, $params ) : $sql );
		return array_map( array( self::class, 'cast' ), $rows ?: array() );
	}

	/**
	 * @return object|null
	 */
	private static function get_by( string $field, $value ) {
		global $wpdb;
		$t      = Install::table( 'orders' );
		$format = 'id' === $field ? '%d' : '%s';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$field} = {$format} LIMIT 1", $value ) );
		return $row ? self::cast( $row ) : null;
	}

	/* ------------------------------------------------------------------ Create */

	/**
	 * Create an order with its tickets.
	 *
	 * @param object              $event
	 * @param array<string,mixed> $input buyer_name, email, phone, quantity, guests[], seating_note, payment_method.
	 * @param array<string,mixed> $opts  admin (bool) – created by admin: ignores open/closed sales and per-order limit;
	 *                                   paid (bool) – mark as paid immediately; override_capacity (bool); send_email (bool).
	 * @return object|WP_Error Order.
	 */
	public static function create( $event, array $input, array $opts = array() ) {
		global $wpdb;

		$admin = ! empty( $opts['admin'] );
		$qty   = (int) ( $input['quantity'] ?? 0 );
		$name  = sanitize_text_field( (string) ( $input['buyer_name'] ?? '' ) );
		$email = sanitize_email( (string) ( $input['email'] ?? '' ) );
		$phone = sanitize_text_field( (string) ( $input['phone'] ?? '' ) );
		$note  = sanitize_textarea_field( (string) ( $input['seating_note'] ?? '' ) );
		$meth  = (string) ( $input['payment_method'] ?? 'bank' );

		$errors = new WP_Error();
		if ( ! $admin && ! $event->sales_open ) {
			$errors->add( 'closed', 'Prodej vstupenek není momentálně otevřen.' );
		}
		if ( '' === $name ) {
			$errors->add( 'name', 'Vyplňte prosím jméno a příjmení.' );
		}
		if ( ! $admin && ! is_email( $email ) ) {
			$errors->add( 'email', 'Vyplňte prosím platný e-mail.' );
		}
		if ( $qty < 1 || ( ! $admin && $qty > (int) $event->max_per_order ) ) {
			$errors->add( 'quantity', sprintf( 'Počet vstupenek musí být 1 až %d.', (int) $event->max_per_order ) );
		}
		if ( ! isset( self::payment_methods( $event, $admin )[ $meth ] ) ) {
			$errors->add( 'payment_method', 'Zvolte prosím způsob platby.' );
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		$guests = array_values( array_map( 'sanitize_text_field', (array) ( $input['guests'] ?? array() ) ) );
		$lock   = 'hs_event_' . (int) $event->id;

		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 15)', $lock ) ) ) {
			return new WP_Error( 'busy', 'Systém je právě vytížený, zkuste to prosím za chvíli znovu.' );
		}

		try {
			$remaining = Events::remaining( $event );
			if ( $qty > $remaining && empty( $opts['override_capacity'] ) ) {
				return new WP_Error(
					'capacity',
					0 === $remaining
						? 'Je nám líto, vstupenky jsou vyprodané.'
						: sprintf( 'Je nám líto, zbývá už jen %d vstupenek.', $remaining )
				);
			}

			$now  = current_time( 'mysql', true );
			$paid = ! empty( $opts['paid'] );
			$wpdb->insert(
				Install::table( 'orders' ),
				array(
					'event_id'       => (int) $event->id,
					'token'          => bin2hex( random_bytes( 16 ) ),
					'buyer_name'     => $name,
					'email'          => $email,
					'phone'          => $phone,
					'quantity'       => $qty,
					'total'          => $qty * (int) $event->price,
					'seating_note'   => $note,
					'payment_method' => $meth,
					'status'         => $paid ? 'paid' : 'pending',
					'admin_note'     => sanitize_textarea_field( (string) ( $input['admin_note'] ?? '' ) ),
					'created_at'     => $now,
					'expires_at'     => $paid ? null : gmdate( 'Y-m-d H:i:s', time() + (int) $event->hold_days * DAY_IN_SECONDS ),
					'paid_at'        => $paid ? $now : null,
				)
			);
			$order_id = (int) $wpdb->insert_id;
			if ( ! $order_id ) {
				return new WP_Error( 'db', 'Objednávku se nepodařilo uložit.' );
			}

			$wpdb->update( Install::table( 'orders' ), array( 'vs' => self::make_vs( $event, $order_id ) ), array( 'id' => $order_id ) );
			Tickets::create_for_order( $event, $order_id, $qty, $guests );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}

		$order = self::get( $order_id );

		if ( ! isset( $opts['send_email'] ) || $opts['send_email'] ) {
			if ( 'paid' === $order->status ) {
				Notifications::tickets( $order );
			} else {
				Notifications::order_received( $order );
			}
		}
		if ( ! $admin ) {
			Notifications::admin_new_order( $order );
		}

		return $order;
	}

	/**
	 * Variable symbol: two digits of event year + zero padded order id, e.g. 2700042.
	 */
	private static function make_vs( $event, int $order_id ): string {
		$year = $event->event_start ? substr( $event->event_start, 2, 2 ) : gmdate( 'y' );
		return $year . str_pad( (string) $order_id, 5, '0', STR_PAD_LEFT );
	}

	/**
	 * Payment methods available for an event.
	 *
	 * @return array<string,string>
	 */
	public static function payment_methods( $event, bool $admin = false ): array {
		$methods = array();
		if ( $event->allow_bank && Settings::iban() ) {
			$methods['bank'] = self::METHODS['bank'];
		}
		if ( $event->allow_stripe && Settings::stripe_ready() ) {
			$methods['stripe'] = self::METHODS['stripe'];
		}
		if ( $admin ) {
			$methods['bank'] = self::METHODS['bank'];
			$methods['cash'] = self::METHODS['cash'];
		}
		return $methods;
	}

	/* ------------------------------------------------------------------ State changes */

	/**
	 * Mark an order as paid. Re-activates tickets of an expired/cancelled order.
	 *
	 * @return bool True when the status changed.
	 */
	public static function mark_paid( $order, string $source = 'admin', string $note = '' ): bool {
		global $wpdb;
		if ( 'paid' === $order->status ) {
			return false;
		}

		$data = array(
			'status'     => 'paid',
			'paid_at'    => current_time( 'mysql', true ),
			'expires_at' => null,
		);
		if ( 'stripe' === $source ) {
			$data['payment_method'] = 'stripe';
		}
		if ( '' !== $note ) {
			$data['admin_note'] = trim( $order->admin_note . "\n" . $note );
		}

		// Only transition from the status we have seen (avoids double processing).
		$updated = $wpdb->update( Install::table( 'orders' ), $data, array( 'id' => $order->id, 'status' => $order->status ) );
		if ( ! $updated ) {
			return false;
		}
		if ( in_array( $order->status, array( 'expired', 'cancelled' ), true ) ) {
			Tickets::set_status_for_order( (int) $order->id, 'active' );
		}

		$fresh = self::get( (int) $order->id );
		Notifications::tickets( $fresh );
		Notifications::admin_paid( $fresh, $source );
		return true;
	}

	public static function cancel( $order, bool $notify = true ): bool {
		return self::close( $order, 'cancelled', $notify );
	}

	public static function expire( $order ): bool {
		return self::close( $order, 'expired', true );
	}

	private static function close( $order, string $status, bool $notify ): bool {
		global $wpdb;
		if ( in_array( $order->status, array( 'cancelled', 'expired' ), true ) ) {
			return false;
		}
		$updated = $wpdb->update( Install::table( 'orders' ), array( 'status' => $status ), array( 'id' => $order->id, 'status' => $order->status ) );
		if ( ! $updated ) {
			return false;
		}
		Tickets::set_status_for_order( (int) $order->id, 'void' );
		if ( $notify ) {
			$fresh = self::get( (int) $order->id );
			if ( 'expired' === $status ) {
				Notifications::expired( $fresh );
			} else {
				Notifications::cancelled( $fresh );
			}
		}
		return true;
	}

	/**
	 * Extend the payment deadline of a pending order by N days from now (or from the current deadline if later).
	 */
	public static function extend( $order, int $days ): void {
		global $wpdb;
		$base = max( time(), $order->expires_at ? strtotime( $order->expires_at . ' UTC' ) : 0 );
		$wpdb->update(
			Install::table( 'orders' ),
			array(
				'expires_at'       => gmdate( 'Y-m-d H:i:s', $base + $days * DAY_IN_SECONDS ),
				'reminder_sent_at' => null,
			),
			array( 'id' => $order->id )
		);
	}

	/**
	 * @param array<string,mixed> $data buyer_name, email, phone, seating_note, admin_note.
	 */
	public static function update_details( int $order_id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Install::table( 'orders' ),
			array(
				'buyer_name'   => sanitize_text_field( (string) ( $data['buyer_name'] ?? '' ) ),
				'email'        => sanitize_email( (string) ( $data['email'] ?? '' ) ),
				'phone'        => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
				'seating_note' => sanitize_textarea_field( (string) ( $data['seating_note'] ?? '' ) ),
				'admin_note'   => sanitize_textarea_field( (string) ( $data['admin_note'] ?? '' ) ),
			),
			array( 'id' => $order_id )
		);
	}

	public static function append_note( $order, string $note ): void {
		global $wpdb;
		$wpdb->update(
			Install::table( 'orders' ),
			array( 'admin_note' => trim( (string) $order->admin_note . "\n" . gmdate( 'Y-m-d H:i' ) . ' UTC: ' . $note ) ),
			array( 'id' => $order->id )
		);
	}

	public static function set_stripe_session( int $order_id, string $session_id ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'orders' ), array( 'stripe_session_id' => $session_id ), array( 'id' => $order_id ) );
	}

	public static function mark_reminder_sent( int $order_id ): void {
		global $wpdb;
		$wpdb->update( Install::table( 'orders' ), array( 'reminder_sent_at' => current_time( 'mysql', true ) ), array( 'id' => $order_id ) );
	}

	/* ------------------------------------------------------------------ Helpers */

	public static function url( $order ): string {
		$event = Events::get( (int) $order->event_id );
		return add_query_arg( 'objednavka', $order->token, Events::page_url( $event ) );
	}

	public static function format_utc( ?string $utc, string $format = 'j. n. Y G:i' ): string {
		if ( ! $utc ) {
			return '';
		}
		return wp_date( $format, strtotime( $utc . ' UTC' ) );
	}

	public static function format_price( int $czk ): string {
		return number_format( $czk, 0, ',', "\u{00A0}" ) . "\u{00A0}Kč";
	}

	/**
	 * QR Platba payload for the order (or null if no bank account is configured).
	 */
	public static function spd( $order ): ?string {
		$iban = Settings::iban();
		if ( ! $iban ) {
			return null;
		}
		$event = Events::get( (int) $order->event_id );
		return PaymentQr::spd(
			$iban,
			(int) $order->total,
			$order->vs,
			'Vstupenky ' . ( $event ? $event->title : '' ) . ' ' . $order->buyer_name,
			(string) Settings::get( 'bank_recipient' )
		);
	}

	private static function cast( $row ) {
		foreach ( array( 'id', 'event_id', 'quantity', 'total' ) as $f ) {
			$row->$f = (int) $row->$f;
		}
		return $row;
	}
}

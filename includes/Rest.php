<?php
namespace HostinShop;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints: Stripe webhook, check-in, seating.
 */
final class Rest {

	public const NS = 'hostin-shop/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/stripe-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'stripe_webhook' ),
				'permission_callback' => '__return_true', // Authenticated by the Stripe signature.
			)
		);

		$checkin = static function () {
			return current_user_can( Install::CAP_CHECKIN );
		};
		$manage  = static function () {
			return current_user_can( Install::CAP_MANAGE );
		};

		register_rest_route(
			self::NS,
			'/checkin/data',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'checkin_data' ),
				'permission_callback' => $checkin,
				'args'                => array( 'event_id' => array( 'required' => true, 'type' => 'integer' ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/checkin/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'checkin_scan' ),
				'permission_callback' => $checkin,
			)
		);
		register_rest_route(
			self::NS,
			'/checkin/undo',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'checkin_undo' ),
				'permission_callback' => $checkin,
			)
		);
		register_rest_route(
			self::NS,
			'/checkin/sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'checkin_sync' ),
				'permission_callback' => $checkin,
			)
		);
		register_rest_route(
			self::NS,
			'/seating/assign',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'seating_assign' ),
				'permission_callback' => $manage,
			)
		);
	}

	/* ------------------------------------------------------------------ Stripe */

	public static function stripe_webhook( WP_REST_Request $request ): WP_REST_Response {
		$payload = $request->get_body();
		$header  = (string) $request->get_header( 'stripe_signature' );
		if ( ! Stripe::verify_signature( $payload, $header, (string) Settings::get( 'stripe_webhook_secret' ) ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid signature' ), 400 );
		}
		$event = json_decode( $payload, true );
		if ( is_array( $event ) ) {
			Stripe::handle_event( $event );
		}
		return new WP_REST_Response( array( 'received' => true ), 200 );
	}

	/* ------------------------------------------------------------------ Check-in */

	public static function checkin_data( WP_REST_Request $request ): WP_REST_Response {
		$event = Events::get( (int) $request['event_id'] );
		if ( ! $event ) {
			return new WP_REST_Response( array( 'error' => 'Akce nenalezena.' ), 404 );
		}
		$tickets = array_map( array( self::class, 'ticket_json' ), Tickets::for_event( (int) $event->id ) );
		return new WP_REST_Response(
			array(
				'event'        => array(
					'id'    => (int) $event->id,
					'title' => $event->title,
					'start' => Events::format_start( $event ),
				),
				'generated_at' => time(),
				'tickets'      => $tickets,
			)
		);
	}

	public static function checkin_scan( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request->get_param( 'event_id' );
		$value    = (string) $request->get_param( 'value' );
		$force    = (bool) $request->get_param( 'force' );
		return new WP_REST_Response( self::process_scan( $event_id, $value, $force, null ) );
	}

	public static function checkin_undo( WP_REST_Request $request ): WP_REST_Response {
		$ticket = Tickets::get_by_code( (string) $request->get_param( 'code' ) );
		if ( ! $ticket || (int) $ticket->event_id !== (int) $request->get_param( 'event_id' ) ) {
			return new WP_REST_Response( array( 'error' => 'Vstupenka nenalezena.' ), 404 );
		}
		Tickets::undo_check_in( (int) $ticket->id );
		return new WP_REST_Response( array( 'ticket' => self::ticket_json( Tickets::get_by_code( $ticket->code ) ) ) );
	}

	/**
	 * Apply check-ins made while the device was offline.
	 */
	public static function checkin_sync( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request->get_param( 'event_id' );
		$items    = (array) $request->get_param( 'items' );
		$results  = array();
		foreach ( array_slice( $items, 0, 500 ) as $item ) {
			$code = isset( $item['code'] ) ? (string) $item['code'] : '';
			$at   = isset( $item['at'] ) ? (int) $item['at'] : time();
			$at   = gmdate( 'Y-m-d H:i:s', min( time(), max( 0, $at ) ) );
			$res  = self::process_scan( $event_id, $code, ! empty( $item['force'] ), $at );

			$results[] = array(
				'code'   => $code,
				'result' => $res['result'],
			);
		}
		return new WP_REST_Response( array( 'results' => $results ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function process_scan( int $event_id, string $value, bool $force, ?string $at ): array {
		$code = TicketCode::parse( $value, Settings::secret() );
		if ( null === $code ) {
			return self::scan_result( 'invalid', 'Neplatný QR kód – nejde o vstupenku z našeho systému.' );
		}
		$ticket = Tickets::get_by_code( $code );
		if ( ! $ticket ) {
			return self::scan_result( 'invalid', 'Vstupenka s tímto kódem neexistuje.' );
		}
		if ( (int) $ticket->event_id !== $event_id ) {
			$other = Events::get( (int) $ticket->event_id );
			return self::scan_result( 'wrong_event', 'Vstupenka je na jinou akci' . ( $other ? ': ' . $other->title : '' ) . '.', $ticket );
		}
		if ( 'active' !== $ticket->status || in_array( $ticket->order_status, array( 'expired', 'cancelled' ), true ) ) {
			return self::scan_result( 'void', 'Vstupenka byla zrušena (objednávka ' . ( Orders::STATUSES[ $ticket->order_status ] ?? $ticket->order_status ) . ').', $ticket );
		}
		if ( 'paid' !== $ticket->order_status && ! $force ) {
			return self::scan_result( 'unpaid', 'Objednávka není zaplacena.', $ticket );
		}
		if ( ! Tickets::check_in( (int) $ticket->id, get_current_user_id(), $at ) ) {
			$ticket = Tickets::get_by_code( $code );
			return self::scan_result( 'already', 'Vstupenka už byla odbavena v ' . Orders::format_utc( $ticket->checked_in_at, 'G:i' ) . '.', $ticket );
		}
		return self::scan_result( 'ok', 'Platná vstupenka', Tickets::get_by_code( $code ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function scan_result( string $result, string $message, $ticket = null ): array {
		$out = array(
			'result'  => $result,
			'message' => $message,
			'ticket'  => $ticket ? self::ticket_json( $ticket ) : null,
		);
		if ( $ticket ) {
			list( $checked, $total ) = Tickets::order_progress( (int) $ticket->order_id );
			$out['order_progress']   = array(
				'checked' => $checked,
				'total'   => $total,
			);
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function ticket_json( $t ): array {
		return array(
			'id'         => (int) $t->id,
			'code'       => $t->code,
			'number'     => Tickets::number( $t ),
			'name'       => Tickets::label( $t ),
			'table'      => $t->table_name ?? null,
			'order_id'   => (int) $t->order_id,
			'vs'         => $t->vs ?? '',
			'buyer'      => $t->buyer_name ?? '',
			'paid'       => 'paid' === ( $t->order_status ?? '' ),
			'void'       => 'active' !== $t->status || in_array( $t->order_status ?? '', array( 'expired', 'cancelled' ), true ),
			'checked_in' => $t->checked_in_at ? Orders::format_utc( $t->checked_in_at, 'G:i' ) : null,
		);
	}

	/* ------------------------------------------------------------------ Seating */

	public static function seating_assign( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request->get_param( 'event_id' );
		$table_id = $request->get_param( 'table_id' );
		$table_id = ( null === $table_id || '' === $table_id || 0 === (int) $table_id ) ? null : (int) $table_id;

		if ( null !== $table_id ) {
			$table = Events::get_table( $table_id );
			if ( ! $table || (int) $table->event_id !== $event_id ) {
				return new WP_REST_Response( array( 'error' => 'Stůl nenalezen.' ), 404 );
			}
		}
		$count = Tickets::assign_table( $event_id, (array) $request->get_param( 'ticket_ids' ), $table_id );
		return new WP_REST_Response( array( 'updated' => $count ) );
	}
}

<?php
namespace HostinShop;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal Stripe Checkout integration over the REST API (no SDK needed).
 */
final class Stripe {

	private const API = 'https://api.stripe.com/v1/';

	/**
	 * Create a Checkout Session for a pending order.
	 *
	 * @return string|WP_Error Checkout URL.
	 */
	public static function create_checkout( $order ) {
		$event = Events::get( (int) $order->event_id );
		if ( ! $event || 'pending' !== $order->status ) {
			return new WP_Error( 'state', 'Objednávku nelze zaplatit.' );
		}
		$return = Orders::url( $order );

		$response = self::request(
			'POST',
			'checkout/sessions',
			array(
				'mode'                                       => 'payment',
				'locale'                                     => 'cs',
				'customer_email'                             => $order->email,
				'client_reference_id'                        => (string) $order->id,
				'success_url'                                => add_query_arg( 'platba', 'ok', $return ) . '&session_id={CHECKOUT_SESSION_ID}',
				'cancel_url'                                 => add_query_arg( 'platba', 'zruseno', $return ),
				'expires_at'                                 => time() + HOUR_IN_SECONDS,
				'line_items[0][quantity]'                    => (int) $order->quantity,
				'line_items[0][price_data][currency]'        => 'czk',
				'line_items[0][price_data][unit_amount]'     => (int) $event->price * 100,
				'line_items[0][price_data][product_data][name]' => 'Vstupenka – ' . $event->title,
				'metadata[hs_order_id]'                      => (string) $order->id,
				'metadata[hs_vs]'                            => $order->vs,
				'payment_intent_data[description]'           => 'Vstupenky ' . $event->title . ', obj. ' . $order->vs,
				'payment_intent_data[metadata][hs_order_id]' => (string) $order->id,
			),
			'hs-order-' . $order->id . '-' . time()
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( empty( $response['id'] ) || empty( $response['url'] ) ) {
			return new WP_Error( 'stripe', 'Neočekávaná odpověď platební brány.' );
		}
		Orders::set_stripe_session( (int) $order->id, (string) $response['id'] );
		return (string) $response['url'];
	}

	/**
	 * Confirm a session after the customer returned from Stripe (in case the webhook is delayed).
	 */
	public static function confirm_session( $order, string $session_id ): bool {
		if ( 'paid' === $order->status || ! preg_match( '/^cs_[A-Za-z0-9_]+$/', $session_id ) ) {
			return false;
		}
		$session = self::request( 'GET', 'checkout/sessions/' . rawurlencode( $session_id ) );
		if ( is_wp_error( $session ) ) {
			return false;
		}
		return self::apply_session( $session );
	}

	/**
	 * Handle a verified webhook event.
	 *
	 * @param array<string,mixed> $event
	 */
	public static function handle_event( array $event ): void {
		$type = (string) ( $event['type'] ?? '' );
		if ( in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			self::apply_session( (array) ( $event['data']['object'] ?? array() ) );
		}
	}

	/**
	 * Mark the order paid if the session is paid and matches the order.
	 *
	 * @param array<string,mixed> $session
	 */
	private static function apply_session( array $session ): bool {
		if ( 'paid' !== ( $session['payment_status'] ?? '' ) ) {
			return false;
		}
		$order_id = (int) ( $session['metadata']['hs_order_id'] ?? $session['client_reference_id'] ?? 0 );
		$order    = $order_id ? Orders::get( $order_id ) : null;
		if ( ! $order ) {
			return false;
		}
		if ( (int) ( $session['amount_total'] ?? -1 ) !== (int) $order->total * 100 || 'czk' !== strtolower( (string) ( $session['currency'] ?? '' ) ) ) {
			Orders::append_note( $order, 'Stripe: nesouhlasí částka platby, zkontrolujte ručně (session ' . ( $session['id'] ?? '?' ) . ').' );
			return false;
		}
		$note = '';
		if ( 'pending' !== $order->status ) {
			$note = 'Zaplaceno kartou po vypršení/zrušení rezervace – zkontrolujte kapacitu.';
		}
		return Orders::mark_paid( $order, 'stripe', $note );
	}

	/**
	 * Verify the Stripe-Signature header (HMAC-SHA256 of "timestamp.payload").
	 *
	 * Pure – covered by unit tests.
	 */
	public static function verify_signature( string $payload, string $header, string $secret, int $tolerance = 300, ?int $now = null ): bool {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$timestamp = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$signatures[] = $kv[1];
			}
		}
		if ( ! $timestamp || ! $signatures ) {
			return false;
		}
		$now = $now ?? time();
		if ( abs( $now - $timestamp ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $body
	 * @return array<string,mixed>|WP_Error
	 */
	private static function request( string $method, string $path, array $body = array(), string $idempotency_key = '' ) {
		$headers = array(
			'Authorization'  => 'Bearer ' . Settings::get( 'stripe_secret_key' ),
			'Stripe-Version' => '2024-06-20',
		);
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => 20,
		);
		if ( 'POST' === $method ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe', 'Platební bránu se nepodařilo kontaktovat. Zkuste to prosím později nebo zvolte platbu převodem.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 || ! is_array( $data ) ) {
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'HTTP ' . $code;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'hostin-shop Stripe error: ' . $message );
			return new WP_Error( 'stripe', 'Platba kartou je momentálně nedostupná. Zvolte prosím platbu převodem.' );
		}
		return $data;
	}
}

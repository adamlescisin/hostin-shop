<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Serves QR codes as PNG images over a signed URL, so e-mails can reference them with a normal
 * https:// <img> instead of inline CID images (those are often turned into plain attachments by
 * SMTP plugins / mail providers and then show up as broken images).
 *
 *   ?hs_qr=t&k=<ticket code>&s=<sig>   ticket QR code
 *   ?hs_qr=p&k=<order id>&s=<sig>      QR Platba for an order
 */
final class QrImage {

	public static function register(): void {
		add_action( 'init', array( self::class, 'serve' ), 1 );
	}

	public static function ticket_url( $ticket ): string {
		return self::url( 't', (string) $ticket->code );
	}

	public static function payment_url( $order ): string {
		return self::url( 'p', (string) $order->id );
	}

	private static function url( string $type, string $key ): string {
		return add_query_arg(
			array(
				'hs_qr' => $type,
				'k'     => $key,
				's'     => self::sign( $type, $key ),
			),
			home_url( '/' )
		);
	}

	private static function sign( string $type, string $key ): string {
		return substr( hash_hmac( 'sha256', 'qrimg|' . $type . '|' . $key, Settings::secret() ), 0, 20 );
	}

	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authenticated by the HMAC signature
		if ( empty( $_GET['hs_qr'] ) ) {
			return;
		}
		$type = sanitize_key( wp_unslash( $_GET['hs_qr'] ) );
		$key  = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : '';
		$sig  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		if ( '' === $key || ! hash_equals( self::sign( $type, $key ), $sig ) ) {
			self::not_found();
		}

		$data = null;
		if ( 't' === $type && TicketCode::is_well_formed( $key ) ) {
			$data = TicketCode::payload( $key, Settings::secret() );
		} elseif ( 'p' === $type ) {
			$order = Orders::get( (int) $key );
			$data  = $order ? Orders::spd( $order ) : null;
		}
		$png = $data ? Qr::png( $data, 8 ) : null;
		if ( ! $png ) {
			self::not_found();
		}

		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . strlen( $png ) );
		header( 'Cache-Control: private, max-age=31536000, immutable' );
		header( 'X-Robots-Tag: noindex' );
		echo $png; // phpcs:ignore WordPress.Security.EscapeOutput -- binary image
		exit;
	}

	private static function not_found(): void {
		status_header( 404 );
		nocache_headers();
		exit;
	}
}

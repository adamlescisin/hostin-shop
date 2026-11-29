<?php
namespace HostinShop;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Public pages: [hostin_vstupenky] shortcode with the order form and order detail.
 */
final class Frontend {

	public const SHORTCODE = 'hostin_vstupenky';

	/** @var WP_Error|null Errors of the submitted form (rendered by the shortcode). */
	private static $errors = null;

	/** @var array<string,mixed> Submitted values to refill the form. */
	private static array $old = array();

	/** @var string Notice for the order page. */
	private static string $notice = '';

	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'template_redirect', array( self::class, 'no_cache' ), 1 );
		add_action( 'template_redirect', array( self::class, 'handle_post' ) );
		add_action( 'template_redirect', array( self::class, 'print_view' ), 4 );
		add_action( 'template_redirect', array( self::class, 'redirect_order_link' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
	}

	public static function register_assets(): void {
		wp_register_style( 'hs-frontend', HS_URL . 'assets/css/frontend.css', array(), HS_VERSION );
		wp_register_script( 'hs-order-form', HS_URL . 'assets/js/order-form.js', array(), HS_VERSION, true );
	}

	/**
	 * Pages with the shortcode contain nonces and live availability – never cache them.
	 */
	public static function no_cache(): void {
		$post = get_queried_object();
		if ( is_singular() && $post instanceof \WP_Post && has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	/**
	 * URL of the printable tickets page.
	 *
	 * @param string $mode 'all', 'separate' or a ticket number (e.g. '001') for a single ticket.
	 */
	public static function print_url( $order, string $mode ): string {
		return add_query_arg( 'tisk', rawurlencode( $mode ), Orders::url( $order ) );
	}

	/**
	 * ?objednavka=<token>&tisk=all|separate|<ticket no.> – stand-alone print page (no theme).
	 */
	public static function print_view(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- access via secret order token
		if ( empty( $_GET['objednavka'] ) || empty( $_GET['tisk'] ) ) {
			return;
		}
		$order = Orders::get_by_token( sanitize_text_field( wp_unslash( $_GET['objednavka'] ) ) );
		$mode  = sanitize_key( wp_unslash( $_GET['tisk'] ) );
		// phpcs:enable
		if ( ! $order || 'paid' !== $order->status ) {
			return; // Fall back to the normal order page.
		}
		$event   = Events::get( (int) $order->event_id );
		$tickets = array_values(
			array_filter(
				Tickets::for_order( (int) $order->id ),
				static function ( $t ) {
					return 'active' === $t->status;
				}
			)
		);
		if ( ctype_digit( $mode ) ) {
			$tickets = array_values(
				array_filter(
					$tickets,
					static function ( $t ) use ( $mode ) {
						return (int) $t->ticket_number === (int) $mode;
					}
				)
			);
			$mode    = 'separate';
		} elseif ( 'separate' !== $mode ) {
			$mode = 'all';
		}
		if ( ! $event || ! $tickets ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		// phpcs:ignore WordPress.Security.EscapeOutput -- template escapes its output
		echo Plugin::render(
			'print-tickets',
			array(
				'order'   => $order,
				'event'   => $event,
				'tickets' => $tickets,
				'mode'    => $mode,
				'back'    => Orders::url( $order ),
			)
		);
		exit;
	}

	/**
	 * Order links opened on a page without the shortcode (e.g. the homepage, from e-mails sent before
	 * the sales page was known) are forwarded to the event's sales page.
	 */
	public static function redirect_order_link(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['objednavka'] ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( is_singular() && $post instanceof \WP_Post && has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = Orders::get_by_token( sanitize_text_field( wp_unslash( $_GET['objednavka'] ) ) );
		$event = $order ? Events::get( (int) $order->event_id ) : null;
		if ( $event && Events::page_id( $event ) ) {
			wp_safe_redirect( Orders::url( $order ) );
			exit;
		}
	}

	/* ------------------------------------------------------------------ POST handling */

	public static function handle_post(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['hs_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['hs_action'] ) );

		if ( 'place_order' === $action ) {
			self::place_order();
		} elseif ( 'stripe_pay' === $action ) {
			self::stripe_pay();
		}
	}

	private static function place_order(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below
		$post = wp_unslash( $_POST );

		self::$old = array(
			'buyer_name'     => (string) ( $post['buyer_name'] ?? '' ),
			'email'          => (string) ( $post['email'] ?? '' ),
			'phone'          => (string) ( $post['phone'] ?? '' ),
			'quantity'       => (int) ( $post['quantity'] ?? 1 ),
			'guests'         => array_map( 'strval', (array) ( $post['guests'] ?? array() ) ),
			'seating_note'   => (string) ( $post['seating_note'] ?? '' ),
			'payment_method' => (string) ( $post['payment_method'] ?? '' ),
			'consent'        => ! empty( $post['consent'] ),
		);

		if ( ! wp_verify_nonce( (string) ( $post['hs_nonce'] ?? '' ), 'hs_place_order' ) ) {
			self::$errors = new WP_Error( 'nonce', 'Platnost formuláře vypršela. Obnovte prosím stránku a odešlete objednávku znovu.' );
			return;
		}
		// Honeypot: real people leave this hidden field empty.
		if ( ! empty( $post['hs_website'] ) ) {
			self::$errors = new WP_Error( 'spam', 'Objednávku se nepodařilo odeslat.' );
			return;
		}
		if ( ! self::$old['consent'] ) {
			self::$errors = new WP_Error( 'consent', 'Pro odeslání objednávky je nutný souhlas se zpracováním osobních údajů.' );
			return;
		}
		if ( ! self::rate_limit_ok() ) {
			self::$errors = new WP_Error( 'rate', 'Příliš mnoho objednávek z jednoho zařízení. Zkuste to prosím později.' );
			return;
		}

		$event = Events::get( (int) ( $post['event_id'] ?? 0 ) );
		if ( ! $event ) {
			self::$errors = new WP_Error( 'event', 'Akce nenalezena.' );
			return;
		}

		$order = Orders::create( $event, self::$old );
		if ( is_wp_error( $order ) ) {
			self::$errors = $order;
			return;
		}

		if ( 'stripe' === $order->payment_method ) {
			$url = Stripe::create_checkout( $order );
			if ( ! is_wp_error( $url ) ) {
				wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe Checkout
				exit;
			}
		}
		wp_safe_redirect( add_query_arg( 'nova', '1', Orders::url( $order ) ) );
		exit;
		// phpcs:enable
	}

	private static function stripe_pay(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below
		$post  = wp_unslash( $_POST );
		$order = Orders::get_by_token( (string) ( $post['token'] ?? '' ) );
		if ( ! $order || ! wp_verify_nonce( (string) ( $post['hs_nonce'] ?? '' ), 'hs_stripe_' . $order->token ) ) {
			self::$notice = 'Platbu se nepodařilo zahájit. Obnovte prosím stránku.';
			return;
		}
		$url = Stripe::create_checkout( $order );
		if ( is_wp_error( $url ) ) {
			self::$notice = $url->get_error_message();
			return;
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe Checkout
		exit;
	}

	private static function rate_limit_ok(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'hs_rl_' . md5( $ip );
		$hit = (int) get_transient( $key );
		if ( $hit >= 10 ) {
			return false;
		}
		set_transient( $key, $hit + 1, HOUR_IN_SECONDS );
		return true;
	}

	/* ------------------------------------------------------------------ Shortcode */

	/**
	 * @param array<string,string>|string $atts
	 */
	public static function shortcode( $atts ): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Nonces + live availability must not be cached.
		}

		$atts = shortcode_atts( array( 'akce' => 0 ), $atts, self::SHORTCODE );
		wp_enqueue_style( 'hs-frontend' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only GET params
		if ( ! empty( $_GET['objednavka'] ) ) {
			return self::order_view( sanitize_text_field( wp_unslash( $_GET['objednavka'] ) ) );
		}
		// phpcs:enable

		$event = Events::get( (int) $atts['akce'] );
		if ( ! $event ) {
			return current_user_can( Install::CAP_MANAGE )
				? '<p class="hs-error">Hostín vstupenky: v shortcode chybí platné ID akce, např. <code>[hostin_vstupenky akce="1"]</code>.</p>'
				: '';
		}

		$current = get_queried_object();
		if ( is_singular() && $current instanceof \WP_Post && (int) $event->page_id !== (int) $current->ID && 'publish' === $current->post_status && ! Events::page_id( $event ) ) {
			Events::set_page( (int) $event->id, (int) $current->ID );
		}

		wp_enqueue_script( 'hs-order-form' );
		$remaining = Events::remaining( $event );
		return Plugin::render(
			'order-form',
			array(
				'event'     => $event,
				'remaining' => $remaining,
				'max'       => min( (int) $event->max_per_order, $remaining ),
				'methods'   => Orders::payment_methods( $event ),
				'errors'    => self::$errors,
				'old'       => self::$old,
				'privacy'   => (string) Settings::get( 'privacy_url' ),
			)
		);
	}

	private static function order_view( string $token ): string {
		$order = Orders::get_by_token( $token );
		if ( ! $order ) {
			return '<div class="hs-box hs-error">Objednávka nenalezena. Zkontrolujte prosím odkaz z e-mailu.</div>';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Stripe return, verified via API
		$notice = self::$notice;
		if ( isset( $_GET['platba'] ) && 'ok' === $_GET['platba'] && ! empty( $_GET['session_id'] ) ) {
			if ( Stripe::confirm_session( $order, sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) ) ) {
				$order = Orders::get( (int) $order->id );
			} elseif ( 'paid' !== $order->status ) {
				$notice = 'Platbu ověřujeme. Jakmile ji platební brána potvrdí, pošleme Vám vstupenky e-mailem.';
			}
		} elseif ( isset( $_GET['platba'] ) && 'zruseno' === $_GET['platba'] && 'pending' === $order->status ) {
			$notice = 'Platba kartou nebyla dokončena. Můžete to zkusit znovu nebo zaplatit převodem.';
		}
		$is_new = ! empty( $_GET['nova'] );
		// phpcs:enable

		$event   = Events::get( (int) $order->event_id );
		$tickets = Tickets::for_order( (int) $order->id );
		$spd     = 'pending' === $order->status ? Orders::spd( $order ) : null;

		return Plugin::render(
			'order-view',
			array(
				'order'   => $order,
				'event'   => $event,
				'tickets' => $tickets,
				'notice'  => $notice,
				'is_new'  => $is_new,
				'iban'    => Settings::iban(),
				'account' => (string) Settings::get( 'bank_account' ),
				'qr'      => $spd ? Qr::svg_data_uri( $spd ) : null,
				'stripe'  => 'pending' === $order->status && $event && $event->allow_stripe && Settings::stripe_ready(),
				'contact' => (string) Settings::get( 'contact_text' ),
			)
		);
	}
}

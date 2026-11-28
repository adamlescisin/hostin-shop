<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Stand-alone mobile check-in screen at /vstup/ (for logged-in organizers).
 */
final class CheckinPage {

	public const QUERY_VAR = 'hs_checkin';
	public const SLUG      = 'vstup';

	public static function register(): void {
		add_action( 'init', array( self::class, 'add_rewrite' ) );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'render' ), 0 );
		add_filter( 'login_redirect', array( self::class, 'login_redirect' ), 10, 3 );
	}

	/**
	 * Gatekeepers (check-in only accounts) land directly on the check-in screen after login.
	 *
	 * @param string             $redirect_to
	 * @param string             $requested
	 * @param \WP_User|\WP_Error $user
	 */
	public static function login_redirect( $redirect_to, $requested, $user ): string {
		if ( $user instanceof \WP_User && $user->has_cap( Install::CAP_CHECKIN ) && ! $user->has_cap( Install::CAP_MANAGE ) ) {
			return self::url();
		}
		return (string) $redirect_to;
	}

	public static function add_rewrite(): void {
		add_rewrite_rule( '^' . self::SLUG . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	/**
	 * @param string[] $vars
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function url(): string {
		return get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' ) : add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
	}

	public static function render(): void {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( Install::CAP_CHECKIN ) ) {
			wp_die( 'Nemáte oprávnění k odbavování vstupenek.', 'Odbavení', array( 'response' => 403 ) );
		}

		$events = Events::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_id = isset( $_GET['akce'] ) ? (int) $_GET['akce'] : 0;
		$event    = $event_id ? Events::get( $event_id ) : Events::default_event();

		$config = array(
			'restUrl'  => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'eventId'  => $event ? (int) $event->id : 0,
			'jsqrUrl'  => HS_URL . 'assets/vendor/jsQR.js?ver=' . HS_VERSION,
			'userName' => wp_get_current_user()->display_name,
		);

		header( 'Content-Type: text/html; charset=utf-8' );
		// phpcs:ignore WordPress.Security.EscapeOutput -- template escapes its output
		echo Plugin::render(
			'checkin',
			array(
				'events' => $events,
				'event'  => $event,
				'config' => $config,
			)
		);
		exit;
	}
}

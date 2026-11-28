<?php
namespace HostinShop;

use HostinShop\Admin\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Wires all components to WordPress hooks.
 */
final class Plugin {

	public static function boot(): void {
		// After CheckinPage::add_rewrite (init:10) – the upgrade flushes rewrite rules.
		add_action( 'init', array( Install::class, 'maybe_upgrade' ), 20 );

		Mailer::register();
		QrImage::register();
		Cron::register();
		Rest::register();
		Frontend::register();
		CheckinPage::register();

		if ( is_admin() ) {
			Admin::register();
		}
	}

	/**
	 * Path to a template file inside the plugin.
	 */
	public static function template( string $name ): string {
		return HS_DIR . 'templates/' . $name . '.php';
	}

	/**
	 * Render a template into a string.
	 *
	 * @param array<string,mixed> $vars Variables extracted into the template scope.
	 */
	public static function render( string $name, array $vars = array() ): string {
		return ( static function ( string $__file, array $__vars ): string {
			ob_start();
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			extract( $__vars, EXTR_SKIP );
			include $__file;
			return (string) ob_get_clean();
		} )( self::template( $name ), $vars );
	}
}

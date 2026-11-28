<?php
/**
 * Plugin Name:       Hostín – prodej vstupenek
 * Plugin URI:        https://github.com/adamlescisin/hostin-shop
 * Description:       Jednoduchý prodej vstupenek na obecní akce: objednávky, platby (QR platba / převod / Stripe), zasedací pořádek a odbavení vstupenek přes QR kód.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Obec Hostín
 * License:           GPL-2.0-or-later
 * Text Domain:       hostin-shop
 */

defined( 'ABSPATH' ) || exit;

define( 'HS_VERSION', '0.1.0' );
define( 'HS_DB_VERSION', '1' );
define( 'HS_FILE', __FILE__ );
define( 'HS_DIR', plugin_dir_path( __FILE__ ) );
define( 'HS_URL', plugin_dir_url( __FILE__ ) );

if ( ! file_exists( HS_DIR . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p><strong>Hostín – prodej vstupenek:</strong> chybí složka <code>vendor/</code>. Nainstalujte plugin ze sestaveného ZIP balíčku (viz README).</p></div>';
		}
	);
	return;
}

require_once HS_DIR . 'vendor/autoload.php';

register_activation_hook( __FILE__, array( \HostinShop\Install::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \HostinShop\Install::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \HostinShop\Plugin::class, 'boot' ) );

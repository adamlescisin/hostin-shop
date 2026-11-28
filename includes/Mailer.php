<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * HTML e-mail sending via wp_mail().
 *
 * Images are referenced by https:// URL (see QrImage) and ticket QR codes are additionally attached
 * as regular PNG files – both survive SMTP plugins and every mail client, unlike inline CID images.
 *
 * Use an SMTP plugin (e.g. WP Mail SMTP / FluentSMTP) on the site so that mail
 * from akce@hostin.cz is properly authenticated (SPF/DKIM) and not marked as spam.
 */
final class Mailer {

	private static string $alt_body = '';

	public static function register(): void {
		add_action( 'phpmailer_init', array( self::class, 'phpmailer_init' ) );
	}

	/**
	 * @param array<string,string> $attachments File name => binary content.
	 */
	public static function send( string $to, string $subject, string $html, array $attachments = array() ): bool {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$from_name  = (string) Settings::get( 'sender_name' );
		$from_email = (string) Settings::get( 'sender_email' );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $from_email ) ) {
			$headers[] = sprintf( 'From: %s <%s>', self::encode_name( $from_name ), $from_email );
			$headers[] = sprintf( 'Reply-To: %s', $from_email );
		}

		// wp_mail() only accepts file paths – write attachments to a private temp folder.
		$files = array();
		$dir   = '';
		if ( $attachments ) {
			$dir = trailingslashit( get_temp_dir() ) . 'hs-mail-' . wp_generate_password( 12, false );
			if ( wp_mkdir_p( $dir ) ) {
				foreach ( $attachments as $name => $content ) {
					$path = $dir . '/' . sanitize_file_name( $name );
					if ( false !== file_put_contents( $path, $content ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						$files[] = $path;
					}
				}
			}
		}

		self::$alt_body = self::to_text( $html );
		$sent           = wp_mail( $to, $subject, $html, $headers, $files );
		self::$alt_body = '';

		foreach ( $files as $path ) {
			wp_delete_file( $path );
		}
		if ( $dir && is_dir( $dir ) ) {
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		return (bool) $sent;
	}

	/**
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer
	 */
	public static function phpmailer_init( $phpmailer ): void {
		if ( '' !== self::$alt_body ) {
			$phpmailer->AltBody = self::$alt_body;
		}
	}

	private static function encode_name( string $name ): string {
		return str_replace( array( '"', '<', '>' ), '', $name );
	}

	private static function to_text( string $html ): string {
		$text = preg_replace( '/<(br|\/p|\/div|\/h[1-6]|\/tr|\/li)[^>]*>/i', "\n", $html );
		$text = preg_replace( '/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/i', '$2 ($1)', $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/\n\s*\n\s*\n+/", "\n\n", $text ) );
	}
}

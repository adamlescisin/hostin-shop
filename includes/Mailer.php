<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * HTML e-mail sending via wp_mail() with inline (CID) images.
 *
 * Use an SMTP plugin (e.g. WP Mail SMTP / FluentSMTP) on the site so that mail
 * from akce@hostin.cz is properly authenticated (SPF/DKIM) and not marked as spam.
 */
final class Mailer {

	/**
	 * Inline images for the e-mail currently being sent.
	 *
	 * @var array<int,array{cid:string,data:string,name:string}>
	 */
	private static array $embeds = array();

	private static string $alt_body = '';

	public static function register(): void {
		add_action( 'phpmailer_init', array( self::class, 'phpmailer_init' ) );
	}

	/**
	 * @param array<int,array{cid:string,data:string,name:string}> $embeds
	 */
	public static function send( string $to, string $subject, string $html, array $embeds = array() ): bool {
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

		self::$embeds   = $embeds;
		self::$alt_body = self::to_text( $html );
		$sent           = wp_mail( $to, $subject, $html, $headers );
		self::$embeds   = array();
		self::$alt_body = '';

		return (bool) $sent;
	}

	/**
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer
	 */
	public static function phpmailer_init( $phpmailer ): void {
		foreach ( self::$embeds as $img ) {
			$phpmailer->addStringEmbeddedImage( $img['data'], $img['cid'], $img['name'], 'base64', 'image/png' );
		}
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

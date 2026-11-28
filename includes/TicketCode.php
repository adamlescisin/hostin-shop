<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Ticket codes and the signed payload encoded in the ticket QR code.
 *
 * Code:    8 characters from an unambiguous alphabet, shown as "ABCD-EFGH".
 * Payload: "HSTK1:ABCDEFGH:<12 hex chars of HMAC-SHA256>".
 *
 * Pure logic – no WordPress dependencies, covered by unit tests.
 */
final class TicketCode {

	public const PREFIX   = 'HSTK1';
	private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	private const LENGTH   = 8;

	public static function generate(): string {
		$max  = strlen( self::ALPHABET ) - 1;
		$code = '';
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$code .= self::ALPHABET[ random_int( 0, $max ) ];
		}
		return $code;
	}

	/**
	 * "ABCDEFGH" -> "ABCD-EFGH".
	 */
	public static function format( string $code ): string {
		return substr( $code, 0, 4 ) . '-' . substr( $code, 4 );
	}

	public static function payload( string $code, string $secret ): string {
		return self::PREFIX . ':' . $code . ':' . self::signature( $code, $secret );
	}

	/**
	 * Extract the ticket code from a scanned value.
	 *
	 * Accepts a signed payload (signature must match) or a bare code typed by hand.
	 * Returns null for a forged/invalid payload.
	 */
	public static function parse( string $scanned, string $secret ): ?string {
		$scanned = trim( $scanned );
		if ( 0 === strpos( $scanned, self::PREFIX . ':' ) ) {
			$parts = explode( ':', $scanned );
			if ( 3 !== count( $parts ) ) {
				return null;
			}
			$code = $parts[1];
			if ( ! self::is_well_formed( $code ) ) {
				return null;
			}
			return hash_equals( self::signature( $code, $secret ), strtolower( $parts[2] ) ) ? $code : null;
		}

		$code = strtoupper( preg_replace( '/[\s\-]/', '', $scanned ) );
		return self::is_well_formed( $code ) ? $code : null;
	}

	public static function is_well_formed( string $code ): bool {
		return 1 === preg_match( '/^[' . self::ALPHABET . ']{' . self::LENGTH . '}$/', $code );
	}

	private static function signature( string $code, string $secret ): string {
		return substr( hash_hmac( 'sha256', $code, $secret ), 0, 12 );
	}
}

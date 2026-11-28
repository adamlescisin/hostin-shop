<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Czech bank account / IBAN helpers and "QR Platba" (SPD 1.0) payload builder.
 *
 * Pure logic – no WordPress dependencies, covered by unit tests.
 */
final class PaymentQr {

	/**
	 * Convert a Czech account number ("19-2000145399/0800" or "2000145399/0800")
	 * or an IBAN to a normalized IBAN. Returns null when the input is invalid.
	 */
	public static function to_iban( string $account ): ?string {
		$account = strtoupper( preg_replace( '/\s+/', '', $account ) );
		if ( '' === $account ) {
			return null;
		}

		if ( preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $account ) ) {
			return self::is_valid_iban( $account ) ? $account : null;
		}

		if ( ! preg_match( '/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/', $account, $m ) ) {
			return null;
		}

		$prefix = str_pad( $m[1], 6, '0', STR_PAD_LEFT );
		$number = str_pad( $m[2], 10, '0', STR_PAD_LEFT );
		$bank   = $m[3];
		$bban   = $bank . $prefix . $number;

		// C = 12, Z = 35, check digits "00" moved to the end.
		$check = 98 - self::mod97( $bban . '123500' );
		$iban  = 'CZ' . str_pad( (string) $check, 2, '0', STR_PAD_LEFT ) . $bban;

		return self::is_valid_iban( $iban ) ? $iban : null;
	}

	public static function is_valid_iban( string $iban ): bool {
		$iban = strtoupper( preg_replace( '/\s+/', '', $iban ) );
		if ( ! preg_match( '/^[A-Z]{2}\d{2}[A-Z0-9]+$/', $iban ) ) {
			return false;
		}
		$rearranged = substr( $iban, 4 ) . substr( $iban, 0, 4 );
		$numeric    = '';
		foreach ( str_split( $rearranged ) as $ch ) {
			$numeric .= ctype_alpha( $ch ) ? (string) ( ord( $ch ) - 55 ) : $ch;
		}
		return 1 === self::mod97( $numeric );
	}

	/**
	 * Human readable IBAN, grouped by four characters.
	 */
	public static function format_iban( string $iban ): string {
		return trim( chunk_split( $iban, 4, ' ' ) );
	}

	/**
	 * Build the SPD ("QR Platba") string understood by Czech banking apps.
	 *
	 * @param string $iban      Recipient IBAN.
	 * @param int    $amount    Amount in CZK (whole crowns).
	 * @param string $vs        Variable symbol (digits only, max 10).
	 * @param string $message   Message for the recipient (max 60 chars).
	 * @param string $recipient Recipient name (max 35 chars).
	 */
	public static function spd( string $iban, int $amount, string $vs = '', string $message = '', string $recipient = '' ): string {
		$parts = array(
			'SPD',
			'1.0',
			'ACC:' . $iban,
			'AM:' . number_format( $amount, 2, '.', '' ),
			'CC:CZK',
		);

		$vs = preg_replace( '/\D/', '', $vs );
		if ( '' !== $vs ) {
			$parts[] = 'X-VS:' . substr( $vs, 0, 10 );
		}
		$message = self::clean( $message, 60 );
		if ( '' !== $message ) {
			$parts[] = 'MSG:' . $message;
		}
		$recipient = self::clean( $recipient, 35 );
		if ( '' !== $recipient ) {
			$parts[] = 'RN:' . $recipient;
		}

		return implode( '*', $parts );
	}

	/**
	 * SPD values: no "*" allowed; ASCII is the safest choice for older bank apps.
	 */
	private static function clean( string $value, int $max ): string {
		$value = strtr( $value, self::TRANSLIT );
		$value = preg_replace( '/[^\x20-\x7E]/', '', $value );
		$value = str_replace( '*', '', $value );
		return trim( substr( trim( $value ), 0, $max ) );
	}

	/**
	 * Modulo 97 for arbitrarily long numeric strings.
	 */
	private static function mod97( string $numeric ): int {
		$remainder = 0;
		foreach ( str_split( $numeric, 7 ) as $chunk ) {
			$remainder = (int) ( ( (string) $remainder . $chunk ) ) % 97;
		}
		return $remainder;
	}

	private const TRANSLIT = array(
		'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o',
		'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
		'Á' => 'A', 'Č' => 'C', 'Ď' => 'D', 'É' => 'E', 'Ě' => 'E', 'Í' => 'I', 'Ň' => 'N', 'Ó' => 'O',
		'Ř' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ů' => 'U', 'Ý' => 'Y', 'Ž' => 'Z',
		'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'ľ' => 'l', 'Ľ' => 'L',
	);
}

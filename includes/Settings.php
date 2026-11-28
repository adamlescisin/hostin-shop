<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Global plugin settings stored in a single option.
 */
final class Settings {

	public const OPTION = 'hs_settings';

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'sender_name'           => 'Obec Hostín',
			'sender_email'          => 'akce@hostin.cz',
			'notify_email'          => 'akce@hostin.cz',
			'bank_account'          => '',
			'bank_recipient'        => 'Obec Hostín',
			'contact_text'          => 'V případě dotazů pište na akce@hostin.cz.',
			'privacy_url'           => '',
			'stripe_enabled'        => 0,
			'stripe_secret_key'     => '',
			'stripe_webhook_secret' => '',
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public static function save( array $values ): void {
		$clean = self::defaults();
		foreach ( $clean as $key => $default ) {
			if ( ! array_key_exists( $key, $values ) ) {
				$clean[ $key ] = is_int( $default ) ? 0 : $default;
				continue;
			}
			$value = $values[ $key ];
			switch ( $key ) {
				case 'sender_email':
				case 'notify_email':
					$clean[ $key ] = sanitize_email( (string) $value );
					break;
				case 'privacy_url':
					$clean[ $key ] = esc_url_raw( (string) $value );
					break;
				case 'contact_text':
					$clean[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'stripe_enabled':
					$clean[ $key ] = empty( $value ) ? 0 : 1;
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		update_option( self::OPTION, $clean, false );
	}

	public static function iban(): ?string {
		return PaymentQr::to_iban( (string) self::get( 'bank_account' ) );
	}

	public static function stripe_ready(): bool {
		return (bool) self::get( 'stripe_enabled' ) && '' !== (string) self::get( 'stripe_secret_key' );
	}

	public static function secret(): string {
		return (string) get_option( 'hs_secret', '' );
	}
}

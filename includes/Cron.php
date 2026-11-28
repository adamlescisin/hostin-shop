<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Hourly job: payment reminders and expiry of unpaid reservations.
 */
final class Cron {

	public const HOOK = 'hs_hourly';

	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run(): void {
		global $wpdb;
		$t   = Install::table( 'orders' );
		$now = current_time( 'mysql', true );

		// 1) Expire unpaid orders past their deadline.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < %s LIMIT 200", $now ) );
		foreach ( $ids as $id ) {
			$order = Orders::get( (int) $id );
			if ( $order ) {
				Orders::expire( $order );
			}
		}

		// 2) Remind orders that expire within 24 h (only if they are older than 24 h).
		$soon = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$old  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE status = 'pending' AND reminder_sent_at IS NULL AND expires_at < %s AND created_at < %s LIMIT 200", $soon, $old ) );
		foreach ( $ids as $id ) {
			$order = Orders::get( (int) $id );
			if ( $order ) {
				Orders::mark_reminder_sent( (int) $order->id );
				Notifications::order_received( $order, true );
			}
		}
	}
}

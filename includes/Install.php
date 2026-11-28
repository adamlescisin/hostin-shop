<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * Database schema, roles, rewrite rules and cron scheduling.
 */
final class Install {

	public const CAP_MANAGE  = 'hs_manage';
	public const CAP_CHECKIN = 'hs_checkin';
	public const ROLE_GATE   = 'hs_gatekeeper';

	public static function activate(): void {
		self::create_tables();
		self::add_roles();
		self::ensure_secret();
		self::seed_default_event();
		CheckinPage::add_rewrite();
		flush_rewrite_rules();
		Cron::schedule();
		update_option( 'hs_db_version', HS_DB_VERSION );
	}

	public static function deactivate(): void {
		Cron::unschedule();
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'hs_db_version' ) !== HS_DB_VERSION ) {
			self::activate();
		}
	}

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'hs_' . $name;
	}

	private static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$events  = self::table( 'events' );
		$tables  = self::table( 'tables' );
		$orders  = self::table( 'orders' );
		$tickets = self::table( 'tickets' );

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line.
		dbDelta(
			"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(200) NOT NULL DEFAULT '',
  event_start datetime NULL DEFAULT NULL,
  venue varchar(200) NOT NULL DEFAULT '',
  description text NULL,
  price int(10) unsigned NOT NULL DEFAULT 0,
  capacity int(10) unsigned NOT NULL DEFAULT 0,
  max_per_order smallint(5) unsigned NOT NULL DEFAULT 12,
  hold_days smallint(5) unsigned NOT NULL DEFAULT 5,
  sales_open tinyint(1) NOT NULL DEFAULT 0,
  allow_bank tinyint(1) NOT NULL DEFAULT 1,
  allow_stripe tinyint(1) NOT NULL DEFAULT 1,
  page_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) {$charset};

CREATE TABLE {$tables} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  name varchar(100) NOT NULL DEFAULT '',
  seats smallint(5) unsigned NOT NULL DEFAULT 0,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_id (event_id)
) {$charset};

CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  vs varchar(10) NOT NULL DEFAULT '',
  token char(32) NOT NULL,
  buyer_name varchar(200) NOT NULL DEFAULT '',
  email varchar(200) NOT NULL DEFAULT '',
  phone varchar(50) NOT NULL DEFAULT '',
  quantity smallint(5) unsigned NOT NULL DEFAULT 0,
  total int(10) unsigned NOT NULL DEFAULT 0,
  seating_note text NULL,
  payment_method varchar(20) NOT NULL DEFAULT 'bank',
  status varchar(20) NOT NULL DEFAULT 'pending',
  stripe_session_id varchar(255) NOT NULL DEFAULT '',
  admin_note text NULL,
  created_at datetime NOT NULL,
  expires_at datetime NULL DEFAULT NULL,
  paid_at datetime NULL DEFAULT NULL,
  reminder_sent_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY vs (vs),
  KEY event_status (event_id,status)
) {$charset};

CREATE TABLE {$tickets} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  ticket_number int(10) unsigned NOT NULL DEFAULT 0,
  code varchar(20) NOT NULL,
  guest_name varchar(200) NOT NULL DEFAULT '',
  table_id bigint(20) unsigned NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  checked_in_at datetime NULL DEFAULT NULL,
  checked_in_by bigint(20) unsigned NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code),
  KEY order_id (order_id),
  KEY event_id (event_id)
) {$charset};"
		);
	}

	private static function add_roles(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP_MANAGE );
			$admin->add_cap( self::CAP_CHECKIN );
		}
		if ( ! get_role( self::ROLE_GATE ) ) {
			add_role(
				self::ROLE_GATE,
				'Pořadatel – odbavení vstupenek',
				array(
					'read'            => true,
					self::CAP_CHECKIN => true,
				)
			);
		}
	}

	private static function ensure_secret(): void {
		if ( ! get_option( 'hs_secret' ) ) {
			add_option( 'hs_secret', bin2hex( random_bytes( 32 ) ), '', 'no' );
		}
	}

	private static function seed_default_event(): void {
		global $wpdb;
		$table = self::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $count > 0 ) {
			return;
		}
		$wpdb->insert(
			$table,
			array(
				'title'         => 'Obecní ples 2027',
				'event_start'   => '2027-02-13 19:00:00',
				'venue'         => '',
				'description'   => '',
				'price'         => 0,
				'capacity'      => 130,
				'max_per_order' => 12,
				'hold_days'     => 5,
				'sales_open'    => 0,
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}
}

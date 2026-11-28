<?php
namespace HostinShop\Admin;

use HostinShop\CheckinPage;
use HostinShop\Events;
use HostinShop\Install;
use HostinShop\Notifications;
use HostinShop\Orders;
use HostinShop\Plugin;
use HostinShop\Rest;
use HostinShop\Settings;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin screens and their form handlers.
 */
final class Admin {

	private const MESSAGES = array(
		'saved'      => 'Uloženo.',
		'opened'     => 'Prodej byl otevřen.',
		'closed'     => 'Prodej byl uzavřen.',
		'paid'       => 'Objednávka označena jako zaplacená, vstupenky odeslány e-mailem.',
		'cancelled'  => 'Objednávka zrušena.',
		'resent'     => 'E-mail byl znovu odeslán.',
		'extended'   => 'Splatnost prodloužena.',
		'created'    => 'Objednávka vytvořena.',
		'anonymized' => 'Osobní údaje objednávek akce byly anonymizovány.',
		'table'      => 'Stoly upraveny.',
		'checkin'    => 'Odbavení vstupenky zrušeno.',
		'noop'       => 'Žádná změna.',
	);

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );

		$actions = array( 'save_event', 'toggle_sales', 'order_action', 'save_order', 'create_order', 'table_action', 'save_settings', 'export_csv', 'print_list', 'anonymize' );
		foreach ( $actions as $action ) {
			add_action( 'admin_post_hs_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	public static function menu(): void {
		$cap = Install::CAP_MANAGE;
		add_menu_page( 'Vstupenky', 'Vstupenky', $cap, 'hs-orders', array( self::class, 'page_orders' ), 'dashicons-tickets-alt', 26 );
		add_submenu_page( 'hs-orders', 'Objednávky', 'Objednávky', $cap, 'hs-orders', array( self::class, 'page_orders' ) );
		add_submenu_page( 'hs-orders', 'Nová objednávka', 'Nová objednávka', $cap, 'hs-new-order', array( self::class, 'page_new_order' ) );
		add_submenu_page( 'hs-orders', 'Zasedací pořádek', 'Zasedací pořádek', $cap, 'hs-seating', array( self::class, 'page_seating' ) );
		add_submenu_page( 'hs-orders', 'Akce a prodej', 'Akce a prodej', $cap, 'hs-events', array( self::class, 'page_events' ) );
		add_submenu_page( 'hs-orders', 'Nastavení', 'Nastavení', $cap, 'hs-settings', array( self::class, 'page_settings' ) );
		add_submenu_page( 'hs-orders', 'Odbavení', 'Odbavení (vstup) ↗', Install::CAP_CHECKIN, 'hs-checkin-link', array( self::class, 'page_checkin_link' ) );
	}

	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'hs-' ) ) {
			return;
		}
		wp_enqueue_style( 'hs-admin', HS_URL . 'assets/css/admin.css', array(), HS_VERSION );
		if ( false !== strpos( $hook, 'hs-seating' ) ) {
			wp_enqueue_script( 'hs-seating', HS_URL . 'assets/js/seating.js', array(), HS_VERSION, true );
			wp_localize_script(
				'hs-seating',
				'HS_SEATING',
				array(
					'restUrl' => esc_url_raw( rest_url( Rest::NS . '/seating/assign' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
				)
			);
		}
	}

	/* ================================================================== Pages */

	public static function page_orders(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['order'] ) ) {
			$order = Orders::get( (int) $_GET['order'] );
			if ( ! $order ) {
				echo '<div class="wrap"><p>Objednávka nenalezena.</p></div>';
				return;
			}
			self::view(
				'order-detail',
				array(
					'order'   => $order,
					'event'   => Events::get( (int) $order->event_id ),
					'tickets' => Tickets::for_order( (int) $order->id ),
				)
			);
			return;
		}

		$event   = self::current_event();
		$filters = array(
			'event_id' => $event ? (int) $event->id : 0,
			'status'   => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
		);
		// phpcs:enable
		self::view(
			'orders',
			array(
				'event'   => $event,
				'events'  => Events::all(),
				'filters' => $filters,
				'orders'  => $event ? Orders::query( $filters ) : array(),
				'stats'   => $event ? Events::stats( (int) $event->id ) : array(),
			)
		);
	}

	public static function page_new_order(): void {
		$event = self::current_event();
		self::view(
			'new-order',
			array(
				'event'  => $event,
				'events' => Events::all(),
			)
		);
	}

	public static function page_seating(): void {
		$event = self::current_event();
		self::view(
			'seating',
			array(
				'event'   => $event,
				'events'  => Events::all(),
				'tables'  => $event ? Events::tables( (int) $event->id ) : array(),
				'tickets' => $event ? Tickets::for_event( (int) $event->id ) : array(),
			)
		);
	}

	public static function page_events(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : -1;
		self::view(
			'events',
			array(
				'events' => Events::all(),
				'edit'   => $edit > 0 ? Events::get( $edit ) : null,
				'is_new' => 0 === $edit,
			)
		);
	}

	public static function page_settings(): void {
		self::view( 'settings', array( 'settings' => Settings::all() ) );
	}

	public static function page_checkin_link(): void {
		$url = CheckinPage::url();
		echo '<div class="wrap"><h1>Odbavení vstupenek</h1>';
		echo '<p>Obrazovka pro kontrolu vstupenek je určená pro mobilní telefon pořadatele:</p>';
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( $url ) . '" target="_blank">Otevřít odbavení</a></p>';
		echo '<p><code>' . esc_html( $url ) . '</code></p>';
		echo '<p>Pořadatelům na vstupu vytvořte uživatelský účet s rolí <strong>„Pořadatel – odbavení vstupenek“</strong> (Uživatelé → Přidat nového). Tato role nemá přístup k ničemu jinému.</p></div>';
	}

	/* ================================================================== Handlers */

	public static function handle_save_event(): void {
		self::guard( 'hs_save_event' );
		$id = (int) ( $_POST['id'] ?? 0 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Events::save
		$id = Events::save( wp_unslash( $_POST ), $id );
		self::back( admin_url( 'admin.php?page=hs-events&edit=' . $id ), 'saved' );
	}

	public static function handle_toggle_sales(): void {
		self::guard( 'hs_toggle_sales' );
		$id   = (int) ( $_POST['id'] ?? 0 );
		$open = ! empty( $_POST['open'] );
		Events::set_sales_open( $id, $open );
		self::back( wp_get_referer() ?: admin_url( 'admin.php?page=hs-events' ), $open ? 'opened' : 'closed' );
	}

	public static function handle_order_action(): void {
		self::guard( 'hs_order_action' );
		$order = Orders::get( (int) ( $_POST['order_id'] ?? 0 ) );
		if ( ! $order ) {
			wp_die( 'Objednávka nenalezena.' );
		}
		$do  = sanitize_key( $_POST['do'] ?? '' );
		$msg = 'noop';

		switch ( $do ) {
			case 'paid':
				$msg = Orders::mark_paid( $order, 'admin' ) ? 'paid' : 'noop';
				break;
			case 'cancel':
				$msg = Orders::cancel( $order, ! empty( $_POST['notify'] ) ) ? 'cancelled' : 'noop';
				break;
			case 'resend':
				if ( 'paid' === $order->status ) {
					Notifications::tickets( $order );
				} else {
					Notifications::order_received( $order );
				}
				$msg = 'resent';
				break;
			case 'extend':
				Orders::extend( $order, max( 1, (int) ( $_POST['days'] ?? 3 ) ) );
				$msg = 'extended';
				break;
			case 'undo_checkin':
				Tickets::undo_check_in( (int) ( $_POST['ticket_id'] ?? 0 ) );
				$msg = 'checkin';
				break;
		}
		self::back( admin_url( 'admin.php?page=hs-orders&order=' . (int) $order->id ), $msg );
	}

	public static function handle_save_order(): void {
		self::guard( 'hs_save_order' );
		$order_id = (int) ( $_POST['order_id'] ?? 0 );
		$post     = wp_unslash( $_POST );
		Orders::update_details( $order_id, $post );
		Tickets::rename( $order_id, (array) ( $post['guest'] ?? array() ) );
		self::back( admin_url( 'admin.php?page=hs-orders&order=' . $order_id ), 'saved' );
	}

	public static function handle_create_order(): void {
		self::guard( 'hs_create_order' );
		$post  = wp_unslash( $_POST );
		$event = Events::get( (int) ( $post['event_id'] ?? 0 ) );
		if ( ! $event ) {
			wp_die( 'Akce nenalezena.' );
		}
		$post['guests'] = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $post['guests_text'] ?? '' ) ) ) ) );
		$order          = Orders::create(
			$event,
			$post,
			array(
				'admin'             => true,
				'paid'              => ! empty( $post['paid'] ),
				'override_capacity' => ! empty( $post['override_capacity'] ),
				'send_email'        => ! empty( $post['send_email'] ),
			)
		);
		if ( is_wp_error( $order ) ) {
			wp_die( esc_html( implode( ' ', $order->get_error_messages() ) ), 'Chyba', array( 'back_link' => true ) );
		}
		self::back( admin_url( 'admin.php?page=hs-orders&order=' . (int) $order->id ), 'created' );
	}

	public static function handle_table_action(): void {
		self::guard( 'hs_table_action' );
		$event_id = (int) ( $_POST['event_id'] ?? 0 );
		$do       = sanitize_key( $_POST['do'] ?? '' );
		$post     = wp_unslash( $_POST );

		if ( 'generate' === $do ) {
			$count  = min( 100, max( 0, (int) ( $post['count'] ?? 0 ) ) );
			$seats  = max( 1, (int) ( $post['seats'] ?? 10 ) );
			$offset = count( Events::tables( $event_id ) );
			for ( $i = 1; $i <= $count; $i++ ) {
				Events::add_table( $event_id, (string) ( $offset + $i ), $seats );
			}
		} elseif ( 'add' === $do ) {
			Events::add_table( $event_id, (string) ( $post['name'] ?? '' ), (int) ( $post['seats'] ?? 10 ) );
		} elseif ( 'update' === $do ) {
			foreach ( (array) ( $post['tables'] ?? array() ) as $table_id => $row ) {
				$table = Events::get_table( (int) $table_id );
				if ( $table && (int) $table->event_id === $event_id ) {
					Events::update_table( (int) $table_id, (string) ( $row['name'] ?? '' ), (int) ( $row['seats'] ?? 0 ) );
				}
			}
		} elseif ( 'delete' === $do ) {
			$table = Events::get_table( (int) ( $post['table_id'] ?? 0 ) );
			if ( $table && (int) $table->event_id === $event_id ) {
				Events::delete_table( (int) $table->id );
			}
		}
		self::back( admin_url( 'admin.php?page=hs-seating&event=' . $event_id ), 'table' );
	}

	public static function handle_save_settings(): void {
		self::guard( 'hs_save_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::save
		$values = (array) wp_unslash( $_POST['settings'] ?? array() );
		// Keep stored secrets when the field is left empty.
		$current = Settings::all();
		foreach ( array( 'stripe_secret_key', 'stripe_webhook_secret' ) as $secret ) {
			if ( empty( $values[ $secret ] ) ) {
				$values[ $secret ] = $current[ $secret ];
			}
		}
		Settings::save( $values );
		self::back( admin_url( 'admin.php?page=hs-settings' ), 'saved' );
	}

	public static function handle_export_csv(): void {
		self::guard( 'hs_export_csv', 'GET' );
		$event = Events::get( (int) ( $_GET['event'] ?? 0 ) );
		if ( ! $event ) {
			wp_die( 'Akce nenalezena.' );
		}
		$type = sanitize_key( $_GET['type'] ?? 'tickets' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $event->title . '-' . $type . '.csv' ) . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.
		$put = static function ( array $row ) use ( $out ) {
			// Neutralize spreadsheet formulas in user-supplied values (CSV injection).
			$row = array_map(
				static function ( $v ) {
					$v = (string) $v;
					return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $v : $v;
				},
				$row
			);
			fputcsv( $out, $row, ';' );
		};

		if ( 'orders' === $type ) {
			$put( array( 'Číslo (VS)', 'Vytvořeno', 'Stav', 'Jméno', 'E-mail', 'Telefon', 'Počet', 'Částka', 'Platba', 'Zaplaceno', 'Přání k usazení', 'Poznámka' ) );
			foreach ( Orders::query( array( 'event_id' => (int) $event->id ) ) as $o ) {
				$put(
					array( $o->vs, Orders::format_utc( $o->created_at ), Orders::STATUSES[ $o->status ] ?? $o->status, $o->buyer_name, $o->email, $o->phone, $o->quantity, $o->total, Orders::METHODS[ $o->payment_method ] ?? $o->payment_method, Orders::format_utc( $o->paid_at ), $o->seating_note, $o->admin_note )
				);
			}
		} else {
			$put( array( 'Č. vstupenky', 'Kód', 'Host', 'Objednatel', 'Objednávka', 'Stav objednávky', 'Stůl', 'Odbaveno' ) );
			foreach ( Tickets::for_event( (int) $event->id ) as $t ) {
				$put(
					array( Tickets::number( $t ), $t->code, Tickets::label( $t ), $t->buyer_name, $t->vs, Orders::STATUSES[ $t->order_status ] ?? $t->order_status, $t->table_name, Orders::format_utc( $t->checked_in_at ) )
				);
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Printable lists – paper backup for the entrance and table plan.
	 */
	public static function handle_print_list(): void {
		self::guard( 'hs_print_list', 'GET' );
		$event = Events::get( (int) ( $_GET['event'] ?? 0 ) );
		if ( ! $event ) {
			wp_die( 'Akce nenalezena.' );
		}
		$by = sanitize_key( $_GET['by'] ?? 'name' );
		// phpcs:ignore WordPress.Security.EscapeOutput -- template escapes
		echo Plugin::render(
			'admin/print',
			array(
				'event'   => $event,
				'by'      => $by,
				'tickets' => Tickets::for_event( (int) $event->id, true ),
				'tables'  => Events::tables( (int) $event->id ),
			)
		);
		exit;
	}

	public static function handle_anonymize(): void {
		self::guard( 'hs_anonymize' );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( 'ANONYMIZOVAT' !== ( $_POST['confirm'] ?? '' ) ) {
			wp_die( 'Pro potvrzení napište ANONYMIZOVAT.', 'Chyba', array( 'back_link' => true ) );
		}
		Events::anonymize( $id );
		self::back( admin_url( 'admin.php?page=hs-events&edit=' . $id ), 'anonymized' );
	}

	/* ================================================================== Helpers */

	/**
	 * @return object|null
	 */
	public static function current_event() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['event'] ) ? (int) $_GET['event'] : 0;
		return $id ? Events::get( $id ) : Events::default_event();
	}

	/**
	 * @param array<string,mixed> $vars
	 */
	private static function view( string $name, array $vars ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code            = isset( $_GET['hs_msg'] ) ? sanitize_key( $_GET['hs_msg'] ) : '';
		$vars['message'] = self::MESSAGES[ $code ] ?? '';
		// phpcs:ignore WordPress.Security.EscapeOutput -- templates escape their output
		echo Plugin::render( 'admin/' . $name, $vars );
	}

	private static function guard( string $action, string $method = 'POST' ): void {
		if ( ! current_user_can( Install::CAP_MANAGE ) ) {
			wp_die( 'Nemáte oprávnění.', 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$nonce = 'GET' === $method ? ( $_GET['_wpnonce'] ?? '' ) : ( $_POST['_wpnonce'] ?? '' );
		if ( ! wp_verify_nonce( (string) $nonce, $action ) ) {
			wp_die( 'Platnost formuláře vypršela, zkuste to prosím znovu.', 'Chyba', array( 'back_link' => true ) );
		}
	}

	private static function back( string $url, string $msg ): void {
		wp_safe_redirect( add_query_arg( 'hs_msg', $msg, remove_query_arg( 'hs_msg', $url ) ) );
		exit;
	}

	/**
	 * Small helper used by templates: admin-post form opening tag.
	 */
	public static function form_open( string $action, string $class = '', string $id = '' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>'
			. '<input type="hidden" name="action" value="hs_' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'hs_' . $action, '_wpnonce', true, false );
	}

	public static function action_url( string $action, array $args = array() ): string {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'hs_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'hs_' . $action );
	}
}

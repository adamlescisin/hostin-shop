<?php
namespace HostinShop;

defined( 'ABSPATH' ) || exit;

/**
 * All e-mails sent by the plugin.
 */
final class Notifications {

	public static function order_received( $order, bool $reminder = false ): bool {
		if ( ! $order->email ) {
			return false;
		}
		$ctx    = self::context( $order );
		$embeds = array();
		$spd    = 'bank' === $order->payment_method ? Orders::spd( $order ) : null;
		if ( $spd ) {
			$png = Qr::png( $spd, 5 );
			if ( $png ) {
				$embeds[]       = array(
					'cid'  => 'qrplatba',
					'data' => $png,
					'name' => 'qr-platba.png',
				);
				$ctx['qr_cid'] = 'qrplatba';
			}
		}
		$ctx['reminder'] = $reminder;

		$subject = ( $reminder ? 'Připomínka platby – ' : 'Objednávka vstupenek – ' ) . $ctx['event']->title . ' (č. ' . $order->vs . ')';
		return self::send( $order->email, $subject, 'emails/order-received', $ctx, $embeds );
	}

	public static function tickets( $order ): bool {
		if ( ! $order->email ) {
			return false;
		}
		$ctx    = self::context( $order );
		$embeds = array();
		foreach ( $ctx['tickets'] as $ticket ) {
			$png = Qr::png( Tickets::payload( $ticket ), 5 );
			if ( $png ) {
				$cid      = 'ticket' . $ticket->id;
				$embeds[] = array(
					'cid'  => $cid,
					'data' => $png,
					'name' => 'vstupenka-' . Tickets::number( $ticket ) . '.png',
				);
				$ticket->qr_cid = $cid;
			}
		}
		$subject = 'Vaše vstupenky – ' . $ctx['event']->title . ' (č. ' . $order->vs . ')';
		return self::send( $order->email, $subject, 'emails/tickets', $ctx, $embeds );
	}

	public static function expired( $order ): bool {
		if ( ! $order->email ) {
			return false;
		}
		$ctx = self::context( $order );
		return self::send( $order->email, 'Rezervace vstupenek propadla – ' . $ctx['event']->title, 'emails/expired', $ctx );
	}

	public static function cancelled( $order ): bool {
		if ( ! $order->email ) {
			return false;
		}
		$ctx = self::context( $order );
		return self::send( $order->email, 'Objednávka vstupenek zrušena – ' . $ctx['event']->title, 'emails/cancelled', $ctx );
	}

	public static function admin_new_order( $order ): bool {
		$to = (string) Settings::get( 'notify_email' );
		if ( ! is_email( $to ) ) {
			return false;
		}
		$ctx            = self::context( $order );
		$ctx['heading'] = 'Nová objednávka vstupenek';
		return self::send( $to, sprintf( '[Vstupenky] Nová objednávka č. %s – %s (%d ks)', $order->vs, $order->buyer_name, $order->quantity ), 'emails/admin', $ctx );
	}

	public static function admin_paid( $order, string $source ): bool {
		$to = (string) Settings::get( 'notify_email' );
		if ( ! is_email( $to ) || 'admin' === $source ) {
			return false;
		}
		$ctx            = self::context( $order );
		$ctx['heading'] = 'Objednávka zaplacena (' . ( 'stripe' === $source ? 'kartou přes Stripe' : $source ) . ')';
		return self::send( $to, sprintf( '[Vstupenky] Zaplaceno č. %s – %s', $order->vs, $order->buyer_name ), 'emails/admin', $ctx );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function context( $order ): array {
		return array(
			'order'     => $order,
			'event'     => Events::get( (int) $order->event_id ),
			'tickets'   => Tickets::for_order( (int) $order->id ),
			'order_url' => Orders::url( $order ),
			'iban'      => Settings::iban(),
			'account'   => (string) Settings::get( 'bank_account' ),
			'contact'   => (string) Settings::get( 'contact_text' ),
			'sender'    => (string) Settings::get( 'sender_name' ),
		);
	}

	/**
	 * @param array<string,mixed> $ctx
	 * @param array<int,array{cid:string,data:string,name:string}> $embeds
	 */
	private static function send( string $to, string $subject, string $template, array $ctx, array $embeds = array() ): bool {
		$content = Plugin::render( $template, $ctx );
		$html    = Plugin::render(
			'emails/layout',
			array(
				'title'   => $subject,
				'content' => $content,
				'contact' => $ctx['contact'],
				'sender'  => $ctx['sender'],
			)
		);
		return Mailer::send( $to, $subject, $html, $embeds );
	}
}

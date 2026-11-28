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
		$ctx             = self::context( $order );
		$ctx['qr_url']   = ( 'bank' === $order->payment_method && Orders::spd( $order ) ) ? QrImage::payment_url( $order ) : null;
		$ctx['reminder'] = $reminder;

		$subject = ( $reminder ? 'Připomínka platby – ' : 'Objednávka vstupenek – ' ) . $ctx['event']->title . ' (č. ' . $order->vs . ')';
		return self::send( $order->email, $subject, 'emails/order-received', $ctx );
	}

	public static function tickets( $order ): bool {
		if ( ! $order->email ) {
			return false;
		}
		$ctx         = self::context( $order );
		$attachments = array();
		foreach ( $ctx['tickets'] as $ticket ) {
			if ( 'active' !== $ticket->status ) {
				continue;
			}
			// Shown in the e-mail body via URL; attached as a file as a backup (images blocked / offline).
			$ticket->qr_url = QrImage::ticket_url( $ticket );
			$png            = Qr::png( Tickets::payload( $ticket ), 8 );
			if ( $png ) {
				$attachments[ 'vstupenka-' . Tickets::number( $ticket ) . '.png' ] = $png;
			}
		}
		$subject = 'Vaše vstupenky – ' . $ctx['event']->title . ' (č. ' . $order->vs . ')';
		return self::send( $order->email, $subject, 'emails/tickets', $ctx, $attachments );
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
	 * @param array<string,string> $attachments File name => binary content.
	 */
	private static function send( string $to, string $subject, string $template, array $ctx, array $attachments = array() ): bool {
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
		return Mailer::send( $to, $subject, $html, $attachments );
	}
}

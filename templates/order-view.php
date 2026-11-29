<?php
/**
 * Public order detail: payment instructions or tickets.
 *
 * @var object      $order
 * @var object|null $event
 * @var object[]    $tickets
 * @var string      $notice
 * @var bool        $is_new
 * @var string|null $iban
 * @var string      $account
 * @var string|null $qr
 * @var bool        $stripe
 * @var string      $contact
 */
use HostinShop\Events;
use HostinShop\Frontend;
use HostinShop\Orders;
use HostinShop\PaymentQr;
use HostinShop\Qr;
use HostinShop\TicketCode;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

$hs_status_class = array(
	'pending'   => 'hs-badge--pending',
	'paid'      => 'hs-badge--paid',
	'expired'   => 'hs-badge--void',
	'cancelled' => 'hs-badge--void',
);
?>
<div class="hs-shop hs-order" id="hs-shop">

	<?php if ( $notice ) : ?>
		<div class="hs-box hs-info" role="status"><?php echo esc_html( $notice ); ?></div>
	<?php endif; ?>
	<?php if ( $is_new && 'pending' === $order->status ) : ?>
		<div class="hs-box hs-success" role="status"><strong>Děkujeme, objednávka byla přijata.</strong> Potvrzení s platebními údaji jsme poslali na <?php echo esc_html( $order->email ); ?>.</div>
	<?php endif; ?>

	<div class="hs-box">
		<div class="hs-order__head">
			<h2>Objednávka č. <?php echo esc_html( $order->vs ); ?></h2>
			<span class="hs-badge <?php echo esc_attr( $hs_status_class[ $order->status ] ?? '' ); ?>"><?php echo esc_html( Orders::STATUSES[ $order->status ] ?? $order->status ); ?></span>
		</div>
		<ul class="hs-event__meta">
			<?php if ( $event ) : ?>
				<li><span>Akce</span> <strong><?php echo esc_html( $event->title ); ?></strong></li>
				<li><span>Termín</span> <strong><?php echo esc_html( Events::format_start( $event ) ); ?></strong></li>
				<?php if ( $event->venue ) : ?>
					<li><span>Místo</span> <strong><?php echo esc_html( $event->venue ); ?></strong></li>
				<?php endif; ?>
			<?php endif; ?>
			<li><span>Objednatel</span> <strong><?php echo esc_html( $order->buyer_name ); ?></strong></li>
			<li><span>Vstupenky</span> <strong><?php echo esc_html( $order->quantity . ' ks' ); ?></strong></li>
			<li><span>Celkem</span> <strong><?php echo esc_html( Orders::format_price( (int) $order->total ) ); ?></strong></li>
			<?php if ( 'pending' === $order->status && $order->expires_at ) : ?>
				<li><span>Zaplaťte do</span> <strong><?php echo esc_html( Orders::format_utc( $order->expires_at ) ); ?></strong></li>
			<?php endif; ?>
		</ul>
	</div>

	<?php if ( 'pending' === $order->status ) : ?>
		<div class="hs-box hs-pay">
			<h3>Platba</h3>
			<?php if ( $iban ) : ?>
				<div class="hs-pay__bank">
					<?php if ( $qr ) : ?>
						<figure class="hs-pay__qr">
							<img src="<?php echo esc_attr( $qr ); ?>" width="220" height="220" alt="QR platba">
							<figcaption>Naskenujte v aplikaci své banky</figcaption>
						</figure>
					<?php endif; ?>
					<dl class="hs-pay__details">
						<dt>Číslo účtu</dt><dd><strong><?php echo esc_html( $account ?: PaymentQr::format_iban( $iban ) ); ?></strong></dd>
						<dt>IBAN</dt><dd><?php echo esc_html( PaymentQr::format_iban( $iban ) ); ?></dd>
						<dt>Částka</dt><dd><strong><?php echo esc_html( Orders::format_price( (int) $order->total ) ); ?></strong></dd>
						<dt>Variabilní symbol</dt><dd><strong class="hs-big"><?php echo esc_html( $order->vs ); ?></strong></dd>
					</dl>
				</div>
				<p class="hs-help">Po připsání platby na účet (obvykle 1–2 pracovní dny) Vám pošleme vstupenky e-mailem.</p>
			<?php endif; ?>

			<?php if ( $stripe ) : ?>
				<form method="post" action="#hs-shop" class="hs-pay__card">
					<input type="hidden" name="hs_action" value="stripe_pay">
					<input type="hidden" name="token" value="<?php echo esc_attr( $order->token ); ?>">
					<?php wp_nonce_field( 'hs_stripe_' . $order->token, 'hs_nonce' ); ?>
					<button type="submit" class="hs-button"><?php echo $iban ? 'Nebo zaplatit kartou online' : 'Zaplatit kartou online'; ?></button>
				</form>
			<?php endif; ?>
		</div>
	<?php elseif ( 'paid' === $order->status ) : ?>
		<div class="hs-box hs-success">
			<strong>Zaplaceno – děkujeme!</strong> Níže jsou Vaše vstupenky. Při vstupu ukažte QR kód (v telefonu nebo vytištěný). Číslo stolu Vám sdělí pořadatelé při vstupu.
			<?php
			$hs_active = array_filter(
				$tickets,
				static function ( $t ) {
					return 'active' === $t->status;
				}
			);
			?>
			<div class="hs-print-actions">
				<?php if ( count( $hs_active ) > 1 ) : ?>
					<a class="hs-button hs-button--ghost" href="<?php echo esc_url( Frontend::print_url( $order, 'all' ) ); ?>" target="_blank" rel="noopener">Vytisknout vše na jednu stránku</a>
					<a class="hs-button hs-button--ghost" href="<?php echo esc_url( Frontend::print_url( $order, 'separate' ) ); ?>" target="_blank" rel="noopener">Každou vstupenku na zvláštní stránku</a>
				<?php else : ?>
					<a class="hs-button hs-button--ghost" href="<?php echo esc_url( Frontend::print_url( $order, 'separate' ) ); ?>" target="_blank" rel="noopener">Vytisknout vstupenku</a>
				<?php endif; ?>
			</div>
		</div>
		<div class="hs-tickets">
			<?php foreach ( $tickets as $hs_ticket ) : ?>
				<?php if ( 'active' !== $hs_ticket->status ) { continue; } ?>
				<div class="hs-ticket">
					<img class="hs-ticket__qr" src="<?php echo esc_attr( Qr::svg_data_uri( Tickets::payload( $hs_ticket ) ) ); ?>" width="180" height="180" alt="QR kód vstupenky">
					<div class="hs-ticket__info">
						<div class="hs-ticket__event"><?php echo esc_html( $event ? $event->title : '' ); ?></div>
						<div class="hs-ticket__no">Vstupenka č. <?php echo esc_html( Tickets::number( $hs_ticket ) ); ?></div>
						<div class="hs-ticket__name"><?php echo esc_html( Tickets::label( $hs_ticket, $order ) ); ?></div>
						<div class="hs-ticket__code">Kód: <code><?php echo esc_html( TicketCode::format( $hs_ticket->code ) ); ?></code></div>
						<?php if ( $event ) : ?>
							<div class="hs-ticket__when"><?php echo esc_html( Events::format_start( $event ) ); ?><?php echo $event->venue ? ' · ' . esc_html( $event->venue ) : ''; ?></div>
						<?php endif; ?>
						<?php if ( count( $hs_active ) > 1 ) : ?>
							<a class="hs-ticket__print" href="<?php echo esc_url( Frontend::print_url( $order, Tickets::number( $hs_ticket ) ) ); ?>" target="_blank" rel="noopener">Vytisknout jen tuto vstupenku</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php elseif ( 'expired' === $order->status ) : ?>
		<div class="hs-box hs-error">Rezervace propadla, protože jsme v termínu neobdrželi platbu. Pokud jste již platili, kontaktujte nás prosím.</div>
	<?php else : ?>
		<div class="hs-box hs-error">Objednávka byla zrušena.</div>
	<?php endif; ?>

	<?php if ( $contact ) : ?>
		<p class="hs-help"><?php echo nl2br( esc_html( $contact ) ); ?></p>
	<?php endif; ?>
</div>

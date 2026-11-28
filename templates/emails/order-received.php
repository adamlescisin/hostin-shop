<?php
/**
 * Order received / payment reminder.
 *
 * @var object      $order
 * @var object      $event
 * @var object[]    $tickets
 * @var string      $order_url
 * @var string|null $iban
 * @var string      $account
 * @var bool        $reminder
 * @var string|null $qr_url
 */
use HostinShop\Orders;
use HostinShop\PaymentQr;
use HostinShop\Plugin;

defined( 'ABSPATH' ) || exit;

$hs_deadline = Orders::format_utc( $order->expires_at );
$hs_btn      = 'display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:6px;font-weight:bold;';
?>
<h1 style="font-size:22px;margin:0 0 12px 0;"><?php echo $reminder ? 'Připomínka platby vstupenek' : 'Děkujeme za objednávku'; ?></h1>

<?php if ( $reminder ) : ?>
	<p>Dobrý den, zatím jsme neobdrželi platbu za Vaši objednávku vstupenek. Rezervace platí do <strong><?php echo esc_html( $hs_deadline ); ?></strong>, poté vstupenky uvolníme dalším zájemcům.</p>
<?php else : ?>
	<p>Dobrý den, Vaše vstupenky jsou rezervované. Objednávku dokončíte zaplacením <strong>do <?php echo esc_html( $hs_deadline ); ?></strong>. Po přijetí platby Vám pošleme vstupenky s QR kódy.</p>
<?php endif; ?>

<?php echo Plugin::render( 'emails/_summary', compact( 'order', 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

<?php if ( 'bank' === $order->payment_method && $iban ) : ?>
	<h2 style="font-size:17px;margin:20px 0 8px 0;">Platba převodem / QR platbou</h2>
	<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;font-size:14px;background:#f9fafb;border-radius:6px;">
		<tr><td style="padding:10px 12px 4px;color:#6b7280;">Číslo účtu</td><td style="padding:10px 12px 4px;font-weight:bold;"><?php echo esc_html( $account ?: PaymentQr::format_iban( $iban ) ); ?></td></tr>
		<tr><td style="padding:4px 12px;color:#6b7280;">IBAN</td><td style="padding:4px 12px;"><?php echo esc_html( PaymentQr::format_iban( $iban ) ); ?></td></tr>
		<tr><td style="padding:4px 12px;color:#6b7280;">Částka</td><td style="padding:4px 12px;font-weight:bold;"><?php echo esc_html( Orders::format_price( (int) $order->total ) ); ?></td></tr>
		<tr><td style="padding:4px 12px 10px;color:#6b7280;">Variabilní symbol</td><td style="padding:4px 12px 10px;font-weight:bold;font-size:16px;"><?php echo esc_html( $order->vs ); ?></td></tr>
	</table>
	<?php if ( ! empty( $qr_url ) ) : ?>
		<p style="margin:16px 0 4px 0;">Nebo naskenujte QR kód v aplikaci své banky:</p>
		<p style="margin:0;"><img src="<?php echo esc_url( $qr_url ); ?>" width="200" height="200" alt="QR platba" style="display:block;border:0;width:200px;height:200px;"></p>
	<?php endif; ?>
	<p style="font-size:13px;color:#6b7280;">Prosíme, uveďte správný variabilní symbol – podle něj platbu přiřadíme k Vaší objednávce. Spárování převodu může trvat 1–2 pracovní dny.</p>
<?php endif; ?>

<p style="margin:22px 0;">
	<a href="<?php echo esc_url( $order_url ); ?>" style="<?php echo esc_attr( $hs_btn ); ?>"><?php echo 'stripe' === $order->payment_method ? 'Zaplatit kartou' : 'Zobrazit objednávku'; ?></a>
</p>
<?php if ( 'stripe' === $order->payment_method ) : ?>
	<p style="font-size:13px;color:#6b7280;">Pokud jste platbu kartou ještě nedokončili, můžete ji provést přes tlačítko výše. Na stránce objednávky je k dispozici i platba převodem.</p>
<?php endif; ?>

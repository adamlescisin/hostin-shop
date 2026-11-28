<?php
/**
 * Payment confirmed – tickets with QR codes.
 *
 * @var object   $order
 * @var object   $event
 * @var object[] $tickets
 * @var string   $order_url
 */
use HostinShop\Plugin;
use HostinShop\TicketCode;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:22px;margin:0 0 12px 0;">Platba přijata – zde jsou Vaše vstupenky</h1>
<p>Dobrý den, děkujeme, Vaše objednávka je zaplacená. Každý host má vlastní vstupenku s QR kódem, který se kontroluje při vstupu. Vstupenky můžete ukázat v telefonu nebo vytisknout.</p>

<?php echo Plugin::render( 'emails/_summary', compact( 'order', 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

<p style="background:#eff6ff;border-radius:6px;padding:12px 14px;font-size:14px;"><strong>Zasedací pořádek:</strong> číslo stolu se dozvíte při vstupu – po naskenování vstupenky Vám ho sdělí pořadatelé.</p>

<?php foreach ( $tickets as $hs_ticket ) : ?>
	<?php if ( 'active' !== $hs_ticket->status ) { continue; } ?>
	<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border:2px dashed #d1d5db;border-radius:8px;margin:14px 0;">
		<tr>
			<td style="padding:14px;vertical-align:middle;" width="170">
				<?php if ( ! empty( $hs_ticket->qr_url ) ) : ?>
					<img src="<?php echo esc_url( $hs_ticket->qr_url ); ?>" width="160" height="160" alt="QR kód vstupenky č. <?php echo esc_attr( Tickets::number( $hs_ticket ) ); ?>" style="display:block;border:0;width:160px;height:160px;">
				<?php endif; ?>
			</td>
			<td style="padding:14px;vertical-align:middle;font-size:14px;">
				<div style="color:#6b7280;font-size:12px;text-transform:uppercase;letter-spacing:1px;"><?php echo esc_html( $event->title ); ?></div>
				<div style="font-size:20px;font-weight:bold;margin:4px 0;">Vstupenka č. <?php echo esc_html( Tickets::number( $hs_ticket ) ); ?></div>
				<div style="font-size:16px;"><?php echo esc_html( Tickets::label( $hs_ticket, $order ) ); ?></div>
				<div style="color:#6b7280;margin-top:6px;">Kód: <span style="font-family:monospace;font-size:15px;color:#111827;"><?php echo esc_html( TicketCode::format( $hs_ticket->code ) ); ?></span></div>
			</td>
		</tr>
	</table>
<?php endforeach; ?>

<p style="margin:22px 0;">
	<a href="<?php echo esc_url( $order_url ); ?>" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:6px;font-weight:bold;">Vstupenky online / k tisku</a>
</p>
<p style="font-size:13px;color:#6b7280;">QR kódy najdete také v přílohách tohoto e-mailu (vstupenka-001.png …), pokud se Vám obrázky nezobrazují.</p>
<p style="font-size:13px;color:#6b7280;">Číslo vstupenky slouží zároveň jako slosovatelné číslo do tomboly. Vstupenky prosím nesdílejte veřejně – každý QR kód lze při vstupu použít jen jednou.</p>

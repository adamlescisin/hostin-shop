<?php
/**
 * Order summary table (shared partial).
 *
 * @var object $order
 * @var object $event
 */
use HostinShop\Events;
use HostinShop\Orders;

defined( 'ABSPATH' ) || exit;

$hs_rows = array(
	'Akce'              => $event->title,
	'Termín'            => Events::format_start( $event ),
	'Místo'             => $event->venue,
	'Číslo objednávky'  => $order->vs,
	'Objednatel'        => $order->buyer_name,
	'Počet vstupenek'   => $order->quantity . ' ks',
	'Cena celkem'       => Orders::format_price( (int) $order->total ),
);
if ( '' !== trim( (string) $order->seating_note ) ) {
	$hs_rows['Přání k usazení'] = $order->seating_note;
}
?>
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;margin:16px 0;font-size:14px;">
	<?php foreach ( $hs_rows as $hs_label => $hs_value ) : ?>
		<?php if ( '' === (string) $hs_value ) { continue; } ?>
		<tr>
			<td style="padding:6px 0;color:#6b7280;width:42%;vertical-align:top;"><?php echo esc_html( $hs_label ); ?></td>
			<td style="padding:6px 0;font-weight:bold;vertical-align:top;"><?php echo nl2br( esc_html( (string) $hs_value ) ); ?></td>
		</tr>
	<?php endforeach; ?>
</table>

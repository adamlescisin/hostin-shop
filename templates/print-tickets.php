<?php
/**
 * Stand-alone printable tickets (no theme), opened from the order page.
 *
 * @var object   $order
 * @var object   $event
 * @var object[] $tickets Tickets to print (active only).
 * @var string   $mode    'all' = several per page, 'separate' = one ticket per page (also used for a single ticket).
 * @var string   $back    URL of the order page.
 */
use HostinShop\Events;
use HostinShop\Qr;
use HostinShop\TicketCode;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

$hs_big = 'separate' === $mode;
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( 'Vstupenky – ' . $event->title . ' (č. ' . $order->vs . ')' ); ?></title>
<style>
	@page { size: A4; margin: 14mm; }
	* { box-sizing: border-box; }
	body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111827; background: #f3f4f6; }
	.toolbar { position: sticky; top: 0; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 12px 16px; background: #111827; color: #fff; font-size: 14px; }
	.toolbar button, .toolbar a { font: inherit; font-weight: 700; padding: 10px 18px; border-radius: 6px; border: 0; cursor: pointer; text-decoration: none; }
	.toolbar button { background: #2563eb; color: #fff; }
	.toolbar a { background: #374151; color: #fff; }
	.sheet { max-width: 800px; margin: 20px auto; padding: 0 16px; }

	.ticket { background: #fff; border: 2px dashed #9ca3af; border-radius: 10px; padding: 6mm; margin: 0 0 6mm; display: flex; gap: 7mm; align-items: center; break-inside: avoid; page-break-inside: avoid; }
	.ticket img { width: 45mm; height: 45mm; flex: 0 0 auto; }
	.event { text-transform: uppercase; letter-spacing: 1.5px; color: #6b7280; font-size: 11pt; }
	.no { font-size: 20pt; font-weight: 700; margin: 2mm 0 1mm; }
	.name { font-size: 15pt; }
	.code { margin-top: 2mm; color: #374151; font-size: 11pt; }
	.code b { font-family: "Courier New", monospace; font-size: 13pt; letter-spacing: 1px; color: #111827; }
	.when { margin-top: 1mm; color: #374151; font-size: 11pt; }
	.note { margin-top: 3mm; color: #6b7280; font-size: 9.5pt; }

	/* One ticket per page: large, centered layout. */
	.big .ticket { flex-direction: column; text-align: center; padding: 14mm 10mm; margin: 0 0 10mm; min-height: 200mm; justify-content: center; gap: 6mm; }
	.big .ticket img { width: 95mm; height: 95mm; }
	.big .event { font-size: 13pt; }
	.big .no { font-size: 30pt; }
	.big .name { font-size: 22pt; }
	.big .code { font-size: 13pt; }
	.big .code b { font-size: 17pt; }
	.big .when { font-size: 13pt; }
	.big .note { font-size: 11pt; max-width: 130mm; }

	@media print {
		body { background: #fff; }
		.toolbar { display: none; }
		.sheet { max-width: none; margin: 0; padding: 0; }
		.big .ticket { margin: 0; min-height: 0; height: 265mm; break-after: page; page-break-after: always; }
		.big .ticket:last-child { break-after: auto; page-break-after: auto; }
	}
</style>
</head>
<body class="<?php echo $hs_big ? 'big' : ''; ?>">
<div class="toolbar">
	<button type="button" onclick="window.print()">Vytisknout</button>
	<a href="<?php echo esc_url( $back ); ?>">Zpět na objednávku</a>
	<span><?php echo esc_html( count( $tickets ) . ( 1 === count( $tickets ) ? ' vstupenka' : ( count( $tickets ) < 5 ? ' vstupenky' : ' vstupenek' ) ) . ( $hs_big && count( $tickets ) > 1 ? ' · každá na samostatné stránce' : '' ) ); ?></span>
</div>
<div class="sheet">
	<?php foreach ( $tickets as $hs_t ) : ?>
		<div class="ticket">
			<img src="<?php echo esc_attr( Qr::svg_data_uri( Tickets::payload( $hs_t ) ) ); ?>" alt="QR kód vstupenky">
			<div>
				<div class="event"><?php echo esc_html( $event->title ); ?></div>
				<div class="no">Vstupenka č. <?php echo esc_html( Tickets::number( $hs_t ) ); ?></div>
				<div class="name"><?php echo esc_html( Tickets::label( $hs_t, $order ) ); ?></div>
				<div class="code">Kód: <b><?php echo esc_html( TicketCode::format( $hs_t->code ) ); ?></b></div>
				<div class="when"><?php echo esc_html( Events::format_start( $event ) . ( $event->venue ? ' · ' . $event->venue : '' ) ); ?></div>
				<div class="note">Při vstupu předložte QR kód. Číslo stolu Vám sdělí pořadatelé. Číslo vstupenky slouží i do tomboly.</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
</body>
</html>

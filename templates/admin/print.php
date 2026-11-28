<?php
/**
 * Printable guest list (by name) or table plan (by table) – paper backup.
 *
 * @var object   $event
 * @var string   $by
 * @var object[] $tickets Paid tickets.
 * @var object[] $tables
 */
use HostinShop\Events;
use HostinShop\TicketCode;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

$hs_rows = $tickets;
usort(
	$hs_rows,
	static function ( $a, $b ) {
		return strcasecmp( remove_accents( Tickets::label( $a ) ), remove_accents( Tickets::label( $b ) ) );
	}
);
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<title><?php echo esc_html( $event->title ); ?> – <?php echo 'table' === $by ? 'zasedací pořádek' : 'seznam hostů'; ?></title>
<style>
	body { font-family: Arial, sans-serif; font-size: 12px; margin: 20px; color: #000; }
	h1 { font-size: 18px; margin: 0 0 4px; }
	table { border-collapse: collapse; width: 100%; margin-top: 10px; }
	th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
	th { background: #eee; }
	.box { width: 18px; }
	.tables { columns: 2; column-gap: 24px; }
	.tbl { break-inside: avoid; margin-bottom: 14px; }
	.tbl h2 { font-size: 15px; margin: 0 0 4px; border-bottom: 2px solid #000; }
	.tbl ol { margin: 0; padding-left: 20px; }
	.noprint { margin-bottom: 12px; }
	@media print { .noprint { display: none; } }
</style>
</head>
<body>
<div class="noprint"><button onclick="window.print()">Vytisknout</button></div>
<h1><?php echo esc_html( $event->title ); ?> – <?php echo 'table' === $by ? 'zasedací pořádek' : 'seznam hostů (záloha pro vstup)'; ?></h1>
<div><?php echo esc_html( Events::format_start( $event ) ); ?> · zaplacených vstupenek: <?php echo esc_html( (string) count( $tickets ) ); ?> · vytištěno <?php echo esc_html( wp_date( 'j. n. Y G:i' ) ); ?></div>

<?php if ( 'table' === $by ) : ?>
	<div class="tables">
	<?php
	$hs_by_table = array();
	foreach ( $hs_rows as $hs_t ) {
		$hs_by_table[ (int) $hs_t->table_id ][] = $hs_t;
	}
	foreach ( $tables as $hs_tb ) :
		$hs_list = $hs_by_table[ $hs_tb->id ] ?? array();
		?>
		<div class="tbl">
			<h2>Stůl <?php echo esc_html( $hs_tb->name ); ?> (<?php echo esc_html( count( $hs_list ) . '/' . $hs_tb->seats ); ?>)</h2>
			<ol>
				<?php foreach ( $hs_list as $hs_t ) : ?>
					<li><?php echo esc_html( Tickets::label( $hs_t ) ); ?> <small>(č. <?php echo esc_html( Tickets::number( $hs_t ) ); ?>)</small></li>
				<?php endforeach; ?>
			</ol>
		</div>
	<?php endforeach; ?>
	<?php if ( ! empty( $hs_by_table[0] ) ) : ?>
		<div class="tbl">
			<h2>Bez stolu (<?php echo esc_html( (string) count( $hs_by_table[0] ) ); ?>)</h2>
			<ol>
				<?php foreach ( $hs_by_table[0] as $hs_t ) : ?>
					<li><?php echo esc_html( Tickets::label( $hs_t ) ); ?> <small>(č. <?php echo esc_html( Tickets::number( $hs_t ) ); ?>)</small></li>
				<?php endforeach; ?>
			</ol>
		</div>
	<?php endif; ?>
	</div>
<?php else : ?>
	<table>
		<thead><tr><th class="box">✔</th><th>Host</th><th>Stůl</th><th>Č. vstupenky</th><th>Kód</th><th>Objednatel</th></tr></thead>
		<tbody>
		<?php foreach ( $hs_rows as $hs_t ) : ?>
			<tr>
				<td class="box"><?php echo $hs_t->checked_in_at ? '✔' : ''; ?></td>
				<td><strong><?php echo esc_html( Tickets::label( $hs_t ) ); ?></strong></td>
				<td><strong><?php echo esc_html( (string) $hs_t->table_name ); ?></strong></td>
				<td><?php echo esc_html( Tickets::number( $hs_t ) ); ?></td>
				<td><?php echo esc_html( TicketCode::format( $hs_t->code ) ); ?></td>
				<td><?php echo esc_html( $hs_t->buyer_name . ' (' . $hs_t->vs . ')' ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
</body>
</html>

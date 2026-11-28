<?php
/**
 * Seating planner: drag guests (or whole orders) onto tables.
 *
 * @var object|null $event
 * @var object[]    $events
 * @var object[]    $tables
 * @var object[]    $tickets Active tickets of paid + pending orders.
 * @var string      $message
 */
use HostinShop\Admin\Admin;
use HostinShop\Plugin;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

$hs_orders   = array();
$hs_by_table = array();
foreach ( $tickets as $hs_t ) {
	if ( ! isset( $hs_orders[ $hs_t->order_id ] ) ) {
		$hs_orders[ $hs_t->order_id ] = array(
			'buyer'   => $hs_t->buyer_name,
			'vs'      => $hs_t->vs,
			'note'    => (string) $hs_t->seating_note,
			'status'  => $hs_t->order_status,
			'tickets' => array(),
		);
	}
	$hs_orders[ $hs_t->order_id ]['tickets'][] = $hs_t;
	if ( $hs_t->table_id ) {
		$hs_by_table[ $hs_t->table_id ][] = $hs_t;
	}
}
$hs_table_ids  = array_map(
	static function ( $tb ) {
		return (int) $tb->id;
	},
	$tables
);
$hs_total_seat = array_sum(
	array_map(
		static function ( $tb ) {
			return (int) $tb->seats;
		},
		$tables
	)
);

/**
 * Guest chip markup.
 */
$hs_chip = static function ( $t, $order ) {
	$hue = ( (int) $t->order_id * 137 ) % 360; // golden-angle spread: neighbouring orders get distinct colours
	return sprintf(
		'<li class="hs-chip%s" draggable="true" data-ticket="%d" data-order="%d" style="--hs-hue:%d" title="%s"><b>%s</b> %s</li>',
		'pending' === $order['status'] ? ' is-pending' : '',
		(int) $t->id,
		(int) $t->order_id,
		$hue,
		esc_attr( 'Objednávka ' . $order['vs'] . ' – ' . $order['buyer'] . ( 'pending' === $order['status'] ? ' (nezaplaceno)' : '' ) . ( $order['note'] ? "\nPřání: " . $order['note'] : '' ) ),
		esc_html( Tickets::number( $t ) ),
		esc_html( Tickets::label( $t ) )
	);
};
?>
<div class="wrap hs-wrap">
	<?php echo Plugin::render( 'admin/_header', array( 'title' => 'Zasedací pořádek', 'page' => 'hs-seating', 'event' => $event, 'events' => $events, 'message' => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

	<?php if ( $event ) : ?>
		<div class="hs-toolbar">
			<p class="hs-help-inline">
				Přetáhněte hosta nebo celou objednávku na stůl. Případně klikáním vyberte hosty a pak klikněte na <em>„Přesunout sem“</em> u stolu. Změny se ukládají okamžitě.
				Míst u stolů: <strong><?php echo esc_html( (string) $hs_total_seat ); ?></strong> · vstupenek: <strong><?php echo esc_html( (string) count( $tickets ) ); ?></strong>.
			</p>
			<div class="hs-exports">
				<a class="button" target="_blank" href="<?php echo esc_url( Admin::action_url( 'print_list', array( 'event' => $event->id, 'by' => 'table' ) ) ); ?>">Tisk podle stolů</a>
				<a class="button" target="_blank" href="<?php echo esc_url( Admin::action_url( 'print_list', array( 'event' => $event->id, 'by' => 'name' ) ) ); ?>">Tisk seznamu hostů (záloha pro vstup)</a>
			</div>
		</div>

		<div class="hs-seating" id="hs-seating" data-event="<?php echo esc_attr( (string) $event->id ); ?>">
			<aside class="hs-unassigned hs-drop" data-table="0">
				<h2>Bez stolu <span class="hs-count" data-count-unassigned></span></h2>
				<div class="hs-orders">
					<?php foreach ( $hs_orders as $hs_oid => $hs_o ) : ?>
						<?php
						$hs_free = array_filter(
							$hs_o['tickets'],
							static function ( $t ) use ( $hs_table_ids ) {
								return ! $t->table_id || ! in_array( (int) $t->table_id, $hs_table_ids, true );
							}
						);
						?>
						<div class="hs-order-card" data-order-card="<?php echo esc_attr( (string) $hs_oid ); ?>" draggable="true" <?php echo $hs_free ? '' : 'hidden'; ?>>
							<div class="hs-order-card__head">
								<strong><?php echo esc_html( $hs_o['buyer'] ); ?></strong>
								<span><?php echo esc_html( $hs_o['vs'] . ' · ' . count( $hs_o['tickets'] ) . ' ks' ); ?><?php echo 'pending' === $hs_o['status'] ? ' · <em>nezaplaceno</em>' : ''; ?></span>
							</div>
							<?php if ( $hs_o['note'] ) : ?>
								<div class="hs-order-card__note">„<?php echo esc_html( $hs_o['note'] ); ?>“</div>
							<?php endif; ?>
							<ul class="hs-chips">
								<?php
								foreach ( $hs_free as $hs_t ) {
									echo $hs_chip( $hs_t, $hs_o ); // phpcs:ignore WordPress.Security.EscapeOutput
								}
								?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			</aside>

			<section class="hs-tables">
				<?php foreach ( $tables as $hs_tb ) : ?>
					<div class="hs-table-card hs-drop" data-table="<?php echo esc_attr( (string) $hs_tb->id ); ?>" data-seats="<?php echo esc_attr( (string) $hs_tb->seats ); ?>">
						<div class="hs-table-card__head">
							<h3>Stůl <?php echo esc_html( $hs_tb->name ); ?></h3>
							<span class="hs-count" data-count></span>
							<button type="button" class="button button-small" data-move-here>Přesunout sem</button>
						</div>
						<ul class="hs-chips">
							<?php
							foreach ( $hs_by_table[ $hs_tb->id ] ?? array() as $hs_t ) {
								echo $hs_chip( $hs_t, $hs_orders[ $hs_t->order_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput
							}
							?>
						</ul>
					</div>
				<?php endforeach; ?>
				<?php if ( ! $tables ) : ?>
					<p>Zatím nejsou vytvořené žádné stoly – přidejte je níže.</p>
				<?php endif; ?>
			</section>
		</div>
		<div class="hs-save-status" id="hs-save-status" aria-live="polite"></div>

		<div class="hs-panel">
			<h2>Stoly</h2>
			<div class="hs-table-tools">
				<?php echo Admin::form_open( 'table_action', 'hs-inline-form' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
					<input type="hidden" name="do" value="generate">
					Vytvořit <input type="number" name="count" min="1" max="100" value="13" class="small-text"> stolů po
					<input type="number" name="seats" min="1" max="100" value="10" class="small-text"> místech
					<button class="button">Vytvořit</button>
				</form>
				<?php echo Admin::form_open( 'table_action', 'hs-inline-form' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
					<input type="hidden" name="do" value="add">
					Přidat stůl <input name="name" placeholder="název, např. 14 nebo VIP" required class="regular-text" style="width:180px">
					<input type="number" name="seats" min="1" max="100" value="10" class="small-text"> míst
					<button class="button">Přidat</button>
				</form>
			</div>

			<?php if ( $tables ) : ?>
				<?php echo Admin::form_open( 'table_action' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
					<input type="hidden" name="do" value="update">
					<table class="widefat striped hs-table hs-tables-edit">
						<thead><tr><th>Název stolu</th><th>Míst</th><th>Obsazeno</th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $tables as $hs_tb ) : ?>
							<tr>
								<td><input name="tables[<?php echo esc_attr( (string) $hs_tb->id ); ?>][name]" value="<?php echo esc_attr( $hs_tb->name ); ?>"></td>
								<td><input type="number" min="0" class="small-text" name="tables[<?php echo esc_attr( (string) $hs_tb->id ); ?>][seats]" value="<?php echo esc_attr( (string) $hs_tb->seats ); ?>"></td>
								<td><?php echo esc_html( (string) count( $hs_by_table[ $hs_tb->id ] ?? array() ) ); ?></td>
								<td><button class="button-link button-link-delete" form="hs-del-table-<?php echo esc_attr( (string) $hs_tb->id ); ?>" onclick="return confirm('Smazat stůl? Hosté u něj budou bez stolu.')">smazat</button></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><button class="button button-primary">Uložit stoly</button></p>
				</form>
				<?php foreach ( $tables as $hs_tb ) : ?>
					<?php echo Admin::form_open( 'table_action', '', 'hs-del-table-' . $hs_tb->id ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
						<input type="hidden" name="do" value="delete">
						<input type="hidden" name="table_id" value="<?php echo esc_attr( (string) $hs_tb->id ); ?>">
					</form>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>

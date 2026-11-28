<?php
/**
 * Orders list with stats.
 *
 * @var object|null          $event
 * @var object[]             $events
 * @var array<string,string> $filters
 * @var object[]             $orders
 * @var array<string,int>    $stats
 * @var string               $message
 */
use HostinShop\Admin\Admin;
use HostinShop\Events;
use HostinShop\Orders;
use HostinShop\Plugin;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap hs-wrap">
	<?php echo Plugin::render( 'admin/_header', array( 'title' => 'Objednávky', 'page' => 'hs-orders', 'event' => $event, 'events' => $events, 'message' => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

	<?php if ( ! $event ) : ?>
		<p>Nejdříve <a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-events&edit=0' ) ); ?>">vytvořte akci</a>.</p>
	<?php else : ?>
		<?php $hs_remaining = Events::remaining( $event ); ?>
		<?php if ( ! Events::page_id( $event ) ) : ?>
			<div class="notice notice-warning"><p><strong>Chybí stránka s prodejem.</strong> Vytvořte stránku se shortcodem <code>[hostin_vstupenky akce="<?php echo esc_html( (string) $event->id ); ?>"]</code> nebo ji vyberte v <a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-events&edit=' . $event->id ) ); ?>">nastavení akce</a>. Bez ní odkazy v e-mailech vedou na úvodní stránku webu.</p></div>
		<?php endif; ?>
		<div class="hs-cards">
			<div class="hs-card">
				<span>Prodej</span>
				<strong class="<?php echo $event->sales_open ? 'hs-green' : 'hs-red'; ?>"><?php echo $event->sales_open ? 'Otevřen' : 'Uzavřen'; ?></strong>
				<?php echo Admin::form_open( 'toggle_sales' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $event->id ); ?>">
					<input type="hidden" name="open" value="<?php echo $event->sales_open ? '0' : '1'; ?>">
					<button class="button button-small"><?php echo $event->sales_open ? 'Uzavřít prodej' : 'Otevřít prodej'; ?></button>
				</form>
			</div>
			<div class="hs-card"><span>Zaplaceno</span><strong><?php echo esc_html( (string) $stats['paid_tickets'] ); ?></strong><em><?php echo esc_html( Orders::format_price( $stats['paid_total'] ) ); ?> · <?php echo esc_html( (string) $stats['paid_orders'] ); ?> obj.</em></div>
			<div class="hs-card"><span>Čeká na platbu</span><strong><?php echo esc_html( (string) $stats['pending_tickets'] ); ?></strong><em><?php echo esc_html( Orders::format_price( $stats['pending_total'] ) ); ?> · <?php echo esc_html( (string) $stats['pending_orders'] ); ?> obj.</em></div>
			<div class="hs-card"><span>Volno</span><strong><?php echo esc_html( (string) $hs_remaining ); ?></strong><em>z kapacity <?php echo esc_html( (string) $event->capacity ); ?></em></div>
			<div class="hs-card"><span>Odbaveno</span><strong><?php echo esc_html( (string) $stats['checked_in'] ); ?></strong><em>z <?php echo esc_html( (string) $stats['paid_tickets'] ); ?> zaplacených</em></div>
		</div>

		<div class="hs-toolbar">
			<form method="get" class="hs-filters">
				<input type="hidden" name="page" value="hs-orders">
				<input type="hidden" name="event" value="<?php echo esc_attr( (string) $event->id ); ?>">
				<select name="status">
					<option value="">Všechny stavy</option>
					<?php foreach ( Orders::STATUSES as $hs_key => $hs_label ) : ?>
						<option value="<?php echo esc_attr( $hs_key ); ?>" <?php selected( $filters['status'], $hs_key ); ?>><?php echo esc_html( $hs_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="Jméno, e-mail, VS, kód vstupenky…">
				<button class="button">Filtrovat</button>
			</form>
			<div class="hs-exports">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=hs-new-order&event=' . $event->id ) ); ?>">+ Nová objednávka</a>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'export_csv', array( 'event' => $event->id, 'type' => 'orders' ) ) ); ?>">Export objednávek (CSV)</a>
				<a class="button" href="<?php echo esc_url( Admin::action_url( 'export_csv', array( 'event' => $event->id, 'type' => 'tickets' ) ) ); ?>">Export vstupenek (CSV)</a>
			</div>
		</div>

		<table class="widefat striped hs-table">
			<thead>
				<tr>
					<th>Č. / VS</th><th>Vytvořeno</th><th>Objednatel</th><th>Počet</th><th>Částka</th><th>Platba</th><th>Stav</th><th>Splatnost</th><th>Přání k usazení</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $orders ) : ?>
				<tr><td colspan="9">Žádné objednávky.</td></tr>
			<?php endif; ?>
			<?php foreach ( $orders as $hs_o ) : ?>
				<?php $hs_url = admin_url( 'admin.php?page=hs-orders&order=' . $hs_o->id ); ?>
				<tr>
					<td><a href="<?php echo esc_url( $hs_url ); ?>"><strong><?php echo esc_html( $hs_o->vs ); ?></strong></a></td>
					<td><?php echo esc_html( Orders::format_utc( $hs_o->created_at ) ); ?></td>
					<td><a href="<?php echo esc_url( $hs_url ); ?>"><?php echo esc_html( $hs_o->buyer_name ); ?></a><br><small><?php echo esc_html( $hs_o->email ); ?></small></td>
					<td><?php echo esc_html( (string) $hs_o->quantity ); ?></td>
					<td><?php echo esc_html( Orders::format_price( $hs_o->total ) ); ?></td>
					<td><?php echo esc_html( array( 'bank' => 'Převod', 'stripe' => 'Karta', 'cash' => 'Ručně' )[ $hs_o->payment_method ] ?? $hs_o->payment_method ); ?></td>
					<td><span class="hs-status hs-status--<?php echo esc_attr( $hs_o->status ); ?>"><?php echo esc_html( Orders::STATUSES[ $hs_o->status ] ?? $hs_o->status ); ?></span></td>
					<td><?php echo 'pending' === $hs_o->status ? esc_html( Orders::format_utc( $hs_o->expires_at ) ) : ''; ?></td>
					<td class="hs-note-cell"><?php echo esc_html( (string) $hs_o->seating_note ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>

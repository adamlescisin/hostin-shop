<?php
/**
 * Order detail with actions.
 *
 * @var object   $order
 * @var object   $event
 * @var object[] $tickets
 * @var string   $message
 */
use HostinShop\Admin\Admin;
use HostinShop\Orders;
use HostinShop\TicketCode;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;

$hs_tables = array();
foreach ( \HostinShop\Events::tables( (int) $event->id ) as $hs_tb ) {
	$hs_tables[ $hs_tb->id ] = $hs_tb->name;
}
?>
<div class="wrap hs-wrap">
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-orders&event=' . $order->event_id ) ); ?>">← Zpět na objednávky</a></p>
	<h1>Objednávka č. <?php echo esc_html( $order->vs ); ?>
		<span class="hs-status hs-status--<?php echo esc_attr( $order->status ); ?>"><?php echo esc_html( Orders::STATUSES[ $order->status ] ?? $order->status ); ?></span>
	</h1>
	<?php if ( $message ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endif; ?>

	<div class="hs-columns">
		<div class="hs-col-main">
			<?php echo Admin::form_open( 'save_order', 'hs-panel' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
				<h2>Objednatel</h2>
				<table class="form-table">
					<tr><th><label for="hs-bn">Jméno</label></th><td><input id="hs-bn" class="regular-text" name="buyer_name" value="<?php echo esc_attr( $order->buyer_name ); ?>"></td></tr>
					<tr><th><label for="hs-em">E-mail</label></th><td><input id="hs-em" class="regular-text" type="email" name="email" value="<?php echo esc_attr( $order->email ); ?>"></td></tr>
					<tr><th><label for="hs-ph">Telefon</label></th><td><input id="hs-ph" class="regular-text" name="phone" value="<?php echo esc_attr( $order->phone ); ?>"></td></tr>
					<tr><th><label for="hs-sn">Přání k usazení</label></th><td><textarea id="hs-sn" class="large-text" rows="2" name="seating_note"><?php echo esc_textarea( (string) $order->seating_note ); ?></textarea></td></tr>
					<tr><th><label for="hs-an">Interní poznámka</label></th><td><textarea id="hs-an" class="large-text" rows="3" name="admin_note"><?php echo esc_textarea( (string) $order->admin_note ); ?></textarea></td></tr>
				</table>

				<h2>Vstupenky</h2>
				<table class="widefat striped hs-table">
					<thead><tr><th>Č.</th><th>Host</th><th>Kód</th><th>Stůl</th><th>Stav</th><th>Odbaveno</th></tr></thead>
					<tbody>
					<?php foreach ( $tickets as $hs_t ) : ?>
						<tr>
							<td><strong><?php echo esc_html( Tickets::number( $hs_t ) ); ?></strong></td>
							<td><input name="guest[<?php echo esc_attr( (string) $hs_t->id ); ?>]" value="<?php echo esc_attr( $hs_t->guest_name ); ?>" placeholder="<?php echo esc_attr( Tickets::label( $hs_t, $order ) ); ?>"></td>
							<td><code><?php echo esc_html( TicketCode::format( $hs_t->code ) ); ?></code></td>
							<td><?php echo esc_html( $hs_t->table_id ? ( $hs_tables[ $hs_t->table_id ] ?? '?' ) : '–' ); ?></td>
							<td><?php echo 'active' === $hs_t->status ? 'platná' : 'zrušená'; ?></td>
							<td>
								<?php if ( $hs_t->checked_in_at ) : ?>
									<?php echo esc_html( Orders::format_utc( $hs_t->checked_in_at ) ); ?>
									<button class="button-link" form="hs-undo-<?php echo esc_attr( (string) $hs_t->id ); ?>">zrušit</button>
								<?php else : ?>
									–
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><button class="button button-primary">Uložit změny</button></p>
			</form>

			<?php foreach ( $tickets as $hs_t ) : ?>
				<?php if ( $hs_t->checked_in_at ) : ?>
					<?php echo Admin::form_open( 'order_action', '', 'hs-undo-' . $hs_t->id ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
						<input type="hidden" name="do" value="undo_checkin">
						<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $hs_t->id ); ?>">
					</form>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>

		<div class="hs-col-side">
			<div class="hs-panel">
				<h2>Přehled</h2>
				<p>
					Akce: <strong><?php echo esc_html( $event->title ); ?></strong><br>
					Počet: <strong><?php echo esc_html( (string) $order->quantity ); ?></strong><br>
					Částka: <strong><?php echo esc_html( Orders::format_price( $order->total ) ); ?></strong><br>
					VS: <strong><?php echo esc_html( $order->vs ); ?></strong><br>
					Platba: <?php echo esc_html( Orders::METHODS[ $order->payment_method ] ?? $order->payment_method ); ?><br>
					Vytvořeno: <?php echo esc_html( Orders::format_utc( $order->created_at ) ); ?><br>
					<?php if ( $order->paid_at ) : ?>Zaplaceno: <?php echo esc_html( Orders::format_utc( $order->paid_at ) ); ?><br><?php endif; ?>
					<?php if ( 'pending' === $order->status ) : ?>Splatnost: <strong><?php echo esc_html( Orders::format_utc( $order->expires_at ) ); ?></strong><br><?php endif; ?>
					<?php if ( $order->reminder_sent_at ) : ?>Připomínka odeslána: <?php echo esc_html( Orders::format_utc( $order->reminder_sent_at ) ); ?><br><?php endif; ?>
				</p>
				<p><a href="<?php echo esc_url( Orders::url( $order ) ); ?>" target="_blank">Stránka objednávky pro zákazníka ↗</a></p>
			</div>

			<div class="hs-panel">
				<h2>Akce</h2>
				<?php if ( 'paid' !== $order->status ) : ?>
					<?php echo Admin::form_open( 'order_action' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
						<input type="hidden" name="do" value="paid">
						<p><button class="button button-primary" onclick="return confirm('Označit jako zaplacené a odeslat vstupenky?')">✔ Označit jako zaplacené</button></p>
						<?php if ( 'pending' !== $order->status ) : ?>
							<p class="description">Objednávka je <?php echo esc_html( mb_strtolower( Orders::STATUSES[ $order->status ] ) ); ?> – označením jako zaplacené se vstupenky znovu aktivují (zkontrolujte volnou kapacitu).</p>
						<?php endif; ?>
					</form>
				<?php endif; ?>

				<?php echo Admin::form_open( 'order_action' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
					<input type="hidden" name="do" value="resend">
					<p><button class="button"><?php echo 'paid' === $order->status ? 'Znovu poslat vstupenky' : 'Znovu poslat platební údaje'; ?></button></p>
				</form>

				<?php if ( 'pending' === $order->status ) : ?>
					<?php echo Admin::form_open( 'order_action' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
						<input type="hidden" name="do" value="extend">
						<p>Prodloužit splatnost o <input type="number" name="days" value="3" min="1" max="60" class="small-text"> dní <button class="button">Prodloužit</button></p>
					</form>
				<?php endif; ?>

				<?php if ( in_array( $order->status, array( 'pending', 'paid' ), true ) ) : ?>
					<?php echo Admin::form_open( 'order_action' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order->id ); ?>">
						<input type="hidden" name="do" value="cancel">
						<p><label><input type="checkbox" name="notify" value="1" checked> informovat zákazníka e-mailem</label></p>
						<p><button class="button button-link-delete" onclick="return confirm('Opravdu zrušit objednávku? Vstupenky přestanou platit a místa se uvolní.')">Zrušit objednávku</button></p>
						<?php if ( 'paid' === $order->status && 'stripe' === $order->payment_method ) : ?>
							<p class="description">Platbu kartou je nutné vrátit ručně ve Stripe Dashboardu.</p>
						<?php endif; ?>
					</form>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>

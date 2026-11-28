<?php
/**
 * Manual order created by admin (e.g. tickets sold at the municipal office).
 *
 * @var object|null $event
 * @var object[]    $events
 * @var string      $message
 */
use HostinShop\Admin\Admin;
use HostinShop\Events;
use HostinShop\Orders;
use HostinShop\Plugin;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap hs-wrap">
	<?php echo Plugin::render( 'admin/_header', array( 'title' => 'Nová objednávka', 'page' => 'hs-new-order', 'event' => $event, 'events' => $events, 'message' => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<?php if ( $event ) : ?>
		<p>Ruční zadání objednávky – např. vstupenky prodané na obecním úřadě nebo rezervace pro hosty. Nepodléhá uzavřenému prodeji ani limitu vstupenek na objednávku. Volných míst: <strong><?php echo esc_html( (string) Events::remaining( $event ) ); ?></strong>.</p>
		<?php echo Admin::form_open( 'create_order', 'hs-panel' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
			<table class="form-table">
				<tr><th><label for="hs-bn">Jméno objednatele *</label></th><td><input id="hs-bn" class="regular-text" name="buyer_name" required></td></tr>
				<tr><th><label for="hs-em">E-mail</label></th><td><input id="hs-em" class="regular-text" type="email" name="email"><p class="description">Nepovinné – bez e-mailu se nic neodesílá, vstupenky lze vytisknout ze stránky objednávky.</p></td></tr>
				<tr><th><label for="hs-ph">Telefon</label></th><td><input id="hs-ph" class="regular-text" name="phone"></td></tr>
				<tr><th><label for="hs-q">Počet vstupenek *</label></th><td><input id="hs-q" type="number" name="quantity" min="1" max="200" value="1" class="small-text" required></td></tr>
				<tr><th><label for="hs-g">Jména hostů</label></th><td><textarea id="hs-g" class="large-text" rows="4" name="guests_text" placeholder="Jedno jméno na řádek (nepovinné)"></textarea></td></tr>
				<tr><th><label for="hs-sn">Přání k usazení</label></th><td><textarea id="hs-sn" class="large-text" rows="2" name="seating_note"></textarea></td></tr>
				<tr><th>Platba</th><td>
					<?php foreach ( Orders::payment_methods( $event, true ) as $hs_key => $hs_label ) : ?>
						<label><input type="radio" name="payment_method" value="<?php echo esc_attr( $hs_key ); ?>" <?php checked( 'cash', $hs_key ); ?>> <?php echo esc_html( $hs_label ); ?></label><br>
					<?php endforeach; ?>
				</td></tr>
				<tr><th>Možnosti</th><td>
					<label><input type="checkbox" name="paid" value="1" checked> Již zaplaceno (vstupenky jsou ihned platné)</label><br>
					<label><input type="checkbox" name="send_email" value="1" checked> Poslat e-mail zákazníkovi (je-li vyplněn)</label><br>
					<label><input type="checkbox" name="override_capacity" value="1"> Povolit překročení kapacity</label>
				</td></tr>
				<tr><th><label for="hs-an">Interní poznámka</label></th><td><textarea id="hs-an" class="large-text" rows="2" name="admin_note"></textarea></td></tr>
			</table>
			<p><button class="button button-primary">Vytvořit objednávku</button></p>
		</form>
	<?php endif; ?>
</div>

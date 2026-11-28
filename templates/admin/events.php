<?php
/**
 * Events list and edit form.
 *
 * @var object[]    $events
 * @var object|null $edit
 * @var bool        $is_new
 * @var string      $message
 */
use HostinShop\Admin\Admin;
use HostinShop\Events;
use HostinShop\Frontend;
use HostinShop\Orders;
use HostinShop\Settings;

defined( 'ABSPATH' ) || exit;

$hs_e = $edit ?: (object) array(
	'id'            => 0,
	'title'         => '',
	'event_start'   => '',
	'venue'         => '',
	'description'   => '',
	'price'         => 0,
	'capacity'      => 130,
	'max_per_order' => 12,
	'hold_days'     => 5,
	'sales_open'    => 0,
	'allow_bank'    => 1,
	'allow_stripe'  => 1,
	'page_id'       => 0,
);
?>
<div class="wrap hs-wrap">
	<h1 class="wp-heading-inline">Akce a prodej</h1>
	<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=hs-events&edit=0' ) ); ?>">Přidat akci</a>
	<?php if ( $message ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endif; ?>

	<?php if ( $edit || $is_new ) : ?>
		<?php echo Admin::form_open( 'save_event', 'hs-panel' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $hs_e->id ); ?>">
			<h2><?php echo $is_new ? 'Nová akce' : esc_html( $hs_e->title ); ?></h2>
			<table class="form-table">
				<tr><th><label for="hs-t">Název *</label></th><td><input id="hs-t" class="regular-text" name="title" required value="<?php echo esc_attr( $hs_e->title ); ?>"></td></tr>
				<tr><th><label for="hs-d">Datum a čas</label></th><td><input id="hs-d" type="datetime-local" name="event_start" value="<?php echo esc_attr( $hs_e->event_start ? substr( str_replace( ' ', 'T', $hs_e->event_start ), 0, 16 ) : '' ); ?>"></td></tr>
				<tr><th><label for="hs-v">Místo konání</label></th><td><input id="hs-v" class="regular-text" name="venue" value="<?php echo esc_attr( $hs_e->venue ); ?>"></td></tr>
				<tr><th><label for="hs-ds">Informace pro zákazníky</label></th><td><textarea id="hs-ds" class="large-text" rows="4" name="description"><?php echo esc_textarea( (string) $hs_e->description ); ?></textarea><p class="description">Zobrazí se nad objednávkovým formulářem (program, hudba, dress code…).</p></td></tr>
				<tr><th><label for="hs-p">Cena vstupenky (Kč) *</label></th><td><input id="hs-p" type="number" min="0" class="small-text" name="price" value="<?php echo esc_attr( (string) $hs_e->price ); ?>"></td></tr>
				<tr><th><label for="hs-c">Kapacita (počet vstupenek)</label></th><td><input id="hs-c" type="number" min="0" class="small-text" name="capacity" value="<?php echo esc_attr( (string) $hs_e->capacity ); ?>"></td></tr>
				<tr><th><label for="hs-m">Max. vstupenek na objednávku</label></th><td><input id="hs-m" type="number" min="1" class="small-text" name="max_per_order" value="<?php echo esc_attr( (string) $hs_e->max_per_order ); ?>"></td></tr>
				<tr><th><label for="hs-h">Rezervace bez platby (dní)</label></th><td><input id="hs-h" type="number" min="1" class="small-text" name="hold_days" value="<?php echo esc_attr( (string) $hs_e->hold_days ); ?>"><p class="description">Nezaplacené objednávky se po této době automaticky zruší. Den předem odchází připomínka.</p></td></tr>
				<tr><th>Platby</th><td>
					<label><input type="checkbox" name="allow_bank" value="1" <?php checked( $hs_e->allow_bank ); ?>> QR platba / převod</label>
					<?php if ( ! Settings::iban() ) : ?><span class="hs-red"> – nejdříve vyplňte číslo účtu v Nastavení</span><?php endif; ?><br>
					<label><input type="checkbox" name="allow_stripe" value="1" <?php checked( $hs_e->allow_stripe ); ?>> Platební karta (Stripe)</label>
					<?php if ( ! Settings::stripe_ready() ) : ?><span class="description"> – Stripe není v Nastavení aktivní</span><?php endif; ?>
				</td></tr>
				<tr><th><label for="hs-pg">Stránka s prodejem</label></th><td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'page_id',
							'id'                => 'hs-pg',
							'selected'          => (int) $hs_e->page_id,
							'show_option_none'  => '— vyberte stránku —',
							'option_none_value' => 0,
						)
					);
					?>
					<p class="description">Na stránku vložte shortcode <code>[<?php echo esc_html( Frontend::SHORTCODE ); ?> akce="<?php echo esc_html( (string) ( $hs_e->id ?: 'ID' ) ); ?>"]</code>. Odkazy v e-mailech vedou na tuto stránku.</p>
				</td></tr>
				<tr><th>Prodej</th><td><label><input type="checkbox" name="sales_open" value="1" <?php checked( $hs_e->sales_open ); ?>> <strong>Prodej otevřen</strong></label></td></tr>
			</table>
			<p><button class="button button-primary">Uložit</button></p>
		</form>

		<?php if ( $edit ) : ?>
			<div class="hs-panel hs-danger">
				<h2>Po skončení akce: anonymizace osobních údajů (GDPR)</h2>
				<p>Smaže jména, e-maily, telefony a poznámky ze všech objednávek této akce. Čísla objednávek, částky a statistiky zůstanou. <strong>Nevratné.</strong></p>
				<?php echo Admin::form_open( 'anonymize' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $hs_e->id ); ?>">
					<input name="confirm" placeholder="napište ANONYMIZOVAT" autocomplete="off">
					<button class="button button-link-delete">Anonymizovat</button>
				</form>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<table class="widefat striped hs-table">
		<thead><tr><th>Akce</th><th>Termín</th><th>Cena</th><th>Prodáno / kapacita</th><th>Prodej</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $events as $hs_row ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-events&edit=' . $hs_row->id ) ); ?>"><strong><?php echo esc_html( $hs_row->title ); ?></strong></a> <small>(ID <?php echo esc_html( (string) $hs_row->id ); ?>)</small></td>
				<td><?php echo esc_html( Events::format_start( $hs_row ) ); ?></td>
				<td><?php echo esc_html( Orders::format_price( $hs_row->price ) ); ?></td>
				<td><?php echo esc_html( Events::tickets_taken( (int) $hs_row->id ) . ' / ' . $hs_row->capacity ); ?></td>
				<td>
					<?php echo Admin::form_open( 'toggle_sales' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $hs_row->id ); ?>">
						<input type="hidden" name="open" value="<?php echo $hs_row->sales_open ? '0' : '1'; ?>">
						<strong class="<?php echo $hs_row->sales_open ? 'hs-green' : 'hs-red'; ?>"><?php echo $hs_row->sales_open ? 'otevřen' : 'uzavřen'; ?></strong>
						<button class="button button-small"><?php echo $hs_row->sales_open ? 'Uzavřít' : 'Otevřít'; ?></button>
					</form>
				</td>
				<td>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-orders&event=' . $hs_row->id ) ); ?>">Objednávky</a> ·
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-seating&event=' . $hs_row->id ) ); ?>">Zasedací pořádek</a>
					<?php if ( $hs_row->page_id ) : ?> · <a href="<?php echo esc_url( Events::page_url( $hs_row ) ); ?>" target="_blank">Stránka ↗</a><?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>

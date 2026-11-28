<?php
/**
 * Public order form.
 *
 * @var object               $event
 * @var int                  $remaining
 * @var int                  $max
 * @var array<string,string> $methods
 * @var WP_Error|null        $errors
 * @var array<string,mixed>  $old
 * @var string               $privacy
 */
use HostinShop\Events;
use HostinShop\Orders;

defined( 'ABSPATH' ) || exit;

$hs_old = wp_parse_args(
	$old,
	array(
		'buyer_name'     => '',
		'email'          => '',
		'phone'          => '',
		'quantity'       => 1,
		'guests'         => array(),
		'seating_note'   => '',
		'payment_method' => (string) array_key_first( $methods ),
		'consent'        => false,
	)
);
$hs_can_buy = $event->sales_open && $remaining > 0 && $event->price > 0 && $methods;
?>
<div class="hs-shop" id="hs-shop">
	<div class="hs-box hs-event">
		<h2 class="hs-event__title"><?php echo esc_html( $event->title ); ?></h2>
		<ul class="hs-event__meta">
			<?php if ( $event->event_start ) : ?>
				<li><span>Termín</span> <strong><?php echo esc_html( Events::format_start( $event ) ); ?></strong></li>
			<?php endif; ?>
			<?php if ( $event->venue ) : ?>
				<li><span>Místo</span> <strong><?php echo esc_html( $event->venue ); ?></strong></li>
			<?php endif; ?>
			<li><span>Vstupné</span> <strong><?php echo esc_html( Orders::format_price( (int) $event->price ) ); ?> / osoba</strong></li>
			<?php if ( $event->sales_open ) : ?>
				<li><span>Volných míst</span> <strong><?php echo esc_html( (string) $remaining ); ?></strong></li>
			<?php endif; ?>
		</ul>
		<?php if ( $event->description ) : ?>
			<div class="hs-event__desc"><?php echo wp_kses_post( wpautop( $event->description ) ); ?></div>
		<?php endif; ?>
	</div>

	<?php if ( ! $event->sales_open ) : ?>
		<div class="hs-box hs-info">Prodej vstupenek momentálně neprobíhá. Sledujte prosím naše stránky.</div>
	<?php elseif ( $remaining <= 0 ) : ?>
		<div class="hs-box hs-info"><strong>Vyprodáno.</strong> Pokud se nějaká rezervace uvolní, objeví se zde znovu volná místa.</div>
	<?php elseif ( ! $hs_can_buy ) : ?>
		<div class="hs-box hs-info">Prodej se připravuje.</div>
	<?php else : ?>

		<?php if ( $errors && $errors->has_errors() ) : ?>
			<div class="hs-box hs-error" role="alert">
				<?php foreach ( $errors->get_error_messages() as $hs_msg ) : ?>
					<p><?php echo esc_html( $hs_msg ); ?></p>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<form class="hs-box hs-form" method="post" action="#hs-shop" data-price="<?php echo esc_attr( (string) $event->price ); ?>" novalidate>
			<input type="hidden" name="hs_action" value="place_order">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
			<?php wp_nonce_field( 'hs_place_order', 'hs_nonce' ); ?>
			<p class="hs-hp" aria-hidden="true"><label>Web <input type="text" name="hs_website" tabindex="-1" autocomplete="off"></label></p>

			<h3>Objednatel</h3>
			<div class="hs-grid">
				<p class="hs-field">
					<label for="hs-name">Jméno a příjmení *</label>
					<input id="hs-name" type="text" name="buyer_name" required autocomplete="name" value="<?php echo esc_attr( $hs_old['buyer_name'] ); ?>">
				</p>
				<p class="hs-field">
					<label for="hs-email">E-mail *</label>
					<input id="hs-email" type="email" name="email" required autocomplete="email" value="<?php echo esc_attr( $hs_old['email'] ); ?>">
					<small>Na e-mail Vám pošleme potvrzení a vstupenky.</small>
				</p>
				<p class="hs-field">
					<label for="hs-phone">Telefon</label>
					<input id="hs-phone" type="tel" name="phone" autocomplete="tel" value="<?php echo esc_attr( $hs_old['phone'] ); ?>">
				</p>
				<p class="hs-field">
					<label for="hs-qty">Počet vstupenek *</label>
					<select id="hs-qty" name="quantity" data-hs-qty>
						<?php for ( $hs_i = 1; $hs_i <= $max; $hs_i++ ) : ?>
							<option value="<?php echo esc_attr( (string) $hs_i ); ?>" <?php selected( (int) $hs_old['quantity'], $hs_i ); ?>><?php echo esc_html( (string) $hs_i ); ?></option>
						<?php endfor; ?>
					</select>
				</p>
			</div>

			<h3>Jména hostů</h3>
			<p class="hs-help">Každý host dostane vlastní vstupenku s QR kódem a číslem (slouží i do tomboly). Jména jsou nepovinná, ale usnadní nám přípravu zasedacího pořádku.</p>
			<div class="hs-guests" data-hs-guests>
				<?php for ( $hs_i = 0; $hs_i < $max; $hs_i++ ) : ?>
					<div class="hs-guest" data-hs-guest="<?php echo esc_attr( (string) $hs_i ); ?>" <?php echo $hs_i >= (int) $hs_old['quantity'] ? 'hidden' : ''; ?>>
						<label class="hs-guest__no" for="hs-guest-<?php echo esc_attr( (string) $hs_i ); ?>"><?php echo esc_html( ( $hs_i + 1 ) . '.' ); ?></label>
						<input id="hs-guest-<?php echo esc_attr( (string) $hs_i ); ?>" type="text" name="guests[<?php echo esc_attr( (string) $hs_i ); ?>]" aria-label="Jméno hosta <?php echo esc_attr( (string) ( $hs_i + 1 ) ); ?>" placeholder="Host <?php echo esc_attr( (string) ( $hs_i + 1 ) ); ?>" value="<?php echo esc_attr( $hs_old['guests'][ $hs_i ] ?? '' ); ?>" <?php echo $hs_i >= (int) $hs_old['quantity'] ? 'disabled' : ''; ?>>
					</div>
				<?php endfor; ?>
			</div>

			<p class="hs-field">
				<label for="hs-note">Přání k usazení</label>
				<textarea id="hs-note" name="seating_note" rows="3" placeholder="Např. chceme sedět s rodinou Novákových (objednávají zvlášť)."><?php echo esc_textarea( $hs_old['seating_note'] ); ?></textarea>
				<small>Zasedací pořádek připravujeme před akcí, číslo stolu se dozvíte při vstupu.</small>
			</p>

			<h3>Způsob platby</h3>
			<div class="hs-methods">
				<?php foreach ( $methods as $hs_key => $hs_label ) : ?>
					<label class="hs-method">
						<input type="radio" name="payment_method" value="<?php echo esc_attr( $hs_key ); ?>" <?php checked( $hs_old['payment_method'], $hs_key ); ?>>
						<span><?php echo esc_html( $hs_label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<p class="hs-help">Vstupenky jsou po objednání rezervované <?php echo esc_html( (string) $event->hold_days ); ?> dní. Pokud do té doby neobdržíme platbu, rezervace propadne.</p>

			<p class="hs-consent">
				<label>
					<input type="checkbox" name="consent" value="1" required <?php checked( $hs_old['consent'] ); ?>>
					<span>
						Souhlasím se zpracováním osobních údajů pro účely vyřízení objednávky a organizace akce.
						<?php if ( $privacy ) : ?>
							<a href="<?php echo esc_url( $privacy ); ?>" target="_blank" rel="noopener">Zásady ochrany osobních údajů</a>
						<?php endif; ?>
					</span>
				</label>
			</p>

			<div class="hs-total">
				Celkem: <strong data-hs-total><?php echo esc_html( Orders::format_price( (int) $event->price * max( 1, (int) $hs_old['quantity'] ) ) ); ?></strong>
			</div>
			<p><button type="submit" class="hs-button">Závazně objednat</button></p>
		</form>
	<?php endif; ?>
</div>

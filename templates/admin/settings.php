<?php
/**
 * Global settings.
 *
 * @var array<string,mixed> $settings
 * @var string              $message
 */
use HostinShop\Admin\Admin;
use HostinShop\CheckinPage;
use HostinShop\PaymentQr;
use HostinShop\Rest;

defined( 'ABSPATH' ) || exit;

$hs_iban = PaymentQr::to_iban( (string) $settings['bank_account'] );
?>
<div class="wrap hs-wrap">
	<h1>Nastavení prodeje vstupenek</h1>
	<?php if ( $message ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
	<?php endif; ?>

	<?php echo Admin::form_open( 'save_settings', 'hs-panel' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<h2>E-maily</h2>
		<table class="form-table">
			<tr><th><label for="hs-sn">Odesílatel – jméno</label></th><td><input id="hs-sn" class="regular-text" name="settings[sender_name]" value="<?php echo esc_attr( $settings['sender_name'] ); ?>"></td></tr>
			<tr><th><label for="hs-se">Odesílatel – e-mail</label></th><td><input id="hs-se" class="regular-text" type="email" name="settings[sender_email]" value="<?php echo esc_attr( $settings['sender_email'] ); ?>">
				<p class="description">Aby e-maily nepadaly do spamu, nastavte odesílání přes SMTP schránky <?php echo esc_html( $settings['sender_email'] ); ?> (plugin např. <em>WP Mail SMTP</em> nebo <em>FluentSMTP</em>).</p></td></tr>
			<tr><th><label for="hs-ne">Upozornění pro pořadatele</label></th><td><input id="hs-ne" class="regular-text" type="email" name="settings[notify_email]" value="<?php echo esc_attr( $settings['notify_email'] ); ?>"><p class="description">Kopie nových a zaplacených objednávek. Prázdné = neposílat.</p></td></tr>
			<tr><th><label for="hs-ct">Kontaktní text</label></th><td><textarea id="hs-ct" class="large-text" rows="2" name="settings[contact_text]"><?php echo esc_textarea( $settings['contact_text'] ); ?></textarea><p class="description">Patička e-mailů a stránky objednávky.</p></td></tr>
			<tr><th><label for="hs-pu">Odkaz na zásady ochrany os. údajů</label></th><td><input id="hs-pu" class="regular-text" type="url" name="settings[privacy_url]" value="<?php echo esc_attr( $settings['privacy_url'] ); ?>"></td></tr>
		</table>

		<h2>Bankovní převod / QR platba</h2>
		<table class="form-table">
			<tr><th><label for="hs-ba">Číslo účtu</label></th><td><input id="hs-ba" class="regular-text" name="settings[bank_account]" value="<?php echo esc_attr( $settings['bank_account'] ); ?>" placeholder="např. 123456789/0800 nebo IBAN">
				<?php if ( '' !== $settings['bank_account'] ) : ?>
					<p class="description"><?php echo $hs_iban ? '✔ IBAN: ' . esc_html( PaymentQr::format_iban( $hs_iban ) ) : '<span class="hs-red">✖ Neplatné číslo účtu</span>'; ?></p>
				<?php endif; ?>
			</td></tr>
			<tr><th><label for="hs-br">Příjemce (pro QR platbu)</label></th><td><input id="hs-br" class="regular-text" name="settings[bank_recipient]" value="<?php echo esc_attr( $settings['bank_recipient'] ); ?>"></td></tr>
		</table>

		<h2>Platba kartou – Stripe</h2>
		<table class="form-table">
			<tr><th>Aktivní</th><td><label><input type="checkbox" name="settings[stripe_enabled]" value="1" <?php checked( $settings['stripe_enabled'] ); ?>> Povolit platbu kartou přes Stripe Checkout</label></td></tr>
			<tr><th><label for="hs-sk">Secret key</label></th><td><input id="hs-sk" class="regular-text" type="password" autocomplete="new-password" name="settings[stripe_secret_key]" placeholder="<?php echo $settings['stripe_secret_key'] ? '•••••••• (uloženo – vyplňte jen pro změnu)' : 'sk_live_… / sk_test_… / rk_live_…'; ?>">
				<p class="description">Stripe Dashboard → Developers → API keys. Doporučujeme „restricted key“ s oprávněním <em>Checkout Sessions: write</em>.</p></td></tr>
			<tr><th><label for="hs-wh">Webhook signing secret</label></th><td><input id="hs-wh" class="regular-text" type="password" autocomplete="new-password" name="settings[stripe_webhook_secret]" placeholder="<?php echo $settings['stripe_webhook_secret'] ? '•••••••• (uloženo – vyplňte jen pro změnu)' : 'whsec_…'; ?>">
				<p class="description">Ve Stripe vytvořte webhook na adresu<br><code><?php echo esc_html( rest_url( Rest::NS . '/stripe-webhook' ) ); ?></code><br>s událostmi <code>checkout.session.completed</code> a <code>checkout.session.async_payment_succeeded</code>.</p></td></tr>
		</table>

		<p><button class="button button-primary">Uložit nastavení</button></p>
	</form>

	<div class="hs-panel">
		<h2>Odbavení na vstupu</h2>
		<p>Adresa pro pořadatele: <a href="<?php echo esc_url( CheckinPage::url() ); ?>" target="_blank"><code><?php echo esc_html( CheckinPage::url() ); ?></code></a></p>
		<p>Pořadatelům vytvořte účty s rolí <strong>„Pořadatel – odbavení vstupenek“</strong>. Pokud adresa vrací chybu 404, uložte jednou <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>">Nastavení → Trvalé odkazy</a>.</p>
	</div>
</div>

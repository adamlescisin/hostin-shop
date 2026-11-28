<?php
/**
 * Reservation expired.
 *
 * @var object $order
 * @var object $event
 */
use HostinShop\Events;
use HostinShop\Plugin;

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:22px;margin:0 0 12px 0;">Rezervace propadla</h1>
<p>Dobrý den, platbu za Vaši objednávku jsme v termínu neobdrželi, a proto byla rezervace vstupenek zrušena a místa uvolněna.</p>
<?php echo Plugin::render( 'emails/_summary', compact( 'order', 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<p><strong>Pokud jste již platbu odeslali</strong>, dejte nám prosím vědět – objednávku obnovíme.</p>
<p>O nové vstupenky si můžete zažádat znovu na <a href="<?php echo esc_url( Events::page_url( $event ) ); ?>"><?php echo esc_html( Events::page_url( $event ) ); ?></a> (pokud jsou ještě k dispozici).</p>

<?php
/**
 * Order cancelled by admin.
 *
 * @var object $order
 * @var object $event
 */
use HostinShop\Plugin;

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:22px;margin:0 0 12px 0;">Objednávka zrušena</h1>
<p>Dobrý den, Vaše objednávka vstupenek byla zrušena. Vstupenky z této objednávky již nejsou platné.</p>
<?php echo Plugin::render( 'emails/_summary', compact( 'order', 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<p>Máte-li k tomu dotaz, neváhejte nás kontaktovat.</p>

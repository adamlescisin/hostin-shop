<?php
/**
 * Notification for the organizer.
 *
 * @var object   $order
 * @var object   $event
 * @var object[] $tickets
 * @var string   $heading
 */
use HostinShop\Orders;
use HostinShop\Plugin;
use HostinShop\Tickets;

defined( 'ABSPATH' ) || exit;
?>
<h1 style="font-size:20px;margin:0 0 12px 0;"><?php echo esc_html( $heading ); ?></h1>
<?php echo Plugin::render( 'emails/_summary', compact( 'order', 'event' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<p>E-mail: <?php echo esc_html( $order->email ); ?><br>Telefon: <?php echo esc_html( $order->phone ); ?><br>Platba: <?php echo esc_html( Orders::METHODS[ $order->payment_method ] ?? $order->payment_method ); ?></p>
<p>Hosté:<br>
<?php foreach ( $tickets as $hs_ticket ) : ?>
	č. <?php echo esc_html( Tickets::number( $hs_ticket ) ); ?> – <?php echo esc_html( Tickets::label( $hs_ticket, $order ) ); ?><br>
<?php endforeach; ?>
</p>
<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=hs-orders&order=' . (int) $order->id ) ); ?>">Otevřít objednávku v administraci</a></p>

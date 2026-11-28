<?php
/**
 * Admin page header with event switcher.
 *
 * @var string      $title
 * @var string      $page    Admin page slug.
 * @var object|null $event
 * @var object[]    $events
 * @var string      $message
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="hs-admin-head">
	<h1 class="wp-heading-inline"><?php echo esc_html( $title ); ?></h1>
	<?php if ( count( $events ) > 1 ) : ?>
		<form method="get" class="hs-event-switch">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>">
			<label>Akce:
				<select name="event" onchange="this.form.submit()">
					<?php foreach ( $events as $hs_e ) : ?>
						<option value="<?php echo esc_attr( (string) $hs_e->id ); ?>" <?php selected( $event && (int) $event->id === (int) $hs_e->id ); ?>><?php echo esc_html( $hs_e->title ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</form>
	<?php elseif ( $event ) : ?>
		<span class="hs-event-name"><?php echo esc_html( $event->title ); ?></span>
	<?php endif; ?>
</div>
<?php if ( $message ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
<?php endif; ?>

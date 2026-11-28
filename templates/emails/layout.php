<?php
/**
 * E-mail layout.
 *
 * @var string $title
 * @var string $content
 * @var string $contact
 * @var string $sender
 */
defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;">
	<tr>
		<td align="center" style="padding:24px 12px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;">
				<tr>
					<td style="padding:28px 28px 8px 28px;font-size:15px;line-height:1.55;">
						<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered from escaped templates ?>
					</td>
				</tr>
				<tr>
					<td style="padding:8px 28px 28px 28px;font-size:13px;line-height:1.5;color:#6b7280;border-top:1px solid #e5e7eb;">
						<p style="margin:16px 0 0 0;"><?php echo nl2br( esc_html( $contact ) ); ?></p>
						<p style="margin:8px 0 0 0;"><?php echo esc_html( $sender ); ?></p>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>

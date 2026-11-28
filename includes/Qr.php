<?php
namespace HostinShop;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

defined( 'ABSPATH' ) || exit;

/**
 * QR code rendering (ticket codes and QR Platba).
 */
final class Qr {

	/**
	 * SVG data URI for web pages (no GD required).
	 */
	public static function svg_data_uri( string $data ): string {
		$options = new QROptions(
			array(
				'outputType'    => QROutputInterface::MARKUP_SVG,
				'outputBase64'  => true,
				'eccLevel'      => EccLevel::M,
				'quietzoneSize' => 2,
				'addQuietzone'  => true,
				'svgUseFillAttributes' => true,
				'drawLightModules'     => false,
			)
		);
		return ( new QRCode( $options ) )->render( $data );
	}

	/**
	 * Raw PNG bytes for e-mails (Gmail & co. do not display SVG). Null if GD is unavailable.
	 */
	public static function png( string $data, int $scale = 6 ): ?string {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return null;
		}
		$options = new QROptions(
			array(
				'outputType'    => QROutputInterface::GDIMAGE_PNG,
				'outputBase64'  => false,
				'eccLevel'      => EccLevel::M,
				'scale'         => $scale,
				'quietzoneSize' => 2,
			)
		);
		return ( new QRCode( $options ) )->render( $data );
	}
}

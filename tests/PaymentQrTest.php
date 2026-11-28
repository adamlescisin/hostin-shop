<?php
namespace HostinShop\Tests;

use HostinShop\PaymentQr;
use PHPUnit\Framework\TestCase;

final class PaymentQrTest extends TestCase {

	public function test_czech_account_with_prefix_to_iban(): void {
		// Reference example published by Czech banks.
		$this->assertSame( 'CZ6508000000192000145399', PaymentQr::to_iban( '19-2000145399/0800' ) );
	}

	public function test_account_with_spaces_and_without_prefix(): void {
		$iban = PaymentQr::to_iban( ' 2000145399 / 0800 ' );
		$this->assertNotNull( $iban );
		$this->assertStringStartsWith( 'CZ', $iban );
		$this->assertStringEndsWith( '08000000002000145399', $iban );
		$this->assertTrue( PaymentQr::is_valid_iban( $iban ) );
	}

	public function test_iban_input_is_validated(): void {
		$this->assertSame( 'CZ6508000000192000145399', PaymentQr::to_iban( 'CZ65 0800 0000 1920 0014 5399' ) );
		$this->assertNull( PaymentQr::to_iban( 'CZ66 0800 0000 1920 0014 5399' ) );
	}

	public function test_invalid_inputs(): void {
		$this->assertNull( PaymentQr::to_iban( '' ) );
		$this->assertNull( PaymentQr::to_iban( 'abc' ) );
		$this->assertNull( PaymentQr::to_iban( '123456/08' ) );
	}

	public function test_format_iban(): void {
		$this->assertSame( 'CZ65 0800 0000 1920 0014 5399', PaymentQr::format_iban( 'CZ6508000000192000145399' ) );
	}

	public function test_spd_string(): void {
		$spd = PaymentQr::spd( 'CZ6508000000192000145399', 1500, '2700012', 'Vstupenky Obecní ples 2027 Jan Novák', 'Obec Hostín' );
		$this->assertSame(
			'SPD*1.0*ACC:CZ6508000000192000145399*AM:1500.00*CC:CZK*X-VS:2700012*MSG:Vstupenky Obecni ples 2027 Jan Novak*RN:Obec Hostin',
			$spd
		);
	}

	public function test_spd_strips_asterisks_and_truncates(): void {
		$spd = PaymentQr::spd( 'CZ6508000000192000145399', 10, 'x12y', str_repeat( 'a*', 50 ) );
		$this->assertStringContainsString( '*X-VS:12*', $spd );
		$msg = substr( $spd, strpos( $spd, 'MSG:' ) + 4 );
		$this->assertSame( 50, strlen( $msg ) );
		$this->assertStringNotContainsString( '*', $msg );
	}
}

<?php
namespace HostinShop\Tests;

use HostinShop\TicketCode;
use PHPUnit\Framework\TestCase;

final class TicketCodeTest extends TestCase {

	private const SECRET = 'test-secret';

	public function test_generated_codes_are_well_formed_and_unique(): void {
		$codes = array();
		for ( $i = 0; $i < 500; $i++ ) {
			$code = TicketCode::generate();
			$this->assertTrue( TicketCode::is_well_formed( $code ), $code );
			$this->assertDoesNotMatchRegularExpression( '/[01IO]/', $code );
			$codes[ $code ] = true;
		}
		$this->assertCount( 500, $codes );
	}

	public function test_payload_roundtrip(): void {
		$payload = TicketCode::payload( 'ABCD2345', self::SECRET );
		$this->assertMatchesRegularExpression( '/^HSTK1:ABCD2345:[a-f0-9]{12}$/', $payload );
		$this->assertSame( 'ABCD2345', TicketCode::parse( $payload, self::SECRET ) );
	}

	public function test_forged_or_tampered_payload_is_rejected(): void {
		$payload = TicketCode::payload( 'ABCD2345', self::SECRET );
		$this->assertNull( TicketCode::parse( $payload, 'other-secret' ) );
		$this->assertNull( TicketCode::parse( str_replace( 'ABCD2345', 'ABCD2346', $payload ), self::SECRET ) );
		$this->assertNull( TicketCode::parse( 'HSTK1:ABCD2345', self::SECRET ) );
		$this->assertNull( TicketCode::parse( 'https://example.com', self::SECRET ) );
	}

	public function test_manual_entry(): void {
		$this->assertSame( 'ABCD2345', TicketCode::parse( 'abcd-2345', self::SECRET ) );
		$this->assertSame( 'ABCD2345', TicketCode::parse( ' ABCD 2345 ', self::SECRET ) );
		$this->assertNull( TicketCode::parse( 'ABCD-0000', self::SECRET ) );
	}

	public function test_format(): void {
		$this->assertSame( 'ABCD-2345', TicketCode::format( 'ABCD2345' ) );
	}
}

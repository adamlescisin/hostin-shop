<?php
namespace HostinShop\Tests;

use HostinShop\Stripe;
use PHPUnit\Framework\TestCase;

final class StripeSignatureTest extends TestCase {

	private const SECRET = 'whsec_test';

	private function header( string $payload, int $t, string $secret = self::SECRET ): string {
		return 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $payload, $secret );
	}

	public function test_valid_signature(): void {
		$payload = '{"id":"evt_1"}';
		$now     = 1700000000;
		$this->assertTrue( Stripe::verify_signature( $payload, $this->header( $payload, $now ), self::SECRET, 300, $now + 10 ) );
	}

	public function test_multiple_v1_signatures(): void {
		$payload = '{"id":"evt_1"}';
		$now     = 1700000000;
		$header  = 't=' . $now . ',v1=deadbeef,' . explode( ',', $this->header( $payload, $now ) )[1];
		$this->assertTrue( Stripe::verify_signature( $payload, $header, self::SECRET, 300, $now ) );
	}

	public function test_rejects_wrong_secret_tampered_body_and_old_timestamp(): void {
		$payload = '{"id":"evt_1"}';
		$now     = 1700000000;
		$this->assertFalse( Stripe::verify_signature( $payload, $this->header( $payload, $now, 'other' ), self::SECRET, 300, $now ) );
		$this->assertFalse( Stripe::verify_signature( '{"id":"evt_2"}', $this->header( $payload, $now ), self::SECRET, 300, $now ) );
		$this->assertFalse( Stripe::verify_signature( $payload, $this->header( $payload, $now ), self::SECRET, 300, $now + 301 ) );
	}

	public function test_rejects_malformed(): void {
		$this->assertFalse( Stripe::verify_signature( 'x', '', self::SECRET ) );
		$this->assertFalse( Stripe::verify_signature( 'x', 'garbage', self::SECRET ) );
		$this->assertFalse( Stripe::verify_signature( 'x', 't=1,v1=abc', '' ) );
	}
}

<?php
/**
 * CustomerCodes: a code made for one customer, and nobody else's to spend.
 *
 * @package SugarCommerce\EDD\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use SugarCommerce\EDD\Discounts\CustomerCodes;

require_once __DIR__ . '/Doubles/discounts.php';

final class CustomerCodesTest extends TestCase {

	private CustomerCodes $codes;

	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		sugarcommerce_edd_discounts_reset();

		$GLOBALS['sugarcommerce_edd_conditions']['customers'] = [
			(object) [ 'id' => 7, 'email' => 'ann@example.com', 'user_id' => 70 ],
			(object) [ 'id' => 7, 'email' => 'ann.work@example.com', 'user_id' => 70 ],
			(object) [ 'id' => 8, 'email' => 'bob@example.com', 'user_id' => 80 ],
		];

		$this->codes = new CustomerCodes( 'my_plugin_customer' );
	}

	private function draw( string ...$codes ): \Closure {
		return static function () use ( &$codes ): string {
			return (string) array_shift( $codes );
		};
	}

	public function test_a_code_is_made_single_use_and_kept_for_its_owner(): void {
		$id = $this->codes->make( [ 'amount_type' => 'percent', 'amount' => 10 ], 7, $this->draw( 'AB12-CD34' ) );

		$discount = edd_get_discount( $id );

		$this->assertSame( 'AB12-CD34', $discount->code );
		$this->assertSame( 1, $discount->max_uses );
		$this->assertSame( 1, $discount->once_per_customer );
		$this->assertSame( 'active', $discount->status );
		$this->assertSame( 10, $discount->amount );
		$this->assertSame( 7, $this->codes->owner( $id ) );
	}

	public function test_a_code_another_discount_has_is_drawn_again(): void {
		edd_add_discount( [ 'code' => 'TAKEN' ] );

		$id = $this->codes->make( [], 7, $this->draw( 'TAKEN', 'FREE' ) );

		$this->assertSame( 'FREE', edd_get_discount( $id )->code );
	}

	public function test_nothing_is_made_without_a_free_code_or_an_owner(): void {
		edd_add_discount( [ 'code' => 'TAKEN' ] );

		$this->assertSame( 0, $this->codes->make( [], 7, $this->draw( 'TAKEN', 'TAKEN', 'TAKEN', 'TAKEN', 'TAKEN', 'FREE' ) ) );
		$this->assertSame( 0, $this->codes->make( [], 0, $this->draw( 'FREE' ) ) );
		$this->assertSame( 0, $this->codes->make( [], 'not an email', $this->draw( 'FREE' ) ) );
	}

	public function test_a_customer_code_is_only_its_customers(): void {
		$id = $this->codes->make( [], 7, $this->draw( 'ANN' ) );

		$this->assertTrue( $this->codes->belongs_to( $id, 'ann@example.com' ) );
		$this->assertTrue( $this->codes->belongs_to( $id, 'ann.work@example.com' ), 'Any of their addresses.' );
		$this->assertTrue( $this->codes->belongs_to( $id, 70 ), 'Their account.' );
		$this->assertTrue( $this->codes->belongs_to( $id, '' ), 'A guest before typing an email is asked again later.' );
		$this->assertFalse( $this->codes->belongs_to( $id, 'bob@example.com' ) );
		$this->assertFalse( $this->codes->belongs_to( $id, 80 ) );
	}

	public function test_an_email_code_is_the_emails_and_its_customers(): void {
		$id = $this->codes->make( [], 'Ann.Work@Example.com', $this->draw( 'ANN' ) );

		$this->assertSame( 'ann.work@example.com', $this->codes->owner( $id ) );
		$this->assertTrue( $this->codes->belongs_to( $id, 'ann.work@example.com' ) );
		$this->assertTrue( $this->codes->belongs_to( $id, 'ann@example.com' ), 'Another address of the same customer.' );
		$this->assertTrue( $this->codes->belongs_to( $id, 70 ) );
		$this->assertFalse( $this->codes->belongs_to( $id, 'bob@example.com' ) );
	}

	public function test_an_email_code_is_an_accounts_before_it_is_a_customer(): void {
		$GLOBALS['sugarcommerce_edd_discounts']['users'][90] = (object) [ 'ID' => 90, 'user_email' => 'new@example.com' ];

		$id = $this->codes->make( [], 'new@example.com', $this->draw( 'NEW' ) );

		$this->assertTrue( $this->codes->belongs_to( $id, 90 ) );
		$this->assertTrue( $this->codes->belongs_to( $id, 'NEW@example.com' ) );
		$this->assertFalse( $this->codes->belongs_to( $id, 80 ) );
	}

	public function test_a_code_made_otherwise_is_anybodys(): void {
		$id = edd_add_discount( [ 'code' => 'SALE' ] );

		$this->assertTrue( $this->codes->belongs_to( $id, 'bob@example.com' ) );
	}

	public function test_the_filter_refuses_somebody_else_and_says_why(): void {
		$id = $this->codes->make( [], 7, $this->draw( 'ANN' ) );

		$this->codes->hooks();

		[ $hooked ] = sugarcommerce_edd_hooked( 'edd_is_discount_valid' );

		$this->assertSame( 5, $hooked['args'] );
		$this->assertFalse( ( $hooked['callback'] )( true, $id, 'ANN', 'bob@example.com', true ) );
		$this->assertSame( 'This code belongs to another customer.', $GLOBALS['sugarcommerce_edd_discounts']['errors']['edd-discount-error'] );
		$this->assertTrue( ( $hooked['callback'] )( true, $id, 'ANN', 'ann@example.com', true ) );
		$this->assertFalse( ( $hooked['callback'] )( false, $id, 'ANN', 'ann@example.com', true ), 'What EDD refused stays refused.' );
	}

	public function test_taking_back_switches_off_only_an_unspent_code(): void {
		$unspent = $this->codes->make( [], 7, $this->draw( 'ONE' ) );
		$spent   = $this->codes->make( [], 7, $this->draw( 'TWO' ) );

		edd_get_discount( $spent )->use_count = 1;

		$this->assertTrue( CustomerCodes::take_back( $unspent ) );
		$this->assertSame( 'inactive', edd_get_discount( $unspent )->status );
		$this->assertFalse( CustomerCodes::take_back( $unspent ), 'Already off.' );
		$this->assertFalse( CustomerCodes::take_back( $spent ) );
		$this->assertSame( 'active', edd_get_discount( $spent )->status );
	}

	public function test_a_code_ends_at_the_end_of_the_stores_day(): void {
		$expected = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/London' ) ) )
			->modify( '+30 days' )
			->setTime( 23, 59, 59 )
			->setTimezone( new DateTimeZone( 'UTC' ) )
			->format( 'Y-m-d H:i:s' );

		$this->assertSame( $expected, CustomerCodes::ends( 30 ) );
		$this->assertNull( CustomerCodes::ends( 0 ) );
	}

	public function test_a_rate_and_an_end_in_words(): void {
		$this->assertSame( '10%', CustomerCodes::rate( 'percent', 10.0 ) );
		$this->assertSame( '12.50%', CustomerCodes::rate( 'percent', 12.5 ) );
		$this->assertSame( '$5.00', CustomerCodes::rate( 'flat', 5.0 ) );
		$this->assertSame( '2027-01-15', CustomerCodes::expires( (object) [ 'end_date' => '2027-01-15 12:00:00' ] ) );
		$this->assertSame( '', CustomerCodes::expires( (object) [ 'end_date' => '0000-00-00 00:00:00' ] ) );
		$this->assertSame( '', CustomerCodes::expires( (object) [ 'end_date' => null ] ) );
	}
}

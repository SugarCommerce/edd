<?php
/**
 * What the EDD condition readers ask EDD and EDD Commissions, and what they
 * make of the answers.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use EDD\Orders\Order as EDD_Order;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\EDD\Conditions\Data\Checkout;
use SugarCommerce\EDD\Conditions\Data\Commission;
use SugarCommerce\EDD\Conditions\Data\Customer;
use SugarCommerce\EDD\Conditions\Data\Order;
use SugarCommerce\EDD\Conditions\Data\Product;
use SugarCommerce\EDD\Conditions\Data\Recipient;
use SugarCommerce\EDD\Conditions\Data\Store;
use SugarCommerce\EDD\Tests\Doubles\Conditions\Customer as FakeCustomer;

require_once __DIR__ . '/Doubles/cart-functions.php';
require_once __DIR__ . '/Doubles/conditions.php';

/**
 * Class ConditionsDataTest
 */
final class ConditionsDataTest extends TestCase {

	/**
	 * The returning guest's customer id.
	 */
	private const GUEST = 42;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_conditions_reset();
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		sugarcommerce_edd_conditions_reset();
		unset( $GLOBALS['sugarcommerce_edd_terms'], $GLOBALS['sugarcommerce_edd_term_calls'] );
		parent::tearDown();
	}

	/**
	 * Add a customer record.
	 *
	 * @param int   $id      Customer id.
	 * @param array $columns Property => value.
	 *
	 * @return FakeCustomer
	 */
	private function customer( int $id, array $columns = [] ): FakeCustomer {
		$customer = new FakeCustomer( $id, $columns );

		$GLOBALS['sugarcommerce_edd_conditions']['customers'][ $id ] = $customer;

		return $customer;
	}

	/**
	 * Add an order.
	 *
	 * @param int   $id      Order id.
	 * @param array $columns Property => value.
	 *
	 * @return EDD_Order
	 */
	private function order( int $id, array $columns = [] ): EDD_Order {
		$order = new EDD_Order( [ 'id' => $id ] + $columns );

		$GLOBALS['sugarcommerce_edd_conditions']['orders'][ $id ] = $order;

		return $order;
	}

	/**
	 * Set what one function answers.
	 *
	 * @param string $name   The function.
	 * @param mixed  $answer The answer, or a callable given its arguments.
	 *
	 * @return void
	 */
	private function answer( string $name, $answer ): void {
		$GLOBALS['sugarcommerce_edd_conditions']['answers'][ $name ] = $answer;
	}

	/** -------------------------------------------------------------------------
	 * Customer
	 * ------------------------------------------------------------------------ */

	/**
	 * "Orders in Period" counts what purchase_count counts: paid sales, so
	 * neither an unpaid order nor a refund -- EDD's own order row, with the
	 * customer's id -- is one more order.
	 */
	public function test_orders_in_period_counts_paid_sales(): void {
		$this->customer( 7 );
		$this->answer( 'edd_count_orders', 3 );

		$this->assertSame( 3, Customer::get_orders_in_period( [
			'customer_id' => 7,
			'_unit' => 'this_month',
		] ) );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_count_orders' );

		$this->assertCount( 1, $asked );
		$this->assertSame(
			[
				'customer_id'        => 7,
				'type'               => 'sale',
				'status__in'         => edd_get_net_order_statuses(),
				'date_created_query' => [
					'after'     => '2026-12-01 00:00:00',
					'before'    => '2026-12-19 23:59:59',
					'inclusive' => true,
				],
			],
			$asked[0][0]
		);

		// A preset EDD does not offer is no limit, as EDD\Stats reads one.
		Customer::get_orders_in_period( [
			'customer_id' => 7,
			'_unit' => 'fortnight',
		] );

		$this->assertArrayNotHasKey( 'date_created_query', sugarcommerce_edd_conditions_calls( 'edd_count_orders' )[1][0] );
	}

	/**
	 * "Spend in Period" sums the statuses purchase_value sums.
	 */
	public function test_spend_in_period_sums_gross_statuses(): void {
		$this->customer( 7 );

		Customer::get_spend_in_period( [ 'customer_id' => 7 ] );

		$query = sugarcommerce_edd_conditions_calls( 'EDD\Stats::get_customer_lifetime_value' )[0][0];

		$this->assertSame( 7, $query['customer'] );
		$this->assertSame( edd_get_gross_order_statuses(), $query['status'] );
		$this->assertSame( 'this_month', $query['range'] );
	}

	/**
	 * The current order is taken out of purchase_count only when EDD counted
	 * it: an order on hold is counted, a refunded one is not.
	 */
	public function test_the_current_order_is_taken_out_only_when_counted(): void {
		$this->customer( 7, [
			'purchase_count' => 1,
			'purchase_value' => 50.0,
		] );

		$this->order( 100, [ 'status' => 'on_hold' ] );
		$this->assertSame( 'first_time', Customer::get_segment( [
			'customer_id' => 7,
			'order_id' => 100,
		] ) );

		$this->order( 101, [ 'status' => 'refunded' ] );
		$this->assertSame( 'returning', Customer::get_segment( [
			'customer_id' => 7,
			'order_id' => 101,
		] ) );

		$this->customer( 8, [
			'purchase_count' => 2,
			'purchase_value' => 150.0,
		] );

		$this->assertSame( 100.0, Customer::get_prior_average_order_value( [
			'customer_id' => 8,
			'order_id' => 100,
		], 50.0 ) );
		$this->assertSame( 75.0, Customer::get_prior_average_order_value( [
			'customer_id' => 8,
			'order_id' => 101,
		], 50.0 ) );
	}

	/**
	 * Each customer reader and the arguments a returning guest's id should
	 * reach EDD in.
	 *
	 * @return array<string, array{string, string, string, mixed}>
	 */
	public static function guest_readers(): array {
		return [
			'product ids'       => [ 'get_product_ids', 'edd_get_order_items', 'order_id__in', [ 11 ] ],
			'orders in period'  => [ 'get_orders_in_period', 'edd_count_orders', 'customer_id', self::GUEST ],
			'spend in period'   => [ 'get_spend_in_period', 'EDD\Stats::get_customer_lifetime_value', 'customer', self::GUEST ],
			'unique ips'        => [ 'get_unique_ip_count', 'edd_get_order_counts', 'customer_id', self::GUEST ],
			'user agent'        => [ 'is_user_agent_changed', 'edd_get_orders', 'customer_id', self::GUEST ],
			'ip country'        => [ 'is_ip_country_changed', 'edd_get_orders', 'customer_id', self::GUEST ],
			'refund count'      => [ 'get_refund_count', 'edd_count_orders', 'customer_id', self::GUEST ],
			'refund rate'       => [ 'get_refund_rate', 'edd_count_orders', 'customer_id', self::GUEST ],
		];
	}

	/**
	 * A returning guest, known by the email they gave, is known to every
	 * customer reader -- not to some of them.
	 */
	#[DataProvider( 'guest_readers' )]
	public function test_a_returning_guest_is_known_to_every_reader( string $reader, string $asks, string $key, $value ): void {
		$this->customer( self::GUEST, [
			'email' => 'guest@example.com',
			'order_ids' => [ 11 ],
		] );

		Customer::$reader( [
			'email' => 'guest@example.com',
			'user_agent' => 'UA',
			'ip_country' => 'GB',
		] );

		$asked = sugarcommerce_edd_conditions_calls( $asks );

		$this->assertNotSame( [], $asked, $reader . ' asked EDD nothing.' );
		$this->assertSame( $value, $asked[0][0][ $key ] ?? null );
	}

	/**
	 * A record with an account behind it is not borrowed by typing its
	 * email.
	 */
	public function test_an_account_holders_email_is_not_borrowed(): void {
		$this->customer( 9, [
			'email' => 'loyal@example.com',
			'user_id' => 3,
		] );

		$this->assertSame( 0, Customer::get_refund_count( [ 'email' => 'loyal@example.com' ] ) );
		$this->assertSame( [], sugarcommerce_edd_conditions_calls( 'edd_count_orders' ) );
	}

	/**
	 * The last order is aged from its own UTC timestamp, time of day and all;
	 * the date it used to be aged from had lost the time.
	 */
	public function test_days_since_last_order_ages_the_order_itself(): void {
		$this->customer( 7 );

		$placed = strtotime( gmdate( 'Y-m-d' ) . ' 00:00:00 UTC' ) - 12 * 3600;

		$this->answer( 'edd_get_orders', [
			(object) [
				'id' => 5,
				'date_created' => gmdate( 'Y-m-d H:i:s', $placed ),
			],
		] );

		$hours = Customer::get_days_since_last_order( [
			'customer_id' => 7,
			'_unit' => 'hour',
		] );

		$this->assertEqualsWithDelta( intdiv( time() - $placed, 3600 ), $hours, 1 );
		$this->assertSame( gmdate( 'Y-m-d', $placed ), Customer::get_last_order_date( [ 'customer_id' => 7 ] ) );

		$this->answer( 'edd_get_orders', [] );
		$this->assertSame( PHP_INT_MAX, Customer::get_days_since_last_order( [ 'customer_id' => 7 ] ) );
	}

	/**
	 * Distinct IPs are EDD's grouped counts: the total and an order with no
	 * IP are not addresses.
	 */
	public function test_unique_ips_are_edds_grouped_count(): void {
		$this->customer( 7 );
		$this->answer( 'edd_get_order_counts', [
			'total' => 6,
			'203.0.113.9' => 4,
			'198.51.100.2' => 1,
			'' => 1,
		] );

		$this->assertSame( 2, Customer::get_unique_ip_count( [ 'customer_id' => 7 ] ) );
		$this->assertSame( 'ip', sugarcommerce_edd_conditions_calls( 'edd_get_order_counts' )[0][0]['groupby'] );
	}

	/**
	 * Download IPs are one grouped count of EDD's logs, not a page of them.
	 */
	public function test_download_ips_are_one_grouped_count(): void {
		$this->customer( 7 );
		$this->answer( 'edd_count_file_download_logs', 3 );

		$this->assertSame( 3, Customer::get_download_ip_count( [
			'customer_id' => 7,
			'_unit' => 'day',
		] ) );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_count_file_download_logs' )[0][0];

		$this->assertSame( 7, $asked['customer_id'] );
		$this->assertSame( 'ip', $asked['groupby'] );
		$this->assertSame( [ '' ], $asked['ip__not_in'] );
	}

	/**
	 * A customer's categories are one term lookup for all their products.
	 */
	public function test_customer_terms_are_one_lookup(): void {
		$this->customer( 7, [ 'order_ids' => [ 11, 12 ] ] );
		$this->answer( 'edd_get_order_items', [ (object) [ 'product_id' => 3 ], (object) [ 'product_id' => 4 ], (object) [ 'product_id' => 3 ] ] );
		$GLOBALS['sugarcommerce_edd_terms'] = [
			3 => [ 20 ],
			4 => [ 21 ],
		];

		$this->assertSame( [ 20, 21 ], Customer::get_term_ids( [ 'customer_id' => 7 ], 'download_category' ) );
		$this->assertSame( [ [ 3, 4 ] ], $GLOBALS['sugarcommerce_edd_term_calls'] );
	}

	/** -------------------------------------------------------------------------
	 * Order
	 * ------------------------------------------------------------------------ */

	/**
	 * The order readers ask the order: its items, its discounts, its
	 * address.
	 */
	public function test_order_readers_ask_the_order(): void {
		$this->order(
			100,
			[
				'items'     => [
					(object) [
						'product_id' => 3,
						'quantity' => 2,
					],
					(object) [
						'product_id' => 4,
						'quantity' => 1,
					],
					(object) [
						'product_id' => 3,
						'quantity' => 1,
					],
				],
				'discounts' => [ (object) [ 'type_id' => 8 ], (object) [ 'type_id' => 0 ] ],
				'address'   => (object) [
					'country'     => 'GB',
					'region'      => 'LND',
					'city'        => 'London',
					'postal_code' => 'N1 9GU',
				],
			]
		);
		$GLOBALS['sugarcommerce_edd_terms'] = [
			3 => [ 20 ],
			4 => [ 20, 21 ],
		];

		$args = [ 'order_id' => 100 ];

		$this->assertSame( [ 3, 4 ], array_values( Order::get_product_ids( $args ) ) );
		$this->assertSame( 2, Order::get_unique_product_count( $args ) );
		$this->assertSame( 4, Order::get_item_count( $args ) );
		$this->assertSame( [ 8 ], array_values( Order::get_discount_ids( $args ) ) );
		$this->assertSame( [ 20, 21 ], Order::get_category_ids( $args ) );
		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd_term_calls'] );
		$this->assertSame( 'GB', Order::get_country( $args ) );
		$this->assertSame( 'LND', Order::get_region( $args ) );
		$this->assertSame( 'London', Order::get_city( $args ) );
		$this->assertSame( 'N1 9GU', Order::get_postcode( $args ) );

		$this->assertSame( [], Order::get_product_ids( [ 'order_id' => 999 ] ) );
		$this->assertSame( '', Order::get_country( [ 'order_id' => 999 ] ) );
	}

	/** -------------------------------------------------------------------------
	 * Checkout, Store and Product
	 * ------------------------------------------------------------------------ */

	/**
	 * The checkout's discount is the code EDD applied, not the posted field
	 * EDD empties once it has.
	 */
	public function test_checkout_discount_is_the_applied_code(): void {
		$this->assertSame( '', Checkout::get_discount_code() );
		$this->assertFalse( Checkout::has_discount_code() );

		$this->answer( 'edd_get_cart_discounts', [ 'SAVE10' ] );

		$this->assertSame( 'SAVE10', Checkout::get_discount_code() );
		$this->assertTrue( Checkout::has_discount_code() );

		$this->answer( 'edd_get_cart_discounts', [ 'SAVE10', 'VIP' ] );

		$this->assertSame( 'SAVE10, VIP', Checkout::get_discount_code() );
	}

	/**
	 * A discount rule with no code counts every discount; with one, that
	 * code.
	 */
	public function test_discount_usage_with_no_code_counts_every_discount(): void {
		Store::get_discount_usage( [ '_unit' => 'today' ], '100' );
		Store::get_discount_usage( [ '_unit' => 'today' ], 'SAVE10:100' );

		$asked = sugarcommerce_edd_conditions_calls( 'EDD\Stats::get_discount_usage_count' );

		$this->assertArrayNotHasKey( 'discount_code', $asked[0][0] );
		$this->assertSame( 'SAVE10', $asked[1][0]['discount_code'] );
	}

	/**
	 * A product's period rules default to one of EDD's ranges, as every other
	 * period rule does; "day" is not one, and EDD\Stats read it as lifetime.
	 */
	public function test_product_periods_default_to_this_month(): void {
		Product::get_sales_in_period( [ 'product_id' => 3 ] );
		Product::get_earnings_in_period( [ 'product_id' => 3 ] );

		$this->assertSame( 'this_month', sugarcommerce_edd_conditions_calls( 'EDD\Stats::get_order_item_count' )[0][0]['range'] );
		$this->assertSame( 'this_month', sugarcommerce_edd_conditions_calls( 'EDD\Stats::get_order_item_earnings' )[0][0]['range'] );
	}

	/** -------------------------------------------------------------------------
	 * Commissions
	 * ------------------------------------------------------------------------ */

	/**
	 * A missing commission is no commission, not a TypeError.
	 */
	public function test_a_missing_commission_is_null(): void {
		$this->assertNull( Commission::get( [ 'commission_id' => 99 ] ) );
		$this->assertSame( 0.0, Commission::get_amount( [ 'commission_id' => 99 ] ) );
	}

	/**
	 * A recipient's rate is their own, read as the user it is.
	 */
	public function test_recipient_rate_is_the_users_own(): void {
		$GLOBALS['sugarcommerce_edd_conditions']['rates'][5] = 25.0;

		$this->assertSame( 25.0, Recipient::get_commission_rate( [ 'user_id' => 5 ] ) );
		$this->assertSame( 10.0, Recipient::get_commission_rate( [ 'user_id' => 6 ] ) );
	}

	/**
	 * A recipient who has been paid has still made the sales, and is still a
	 * vendor; a revoked commission is no sale.
	 */
	public function test_paid_commissions_are_sales(): void {
		$GLOBALS['sugarcommerce_edd_conditions']['earned'][5] = [ 'paid', 'paid', 'revoked' ];

		$this->assertSame( 2, Recipient::get_total_sales( [ 'user_id' => 5 ] ) );
		$this->assertTrue( Recipient::is_vendor( [ 'user_id' => 5 ] ) );

		$GLOBALS['sugarcommerce_edd_conditions']['earned'][6] = [ 'revoked' ];

		$this->assertSame( 0, Recipient::get_total_sales( [ 'user_id' => 6 ] ) );
		$this->assertFalse( Recipient::is_vendor( [ 'user_id' => 6 ] ) );
	}
}

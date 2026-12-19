<?php
/**
 * The EDD conditions, moved here from wp-conditions.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Conditions\Conditions;
use SugarCommerce\EDD\Conditions\Data\CartClock;
use SugarCommerce\EDD\Conditions\Data\Checkout;
use SugarCommerce\EDD\Conditions\Velocity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Conditions as Engine;

require_once __DIR__ . '/Doubles/conditions.php';

/**
 * Covers the EDD condition groups, the checkout reader, the velocity counts
 * and the cart clock.
 */
final class ConditionsTest extends TestCase {

	/**
	 * The groups, by class name.
	 *
	 * @var string[]
	 */
	private const GROUPS = [ 'Cart', 'Checkout', 'Customer', 'Order', 'Product', 'Store', 'Commission', 'Recipient' ];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		sugarcommerce_edd_conditions_reset();
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Engine::use_prefix( '' );
		parent::tearDown();
	}

	/**
	 * One group's conditions.
	 *
	 * @param string $group A class name from GROUPS.
	 *
	 * @return array<string, array>
	 */
	private static function group( string $group ): array {
		return ( 'SugarCommerce\\EDD\\Conditions\\' . $group )::get_all();
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function group_names(): array {
		return array_combine( self::GROUPS, array_map( static fn( $g ) => [ $g ], self::GROUPS ) );
	}

	/**
	 * Every id wp-conditions had is still here, in the same group: rules are
	 * saved against these ids.
	 */
	#[DataProvider( 'group_names' )]
	public function test_every_id_from_wp_conditions_is_kept( string $group ): void {
		$old = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/wp-conditions-edd-ids.json' ), true );

		$this->assertSame( $old[ $group ], array_keys( self::group( $group ) ) );
	}

	/**
	 * Each condition is a configuration sugarcommerce/conditions can register.
	 */
	#[DataProvider( 'group_names' )]
	public function test_every_condition_is_well_formed( string $group ): void {
		$types = [ 'text', 'number', 'number_unit', 'text_unit', 'boolean', 'date', 'time', 'select', 'tags', 'ip', 'email', 'post', 'term', 'user', 'ajax' ];

		foreach ( self::group( $group ) as $id => $condition ) {
			$this->assertNotSame( '', (string) ( $condition['label'] ?? '' ), $id );
			$this->assertNotSame( '', (string) ( $condition['group'] ?? '' ), $id );
			$this->assertContains( $condition['type'] ?? '', $types, $id );
			$this->assertIsCallable( $condition['compare_value'] ?? null, $id );

			if ( 'ajax' === $condition['type'] ) {
				$this->assertIsCallable( $condition['ajax'] ?? null, $id );
			}
		}
	}

	/**
	 * The aggregate is every group, with no id in two of them.
	 */
	public function test_get_all_is_every_group_once(): void {
		$count = array_sum( array_map( static fn( $g ) => count( self::group( $g ) ), self::GROUPS ) );

		$this->assertCount( $count, Conditions::get_all() );
		$this->assertSame( array_keys( self::group( 'Store' ) ), array_keys( Conditions::get_by_category( 'store' ) ) );
		$this->assertSame( [], Conditions::get_by_category( 'nope' ) );
	}

	/**
	 * A posted checkout field is read flat, nested by a dotted key, and in
	 * the order the keys are given; an array is no value.
	 */
	public function test_checkout_reads_posted_fields(): void {
		$this->assertSame( 'a@example.com', Checkout::get_email( [ 'posted' => [ 'edd_email' => ' a@example.com ' ] ] ) );
		$this->assertSame( 'b@example.com', Checkout::get_email( [ 'posted' => [ 'edd-email' => 'b@example.com' ] ] ) );
		$this->assertSame( 'a@example.com', Checkout::get_email( [
			'posted' => [
				'edd_email' => 'a@example.com',
				'edd-email' => 'b@example.com',
			],
		] ) );
		$this->assertSame( '', Checkout::get_email( [ 'posted' => [ 'edd_email' => [ 'x' ] ] ] ) );
		$this->assertSame( '', Checkout::get_email( [] ) );

		$this->assertSame( 'GB', Checkout::get_country( [ 'posted' => [ 'edd_address' => [ 'country' => 'GB' ] ] ] ) );
		$this->assertSame( 'FR', Checkout::get_country( [
			'posted' => [
				'edd_address.country' => 'FR',
				'edd_address' => [ 'country' => 'GB' ],
			],
		] ) );
	}

	/**
	 * EDD saves card_state, card_city and card_zip with the order and reads
	 * no other name for them. A shopper who adds billing_state to the form
	 * is judged by what the order will say, not by what they added.
	 */
	public function test_an_address_field_edd_does_not_read_cannot_stand_in_for_the_one_it_saves(): void {
		$args = [
			'posted' => [
				'card_state'    => 'CA',
				'card_city'     => 'Los Angeles',
				'card_zip'      => '90210',
				'billing_state' => 'NY',
				'billing_city'  => 'New York',
				'billing_zip'   => '',
				'edd_address'   => [
					'state' => 'TX',
					'city'  => 'Austin',
					'zip'   => '73301',
				],
			],
		];

		$this->assertSame( 'CA', Checkout::get_region( $args ) );
		$this->assertSame( 'Los Angeles', Checkout::get_city( $args ) );
		$this->assertSame( '90210', Checkout::get_postcode( $args ) );

		// The other names still answer where there is nothing else.
		unset( $args['posted']['card_state'], $args['posted']['card_city'], $args['posted']['card_zip'] );

		$this->assertSame( 'NY', Checkout::get_region( $args ) );
		$this->assertSame( 'New York', Checkout::get_city( $args ) );
	}

	/**
	 * The counts hook onto this copy's prefixed filters, late, and only the
	 * kinds EDD's tables can answer.
	 */
	public function test_velocity_hooks_the_prefixed_filters(): void {
		Engine::use_prefix( 'eddtest' );
		Velocity::register();

		foreach ( array_keys( Velocity::KINDS ) as $kind ) {
			$hooked = sugarcommerce_edd_hooked( 'eddtest_conditions_velocity_' . $kind );

			$this->assertCount( 1, $hooked, $kind );
			$this->assertSame( Velocity::PRIORITY, $hooked[0]['priority'] );
		}

		$this->assertSame( [], sugarcommerce_edd_hooked( 'eddtest_conditions_velocity_blocked_attempts_by_ip' ) );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'eddtest_conditions_velocity_orders_by_card_fingerprint' ) );

		// Once per prefix.
		Velocity::register();
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'eddtest_conditions_velocity_orders_by_ip' ) );
	}

	/**
	 * An answer from an earlier filter stands; with none, EDD's order query
	 * counts sales -- not the refunds EDD writes as orders of their own, with
	 * the buyer's email and IP -- within the rule's window.
	 */
	public function test_velocity_counts_edd_sales_unless_answered(): void {
		Engine::use_prefix( 'eddtest2' );
		Velocity::register();
		$GLOBALS['sugarcommerce_edd_conditions']['answers']['edd_count_orders'] = 4;

		$by_ip = sugarcommerce_edd_hooked( 'eddtest2_conditions_velocity_orders_by_ip' )[0]['callback'];

		$this->assertSame( 9, $by_ip( 9, '203.0.113.9', 1, 'hour' ) );
		$this->assertSame( [], sugarcommerce_edd_conditions_calls( 'edd_count_orders' ) );

		$this->assertSame( 4, $by_ip( null, '203.0.113.9', 10, 'minute' ) );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_count_orders' )[0][0];

		$this->assertSame( '203.0.113.9', $asked['ip'] );
		$this->assertSame( 'sale', $asked['type'] );
		$this->assertArrayNotHasKey( 'status__in', $asked );
		$this->assertTrue( $asked['date_created_query']['inclusive'] );
		$this->assertEqualsWithDelta( time() - 600, strtotime( $asked['date_created_query']['after'] . ' UTC' ), 5 );

		$failed = sugarcommerce_edd_hooked( 'eddtest2_conditions_velocity_failed_orders_by_email' )[0]['callback'];
		$failed( null, 'a@example.com', 2, 'day' );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_count_orders' )[1][0];

		$this->assertSame( 'a@example.com', $asked['email'] );
		$this->assertSame( 'sale', $asked['type'] );
		$this->assertSame( [ 'failed', 'revoked', 'abandoned' ], $asked['status__in'] );
		$this->assertEqualsWithDelta( time() - 2 * 86400, strtotime( $asked['date_created_query']['after'] . ' UTC' ), 5 );
	}

	/**
	 * The distinct kinds are EDD's order counts grouped by the other
	 * identifier: one entry per value beside the total.
	 */
	public function test_velocity_distinct_counts_are_edds_grouped_counts(): void {
		Engine::use_prefix( 'eddtest5' );
		Velocity::register();
		$GLOBALS['sugarcommerce_edd_conditions']['answers']['edd_get_order_counts'] = [
			'total'         => 5,
			'a@example.com' => 3,
			'b@example.com' => 2,
		];

		$emails = sugarcommerce_edd_hooked( 'eddtest5_conditions_velocity_distinct_emails_by_ip' )[0]['callback'];

		$this->assertSame( 2, $emails( null, '203.0.113.9', 1, 'hour' ) );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_get_order_counts' )[0][0];

		$this->assertSame( '203.0.113.9', $asked['ip'] );
		$this->assertSame( 'email', $asked['groupby'] );
		$this->assertSame( 'sale', $asked['type'] );

		$ips = sugarcommerce_edd_hooked( 'eddtest5_conditions_velocity_distinct_ips_by_email' )[0]['callback'];
		$ips( null, 'a@example.com', 1, 'hour' );

		$asked = sugarcommerce_edd_conditions_calls( 'edd_get_order_counts' )[1][0];

		$this->assertSame( 'a@example.com', $asked['email'] );
		$this->assertSame( 'ip', $asked['groupby'] );
	}

	/**
	 * The same-product count is the busiest product's, keyed on the column
	 * asked for, over the products handed in, and of sales alone.
	 */
	public function test_same_product_count(): void {
		Engine::use_prefix( 'eddtest3' );
		Velocity::register();
		$wpdb = $this->fake_wpdb( 3 );

		$same = sugarcommerce_edd_hooked( 'eddtest3_conditions_velocity_same_product_orders_by_email' )[0]['callback'];

		$this->assertSame( 7, $same( 7, 'a@example.com', [ 5 ], 1, 'hour' ) );
		$this->assertSame( 3, $same( null, 'a@example.com', [ '5', 9, 'x' ], 1, 'hour' ) );

		$sql = end( $wpdb->queries );

		$this->assertStringContainsString( 'SELECT MAX(c)', $sql );
		$this->assertStringContainsString( 'FROM wp_edd_orders o', $sql );
		$this->assertStringContainsString( 'INNER JOIN wp_edd_order_items oi', $sql );
		$this->assertStringContainsString( "o.email = 'a@example.com'", $sql );
		$this->assertStringContainsString( "o.type = 'sale'", $sql );
		$this->assertStringContainsString( 'oi.product_id IN (5,9)', $sql );
		$this->assertMatchesRegularExpression( "/o\\.date_created >= '(\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2})'/", $sql );

		preg_match( "/o\\.date_created >= '([^']+)'/", $sql, $since );
		$this->assertEqualsWithDelta( time() - 3600, strtotime( $since[1] . ' UTC' ), 5 );
	}

	/**
	 * With no identifier, or no EDD order tables, there is no count, so the
	 * rule is not judged.
	 */
	public function test_no_identifier_or_tables_is_no_count(): void {
		$this->assertNull( Velocity::count( 'orders', 'ip', '', 1, 'hour' ) );
		$this->assertNull( Velocity::count_same_product( 'ip', '203.0.113.9', [ 5 ], 1, 'hour' ) );

		$this->fake_wpdb( 4, false );

		$this->assertNull( Velocity::count_same_product( 'ip', '203.0.113.9', [ 5 ], 1, 'hour' ) );
		$this->assertSame( [], sugarcommerce_edd_conditions_calls( 'edd_count_orders' ) );
	}

	/**
	 * The cart clock believes a start passed in, and hooks EDD's cart.
	 */
	public function test_cart_clock(): void {
		$this->assertSame( 1700000000, CartClock::started_at( [ 'cart_started_at' => 1700000000 ] ) );
		$this->assertNull( CartClock::started_at( [ 'cart_started_at' => 0 ] ) );
		$this->assertGreaterThanOrEqual( 60, CartClock::seconds_since_start( [ 'cart_started_at' => time() - 60 ] ) );

		Engine::use_prefix( 'eddtest4' );
		Conditions::register();

		$this->assertNotSame( [], sugarcommerce_edd_hooked( 'edd_post_add_to_cart' ) );
		$this->assertNotSame( [], sugarcommerce_edd_hooked( 'edd_empty_cart' ) );
		$this->assertNotSame( [], sugarcommerce_edd_hooked( 'eddtest4_conditions_velocity_orders_by_ip' ) );
	}

	/**
	 * A $wpdb that records its queries and answers every count the same.
	 *
	 * @param int  $answer The count every query returns.
	 * @param bool $tables Whether EDD has registered its order tables on it.
	 *
	 * @return object
	 */
	private function fake_wpdb( int $answer, bool $tables = true ): object {
		$GLOBALS['wpdb'] = new class( $answer ) {

			/** @var string */
			public string $prefix = 'wp_';

			/** @var string[] */
			public array $queries = [];

			/** @var string|null EDD's orders table, once registered. */
			public ?string $edd_orders = null;

			/** @var string|null EDD's order items table, once registered. */
			public ?string $edd_order_items = null;

			/**
			 * @param int $answer The count.
			 */
			public function __construct( private int $answer ) {}

			/**
			 * @param string $sql  SQL.
			 * @param mixed  ...$args Values.
			 *
			 * @return string
			 */
			public function prepare( string $sql, ...$args ): string {
				return vsprintf( str_replace( '%s', "'%s'", $sql ), $args );
			}

			/**
			 * @param string $sql SQL.
			 *
			 * @return string|null
			 */
			public function get_var( string $sql ): ?string {
				$this->queries[] = $sql;

				return (string) $this->answer;
			}
		};

		if ( $tables ) {
			$GLOBALS['wpdb']->edd_orders      = 'wp_edd_orders';
			$GLOBALS['wpdb']->edd_order_items = 'wp_edd_order_items';
		}

		return $GLOBALS['wpdb'];
	}
}

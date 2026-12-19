<?php
/**
 * Columns on EDD's Downloads and Customers lists.
 *
 * Both lists read their headers through a filter of EDD's own: the Downloads
 * list rebuilds them after core's filter has run, and the Customers filter is
 * shared with two lists whose rows are not customers. These pin which hooks
 * each table uses and what its cells are given.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\Columns\Abstracts\Columns;
use SugarCommerce\EDD\Tables\Customers;
use SugarCommerce\EDD\Tables\Downloads;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Class TablesTest
 */
final class TablesTest extends TestCase {

	/**
	 * No columns, hooks, removals, capabilities or list chosen.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();

		foreach ( [ 'columns', 'hooked', 'removed' ] as $name ) {
			( new ReflectionProperty( Columns::class, $name ) )->setValue( null, [] );
		}

		( new ReflectionProperty( Customers::class, 'cells' ) )->setValue( null, [] );

		$GLOBALS['sugarcommerce_edd_customer_meta'] = [];
	}

	/**
	 * Put back what a test changed.
	 */
	protected function tearDown(): void {
		unset( $_GET['page_type'], $GLOBALS['edd_rc_test_caps'] );

		parent::tearDown();
	}

	/**
	 * The callback hooked to a filter, the first one.
	 *
	 * @param string $hook Hook name.
	 *
	 * @return callable
	 */
	private function hooked( string $hook ): callable {
		$hooked = sugarcommerce_edd_hooked( $hook );

		$this->assertNotEmpty( $hooked, $hook . ' has nothing hooked.' );

		return $hooked[0]['callback'];
	}

	public function test_download_columns_go_through_edds_own_header_filter(): void {
		Downloads::register( [ 'mine' => [ 'label' => 'Mine' ] ] );

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_download_columns' ) );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'manage_download_posts_columns' ), 'EDD rebuilds the headers after this filter, so it is not used.' );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'manage_download_posts_custom_column' ) );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'manage_posts_custom_column' ), 'Only the download list draws the cells.' );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'manage_edit-download_sortable_columns' ) );
	}

	public function test_download_columns_need_the_shops_capability(): void {
		$table = Downloads::register( [ 'mine' => [ 'label' => 'Mine' ] ] );

		$GLOBALS['edd_rc_test_caps'] = [ 'manage_options' ];

		$this->assertArrayNotHasKey( 'mine', $table->register_columns( [ 'title' => 'Name' ] ) );

		$GLOBALS['edd_rc_test_caps'] = [ 'manage_shop_settings' ];

		$this->assertArrayHasKey( 'mine', $table->register_columns( [ 'title' => 'Name' ] ) );
	}

	public function test_a_bad_column_key_is_logged_not_thrown(): void {
		$this->assertNull( Downloads::register( [ '' => [ 'label' => 'Nameless' ] ] ) );
		$this->assertNull( Customers::register( [ '' => [ 'label' => 'Nameless' ] ] ) );
		$this->assertCount( 2, $GLOBALS['sugarcommerce_edd']['log'] );
	}

	public function test_customer_columns_go_on_the_customers_list_only(): void {
		$table   = Customers::register( [ 'keys' => [ 'label' => 'Keys', 'position' => 'after:spent' ] ] );
		$columns = [
			'name'         => 'Name',
			'spent'        => 'Spent',
			'date_created' => 'Date',
		];

		$this->assertSame( [ 'name', 'spent', 'keys', 'date_created' ], array_keys( $table->register_columns( $columns ) ) );

		$_GET['page_type'] = 'customers';

		$this->assertArrayHasKey( 'keys', $table->register_columns( $columns ) );

		foreach ( [ 'emails', 'physical' ] as $list ) {
			$_GET['page_type'] = $list;

			$this->assertSame( $columns, $table->register_columns( $columns ), "Not on the {$list} list." );
		}
	}

	public function test_a_customer_cell_is_given_the_customer_id(): void {
		Customers::register(
			[
				'keys' => [
					'label'            => 'Keys',
					'display_callback' => static fn( $customer_id ): string => gettype( $customer_id ) . ':' . $customer_id,
				],
			]
		);

		$this->assertSame( 'integer:7', $this->hooked( 'edd_customers_column_keys' )( null, '7' ) );
	}

	public function test_a_meta_column_reads_the_customers_meta(): void {
		$GLOBALS['sugarcommerce_edd_customer_meta'][7]['_vip'] = 'Gold <b>';

		Customers::register( [ 'vip' => [ 'label' => 'VIP', 'meta_key' => '_vip' ] ] );

		$this->assertSame( 'Gold &lt;b&gt;', $this->hooked( 'edd_customers_column_vip' )( null, 7 ) );
	}

	public function test_a_second_registration_draws_its_cells_too(): void {
		Customers::register( [ 'one' => [ 'label' => 'One', 'display_callback' => static fn(): string => 'first' ] ] );
		Customers::register(
			[
				'one' => [ 'label' => 'One', 'display_callback' => static fn(): string => 'replaced' ],
				'two' => [ 'label' => 'Two', 'display_callback' => static fn(): string => 'second' ],
			]
		);

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_report_customer_columns' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_customers_column_one' ), 'One filter a column, however often it is registered.' );
		$this->assertSame( 'replaced', $this->hooked( 'edd_customers_column_one' )( null, 1 ) );
		$this->assertSame( 'second', $this->hooked( 'edd_customers_column_two' )( null, 1 ) );
	}

	public function test_cells_on_the_other_lists_are_left_alone(): void {
		Customers::register( [ 'country' => [ 'label' => 'Country', 'display_callback' => static fn(): string => 'ours' ] ] );

		$_GET['page_type'] = 'physical';

		$this->assertSame( 'GB', $this->hooked( 'edd_customers_column_country' )( 'GB', 12 ) );
	}
}

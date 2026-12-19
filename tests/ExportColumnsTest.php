<?php
/**
 * Columns added to EDD's exports, and surviving the callbacks.
 *
 * The part that matters most is rows(): it runs a plugin's callback once
 * per column per row, so one bad callback in one column would otherwise
 * take down an entire export halfway through writing a file.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\ExportColumns;
use PHPUnit\Framework\TestCase;

/**
 * Class ExportColumnsTest
 */
final class ExportColumnsTest extends TestCase {

	/**
	 * Start with no columns or hooks.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		ExportColumns::reset();
	}

	/**
	 * A minimally valid column.
	 *
	 * @return array
	 */
	private function valid(): array {
		return [
			'notes' => [
				'label'    => 'Notes',
				'callback' => static fn ( $id ): string => 'note-for-' . $id,
			],
		];
	}

	/**
	 * Registering hooks the export's two filters, once a type.
	 */
	public function test_the_exports_filters_are_hooked_once(): void {
		ExportColumns::register( 'orders', $this->valid() );
		ExportColumns::register( 'orders', [ 'more' => [ 'label' => 'More', 'callback' => 'strval' ] ] );

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_export_csv_cols_orders' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_export_get_data_orders' ) );
	}

	/**
	 * The hooked filters add the headings and the cells.
	 */
	public function test_the_hooked_filters_fill_the_export(): void {
		ExportColumns::register( 'orders', $this->valid() );

		$headings = sugarcommerce_edd_hooked( 'edd_export_csv_cols_orders' )[0]['callback'];
		$rows     = sugarcommerce_edd_hooked( 'edd_export_get_data_orders' )[0]['callback'];

		// The export's type is read from the filter's name, as WordPress runs it.
		$GLOBALS['sugarcommerce_edd_current_filter'] = 'edd_export_csv_cols_orders';
		$this->assertSame( [ 'id' => 'Order ID', 'notes' => 'Notes' ], $headings( [ 'id' => 'Order ID' ] ) );

		$GLOBALS['sugarcommerce_edd_current_filter'] = 'edd_export_get_data_orders';
		$this->assertSame( [ [ 'id' => 7, 'notes' => 'note-for-7' ] ], $rows( [ [ 'id' => 7 ] ] ) );

		unset( $GLOBALS['sugarcommerce_edd_current_filter'] );
	}

	/**
	 * An export with no type has nothing to attach to.
	 */
	public function test_an_empty_type_is_reported(): void {
		ExportColumns::register( '', $this->valid() );

		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd']['wrong'] );
		$this->assertSame( [], $GLOBALS['sugarcommerce_edd']['actions'] );
	}

	/**
	 * A column with no label, or a callback that cannot be called, is
	 * reported and left out; the others go in.
	 *
	 * Caught here it is a notice. Caught later it is a fatal in the middle
	 * of writing a CSV.
	 */
	public function test_a_column_without_a_label_or_callback_is_left_out(): void {
		ExportColumns::register(
			'orders',
			$this->valid() + [
				'no_label' => [ 'callback' => 'strval' ],
				'no_call'  => [
					'label'    => 'No call',
					'callback' => 'no_such_function_anywhere',
				],
			]
		);

		$this->assertCount( 2, $GLOBALS['sugarcommerce_edd']['wrong'] );
		$this->assertSame( [ 'notes' => 'Notes' ], ExportColumns::headings( 'orders', [] ) );
	}

	/**
	 * Columns go only on their own export.
	 */
	public function test_columns_stay_on_their_own_export(): void {
		ExportColumns::register( 'orders', $this->valid() );

		$this->assertSame( [ 'id' => 'ID' ], ExportColumns::headings( 'customers', [ 'id' => 'ID' ] ) );
	}

	/**
	 * A callback that throws leaves an empty cell, and the export continues.
	 */
	public function test_a_throwing_callback_does_not_stop_the_export(): void {
		ExportColumns::register(
			'orders',
			[
				'boom' => [
					'label'    => 'Boom',
					'callback' => static function ( $id ) {
						throw new \RuntimeException( 'callback exploded' );
					},
				],
				'fine' => [
					'label'    => 'Fine',
					'callback' => static fn ( $id ): string => 'ok',
				],
			]
		);

		$data = ExportColumns::rows( 'orders', [ [ 'id' => 1 ] ] );

		$this->assertSame( '', $data[0]['boom'] );
		$this->assertSame( 'ok', $data[0]['fine'], 'One bad column must not take the others with it.' );
		$this->assertStringContainsString( 'callback exploded', $GLOBALS['sugarcommerce_edd']['log'][0] );
	}

	/**
	 * A callback that raises an Error is contained too: a TypeError from a
	 * callback handed null is far likelier than a deliberate exception.
	 */
	public function test_a_fatal_error_in_a_callback_is_contained(): void {
		ExportColumns::register(
			'orders',
			[
				'boom' => [
					'label'    => 'Boom',
					'callback' => static function ( $id ) {
						throw new \Error( 'not an exception' );
					},
				],
			]
		);

		$this->assertSame( '', ExportColumns::rows( 'orders', [ [ 'id' => 1 ] ] )[0]['boom'] );
	}

	/**
	 * The id comes from the given field, else either spelling EDD uses.
	 */
	public function test_the_id_field_falls_back(): void {
		$seen = [];

		ExportColumns::register(
			'orders',
			[
				'c' => [
					'label'    => 'C',
					'callback' => static function ( $id ) use ( &$seen ) {
						$seen[] = $id;

						return (string) $id;
					},
				],
			],
			'order_id'
		);

		ExportColumns::rows(
			'orders',
			[
				[ 'order_id' => 1 ],  // The given field.
				[ 'ID' => 2 ],        // Downloads' spelling.
				[ 'id' => 3 ],        // Orders' and customers'.
				[ 'nothing' => 4 ],   // Nothing to find.
			]
		);

		$this->assertSame( [ 1, 2, 3, null ], $seen );
	}

	/**
	 * Each registration keeps its own id field.
	 */
	public function test_each_registration_keeps_its_id_field(): void {
		ExportColumns::register( 'orders', [ 'a' => [ 'label' => 'A', 'callback' => 'strval' ] ] );
		ExportColumns::register( 'orders', [ 'b' => [ 'label' => 'B', 'callback' => 'strval' ] ], 'customer_id' );

		$row = ExportColumns::rows( 'orders', [ [ 'id' => 5, 'customer_id' => 9 ] ] )[0];

		$this->assertSame( '5', $row['a'] );
		$this->assertSame( '9', $row['b'] );
	}
}

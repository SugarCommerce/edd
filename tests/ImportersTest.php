<?php
/**
 * CSV importers on EDD's Tools > Import.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace {
	// What WordPress and EDD give an import, only as far as these tests reach.
	if ( ! class_exists( 'EDD_Batch_Import' ) ) {
		/**
		 * EDD's batch importer, as far as RowImport uses it.
		 */
		class EDD_Batch_Import {
			public $file;
			public $csv;
			public $total;
			public $step;
			public $per_step        = 20;
			public $capability_type = 'manage_shop_settings';
			public $field_mapping   = [];
			public $done            = false;

			public function __construct( $_file = '', $_step = 1 ) {
				$this->step = $_step;

				if ( ! empty( $_file ) ) {
					$this->set_up_csv( $_file );
				}
			}

			public function set_up_csv( $file ) {
				$this->csv   = $this->get_csv_file( $file );
				$this->total = count( $this->csv );
				$this->init();
			}

			public function init() {}

			public function can_import() {
				return current_user_can( $this->capability_type );
			}

			public function get_csv_file( $file ) {
				return [];
			}

			public function map_fields( $import_fields = [] ) {
				$this->field_mapping = $import_fields;
			}
		}
	}

	foreach (
		[
			'wp_nonce_field'     => static fn( ...$args ) => print( '<input type="hidden" name="edd_ajax_import"/>' ),
			'add_query_arg'      => static fn( $key, $value, $url ) => $url . '?' . $key . '=' . $value,
			'admin_url'          => static fn( $path = '' ) => 'https://example.org/wp-admin/' . $path,
			'esc_attr_e'         => static fn( $text ) => print( esc_attr( $text ) ),
			'esc_html_e'         => static fn( $text ) => print( esc_html( $text ) ),
			'_n'                 => static fn( $one, $many, $count ) => 1 === $count ? $one : $many,
			'get_transient'      => static fn( $key ) => $GLOBALS['sugarcommerce_edd_transients'][ $key ] ?? false,
			'set_transient'      => static function ( $key, $value ) {
				$GLOBALS['sugarcommerce_edd_transients'][ $key ] = $value;
			},
			'delete_transient'   => static function ( $key ) {
				unset( $GLOBALS['sugarcommerce_edd_transients'][ $key ] );
			},
			'get_current_user_id' => static fn() => 1,
			'wp_doing_ajax'      => static fn() => false,
		] as $sugarcommerce_edd_name => $sugarcommerce_edd_stub
	) {
		if ( ! function_exists( $sugarcommerce_edd_name ) ) {
			$GLOBALS['sugarcommerce_edd_stubs'][ $sugarcommerce_edd_name ] = $sugarcommerce_edd_stub;
			eval( 'function ' . $sugarcommerce_edd_name . '( ...$args ) { return ( $GLOBALS["sugarcommerce_edd_stubs"]["' . $sugarcommerce_edd_name . '"] )( ...$args ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stand-ins for WordPress functions.
		}
	}

	if ( ! defined( 'DAY_IN_SECONDS' ) ) {
		define( 'DAY_IN_SECONDS', 86400 );
	}

	/**
	 * A plugin's importer: nothing of its own.
	 */
	class SugarCommerce_EDD_Test_Rules_Import extends SugarCommerce\EDD\Importers\RowImport {}
}

namespace SugarCommerce\EDD\Tests {

	use SugarCommerce\EDD\Importers;
	use PHPUnit\Framework\TestCase;
	use WP_Error;

	/**
	 * Class ImportersTest
	 */
	final class ImportersTest extends TestCase {

		/**
		 * The rows the callback was handed.
		 *
		 * @var array<int, array>
		 */
		private static array $rows = [];

		protected function setUp(): void {
			parent::setUp();
			sugarcommerce_edd_reset();
			Importers::reset();
			self::$rows                           = [];
			$GLOBALS['sugarcommerce_edd_transients'] = [];
			unset( $GLOBALS['edd_rc_test_caps'] );
		}

		private function register(): void {
			Importers::register(
				'SugarCommerce_EDD_Test_Rules_Import',
				[
					'file'     => __FILE__,
					'title'    => 'Import Rules',
					'fields'   => [
						'id'     => 'Id',
						'name'   => 'Name',
						'amount' => 'Amount',
					],
					'process'  => static function ( array $row, int $line ) {
						self::$rows[ $line ] = $row;

						return '' === ( $row['name'] ?? '' ) ? new WP_Error( 'name', 'Give it a name.' ) : 'created';
					},
					'per_step' => 2,
					'label'    => 'rules',
					'list_url' => 'https://example.org/rules',
				]
			);
		}

		public function test_a_namespaced_class_or_a_missing_callback_is_refused(): void {
			$this->assertFalse( Importers::register( 'My\\Import', [ 'file' => __FILE__, 'process' => 'strlen' ] ) );
			$this->assertFalse( Importers::register( 'My_Import', [ 'file' => __FILE__ ] ) );
			$this->assertFalse( Importers::register( 'My_Import', [ 'process' => 'strlen' ] ) );
			$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_accepted_importer_classes' ) );
		}

		public function test_edd_accepts_the_class_and_the_box_has_a_select_for_each_field(): void {
			$this->register();

			$accept = sugarcommerce_edd_hooked( 'edd_accepted_importer_classes' )[0]['callback'];

			$this->assertSame( [ 'EDD_Batch_Import_Payments', 'SugarCommerce_EDD_Test_Rules_Import' ], $accept( [ 'EDD_Batch_Import_Payments' ] ) );
			$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_batch_import_class_include' ) );

			ob_start();
			Importers::render();
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( 'class="edd-import-form edd-import-export-form"', $html );
			$this->assertStringContainsString( 'name="edd-import-class" value="SugarCommerce_EDD_Test_Rules_Import"', $html );
			$this->assertStringContainsString( 'name="edd-import-field[name]" class="edd-import-csv-column" data-field="name"', $html );
			$this->assertStringContainsString( '<td>Amount</td>', $html );
			$this->assertStringContainsString( '<h2 class="hndle"><span>Import Rules</span></h2>', $html );

			$GLOBALS['edd_rc_test_caps'] = [ 'view_shop_reports' ];

			ob_start();
			Importers::render();
			$this->assertSame( '', ob_get_clean(), 'No box for someone who may not import.' );
		}

		public function test_each_row_goes_to_the_callback_by_field_a_step_at_a_time(): void {
			$this->register();

			$file = tempnam( sys_get_temp_dir(), 'csv' );
			file_put_contents( $file, "\xEF\xBB\xBFid,name,Price,extra\n1,\"Big, \"\"bold\"\" fee\",2.50,x\n2,,3\n3,\"Two\nlines\",4\n" );

			$import = new \SugarCommerce_EDD_Test_Rules_Import( $file, 1 );
			$import->map_fields(
				[
					'id'     => 'id',
					'name'   => 'name',
					'amount' => 'Price',
				]
			);

			$this->assertSame( 3, $import->total );
			$this->assertTrue( $import->process_step() );
			$this->assertSame(
				[
					2 => [ 'id' => '1', 'name' => 'Big, "bold" fee', 'amount' => '2.50' ],
					3 => [ 'id' => '2', 'name' => '', 'amount' => '3' ],
				],
				self::$rows
			);

			$import->step = 2;
			$this->assertTrue( $import->process_step() );
			$this->assertSame( "Two\nlines", self::$rows[4]['name'] );
			$this->assertEquals( 100, $import->get_percentage_complete() );

			$import->step = 3;
			$this->assertFalse( $import->process_step() );
			$this->assertTrue( $import->done );

			$message = $import->message();

			$this->assertStringContainsString( 'View imported rules', $message );
			$this->assertStringContainsString( '1 row was not imported:', $message );
			$this->assertStringContainsString( '<li>Line 3: Give it a name.</li>', $message );

			unlink( $file );
		}

		/**
		 * A skipped row is reported on the line it starts on in the file:
		 * a cell over two lines and a blank line come before it here, so
		 * its place among the rows would say line 3.
		 */
		public function test_a_skipped_row_is_reported_on_its_line_in_the_file(): void {
			$this->register();

			$file = tempnam( sys_get_temp_dir(), 'csv' );
			file_put_contents( $file, "\nid,name,Price\n1,\"Two\r\nlines\",2\n\n2,,3\n" );

			$import = new \SugarCommerce_EDD_Test_Rules_Import( $file, 1 );
			$import->map_fields(
				[
					'id'   => 'id',
					'name' => 'name',
				]
			);

			unlink( $file );

			$this->assertTrue( $import->process_step() );
			$this->assertSame( [ 3, 6 ], array_keys( self::$rows ) );
			$this->assertStringContainsString( '<li>Line 6: Give it a name.</li>', $import->message() );
		}

		/**
		 * A backslash is a letter like any other in a CSV file. Read as an
		 * escape, one at the end of a quoted cell ran that cell into the
		 * next row: two rows came in as one, under the wrong code.
		 */
		public function test_a_cell_ending_in_a_backslash_does_not_take_the_next_row_with_it(): void {
			$this->register();

			$file = tempnam( sys_get_temp_dir(), 'csv' );
			file_put_contents( $file, "id,name,Price\n1,\"Files in C:\\\",10\n2,\"Next\",20\n" );

			$import = new \SugarCommerce_EDD_Test_Rules_Import( $file, 1 );

			unlink( $file );

			$this->assertSame(
				[
					[ 'id' => '1', 'name' => 'Files in C:\\', 'Price' => '10' ],
					[ 'id' => '2', 'name' => 'Next', 'Price' => '20' ],
				],
				$import->csv
			);
		}
	}
}

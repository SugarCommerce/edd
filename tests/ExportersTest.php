<?php
/**
 * Exports handed to EDD's export registry, and their form fields.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Exporters;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Doubles/html.php';

/**
 * Class ExportersTest
 */
final class ExportersTest extends TestCase {

	/**
	 * Start with no exports, hooks or controls.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		Exporters::reset();
		$GLOBALS['sugarcommerce_edd_html'] = [];
	}

	/**
	 * A stand-in for EDD's registry: what it was given, and EDD's refusal
	 * of an export with no label.
	 *
	 * @param array<string, array> $holds Exports it has already.
	 *
	 * @return object
	 */
	private function registry( array $holds = [] ): object {
		return new class( $holds ) {

			/**
			 * The exports, by id.
			 *
			 * @var array<string, array>
			 */
			public array $items;

			/**
			 * @param array<string, array> $holds Exports it has already.
			 */
			public function __construct( array $holds ) {
				$this->items = $holds;
			}

			/**
			 * Whether it has an export.
			 *
			 * @param mixed $id The id.
			 *
			 * @return bool
			 */
			public function offsetExists( $id ): bool {
				return isset( $this->items[ $id ] );
			}

			/**
			 * Add an export, or refuse one with no label as EDD does.
			 *
			 * @param string $id   The id.
			 * @param array  $args Its settings.
			 *
			 * @return void
			 */
			public function register_exporter( string $id, array $args ): void {
				if ( empty( $args['label'] ) ) {
					throw new \Exception( 'label is missing' );
				}

				$this->items[ $id ] = $args;
			}
		};
	}

	/**
	 * Run the hooked edd_export_init callback against a registry.
	 *
	 * @param object $registry The registry.
	 *
	 * @return void
	 */
	private function init( object $registry ): void {
		( sugarcommerce_edd_hooked( 'edd_export_init' )[0]['callback'] )( $registry );
	}

	/**
	 * Run the hooked edd_export_form callback for one export.
	 *
	 * @param string $id The export's id.
	 *
	 * @return string What it printed.
	 */
	private function form( string $id ): string {
		ob_start();
		( sugarcommerce_edd_hooked( 'edd_export_form' )[0]['callback'] )( $id, [] );

		return (string) ob_get_clean();
	}

	/**
	 * EDD is given only the keys a plugin set, with the file as class_path
	 * under the base path; EDD fills in the rest.
	 */
	public function test_only_the_given_settings_reach_edd(): void {
		Exporters::register(
			[
				'my-rules' => [
					'label'       => 'Rules',
					'class'       => 'My_Rules_Export',
					'file'        => 'src/RulesExport.php',
					'description' => 'Every rule.',
					'fields'      => [ [ 'type' => 'date', 'name' => 'my-rules-export' ] ],
					'title'       => 'Never shown',
				],
			],
			'/plugin'
		);

		$registry = $this->registry();
		$this->init( $registry );

		$this->assertSame(
			[
				'my-rules' => [
					'label'       => 'Rules',
					'class'       => 'My_Rules_Export',
					'description' => 'Every rule.',
					'class_path'  => '/plugin/src/RulesExport.php',
				],
			],
			$registry->items
		);
	}

	/**
	 * With no base path, the file is a full path, kept as it is.
	 */
	public function test_without_a_base_path_the_file_is_a_full_path(): void {
		Exporters::register( [ 'x' => [ 'label' => 'X', 'class' => 'X_Export', 'file' => '/full/XExport.php' ] ] );

		$registry = $this->registry();
		$this->init( $registry );

		$this->assertSame( '/full/XExport.php', $registry->items['x']['class_path'] );
	}

	/**
	 * Registering twice hooks once, and keeps both sets.
	 */
	public function test_two_registrations_share_one_set_of_hooks(): void {
		Exporters::register( [ 'a' => [ 'label' => 'A', 'class' => 'A_Export' ] ] );
		Exporters::register( [ 'b' => [ 'label' => 'B', 'class' => 'B_Export' ] ] );

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_export_init' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_export_form' ) );

		$registry = $this->registry();
		$this->init( $registry );

		$this->assertSame( [ 'a', 'b' ], array_keys( $registry->items ) );
	}

	/**
	 * EDD can build its registry twice in a request: an export it has
	 * already is left alone rather than refused again.
	 */
	public function test_an_export_edd_has_already_is_left_alone(): void {
		Exporters::register( [ 'a' => [ 'label' => 'A', 'class' => 'A_Export' ] ] );

		$registry = $this->registry( [ 'a' => [ 'label' => 'First' ] ] );
		$this->init( $registry );

		$this->assertSame( 'First', $registry->items['a']['label'] );
		$this->assertSame( [], $GLOBALS['sugarcommerce_edd']['log'] );
	}

	/**
	 * What EDD refuses is logged, and the others still go in.
	 */
	public function test_a_refused_export_is_logged_and_the_rest_go_in(): void {
		Exporters::register(
			[
				'no-label' => [ 'class' => 'A_Export' ],
				'fine'     => [ 'label' => 'Fine', 'class' => 'B_Export' ],
			]
		);

		$registry = $this->registry();
		$this->init( $registry );

		$this->assertSame( [ 'fine' ], array_keys( $registry->items ) );
		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd']['log'] );
		$this->assertStringContainsString( '"no-label"', $GLOBALS['sugarcommerce_edd']['log'][0] );
	}

	/**
	 * A date field is EDD's from and to pair, named for the field, so the
	 * export reads {name}-start and {name}-end.
	 */
	public function test_a_date_field_is_edds_from_to_named_for_the_field(): void {
		Exporters::register(
			[
				'a' => [
					'label'  => 'A',
					'class'  => 'A_Export',
					'fields' => [
						[
							'type'   => 'date',
							'name'   => 'a-export',
							'legend' => 'Between',
						],
					],
				],
			]
		);

		$this->assertSame( '<EDD\HTML\FromTo>', $this->form( 'a' ) );
		$this->assertSame(
			[
				[
					'EDD\HTML\FromTo',
					[
						'id'     => 'a-export',
						'legend' => 'Between',
					],
				],
			],
			$GLOBALS['sugarcommerce_edd_html']
		);
	}

	/**
	 * A select starts with no "All", no "None" and no search box, and the
	 * label goes to screen readers, for EDD's id.
	 */
	public function test_a_select_has_export_defaults_and_a_hidden_label(): void {
		Exporters::register(
			[
				'a' => [
					'label'  => 'A',
					'class'  => 'A_Export',
					'fields' => [
						[
							'type'    => 'select',
							'id'      => 'a-status',
							'name'    => 'a_status',
							'label'   => 'Status',
							'options' => [ 'x' => 'X' ],
						],
					],
				],
			]
		);

		$html = $this->form( 'a' );

		$this->assertSame( '<label for="a_status" class="screen-reader-text">Status</label><EDD\HTML\Select>', $html );
		$this->assertSame(
			[
				'show_option_all'  => false,
				'show_option_none' => false,
				'chosen'           => false,
				'id'               => 'a-status',
				'name'             => 'a_status',
				'options'          => [ 'x' => 'X' ],
			],
			$GLOBALS['sugarcommerce_edd_html'][0][1]
		);
	}

	/**
	 * Each EDD list is drawn by its own control, and a field's settings
	 * win over the type's.
	 */
	public function test_each_type_is_drawn_by_its_edd_control(): void {
		Exporters::register(
			[
				'a' => [
					'label'  => 'A',
					'class'  => 'A_Export',
					'fields' => [
						[ 'type' => 'order_statuses' ],
						[
							'type' => 'product',
							'name' => 'product_id',
						],
						[ 'type' => 'discount' ],
						[ 'type' => 'country' ],
						[ 'type' => 'region' ],
					],
				],
			]
		);

		$this->form( 'a' );

		$built = $GLOBALS['sugarcommerce_edd_html'];

		$this->assertSame(
			[ 'EDD\HTML\Select', 'EDD\HTML\ProductSelect', 'EDD\HTML\DiscountSelect', 'EDD\HTML\CountrySelect', 'EDD\HTML\RegionSelect' ],
			array_column( $built, 0 )
		);
		$this->assertSame( 'status', $built[0][1]['name'] );
		$this->assertSame( edd_get_payment_statuses(), $built[0][1]['options'] );
		$this->assertSame( 'product_id', $built[1][1]['name'] );
		$this->assertArrayNotHasKey( 'type', $built[1][1] );
	}

	/**
	 * A type with no EDD control is reported, and nothing is drawn.
	 */
	public function test_an_unknown_type_is_reported(): void {
		Exporters::register(
			[
				'a' => [
					'label'  => 'A',
					'class'  => 'A_Export',
					'fields' => [ [ 'type' => 'download' ] ],
				],
			]
		);

		$this->assertSame( '', $this->form( 'a' ) );
		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd']['wrong'] );
	}

	/**
	 * Another export's form gets none of these fields.
	 */
	public function test_fields_go_only_to_their_own_export(): void {
		Exporters::register(
			[
				'a' => [
					'label'  => 'A',
					'class'  => 'A_Export',
					'fields' => [ [ 'type' => 'country' ] ],
				],
			]
		);

		$this->assertSame( '', $this->form( 'orders' ) );
	}

	/**
	 * The same id registered again replaces the first, fields and all.
	 */
	public function test_the_same_id_replaces(): void {
		Exporters::register( [ 'a' => [ 'label' => 'First', 'class' => 'A_Export', 'fields' => [ [ 'type' => 'country' ] ] ] ] );
		Exporters::register( [ 'a' => [ 'label' => 'Second', 'class' => 'A_Export', 'fields' => [ [ 'type' => 'region' ] ] ] ] );

		$registry = $this->registry();
		$this->init( $registry );
		$this->form( 'a' );

		$this->assertSame( 'Second', $registry->items['a']['label'] );
		$this->assertSame( [ 'EDD\HTML\RegionSelect' ], array_column( $GLOBALS['sugarcommerce_edd_html'], 0 ) );
	}
}

<?php
/**
 * Views added to EDD's Tools > Logs.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\LogViews;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class LogViewsTest
 */
final class LogViewsTest extends TestCase {

	/**
	 * Start with no views, hooks or request.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		LogViews::reset();
	}

	/**
	 * Clear the request and the capabilities.
	 */
	protected function tearDown(): void {
		unset( $_GET['edd-action'], $_POST['edd-action'], $GLOBALS['edd_rc_test_caps'] );

		parent::tearDown();
	}

	/**
	 * A complete view.
	 *
	 * @return array
	 */
	private function valid(): array {
		return [
			'id'         => 'product_notes',
			'title'      => 'Product Notes',
			'class_name' => 'Some_List_Table',
			'file'       => 'tables/class-notes.php',
		];
	}

	/**
	 * The views EDD's dropdown would list.
	 *
	 * @return array
	 */
	private function listed(): array {
		return LogViews::add_to_list( [ 'file_downloads' => 'File Downloads' ] );
	}

	/**
	 * A complete view joins EDD's own in the dropdown, and is drawn on its
	 * own action.
	 */
	public function test_a_view_joins_edds_list(): void {
		LogViews::register( $this->valid() );

		$this->assertSame( [ 'file_downloads' => 'File Downloads', 'product_notes' => 'Product Notes' ], $this->listed() );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_log_views' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_logs_view_product_notes' ) );
	}

	/**
	 * Each required setting is required: the view is reported and left out.
	 *
	 * @param string $drop The setting to leave out.
	 */
	#[DataProvider( 'requiredSettings' )]
	public function test_every_required_setting_is_required( string $drop ): void {
		$view = $this->valid();
		unset( $view[ $drop ] );

		LogViews::register( $view );

		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd']['wrong'], "'{$drop}' should be required." );
		$this->assertSame( [ 'file_downloads' => 'File Downloads' ], $this->listed() );
	}

	/**
	 * The required settings.
	 *
	 * @return array
	 */
	public static function requiredSettings(): array {
		return [
			'id'         => [ 'id' ],
			'title'      => [ 'title' ],
			'class_name' => [ 'class_name' ],
			'file'       => [ 'file' ],
		];
	}

	/**
	 * Two views share the dropdown's filter; the same id again replaces the
	 * first, and is drawn by one action still.
	 */
	public function test_views_share_one_filter_and_an_id_replaces(): void {
		LogViews::register( $this->valid() );
		LogViews::register( [ 'id' => 'other' ] + $this->valid() );
		LogViews::register( [ 'title' => 'Renamed' ] + $this->valid() );

		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_log_views' ) );
		$this->assertCount( 1, sugarcommerce_edd_hooked( 'edd_logs_view_product_notes' ) );
		$this->assertSame( 'Renamed', $this->listed()['product_notes'] );
		$this->assertArrayHasKey( 'other', $this->listed() );
	}

	/**
	 * By default the view needs what the Tools screen needs,
	 * manage_shop_settings: someone who may only view reports sees nothing.
	 *
	 * Were the check passed, the view would load EDD's list table files,
	 * which are not here, and the test would fail on them.
	 */
	public function test_the_view_needs_manage_shop_settings(): void {
		LogViews::register( $this->valid() );
		$GLOBALS['edd_rc_test_caps'] = [ 'view_shop_reports', 'edit_shop_payments' ];

		$this->expectOutputString( '' );
		LogViews::show( 'product_notes' );
	}

	/**
	 * A request carrying edd-action is EDD's dispatcher, not the Tools
	 * screen, and is refused even for a store manager, as EDD refuses it.
	 */
	public function test_a_request_with_an_edd_action_is_refused(): void {
		LogViews::register( $this->valid() );
		$GLOBALS['edd_rc_test_caps'] = [ 'manage_shop_settings' ];

		foreach ( [ '_GET', '_POST' ] as $source ) {
			$GLOBALS[ $source ]['edd-action'] = 'anything';

			LogViews::show( 'product_notes' );

			unset( $GLOBALS[ $source ]['edd-action'] );
		}

		$this->expectOutputString( '' );
	}

	/**
	 * A view nobody registered draws nothing.
	 */
	public function test_an_unknown_view_draws_nothing(): void {
		$this->expectOutputString( '' );
		LogViews::show( 'nothing_here' );
	}
}

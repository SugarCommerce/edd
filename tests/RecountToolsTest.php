<?php
/**
 * Tools added to EDD's Recount Stats dropdown.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\RecountTools;
use PHPUnit\Framework\TestCase;

/**
 * Class RecountToolsTest
 */
final class RecountToolsTest extends TestCase {

	/**
	 * Start with no tools or hooks.
	 */
	protected function setUp(): void {
		parent::setUp();
		sugarcommerce_edd_reset();
		RecountTools::reset();
	}

	/**
	 * A valid tool.
	 *
	 * @param array $overrides Settings to change.
	 *
	 * @return array
	 */
	private function tool( array $overrides = [] ): array {
		return $overrides + [
			'class' => 'My_Batch_Processor',
			'file'  => __FILE__,
			'label' => 'My Tool',
		];
	}

	/**
	 * What a rendering method prints.
	 *
	 * @param callable $callable The method.
	 *
	 * @return string
	 */
	private function capture( callable $callable ): string {
		ob_start();
		$callable();

		return (string) ob_get_clean();
	}

	/**
	 * The option is marked up as EDD marks its own: the key in data-type,
	 * the class as the value.
	 */
	public function test_the_option_matches_edds_own(): void {
		RecountTools::register( [ 'my-tool' => $this->tool() ] );

		$this->assertSame(
			'<option data-type="my-tool" value="My_Batch_Processor">My Tool</option>',
			$this->capture( [ RecountTools::class, 'render_options' ] )
		);
	}

	/**
	 * A tool missing its class, file or label is reported and left out.
	 */
	public function test_a_tool_missing_a_setting_is_left_out(): void {
		RecountTools::register(
			[
				'no-class' => $this->tool( [ 'class' => '' ] ),
				'no-file'  => $this->tool( [ 'file' => '' ] ),
				'no-label' => $this->tool( [ 'label' => '' ] ),
			]
		);

		$this->assertCount( 3, $GLOBALS['sugarcommerce_edd']['wrong'] );
		$this->assertSame( [], sugarcommerce_edd_hooked( 'edd_recount_tool_options' ) );
	}

	/**
	 * Two registrations hook once, and both tools are offered.
	 */
	public function test_two_registrations_share_one_set_of_hooks(): void {
		RecountTools::register( [ 'a' => $this->tool( [ 'label' => 'Alpha' ] ) ] );
		RecountTools::register( [ 'b' => $this->tool( [ 'label' => 'Beta' ] ) ] );

		foreach ( [ 'edd_recount_tool_options', 'edd_recount_tool_descriptions', 'edd_batch_export_class_include' ] as $hook ) {
			$this->assertCount( 1, sugarcommerce_edd_hooked( $hook ), $hook );
		}

		$html = $this->capture( [ RecountTools::class, 'render_options' ] );

		$this->assertStringContainsString( 'Alpha', $html );
		$this->assertStringContainsString( 'Beta', $html );
	}

	/**
	 * The label and the key are escaped into the option.
	 */
	public function test_the_option_is_escaped(): void {
		RecountTools::register( [ 'a" onclick="x' => $this->tool( [ 'label' => '<script>alert(1)</script>' ] ) ] );

		$html = $this->capture( [ RecountTools::class, 'render_options' ] );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'onclick="x"', $html );
	}

	/**
	 * Only a tool with a description prints one, with simple markup kept
	 * and a script taken out.
	 */
	public function test_descriptions(): void {
		RecountTools::register(
			[
				'described' => $this->tool( [ 'description' => 'Recounts <strong>all</strong>.<script>alert(1)</script>' ] ),
				'bare'      => $this->tool(),
			]
		);

		$html = $this->capture( [ RecountTools::class, 'render_descriptions' ] );

		$this->assertSame( '<span id="described">Recounts <strong>all</strong>.</span>', $html );
	}

	/**
	 * The class's file is loaded when EDD asks for that class, and a
	 * missing file is not.
	 */
	public function test_the_file_is_loaded_when_edd_asks_for_the_class(): void {
		$file = tempnam( sys_get_temp_dir(), 'recount' );
		file_put_contents( $file, '<?php $GLOBALS["sugarcommerce_edd_recount_loaded"] = true;' );

		RecountTools::register(
			[
				'present' => $this->tool(
					[
						'class' => 'Present_Processor',
						'file'  => $file,
					]
				),
				'absent'  => $this->tool(
					[
						'class' => 'Absent_Processor',
						'file'  => '/no/such/file.php',
					]
				),
			]
		);

		RecountTools::load( 'Absent_Processor' );
		RecountTools::load( 'Someone_Elses_Processor' );
		$this->assertArrayNotHasKey( 'sugarcommerce_edd_recount_loaded', $GLOBALS );

		RecountTools::load( 'Present_Processor' );
		$this->assertTrue( $GLOBALS['sugarcommerce_edd_recount_loaded'] );

		unset( $GLOBALS['sugarcommerce_edd_recount_loaded'] );
		unlink( $file );
	}
}

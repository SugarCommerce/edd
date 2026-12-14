<?php
/**
 * The recount tools' callback processor.
 *
 * @package ArrayPress\EDD\Register
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register\Tests;

use ArrayPress\EDD\Register\RecountTools;
use EDD_Batch_Callback_Processor;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

require_once __DIR__ . '/Doubles/BatchExport.php';
require_once dirname( __DIR__ ) . '/src/CallbackProcessor.php';

/**
 * Class CallbackProcessorTest
 */
final class CallbackProcessorTest extends TestCase {

	/**
	 * How many times the tool's callback ran.
	 *
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * Register one callback tool and post its key.
	 */
	protected function setUp(): void {
		parent::setUp();
		edd_registrars_reset();

		( new ReflectionClass( RecountTools::class ) )
			->getProperty( 'callback_tools' )
			->setValue( null, [] );

		$this->calls = 0;

		( new RecountTools() )->register(
			[
				'fix-things' => [
					'callback'       => function (): array {
						++$this->calls;

						return [ 1 ];
					},
					'count_callback' => static fn(): int => 1,
				],
			]
		);

		$_REQUEST['tool_key'] = 'fix-things';
	}

	/**
	 * Clear the posted key and the capabilities.
	 */
	protected function tearDown(): void {
		unset( $_REQUEST['tool_key'], $GLOBALS['edd_rc_test_caps'] );

		parent::tearDown();
	}

	/**
	 * Someone without the export capability is stopped before anything runs.
	 */
	public function test_a_user_without_the_capability_is_refused(): void {
		$GLOBALS['edd_rc_test_caps'] = [ 'read' ];

		try {
			( new EDD_Batch_Callback_Processor( 1 ) )->process_step();
			$this->fail( 'The step ran without the capability.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}

		$this->assertSame( 0, $this->calls, 'The callback must not run.' );
	}

	/**
	 * Someone with export_shop_reports runs the step.
	 */
	public function test_a_user_with_the_capability_runs_the_step(): void {
		$GLOBALS['edd_rc_test_caps'] = [ 'export_shop_reports' ];

		$this->assertTrue( ( new EDD_Batch_Callback_Processor( 1 ) )->process_step() );
		$this->assertSame( 1, $this->calls );
	}
}

<?php
/**
 * Titles in EDD's header bar.
 *
 * @package ArrayPress\EDD\Register
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register\Tests;

use ArrayPress\EDD\Register\PageTitles;
use PHPUnit\Framework\TestCase;

/**
 * Class PageTitlesTest
 */
final class PageTitlesTest extends TestCase {

	/**
	 * Start with nothing hooked and no titles.
	 */
	protected function setUp(): void {
		parent::setUp();
		edd_registrars_reset();
		PageTitles::reset();
	}

	public function test_a_registered_page_is_named_and_others_keep_edds_title(): void {
		PageTitles::register( [ 'edd-fee-rules' => 'Fee Rules' ] );
		PageTitles::register(
			[
				'edd-fee-rules-test' => 'Test a Cart',
				'edd-fee-rules'      => 'Fee Rules, renamed',
			]
		);

		$hooked = edd_registrars_hooked( 'edd_settings_page_title' );

		$this->assertCount( 1, $hooked, 'One filter, however many registrations.' );
		$this->assertSame( 2, $hooked[0]['args'] );

		$filter = $hooked[0]['callback'];

		$this->assertSame( 'Fee Rules, renamed', $filter( 'Fee-rules', 'edd-fee-rules' ) );
		$this->assertSame( 'Test a Cart', $filter( 'Fee-rules-test', 'edd-fee-rules-test' ) );
		$this->assertSame( 'Payments', $filter( 'Payments', 'edd-payment-history' ) );
		$this->assertSame( 'Payments', $filter( 'Payments' ) );
	}
}

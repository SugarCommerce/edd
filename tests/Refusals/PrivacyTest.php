<?php
/**
 * The personal data export and erasure.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use SugarCommerce\EDD\Refusals\Log;
use SugarCommerce\EDD\Refusals\Privacy;

final class PrivacyTest extends TestCase {

	/**
	 * What WordPress's exporter or eraser for the log answers, as it calls it.
	 *
	 * @param string $tools `exporters` or `erasers`.
	 * @param string $email The address.
	 *
	 * @return array
	 */
	private function ask( string $tools, string $email ): array {
		$GLOBALS['refusals_hooks'] = [];

		( new Privacy( $this->log ) )->register();

		$registered = apply_filters( 'wp_privacy_personal_data_' . $tools, [] );

		$this->assertCount( 1, $registered );

		return array_values( $registered )[0]['callback']( $email, 1 );
	}

	public function test_an_address_s_refusals_are_exported_with_what_was_kept(): void {
		$GLOBALS['refusals_posts'][12]   = 'Drum Kit';
		$GLOBALS['refusals_cart']        = [
			'total'    => 19.0,
			'currency' => 'USD',
			'contents' => [ [ 'id' => 12, 'options' => [ 'price_id' => 1 ] ] ],
		];
		$this->log->record( 'blocked', '203.0.113.9', [ 'user_agent' => 'curl/8.0' ], [ 'edd_email' => 'buyer@example.test' ] );
		$this->log->record( 'blocked', '203.0.113.9', [], [ 'edd_email' => 'someone@example.test' ] );

		$export = $this->ask( 'exporters', 'buyer@example.test' );
		$pairs  = array_column( $export['data'][0]['data'], 'value', 'name' );

		$this->assertCount( 1, $export['data'] );
		$this->assertTrue( $export['done'] );
		$this->assertSame( 'Blocked', $pairs['Reason'] );
		$this->assertSame( '203.0.113.9', $pairs['Country'] );
		$this->assertSame( 'buyer@example.test', $pairs['Email'] );
		$this->assertSame( 'curl/8.0', $pairs['Browser'] );
		$this->assertSame( '$19.00', $pairs['Cart total'] );
		$this->assertSame( 'Drum Kit (Pro)', $pairs['Products'] );
	}

	public function test_the_subject_is_exported_by_the_name_the_plugin_gives(): void {
		$this->log = new Log( 'test_shop', self::config( [ 'subject' => [ 'label' => 'Country', 'name' => static fn( $entry ): string => 'Germany' ] ] ) );
		self::stored( 'test_refusal', '', 'buyer@example.test' );

		$pairs = array_column( $this->ask( 'exporters', 'buyer@example.test' )['data'][0]['data'], 'value', 'name' );

		$this->assertSame( 'Germany', $pairs['Country'] );
	}

	public function test_erasing_removes_only_that_address_s_entries_and_asks_again_after_a_full_batch(): void {
		for ( $i = 0; $i < Log::BATCH + 1; $i++ ) {
			self::stored( 'test_refusal', '', 'gone@example.test' );
		}

		$kept = self::stored( 'test_refusal', '', 'kept@example.test' );

		$first  = $this->ask( 'erasers', 'gone@example.test' );
		$second = $this->ask( 'erasers', 'gone@example.test' );

		$this->assertTrue( $first['items_removed'] );
		$this->assertFalse( $first['done'] );
		$this->assertTrue( $second['done'] );
		$this->assertSame( [ $kept ], array_keys( $GLOBALS['refusals_logs'] ) );
	}
}

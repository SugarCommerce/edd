<?php
/**
 * Writing, reading, erasing and clearing out entries.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use InvalidArgumentException;
use SugarCommerce\EDD\Refusals\Log;
use SugarCommerce\EDD\Refusals\Refusals;

final class LogTest extends TestCase {

	public function test_a_refusal_is_written_with_the_cart_the_email_and_the_facts(): void {
		$GLOBALS['refusals_user'] = [ 'id' => 7, 'email' => 'account@example.test' ];
		$GLOBALS['refusals_cart'] = [
			'total'    => 24.5,
			'currency' => 'EUR',
			'contents' => [
				[ 'id' => 12, 'options' => [ 'price_id' => 1 ], 'quantity' => 2 ],
				[ 'id' => 0 ],
			],
		];

		$id = $this->log->record( 'blocked', 'DE', [ 'rule' => 'DE' ], [ 'edd_email' => ' Buyer@Example.test ' ] );

		$row = $GLOBALS['refusals_logs'][ $id ];

		$this->assertSame( 'test_refusal', $row['type'] );
		$this->assertNull( $row['object_type'] );
		$this->assertSame( 'DE', $row['title'] );
		$this->assertSame( 'buyer@example.test', $row['content'] );
		$this->assertSame( 7, $row['user_id'] );
		$this->assertSame( 'blocked', $row['meta'][ Log::REASON ] );
		$this->assertSame( 24.5, $row['meta'][ Log::FACTS ]['total'] );
		$this->assertSame( 'EUR', $row['meta'][ Log::FACTS ]['currency'] );
		$this->assertSame( 'DE', $row['meta'][ Log::FACTS ]['rule'] );
		$this->assertSame( [ [ 'id' => 12, 'price_id' => 1, 'quantity' => 2 ] ], $row['meta'][ Log::FACTS ]['products'] );
	}

	public function test_the_signed_in_account_s_email_when_none_was_typed(): void {
		$GLOBALS['refusals_user'] = [ 'id' => 3, 'email' => 'Account@Example.test' ];

		$id = $this->log->record( 'blocked', 'FR' );

		$this->assertSame( 'account@example.test', $GLOBALS['refusals_logs'][ $id ]['content'] );
	}

	public function test_no_email_is_kept_as_none_rather_than_junk(): void {
		$id = $this->log->record( 'blocked', 'FR', [], [ 'edd_email' => 'not an address' ] );

		$this->assertSame( '', $GLOBALS['refusals_logs'][ $id ]['content'] );
	}

	public function test_a_filter_can_stop_an_entry_being_written(): void {
		add_filter( 'test_shop_record_refusal', static fn(): bool => false );

		$this->assertSame( 0, $this->log->record( 'blocked', 'FR' ) );
		$this->assertSame( [], $GLOBALS['refusals_logs'] );
	}

	public function test_reading_is_held_to_the_log_s_own_type(): void {
		$mine  = self::stored();
		$other = self::stored( 'gateway_error' );

		$ids = array_map( static fn( $entry ): int => $entry->id, $this->log->entries( [ 'type' => 'gateway_error' ] ) );

		$this->assertSame( [ $mine ], $ids );
		$this->assertNull( $this->log->entry( $other ) );
		$this->assertSame( 1, $this->log->count() );
		$this->assertFalse( $this->log->delete( $other ) );
		$this->assertArrayHasKey( $other, $GLOBALS['refusals_logs'] );
	}

	public function test_an_entry_reads_its_reason_and_facts(): void {
		$id    = self::stored( 'test_refusal', '', 'a@example.test', 'not_allowed' );
		$entry = $this->log->entry( $id );

		$this->assertSame( 'not_allowed', $entry->reason );
		$this->assertSame( 'Not allowed', $this->log->reason_label( $entry->reason ) );
		$this->assertSame( 'a@example.test', $entry->email );
		$this->assertSame( 10.0, $entry->total() );
	}

	public function test_a_page_of_entries_primes_the_products_in_one_go(): void {
		$GLOBALS['refusals_cart']['contents'] = [ [ 'id' => 5 ], [ 'id' => 6 ] ];
		$this->log->record( 'blocked', 'DE' );
		$GLOBALS['refusals_cart']['contents'] = [ [ 'id' => 6 ], [ 'id' => 9 ] ];
		$this->log->record( 'blocked', 'FR' );

		$this->log->entries();

		$this->assertCount( 1, $GLOBALS['refusals_primed'] );
		$this->assertEqualsCanonicalizing( [ 5, 6, 9 ], $GLOBALS['refusals_primed'][0] );
	}

	public function test_an_address_s_entries_are_found_and_erased_a_batch_at_a_time(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			self::stored( 'test_refusal', '', 'gone@example.test' );
		}

		$kept  = self::stored( 'test_refusal', '', 'kept@example.test' );
		$other = self::stored( 'gateway_error', '', 'gone@example.test' );

		$this->assertCount( 2, $this->log->for_email( 'GONE@example.test', 1, 2 ) );
		$this->assertCount( 1, $this->log->for_email( 'gone@example.test', 2, 2 ) );
		$this->assertSame( 2, $this->log->erase( 'gone@example.test', 2 ) );
		$this->assertSame( 1, $this->log->erase( 'gone@example.test', 2 ) );
		$this->assertSame( 0, $this->log->erase( 'gone@example.test', 2 ) );
		$this->assertSame( 0, $this->log->erase( '' ) );
		$this->assertArrayHasKey( $kept, $GLOBALS['refusals_logs'] );
		$this->assertArrayHasKey( $other, $GLOBALS['refusals_logs'] );
	}

	public function test_the_clear_out_removes_only_old_entries_of_its_own_type_a_batch_at_a_time(): void {
		$old = gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS );

		$olds = [];
		for ( $i = 0; $i < 3; $i++ ) {
			$olds[] = self::stored( 'test_refusal', $old );
		}

		$recent = self::stored();
		$theirs = self::stored( 'gateway_error', $old );

		$this->assertSame( 2, $this->log->sweep( gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), 2 ) );
		$this->assertSame( 1, $this->log->prune() );
		$this->assertSame( [ $recent, $theirs ], array_keys( $GLOBALS['refusals_logs'] ) );
	}

	public function test_nought_days_keeps_everything(): void {
		$log = new Log( 'test_shop', self::config( [ 'days' => static fn(): int => 0 ] ) );
		self::stored( 'test_refusal', gmdate( 'Y-m-d H:i:s', time() - 900 * DAY_IN_SECONDS ) );

		$this->assertSame( 0, $log->prune() );
		$this->assertCount( 1, $GLOBALS['refusals_logs'] );
	}

	public function test_days_are_the_setting_through_a_filter(): void {
		add_filter( 'test_shop_refusal_log_days', static fn( int $days ): int => $days + 1 );

		$this->assertSame( 91, $this->log->days() );
	}

	public function test_listening_schedules_the_daily_job_from_the_admin_and_names_the_type_for_edd(): void {
		Refusals::register( 'test_shop', self::config() );

		do_action( 'admin_init' );

		$this->assertNotFalse( wp_next_scheduled( 'test_shop_prune_refusals' ) );

		$types = apply_filters( 'edd_registered_log_types', [] );

		$this->assertSame( 'Refused by test', $types['test_refusal']['label'] );
		$this->assertSame( [ 'type' => 'test_refusal' ], $types['test_refusal']['query_args'] );
		$this->assertFalse( $types['test_refusal']['prunable'] );
		$this->assertArrayHasKey( 'wp_privacy_personal_data_exporters', $GLOBALS['refusals_hooks'] );
		$this->assertSame( Refusals::get( 'test_shop' ), Refusals::register( 'test_shop', [] ) );
	}

	public function test_a_type_edd_cannot_hold_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		new Log( 'test_shop', self::config( [ 'type' => 'a_type_far_longer_than_twenty' ] ) );
	}
}

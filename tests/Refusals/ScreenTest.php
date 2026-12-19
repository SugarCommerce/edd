<?php
/**
 * The list's query, and what it registers.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use SugarCommerce\EDD\Refusals\Log;
use SugarCommerce\EDD\Refusals\Screen;

final class ScreenTest extends TestCase {

	public function test_only_a_known_reason_narrows_the_list(): void {
		$query = Screen::query( $this->log, [ 'reason' => 'blocked' ] );

		$this->assertSame( [ [ 'key' => Log::REASON, 'value' => 'blocked' ] ], $query['meta_query'] );
		$this->assertArrayNotHasKey( 'meta_query', Screen::query( $this->log, [ 'reason' => 'made_up' ] ) );
	}

	public function test_only_a_listed_period_narrows_the_list(): void {
		$query = Screen::query( $this->log, [ 'period' => '7' ] );

		$this->assertSame( 'date_created', $query['date_created_query'][0]['column'] );
		$this->assertEqualsWithDelta( time() - 7 * DAY_IN_SECONDS, strtotime( $query['date_created_query'][0]['after'] . ' UTC' ), 5 );
		$this->assertArrayNotHasKey( 'date_created_query', Screen::query( $this->log, [ 'period' => '5' ] ) );
	}

	public function test_paging_is_capped_and_newest_comes_first(): void {
		$query = Screen::query( $this->log, [ 'number' => 100000, 'offset' => -3, 'orderby' => 'title', 'search' => ' DE ' ] );

		$this->assertSame( 999, $query['number'] );
		$this->assertSame( 0, $query['offset'] );
		$this->assertSame( 'id', $query['orderby'] );
		$this->assertSame( 'DESC', $query['order'] );
		$this->assertSame( 'DE', $query['search'] );
	}

	public function test_the_list_finds_rows_through_the_log(): void {
		self::stored( 'test_refusal', '', 'one@example.test', 'blocked' );
		self::stored( 'test_refusal', '', 'two@example.test', 'not_allowed' );
		self::stored( 'gateway_error' );

		$table = ( new Screen( $this->log ) )->table();
		$get   = $table['callbacks']['get_items'];

		$this->assertCount( 2, $get( [ 'number' => 30 ] ) );
		$this->assertSame( 1, $get( [ 'reason' => 'not_allowed', 'count' => true ] ) );
		$this->assertSame( 'two@example.test', $get( [ 'search' => 'two@' ] )[0]->email );
		$this->assertSame( 2, $table['callbacks']['get_counts']()['total'] );
		$this->assertSame( [ 'blocked' => 'Blocked', 'not_allowed' => 'Not allowed' ], $table['filters']['reason']['options'] );
		$this->assertSame( 'edit.php?post_type=download', $table['parent_slug'] );
		$this->assertSame( 'test-shop-refusals', $table['menu_slug'] );
	}

	public function test_edd_s_header_is_titled_on_the_list_s_page_only(): void {
		$log    = new Log( 'test_shop', self::config( [ 'screen' => [ 'page_title' => 'Checkouts Refused by Test' ] ] ) );
		$screen = new Screen( $log );

		$this->assertSame( 'Checkouts Refused by Test', $screen->title( 'Test-shop-refusals', 'test-shop-refusals' ) );
		$this->assertSame( 'Orders', $screen->title( 'Orders', 'edd-payment-history' ) );
	}

	public function test_the_list_s_address(): void {
		$this->assertSame(
			'https://example.test/wp-admin/edit.php?post_type=download&page=test-shop-refusals&reason=blocked',
			Screen::url( $this->log, [ 'reason' => 'blocked' ] )
		);
	}
}

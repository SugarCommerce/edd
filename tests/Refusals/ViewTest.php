<?php
/**
 * The view on EDD's Tools > Logs: who sees it, what its filters ask, and
 * its row actions.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use ReflectionMethod;
use RefusalsDied;
use SugarCommerce\EDD\Refusals\Log;
use SugarCommerce\EDD\Refusals\LogTable;
use SugarCommerce\EDD\Refusals\Refusals;
use SugarCommerce\EDD\Refusals\View;
use SugarCommerce\ListTables\ActionNotice;
use SugarCommerce\ListTables\Outcome;

final class ViewTest extends TestCase {

	/**
	 * What EDD's shop accountant can do: see reports, not the settings.
	 */
	private const array ACCOUNTANT = [ 'edit_products', 'read_private_products', 'view_shop_reports', 'export_shop_reports', 'edit_shop_payments' ];

	/**
	 * The view under test.
	 *
	 * @var View
	 */
	private View $view;

	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['refusals_handled'] = [];

		$this->log  = new Log( 'test_shop', self::config( [ 'view' => self::view() ] ) );
		$this->view = new View( $this->log );
	}

	/**
	 * A view with two actions: one that asks first, one that always fails.
	 *
	 * @return array
	 */
	private static function view(): array {
		return [
			'label'   => 'Refused Checkouts',
			'actions' => [
				'allow'  => [
					'label'     => 'Allow this country',
					'condition' => static fn( $entry ): bool => 'blocked' === $entry->reason,
					'confirm'   => static fn( $entry ): string => 'Allow ' . $entry->subject . '?',
					'handler'   => static function ( $id ): bool {
						$GLOBALS['refusals_handled'][] = $id;

						return true;
					},
					'messages'  => [ 'one' => 'Buyers from %s can now check out.' ],
				],
				'refuse' => [
					'label'   => 'Never works',
					'handler' => static function ( $id ): bool {
						Outcome::fail( (int) $id, 'The list could not be changed.' );

						return false;
					},
				],
			],
		];
	}

	/**
	 * Ask for a row action as its link would.
	 *
	 * @param string $action The action's key.
	 * @param int    $id     The entry.
	 * @param array  $more   More query arguments.
	 *
	 * @return void
	 */
	private static function asked( string $action, int $id, array $more = [] ): void {
		$_GET = $more + [
			'page'              => 'edd-tools',
			'tab'               => 'logs',
			'view'              => 'test_refusal',
			View::ACTION        => $action,
			View::ENTRY         => (string) $id,
			'_wpnonce'          => wp_create_nonce( 'test_shop_refusal_' . $action . '_' . $id ),
		];
	}

	/**
	 * The notice a redirect's token keeps.
	 *
	 * @param string $url Where perform() sent the browser.
	 *
	 * @return array|null
	 */
	private static function notice_at( string $url ): ?array {
		parse_str( (string) parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $args );

		return isset( $args[ ActionNotice::ARG ] ) ? ActionNotice::take( (string) $args[ ActionNotice::ARG ] ) : null;
	}

	public function test_the_view_is_one_of_edd_s_logs_in_the_admin_only(): void {
		Refusals::register( 'test_shop', self::config( [ 'view' => self::view() ] ) );

		$this->assertArrayNotHasKey( 'edd_log_views', $GLOBALS['refusals_hooks'] );

		Refusals::reset();
		$GLOBALS['refusals_admin'] = true;
		Refusals::register( 'test_shop', self::config( [ 'view' => self::view() ] ) );

		$this->assertSame(
			[
				'gateway_errors' => 'Payment Errors',
				'test_refusal'   => 'Refused Checkouts',
			],
			apply_filters( 'edd_log_views', [ 'gateway_errors' => 'Payment Errors' ] )
		);
		$this->assertArrayHasKey( 'edd_logs_view_test_refusal', $GLOBALS['refusals_hooks'] );
		$this->assertArrayHasKey( 'edd_logs_test_refusal_top', $GLOBALS['refusals_hooks'] );
		$this->assertSame( 'Refused by test', ( new View( new Log( 'test_shop', self::config() ) ) )->add( [] )['test_refusal'], 'The log\'s label without its own.' );
	}

	public function test_a_shop_accountant_cannot_open_the_view_and_its_buyers_emails(): void {
		$GLOBALS['refusals_caps'] = self::ACCOUNTANT;

		ob_start();
		$this->view->render();

		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( [], $GLOBALS['refusals_drawn'] );
		$this->assertSame( [], $this->view->links( $this->log->entry( self::stored() ) ) );

		$GLOBALS['refusals_caps'][] = 'manage_shop_settings';

		ob_start();
		$this->view->render();
		$page = ob_get_clean();

		$this->assertCount( 1, $GLOBALS['refusals_drawn'] );
		$this->assertInstanceOf( LogTable::class, $GLOBALS['refusals_drawn'][0][0] );
		$this->assertSame( 'test_refusal', $GLOBALS['refusals_drawn'][0][1] );
		$this->assertStringContainsString( 'data-sugarcommerce-list-tables=', $page, 'Marked, so the actions ask in the page.' );
	}

	public function test_a_request_for_edd_s_dispatcher_draws_nothing(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];
		$_GET['edd-action']       = 'anything';

		ob_start();
		$this->view->render();

		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( [], $GLOBALS['refusals_drawn'] );
	}

	public function test_an_email_or_an_ip_address_is_searched_for_exactly(): void {
		$this->assertSame( [ 'content' => 'buyer@example.test' ], View::query( $this->log, [ 'search' => ' Buyer@Example.test ' ] ) );
		$this->assertSame( [ 'title' => '203.0.113.9' ], View::query( $this->log, [ 'search' => '203.0.113.9' ] ) );
		$this->assertSame( [ 'title' => '2001:db8::1' ], View::query( $this->log, [ 'search' => '2001:db8::1' ] ) );
		$this->assertSame( [ 'search' => '203.0' ], View::query( $this->log, [ 'search' => '203.0' ] ) );
		$this->assertSame( [], View::query( $this->log, [ 'search' => '  ' ] ) );
	}

	public function test_email_and_ip_searches_really_filter(): void {
		$one = self::stored( 'test_refusal', '', 'one@example.test', 'blocked', '203.0.113.9' );
		$two = self::stored( 'test_refusal', '', 'two@example.test', 'blocked', '198.51.100.4' );
		self::stored( 'gateway_error', '', 'one@example.test', 'blocked', '203.0.113.9' );

		$found = fn( string $search ): array => array_map( static fn( $entry ): int => $entry->id, $this->log->entries( View::query( $this->log, [ 'search' => $search ], 30 ) ) );

		$this->assertSame( [ $one ], $found( 'one@example.test' ) );
		$this->assertSame( [ $two ], $found( '198.51.100.4' ) );
		$this->assertSame( [], $found( 'nobody@example.test' ) );
		$this->assertSame( [], $found( '192.0.2.1' ) );
		$this->assertSame( [ $two, $one ], $found( 'example.test' ), 'Anything else is a search, newest first.' );
	}

	public function test_the_table_asks_with_the_view_s_query_not_edd_s(): void {
		$one = self::stored( 'test_refusal', '', 'one@example.test', 'blocked', '203.0.113.9' );
		self::stored( 'test_refusal', '', 'two@example.test', 'blocked', '198.51.100.4' );

		$_REQUEST = [
			's'          => 'one@example.test',
			'reason'     => 'blocked',
			'start-date' => gmdate( 'Y-m-d' ),
			'paged'      => '1',
		];

		$table = new LogTable( $this->log, $this->view );
		$args  = ( new ReflectionMethod( $table, 'get_query_args' ) )->invoke( $table );
		$count = ( new ReflectionMethod( $table, 'get_query_args' ) )->invoke( $table, false );

		$this->assertArrayNotHasKey( 'customer_id', $args );
		$this->assertSame( 'one@example.test', $args['content'] );
		$this->assertSame( 'blocked', $args['meta_query'][0]['value'] );
		$this->assertSame( 30, $args['number'] );
		$this->assertArrayNotHasKey( 'number', $count );
		$this->assertSame( [ $one ], array_map( static fn( $entry ): int => $entry->id, $table->get_logs( $args ) ) );
		$this->assertSame( 1, $table->get_total( $count ) );
	}

	public function test_only_a_known_reason_narrows_the_list(): void {
		$this->assertSame( [ [ 'key' => Log::REASON, 'value' => 'blocked' ] ], View::query( $this->log, [ 'reason' => 'blocked' ] )['meta_query'] );
		$this->assertArrayNotHasKey( 'meta_query', View::query( $this->log, [ 'reason' => 'made_up' ] ) );
	}

	public function test_edd_s_from_and_to_are_whole_days_in_the_store_s_time_zone(): void {
		$GLOBALS['refusals_zone'] = 'Europe/Berlin';

		$clauses = View::query( $this->log, [ 'start' => '2026-01-10', 'end' => '2026-01-12' ] )['date_created_query'];

		$this->assertSame( '2026-01-09 23:00:00', $clauses[0]['after'] );
		$this->assertTrue( $clauses[0]['inclusive'] );
		$this->assertSame( '2026-01-12 23:00:00', $clauses[1]['before'] );
		$this->assertFalse( $clauses[1]['inclusive'] );
		$this->assertArrayNotHasKey( 'date_created_query', View::query( $this->log, [ 'start' => 'not a day' ] ) );
	}

	public function test_paging_is_capped_and_newest_comes_first(): void {
		$query = View::query( $this->log, [], 100000, 3 );

		$this->assertSame( 999, $query['number'] );
		$this->assertSame( 1998, $query['offset'] );
		$this->assertSame( 'id', $query['orderby'] );
		$this->assertSame( 'DESC', $query['order'] );
	}

	public function test_a_row_is_offered_the_actions_the_plugin_says_with_a_nonce_each(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];

		$blocked = $this->log->entry( self::stored() );
		$other   = $this->log->entry( self::stored( 'test_refusal', '', '', 'not_allowed' ) );
		$links   = $this->view->links( $blocked );

		$this->assertSame( [ 'allow', 'refuse' ], array_keys( $links ) );
		$this->assertStringContainsString( 'refusal_action=allow', $links['allow'] );
		$this->assertStringContainsString( rawurlencode( 'nonce:test_shop_refusal_allow_' . $blocked->id ), $links['allow'] );
		$this->assertStringContainsString( 'data-sugarcommerce-confirm="Allow DE?"', $links['allow'] );
		$this->assertStringNotContainsString( 'data-sugarcommerce-confirm', $links['refuse'] );
		$this->assertSame( [ 'refuse' ], array_keys( $this->view->links( $other ) ) );
	}

	public function test_the_table_draws_the_actions_under_what_was_refused(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];

		$entry   = $this->log->entry( self::stored() );
		$table   = new LogTable( $this->log, $this->view );
		$actions = new ReflectionMethod( $table, 'handle_row_actions' );

		$this->assertSame( '<strong>DE</strong>', $table->column_default( $entry, 'subject' ) );
		$this->assertSame( '$10.00', $table->column_default( $entry, 'total' ) );
		$this->assertStringContainsString( 'Allow this country', $actions->invoke( $table, $entry, 'subject', 'subject' ) );
		$this->assertSame( '', $actions->invoke( $table, $entry, 'email', 'subject' ) );
	}

	public function test_a_row_action_needs_its_nonce(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];
		$id                       = self::stored();

		self::asked( 'allow', $id, [ '_wpnonce' => wp_create_nonce( 'test_shop_refusal_allow_' . ( $id + 1 ) ) ] );

		try {
			$this->view->perform();
			$this->fail( 'A request without its own nonce was carried out.' );
		} catch ( RefusalsDied $died ) {
			$this->assertSame( 'Security check failed.', $died->getMessage() );
		}

		$this->assertSame( [], $GLOBALS['refusals_handled'] );
	}

	public function test_a_shop_accountant_cannot_use_a_row_action(): void {
		$GLOBALS['refusals_caps'] = self::ACCOUNTANT;
		$id                       = self::stored();

		self::asked( 'allow', $id, [ 'confirmed' => '1' ] );

		try {
			$this->view->perform();
			$this->fail( 'A shop accountant changed the restrictions.' );
		} catch ( RefusalsDied $died ) {
			$this->assertStringContainsString( 'permission', $died->getMessage() );
		}

		$this->assertSame( [], $GLOBALS['refusals_handled'] );
	}

	public function test_a_row_action_that_asks_is_not_done_without_the_answer(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];
		$id                       = self::stored();

		self::asked( 'allow', $id );

		try {
			$this->view->perform();
			$this->fail( 'The question was not asked.' );
		} catch ( RefusalsDied $died ) {
			$this->assertStringContainsString( 'Allow DE?', $died->getMessage() );
		}

		$this->assertSame( [], $GLOBALS['refusals_handled'] );
	}

	public function test_an_answered_row_action_is_done_and_said_back_on_the_view(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];
		$this->log                = new Log( 'test_shop', self::config( [ 'view' => self::view(), 'subject' => [ 'name' => static fn(): string => 'Germany' ] ] ) );
		$this->view               = new View( $this->log );
		$id                       = self::stored();

		self::asked( 'allow', $id, [ 'confirmed' => '1' ] );

		$url = $this->view->perform();

		$this->assertSame( [ $id ], $GLOBALS['refusals_handled'] );
		$this->assertStringStartsWith( 'https://example.test/wp-admin/edit.php?post_type=download&page=edd-tools&tab=logs&view=test_refusal', $url );
		$this->assertStringNotContainsString( 'Germany', $url, 'The name stays on the server.' );

		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $args );
		$_GET = $args;

		ob_start();
		$this->view->notice();
		$this->assertStringContainsString( 'Buyers from Germany can now check out.', ob_get_clean() );

		ob_start();
		$this->view->notice();
		$this->assertSame( '', ob_get_clean(), 'Said once.' );
	}

	public function test_a_failed_row_action_says_why(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];
		$id                       = self::stored();

		self::asked( 'refuse', $id );

		$notice = self::notice_at( $this->view->perform() );

		$this->assertSame( 'error', $notice['type'] );
		$this->assertStringContainsString( 'The list could not be changed', $notice['message'] );
	}

	public function test_another_view_s_request_is_left_alone(): void {
		$GLOBALS['refusals_caps'] = [ 'manage_shop_settings' ];

		self::asked( 'allow', self::stored(), [ 'view' => 'gateway_errors' ] );

		$this->view->act();

		$this->assertSame( [], $GLOBALS['refusals_handled'] );
	}
}

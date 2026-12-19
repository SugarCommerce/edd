<?php
/**
 * A log's refused checkouts as a view of EDD's Tools > Logs.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use SugarCommerce\ListTables\ActionNotice;
use SugarCommerce\ListTables\Outcome;
use SugarCommerce\ListTables\Support\Confirm;
use SugarCommerce\ListTables\Support\ScriptConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads > Tools > Logs, beside File Downloads and Payment Errors: the
 * log's entries newest first, narrowed by EDD's own date range, its search
 * box and a reason dropdown. The table is EDD's (LogTable, on
 * EDD_Base_Log_List_Table); this class adds the view to `edd_log_views`,
 * draws it on `edd_logs_view_{type}` and carries out the row actions.
 *
 * Only for those who can manage the shop's settings: the entries hold
 * buyers' emails and IP addresses. The Logs tab itself asks only
 * `view_shop_reports`, which EDD's shop accountant has; EDD 3.7.1 asks
 * `manage_shop_settings` of its own log views (src/Admin/Tools/Logs.php:43-52),
 * and so does this one.
 *
 * The row actions -- "Allow this country", "Block this IP" -- are the
 * plugin's (`view.actions`), since what letting somebody through means is
 * its own rule list. EDD's table has none of its own, so each is a link
 * back to the view carrying `refusal_action`, the entry and a nonce, done
 * on `admin_init` and answered by a notice. One that asks first asks in
 * sugarcommerce/list-tables' dialog, or on a page of its own without
 * scripts. Nothing else changes an entry: it is the record of what was
 * refused, removed only by the clear-out and by a personal data erasure.
 *
 * @since 1.0.0
 */
final class View {

	/**
	 * What it takes to see the view and use its actions.
	 *
	 * @since 1.0.0
	 */
	public const string CAPABILITY = 'manage_shop_settings';

	/**
	 * The query argument a row action's key rides in. Not `edd-action`:
	 * EDD's dispatcher answers that, and its log views refuse a request
	 * carrying it.
	 *
	 * @since 1.0.0
	 */
	public const string ACTION = 'refusal_action';

	/**
	 * The query argument the entry a row action is for rides in.
	 *
	 * @since 1.0.0
	 */
	public const string ENTRY = 'refusal';

	/**
	 * For one log.
	 *
	 * @param Log $log The log.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly Log $log ) {}

	/**
	 * Hook the view into EDD's Logs, and its actions and notice.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		$type = $this->log->type();

		add_filter( 'edd_log_views', [ $this, 'add' ] );
		add_action( 'edd_logs_view_' . $type, [ $this, 'render' ] );
		add_action( 'edd_logs_' . $type . '_top', [ $this, 'notice' ] );
		add_action( 'admin_init', [ $this, 'act' ] );
		add_filter( 'removable_query_args', [ $this, 'removable' ] );
	}

	/**
	 * The view's address.
	 *
	 * @param string               $type The log type: the view's key.
	 * @param array<string, mixed> $args More query arguments.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public static function url( string $type, array $args = [] ): string {
		return edd_get_admin_url(
			[
				'page' => 'edd-tools',
				'tab'  => 'logs',
				'view' => $type,
			] + $args
		);
	}

	/**
	 * Add the view to EDD's: its tab under Logs and its key in the list
	 * EDD checks a requested view against.
	 *
	 * @param array<string, string> $views EDD's log views, label by key.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function add( $views ): array {
		$views = (array) $views;

		$views[ $this->log->type() ] = $this->label();

		return $views;
	}

	/**
	 * Draw the view, for those who may see it.
	 *
	 * EDD's Logs::setup() is not used: it loads an EDD file named after the
	 * view. The rest is what it does.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// As EDD's own views: a request carrying `edd-action` is its dispatcher's.
		// phpcs:ignore WordPress.Security.NonceVerification -- Only whether it is there.
		if ( isset( $_GET['edd-action'] ) || isset( $_POST['edd-action'] ) ) {
			return;
		}

		// What EDD loads for its own views, on this screen only.
		if ( ! class_exists( 'EDD_Base_Log_List_Table', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
			require_once EDD_PLUGIN_DIR . 'includes/admin/reporting/class-base-logs-list-table.php';
		}

		require_once __DIR__ . '/LogTable.php';

		// Marked as this build's, so a row action's question is asked in the page.
		printf( '<div %s>', ScriptConfig::marker() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An attribute marker() escapes.

		\EDD\Admin\Tools\Logs::render_page( new LogTable( $this->log, $this ), $this->log->type() );

		echo '</div>';
	}

	/**
	 * Say what a row action did, once, at the top of the view.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A token for the signed-in user's own notice.
		$token  = isset( $_GET[ ActionNotice::ARG ] ) ? sanitize_key( wp_unslash( (string) $_GET[ ActionNotice::ARG ] ) ) : '';
		$notice = '' !== $token ? ActionNotice::take( $token ) : null;

		if ( null !== $notice ) {
			echo ActionNotice::render( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's notice markup, the message escaped by render().
		}
	}

	/**
	 * Carry out a row action asked of this view, and go back to it.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function act(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Whose request it is; perform() checks the nonce.
		$ours = isset( $_GET[ self::ACTION ], $_GET['page'], $_GET['view'] )
			&& 'edd-tools' === $_GET['page']
			&& $this->log->type() === $_GET['view'];
		// phpcs:enable

		if ( ! $ours ) {
			return;
		}

		wp_safe_redirect( $this->perform() );
		exit;
	}

	/**
	 * Carry out the row action the request asks for: the nonce first, then
	 * the capability, then the question if the action asks one, then the
	 * plugin's handler.
	 *
	 * @return string Where to go next: the view, with a notice's token.
	 * @since 1.0.0
	 */
	public function perform(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read to check the nonce, the first thing done with them.
		$key   = sanitize_key( wp_unslash( (string) ( $_GET[ self::ACTION ] ?? '' ) ) );
		$id    = absint( $_GET[ self::ENTRY ] ?? 0 );
		$nonce = sanitize_text_field( wp_unslash( (string) ( $_GET['_wpnonce'] ?? '' ) ) );
		// phpcs:enable

		if ( ! wp_verify_nonce( $nonce, $this->nonce_action( $key, $id ) ) ) {
			wp_die( esc_html__( 'Security check failed.', 'sugarcommerce' ), '', [ 'response' => 403 ] );
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to change anything from this log.', 'sugarcommerce' ), '', [ 'response' => 403 ] );
		}

		$back   = self::url( $this->log->type() );
		$action = $this->actions()[ $key ] ?? null;

		if ( ! is_array( $action ) || ! is_callable( $action['handler'] ?? null ) ) {
			return $back;
		}

		$entry = $this->log->entry( $id );
		$asks  = null !== $entry ? Confirm::question( $action['confirm'] ?? '', $entry ) : '';

		if ( '' !== $asks && ! Confirm::given() ) {
			Confirm::ask(
				$asks,
				(string) ( $action['label'] ?? $key ),
				$back,
				[
					self::ACTION => $key,
					self::ENTRY  => (string) $id,
					'_wpnonce'   => $nonce,
				]
			);

			return $back;
		}

		Outcome::reset();

		if ( false === call_user_func( $action['handler'], $id ) ) {
			Outcome::fail( $id );
		}

		return add_query_arg(
			ActionNotice::redirect_args(
				$this->notice_config(),
				[
					'action' => $key,
					'kind'   => 'row',
					'ids'    => [ $id ],
					'failed' => Outcome::failed(),
					'names'  => null !== $entry ? [ $id => $this->log->name( $entry ) ] : [],
				],
				$action['messages'] ?? null
			),
			$back
		);
	}

	/**
	 * A row's actions, as links: those the plugin offers on it, for those
	 * who may use them.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return array<string, string> Escaped links by key.
	 * @since 1.0.0
	 */
	public function links( Entry $entry ): array {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return [];
		}

		$links = [];

		foreach ( $this->actions() as $key => $action ) {
			$key     = (string) $key;
			$offered = $action['condition'] ?? null;

			if ( ! is_callable( $action['handler'] ?? null ) || ( is_callable( $offered ) && ! $offered( $entry ) ) ) {
				continue;
			}

			$url = wp_nonce_url(
				self::url(
					$this->log->type(),
					[
						self::ACTION => $key,
						self::ENTRY  => $entry->id,
					]
				),
				$this->nonce_action( $key, $entry->id )
			);

			$links[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( $url ),
				Confirm::attributes( Confirm::question( $action['confirm'] ?? '', $entry ), true, Confirm::danger( $action, $key ) ),
				esc_html( (string) ( $action['label'] ?? $key ) )
			);
		}

		return $links;
	}

	/**
	 * What the view's filters ask of the log, as EDD log query arguments.
	 *
	 * Only what is named here reaches the query. A search for an email
	 * address is the entry's email and one for an IP address the refused
	 * address, exactly: EDD's own logs turn them into a customer and an `ip`
	 * column, neither of which a refusal has, so they would match every row.
	 * Any other search is EDD's, over the subject and the email. The dates
	 * are days in the store's time zone, both included.
	 *
	 * @param Log                  $log      The log.
	 * @param array<string, mixed> $filters  `search`, `reason`, `start` and `end`.
	 * @param int                  $per_page Rows a page; 0 for a count.
	 * @param int                  $page     From 1.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function query( Log $log, array $filters, int $per_page = 0, int $page = 1 ): array {
		$query  = [];
		$search = trim( sanitize_text_field( (string) ( $filters['search'] ?? '' ) ) );

		if ( '' !== $search ) {
			$query += self::search( $search );
		}

		$reason = sanitize_key( (string) ( $filters['reason'] ?? '' ) );

		if ( '' !== $reason && isset( $log->reasons()[ $reason ] ) ) {
			$query['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One key, on a list a store owner opens.
				[
					'key'   => Log::REASON,
					'value' => $reason,
				],
			];
		}

		$dates = self::dates( (string) ( $filters['start'] ?? '' ), (string) ( $filters['end'] ?? '' ) );

		if ( [] !== $dates ) {
			$query['date_created_query'] = $dates;
		}

		if ( $per_page > 0 ) {
			$query['number'] = min( 999, $per_page );
			$query['offset'] = ( max( 1, $page ) - 1 ) * $query['number'];
			// By id: two refusals in one second keep the order they came in.
			$query['orderby'] = 'id';
			$query['order']   = 'DESC';
		}

		return $query;
	}

	/**
	 * Add the notice's token to what WordPress takes out of the address
	 * once the page has loaded.
	 *
	 * @param string[] $args The query arguments.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function removable( $args ): array {
		return array_merge( (array) $args, [ ActionNotice::ARG ] );
	}

	/**
	 * The view's name: `view.label`, or the log's.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function label(): string {
		$view = (array) $this->log->setting( 'view', [] );

		return (string) ( $view['label'] ?? $this->log->label() );
	}

	/**
	 * The plugin's row actions, by key.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private function actions(): array {
		$actions = (array) ( ( (array) $this->log->setting( 'view', [] ) )['actions'] ?? [] );

		return array_filter( $actions, 'is_array' );
	}

	/**
	 * The nonce's action for one row action on one entry.
	 *
	 * @param string $key The action's key.
	 * @param int    $id  The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function nonce_action( string $key, int $id ): string {
		return $this->log->id() . '_refusal_' . $key . '_' . $id;
	}

	/**
	 * What sugarcommerce/list-tables' notices need to name an entry.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private function notice_config(): array {
		$log = $this->log;

		return [
			'item_name' => static fn( $entry ): string => $entry instanceof Entry ? $log->name( $entry ) : '',
			'callbacks' => [
				'get_item' => static fn( $id ): ?Entry => $log->entry( (int) $id ),
			],
			'labels'    => [
				'plural' => __( 'refused checkouts', 'sugarcommerce' ),
			],
		];
	}

	/**
	 * What a search box's words ask of the log.
	 *
	 * @param string $search The words.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private static function search( string $search ): array {
		if ( false !== filter_var( $search, FILTER_VALIDATE_IP ) ) {
			return [ 'title' => $search ];
		}

		if ( is_email( $search ) ) {
			return [ 'content' => strtolower( $search ) ];
		}

		return [ 'search' => $search ];
	}

	/**
	 * EDD's From and To days, as clauses on the date created (UTC).
	 *
	 * @param string $start The first day, in the store's time zone.
	 * @param string $end   The last day, in the store's time zone.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	private static function dates( string $start, string $end ): array {
		$zone    = self::zone();
		$utc     = new DateTimeZone( 'UTC' );
		$clauses = [];
		$from    = self::day( $start, $zone );
		$to      = self::day( $end, $zone );

		if ( null !== $from ) {
			$clauses[] = [
				'column'    => 'date_created',
				'after'     => $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'inclusive' => true,
			];
		}

		if ( null !== $to ) {
			$clauses[] = [
				'column'    => 'date_created',
				'before'    => $to->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'inclusive' => false,
			];
		}

		return $clauses;
	}

	/**
	 * The start of a day, or null for none or nonsense.
	 *
	 * @param string       $date The day.
	 * @param DateTimeZone $zone Its time zone.
	 *
	 * @return DateTimeImmutable|null
	 * @since 1.0.0
	 */
	private static function day( string $date, DateTimeZone $zone ): ?DateTimeImmutable {
		$date = trim( $date );

		if ( '' === $date ) {
			return null;
		}

		try {
			return ( new DateTimeImmutable( $date, $zone ) )->setTime( 0, 0 );
		} catch ( Exception ) {
			return null;
		}
	}

	/**
	 * The store's time zone, as EDD reads it.
	 *
	 * @return DateTimeZone
	 * @since 1.0.0
	 */
	private static function zone(): DateTimeZone {
		try {
			return new DateTimeZone( (string) edd_get_timezone_id() );
		} catch ( Exception ) {
			return new DateTimeZone( 'UTC' );
		}
	}
}

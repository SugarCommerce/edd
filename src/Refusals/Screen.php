<?php
/**
 * The list of a log's refused checkouts.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

use SugarCommerce\ListTables\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * A sugarcommerce/list-tables list under EDD's Downloads menu: newest first,
 * narrowed by reason and by how long ago, searched by what was refused or
 * the email given.
 *
 * The plugin brings the subject's column and the row actions -- "Allow this
 * country", "Block this IP" -- since what letting somebody through means is
 * its own rule list. Nothing here changes an entry: it is the record of
 * what was refused, cleared only by the retention period.
 *
 * One page is four queries however many rows it shows: the count, the rows
 * (with their meta), and the products they name.
 *
 * @since 1.0.0
 */
final class Screen {

	/**
	 * How far back the list can be asked to look, in days.
	 *
	 * @since 1.0.0
	 */
	public const array PERIODS = [ 1, 7, 30, 90 ];

	/**
	 * For one log.
	 *
	 * @param Log $log The log.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly Log $log ) {}

	/**
	 * Register the list with sugarcommerce/list-tables.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		Tables::register( $this->log->id(), $this->table() );

		add_filter( 'edd_settings_page_title', [ $this, 'title' ], 10, 2 );
	}

	/**
	 * The title in EDD's admin header on the list's page.
	 *
	 * EDD heads every page under Downloads with its own bar, titled from
	 * the page's slug unless told otherwise -- "Country-refusals".
	 *
	 * @param string $title The title EDD worked out.
	 * @param string $page  The page's slug.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function title( $title, $page = '' ): string {
		if ( self::slug( $this->log ) !== (string) $page ) {
			return (string) $title;
		}

		$screen = (array) $this->log->setting( 'screen', [] );

		return (string) ( $screen['page_title'] ?? $this->log->label() );
	}

	/**
	 * The list's address.
	 *
	 * @param Log                  $log  The log.
	 * @param array<string, mixed> $args Filters to narrow it by.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public static function url( Log $log, array $args = [] ): string {
		$screen = (array) $log->setting( 'screen', [] );
		$parent = (string) ( $screen['parent'] ?? 'edit.php?post_type=download' );

		return add_query_arg( array_merge( [ 'page' => self::slug( $log ) ], $args ), admin_url( $parent ) );
	}

	/**
	 * The list's page slug.
	 *
	 * @param Log $log The log.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function slug( Log $log ): string {
		$screen = (array) $log->setting( 'screen', [] );

		return sanitize_key( (string) ( $screen['slug'] ?? str_replace( '_', '-', $log->id() ) . '-refusals' ) );
	}

	/**
	 * The list, as sugarcommerce/list-tables takes it.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function table(): array {
		$log     = $this->log;
		$screen  = (array) $log->setting( 'screen', [] );
		$subject = (array) $log->setting( 'subject', [] );
		$name    = $subject['name'] ?? null;

		return [
			'parent_slug'    => (string) ( $screen['parent'] ?? 'edit.php?post_type=download' ),
			'page_title'     => (string) ( $screen['page_title'] ?? $log->label() ),
			'menu_title'     => (string) ( $screen['menu_title'] ?? $log->label() ),
			'menu_slug'      => self::slug( $log ),
			'position'       => $screen['position'] ?? null,
			'capability'     => (string) ( $screen['capability'] ?? 'view_shop_reports' ),
			'labels'         => [
				'singular'  => __( 'refused checkout', 'sugarcommerce' ),
				'plural'    => __( 'refused checkouts', 'sugarcommerce' ),
				'title'     => (string) ( $screen['page_title'] ?? $log->label() ),
				'search'    => __( 'Search', 'sugarcommerce' ),
				'not_found' => __( 'Nothing matches. Try another reason or period.', 'sugarcommerce' ),
			],
			'callbacks'      => $this->callbacks(),
			'searchable'     => true,
			'per_page'       => 30,
			'filters'        => $this->filters(),
			'sortable'       => [
				'date_created' => [ 'date_created', true ],
			],
			'primary_column' => 'subject',
			'item_name'      => static fn( $entry ): string => $entry instanceof Entry
				? ( is_callable( $name ) ? (string) $name( $entry ) : $entry->subject )
				: '',
			'row_actions'    => (array) ( $screen['row_actions'] ?? [] ),
			'bulk_actions'   => [],
			'empty_state'    => [
				'icon'        => 'heroicons-outline:shield-check',
				'heading'     => (string) ( $screen['empty_heading'] ?? __( 'No refused checkouts', 'sugarcommerce' ) ),
				'description' => (string) ( $screen['empty_description'] ?? __( 'Checkouts your restrictions refuse appear here, newest first.', 'sugarcommerce' ) ),
			],
			'columns'        => $this->columns(),
		];
	}

	/**
	 * The columns: what was refused first, then why, who, the cart and when.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private function columns(): array {
		$log     = $this->log;
		$subject = (array) $log->setting( 'subject', [] );
		$cell    = $subject['cell'] ?? null;

		return [
			'subject'      => [
				'label'    => (string) ( $subject['label'] ?? __( 'Refused', 'sugarcommerce' ) ),
				'callback' => static fn( $entry ): string => $entry instanceof Entry
					? ( is_callable( $cell ) ? (string) $cell( $entry ) : '<strong>' . esc_html( $entry->subject ) . '</strong>' )
					: '',
				'width'    => '22%',
			],
			'reason'       => [
				'label'    => __( 'Reason', 'sugarcommerce' ),
				'callback' => static fn( $entry ): string => $entry instanceof Entry ? Cells::reason( $log, $entry ) : '',
			],
			'email'        => [
				'label'    => __( 'Email', 'sugarcommerce' ),
				'callback' => static fn( $entry ): string => $entry instanceof Entry ? Cells::email( $entry ) : '',
			],
			'total'        => [
				'label'    => __( 'Cart total', 'sugarcommerce' ),
				'callback' => static fn( $entry ): string => $entry instanceof Entry ? esc_html( Cart::total( $entry ) ) : '',
				'width'    => '9%',
			],
			'products'     => [
				'label'      => __( 'Products', 'sugarcommerce' ),
				'callback'   => static fn( $entry ): string => $entry instanceof Entry ? Cells::products( $entry ) : '',
				'hide_below' => 1280,
			],
			'date_created' => [
				'label' => __( 'Date', 'sugarcommerce' ),
				'width' => '13%',
			],
		];
	}

	/**
	 * The dropdowns above the list.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private function filters(): array {
		return [
			'reason' => [
				'label'   => __( 'All reasons', 'sugarcommerce' ),
				'options' => $this->log->reasons(),
			],
			'period' => [
				'label'   => __( 'All dates', 'sugarcommerce' ),
				'options' => self::periods(),
			],
		];
	}

	/**
	 * The periods, by their days.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function periods(): array {
		return [
			'1'  => __( 'Last 24 hours', 'sugarcommerce' ),
			'7'  => __( 'Last 7 days', 'sugarcommerce' ),
			'30' => __( 'Last 30 days', 'sugarcommerce' ),
			'90' => __( 'Last 90 days', 'sugarcommerce' ),
		];
	}

	/**
	 * Rows, counts and one row, from the log.
	 *
	 * @return array<string, callable>
	 * @since 1.0.0
	 */
	private function callbacks(): array {
		$log = $this->log;

		return [
			'get_item'   => static fn( $id ) => $log->entry( (int) $id ),
			'get_items'  => static function ( array $args = [] ) use ( $log ) {
				$query = self::query( $log, $args );

				return ! empty( $args['count'] ) ? $log->count( $query ) : $log->entries( $query );
			},
			'get_total'  => static fn( array $args = [] ): int => $log->count( self::query( $log, $args ) ),
			'get_counts' => static function ( array $narrowed = [] ) use ( $log ): array {
				$all = $log->count( self::query( $log, $narrowed ) );

				return [
					'total' => $all,
					'all'   => $all,
				];
			},
		];
	}

	/**
	 * What the list asked for, as EDD log query arguments.
	 *
	 * Only what is named here reaches the query: the page, the order by
	 * date, the search, a reason the log has and a period on the list.
	 *
	 * @param Log                  $log  The log.
	 * @param array<string, mixed> $args The table library's: paging, sort, search and each filter.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function query( Log $log, array $args ): array {
		$query = [
			'number'  => min( 999, max( 1, (int) ( $args['number'] ?? 30 ) ) ),
			'offset'  => max( 0, (int) ( $args['offset'] ?? 0 ) ),
			// By id: two refusals in one second keep the order they came in.
			'orderby' => 'id',
			'order'   => 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC',
		];

		$search = trim( (string) ( $args['search'] ?? '' ) );

		if ( '' !== $search ) {
			$query['search'] = sanitize_text_field( $search );
		}

		$reason = sanitize_key( (string) ( $args['reason'] ?? '' ) );

		if ( '' !== $reason && isset( $log->reasons()[ $reason ] ) ) {
			$query['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One key, on the list a store owner opens.
				[
					'key'   => Log::REASON,
					'value' => $reason,
				],
			];
		}

		$days = absint( $args['period'] ?? 0 );

		if ( in_array( $days, self::PERIODS, true ) ) {
			$query['date_created_query'] = [
				[
					'column'    => 'date_created',
					'after'     => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
					'inclusive' => true,
				],
			];
		}

		return $query;
	}
}

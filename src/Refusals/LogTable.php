<?php
/**
 * The table on a log's view of EDD's Tools > Logs.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

defined( 'ABSPATH' ) || exit;

/**
 * EDD's logs table, on the pattern of its payment errors
 * (includes/admin/reporting/class-gateway-error-logs-list-table.php): EDD's
 * date range, search box, paging and look, with this log's columns, query
 * and row actions.
 *
 * Loaded only by View::render(), after EDD's base class, which EDD itself
 * loads on its Logs screen alone.
 *
 * @since 1.0.0
 */
final class LogTable extends \EDD_Base_Log_List_Table {

	/**
	 * For one log's view.
	 *
	 * @param Log  $log  The log.
	 * @param View $view Its view: the row actions.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly Log $log, private readonly View $view ) {
		$this->log_type = $log->type();

		parent::__construct();

		// Beside the search box. The table is made on this view alone.
		add_action( 'edd_logs_advanced_filters_row', [ $this, 'reason_filter' ] );
	}

	/**
	 * The columns: what was refused first, then why, who, the cart and when.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function get_columns() {
		$subject = (array) $this->log->setting( 'subject', [] );

		return [
			'subject'  => (string) ( $subject['label'] ?? __( 'Refused', 'sugarcommerce' ) ),
			'reason'   => __( 'Reason', 'sugarcommerce' ),
			'email'    => __( 'Email', 'sugarcommerce' ),
			'total'    => __( 'Cart total', 'sugarcommerce' ),
			'products' => __( 'Products', 'sugarcommerce' ),
			'date'     => __( 'Date', 'sugarcommerce' ),
		];
	}

	/**
	 * The column the row actions sit under.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	protected function get_primary_column_name() {
		return 'subject';
	}

	/**
	 * A page of entries.
	 *
	 * @param array<string, mixed> $log_query From get_query_args().
	 *
	 * @return Entry[]
	 * @since 1.0.0
	 */
	public function get_logs( $log_query = [] ) {
		return $this->log->entries( (array) $log_query );
	}

	/**
	 * How many entries match.
	 *
	 * @param array<string, mixed> $log_query From get_query_args().
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_total( $log_query = [] ) {
		return $this->log->count( (array) $log_query );
	}

	/**
	 * The request's filters, as View::query() reads them.
	 *
	 * In place of EDD's, which turn an email into a customer and an IP
	 * address into an `ip` column (EDD_Base_Log_List_Table::get_query_args()).
	 *
	 * @param bool $paginate Whether to ask for one page.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	protected function get_query_args( $paginate = true ) {
		return View::query( $this->log, $this->filters(), $paginate ? (int) $this->per_page : 0, $this->get_paged() );
	}

	/**
	 * A cell, from the entry alone.
	 *
	 * @param Entry  $item        The entry.
	 * @param string $column_name The column.
	 *
	 * @return string Escaped.
	 * @since 1.0.0
	 */
	public function column_default( $item, $column_name ) {
		if ( ! $item instanceof Entry ) {
			return '';
		}

		return match ( $column_name ) {
			'subject'  => Cells::subject( $this->log, $item ),
			'reason'   => Cells::reason( $this->log, $item ),
			'email'    => Cells::email( $item ),
			'total'    => Cells::total( $item ),
			'products' => Cells::products( $item ),
			default    => '',
		};
	}

	/**
	 * When, as EDD shows a log's date.
	 *
	 * @param Entry $item The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function column_date( $item ) {
		return $item instanceof Entry ? parent::column_date( [ 'date' => $item->date_created ] ) : '&mdash;';
	}

	/**
	 * The plugin's row actions, under what was refused.
	 *
	 * @param Entry  $item        The entry.
	 * @param string $column_name The column.
	 * @param string $primary     The primary column.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		$links = $column_name === $primary && $item instanceof Entry ? $this->view->links( $item ) : [];

		return [] !== $links ? $this->row_actions( $links ) : parent::handle_row_actions( $item, $column_name, $primary );
	}

	/**
	 * What an empty list says.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function no_items() {
		$filtered = [] !== View::query( $this->log, $this->filters() );
		$view     = (array) $this->log->setting( 'view', [] );

		echo esc_html(
			$filtered
				? __( 'Nothing matches. Try another reason, date or search.', 'sugarcommerce' )
				: (string) ( $view['empty'] ?? __( 'No refused checkouts yet.', 'sugarcommerce' ) )
		);
	}

	/**
	 * The reason dropdown.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function reason_filter(): void {
		$reasons = $this->log->reasons();

		if ( [] === $reasons ) {
			return;
		}

		$current = sanitize_key( $this->reason() );

		printf(
			'<span id="edd-refusal-reason-filter"><label for="edd-refusal-reason" class="screen-reader-text">%1$s</label><select id="edd-refusal-reason" name="reason"><option value="">%2$s</option>',
			esc_html__( 'Reason', 'sugarcommerce' ),
			esc_html__( 'All reasons', 'sugarcommerce' )
		);

		foreach ( $reasons as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $key ), selected( (string) $key, $current, false ), esc_html( $label ) );
		}

		echo '</select></span>';
	}

	/**
	 * The reason asked for, if any.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function reason(): string {
		$reason = $this->get_request_var( 'reason', '' );

		return is_string( $reason ) ? wp_unslash( $reason ) : '';
	}

	/**
	 * The request's filters, without paging.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private function filters(): array {
		return [
			'search' => wp_unslash( $this->get_search() ),
			'reason' => $this->reason(),
			'start'  => $this->get_filtered_start_date(),
			'end'    => $this->get_filtered_end_date(),
		];
	}
}

<?php
/**
 * EDD's logs table and Logs screen, as much of them as the view uses.
 *
 * The base table reads the request as EDD's does (from $_REQUEST, unslashed
 * by nobody) and keeps EDD's own get_query_args(), customer and all, so a
 * test shows the view's table does not use it. render_page() only notes
 * what it was asked to draw.
 *
 * @package SugarCommerce\EDD\Refusals
 */

// phpcs:disable

namespace {

	class EDD_Base_Log_List_Table {

		protected $log_type = 'logs';

		public $per_page = 30;

		public function __construct() {}

		public function get_request_var( $var = '', $default = false ) {
			return $_REQUEST[ $var ] ?? $default;
		}

		protected function get_search() {
			return urldecode( trim( (string) $this->get_request_var( 's', '' ) ) );
		}

		protected function get_paged() {
			return absint( $this->get_request_var( 'paged', 1 ) );
		}

		public function get_filtered_start_date() {
			return sanitize_text_field( $this->get_request_var( 'start-date', null ) );
		}

		public function get_filtered_end_date() {
			return sanitize_text_field( $this->get_request_var( 'end-date', null ) );
		}

		protected function get_query_args( $paginate = true ) {
			// EDD's turns an email into a customer and an IP into `ip`.
			return [ 'customer_id' => 1 ];
		}

		public function column_date( $item ) {
			return (string) $item['date'];
		}

		protected function handle_row_actions( $item, $column_name, $primary ) {
			return $column_name === $primary ? '<button type="button" class="toggle-row"></button>' : '';
		}

		protected function row_actions( $actions, $always_visible = false ) {
			return '<div class="row-actions">' . implode( ' | ', $actions ) . '</div>';
		}
	}
}

namespace EDD\Admin\Tools {

	class Logs {

		public static function render_page( $logs_table, string $tag = '' ): void {
			$GLOBALS['refusals_drawn'][] = [ $logs_table, $tag ];
		}
	}
}

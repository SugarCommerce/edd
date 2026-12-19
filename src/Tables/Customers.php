<?php
/**
 * Customers Class
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tables;

use Exception;
use SugarCommerce\EDD\Abstracts\Columns;

/**
 * Custom columns on EDD's Customers list.
 *
 *     Customers::register( [
 *         'keys' => [
 *             'label'            => __( 'Keys', 'my-plugin' ),
 *             'position'         => 'after:spent',
 *             'display_callback' => [ Columns::class, 'keys' ],
 *         ],
 *     ] );
 *
 * EDD's own columns are name, email, order_count, spent and date_created. A
 * display_callback is given the customer id, or the meta value and the
 * customer id when the column names a meta_key (read with
 * edd_get_customer_meta()).
 *
 * The columns go on the Customers list only. EDD's Emails and Physical
 * addresses lists, on the same page, read their headers through the same
 * filter, but their rows are email addresses and addresses, not customers.
 *
 * EDD's customers list cannot sort by a column it does not know, so
 * `sortable` has no effect here.
 */
class Customers extends Columns {

	/**
	 * Object type for customers.
	 *
	 * @var string
	 */
	protected const string OBJECT_TYPE = 'edd_customer';

	/**
	 * The start of the filter EDD draws each cell of a column through.
	 *
	 * @var string
	 */
	private const string CELL_FILTER = 'edd_customers_column_';

	/**
	 * The columns whose cell filter is attached.
	 *
	 * @var array<string, true>
	 */
	private static array $cells = [];

	/**
	 * Add columns to the Customers list.
	 *
	 * @param array    $columns Column key => configuration.
	 * @param string[] $remove  Optional. EDD's own column keys to take off.
	 *
	 * @return self|null Null when a column key is not a non-empty string (logged to EDD's debug log).
	 */
	public static function register( array $columns, array $remove = [] ): ?self {
		try {
			return new self( $columns, $remove );
		} catch ( Exception $e ) {
			edd_debug_log( 'Customer columns: ' . $e->getMessage(), true );

			return null;
		}
	}

	/**
	 * Add columns, and attach each one's cell filter.
	 *
	 * EDD draws each column's cells through a filter of the column's own,
	 * so every registration attaches the filters for its columns, not just
	 * the first one.
	 *
	 * @param array $columns Column key => configuration.
	 *
	 * @return void
	 * @throws Exception If a column key is not a non-empty string.
	 */
	#[\Override]
	public function add_columns( array $columns ): void {
		parent::add_columns( $columns );

		foreach ( array_keys( $columns ) as $column_name ) {
			$column_name = (string) $column_name;

			if ( isset( self::$cells[ $column_name ] ) ) {
				continue;
			}

			self::$cells[ $column_name ] = true;

			add_filter(
				self::CELL_FILTER . $column_name,
				fn( $value, $customer_id ) => $this->render_column_content( (string) $value, $column_name, $customer_id ),
				10,
				2
			);
		}
	}

	/**
	 * Draw one cell of a custom column.
	 *
	 * @param string $value       What EDD put in the cell: nothing, for a column of its own.
	 * @param string $column_name The column's key.
	 * @param mixed  $object_id   The customer id.
	 *
	 * @return string
	 */
	#[\Override]
	public function render_column_content( string $value, string $column_name, $object_id ): string {
		$column = $this->get_column_by_name( $column_name );

		if ( ! $column || ! self::is_customers_list() ) {
			return $value;
		}

		return $this->render_custom_column_content( (int) $object_id, $column );
	}

	/**
	 * Add the columns to the headers, on the Customers list only.
	 *
	 * @param array $columns EDD's columns.
	 *
	 * @return array
	 */
	#[\Override]
	public function register_columns( array $columns ): array {
		return self::is_customers_list() ? parent::register_columns( $columns ) : $columns;
	}

	/**
	 * Attach the header filter; each column's cell filter is attached as it is added.
	 *
	 * @return void
	 */
	#[\Override]
	protected function load_hooks(): void {
		add_filter( 'edd_report_customer_columns', [ $this, 'register_columns' ] );
	}

	/**
	 * One meta value for a customer.
	 *
	 * @param int|string $object_id The customer id.
	 * @param string     $meta_key  The key.
	 *
	 * @return mixed
	 */
	#[\Override]
	protected function get_meta( $object_id, string $meta_key ) {
		return edd_get_customer_meta( (int) $object_id, $meta_key, true );
	}

	/**
	 * Whether the screen being drawn is the Customers list.
	 *
	 * @return bool
	 */
	#[\Override]
	protected function is_screen(): bool {
		$screen = get_current_screen();

		return $screen && 'download_page_edd-customers' === $screen->id && self::is_customers_list();
	}

	/**
	 * Whether the list on the customers page is the Customers one.
	 *
	 * EDD picks the list from `page_type`, and shows Customers when it is
	 * missing.
	 *
	 * @return bool
	 */
	private static function is_customers_list(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which list is shown; nothing is saved.
		$list = isset( $_GET['page_type'] ) ? sanitize_key( wp_unslash( $_GET['page_type'] ) ) : 'customers';

		return 'customers' === $list;
	}
}

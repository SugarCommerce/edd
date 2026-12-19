<?php
/**
 * Downloads Class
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
use SugarCommerce\Columns\Tables\Post;

/**
 * Custom columns on EDD's Downloads list.
 *
 *     Downloads::register( [
 *         'sale_price' => [
 *             'label'            => __( 'Sale Price', 'my-plugin' ),
 *             'position'         => 'after:price',
 *             'meta_key'         => '_my_sale_price',
 *             'sortable'         => true,
 *             'numeric'          => true,
 *             'display_callback' => [ Columns::class, 'sale_price' ],
 *         ],
 *     ] );
 *
 * The download post type's list, with two differences. EDD builds the list's
 * headers afresh on `manage_edit-download_columns`, so the columns are added
 * through EDD's own `edd_download_columns` filter instead of core's. And a
 * column with no permission_callback needs `manage_shop_settings`.
 *
 * A display_callback is given the download id, or the meta value and the
 * download id when the column names a meta_key.
 */
class Downloads extends Post {

	/**
	 * What a user needs to see a column that has no permission_callback.
	 *
	 * @var string
	 */
	protected const string CAPABILITY = 'manage_shop_settings';

	/**
	 * Add columns to the Downloads list.
	 *
	 * @param array    $columns Column key => configuration.
	 * @param string[] $remove  Optional. EDD's own column keys to take off: price, sales, earnings and so on.
	 *
	 * @return self|null Null when a column key is not a non-empty string (logged to EDD's debug log).
	 */
	public static function register( array $columns, array $remove = [] ): ?self {
		try {
			return new self( $columns, $remove );
		} catch ( Exception $e ) {
			edd_debug_log( 'Download columns: ' . $e->getMessage(), true );

			return null;
		}
	}

	/**
	 * Register columns for the Downloads list, and attach its hooks the first time.
	 *
	 * @param array    $columns Column key => configuration.
	 * @param string[] $remove  Optional. EDD's own column keys to take off.
	 *
	 * @throws Exception If a column key is not a non-empty string.
	 */
	public function __construct( array $columns, array $remove = [] ) {
		parent::__construct( $columns, 'download', $remove );
	}

	/**
	 * The filter EDD reads the Downloads list's headers through.
	 *
	 * @return string
	 */
	#[\Override]
	protected function columns_hook(): string {
		return 'edd_download_columns';
	}
}

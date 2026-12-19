<?php
/**
 * Base Columns Class
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @version     2.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Abstracts;

use SugarCommerce\Columns\Abstracts\Columns as BaseColumns;
use Exception;

/**
 * Custom columns on one of Easy Digital Downloads' own list tables.
 *
 * sugarcommerce/columns does the work: positions, removals, widths, drawing
 * and escaping the cells. This adds the two things that differ on EDD's
 * tables:
 *
 * - **No subtype.** An EDD table is one table, not one per post type, so
 *   the table's object type stands in for the subtype as well.
 * - **The shop's capability.** A column with no permission_callback needs
 *   `manage_shop_settings`: a store manager may not be a site administrator.
 */
abstract class Columns extends BaseColumns {

	/**
	 * What a user needs to see a column that has no permission_callback.
	 *
	 * @var string
	 */
	protected const string CAPABILITY = 'manage_shop_settings';

	/**
	 * Register columns for this table, and attach its hooks the first time.
	 *
	 * @param array $columns        Column key => configuration.
	 * @param array $keys_to_remove Optional. EDD's own column keys to take off.
	 *
	 * @throws Exception If a column key is invalid or OBJECT_TYPE is not defined.
	 */
	public function __construct( array $columns, array $keys_to_remove = [] ) {
		parent::__construct( $columns, static::OBJECT_TYPE, $keys_to_remove );
	}
}

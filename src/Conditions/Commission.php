<?php
/**
 * EDD Commission Conditions
 *
 * Provides conditions for the EDD Commissions add-on.
 *
 * @package     SugarCommerce\EDD\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Conditions;

use SugarCommerce\EDD\Conditions\Data\Commission as CommissionHelper;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\Conditions\Operators;

/**
 * Class Commission
 *
 * Provides EDD commission-related conditions.
 */
class Commission {

	/**
	 * Get all commission conditions.
	 *
	 * @return array<string, array>
	 */
	public static function get_all(): array {
		return [
			// Amounts
			'edd_commission_amount'     => [
				'label'         => __( 'Amount', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 50.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.01,
				'description'   => __( 'The commission amount.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => CommissionHelper::get_amount( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_rate'       => [
				'label'         => __( 'Rate (%)', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
				'min'           => 0,
				'max'           => 100,
				'step'          => 0.1,
				'description'   => __( 'The commission rate percentage.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => CommissionHelper::get_rate( $args ),
				'required_args' => [ 'commission_id' ],
			],

			// Details
			'edd_commission_status'     => [
				'label'         => __( 'Status', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select status...', 'sugarcommerce' ),
				'description'   => __( 'The commission status.', 'sugarcommerce' ),
				'options'       => CommissionHelper::get_status_options(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => CommissionHelper::get_status( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_type'       => [
				'label'         => __( 'Type', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select type...', 'sugarcommerce' ),
				'description'   => __( 'The commission type (flat or percentage).', 'sugarcommerce' ),
				'options'       => CommissionHelper::get_type_options(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => CommissionHelper::get_type( $args ),
				'required_args' => [ 'commission_id' ],
			],

			// Dates
			'edd_commission_date'       => [
				'label'         => __( 'Date Created', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'date',
				'description'   => __( 'The date the commission was created.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => CommissionHelper::get_date_created( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_date_paid'  => [
				'label'         => __( 'Date Paid', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'date',
				'description'   => __( 'The date the commission was paid.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => CommissionHelper::get_date_paid( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_age'        => [
				'label'         => __( 'Age', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'number_unit',
				'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
				'description'   => __( 'How long since the commission was created.', 'sugarcommerce' ),
				'min'           => 0,
				'units'         => Periods::get_age_units(),
				'compare_value' => fn( $args ) => CommissionHelper::get_age( $args ),
				'required_args' => [ 'commission_id' ],
			],

			// Product
			'edd_commission_product'    => [
				'label'         => __( 'Product', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'post',
				'post_type'     => 'download',
				'multiple'      => true,
				'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
				'description'   => __( 'The product the commission is for.', 'sugarcommerce' ),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => CommissionHelper::get_product_id( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_categories' => [
				'label'         => __( 'Product Categories', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'term',
				'taxonomy'      => 'download_category',
				'multiple'      => true,
				'placeholder'   => __( 'Search categories...', 'sugarcommerce' ),
				'description'   => __( 'The categories of the commission product.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => fn( $args ) => CommissionHelper::get_category_ids( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_tags'       => [
				'label'         => __( 'Product Tags', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'term',
				'taxonomy'      => 'download_tag',
				'multiple'      => true,
				'placeholder'   => __( 'Search tags...', 'sugarcommerce' ),
				'description'   => __( 'The tags of the commission product.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => fn( $args ) => CommissionHelper::get_tag_ids( $args ),
				'required_args' => [ 'commission_id' ],
			],

			// Recipient
			'edd_commission_user'       => [
				'label'         => __( 'Recipient', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'user',
				'multiple'      => true,
				'placeholder'   => __( 'Search users...', 'sugarcommerce' ),
				'description'   => __( 'The user receiving the commission.', 'sugarcommerce' ),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => CommissionHelper::get_user_id( $args ),
				'required_args' => [ 'commission_id' ],
			],
			'edd_commission_user_email' => [
				'label'         => __( 'Recipient Email', 'sugarcommerce' ),
				'group'         => __( 'Commission', 'sugarcommerce' ),
				'type'          => 'email',
				'placeholder'   => __( 'e.g. @gmail.com, .edu', 'sugarcommerce' ),
				'description'   => __( 'The email of the user receiving the commission.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => CommissionHelper::get_user_email( $args ),
				'required_args' => [ 'commission_id' ],
			],
		];
	}
}

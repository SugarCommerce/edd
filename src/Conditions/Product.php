<?php
/**
 * EDD Product Conditions
 *
 * @package     SugarCommerce\EDD\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Conditions;

use SugarCommerce\EDD\Conditions\Data\Product as ProductHelper;
use SugarCommerce\EDD\Conditions\Data\Options;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\Conditions\Options\WordPress;
use SugarCommerce\Conditions\Operators;

/**
 * Class Product
 *
 * Provides EDD product-related conditions.
 */
class Product {

	/**
	 * Get all product conditions.
	 *
	 * @return array<string, array>
	 */
	public static function get_all(): array {
		$conditions = [
			// Identity
			'edd_product'                    => [
				'label'         => __( 'Product', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'post',
				'post_type'     => 'download',
				'multiple'      => true,
				'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
				'description'   => __( 'Which product this is. Use "is any of" to name the products a rule applies to, or "is none of" to carve specific products out of a broader rule.', 'sugarcommerce' ),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_id( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Details
			'edd_product_type'               => [
				'label'         => __( 'Type', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select type...', 'sugarcommerce' ),
				'description'   => __( 'The type of product (default, bundle, or service).', 'sugarcommerce' ),
				'options'       => Options::get_product_types(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_type( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_status'             => [
				'label'         => __( 'Status', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select status...', 'sugarcommerce' ),
				'description'   => __( 'The post status of the product.', 'sugarcommerce' ),
				'options'       => WordPress::get_post_statuses(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_status( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_author'             => [
				'label'         => __( 'Author', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'user',
				'multiple'      => true,
				'placeholder'   => __( 'Search users...', 'sugarcommerce' ),
				'description'   => __( 'The author of the product.', 'sugarcommerce' ),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_author( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_date_created'       => [
				'label'         => __( 'Date Created', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'date',
				'description'   => __( 'The date the product was published.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_date_created( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_date_modified'      => [
				'label'         => __( 'Date Modified', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'date',
				'description'   => __( 'The date the product was last modified.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_date_modified( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_age'                => [
				'label'         => __( 'Age', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number_unit',
				'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
				'min'           => 0,
				'units'         => Periods::get_age_units(),
				'description'   => __( 'How long ago the product was published.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_age( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_is_bundle'          => [
				'label'         => __( 'Bundle', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product is a bundle.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::is_bundle( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_bundle_count'       => [
				'label'         => __( 'Bundle Product Count', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 5', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'Number of products in the bundle.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_bundle_count( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Taxonomies
			'edd_product_categories'         => [
				'label'         => __( 'Categories', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'term',
				'taxonomy'      => 'download_category',
				'multiple'      => true,
				'placeholder'   => __( 'Search categories...', 'sugarcommerce' ),
				'description'   => __( 'The categories assigned to the product.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => fn( $args ) => ProductHelper::get_categories( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_tags'               => [
				'label'         => __( 'Tags', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'term',
				'taxonomy'      => 'download_tag',
				'multiple'      => true,
				'placeholder'   => __( 'Search tags...', 'sugarcommerce' ),
				'description'   => __( 'The tags assigned to the product.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => fn( $args ) => ProductHelper::get_tags( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Pricing
			'edd_product_price'              => [
				'label'         => __( 'Price', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 29.99', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.01,
				'description'   => __( 'The product price (or base price for variable pricing).', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_price( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_variable_prices' => [
				'label'         => __( 'Variable Pricing', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has variable pricing enabled.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_variable_prices( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_is_free'            => [
				'label'         => __( 'Free Product', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product is free.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::is_free( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_price_option_count' => [
				'label'         => __( 'Price Option Count', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'Number of price options for variable priced products.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_price_option_count( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Files
			'edd_product_file_count'         => [
				'label'         => __( 'File Count', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'Number of downloadable files attached.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_file_count( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_files'          => [
				'label'         => __( 'Has Files', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has downloadable files.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_files( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_download_limit'     => [
				'label'         => __( 'Download Limit', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 5', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The file download limit (0 = unlimited).', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_download_limit( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_download_limit' => [
				'label'         => __( 'Download Limit Set', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has a download limit set.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_download_limit( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Content
			'edd_product_has_featured_image' => [
				'label'         => __( 'Featured Image', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has a featured image.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_featured_image( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_excerpt'        => [
				'label'         => __( 'Excerpt', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has a short description.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_excerpt( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_notes'          => [
				'label'         => __( 'Purchase Notes', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has purchase notes.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_notes( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_word_count'         => [
				'label'         => __( 'Word Count', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 500', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The word count of the product description.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_word_count( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_shortcode'      => [
				'label'         => __( 'Contains Shortcode', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'text',
				'placeholder'   => __( 'e.g. gallery', 'sugarcommerce' ),
				'description'   => __( 'Check if the description contains a specific shortcode.', 'sugarcommerce' ),
				'operators'     => Operators::contains(),
				'compare_value' => fn( $args, $user_value ) => ProductHelper::has_shortcode( $args, $user_value ) ? $user_value : '',
				'required_args' => [ 'product_id' ],
			],
			'edd_product_has_block'          => [
				'label'         => __( 'Contains Block', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'text',
				'placeholder'   => __( 'e.g. core/image', 'sugarcommerce' ),
				'description'   => __( 'Check if the description contains a specific block.', 'sugarcommerce' ),
				'operators'     => Operators::contains(),
				'compare_value' => fn( $args, $user_value ) => ProductHelper::has_block( $args, $user_value ) ? $user_value : '',
				'required_args' => [ 'product_id' ],
			],

			// Stats
			'edd_product_sales'              => [
				'label'         => __( 'Total Sales', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 100', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The total number of sales.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_sales( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_earnings'           => [
				'label'         => __( 'Total Earnings', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 1000.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.01,
				'description'   => __( 'The total earnings.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_earnings( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_sales_in_period'    => [
				'label'         => __( 'Sales in Period', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number_unit',
				'placeholder'   => __( 'e.g. 50', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'units'         => fn() => Options::get_date_ranges(),
				'description'   => __( 'Sales within a time period.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_sales_in_period( $args ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_earnings_in_period' => [
				'label'         => __( 'Earnings in Period', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number_unit',
				'placeholder'   => __( 'e.g. 500.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.01,
				'units'         => fn() => Options::get_date_ranges(),
				'description'   => __( 'Earnings within a time period.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_earnings_in_period( $args ),
				'required_args' => [ 'product_id' ],
			],

			// Meta
			'edd_product_meta_text'          => [
				'label'         => __( 'Meta (Text)', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'text',
				'placeholder'   => __( 'meta_key:value', 'sugarcommerce' ),
				'description'   => __( 'Match against a text meta field. Format: meta_key:value', 'sugarcommerce' ),
				'compare_value' => fn( $args, $user_value ) => ProductHelper::get_meta_text( $args, $user_value ),
				'required_args' => [ 'product_id' ],
			],
			'edd_product_meta_number'        => [
				'label'         => __( 'Meta (Number)', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'meta_key:value', 'sugarcommerce' ),
				'description'   => __( 'Match against a numeric meta field. Format: meta_key:value', 'sugarcommerce' ),
				'compare_value' => fn( $args, $user_value ) => ProductHelper::get_meta_number( $args, $user_value ),
				'required_args' => [ 'product_id' ],
			],
		];

		// Licensing conditions (requires EDD Software Licensing)
		if ( class_exists( 'EDD_SL_Download' ) ) {
			$conditions['edd_product_licensing_enabled']  = [
				'label'         => __( 'Licensing Enabled', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if licensing is enabled.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_licensing( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_license_limit']      = [
				'label'         => __( 'Activation Limit', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 5', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The license activation limit.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_license_limit( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_has_license_limit']  = [
				'label'         => __( 'Activation Limit Set', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if there is an activation limit (not unlimited).', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_license_limit( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_is_lifetime']        = [
				'label'         => __( 'Lifetime License', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the license never expires.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::is_lifetime_license( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_license_exp_length'] = [
				'label'         => __( 'License Expiration Length', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 1', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The license expiration length (e.g., 1 for "1 year").', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_license_exp_length( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_license_exp_unit']   = [
				'label'         => __( 'License Expiration Unit', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select unit...', 'sugarcommerce' ),
				'description'   => __( 'The license expiration time unit.', 'sugarcommerce' ),
				'options'       => Periods::get_age_units(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_license_exp_unit( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_has_beta']           = [
				'label'         => __( 'Beta Releases', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if beta releases are enabled.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_beta( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_version']            = [
				'label'         => __( 'Version', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'text',
				'placeholder'   => __( 'e.g. 1.0.0', 'sugarcommerce' ),
				'description'   => __( 'The current stable version.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_version( $args ),
				'required_args' => [ 'product_id' ],
			];
		}

		// Recurring conditions (requires EDD Recurring)
		if ( function_exists( 'edd_recurring' ) ) {
			$conditions['edd_product_is_recurring']   = [
				'label'         => __( 'Recurring', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product is a subscription.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::is_recurring( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_billing_period'] = [
				'label'         => __( 'Billing Period', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select period...', 'sugarcommerce' ),
				'description'   => __( 'The billing period for recurring products.', 'sugarcommerce' ),
				'options'       => Periods::get_billing_periods(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_billing_period( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_billing_times']  = [
				'label'         => __( 'Billing Times', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 12 (0 = unlimited)', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The number of billing cycles (0 = unlimited).', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_billing_times( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_has_free_trial'] = [
				'label'         => __( 'Free Trial', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product offers a free trial.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_free_trial( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_trial_quantity'] = [
				'label'         => __( 'Trial Length', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 14', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'The trial period length (e.g., 14 for "14 days").', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_trial_quantity( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_trial_unit']     = [
				'label'         => __( 'Trial Unit', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select unit...', 'sugarcommerce' ),
				'description'   => __( 'The trial period time unit.', 'sugarcommerce' ),
				'options'       => Periods::get_age_units(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => fn( $args ) => ProductHelper::get_trial_unit( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_has_signup_fee'] = [
				'label'         => __( 'Signup Fee', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Check if the product has a signup fee.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::has_signup_fee( $args ),
				'required_args' => [ 'product_id' ],
			];
			$conditions['edd_product_signup_fee']     = [
				'label'         => __( 'Signup Fee Amount', 'sugarcommerce' ),
				'group'         => __( 'Product', 'sugarcommerce' ),
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 10.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.01,
				'description'   => __( 'The signup fee amount.', 'sugarcommerce' ),
				'compare_value' => fn( $args ) => ProductHelper::get_signup_fee( $args ),
				'required_args' => [ 'product_id' ],
			];
		}

		$conditions['edd_product_sku'] = [
			'label'         => __( 'SKU', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'text',
			'placeholder'   => __( 'e.g. PLUGIN-', 'sugarcommerce' ),
			'description'   => __( 'The download\'s SKU. EDD returns a dash when SKUs are switched off; that is normalised to empty here so an "is empty" rule reads correctly.', 'sugarcommerce' ),
			'operators'     => Operators::text_advanced(),
			'compare_value' => fn( $args ) => ProductHelper::get_sku( $args ),
			'required_args' => [ 'product_id' ],
		];

		$conditions['edd_product_refund_window'] = [
			'label'         => __( 'Refund Window', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'number',
			'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
			'min'           => 0,
			'step'          => 1,
			'description'   => __( 'How many days a purchase of this download stays refundable. 0 means refunds are not time limited.', 'sugarcommerce' ),
			'compare_value' => fn( $args ) => ProductHelper::get_refund_window( $args ),
			'required_args' => [ 'product_id' ],
		];

		$conditions['edd_product_lowest_price'] = [
			'label'         => __( 'Lowest Price', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'number',
			'placeholder'   => __( 'e.g. 9.99', 'sugarcommerce' ),
			'min'           => 0,
			'step'          => 0.01,
			'description'   => __( 'The cheapest price option. A download without variable pricing reports its single price, which is what makes a "cheapest option under X" rule work across both kinds.', 'sugarcommerce' ),
			'compare_value' => fn( $args ) => ProductHelper::get_lowest_price( $args ),
			'required_args' => [ 'product_id' ],
		];

		$conditions['edd_product_highest_price'] = [
			'label'         => __( 'Highest Price', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'number',
			'placeholder'   => __( 'e.g. 199.00', 'sugarcommerce' ),
			'min'           => 0,
			'step'          => 0.01,
			'description'   => __( 'The dearest price option.', 'sugarcommerce' ),
			'compare_value' => fn( $args ) => ProductHelper::get_highest_price( $args ),
			'required_args' => [ 'product_id' ],
		];

		$conditions['edd_product_price_ids'] = [
			'label'         => __( 'Price Options', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'tags',
			'placeholder'   => __( 'e.g. 1', 'sugarcommerce' ),
			'description'   => __( 'The price option IDs a variable download offers.', 'sugarcommerce' ),
			'operators'     => Operators::tags_exact(),
			'compare_value' => fn( $args ) => ProductHelper::get_price_ids( $args ),
			'required_args' => [ 'product_id' ],
		];

		$conditions['edd_product_file_downloads'] = [
			'label'         => __( 'File Downloads', 'sugarcommerce' ),
			'group'         => __( 'Product', 'sugarcommerce' ),
			'type'          => 'number_unit',
			'placeholder'   => __( 'e.g. 100', 'sugarcommerce' ),
			'min'           => 0,
			'step'          => 1,
			'units'         => fn() => Options::get_date_ranges(),
			'description'   => __( 'How many times this download\'s files have been downloaded within a period. A spike without a matching spike in sales is the shape of a leaked link.', 'sugarcommerce' ),
			'compare_value' => fn( $args ) => ProductHelper::get_file_downloads( $args ),
			'required_args' => [ 'product_id' ],
		];

		return $conditions;
	}
}

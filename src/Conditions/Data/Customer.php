<?php
/**
 * EDD Customer Helper
 *
 * Provides customer-related utilities for EDD conditions.
 *
 * @package     SugarCommerce\EDD\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Conditions\Data;

use SugarCommerce\Conditions\Helpers\Velocity;
use SugarCommerce\Conditions\Helpers\DateTime;
use SugarCommerce\Conditions\Helpers\Parse;
use EDD_Customer;

/**
 * Class Customer
 *
 * Customer utilities for EDD conditions.
 */
class Customer {

	/**
	 * Get the current customer ID.
	 *
	 * @return int
	 */
	public static function get_current_id(): int {
		if ( ! function_exists( 'edd_get_customer_by' ) || ! is_user_logged_in() ) {
			return 0;
		}

		$customer = edd_get_customer_by( 'user_id', get_current_user_id() );

		return $customer ? (int) $customer->id : 0;
	}

	/**
	 * The customer a rule is about.
	 *
	 * The `customer_id` passed, else the logged-in user's customer record,
	 * else a returning guest by the `email` passed. Every helper here that
	 * reads a customer finds them this way, so a returning guest is known
	 * to all of them or none.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return EDD_Customer|null
	 */
	public static function get( array $args ): ?EDD_Customer {
		if ( ! function_exists( 'edd_get_customer' ) ) {
			return null;
		}

		$customer_id = $args['customer_id'] ?? self::get_current_id();

		if ( ! $customer_id ) {
			return self::get_guest( $args );
		}

		// EDD answers false for a missing row, and false is not ?EDD_Customer.
		$customer = edd_get_customer( $customer_id );

		return $customer instanceof EDD_Customer ? $customer : null;
	}

	/**
	 * A returning guest, by the email they gave.
	 *
	 * Only a guest record -- one with no account behind it -- is returned.
	 * The checkout email is whatever the shopper typed, and looking up any
	 * record by it would let a fraudster type a loyal customer's address
	 * and borrow their history: "returning, twelve orders, never refunded".
	 * A guest's own past guest orders are theirs to be recognised by.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return EDD_Customer|null
	 */
	private static function get_guest( array $args ): ?EDD_Customer {
		$email = (string) ( $args['email'] ?? '' );

		if ( '' === $email || ! function_exists( 'edd_get_customer_by' ) ) {
			return null;
		}

		$customer = edd_get_customer_by( 'email', $email );

		if ( ! $customer instanceof EDD_Customer || (int) $customer->user_id > 0 ) {
			return null;
		}

		return $customer;
	}

	/** -------------------------------------------------------------------------
	 * Profile Methods
	 * ------------------------------------------------------------------------ */

	/**
	 * Get customer segment/type.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string The customer segment identifier.
	 */
	public static function get_segment( array $args ): string {
		$customer = self::get( $args );

		// No customer record yet (brand-new email at checkout, before
		// the order is created) — they're a first-time buyer by
		// definition. Returning '' here would cause "Customer Type IS
		// first_time" to silently miss the very customers it's most
		// useful for.
		if ( ! $customer ) {
			return 'first_time';
		}

		// Orders before this one: at a review pass the current order may
		// already be in purchase_count, and is taken back out when it is.
		$count = (int) $customer->purchase_count;

		if ( self::counts_current_order( $args ) ) {
			$count = max( 0, $count - 1 );
		}

		return $count === 0 ? 'first_time' : 'returning';
	}

	/**
	 * Whether the order being judged is already in the customer's
	 * purchase_count.
	 *
	 * EDD counts a sale in its net statuses (edd_get_net_order_statuses(),
	 * by default complete, partially refunded, revoked and on hold) and
	 * recounts when an order's status changes. A pending, failed or refunded order is not
	 * counted, and taking one out anyway made a returning customer read as
	 * first-time, the segment fraud rules single out.
	 *
	 * @param array $args The condition arguments; reads `order_id`.
	 *
	 * @return bool
	 */
	private static function counts_current_order( array $args ): bool {
		if ( empty( $args['order_id'] ) || ! function_exists( 'edd_get_order' ) ) {
			return false;
		}

		$order = edd_get_order( $args['order_id'] );

		return is_object( $order ) && in_array( (string) ( $order->status ?? '' ), edd_get_net_order_statuses(), true );
	}

	/**
	 * Get customer segment options for select fields.
	 *
	 * @return array<array{value: string, label: string}>
	 */
	public static function get_segment_options(): array {
		return [
			[
				'value' => 'first_time',
				'label' => __( 'First-Time Buyer', 'sugarcommerce' ),
			],
			[
				'value' => 'returning',
				'label' => __( 'Returning Customer', 'sugarcommerce' ),
			],
		];
	}

	/**
	 * Get customer's email address.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_email( array $args ): string {
		$customer = self::get( $args );

		return $customer ? $customer->email : '';
	}

	/**
	 * Get customer account age in specified unit.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_account_age( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer || empty( $customer->date_created ) ) {
			return 0;
		}

		$parsed = Parse::number_unit( $args );

		return DateTime::get_age( $customer->date_created, $parsed['unit'] );
	}

	/** -------------------------------------------------------------------------
	 * Purchase History Methods
	 * ------------------------------------------------------------------------ */

	/**
	 * Get total order count.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_order_count( array $args ): int {
		$customer = self::get( $args );

		return $customer ? (int) $customer->purchase_count : 0;
	}

	/**
	 * Get total amount spent.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return float
	 */
	public static function get_total_spent( array $args ): float {
		$customer = self::get( $args );

		return $customer ? (float) $customer->purchase_value : 0.0;
	}

	/**
	 * Get average order value.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return float
	 */
	public static function get_average_order_value( array $args ): float {
		$customer = self::get( $args );

		if ( ! $customer || ! $customer->purchase_count ) {
			return 0.0;
		}

		return (float) $customer->purchase_value / (int) $customer->purchase_count;
	}

	/**
	 * Get customer's purchased product IDs.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return array<int>
	 */
	public static function get_product_ids( array $args ): array {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return [];
		}

		$order_ids = $customer->get_order_ids( edd_get_complete_order_statuses() );

		if ( empty( $order_ids ) ) {
			return [];
		}

		$items = edd_get_order_items( [
			'order_id__in' => $order_ids,
			'status__in'   => edd_get_deliverable_order_item_statuses(),
			'number'       => 999999,
		] );

		if ( empty( $items ) ) {
			return [];
		}

		return array_unique( array_column( $items, 'product_id' ) );
	}

	/**
	 * Get customer's purchased term IDs.
	 *
	 * @param array  $args     The condition arguments.
	 * @param string $taxonomy The taxonomy.
	 *
	 * @return array<int>
	 */
	public static function get_term_ids( array $args, string $taxonomy ): array {
		return Product::get_term_ids_of( self::get_product_ids( $args ), $taxonomy );
	}

	/** -------------------------------------------------------------------------
	 * Activity Methods (Period-Based)
	 * ------------------------------------------------------------------------ */

	/**
	 * Get order count within a date range preset.
	 *
	 * Counted as purchase_count is: sales in EDD's net statuses.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_orders_in_period( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0;
		}

		$parsed = Parse::number_unit( $args, 'this_month' );

		return Stats::get_customer_order_count( (int) $customer->id, $parsed['unit'] );
	}

	/**
	 * Get spend within a date range preset.
	 *
	 * Summed as purchase_value is: orders in EDD's gross statuses.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return float
	 */
	public static function get_spend_in_period( array $args ): float {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0.0;
		}

		$parsed = Parse::number_unit( $args, 'this_month' );

		return Stats::get_customer_lifetime_value( (int) $customer->id, $parsed['unit'] );
	}

	/** -------------------------------------------------------------------------
	 * Activity Methods (Lifetime)
	 * ------------------------------------------------------------------------ */

	/**
	 * How many different IP addresses the customer's completed orders came
	 * from.
	 *
	 * EDD's order counts grouped by IP: one entry per address beside the
	 * total, and none for an order with no IP recorded.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_unique_ip_count( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0;
		}

		$counts = edd_get_order_counts( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status__in'  => edd_get_complete_order_statuses(),
			'groupby'     => 'ip',
		] );

		unset( $counts['total'], $counts[''] );

		return count( $counts );
	}

	/**
	 * Whether the current request's User-Agent differs from the
	 * customer's most-recent orders' User-Agents.
	 *
	 * Returns false when there's no history to compare against, no UA
	 * captured on past orders, or the current UA isn't supplied — i.e.
	 * defaults to "no drift detected" rather than firing on missing
	 * data. Past UAs are read from the `_edd_user_agent` order meta
	 * that the host plugin persists at order-build time.
	 *
	 * Comparison is exact-string equality, so a Chrome version bump
	 * counts as a change. For coarser comparison (browser+OS only),
	 * read `_edd_user_agent_parsed` instead — but most fraud signals
	 * benefit from the strictness of raw-string comparison.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args The condition arguments. Reads `user_agent`, and
	 *                    the customer as {@see self::get()} finds them.
	 *
	 * @return bool True when the UA has drifted; false otherwise.
	 */
	public static function is_user_agent_changed( array $args ): bool {
		$current_ua = (string) ( $args['user_agent'] ?? '' );
		if ( $current_ua === '' ) {
			return false;
		}

		$customer = self::get( $args );
		if ( ! $customer ) {
			return false;
		}

		$orders = edd_get_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status__in'  => edd_get_complete_order_statuses(),
			'number'      => 5,
			'orderby'     => 'date_created',
			'order'       => 'DESC',
		] );

		if ( empty( $orders ) ) {
			return false;
		}

		$past_uas = [];
		foreach ( $orders as $order ) {
			$ua = (string) edd_get_order_meta( $order->id, '_edd_user_agent', true );
			if ( $ua !== '' ) {
				$past_uas[] = $ua;
			}
		}

		if ( empty( $past_uas ) ) {
			return false;
		}

		return ! in_array( $current_ua, $past_uas, true );
	}

	/**
	 * Whether the current request's IP country differs from the
	 * customer's most-recent orders' IP countries.
	 *
	 * IP country drift is a strong signal for account takeover or
	 * stolen-card use — most legitimate customers stay in one country
	 * across orders even when their raw IP changes (mobile carriers,
	 * coffee shops, VPN-toggled-off, etc.).
	 *
	 * Past country is resolved from `_edd_ip_country` order meta
	 * (written by the host plugin when available), falling back to the
	 * order's billing country. The fallback isn't perfect — fraudsters
	 * can fake the address — but it's the next-best signal we have for
	 * orders predating IP-country capture.
	 *
	 * Returns false when either the current or all past countries are
	 * unresolvable, defaulting to "no drift detected" on missing data.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args The condition arguments. Reads `ip_country`, and
	 *                    the customer as {@see self::get()} finds them.
	 *
	 * @return bool True when the country has drifted; false otherwise.
	 */
	public static function is_ip_country_changed( array $args ): bool {
		$current_country = strtoupper( (string) ( $args['ip_country'] ?? '' ) );
		if ( $current_country === '' ) {
			return false;
		}

		$customer = self::get( $args );
		if ( ! $customer ) {
			return false;
		}

		$orders = edd_get_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status__in'  => edd_get_complete_order_statuses(),
			'number'      => 5,
			'orderby'     => 'date_created',
			'order'       => 'DESC',
		] );

		if ( empty( $orders ) ) {
			return false;
		}

		$past_countries = [];
		foreach ( $orders as $order ) {
			$country = (string) edd_get_order_meta( $order->id, '_edd_ip_country', true );
			if ( $country === '' ) {
				$country = (string) ( $order->address->country ?? '' );
			}
			$country = strtoupper( $country );
			if ( $country !== '' ) {
				$past_countries[] = $country;
			}
		}

		if ( empty( $past_countries ) ) {
			return false;
		}

		return ! in_array( $current_country, $past_countries, true );
	}

	/**
	 * Get refund count.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_refund_count( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0;
		}

		return edd_count_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status'      => 'refunded',
		] );
	}

	/**
	 * Get refund rate as a percentage.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return float
	 */
	public static function get_refund_rate( array $args ): float {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0.0;
		}

		$total_orders = edd_count_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status__in'  => edd_get_complete_order_statuses(),
		] );

		if ( ! $total_orders ) {
			return 0.0;
		}

		$refunded_orders = edd_count_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status'      => 'refunded',
		] );

		return ( $refunded_orders / $total_orders ) * 100;
	}

	/**
	 * Get the customer creation date.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string Y-m-d formatted date or empty string.
	 */
	public static function get_date_created( array $args ): string {
		$customer = self::get( $args );

		if ( ! $customer || empty( $customer->date_created ) ) {
			return '';
		}

		return wp_date( 'Y-m-d', strtotime( $customer->date_created ) );
	}

	/**
	 * The customer's most recent completed sale.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return object|null
	 */
	private static function get_last_order( array $args ): ?object {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return null;
		}

		$orders = edd_get_orders( [
			'type'        => 'sale',
			'customer_id' => (int) $customer->id,
			'status__in'  => edd_get_complete_order_statuses(),
			'number'      => 1,
			'orderby'     => 'date_created',
			'order'       => 'DESC',
		] );

		return empty( $orders ) || empty( $orders[0]->date_created ) ? null : $orders[0];
	}

	/**
	 * Get the date of the customer's last order, in the site's timezone.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string Y-m-d formatted date or empty string.
	 */
	public static function get_last_order_date( array $args ): string {
		$order = self::get_last_order( $args );

		return $order ? wp_date( 'Y-m-d', strtotime( $order->date_created ) ) : '';
	}

	/**
	 * Get time since customer's last order.
	 *
	 * Aged from the order's own date_created, which EDD stores in UTC. The
	 * site-local date it used to be aged from had lost its time of day and
	 * was read as UTC, so it was off by up to a day plus the site's offset.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_days_since_last_order( array $args ): int {
		$order = self::get_last_order( $args );

		// No prior order — return a sentinel high value so "less
		// than" comparisons fail safe. A brand-new customer should
		// not match "Days Since Last Order < 7" just because the
		// helper returned 0; semantically the answer is "infinity
		// days, they've never had a last order".
		if ( ! $order ) {
			return PHP_INT_MAX;
		}

		$parsed = Parse::number_unit( $args );

		return DateTime::get_age( (string) $order->date_created, $parsed['unit'] );
	}

	/** -------------------------------------------------------------------------
	 * Relative spend
	 * ------------------------------------------------------------------------ */

	/**
	 * The customer's average order before this one.
	 *
	 * At a review pass the current order may already be in purchase_count
	 * and purchase_value -- EDD recounts both when an order's status
	 * changes -- and so in the average it is being compared against. It is
	 * taken back out when it is ({@see self::counts_current_order()}).
	 *
	 * @param array $args  The condition arguments.
	 * @param float $total The current order or cart total.
	 *
	 * @return float|null Null when there is no earlier order to average.
	 */
	public static function get_prior_average_order_value( array $args, float $total ): ?float {
		$customer = self::get( $args );

		if ( ! $customer ) {
			return null;
		}

		$count = (int) $customer->purchase_count;
		$value = (float) $customer->purchase_value;

		if ( self::counts_current_order( $args ) ) {
			--$count;
			$value -= $total;
		}

		return $count > 0 && $value > 0 ? $value / $count : null;
	}

	/**
	 * How many times the customer's usual order this total is.
	 *
	 * "Three times their average" is a stronger signal than any fixed
	 * amount, because it is relative to the person rather than the store.
	 *
	 * @param array $args  The condition arguments.
	 * @param float $total The current order or cart total.
	 *
	 * @return float|null Null for a first-time customer, who has no usual.
	 */
	public static function get_total_to_average_ratio( array $args, float $total ): ?float {
		$average = self::get_prior_average_order_value( $args, $total );

		return null === $average ? null : round( $total / $average, 2 );
	}

	/** -------------------------------------------------------------------------
	 * Subscriptions and licences
	 * ------------------------------------------------------------------------ */

	/**
	 * How many subscriptions the customer has that are currently billing.
	 *
	 * Active and trialling both count; a paused or cancelled one does not.
	 * Needs EDD Recurring.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int|null Null without the add-on.
	 */
	public static function get_active_subscription_count( array $args ): ?int {
		if ( ! class_exists( 'EDD_Subscriptions_DB' ) ) {
			return null;
		}

		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0;
		}

		$subs_db = new \EDD_Subscriptions_DB();
		$count   = 0;

		foreach ( [ 'active', 'trialling' ] as $status ) {
			$count += (int) $subs_db->count( [
				'customer_id' => (int) $customer->id,
				'status'      => $status,
			] );
		}

		return $count;
	}

	/**
	 * Whether the customer has a subscription that is currently billing.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool|null Null without EDD Recurring.
	 */
	public static function has_active_subscription( array $args ): ?bool {
		$count = self::get_active_subscription_count( $args );

		return null === $count ? null : $count > 0;
	}

	/**
	 * How many active licences the customer holds.
	 *
	 * Parent licences only, so a bundle's children are not counted twice.
	 * Needs Software Licensing.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int|null Null without the add-on.
	 */
	public static function get_active_license_count( array $args ): ?int {
		if ( ! function_exists( 'edd_software_licensing' ) ) {
			return null;
		}

		$licensing = edd_software_licensing();

		if ( ! isset( $licensing->licenses_db ) || ! method_exists( $licensing->licenses_db, 'count' ) ) {
			return null;
		}

		$customer = self::get( $args );

		if ( ! $customer ) {
			return 0;
		}

		return (int) $licensing->licenses_db->count( [
			'customer_id' => (int) $customer->id,
			'status'      => 'active',
			'parent'      => 0,
		] );
	}

	/**
	 * Whether the customer holds an active licence.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool|null Null without Software Licensing.
	 */
	public static function has_active_license( array $args ): ?bool {
		$count = self::get_active_license_count( $args );

		return null === $count ? null : $count > 0;
	}

	/** -------------------------------------------------------------------------
	 * Download activity
	 * ------------------------------------------------------------------------ */

	/**
	 * The start of the rule's window, as a UTC MySQL datetime.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	private static function window_start( array $args ): string {
		[ $number, $unit ] = Velocity::resolve_window( $args );

		return gmdate( 'Y-m-d H:i:s', time() - ( $number * DateTime::get_multiplier( $unit ) ) );
	}

	/**
	 * How many files the customer downloaded within the window.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_downloads_in_window( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer || ! function_exists( 'edd_count_file_download_logs' ) ) {
			return 0;
		}

		return (int) edd_count_file_download_logs( [
			'customer_id' => (int) $customer->id,
			'date_query'  => [
				[
					'column'    => 'date_created',
					'after'     => self::window_start( $args ),
					'inclusive' => true,
				],
			],
		] );
	}

	/**
	 * How many different IPs downloaded the customer's files within the window.
	 *
	 * One customer downloading from five addresses in a day is a shared
	 * licence, not a busy person.
	 *
	 * EDD's log count grouped by IP, which counts the groups: one per
	 * address, leaving out a download with no IP recorded.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int
	 */
	public static function get_download_ip_count( array $args ): int {
		$customer = self::get( $args );

		if ( ! $customer || ! function_exists( 'edd_count_file_download_logs' ) ) {
			return 0;
		}

		return (int) edd_count_file_download_logs( [
			'customer_id' => (int) $customer->id,
			'ip__not_in'  => [ '' ],
			'groupby'     => 'ip',
			'date_query'  => [
				[
					'column'    => 'date_created',
					'after'     => self::window_start( $args ),
					'inclusive' => true,
				],
			],
		] );
	}
}

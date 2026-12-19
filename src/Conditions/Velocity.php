<?php
/**
 * EDD Velocity Counts
 *
 * @package     SugarCommerce\EDD\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.1.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Conditions;

use SugarCommerce\Conditions\Conditions as Engine;

/**
 * Class Velocity
 *
 * sugarcommerce/conditions counts nothing itself: each velocity rule asks
 * the `{prefix}_conditions_velocity_{kind}` filter. This answers it from
 * EDD's orders, the way wp-conditions used to by default.
 *
 * Sales only. EDD writes a refund as an order of its own, with the buyer's
 * email and IP, and counting those made one refunded purchase read as two
 * orders from the same address.
 *
 * Hooked late (priority 20), and only when nobody earlier answered, so a
 * plugin's own count -- a fraud log, say -- still wins, as it did before.
 * Blocked attempts and card fingerprints are not EDD's to count: there is
 * no column for either, so those stay with the plugin that records them.
 *
 * The same-product counts read the products from the rule's arguments
 * (`product_ids` or `cart_product_ids`).
 *
 * Nothing is cached here: a velocity check exists to notice what happened
 * in the last few minutes, and a cached count is a count of the past.
 */
final class Velocity {

	/**
	 * The kinds answered here: kind => [ what is counted, the column keyed on ].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	public const KINDS = [
		'orders_by_ip'                 => [ 'orders', 'ip' ],
		'orders_by_email'              => [ 'orders', 'email' ],
		'distinct_emails_by_ip'        => [ 'distinct_email', 'ip' ],
		'distinct_ips_by_email'        => [ 'distinct_ip', 'email' ],
		'failed_orders_by_ip'          => [ 'failed', 'ip' ],
		'failed_orders_by_email'       => [ 'failed', 'email' ],
		'same_product_orders_by_ip'    => [ 'same_product', 'ip' ],
		'same_product_orders_by_email' => [ 'same_product', 'email' ],
	];

	/**
	 * The filter priority the counts answer at.
	 */
	public const PRIORITY = 20;

	/**
	 * The order statuses a "failed orders" rule counts.
	 *
	 * @var string[]
	 */
	private const FAILED = [ 'failed', 'revoked', 'abandoned' ];

	/**
	 * The window units a count understands; any other is read as an hour.
	 *
	 * @var string[]
	 */
	private const UNITS = [ 'minute', 'hour', 'day', 'week', 'month', 'year' ];

	/**
	 * Hook the counts onto this copy's velocity filters.
	 *
	 * Call after `Conditions::use_prefix()`: the filter names carry the
	 * prefix in force when this runs. Once per prefix.
	 *
	 * @return void
	 */
	public static function register(): void {
		static $done = [];

		$probe = Engine::hook( 'velocity_orders_by_ip' );

		if ( isset( $done[ $probe ] ) ) {
			return;
		}

		$done[ $probe ] = true;

		foreach ( self::KINDS as $kind => [ $what, $column ] ) {
			if ( 'same_product' === $what ) {
				add_filter(
					Engine::hook( 'velocity_' . $kind ),
					static fn( $count, $value, $products, $number, $unit ) => null !== $count
						? $count
						: self::count_same_product( $column, (string) $value, (array) $products, (int) $number, (string) $unit ),
					self::PRIORITY,
					5
				);

				continue;
			}

			add_filter(
				Engine::hook( 'velocity_' . $kind ),
				static fn( $count, $value, $number, $unit ) => null !== $count
					? $count
					: self::count( $what, $column, (string) $value, (int) $number, (string) $unit ),
				self::PRIORITY,
				4
			);
		}
	}

	/**
	 * Sales matching one identifier within the window.
	 *
	 * Asked of EDD's order query. The distinct kinds are EDD's order counts
	 * grouped by the other identifier: one entry per email or IP seen, beside
	 * the total.
	 *
	 * @param string $what   'orders', 'distinct_email', 'distinct_ip' or 'failed'.
	 * @param string $column 'ip' or 'email'.
	 * @param string $value  The identifier.
	 * @param int    $number Window amount.
	 * @param string $unit   Window unit.
	 *
	 * @return int|null Null with no identifier, or without EDD.
	 */
	public static function count( string $what, string $column, string $value, int $number, string $unit ): ?int {
		if ( '' === $value || ! function_exists( 'edd_count_orders' ) ) {
			return null;
		}

		$args = [
			'email' === $column ? 'email' : 'ip' => $value,
			'type'                               => 'sale',
			'date_created_query'                 => [
				'after'     => self::since( $number, $unit ),
				'inclusive' => true,
			],
		];

		if ( 'failed' === $what ) {
			$args['status__in'] = self::FAILED;
		}

		if ( 'distinct_email' === $what || 'distinct_ip' === $what ) {
			$args['groupby'] = 'distinct_email' === $what ? 'email' : 'ip';

			$counts = edd_get_order_counts( $args );
			unset( $counts['total'] );

			return count( $counts );
		}

		return (int) edd_count_orders( $args );
	}

	/**
	 * The most sales any one of the products is in, for one identifier
	 * within the window.
	 *
	 * The card-testing pattern: one cheap product bought again and again
	 * from the same IP or email. The highest count across the products, so a
	 * multi-item cart trips when any one of them has been hammered.
	 *
	 * SQL of its own, as EDD has no query for "orders per product, grouped":
	 * its order query filters on one product, and counting each in turn is
	 * a query per line of the cart.
	 *
	 * @param string $column      'ip' or 'email'.
	 * @param string $value       The identifier.
	 * @param array  $product_ids The products.
	 * @param int    $number      Window amount.
	 * @param string $unit        Window unit.
	 *
	 * @return int|null Null when EDD has not registered its order tables.
	 */
	public static function count_same_product( string $column, string $value, array $product_ids, int $number, string $unit ): ?int {
		global $wpdb;

		$column      = 'email' === $column ? 'email' : 'ip';
		$product_ids = array_filter( array_map( 'intval', $product_ids ) );

		if ( '' === $value || ! isset( $wpdb->edd_orders, $wpdb->edd_order_items ) ) {
			return null;
		}

		if ( empty( $product_ids ) ) {
			return 0;
		}

		$ids = implode( ',', $product_ids );

		$sql = "SELECT MAX(c) FROM (
			SELECT COUNT(DISTINCT o.id) AS c
			FROM {$wpdb->edd_orders} o
			INNER JOIN {$wpdb->edd_order_items} oi ON oi.order_id = o.id
			WHERE o.{$column} = %s
			  AND o.type = 'sale'
			  AND oi.product_id IN ({$ids})
			  AND o.date_created >= %s
			GROUP BY oi.product_id
		) sub";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $value, self::since( $number, $unit ) ) );
	}

	/**
	 * The start of the window, as a UTC MySQL datetime, which is how EDD
	 * stores date_created.
	 *
	 * Calendar arithmetic, as MySQL's `INTERVAL` is: a month back from the
	 * 31st of March is the 28th or 29th of February, not 30 days.
	 *
	 * @param int    $number Window amount; at least one.
	 * @param string $unit   Window unit, singular or plural.
	 *
	 * @return string
	 */
	private static function since( int $number, string $unit ): string {
		$unit = rtrim( $unit, 's' );
		$unit = in_array( $unit, self::UNITS, true ) ? $unit : 'hour';

		return gmdate( 'Y-m-d H:i:s', (int) strtotime( sprintf( '-%d %s', max( 1, $number ), $unit ), time() ) );
	}
}

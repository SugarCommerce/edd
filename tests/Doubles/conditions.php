<?php
/**
 * EDD, EDD Commissions and WordPress, as far as the condition readers ask
 * them.
 *
 * Everything lives in `$GLOBALS['sugarcommerce_edd_conditions']`, which a
 * test resets with sugarcommerce_edd_conditions_reset():
 *
 *  - `customers`   id => customer, read by edd_get_customer(_by)();
 *  - `orders`      id => order, read by edd_get_order();
 *  - `commissions` id => commission, read by eddc_get_commission();
 *  - `earned`      user id => list of commission statuses;
 *  - `rates`       user id => their own commission rate;
 *  - `answers`     function name => what it returns (a callable is called
 *                  with the arguments);
 *  - `calls`       each call made, as [ function name, its arguments ].
 *
 * EDD\Stats records what it was built with and asked; the Reports range
 * functions resolve a preset to a fixed pair of UTC dates.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace {

	foreach ( [
		'MINUTE_IN_SECONDS' => 60,
		'HOUR_IN_SECONDS'   => 3600,
		'DAY_IN_SECONDS'    => 86400,
		'WEEK_IN_SECONDS'   => 604800,
		'MONTH_IN_SECONDS'  => 2592000,
		'YEAR_IN_SECONDS'   => 31536000,
	] as $sugarcommerce_edd_constant => $sugarcommerce_edd_seconds ) {
		if ( ! defined( $sugarcommerce_edd_constant ) ) {
			define( $sugarcommerce_edd_constant, $sugarcommerce_edd_seconds );
		}
	}

	/**
	 * Empty the store.
	 *
	 * @return void
	 */
	function sugarcommerce_edd_conditions_reset(): void {
		$GLOBALS['sugarcommerce_edd_conditions'] = [
			'customers'   => [],
			'orders'      => [],
			'commissions' => [],
			'earned'      => [],
			'rates'       => [],
			'answers'     => [],
			'calls'       => [],
			'logged_in'   => false,
		];
	}

	/**
	 * Record a call and give the answer set for it.
	 *
	 * @param string $name     The function.
	 * @param array  $args     Its arguments.
	 * @param mixed  $fallback The answer when none is set.
	 *
	 * @return mixed
	 */
	function sugarcommerce_edd_conditions_call( string $name, array $args, $fallback = null ) {
		$GLOBALS['sugarcommerce_edd_conditions']['calls'][] = [ $name, $args ];

		$answer = $GLOBALS['sugarcommerce_edd_conditions']['answers'][ $name ] ?? $fallback;

		return is_callable( $answer ) ? $answer( ...$args ) : $answer;
	}

	/**
	 * The arguments of every call to one function, in order.
	 *
	 * @param string $name The function.
	 *
	 * @return array[]
	 */
	function sugarcommerce_edd_conditions_calls( string $name ): array {
		$calls = array_filter( $GLOBALS['sugarcommerce_edd_conditions']['calls'] ?? [], static fn( array $call ): bool => $name === $call[0] );

		return array_values( array_map( static fn( array $call ): array => $call[1], $calls ) );
	}

	sugarcommerce_edd_conditions_reset();

	if ( ! function_exists( 'is_user_logged_in' ) ) {
		function is_user_logged_in(): bool {
			return (bool) ( $GLOBALS['sugarcommerce_edd_conditions']['logged_in'] ?? false );
		}
	}

	if ( ! function_exists( 'wp_date' ) ) {
		/**
		 * A timestamp formatted in UTC, the site timezone the tests run in.
		 */
		function wp_date( $format, $timestamp = null, $timezone = null ) {
			return gmdate( (string) $format, null === $timestamp ? time() : (int) $timestamp );
		}
	}

	/*
	 * EDD's status lists, as EDD 3 ships them.
	 */
	if ( ! function_exists( 'edd_get_net_order_statuses' ) ) {
		function edd_get_net_order_statuses(): array {
			return [ 'complete', 'partially_refunded', 'revoked', 'on_hold' ];
		}
	}

	if ( ! function_exists( 'edd_get_gross_order_statuses' ) ) {
		function edd_get_gross_order_statuses(): array {
			return [ 'complete', 'refunded', 'partially_refunded', 'revoked', 'on_hold' ];
		}
	}

	if ( ! function_exists( 'edd_get_complete_order_statuses' ) ) {
		function edd_get_complete_order_statuses( $include_labels = false ): array {
			return [ 'publish', 'complete', 'completed', 'partially_refunded', 'revoked', 'refunded' ];
		}
	}

	if ( ! function_exists( 'edd_get_deliverable_order_item_statuses' ) ) {
		function edd_get_deliverable_order_item_statuses(): array {
			return [ 'complete', 'partially_refunded' ];
		}
	}

	/*
	 * Customers and orders.
	 */
	if ( ! function_exists( 'edd_get_customer' ) ) {
		function edd_get_customer( $customer_id ) {
			return $GLOBALS['sugarcommerce_edd_conditions']['customers'][ (int) $customer_id ] ?? false;
		}
	}

	if ( ! function_exists( 'edd_get_customer_by' ) ) {
		function edd_get_customer_by( $field = '', $value = '' ) {
			foreach ( $GLOBALS['sugarcommerce_edd_conditions']['customers'] as $customer ) {
				if ( (string) ( $customer->{$field} ?? '' ) === (string) $value ) {
					return $customer;
				}
			}

			return false;
		}
	}

	if ( ! function_exists( 'edd_get_order' ) ) {
		function edd_get_order( $order_id ) {
			return $GLOBALS['sugarcommerce_edd_conditions']['orders'][ (int) $order_id ] ?? false;
		}
	}

	if ( ! function_exists( 'edd_get_orders' ) ) {
		function edd_get_orders( $args = [] ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $args ], [] );
		}
	}

	if ( ! function_exists( 'edd_get_order_items' ) ) {
		function edd_get_order_items( $args = [] ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $args ], [] );
		}
	}

	if ( ! function_exists( 'edd_get_order_meta' ) ) {
		function edd_get_order_meta( $order_id, $key = '', $single = false ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $order_id, $key, $single ], '' );
		}
	}

	if ( ! function_exists( 'edd_count_orders' ) ) {
		function edd_count_orders( $args = [] ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $args ], 0 );
		}
	}

	if ( ! function_exists( 'edd_get_order_counts' ) ) {
		function edd_get_order_counts( $args = [] ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $args ], [ 'total' => 0 ] );
		}
	}

	if ( ! function_exists( 'edd_count_file_download_logs' ) ) {
		function edd_count_file_download_logs( $args = [] ) {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [ $args ], 0 );
		}
	}

	if ( ! function_exists( 'edd_get_cart_discounts' ) ) {
		function edd_get_cart_discounts() {
			return sugarcommerce_edd_conditions_call( __FUNCTION__, [], false );
		}
	}

	/*
	 * EDD Commissions, with the signatures and defaults EDDC has.
	 */
	if ( ! function_exists( 'eddc_get_commission' ) ) {
		/**
		 * The commission, or false for a missing row, as EDDC answers.
		 */
		function eddc_get_commission( $commission = null ) {
			return $GLOBALS['sugarcommerce_edd_conditions']['commissions'][ (int) $commission ] ?? false;
		}
	}

	if ( ! function_exists( 'eddc_count_user_commissions' ) ) {
		/**
		 * Unpaid commissions unless a status, or a list of them, is given.
		 */
		function eddc_count_user_commissions( $user_id = false, $status = 'unpaid' ) {
			$statuses = (array) $status;
			$earned   = $GLOBALS['sugarcommerce_edd_conditions']['earned'][ (int) $user_id ] ?? [];

			return count( array_filter( $earned, static fn( string $s ): bool => in_array( $s, $statuses, true ) ) );
		}
	}

	if ( ! function_exists( 'eddc_get_recipient_rate' ) ) {
		/**
		 * A download's rate is not modelled: with a user, their own rate, then
		 * the default of 10.
		 */
		function eddc_get_recipient_rate( $download_id = 0, $user_id = 0 ) {
			$rate = $user_id ? ( $GLOBALS['sugarcommerce_edd_conditions']['rates'][ (int) $user_id ] ?? null ) : null;

			return (float) ( $rate ?? 10 );
		}
	}
}

namespace EDD {

	if ( ! class_exists( 'EDD\Stats' ) ) {
		/**
		 * Records the query it is built with and each calculation asked of it.
		 */
		class Stats {

			/**
			 * @param array $query Query vars.
			 */
			public function __construct( public array $query = [] ) {}

			/**
			 * @param string $name Calculation.
			 * @param array  $args Arguments.
			 *
			 * @return int
			 */
			public function __call( string $name, array $args ) {
				return \sugarcommerce_edd_conditions_call( 'EDD\Stats::' . $name, [ $this->query ], 0 );
			}
		}
	}
}

namespace EDD\Reports {

	if ( ! function_exists( 'EDD\Reports\get_dates_filter_options' ) ) {
		function get_dates_filter_options(): array {
			return [
				'today'      => 'Today',
				'this_month' => 'Month to Date',
				'last_month' => 'Last Month',
			];
		}
	}

	if ( ! function_exists( 'EDD\Reports\parse_dates_for_range' ) ) {
		/**
		 * Every preset is the same fixed pair of UTC dates.
		 */
		function parse_dates_for_range( $range = null, $date = 'now', $convert_to_utc = true ): array {
			$utc = new \DateTimeZone( 'UTC' );

			return [
				'start' => new \DateTimeImmutable( '2026-12-01 00:00:00', $utc ),
				'end'   => new \DateTimeImmutable( '2026-12-19 23:59:59', $utc ),
				'range' => $range,
			];
		}
	}
}

namespace EDD\Orders {

	if ( ! class_exists( 'EDD\Orders\Order' ) ) {
		/**
		 * An order: its columns, and the items, discounts and address its
		 * methods hand back.
		 */
		class Order {

			/** @var int */
			public int $id = 0;

			/** @var string */
			public string $status = 'complete';

			/** @var int */
			public int $customer_id = 0;

			/** @var float */
			public float $total = 0.0;

			/** @var array */
			public array $items = [];

			/** @var array */
			public array $discounts = [];

			/** @var object|null */
			public ?object $address = null;

			/**
			 * @param array $columns Property => value.
			 */
			public function __construct( array $columns = [] ) {
				foreach ( $columns as $key => $value ) {
					$this->{$key} = $value;
				}
			}

			/** @return array */
			public function get_items() {
				return $this->items;
			}

			/** @return array */
			public function get_discounts() {
				return $this->discounts;
			}

			/** @return object|false */
			public function get_address() {
				return $this->address ?? false;
			}
		}
	}
}

namespace SugarCommerce\EDD\Tests\Doubles\Conditions {

	/**
	 * An EDD customer with the columns the readers use.
	 */
	final class Customer extends \EDD_Customer {

		/** @var int */
		public int $user_id = 0;

		/** @var string */
		public string $email = '';

		/** @var int */
		public int $purchase_count = 0;

		/** @var float */
		public float $purchase_value = 0.0;

		/** @var int[] What get_order_ids() answers. */
		public array $order_ids = [];

		/**
		 * @param int   $id      Customer id.
		 * @param array $columns Property => value.
		 */
		public function __construct( int $id, array $columns = [] ) {
			parent::__construct( $id );

			foreach ( $columns as $key => $value ) {
				$this->{$key} = $value;
			}
		}

		/**
		 * @param array $statuses Statuses.
		 *
		 * @return int[]
		 */
		public function get_order_ids( $statuses = [] ): array {
			return $this->order_ids;
		}
	}
}

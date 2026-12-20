<?php
/**
 * EDD's discount functions and the WordPress ones CustomerCodes uses, kept
 * in $GLOBALS['sugarcommerce_edd_discounts'] (discounts by id, meta by
 * discount id). Customers come from conditions.php's double.
 *
 * @package SugarCommerce\EDD\Tests
 */

declare( strict_types=1 );

namespace {

	require_once __DIR__ . '/conditions.php';

	/**
	 * Empty the discounts.
	 */
	function sugarcommerce_edd_discounts_reset(): void {
		$GLOBALS['sugarcommerce_edd_discounts'] = [
			'items'  => [],
			'meta'   => [],
			'errors' => [],
			'users'  => [],
		];
	}

	sugarcommerce_edd_discounts_reset();

	if ( ! function_exists( 'edd_add_discount' ) ) {
		function edd_add_discount( $data = [] ) {
			$id = count( $GLOBALS['sugarcommerce_edd_discounts']['items'] ) + 1;

			$GLOBALS['sugarcommerce_edd_discounts']['items'][ $id ] = (object) array_merge( [ 'id' => $id, 'use_count' => 0 ], $data );

			return $id;
		}
	}

	if ( ! function_exists( 'edd_get_discount' ) ) {
		function edd_get_discount( $id = 0 ) {
			return $GLOBALS['sugarcommerce_edd_discounts']['items'][ (int) $id ] ?? false;
		}
	}

	if ( ! function_exists( 'edd_get_discount_by_code' ) ) {
		function edd_get_discount_by_code( $code = '' ) {
			foreach ( $GLOBALS['sugarcommerce_edd_discounts']['items'] as $discount ) {
				if ( strtolower( (string) $discount->code ) === strtolower( (string) $code ) ) {
					return $discount;
				}
			}

			return false;
		}
	}

	if ( ! function_exists( 'edd_update_discount' ) ) {
		function edd_update_discount( $id = 0, $data = [] ) {
			$discount = edd_get_discount( $id );

			if ( ! $discount ) {
				return false;
			}

			foreach ( $data as $key => $value ) {
				$discount->{$key} = $value;
			}

			return true;
		}
	}

	if ( ! function_exists( 'edd_add_adjustment_meta' ) ) {
		function edd_add_adjustment_meta( $id, $key, $value, $unique = false ) {
			$GLOBALS['sugarcommerce_edd_discounts']['meta'][ (int) $id ][ $key ] = $value;

			return true;
		}
	}

	if ( ! function_exists( 'edd_get_adjustment_meta' ) ) {
		function edd_get_adjustment_meta( $id, $key = '', $single = false ) {
			return $GLOBALS['sugarcommerce_edd_discounts']['meta'][ (int) $id ][ $key ] ?? '';
		}
	}

	if ( ! function_exists( 'edd_set_error' ) ) {
		function edd_set_error( $id, $message ) {
			$GLOBALS['sugarcommerce_edd_discounts']['errors'][ $id ] = $message;
		}
	}

	if ( ! function_exists( 'edd_currency_filter' ) ) {
		function edd_currency_filter( $amount = '' ) {
			return '$' . $amount;
		}
	}

	if ( ! function_exists( 'edd_format_amount' ) ) {
		function edd_format_amount( $amount ) {
			return number_format( (float) $amount, 2 );
		}
	}

	if ( ! function_exists( 'number_format_i18n' ) ) {
		function number_format_i18n( $number, $decimals = 0 ) {
			return number_format( (float) $number, (int) $decimals );
		}
	}

	if ( ! function_exists( 'is_email' ) ) {
		function is_email( $email ) {
			return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
		}
	}

	if ( ! function_exists( 'absint' ) ) {
		function absint( $value ) {
			return abs( (int) $value );
		}
	}

	if ( ! function_exists( 'get_userdata' ) ) {
		function get_userdata( $id ) {
			return $GLOBALS['sugarcommerce_edd_discounts']['users'][ (int) $id ] ?? false;
		}
	}

	if ( ! function_exists( 'wp_timezone' ) ) {
		function wp_timezone() {
			return new DateTimeZone( 'Europe/London' );
		}
	}

	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) {
			return 'date_format' === $name ? 'Y-m-d' : $default;
		}
	}
}

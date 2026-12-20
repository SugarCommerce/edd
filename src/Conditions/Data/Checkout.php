<?php
/**
 * EDD Checkout Helper
 *
 * Provides checkout-related utilities for EDD conditions.
 *
 * @package     SugarCommerce\EDD\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Conditions\Data;

use SugarCommerce\Conditions\Helpers\Address;

/**
 * Class Checkout
 *
 * Checkout utilities for EDD conditions.
 */
class Checkout {

	/** -------------------------------------------------------------------------
	 * Payment Methods
	 * ------------------------------------------------------------------------ */

	/**
	 * Get the selected payment gateway.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_gateway( array $args ): string {
		$gateway = self::posted( $args, [ 'edd-gateway' ] );

		if ( '' !== $gateway ) {
			return $gateway;
		}

		if ( ! function_exists( 'edd_get_chosen_gateway' ) ) {
			return '';
		}

		return edd_get_chosen_gateway();
	}

	/** -------------------------------------------------------------------------
	 * Customer Methods
	 * ------------------------------------------------------------------------ */

	/**
	 * Get the checkout email.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_email( array $args ): string {
		return self::posted( $args, [
			'edd_email',
			'edd-email',
		] );
	}

	/**
	 * Get the checkout first name.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_first_name( array $args ): string {
		return self::posted( $args, [
			'edd_first',
			'edd-first',
		] );
	}

	/**
	 * Get the checkout last name.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_last_name( array $args ): string {
		return self::posted( $args, [
			'edd_last',
			'edd-last',
		] );
	}

	/** -------------------------------------------------------------------------
	 * Address Methods
	 * ------------------------------------------------------------------------ */

	/**
	 * Get the billing country.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_country( array $args ): string {
		return self::posted( $args, [
			'billing_country',
			'edd_address.country',
			'card_country',
		] );
	}

	/**
	 * Get the billing region/state.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_region( array $args ): string {
		return self::posted( $args, [
			'card_state',
			'billing_state',
			'edd_address.state',
		] );
	}

	/**
	 * Get the billing city.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_city( array $args ): string {
		return self::posted( $args, [
			'card_city',
			'billing_city',
			'edd_address.city',
		] );
	}

	/**
	 * Get the billing postal/zip code.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_postcode( array $args ): string {
		return self::posted( $args, [
			'card_zip',
			'billing_zip',
			'edd_address.zip',
		] );
	}

	/**
	 * Get the first line of the billing address.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_address( array $args ): string {
		return self::posted( $args, [
			'card_address',
			'edd_address.line1',
			'billing_address_1',
		] );
	}

	/**
	 * Get the second line of the billing address.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 */
	public static function get_address_2( array $args ): string {
		return self::posted( $args, [
			'card_address_2',
			'edd_address.line2',
			'billing_address_2',
		] );
	}

	/**
	 * The discount codes applied to the cart, as EDD holds them.
	 *
	 * Not the posted discount field: EDD's checkout applies a code as it is
	 * entered and empties the field, so the form rarely carried one, and a
	 * code typed but never applied is one EDD itself refuses or applies on
	 * submit. More than one code, where the store allows it, reads as one
	 * comma-separated string.
	 *
	 * @return string
	 */
	public static function get_discount_code(): string {
		if ( ! function_exists( 'edd_get_cart_discounts' ) ) {
			return '';
		}

		return implode( ', ', array_filter( array_map( 'strval', (array) edd_get_cart_discounts() ) ) );
	}

	/**
	 * Whether a discount code is applied at checkout.
	 *
	 * @return bool
	 */
	public static function has_discount_code(): bool {
		return '' !== self::get_discount_code();
	}

	/**
	 * One posted checkout value, as a clean string.
	 *
	 * The form is the shopper's to fill in, and a shopper who submits
	 * `edd_email[]=x` used to make every helper here throw a TypeError --
	 * a way to knock the whole rule set out from the checkout page. An array
	 * is no value, and a string is unslashed and sanitized like any other
	 * request field.
	 *
	 * The key EDD itself saves the order from goes first in every list. With
	 * another name ahead of it, a shopper could add that one to the form and
	 * be judged by an address the order never had.
	 *
	 * @param array    $args The condition arguments.
	 * @param string[] $keys The posted keys to try, in order.
	 *
	 * @return string
	 */
	private static function posted( array $args, array $keys ): string {
		$posted = (array) ( $args['posted'] ?? [] );
		$value  = '';

		// The first key with a value; `edd_address.country` also reads
		// `edd_address[country]`.
		foreach ( $keys as $key ) {
			$found = $posted[ $key ] ?? null;

			if ( null === $found ) {
				$found = $posted;

				foreach ( explode( '.', $key ) as $segment ) {
					$found = is_array( $found ) ? ( $found[ $segment ] ?? null ) : null;
				}
			}

			if ( null !== $found ) {
				$value = $found;
				break;
			}
		}

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( (string) $value ) );
	}

	/** -------------------------------------------------------------------------
	 * Form heuristics
	 * ------------------------------------------------------------------------ */

	/**
	 * Whether the billing address is a post office box.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool
	 */
	public static function is_po_box( array $args ): bool {
		return Address::is_po_box( self::get_address( $args ) );
	}

	/**
	 * Whether the billing address carries a street number.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool|null Null when the form has no address.
	 */
	public static function has_street_number( array $args ): ?bool {
		$address = self::get_address( $args );

		return '' === $address ? null : Address::has_street_number( $address );
	}

	/**
	 * Whether the first and last names are the same word.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool
	 */
	public static function names_identical( array $args ): bool {
		return Address::names_identical( self::get_first_name( $args ), self::get_last_name( $args ) );
	}

	/**
	 * Whether the name typed appears in the email typed.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool|null Null when the form has no name or no email.
	 */
	public static function name_matches_email( array $args ): ?bool {
		$first = self::get_first_name( $args );
		$last  = self::get_last_name( $args );
		$email = self::get_email( $args );

		if ( '' === $email || ( '' === $first && '' === $last ) ) {
			return null;
		}

		return Address::name_matches_email( $first, $last, $email );
	}
}

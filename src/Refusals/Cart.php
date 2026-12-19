<?php
/**
 * What the buyer was trying to buy, and who they said they were.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

defined( 'ABSPATH' ) || exit;

/**
 * The cart as it stood at a refused checkout, and the products' names for a
 * page of entries.
 *
 * Read from EDD's session cart, not from the posted form: the form carries
 * no prices, and the cart is what EDD would have charged.
 *
 * @since 1.0.0
 */
final class Cart {

	/**
	 * The cart now: its total, its currency and its lines.
	 *
	 * @return array{total: float, currency: string, products: array<int, array{id: int, price_id: int|null, quantity: int}>}
	 * @since 1.0.0
	 */
	public static function snapshot(): array {
		return [
			'total'    => function_exists( 'edd_get_cart_total' ) ? (float) edd_get_cart_total() : 0.0,
			'currency' => function_exists( 'edd_get_currency' ) ? (string) edd_get_currency() : '',
			'products' => self::clean_items( function_exists( 'edd_get_cart_contents' ) ? (array) edd_get_cart_contents() : [] ),
		];
	}

	/**
	 * Cart lines, or stored ones, as `id`, `price_id` and `quantity`.
	 *
	 * Takes EDD's cart shape (`options.price_id`) and the stored one
	 * (`price_id`), and drops anything without a product id.
	 *
	 * @param array<int|string, mixed> $items Lines.
	 *
	 * @return array<int, array{id: int, price_id: int|null, quantity: int}>
	 * @since 1.0.0
	 */
	public static function clean_items( array $items ): array {
		$lines = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id = absint( $item['id'] ?? 0 );

			if ( $id < 1 ) {
				continue;
			}

			$price = $item['price_id'] ?? ( is_array( $item['options'] ?? null ) ? ( $item['options']['price_id'] ?? null ) : null );

			$lines[] = [
				'id'       => $id,
				'price_id' => is_numeric( $price ) ? (int) $price : null,
				'quantity' => max( 1, absint( $item['quantity'] ?? 1 ) ),
			];
		}

		return $lines;
	}

	/**
	 * The email address a checkout can be put down to.
	 *
	 * What was typed into the form, or the signed-in account's. Never
	 * anything else: this is what a personal data request finds the
	 * entry by.
	 *
	 * @param array<string, mixed> $posted The posted checkout data.
	 *
	 * @return string A valid address, or ''.
	 * @since 1.0.0
	 */
	public static function email( array $posted ): string {
		$email = sanitize_email( trim( (string) ( $posted['edd_email'] ?? '' ) ) );

		if ( '' === $email && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$email = (string) $user->user_email;
		}

		return is_email( $email ) ? strtolower( $email ) : '';
	}

	/**
	 * Read every product a page of entries names, in one query.
	 *
	 * The posts and their meta (a variable price's name is in it), so
	 * naming them afterwards reads only what is in memory.
	 *
	 * @param Entry[] $entries A page of entries.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function prime( array $entries ): void {
		$ids = [];

		foreach ( $entries as $entry ) {
			foreach ( $entry->products() as $line ) {
				$ids[ $line['id'] ] = $line['id'];
			}
		}

		if ( [] !== $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( $ids ), false, true );
		}
	}

	/**
	 * An entry's products, as names: "Drum Kit (Pro) × 2".
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public static function names( Entry $entry ): array {
		$names = [];

		foreach ( $entry->products() as $line ) {
			$name = (string) get_the_title( $line['id'] );

			if ( '' === $name ) {
				/* translators: %d: a product's id. */
				$name = sprintf( __( 'Product #%d', 'sugarcommerce' ), $line['id'] );
			}

			if ( null !== $line['price_id'] && function_exists( 'edd_get_price_option_name' ) ) {
				$option = (string) edd_get_price_option_name( $line['id'], $line['price_id'] );

				if ( '' !== $option ) {
					$name .= ' (' . $option . ')';
				}
			}

			if ( $line['quantity'] > 1 ) {
				$name .= ' × ' . number_format_i18n( $line['quantity'] );
			}

			$names[] = $name;
		}

		return $names;
	}

	/**
	 * An entry's total in its own currency, as EDD writes money.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public static function total( Entry $entry ): string {
		if ( ! function_exists( 'edd_currency_filter' ) || ! function_exists( 'edd_format_amount' ) ) {
			return number_format_i18n( $entry->total(), 2 );
		}

		$currency = '' !== $entry->currency() ? $entry->currency() : '';

		return html_entity_decode( (string) edd_currency_filter( edd_format_amount( $entry->total(), true, $currency ), $currency ), ENT_QUOTES, 'UTF-8' );
	}
}

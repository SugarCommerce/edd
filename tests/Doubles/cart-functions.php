<?php
/**
 * The EDD cart and the term lookup, as far as the cart conditions read them.
 *
 * `$GLOBALS['sugarcommerce_edd_cart']` holds the cart's lines;
 * `$GLOBALS['sugarcommerce_edd_terms']` maps product id => term ids; each call
 * to wp_get_object_terms() is recorded in `sugarcommerce_edd_term_calls`.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

if ( ! function_exists( 'edd_get_cart_contents' ) ) {
	/**
	 * The cart's lines.
	 *
	 * @return array
	 */
	function edd_get_cart_contents(): array {
		return $GLOBALS['sugarcommerce_edd_cart'] ?? [];
	}
}

if ( ! function_exists( 'wp_get_object_terms' ) ) {
	/**
	 * The terms of one or more objects, as ids.
	 *
	 * @param int|int[] $object_ids Object ids.
	 * @param string    $taxonomy   Taxonomy.
	 * @param array     $args       Arguments.
	 *
	 * @return int[]
	 */
	function wp_get_object_terms( $object_ids, $taxonomy, $args = [] ): array {
		$GLOBALS['sugarcommerce_edd_term_calls'][] = (array) $object_ids;

		$terms = [];

		foreach ( (array) $object_ids as $id ) {
			$terms = array_merge( $terms, $GLOBALS['sugarcommerce_edd_terms'][ $id ] ?? [] );
		}

		return $terms;
	}
}

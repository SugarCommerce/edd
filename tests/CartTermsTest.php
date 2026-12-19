<?php
/**
 * The cart's categories and tags, read once for the whole cart.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests;

use SugarCommerce\EDD\Conditions\Data\Cart;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Doubles/cart-functions.php';

/**
 * Class CartTermsTest
 */
final class CartTermsTest extends TestCase {

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['sugarcommerce_edd_cart'], $GLOBALS['sugarcommerce_edd_terms'], $GLOBALS['sugarcommerce_edd_term_calls'] );
		parent::tearDown();
	}

	/**
	 * Twelve lines are one lookup, and each term id comes back once.
	 */
	public function test_a_cart_is_one_lookup(): void {
		$GLOBALS['sugarcommerce_edd_cart']  = array_map( static fn( int $id ): array => [ 'id' => $id ], range( 1, 12 ) );
		$GLOBALS['sugarcommerce_edd_terms'] = [
			1 => [ 5, 6 ],
			2 => [ 6 ],
			9 => [ 7 ],
		];

		$this->assertSame( [ 5, 6, 7 ], Cart::get_term_ids( 'download_category' ) );
		$this->assertCount( 1, $GLOBALS['sugarcommerce_edd_term_calls'] );
		$this->assertSame( range( 1, 12 ), $GLOBALS['sugarcommerce_edd_term_calls'][0] );
	}

	/**
	 * An empty cart asks nothing.
	 */
	public function test_an_empty_cart_asks_nothing(): void {
		$GLOBALS['sugarcommerce_edd_cart'] = [];

		$this->assertSame( [], Cart::get_term_ids( 'download_category' ) );
		$this->assertArrayNotHasKey( 'sugarcommerce_edd_term_calls', $GLOBALS );
	}
}

<?php
/**
 * The cart, the email and the products' names.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Tests\Refusals;

use SugarCommerce\EDD\Refusals\Cart;
use SugarCommerce\EDD\Refusals\Entry;

final class CartTest extends TestCase {

	public function test_lines_keep_their_product_price_and_quantity_and_drop_junk(): void {
		$lines = Cart::clean_items(
			[
				[ 'id' => '4', 'options' => [ 'price_id' => '2' ], 'quantity' => '3' ],
				[ 'id' => 5, 'price_id' => null ],
				[ 'id' => 'x' ],
				'junk',
			]
		);

		$this->assertSame(
			[
				[ 'id' => 4, 'price_id' => 2, 'quantity' => 3 ],
				[ 'id' => 5, 'price_id' => null, 'quantity' => 1 ],
			],
			$lines
		);
	}

	public function test_names_say_the_price_option_and_quantity(): void {
		$GLOBALS['refusals_posts'][4] = 'Vocal Pack';

		$entry = new Entry( 1, '', 'blocked', 'DE', '', 0, [ 'products' => [ [ 'id' => 4, 'price_id' => 1, 'quantity' => 2 ], [ 'id' => 8 ] ] ] );

		$this->assertSame( [ 'Vocal Pack (Pro) × 2', 'Product #8' ], Cart::names( $entry ) );
	}

	public function test_a_total_is_written_as_edd_writes_money_in_the_entry_s_currency(): void {
		$entry = new Entry( 1, '', 'blocked', 'DE', '', 0, [ 'total' => 1234.5, 'currency' => 'EUR' ] );

		$this->assertSame( '€1,234.50', Cart::total( $entry ) );
	}
}

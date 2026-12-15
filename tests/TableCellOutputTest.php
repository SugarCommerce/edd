<?php
/**
 * What a download-table cell prints.
 *
 * A display_callback returns markup of its own, and the cell goes out through
 * wp_kses_post(): the links, badges and data attributes the EDD plugins put in
 * their cells survive (quick edit reads the data attributes), script does not.
 *
 * @package ArrayPress\EDD\Register
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register\Tests;

use ArrayPress\EDD\Register\Tables\Downloads;
use PHPUnit\Framework\TestCase;

/**
 * Class TableCellOutputTest
 */
final class TableCellOutputTest extends TestCase {

	/**
	 * Print one cell of a column whose callback returns the given markup.
	 *
	 * @param string $markup What the callback returns.
	 *
	 * @return string
	 */
	private function cell( string $markup ): string {
		$column = 'cell_output_' . md5( $markup );
		$table  = new Downloads(
			[
				$column => [
					'label'            => 'Cell',
					'display_callback' => static fn() => $markup,
				],
			]
		);

		ob_start();
		$table->render_column_content_wrapper( $column, 1 );

		return (string) ob_get_clean();
	}

	public function test_callback_markup_and_data_attributes_survive(): void {
		$markup = '<span data-sale_price="9.99"><a href="https://example.com/">Sale</a></span>';

		$this->assertSame( $markup, $this->cell( $markup ) );
	}

	public function test_script_from_a_callback_is_not_printed(): void {
		$this->assertSame( '<strong>1</strong>', $this->cell( '<strong>1</strong><script>alert(1)</script>' ) );
	}
}

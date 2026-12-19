<?php
/**
 * EDD's form controls (EDD\HTML), as far as the export fields use them.
 *
 * Each control records its class and the arguments it was built with in
 * `$GLOBALS['sugarcommerce_edd_html']`, and get() returns a marker naming it.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace EDD\HTML;

if ( ! class_exists( Base::class ) ) {
	/**
	 * Every control: kept arguments, and a marker for markup.
	 */
	abstract class Base {

		/**
		 * The arguments it was built with.
		 *
		 * @var array
		 */
		public array $args;

		/**
		 * Record the control.
		 *
		 * @param array $args Arguments.
		 */
		public function __construct( array $args = [] ) {
			$this->args = $args;

			$GLOBALS['sugarcommerce_edd_html'][] = [ static::class, $args ];
		}

		/**
		 * A marker naming the control.
		 *
		 * @return string
		 */
		public function get() {
			return '<' . static::class . '>';
		}
	}

	/** EDD's from and to dates. */
	class FromTo extends Base {}

	/** EDD's select. */
	class Select extends Base {}

	/** EDD's product search. */
	class ProductSelect extends Select {}

	/** EDD's discount codes. */
	class DiscountSelect extends Select {}

	/** EDD's countries. */
	class CountrySelect extends Select {}

	/** EDD's regions. */
	class RegionSelect extends Select {}
}

<?php
/**
 * A stand-in for EDD's legacy batch export base class.
 *
 * Only what the callback processor uses: the step, and can_export() as EDD
 * writes it -- the export_shop_reports capability, through the
 * edd_export_capability filter.
 *
 * @package ArrayPress\EDD\Register
 */

declare( strict_types=1 );

if ( ! class_exists( 'EDD_Batch_Export' ) ) {
	/**
	 * Class EDD_Batch_Export
	 */
	class EDD_Batch_Export {

		/**
		 * The step being processed.
		 *
		 * @var int
		 */
		public $step;

		/**
		 * Whether this is a recount.
		 *
		 * @var bool
		 */
		public $is_recount = false;

		/**
		 * Start date.
		 *
		 * @var string
		 */
		public $start = '';

		/**
		 * End date.
		 *
		 * @var string
		 */
		public $end = '';

		/**
		 * Constructor.
		 *
		 * @param int $step The step.
		 */
		public function __construct( $step = 1 ) {
			$this->step = $step;
		}

		/**
		 * Whether the current user may run it, as EDD decides.
		 *
		 * @return bool
		 */
		public function can_export() {
			return (bool) apply_filters( 'edd_export_capability', current_user_can( 'export_shop_reports' ) );
		}
	}
}

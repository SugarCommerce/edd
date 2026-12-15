<?php
/**
 * Helper functions for EDD Recount Tools registration
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2024, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 */

declare( strict_types=1 );

// return, not exit: this is a Composer `files` entry, and ending the process
// here would end phpunit or phpcs with status 0 and no output.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

use ArrayPress\EDD\Register\RecountTools;

if ( ! function_exists( 'edd_register_recount_tools' ) ) :
	/**
	 * Register custom recount tools for EDD.
	 *
	 * @param array $tools An associative array of custom recount tools.
	 *
	 * @return RecountTools|WP_Error
	 */
	function edd_register_recount_tools( array $tools ) {
		static $manager = null;

		if ( null === $manager ) {
			$manager = new RecountTools();
		}

		$result = $manager->register( $tools );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $manager;
	}
endif;

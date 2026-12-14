<?php
/**
 * Helper functions for EDD store settings sections
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 */

declare( strict_types=1 );

// return, not exit: this is a Composer `files` entry, and ending the process
// here would end phpunit or phpcs with status 0 and no output.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

use ArrayPress\EDD\Register\Settings;

if ( ! function_exists( 'edd_register_custom_settings_section' ) ) :
	/**
	 * Add a section of fields to an EDD store settings tab.
	 *
	 * Call on plugins_loaded or init. See ArrayPress\EDD\Register\Settings.
	 *
	 * Example usage:
	 * ```php
	 * edd_register_custom_settings_section(
	 *     'emails',
	 *     'contact_form',
	 *     __( 'Contact Form', 'my-plugin' ),
	 *     [
	 *         'contact_form_rate_limit' => [
	 *             'name' => __( 'Messages per hour', 'my-plugin' ),
	 *             'type' => 'number',
	 *             'min'  => 0,
	 *             'std'  => 5,
	 *         ],
	 *     ]
	 * );
	 * ```
	 *
	 * @param string $tab     The tab's id, e.g. `emails`.
	 * @param string $section The section's id on that tab.
	 * @param string $label   The section's name, shown on the tab.
	 * @param array  $fields  EDD setting fields, keyed by setting id.
	 * @param array  $options Optional. `sanitize` (section-wide callable) and `priority`.
	 *
	 * @return Settings|WP_Error
	 */
	function edd_register_custom_settings_section( string $tab, string $section, string $label, array $fields, array $options = [] ) {
		return Settings::register( $tab, $section, $label, $fields, $options );
	}
endif;

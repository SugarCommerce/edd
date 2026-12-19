<?php
/**
 * Tools added to EDD's Tools > Recount Stats
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2024, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

/**
 * Class RecountTools
 *
 * EDD's Recount Stats box runs a batch class, a step at a time, chosen from
 * its dropdown. A plugin's tool is one more choice there: its option, the
 * line describing it, and its class's file loaded when EDD is asked for it.
 *
 *     RecountTools::register( [
 *         'recount-rule-stats' => [
 *             'class'       => 'My_Plugin_Recount_Rule_Stats', // Extends EDD's batch export.
 *             'file'        => __DIR__ . '/class-recount-rule-stats.php',
 *             'label'       => __( 'Recount Rule Stats', 'my-plugin' ),
 *             'description' => __( 'Recounts the orders each rule applied to.', 'my-plugin' ),
 *         ],
 *     ] );
 *
 * The class has no namespace: EDD posts its name back from the form, and a
 * backslash does not survive the trip.
 */
final class RecountTools {

	/**
	 * The tools, by key.
	 *
	 * @var array<string, array{class: string, file: string, label: string, description?: string}>
	 */
	private static array $tools = [];

	/**
	 * Whether the hooks are added.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Add tools to the Recount Stats dropdown.
	 *
	 * Each tool, by its key: `class` (the batch class), `file` (the full
	 * path of the file that declares it) and `label` (its choice in the
	 * dropdown) are required; `description` is shown when it is chosen and
	 * may hold simple markup.
	 *
	 * @param array<string, array<string, string>> $tools The tools, by key.
	 *
	 * @return void
	 */
	public static function register( array $tools ): void {
		foreach ( $tools as $key => $tool ) {
			if ( '' === (string) $key || empty( $tool['class'] ) || empty( $tool['file'] ) || empty( $tool['label'] ) ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html(
						sprintf(
							/* translators: %s: the tool's key, e.g. "recount-rule-stats". */
							__( 'The recount tool "%s" needs a class, a file and a label.', 'sugarcommerce' ),
							$key
						)
					),
					'1.0.0'
				);

				continue;
			}

			self::$tools[ (string) $key ] = array_intersect_key( $tool, array_flip( [ 'class', 'file', 'label', 'description' ] ) );
		}

		if ( [] !== self::$tools && ! self::$hooked ) {
			self::$hooked = true;

			add_action( 'edd_recount_tool_options', [ self::class, 'render_options' ] );
			add_action( 'edd_recount_tool_descriptions', [ self::class, 'render_descriptions' ] );
			add_action( 'edd_batch_export_class_include', [ self::class, 'load' ] );
		}
	}

	/**
	 * Each tool's choice in the dropdown, marked up as EDD marks its own:
	 * the key in data-type, the class as the value.
	 *
	 * @return void
	 */
	public static function render_options(): void {
		foreach ( self::$tools as $key => $tool ) {
			printf(
				'<option data-type="%1$s" value="%2$s">%3$s</option>',
				esc_attr( $key ),
				esc_attr( $tool['class'] ),
				esc_html( $tool['label'] )
			);
		}
	}

	/**
	 * Each tool's description, which EDD shows when its choice is made.
	 *
	 * @return void
	 */
	public static function render_descriptions(): void {
		foreach ( self::$tools as $key => $tool ) {
			if ( ! empty( $tool['description'] ) ) {
				printf(
					'<span id="%1$s">%2$s</span>',
					esc_attr( $key ),
					wp_kses_post( $tool['description'] )
				);
			}
		}
	}

	/**
	 * Load a tool's class when EDD is asked to run it.
	 *
	 * @param mixed $class_name The class EDD was asked for.
	 *
	 * @return void
	 */
	public static function load( $class_name ): void {
		foreach ( self::$tools as $tool ) {
			if ( $tool['class'] === $class_name && file_exists( $tool['file'] ) ) {
				require_once $tool['file'];

				return;
			}
		}
	}

	/**
	 * Forget every tool (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$tools  = [];
		self::$hooked = false;
	}
}

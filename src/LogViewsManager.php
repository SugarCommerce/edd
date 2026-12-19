<?php
/**
 * EDD Custom Log Views Library
 *
 * A library for easily registering custom log views in Easy Digital Downloads.
 *
 * @package     SugarCommerce\EDD\LogViews
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

namespace SugarCommerce\EDD;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class LogViewsManager
 *
 * Manages registration and display of custom log views in Easy Digital Downloads.
 *
 * @since 1.0.0
 */
class LogViewsManager {

	/**
	 * Registered views
	 *
	 * @var array
	 * @since 1.0.0
	 */
	private array $views = [];

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_filter( 'edd_log_views', array( $this, 'register_views_with_edd' ) );
	}

	/**
	 * Register a custom log view.
	 *
	 * @param array $args       {
	 *                          Arguments for registering a log view.
	 *
	 * @type string $id         Required. Unique identifier for the log view.
	 * @type string $title      Required. Title displayed in the log views menu.
	 * @type string $class_name Required. Fully qualified name of the list table class.
	 * @type string $file       Required. Path to the class file relative to base_path.
	 * @type string $capability Optional. Required capability to view logs. Default 'view_shop_reports'.
	 * @type string $base_path  Optional. Base path for class file. Defaults to dirname($file).
	 *                          }
	 *
	 * @return bool True if registered successfully, false otherwise.
	 * @since 1.0.0
	 *
	 */
	public function register( array $args ): bool {
		$defaults = array(
			'id'         => '',
			'title'      => '',
			'class_name' => '',
			'file'       => '',
			'capability' => 'view_shop_reports',
			'base_path'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		// Check required fields
		if ( empty( $args['id'] ) || empty( $args['title'] ) || empty( $args['class_name'] ) || empty( $args['file'] ) ) {
			return false;
		}

		// Store the view configuration
		$this->views[ $args['id'] ] = $args;

		// Register the view handler
		$this->register_handler( $args );

		return true;
	}

	/**
	 * Register views with EDD's log views list.
	 *
	 * @param array $views Existing log views.
	 *
	 * @return array Modified log views.
	 * @since 1.0.0
	 *
	 */
	public function register_views_with_edd( array $views ): array {
		foreach ( $this->views as $id => $view ) {
			$views[ $id ] = $view['title'];
		}

		return $views;
	}

	/**
	 * Register the view handler.
	 *
	 * @param array $args View configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 *
	 */
	private function register_handler( array $args ): void {
		add_action( "edd_logs_view_{$args['id']}", function () use ( $args ) {
			// Check capability
			if ( ! current_user_can( $args['capability'] ) ) {
				return;
			}

			// Include required core files
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
			require_once EDD_PLUGIN_DIR . 'includes/admin/reporting/class-base-logs-list-table.php';

			// Build class file path
			$file_path = ! empty( $args['base_path'] )
				? trailingslashit( $args['base_path'] ) . $args['file']
				: $args['file'];

			// Include the class file
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			}

			// Initialize table class if it exists
			if ( class_exists( $args['class_name'] ) ) {
				self::render( new $args['class_name'](), $args['id'] );
			}
		} );
	}

	/**
	 * Print a log view the way EDD prints its own.
	 *
	 * EDD 3.6.4 moved the page into EDD\Admin\Tools\Logs::render_page() and
	 * later dropped edd_logs_view_page(), the function this used to call, so
	 * opening any registered view was a fatal error. The old function is
	 * only the fallback for an EDD older than the class.
	 *
	 * @param object $logs_table The view's list table.
	 * @param string $id         The view's id.
	 *
	 * @return void
	 */
	public static function render( object $logs_table, string $id ): void {
		if ( is_callable( [ 'EDD\\Admin\\Tools\\Logs', 'render_page' ] ) ) {
			\EDD\Admin\Tools\Logs::render_page( $logs_table, $id );

			return;
		}

		if ( function_exists( 'edd_logs_view_page' ) ) {
			edd_logs_view_page( $logs_table, $id );
		}
	}
}

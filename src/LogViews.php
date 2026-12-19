<?php
/**
 * Views added to EDD's Tools > Logs
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

/**
 * Class LogViews
 *
 * EDD's Tools > Logs tab lists its views in a dropdown and draws the chosen
 * one, a list table, on its own page. A plugin's view is one more in that
 * dropdown, drawn the same way, and held to what EDD holds its own views to:
 *
 *     LogViews::register( [
 *         'id'         => 'my_rule_log',
 *         'title'      => __( 'Rule Log', 'my-plugin' ),
 *         'class_name' => RuleLogTable::class, // Extends EDD_Base_Log_List_Table.
 *         'file'       => __DIR__ . '/RuleLogTable.php',
 *     ] );
 *
 * The table's file is loaded only when the view is drawn, after EDD's base
 * log table, which the table extends.
 */
final class LogViews {

	/**
	 * The views, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $views = [];


	/**
	 * Add a view to Tools > Logs.
	 *
	 * @param array<string, mixed> $view {
	 *     The view.
	 *
	 *     @type string $id         Its slug in the address (`view=`). Required.
	 *     @type string $title      Its name in the dropdown. Required.
	 *     @type string $class_name The list table's class. Required.
	 *     @type string $file       The file that declares the class, relative to `base_path`. Required.
	 *     @type string $base_path  The folder `file` is in. Default '': `file` is a full path.
	 *     @type string $capability Who may see it. Default manage_shop_settings, which the
	 *                              Tools screen and EDD's own log views require.
	 * }
	 *
	 * @return void
	 */
	public static function register( array $view ): void {
		$view = array_merge(
			[
				'base_path'  => '',
				'capability' => 'manage_shop_settings',
			],
			$view
		);

		if ( empty( $view['id'] ) || empty( $view['title'] ) || empty( $view['class_name'] ) || empty( $view['file'] ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'A log view needs an id, a title, a class name and a file.', 'sugarcommerce' ), '1.0.0' );

			return;
		}

		$id = (string) $view['id'];

		self::$views[ $id ] = $view;

		// Adding the same callback again is harmless: WordPress keeps one.
		add_action( "edd_logs_view_{$id}", [ self::class, 'show_current' ] );

		add_filter( 'edd_log_views', [ self::class, 'add_to_list' ] );
	}

	/**
	 * EDD's list of log views, with these.
	 *
	 * @param mixed $views The views so far: titles, by id.
	 *
	 * @return array<string, string>
	 */
	public static function add_to_list( $views ): array {
		$views = (array) $views;

		foreach ( self::$views as $id => $view ) {
			$views[ $id ] = (string) $view['title'];
		}

		return $views;
	}

	/**
	 * Draw the view EDD's Logs screen is showing: its id is in the action's name.
	 *
	 * @return void
	 */
	public static function show_current(): void {
		self::show( substr( (string) current_action(), strlen( 'edd_logs_view_' ) ) );
	}

	/**
	 * Draw a view on EDD's log page.
	 *
	 * Like EDD's own views (EDD\Admin\Tools\Logs::setup()), nothing is drawn
	 * for someone without the capability, or for a request that carries an
	 * `edd-action`: the Tools screen never sends one, so such a request is
	 * EDD's action dispatcher, not the screen.
	 *
	 * @param string $id The view's id.
	 *
	 * @return void
	 */
	public static function show( string $id ): void {
		$view = self::$views[ $id ] ?? null;

		if ( null === $view || ! current_user_can( (string) $view['capability'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- only checked for being there, as EDD does, to refuse.
		if ( ! empty( $_GET['edd-action'] ) || ! empty( $_POST['edd-action'] ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once EDD_PLUGIN_DIR . 'includes/admin/reporting/class-base-logs-list-table.php';

		$file  = '' === (string) $view['base_path'] ? (string) $view['file'] : trailingslashit( (string) $view['base_path'] ) . $view['file'];
		$class = (string) $view['class_name'];

		if ( file_exists( $file ) ) {
			require_once $file;
		}

		if ( class_exists( $class ) ) {
			\EDD\Admin\Tools\Logs::render_page( new $class(), $id );
		}
	}

	/**
	 * Forget every view (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$views  = [];
	}
}

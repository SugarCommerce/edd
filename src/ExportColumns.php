<?php
/**
 * Columns added to the CSV exports EDD already has
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2024, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

use Throwable;

/**
 * Class ExportColumns
 *
 * Each of EDD's CSV exports names its columns through the
 * `edd_export_csv_cols_{type}` filter and its rows through
 * `edd_export_get_data_{type}`. This adds a plugin's columns to both: a
 * heading, and a callback that is given each row's id and returns the cell.
 *
 *     ExportColumns::register( 'orders', [
 *         'gift_note' => [
 *             'label'    => __( 'Gift note', 'my-plugin' ),
 *             'callback' => static fn( $order_id ) => (string) edd_get_order_meta( $order_id, 'gift_note', true ),
 *         ],
 *     ] );
 *
 * A callback that fails leaves its cell empty, and the export goes on.
 */
final class ExportColumns {

	/**
	 * The columns, by export type and then by key.
	 *
	 * @var array<string, array<string, array{label: string, callback: callable, id_field: string}>>
	 */
	private static array $columns = [];

	/**
	 * Add columns to one of EDD's exports.
	 *
	 * @param string                              $type     The export, as EDD names it: `orders`, `customers`, `downloads`…
	 * @param array<string, array<string, mixed>> $columns  The columns, by key: each a `label` and a `callback`,
	 *                                                      given the row's id and returning the cell.
	 * @param string                              $id_field The row's key that holds its id. Default `id`, as in
	 *                                                      EDD's orders and customers exports.
	 *
	 * @return void
	 */
	public static function register( string $type, array $columns, string $id_field = 'id' ): void {
		if ( '' === $type ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'The export type is empty.', 'sugarcommerce' ), '1.0.0' );

			return;
		}

		self::$columns[ $type ] ??= [];

		// Adding the same callback again is harmless: WordPress keeps one.
		add_filter( "edd_export_csv_cols_{$type}", [ self::class, 'add_headings' ] );
		add_filter( "edd_export_get_data_{$type}", [ self::class, 'add_cells' ] );

		foreach ( $columns as $key => $column ) {
			if ( ! isset( $column['label'], $column['callback'] ) || ! is_callable( $column['callback'] ) ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html(
						sprintf(
							/* translators: %s: the column's key, e.g. "gift_note". */
							__( 'The export column "%s" needs a label and a callback.', 'sugarcommerce' ),
							$key
						)
					),
					'1.0.0'
				);

				continue;
			}

			self::$columns[ $type ][ (string) $key ] = [
				'label'    => (string) $column['label'],
				'callback' => $column['callback'],
				'id_field' => $id_field,
			];
		}
	}

	/**
	 * An export's headings, with the added columns after EDD's.
	 *
	 * @param string               $type The export.
	 * @param array<string, mixed> $cols Its headings so far, by key.
	 *
	 * @return array<string, mixed>
	 */
	public static function headings( string $type, array $cols ): array {
		foreach ( self::$columns[ $type ] ?? [] as $key => $column ) {
			$cols[ $key ] = $column['label'];
		}

		return $cols;
	}

	/**
	 * EDD's headings filter for an export: its type is in the filter's name.
	 *
	 * @param mixed $cols EDD's headings, by key.
	 *
	 * @return array<string, string>
	 */
	public static function add_headings( $cols ): array {
		return self::headings( substr( (string) current_filter(), strlen( 'edd_export_csv_cols_' ) ), (array) $cols );
	}

	/**
	 * EDD's rows filter for an export: its type is in the filter's name.
	 *
	 * @param mixed $data EDD's rows.
	 *
	 * @return array<int|string, mixed>
	 */
	public static function add_cells( $data ): array {
		return self::rows( substr( (string) current_filter(), strlen( 'edd_export_get_data_' ) ), (array) $data );
	}

	/**
	 * An export's rows, each with its added cells.
	 *
	 * @param string                                  $type The export.
	 * @param array<int|string, array<string, mixed>> $data Its rows.
	 *
	 * @return array<int|string, array<string, mixed>>
	 */
	public static function rows( string $type, array $data ): array {
		foreach ( $data as $index => $row ) {
			foreach ( self::$columns[ $type ] ?? [] as $key => $column ) {
				$data[ $index ][ $key ] = self::cell( $key, $column, (array) $row );
			}
		}

		return $data;
	}

	/**
	 * Forget every column (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$columns = [];
	}

	/**
	 * One cell: the column's callback, given the row's id.
	 *
	 * @param string               $key    The column's key.
	 * @param array<string, mixed> $column The column.
	 * @param array<string, mixed> $row    The row.
	 *
	 * @return mixed The cell, or '' when the callback failed.
	 */
	private static function cell( string $key, array $column, array $row ) {
		// The id under the column's key, or under either spelling EDD uses.
		$id = $row[ $column['id_field'] ] ?? $row['id'] ?? $row['ID'] ?? null;

		try {
			return call_user_func( $column['callback'], $id );
		} catch ( Throwable $e ) {
			edd_debug_log( sprintf( '[sugarcommerce/edd] The "%1$s" export column failed: %2$s: %3$s', $key, get_class( $e ), $e->getMessage() ), true );
		}

		return '';
	}
}

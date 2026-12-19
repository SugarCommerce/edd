<?php
/**
 * An EDD batch importer that hands each row to a callback
 *
 * @package     SugarCommerce\EDD\Importers
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Importers;

use SugarCommerce\EDD\Importers;
use EDD_Batch_Import;

/**
 * Class RowImport
 *
 * EDD's batch importer with the loop written once: each row the owner
 * matched to fields goes to the importer's `process` callback, a step of
 * rows at a time; a row it refuses is listed, with its line and why, when
 * the import finishes. A plugin's importer is an empty global class that
 * extends this (see Importers). Only loaded when EDD runs an import, once
 * EDD_Batch_Import is.
 */
class RowImport extends EDD_Batch_Import {

	/**
	 * The importer's settings, from Importers.
	 *
	 * @var array<string, mixed>
	 */
	protected array $importer = [];

	/**
	 * The line in the file each row starts on, by row.
	 *
	 * @var array<int, int>
	 */
	protected array $lines = [];

	/**
	 * Read the settings and start each field unmatched.
	 *
	 * @return void
	 */
	public function init() {
		$this->importer        = (array) Importers::get( static::class );
		$this->per_step        = max( 1, (int) ( $this->importer['per_step'] ?? 20 ) );
		$this->capability_type = (string) ( $this->importer['capability'] ?? 'manage_shop_settings' );
		$this->field_mapping   = array_fill_keys( array_keys( (array) ( $this->importer['fields'] ?? [] ) ), '' );
	}

	/**
	 * The file's rows, each by its header: read as CSV, so a cell may hold
	 * commas, quotes or line breaks, and a spreadsheet's byte-order mark is
	 * dropped. Blank lines are passed over, and the line each row starts on
	 * is noted, for the list of skipped rows.
	 *
	 * @param mixed $file The uploaded file.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_csv_file( $file ) {
		$this->file  = (string) $file;
		$this->lines = [];
		$rows        = [];
		$header      = null;
		$line        = 0;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a file read row by row, which WP_Filesystem cannot do: a cell may hold a line break.
		$csv = is_file( $this->file ) && is_readable( $this->file ) ? fopen( $this->file, 'rb' ) : false;

		if ( false === $csv ) {
			return [];
		}

		// No escape character: PHP's default is a backslash, which no
		// spreadsheet writes, and a cell ending in one ran on into the next row.
		while ( false !== ( $cells = fgetcsv( $csv, null, ',', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$start = $line + 1;

			// A row takes a line, and one more for each line break inside its cells.
			$line += 1 + substr_count( implode( '', $cells ), "\n" );

			if ( [ null ] === $cells ) {
				continue;
			}

			$cells = array_map( static fn( $cell ): string => (string) $cell, $cells );

			if ( null === $header ) {
				$cells[0] = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $cells[0] );
				$header   = $cells;

				continue;
			}

			$cells         = array_slice( array_pad( $cells, count( $header ), '' ), 0, count( $header ) );
			$rows[]        = array_combine( $header, $cells );
			$this->lines[] = $start;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		fclose( $csv );

		return $rows;
	}

	/**
	 * One step's rows.
	 *
	 * @return bool Whether there is more to do.
	 */
	public function process_step() {
		if ( ! $this->can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import data.', 'sugarcommerce' ), esc_html__( 'Error', 'sugarcommerce' ), [ 'response' => 403 ] );
		}

		$offset = ( max( 1, (int) $this->step ) - 1 ) * $this->per_step;

		if ( $offset >= (int) $this->total ) {
			$this->done = true;

			// EDD deletes the file and says "Import complete"; with rows
			// skipped, that is said here, with the list.
			if ( [] !== $this->skipped() && wp_doing_ajax() ) {
				$this->finish();
			}

			return false;
		}

		// A subclass that reads the file its own way notes no lines; its rows
		// are counted on from the header, as if each took one line.
		foreach ( array_slice( (array) $this->csv, $offset, $this->per_step, true ) as $index => $row ) {
			$this->row( (array) $row, $this->lines[ $index ] ?? $index + 2 );
		}

		return true;
	}

	/**
	 * Hand one row, by field, to the importer.
	 *
	 * @param array<string, string> $row  The row, by column.
	 * @param int                   $line The line in the file it starts on.
	 *
	 * @return void
	 */
	protected function row( array $row, int $line ): void {
		$values = [];

		foreach ( $this->field_mapping as $field => $column ) {
			if ( '' !== (string) $column && array_key_exists( $column, $row ) ) {
				$values[ $field ] = $row[ $column ];
			}
		}

		$result = call_user_func( $this->importer['process'], $values, $line );

		if ( is_wp_error( $result ) ) {
			$this->skip( $line, (string) ( $values['name'] ?? '' ), $result->get_error_message() );
		}
	}

	/**
	 * How far along, out of 100.
	 *
	 * @return int|float
	 */
	public function get_percentage_complete() {
		if ( (int) $this->total <= 0 ) {
			return 100;
		}

		return min( 100, ( (int) $this->step * $this->per_step / (int) $this->total ) * 100 );
	}

	/**
	 * Where "View imported …" goes.
	 *
	 * @return string
	 */
	public function get_list_table_url() {
		return (string) ( $this->importer['list_url'] ?? '' );
	}

	/**
	 * What was imported.
	 *
	 * @return string
	 */
	public function get_import_type_label() {
		return (string) ( $this->importer['label'] ?? '' );
	}

	/**
	 * The rows skipped so far, kept between steps.
	 *
	 * @return array<int, array{line: int, name: string, reason: string}>
	 */
	public function skipped(): array {
		$skipped = get_transient( $this->skipped_key() );

		return is_array( $skipped ) ? $skipped : [];
	}

	/**
	 * The message at the end, with each skipped row and why.
	 *
	 * @return string HTML.
	 */
	public function message(): string {
		$message = sprintf(
			/* translators: 1: URL of the list, 2: what was imported */
			__( 'Import complete! <a href="%1$s">View imported %2$s</a>.', 'sugarcommerce' ),
			esc_url( $this->get_list_table_url() ),
			esc_html( $this->get_import_type_label() )
		);
		$skipped = $this->skipped();

		if ( [] === $skipped ) {
			return $message;
		}

		$items = '';

		foreach ( $skipped as $row ) {
			$items .= '<li>' . esc_html(
				'' !== $row['name']
					/* translators: 1: line in the file, 2: the row's name, 3: why it was skipped */
					? sprintf( __( 'Line %1$d (%2$s): %3$s', 'sugarcommerce' ), $row['line'], $row['name'], $row['reason'] )
					/* translators: 1: line in the file, 2: why it was skipped */
					: sprintf( __( 'Line %1$d: %2$s', 'sugarcommerce' ), $row['line'], $row['reason'] )
			) . '</li>';
		}

		return $message . '</p><p>' . esc_html(
			sprintf(
				/* translators: %d: how many rows were not imported */
				_n( '%d row was not imported:', '%d rows were not imported:', count( $skipped ), 'sugarcommerce' ),
				count( $skipped )
			)
		) . '</p><ul class="ul-disc">' . $items . '</ul><p>';
	}

	/**
	 * Note a row that was not imported.
	 *
	 * @param int    $line   Its line.
	 * @param string $name   What it was called.
	 * @param string $reason Why.
	 *
	 * @return void
	 */
	protected function skip( int $line, string $name, string $reason ): void {
		$skipped   = $this->skipped();
		$skipped[] = [
			'line'   => $line,
			'name'   => $name,
			'reason' => $reason,
		];

		set_transient( $this->skipped_key(), $skipped, DAY_IN_SECONDS );
	}

	/**
	 * End the run with the list: what EDD would do next (delete the file,
	 * say it is done), with the skipped rows added.
	 *
	 * @return void
	 */
	protected function finish(): void {
		$message = $this->message();

		delete_transient( $this->skipped_key() );

		if ( '' !== (string) $this->file && file_exists( (string) $this->file ) ) {
			wp_delete_file( (string) $this->file );
		}

		wp_send_json_success(
			[
				'step'    => 'done',
				'message' => $message,
			]
		);
	}

	/**
	 * Where this run's skipped rows are kept.
	 *
	 * @return string
	 */
	private function skipped_key(): string {
		return 'sugarcommerce_edd_import_skipped_' . md5( static::class . '|' . (string) $this->file . '|' . get_current_user_id() );
	}
}

<?php
/**
 * CSV importers on EDD's Tools > Import, through EDD's batch importer
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

/**
 * Class Importers
 *
 * EDD imports a CSV in batches: its Tools > Import box uploads the file,
 * shows each field beside a choice of the file's columns, then runs a
 * `EDD_Batch_Import` class a step at a time. Each plugin that adds an
 * importer writes the same three things for it: the class accepted, its
 * file loaded when EDD asks, and the box. This does those, and
 * Importers\RowImport is the class, handing each mapped row to a callback:
 *
 *     // my-plugin/includes/class-batch-import-rules.php, loaded only by EDD:
 *     class My_Plugin_Batch_Rules_Import extends \SugarCommerce\EDD\Importers\RowImport {}
 *
 *     Importers::register( 'My_Plugin_Batch_Rules_Import', [
 *         'file'     => __DIR__ . '/includes/class-batch-import-rules.php',
 *         'title'    => __( 'Import Rules', 'my-plugin' ),
 *         'fields'   => [ 'id' => __( 'Id', 'my-plugin' ), 'name' => __( 'Name', 'my-plugin' ) ],
 *         'process'  => [ Rules::class, 'import' ], // ( array $row ): mixed|WP_Error
 *         'list_url' => admin_url( 'edit.php?post_type=download&page=my-rules' ),
 *         'label'    => __( 'rules', 'my-plugin' ),
 *     ] );
 *
 * The class name has no namespace: EDD posts it back from the form, and a
 * backslash does not survive the trip.
 */
final class Importers {

	/**
	 * The importers, by class name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $importers = [];

	/**
	 * Whether the hooks are added.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Add an importer.
	 *
	 * @param string               $class_name The batch class, with no namespace.
	 * @param array<string, mixed> $args       {
	 *     @type string   $file        The file that declares the class. Required.
	 *     @type callable $process     Takes one row, `[ field => value ]` with the fields the
	 *                                 owner matched (and the line it was on), and returns a
	 *                                 WP_Error when the row is not imported. Required.
	 *     @type array    $fields      The fields to match columns to: `[ key => label ]`, the
	 *                                 column of the same name chosen for each at first; or
	 *                                 `[ key => [ 'label' => …, 'column' => … ] ]` for another.
	 *     @type string   $title       The box's heading.
	 *     @type string   $description What the box says under it.
	 *     @type string   $label       What was imported, for "View imported …".
	 *     @type string   $list_url    Where "View imported …" goes.
	 *     @type string   $name_field  The field that names a row in the list of skipped ones.
	 *     @type int      $per_step    Rows a step. Default 20.
	 *     @type string   $capability  Who may import. Default manage_shop_settings.
	 * }
	 *
	 * @return bool False when the class name or the file or the callback is missing.
	 */
	public static function register( string $class_name, array $args ): bool {
		if ( '' === $class_name || str_contains( $class_name, '\\' ) || empty( $args['file'] ) || ! isset( $args['process'] ) || ! is_callable( $args['process'] ) ) {
			return false;
		}

		self::$importers[ $class_name ] = array_merge(
			[
				'fields'      => [],
				'title'       => '',
				'description' => '',
				'label'       => '',
				'list_url'    => '',
				'name_field'  => 'name',
				'per_step'    => 20,
				'capability'  => 'manage_shop_settings',
			],
			$args
		);

		if ( ! self::$hooked ) {
			self::$hooked = true;

			add_filter( 'edd_accepted_importer_classes', [ self::class, 'accept' ] );
			add_action( 'edd_batch_import_class_include', [ self::class, 'load' ] );
			add_action( 'edd_tools_import_export_after', [ self::class, 'render' ] );
		}

		return true;
	}

	/**
	 * One importer's settings.
	 *
	 * @param string $class_name The batch class.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get( string $class_name ): ?array {
		return self::$importers[ $class_name ] ?? null;
	}

	/**
	 * EDD's list of the classes it will run, with these.
	 *
	 * @param mixed $classes The classes so far.
	 *
	 * @return array<int, string>
	 */
	public static function accept( $classes ): array {
		return array_values( array_unique( array_merge( (array) $classes, array_keys( self::$importers ) ) ) );
	}

	/**
	 * Load an importer's class when EDD is about to run it.
	 *
	 * @param mixed $class_name The class EDD was asked for.
	 *
	 * @return void
	 */
	public static function load( $class_name ): void {
		$importer = self::$importers[ (string) $class_name ] ?? null;

		if ( null !== $importer && ! class_exists( (string) $class_name, false ) ) {
			require_once $importer['file'];
		}
	}

	/**
	 * A box on Tools > Import for each importer the person may use: EDD's
	 * own form, which EDD's script uploads, matches and runs.
	 *
	 * @return void
	 */
	public static function render(): void {
		foreach ( self::$importers as $class_name => $importer ) {
			if ( current_user_can( $importer['capability'] ) ) {
				self::box( $class_name, $importer );
			}
		}
	}

	/**
	 * One importer's box.
	 *
	 * @param string               $class_name The batch class.
	 * @param array<string, mixed> $importer   Its settings.
	 *
	 * @return void
	 */
	private static function box( string $class_name, array $importer ): void {
		$id = sanitize_html_class( strtolower( str_replace( '_', '-', $class_name ) ) );
		?>
		<div class="postbox edd-import-<?php echo esc_attr( $id ); ?>">
			<h2 class="hndle"><span><?php echo esc_html( $importer['title'] ); ?></span></h2>
			<div class="inside">
				<?php if ( '' !== $importer['description'] ) : ?>
					<p><?php echo esc_html( $importer['description'] ); ?></p>
				<?php endif; ?>
				<form id="<?php echo esc_attr( $id ); ?>" class="edd-import-form edd-import-export-form" action="<?php echo esc_url( add_query_arg( 'edd_action', 'upload_import_file', admin_url() ) ); ?>" method="post" enctype="multipart/form-data">
					<div class="edd-import-file-wrap">
						<?php wp_nonce_field( 'edd_ajax_import', 'edd_ajax_import' ); ?>
						<input type="hidden" name="edd-import-class" value="<?php echo esc_attr( $class_name ); ?>"/>
						<p><input name="edd-import-file" id="<?php echo esc_attr( $id ); ?>-file" type="file" accept=".csv" required/></p>
						<input type="submit" value="<?php esc_attr_e( 'Import CSV', 'sugarcommerce' ); ?>" class="button-secondary"/>
						<span class="spinner"></span>
					</div>
					<div class="edd-import-options" style="display:none;">
						<p><?php esc_html_e( 'Choose the column of your file that holds each field. Fields left on "Ignore" are not changed.', 'sugarcommerce' ); ?></p>
						<table class="widefat edd_repeatable_table striped">
							<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Field', 'sugarcommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'CSV column', 'sugarcommerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'First row', 'sugarcommerce' ); ?></th>
							</tr>
							</thead>
							<tbody>
							<?php
							foreach ( (array) $importer['fields'] as $key => $field ) :
								$label  = is_array( $field ) ? (string) ( $field['label'] ?? $key ) : (string) $field;
								$column = is_array( $field ) ? (string) ( $field['column'] ?? $key ) : (string) $key;
								?>
								<tr>
									<td><?php echo esc_html( $label ); ?></td>
									<td>
										<select name="edd-import-field[<?php echo esc_attr( (string) $key ); ?>]" class="edd-import-csv-column" data-field="<?php echo esc_attr( $column ); ?>">
											<option value=""><?php esc_html_e( '- Ignore this field -', 'sugarcommerce' ); ?></option>
										</select>
									</td>
									<td class="edd-import-preview-field"><?php esc_html_e( '- select field to preview data -', 'sugarcommerce' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="submit"><button class="button edd-import-proceed button-primary"><?php esc_html_e( 'Process Import', 'sugarcommerce' ); ?></button></p>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Forget every importer (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$importers = [];
		self::$hooked    = false;
	}
}

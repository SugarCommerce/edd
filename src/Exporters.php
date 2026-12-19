<?php
/**
 * CSV exports on EDD's Reports > Export, through EDD's export registry
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2024, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

use EDD\HTML\CountrySelect;
use EDD\HTML\DiscountSelect;
use EDD\HTML\FromTo;
use EDD\HTML\ProductSelect;
use EDD\HTML\RegionSelect;
use EDD\HTML\Select;

/**
 * Class Exporters
 *
 * EDD lists its CSV exports from a registry: each one has a label, the class
 * that writes the file, and the file that declares that class. This hands a
 * plugin's exports to that registry when EDD builds it, and draws each one's
 * form from a short list of fields, with EDD's own controls:
 *
 *     Exporters::register( [
 *         'my-rules' => [
 *             'label'       => __( 'Rules', 'my-plugin' ), // EDD heads the box "Export Rules".
 *             'class'       => RulesExport::class,
 *             'file'        => 'src/Exports/RulesExport.php',
 *             'description' => __( 'Download a CSV of every rule.', 'my-plugin' ),
 *             'fields'      => [
 *                 [
 *                     'type'   => 'date',
 *                     'name'   => 'my-rules-export', // The export reads my-rules-export-start and -end.
 *                     'legend' => __( 'Rules added between', 'my-plugin' ),
 *                 ],
 *             ],
 *         ],
 *     ], MY_PLUGIN_DIR );
 *
 * EDD fills in what is left out (priority 60, a "Generate CSV" button) and
 * turns away an export with no label or class, or whose file is missing.
 * What it turns away is written to EDD's debug log.
 */
final class Exporters {

	/**
	 * The EDD control each field type is drawn with.
	 *
	 * @var array<string, class-string>
	 */
	private const TYPES = [
		'date'           => FromTo::class,
		'select'         => Select::class,
		'order_statuses' => Select::class,
		'product'        => ProductSelect::class,
		'discount'       => DiscountSelect::class,
		'country'        => CountrySelect::class,
		'region'         => RegionSelect::class,
	];

	/**
	 * The exports, by id: what EDD's registry is given, and the form's fields.
	 *
	 * @var array<string, array{args: array<string, mixed>, fields: array<int, array<string, mixed>>}>
	 */
	private static array $exports = [];

	/**
	 * Whether the hooks are added.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Add exports to Reports > Export.
	 *
	 * Each export, by its id:
	 *
	 *   - `label`       What it exports; EDD heads its box "Export {label}". Required.
	 *   - `class`       The class that writes the CSV. Required.
	 *   - `file`        The file that declares the class, relative to $base_path
	 *                   (a full path when $base_path is ''). Left out, the class
	 *                   must already be loaded.
	 *   - `description` The line under the heading.
	 *   - `fields`      The form's fields (see below).
	 *   - `priority`    Where the box goes among the others; lower comes first.
	 *   - `button`      The button's text.
	 *   - `view`        A file EDD includes at the top of the form, or the name
	 *                   of one of EDD's own export forms.
	 *
	 * Each field has a `type`, a `name` the export reads from the request,
	 * and a `label` for screen readers. Anything else is handed to EDD's
	 * control as it is: `id`, `options`, `selected`, `placeholder`, `chosen`…
	 *
	 *   - `date`           A from and to date. The export reads `{name}-start` and
	 *                      `{name}-end`; `legend` names the pair for screen readers.
	 *   - `select`         Your `options`, with no "All" or "None" choice and no
	 *                      search box unless the field asks for them.
	 *   - `order_statuses` EDD's order statuses, after "All Statuses". Name `status`.
	 *   - `product`        EDD's product search. Name `product`.
	 *   - `discount`       EDD's discount codes. Name `discount`.
	 *   - `country`        EDD's countries. Name `country`.
	 *   - `region`         The regions of the country chosen beside it. Name `region`.
	 *
	 * An export registered again under the same id replaces the first.
	 *
	 * @param array<string, array<string, mixed>> $exports   The exports, by id.
	 * @param string                              $base_path The folder each `file` is in. Default '': each is a full path.
	 *
	 * @return void
	 */
	public static function register( array $exports, string $base_path = '' ): void {
		foreach ( $exports as $id => $export ) {
			$args = array_intersect_key( (array) $export, array_flip( [ 'label', 'class', 'description', 'priority', 'button', 'view' ] ) );

			if ( ! empty( $export['file'] ) ) {
				$args['class_path'] = '' === $base_path ? (string) $export['file'] : trailingslashit( $base_path ) . $export['file'];
			}

			self::$exports[ (string) $id ] = [
				'args'   => $args,
				'fields' => is_array( $export['fields'] ?? null ) ? $export['fields'] : [],
			];
		}

		if ( ! self::$hooked ) {
			self::$hooked = true;

			add_action( 'edd_export_init', [ self::class, 'register_with_edd' ] );
			add_action( 'edd_export_form', [ self::class, 'render_fields' ] );
		}
	}

	/**
	 * Hand the exports to EDD's registry, when EDD builds it.
	 *
	 * EDD may build it more than once in a request, and keeps the first of
	 * each: an export it already has is left as it is.
	 *
	 * @param \EDD\Admin\Exports\Registry $registry EDD's export registry.
	 *
	 * @return void
	 */
	public static function register_with_edd( $registry ): void {
		foreach ( self::$exports as $id => $export ) {
			$id = (string) $id;

			if ( $registry->offsetExists( $id ) ) {
				continue;
			}

			try {
				$registry->register_exporter( $id, $export['args'] );
			} catch ( \Exception $e ) {
				edd_debug_log( sprintf( '[sugarcommerce/edd] The "%s" export was not added: %s', $id, $e->getMessage() ), true );
			}
		}
	}

	/**
	 * Draw an export's fields, inside the form EDD prints for it.
	 *
	 * @param mixed $exporter_id The export's id.
	 *
	 * @return void
	 */
	public static function render_fields( $exporter_id ): void {
		foreach ( self::$exports[ (string) $exporter_id ]['fields'] ?? [] as $field ) {
			self::render_field( (array) $field );
		}
	}

	/**
	 * Forget every export (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$exports = [];
		self::$hooked  = false;
	}

	/**
	 * Draw one field with its EDD control.
	 *
	 * @param array<string, mixed> $field The field.
	 *
	 * @return void
	 */
	private static function render_field( array $field ): void {
		$type = (string) ( $field['type'] ?? '' );

		if ( ! isset( self::TYPES[ $type ] ) ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html(
					sprintf(
						/* translators: 1: the field's type, 2: the types there are. */
						__( 'An export field\'s type is "%1$s"; it can be %2$s.', 'sugarcommerce' ),
						$type,
						implode( ', ', array_keys( self::TYPES ) )
					)
				),
				'1.0.0'
			);

			return;
		}

		if ( 'date' === $type ) {
			$control = new FromTo(
				[
					'id'     => (string) ( $field['name'] ?? '' ),
					'legend' => (string) ( $field['legend'] ?? '' ),
				]
			);

			self::print_edd_html( $control->get() );

			return;
		}

		$args  = array_merge( self::defaults( $type ), $field );
		$label = (string) ( $args['label'] ?? '' );

		unset( $args['type'], $args['label'] );

		if ( '' !== $label && ! empty( $args['id'] ) ) {
			// EDD's select writes its id with underscores for hyphens.
			printf(
				'<label for="%1$s" class="screen-reader-text">%2$s</label>',
				esc_attr( str_replace( '-', '_', (string) $args['id'] ) ),
				esc_html( $label )
			);
		}

		$class   = self::TYPES[ $type ];
		$control = new $class( $args );

		self::print_edd_html( $control->get() );
	}

	/**
	 * What a field type starts from, before the field's own settings.
	 *
	 * @param string $type The field type.
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults( string $type ): array {
		return match ( $type ) {
			'select'         => [
				'show_option_all'  => false,
				'show_option_none' => false,
				'chosen'           => false,
			],
			'order_statuses' => [
				'id'               => 'edd_export_status',
				'name'             => 'status',
				'options'          => edd_get_payment_statuses(),
				'show_option_all'  => __( 'All Statuses', 'sugarcommerce' ),
				'show_option_none' => false,
			],
			'product'        => [
				'id'     => 'edd_export_product',
				'name'   => 'product',
				'chosen' => true,
			],
			'discount'       => [
				'id'   => 'edd_export_discount',
				'name' => 'discount',
			],
			'country'        => [
				'id'   => 'edd_export_country',
				'name' => 'country',
			],
			'region'         => [
				'id'          => 'edd_reports_filter_regions',
				'name'        => 'region',
				'placeholder' => __( 'All Regions', 'sugarcommerce' ),
			],
			default          => [],
		};
	}

	/**
	 * Print a control EDD built.
	 *
	 * EDD's controls escape every value and attribute they put in the markup,
	 * the same as when EDD prints its own export forms. Escaping the result
	 * again would not make it safer: esc_html() would print the tags, and
	 * wp_kses_post() would strip the <select> and <input> elements that are
	 * the whole point. So it is printed as EDD returned it, from this one
	 * place.
	 *
	 * @param mixed $html Markup from an EDD control.
	 *
	 * @return void
	 */
	private static function print_edd_html( $html ): void {
		echo (string) $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by EDD; see the docblock.
	}
}

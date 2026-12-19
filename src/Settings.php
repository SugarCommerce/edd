<?php
/**
 * Store Settings Sections for Easy Digital Downloads
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

use WP_Error;

/**
 * Class Settings
 *
 * Adds a section of fields to one of EDD's store settings tabs (Downloads >
 * Settings): the section's name on the tab, its fields, and the clean-up of
 * what is posted for them. Field arrays are EDD's own and reach EDD as they
 * were written, less this class's `sanitize` key.
 *
 * Sanitizing only does what EDD does not. EDD 3.7 already cleans each
 * posted value by its declared type -- text and textarea through its type
 * classes, anything else as plain text -- and drops a number outside its
 * min/max. It does not check a choice against the field's options, and a
 * number it drops is lost rather than corrected. So by default:
 *
 * - number:        cast (float when `step` has a decimal point, int
 *                  otherwise) and clamped to `min` / `max`; a value that is
 *                  not a number is left out, so the field falls back to its
 *                  default.
 * - checkbox:      `1` when ticked, EDD's own `-1` when not.
 * - select, radio: a value that is not one of the options becomes `std`
 *                  when that is one, and is left out otherwise. A multiple
 *                  select keeps only the values that are options.
 * - multicheck:    keeps only the option keys, each `1` or `0`.
 *
 * Text and textarea are left to EDD. A field's own `sanitize` callback
 * replaces the default for that field.
 *
 * Register on `plugins_loaded` or `init`. EDD reads its registered settings
 * once, on `admin_init`, and keeps them for the rest of the request; a
 * section registered after that is not shown until the next one.
 */
class Settings {

	/**
	 * The field types that store nothing.
	 *
	 * The same list as EDD's edd_get_non_setting_types(), which is not loaded
	 * on every request this class is.
	 *
	 * @var string[]
	 */
	private const NON_SETTING_TYPES = [ 'header', 'descriptive_text', 'hook' ];

	/**
	 * Every registered section, keyed "{tab}-{section}".
	 *
	 * @var array<string, self>
	 */
	private static array $registry = [];

	/**
	 * The tab's id, e.g. `emails`.
	 *
	 * @var string
	 */
	private string $tab;

	/**
	 * The section's id on the tab.
	 *
	 * @var string
	 */
	private string $section;

	/**
	 * The section's name, shown on the tab.
	 *
	 * @var string
	 */
	private string $label;

	/**
	 * The fields, keyed by setting id, as EDD receives them.
	 *
	 * @var array<string, array>
	 */
	private array $fields = [];

	/**
	 * Per-field sanitize callbacks, keyed by setting id.
	 *
	 * @var array<string, callable>
	 */
	private array $sanitizers = [];

	/**
	 * Section-wide sanitize callbacks, run after the fields'.
	 *
	 * @var callable[]
	 */
	private array $section_sanitizers = [];

	/**
	 * Add a section of fields to an EDD settings tab.
	 *
	 * Registering the same tab and section again adds its fields to the
	 * section already there; a field with an id already registered replaces
	 * it.
	 *
	 * @param string $tab     The tab's id: general, gateways, emails, marketing, styles, taxes, privacy, extensions, misc.
	 * @param string $section The section's id on that tab.
	 * @param string $label   The section's name, shown on the tab. Ignored for a section already
	 *                        on the tab (EDD's own, or another plugin's): it keeps its name.
	 * @param array  $fields  EDD setting fields, keyed by setting id or listed with an `id` each.
	 *                        A field may carry `sanitize`: a callable( mixed $value, array $field ): mixed.
	 * @param array  $options {
	 *     Optional.
	 *
	 *     @type callable $sanitize A callable( array $input ): array run on the section's posted
	 *                              values after the fields have been sanitized.
	 *     @type int      $priority The priority the section and fields filters run at. Default 10.
	 * }
	 *
	 * @return self|WP_Error The section, or WP_Error when the tab, section or a field id is missing.
	 */
	public static function register( string $tab, string $section, string $label, array $fields, array $options = [] ) {
		$tab     = sanitize_key( $tab );
		$section = sanitize_key( $section );

		if ( '' === $tab || '' === $section ) {
			return new WP_Error(
				'invalid_settings_section',
				__( 'A settings section needs a tab and a section id.', 'sugarcommerce' )
			);
		}

		if ( isset( $options['sanitize'] ) && ! is_callable( $options['sanitize'] ) ) {
			return new WP_Error(
				'invalid_settings_sanitize',
				/* translators: %s: the section id. */
				sprintf( __( 'The sanitize option for settings section "%s" must be callable.', 'sugarcommerce' ), $section )
			);
		}

		$normalized = self::normalize_fields( $fields, $section );

		if ( $normalized instanceof WP_Error ) {
			return $normalized;
		}

		if ( did_action( 'admin_init' ) ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html__( 'Register settings sections on plugins_loaded or init: EDD reads its settings on admin_init.', 'sugarcommerce' ),
				'1.0.0'
			);
		}

		$id = $tab . '-' . $section;

		if ( ! isset( self::$registry[ $id ] ) ) {
			self::$registry[ $id ] = new self( $tab, $section, (int) ( $options['priority'] ?? 10 ) );
		}

		$instance = self::$registry[ $id ];

		if ( '' !== $label ) {
			$instance->label = $label;
		}

		foreach ( $normalized as $key => $field ) {
			if ( isset( $field['sanitize'] ) ) {
				$instance->sanitizers[ $key ] = $field['sanitize'];
			} else {
				unset( $instance->sanitizers[ $key ] );
			}

			unset( $field['sanitize'] );

			$instance->fields[ $key ] = $field;
		}

		if ( isset( $options['sanitize'] ) ) {
			$instance->section_sanitizers[] = $options['sanitize'];
		}

		return $instance;
	}

	/**
	 * The setting ids registered, for a section, a tab or everything.
	 *
	 * Headers, descriptive text and hooks store nothing and are not listed.
	 * The list is what this request registered: an uninstall script, which
	 * loads none of the plugin, still has to write its keys out (and can
	 * check them against this list in a test).
	 *
	 * @param string $tab     Optional. Only this tab.
	 * @param string $section Optional. Only this section; needs $tab.
	 *
	 * @return string[]
	 */
	public static function keys( string $tab = '', string $section = '' ): array {
		$keys = [];

		foreach ( self::$registry as $instance ) {
			if ( '' !== $tab && $instance->tab !== $tab ) {
				continue;
			}

			if ( '' !== $section && $instance->section !== $section ) {
				continue;
			}

			foreach ( $instance->fields as $key => $field ) {
				if ( ! in_array( $field['type'] ?? 'text', self::NON_SETTING_TYPES, true ) ) {
					$keys[] = (string) $key;
				}
			}
		}

		return $keys;
	}

	/**
	 * A registered section.
	 *
	 * @param string $tab     The tab's id.
	 * @param string $section The section's id.
	 *
	 * @return self|null
	 */
	public static function get( string $tab, string $section ): ?self {
		return self::$registry[ $tab . '-' . $section ] ?? null;
	}

	/**
	 * Hook the section in.
	 *
	 * @param string $tab      The tab's id.
	 * @param string $section  The section's id.
	 * @param int    $priority The filters' priority.
	 */
	private function __construct( string $tab, string $section, int $priority ) {
		$this->tab     = $tab;
		$this->section = $section;
		$this->label   = $section;

		add_filter( self::sections_hook( $tab ), [ $this, 'add_section' ], $priority );
		add_filter( 'edd_settings_' . $tab, [ $this, 'add_fields' ], $priority );
		add_filter( 'edd_settings_' . $tab . '-' . $section . '_sanitize', [ $this, 'sanitize' ], $priority );
	}

	/**
	 * The fields, keyed by setting id, as handed to EDD.
	 *
	 * @return array<string, array>
	 */
	public function get_fields(): array {
		return $this->fields;
	}

	/**
	 * Add the section to the tab's list.
	 *
	 * A section already on the tab -- one of EDD's own, such as the emails
	 * tab's `main`, or one another plugin added -- keeps its name, so a
	 * plugin can put its fields in an existing section without renaming it.
	 *
	 * @param mixed $sections The tab's sections, id => name.
	 *
	 * @return array
	 */
	public function add_section( $sections ): array {
		$sections = is_array( $sections ) ? $sections : [];

		if ( ! isset( $sections[ $this->section ] ) ) {
			$sections[ $this->section ] = $this->label;
		}

		return $sections;
	}

	/**
	 * Add the fields under the section.
	 *
	 * Merged with anything already in the section, so a section another
	 * plugin also adds to keeps both sets.
	 *
	 * @param mixed $settings The tab's settings, keyed by section.
	 *
	 * @return array
	 */
	public function add_fields( $settings ): array {
		$settings = is_array( $settings ) ? $settings : [];

		$settings[ $this->section ] = array_merge( (array) ( $settings[ $this->section ] ?? [] ), $this->fields );

		return $settings;
	}

	/**
	 * Sanitize what the section's form posted.
	 *
	 * Only the posted keys are touched; a key left out of the result is left
	 * out of the save, and EDD then removes it, so the field shows its
	 * default.
	 *
	 * @param mixed $input The posted settings.
	 *
	 * @return array
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : [];

		foreach ( $this->fields as $key => $field ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$value = isset( $this->sanitizers[ $key ] )
				? call_user_func( $this->sanitizers[ $key ], $input[ $key ], $field )
				: self::sanitize_by_type( $input[ $key ], $field );

			if ( null === $value ) {
				unset( $input[ $key ] );
				continue;
			}

			$input[ $key ] = $value;
		}

		foreach ( $this->section_sanitizers as $callback ) {
			$input = (array) call_user_func( $callback, $input );
		}

		return $input;
	}

	/**
	 * Sanitize one value by its field's type, for the types EDD leaves alone.
	 *
	 * @param mixed $value The posted value.
	 * @param array $field The field.
	 *
	 * @return mixed The value to save, or null to leave it out.
	 */
	public static function sanitize_by_type( $value, array $field ) {
		switch ( $field['type'] ?? 'text' ) {
			case 'number':
				return self::sanitize_number( $value, $field );

			case 'checkbox':
				return ( '' === $value || '-1' === $value || '0' === $value || false === $value || null === $value ) ? '-1' : '1';

			case 'select':
			case 'radio':
				return self::sanitize_choice( $value, $field );

			case 'multicheck':
				return self::sanitize_multicheck( $value, $field );

			default:
				return $value;
		}
	}

	/**
	 * A number, cast the way EDD reads it and kept within min and max.
	 *
	 * @param mixed $value The posted value.
	 * @param array $field The field.
	 *
	 * @return int|float|string|null An empty string as posted, null when not a number.
	 */
	private static function sanitize_number( $value, array $field ) {
		if ( '' === $value ) {
			return '';
		}

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$decimal = isset( $field['step'] ) && str_contains( (string) $field['step'], '.' );
		$number  = $decimal ? (float) $value : (int) $value;

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) ) {
			$number = max( $number, $decimal ? (float) $field['min'] : (int) $field['min'] );
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) ) {
			$number = min( $number, $decimal ? (float) $field['max'] : (int) $field['max'] );
		}

		return $number;
	}

	/**
	 * A select or radio value, kept to the field's options.
	 *
	 * @param mixed $value The posted value; a list for a multiple select.
	 * @param array $field The field.
	 *
	 * @return mixed The value, `std` in its place, or null.
	 */
	private static function sanitize_choice( $value, array $field ) {
		$allowed = self::option_keys( $field );

		if ( is_array( $value ) ) {
			return array_values(
				array_filter(
					$value,
					static fn( $choice ): bool => is_scalar( $choice ) && isset( $allowed[ (string) $choice ] )
				)
			);
		}

		if ( is_scalar( $value ) && isset( $allowed[ (string) $value ] ) ) {
			return $value;
		}

		if ( isset( $field['std'] ) && is_scalar( $field['std'] ) && isset( $allowed[ (string) $field['std'] ] ) ) {
			return $field['std'];
		}

		return null;
	}

	/**
	 * A multicheck's ticks, kept to the field's options.
	 *
	 * EDD posts each option as `key => 0|1`, and `-1` or an empty string for
	 * none at all, which EDD itself turns into the empty list.
	 *
	 * @param mixed $value The posted value.
	 * @param array $field The field.
	 *
	 * @return mixed
	 */
	private static function sanitize_multicheck( $value, array $field ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$allowed = self::option_keys( $field );
		$clean   = [];

		foreach ( $value as $key => $ticked ) {
			if ( isset( $allowed[ (string) $key ] ) ) {
				$clean[ $key ] = empty( $ticked ) ? '0' : '1';
			}
		}

		return $clean;
	}

	/**
	 * A field's option keys, as a lookup of strings.
	 *
	 * @param array $field The field.
	 *
	 * @return array<string, true>
	 */
	private static function option_keys( array $field ): array {
		$keys = [];

		foreach ( array_keys( (array) ( $field['options'] ?? [] ) ) as $key ) {
			$keys[ (string) $key ] = true;
		}

		return $keys;
	}

	/**
	 * Key the fields by setting id and check each has one.
	 *
	 * @param array  $fields  The fields as passed.
	 * @param string $section The section id, for the error message.
	 *
	 * @return array<string, array>|WP_Error
	 */
	private static function normalize_fields( array $fields, string $section ) {
		$normalized = [];

		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) {
				return new WP_Error(
					'invalid_settings_field',
					/* translators: %s: the section id. */
					sprintf( __( 'Every field in settings section "%s" must be an array.', 'sugarcommerce' ), $section )
				);
			}

			$id = (string) ( $field['id'] ?? ( is_string( $key ) ? $key : '' ) );

			if ( '' === $id ) {
				return new WP_Error(
					'missing_settings_field_id',
					/* translators: %s: the section id. */
					sprintf( __( 'Every field in settings section "%s" needs an id.', 'sugarcommerce' ), $section )
				);
			}

			if ( isset( $field['sanitize'] ) && ! is_callable( $field['sanitize'] ) ) {
				return new WP_Error(
					'invalid_settings_field_sanitize',
					/* translators: %s: the setting id. */
					sprintf( __( 'The sanitize callback for setting "%s" must be callable.', 'sugarcommerce' ), $id )
				);
			}

			$field['id']       = $id;
			$normalized[ $id ] = $field;
		}

		return $normalized;
	}

	/**
	 * The filter a tab's sections are read through.
	 *
	 * The privacy tab's is singular in EDD, unlike every other tab's.
	 *
	 * @param string $tab The tab's id.
	 *
	 * @return string
	 */
	private static function sections_hook( string $tab ): string {
		return 'privacy' === $tab ? 'edd_settings_section_privacy' : 'edd_settings_sections_' . $tab;
	}
}

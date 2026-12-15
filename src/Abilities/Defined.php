<?php
/**
 * What an EDD ability made from a definition answers with
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register\Abilities;

use ArrayPress\EDD\Register\Abilities;

/**
 * Trait Defined
 *
 * EDD's Ability asks its subclass for a slug, label, description,
 * capability, schemas and annotations; these answer from the definition
 * Abilities holds for the class, found by its name.
 */
trait Defined {

	/**
	 * The slug and definition, once found.
	 *
	 * @var array{0: string, 1: array<string, mixed>}|null
	 */
	private ?array $found = null;

	/**
	 * Register with the Abilities API, with the definition's own meta (such
	 * as `cli`) beside EDD's. EDD's annotations and REST exposure win.
	 *
	 * @return void
	 */
	public function register(): void {
		$meta = (array) ( $this->definition()['meta'] ?? [] );

		if ( [] === $meta ) {
			parent::register();

			return;
		}

		$name = $this->get_name();
		$add  = static function ( $args, $ability = '' ) use ( $name, $meta ) {
			if ( $ability === $name && is_array( $args ) ) {
				$args['meta'] = array_replace_recursive( $meta, (array) ( $args['meta'] ?? [] ) );
			}

			return $args;
		};

		add_filter( 'wp_register_ability_args', $add, 10, 2 );
		parent::register();
		remove_filter( 'wp_register_ability_args', $add, 10 );
	}

	/**
	 * The definition.
	 *
	 * @return array<string, mixed>
	 */
	protected function definition(): array {
		$this->found ??= Abilities::find( static::class ) ?? [ '', [] ];

		return $this->found[1];
	}

	/**
	 * The slug: the ability is `edd/{slug}`.
	 *
	 * @return string
	 */
	protected function get_slug(): string {
		$this->definition();

		return (string) $this->found[0];
	}

	/**
	 * The label.
	 *
	 * @return string
	 */
	protected function get_label(): string {
		return (string) ( $this->definition()['label'] ?? $this->get_slug() );
	}

	/**
	 * The description; the label when there is none, as WordPress refuses
	 * an ability without one.
	 *
	 * @return string
	 */
	protected function get_description(): string {
		return (string) ( $this->definition()['description'] ?? '' ) ?: $this->get_label();
	}

	/**
	 * The capability the user needs.
	 *
	 * @return string
	 */
	protected function get_capability(): string {
		return (string) ( $this->definition()['capability'] ?? '' ) ?: 'manage_shop_settings';
	}

	/**
	 * The input schema: the definition's whole one, or an object of its
	 * `input` with its `required`, refusing anything else. With nothing
	 * required it defaults to an empty object, so a client sending nothing
	 * is not refused for it.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_input_schema(): array {
		$definition = $this->definition();

		if ( isset( $definition['input_schema'] ) && is_array( $definition['input_schema'] ) ) {
			return $definition['input_schema'];
		}

		$schema = [
			'type'                 => 'object',
			'properties'           => (array) ( $definition['input'] ?? [] ),
			'additionalProperties' => false,
		];

		$required = array_values( (array) ( $definition['required'] ?? [] ) );

		if ( [] !== $required ) {
			$schema['required'] = $required;
		} else {
			$schema['default'] = [];
		}

		if ( [] === $schema['properties'] ) {
			unset( $schema['properties'] );
		}

		return $schema;
	}

	/**
	 * The output schema: a whole one (anything with a `type`), an object of
	 * the properties given, or none.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_output_schema(): array {
		$output = $this->definition()['output'] ?? [];

		if ( ! is_array( $output ) || [] === $output ) {
			return [];
		}

		return isset( $output['type'] ) ? $output : [
			'type'       => 'object',
			'properties' => $output,
		];
	}

	/**
	 * The annotations: EDD's for a read or a write, destructive for a
	 * destroy, then the definition's own.
	 *
	 * @return array<string, bool>
	 */
	protected function get_annotations(): array {
		$annotations = parent::get_annotations();

		if ( 'destroy' === Abilities::kind( $this->definition() ) ) {
			$annotations['destructive'] = true;
		}

		return array_merge( $annotations, (array) ( $this->definition()['annotations'] ?? [] ) );
	}

	/**
	 * Run the definition's `execute`.
	 *
	 * @param array<string, mixed> $input The checked input.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function run( array $input ) {
		$execute = $this->definition()['execute'] ?? null;

		if ( ! is_callable( $execute ) ) {
			return new \WP_Error( 'edd_ability_not_runnable', __( 'This ability has nothing to run.', 'arraypress' ), [ 'status' => 500 ] );
		}

		$answer = call_user_func( $execute, $input );

		return is_wp_error( $answer ) ? $answer : (array) $answer;
	}
}

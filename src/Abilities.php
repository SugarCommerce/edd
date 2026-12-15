<?php
/**
 * A plugin's abilities, registered as EDD's own
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register;

use ArrayPress\EDD\Register\Abilities\ReadAbility;
use ArrayPress\EDD\Register\Abilities\WriteAbility;

/**
 * Class Abilities
 *
 * EDD 3.7.1 registers its abilities from one list, `edd/abilities/registered`
 * (slug => class), under its own `edd` category and `edd/` names, and every
 * write ability there waits on the store owner's "let AI change store data"
 * switch (Downloads > Tools > AI). This puts a plugin's abilities on that list,
 * from the same short definitions sugarcommerce/rules and sugarcommerce/rest
 * use, so they are EDD's in every way: named `edd/{slug}`, listed with EDD's,
 * refused while the switch is off.
 *
 *     Abilities::register( 'my_plugin', [
 *         'capability' => 'manage_shop_settings',
 *         'abilities'  => static fn (): array => [
 *             'my-thing-list'   => [
 *                 'class'       => Abilities\ThingList::class,
 *                 'label'       => __( 'List things', 'my-plugin' ),
 *                 'description' => __( 'Every thing, newest first.', 'my-plugin' ),
 *                 'kind'        => 'read',
 *                 'input'       => [ 'search' => [ 'type' => 'string' ] ],
 *                 'execute'     => [ Things::class, 'list' ],
 *             ],
 *             'my-thing-create' => [
 *                 'class'    => Abilities\ThingCreate::class,
 *                 'kind'     => 'write',
 *                 'input'    => [ 'name' => [ 'type' => 'string' ] ],
 *                 'required' => [ 'name' ],
 *                 'execute'  => [ Things::class, 'create' ],
 *             ],
 *         ],
 *     ] );
 *
 * EDD builds each ability with `new $class()`, so each definition names a
 * class of its own: an empty one in the plugin, extending this package's
 * Abilities\ReadAbility (kind `read`) or Abilities\WriteAbility (`write`,
 * `destroy`), which finds its definition here by its class name:
 *
 *     final class ThingList extends ReadAbility {}
 *
 * A definition takes:
 *
 *     class        The class EDD builds (required).
 *     label        What the ability is called.
 *     description  What it does, for whoever picks it; the label when empty.
 *     kind         read, write (can be undone) or destroy (cannot): the
 *                  annotations, and which class it needs.
 *     input        The input's properties, as JSON schema by name.
 *     required     The properties it cannot do without.
 *     input_schema A whole input schema, in place of input and required.
 *     output       The answer's properties, or a whole schema (one with a `type`).
 *     execute      fn( array $input ): array|WP_Error -- does it.
 *     capability   What the user needs; the set's `capability` by default.
 *     annotations  Annotations over the kind's.
 *     note         fn( array $input, array $answer ): ?array{0: int, 1: string} --
 *                  for a write, the order or customer it changed, `[ id, 'order' ]`:
 *                  EDD notes there that an assistant changed it, and as whom.
 *     meta         More of the ability's meta, such as `cli` for sugarcommerce/cli.
 *
 * Definitions are read when EDD asks for its list, after translations load,
 * and kept for the rest of the request.
 */
final class Abilities {

	/**
	 * The kinds a definition can be, and what changes something.
	 *
	 * @var array<string, bool>
	 */
	public const array KINDS = [
		'read'    => false,
		'write'   => true,
		'destroy' => true,
	];

	/**
	 * Every registered set, by id: what makes its definitions, and its capability.
	 *
	 * @var array<string, array{abilities: array|callable, capability: string}>
	 */
	private static array $sets = [];

	/**
	 * Each set's definitions once read, by id, then slug.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private static array $definitions = [];

	/**
	 * Whether the filter is hooked.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Put a plugin's abilities on EDD's list.
	 *
	 * Registering again under the same id replaces the set.
	 *
	 * @param string               $id     The set's id: usually the plugin's prefix.
	 * @param array<string, mixed> $config {
	 *     The set.
	 *
	 *     @type array|callable $abilities  slug => definition, or a callable returning them.
	 *     @type string         $capability What an ability needs when its definition says nothing.
	 *                                      `manage_shop_settings` by default.
	 * }
	 *
	 * @return void
	 */
	public static function register( string $id, array $config ): void {
		$abilities = $config['abilities'] ?? [];

		self::$sets[ $id ] = [
			'abilities'  => is_callable( $abilities ) ? $abilities : (array) $abilities,
			'capability' => (string) ( $config['capability'] ?? '' ) ?: 'manage_shop_settings',
		];

		unset( self::$definitions[ $id ] );

		if ( ! self::$hooked ) {
			self::$hooked = true;

			add_filter( 'edd/abilities/registered', [ self::class, 'add' ] );
		}
	}

	/**
	 * Add every set's abilities to EDD's list.
	 *
	 * Hooked to `edd/abilities/registered`. A slug EDD or another plugin
	 * already holds keeps its class; a definition whose class does not fit
	 * its kind is left off.
	 *
	 * @param mixed $abilities EDD's list, slug => class.
	 *
	 * @return array<string, string>
	 */
	public static function add( $abilities ): array {
		$abilities = (array) $abilities;

		foreach ( array_keys( self::$sets ) as $id ) {
			foreach ( self::definitions( $id ) as $slug => $definition ) {
				if ( isset( $abilities[ $slug ] ) || ! self::fits( $definition ) ) {
					continue;
				}

				$abilities[ $slug ] = $definition['class'];
			}
		}

		return $abilities;
	}

	/**
	 * A set's definitions, by slug.
	 *
	 * @param string $id The set's id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions( string $id ): array {
		if ( isset( self::$definitions[ $id ] ) ) {
			return self::$definitions[ $id ];
		}

		$set = self::$sets[ $id ] ?? null;

		if ( null === $set ) {
			return [];
		}

		$abilities   = is_callable( $set['abilities'] ) ? (array) call_user_func( $set['abilities'] ) : $set['abilities'];
		$definitions = [];

		foreach ( $abilities as $slug => $definition ) {
			if ( is_array( $definition ) && '' !== (string) $slug ) {
				$definitions[ (string) $slug ] = $definition + [ 'capability' => $set['capability'] ];
			}
		}

		self::$definitions[ $id ] = $definitions;

		return $definitions;
	}

	/**
	 * The full names of a set's abilities: `edd/{slug}`.
	 *
	 * @param string $id The set's id.
	 *
	 * @return string[]
	 */
	public static function names( string $id ): array {
		return array_map( static fn ( $slug ): string => 'edd/' . $slug, array_keys( self::definitions( $id ) ) );
	}

	/**
	 * The slug and definition a class stands for.
	 *
	 * @param string $class_name The class EDD built.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	public static function find( string $class_name ): ?array {
		foreach ( array_keys( self::$sets ) as $id ) {
			foreach ( self::definitions( $id ) as $slug => $definition ) {
				if ( ( $definition['class'] ?? '' ) === $class_name ) {
					return [ $slug, $definition ];
				}
			}
		}

		return null;
	}

	/**
	 * A definition's kind, with anything unknown treated as destroy.
	 *
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return string
	 */
	public static function kind( array $definition ): string {
		$kind = (string) ( $definition['kind'] ?? '' );

		return isset( self::KINDS[ $kind ] ) ? $kind : 'destroy';
	}

	/**
	 * Forget every set (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$sets        = [];
		self::$definitions = [];
	}

	/**
	 * Whether a definition's class is the kind it says: a read on
	 * ReadAbility, anything that changes something on WriteAbility, so a
	 * write never slips past EDD's switch.
	 *
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return bool
	 */
	private static function fits( array $definition ): bool {
		$class_name = (string) ( $definition['class'] ?? '' );
		$base       = self::KINDS[ self::kind( $definition ) ] ? WriteAbility::class : ReadAbility::class;

		if ( '' !== $class_name && is_subclass_of( $class_name, $base ) ) {
			return true;
		}

		_doing_it_wrong(
			__METHOD__,
			sprintf( 'An ability\'s class has to extend %1$s; %2$s does not.', esc_html( $base ), esc_html( '' !== $class_name ? $class_name : '(none)' ) ),
			'1.0.0'
		);

		return false;
	}
}

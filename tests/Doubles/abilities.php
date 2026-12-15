<?php
/**
 * For AbilitiesTest: EDD's own ability classes, the WordPress functions they
 * call, and a plugin's ability classes.
 *
 * EDD's classes are the real ones, from the Easy Digital Downloads checked
 * out beside the libraries (or EDD_PLUGIN_DIR): the point is that the glue
 * fits EDD's base classes as they are. Without EDD, the test skips.
 *
 * @package ArrayPress\EDD\Register
 */

declare( strict_types=1 );

namespace {

	$edd_registrars_edd = rtrim( (string) ( getenv( 'EDD_PLUGIN_DIR' ) ?: dirname( __DIR__, 4 ) . '/easy-digital-downloads' ), '/' );

	define( 'EDD_REGISTRARS_HAS_EDD_ABILITIES', is_readable( $edd_registrars_edd . '/src/Abilities/Ability.php' ) );

	if ( EDD_REGISTRARS_HAS_EDD_ABILITIES ) {
		foreach ( [ 'EventManagement/SubscriberInterface', 'Abilities/Ability', 'Abilities/ReadAbility', 'Abilities/WriteAbility', 'Abilities/Loader', 'Abilities/Registry' ] as $edd_registrars_file ) {
			require_once $edd_registrars_edd . '/src/' . $edd_registrars_file . '.php';
		}
	}

	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( string $hook, $callback, int $priority = 10 ): bool {
			foreach ( $GLOBALS['edd_registrars']['actions'][ $hook ] ?? [] as $index => $hooked ) {
				if ( $hooked['callback'] === $callback ) {
					unset( $GLOBALS['edd_registrars']['actions'][ $hook ][ $index ] );
				}
			}

			return true;
		}
	}

	if ( ! function_exists( 'edd_get_option' ) ) {
		function edd_get_option( $key = '', $fallback = false ) {
			return $GLOBALS['edd_registrars_options'][ $key ] ?? $fallback;
		}
	}

	if ( ! function_exists( 'rest_validate_value_from_schema' ) ) {
		/**
		 * Only `additionalProperties: false` and `type` of each property, which
		 * is what the tests lean on.
		 */
		function rest_validate_value_from_schema( $value, $schema, $param = '' ) {
			foreach ( (array) $value as $key => $item ) {
				$property = $schema['properties'][ $key ] ?? null;

				if ( null === $property ) {
					if ( false === ( $schema['additionalProperties'] ?? true ) ) {
						return new WP_Error( 'rest_additional_properties_forbidden', $key . ' is not a valid property of Object.' );
					}

					continue;
				}

				if ( 'integer' === ( $property['type'] ?? '' ) && ! is_numeric( $item ) ) {
					return new WP_Error( 'rest_invalid_type', $key . ' is not of type integer.' );
				}
			}

			return true;
		}
	}

	if ( ! function_exists( 'rest_sanitize_value_from_schema' ) ) {
		function rest_sanitize_value_from_schema( $value, $schema, $param = '' ) {
			foreach ( (array) $value as $key => $item ) {
				if ( 'integer' === ( $schema['properties'][ $key ]['type'] ?? '' ) ) {
					$value[ $key ] = (int) $item;
				}
			}

			return $value;
		}
	}

	if ( ! function_exists( 'wp_register_ability' ) ) {
		/**
		 * Record what would be registered, after `wp_register_ability_args`
		 * as hooked.
		 */
		function wp_register_ability( string $name, array $args ) {
			foreach ( $GLOBALS['edd_registrars']['actions']['wp_register_ability_args'] ?? [] as $hooked ) {
				$args = call_user_func( $hooked['callback'], $args, $name );
			}

			$GLOBALS['edd_registrars_abilities'][ $name ] = $args;

			return (object) [ 'name' => $name ];
		}
	}

	if ( ! function_exists( 'wp_get_current_user' ) ) {
		function wp_get_current_user() {
			return (object) [
				'ID'         => 7,
				'user_login' => 'owner',
			];
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		function get_current_user_id(): int {
			return 7;
		}
	}

	if ( ! function_exists( 'edd_add_note' ) ) {
		function edd_add_note( $args = [] ) {
			$GLOBALS['edd_registrars_notes'][] = $args;

			return 1;
		}
	}
}

namespace ArrayPress\EDD\Register\Tests\Doubles\Abilities {

	if ( EDD_REGISTRARS_HAS_EDD_ABILITIES ) {
		/** A plugin's read ability. */
		final class ThingList extends \ArrayPress\EDD\Register\Abilities\ReadAbility {}

		/** A plugin's write ability. */
		final class ThingCreate extends \ArrayPress\EDD\Register\Abilities\WriteAbility {}

		/** A plugin's destroy ability. */
		final class ThingDelete extends \ArrayPress\EDD\Register\Abilities\WriteAbility {}
	}
}

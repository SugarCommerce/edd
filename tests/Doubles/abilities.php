<?php
/**
 * For AbilitiesTest: EDD's own ability classes, the WordPress functions they
 * call, and a plugin's ability classes.
 *
 * EDD's classes are the real ones, from the Easy Digital Downloads checked
 * out beside the libraries (or EDD_PLUGIN_DIR): the point is that the glue
 * fits EDD's base classes as they are. Without EDD, the test skips.
 *
 * @package SugarCommerce\EDD
 */

declare( strict_types=1 );

namespace {

	$sugarcommerce_edd_edd = rtrim( (string) ( getenv( 'EDD_PLUGIN_DIR' ) ?: dirname( __DIR__, 5 ) . '/easy-digital-downloads' ), '/' );

	define( 'SUGARCOMMERCE_EDD_HAS_EDD_ABILITIES', is_readable( $sugarcommerce_edd_edd . '/src/Abilities/Ability.php' ) );

	if ( SUGARCOMMERCE_EDD_HAS_EDD_ABILITIES ) {
		foreach ( [ 'EventManagement/SubscriberInterface', 'Abilities/Ability', 'Abilities/ReadAbility', 'Abilities/WriteAbility', 'Abilities/Loader', 'Abilities/Registry' ] as $sugarcommerce_edd_file ) {
			require_once $sugarcommerce_edd_edd . '/src/' . $sugarcommerce_edd_file . '.php';
		}
	}

	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( string $hook, $callback, int $priority = 10 ): bool {
			foreach ( $GLOBALS['sugarcommerce_edd']['actions'][ $hook ] ?? [] as $index => $hooked ) {
				if ( $hooked['callback'] === $callback ) {
					unset( $GLOBALS['sugarcommerce_edd']['actions'][ $hook ][ $index ] );
				}
			}

			return true;
		}
	}

	if ( ! function_exists( 'edd_get_option' ) ) {
		function edd_get_option( $key = '', $fallback = false ) {
			return $GLOBALS['sugarcommerce_edd_options'][ $key ] ?? $fallback;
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
			foreach ( $GLOBALS['sugarcommerce_edd']['actions']['wp_register_ability_args'] ?? [] as $hooked ) {
				$args = call_user_func( $hooked['callback'], $args, $name );
			}

			$GLOBALS['sugarcommerce_edd_abilities'][ $name ] = $args;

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
			$GLOBALS['sugarcommerce_edd_notes'][] = $args;

			return 1;
		}
	}
}

namespace SugarCommerce\EDD\Tests\Doubles\Abilities {

	if ( SUGARCOMMERCE_EDD_HAS_EDD_ABILITIES ) {
		/** A plugin's read ability. */
		final class ThingList extends \SugarCommerce\EDD\Abilities\ReadAbility {}

		/** A plugin's write ability. */
		final class ThingCreate extends \SugarCommerce\EDD\Abilities\WriteAbility {}

		/** A plugin's destroy ability. */
		final class ThingDelete extends \SugarCommerce\EDD\Abilities\WriteAbility {}
	}
}

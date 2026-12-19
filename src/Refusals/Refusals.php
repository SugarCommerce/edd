<?php
/**
 * The logs of refused checkouts this copy of the library keeps.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

defined( 'ABSPATH' ) || exit;

/**
 * Register a plugin's log once, and find it again where a refusal is made.
 *
 * Each plugin bundles its own, prefixed copy of the library, so this
 * registry only ever holds that plugin's logs.
 *
 * @since 1.0.0
 */
final class Refusals {

	/**
	 * The logs, by id.
	 *
	 * @var array<string, Log>
	 * @since 1.0.0
	 */
	private static array $logs = [];

	/**
	 * Register a log and hook it in: the list, the clear-out, the personal
	 * data tools and EDD's log registry.
	 *
	 * Call it on `init` or later, so the words in the settings are
	 * translated. A second call with the same id replaces nothing and
	 * returns the first.
	 *
	 * @param string               $id     The plugin's id.
	 * @param array<string, mixed> $config See README.
	 *
	 * @return Log
	 * @since 1.0.0
	 */
	public static function register( string $id, array $config ): Log {
		if ( ! isset( self::$logs[ $id ] ) ) {
			self::$logs[ $id ] = ( new Log( $id, $config ) )->listen();
		}

		return self::$logs[ $id ];
	}

	/**
	 * A registered log.
	 *
	 * @param string $id The plugin's id.
	 *
	 * @return Log|null
	 * @since 1.0.0
	 */
	public static function get( string $id ): ?Log {
		return self::$logs[ $id ] ?? null;
	}

	/**
	 * Forget every log, between tests.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function reset(): void {
		self::$logs = [];
	}
}

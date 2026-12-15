<?php
/**
 * A read ability made from a definition
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register\Abilities;

/**
 * Class ReadAbility
 *
 * EDD's read ability, answering from a definition registered with
 * ArrayPress\EDD\Register\Abilities. A plugin extends it once per read
 * ability, with nothing in the class, so EDD has a class to build:
 *
 *     final class ThingList extends ReadAbility {}
 *
 * EDD checks the input against the schema and filters the answer through
 * `edd/abilities/read_output`, as it does for its own.
 */
abstract class ReadAbility extends \EDD\Abilities\ReadAbility {

	use Defined;

	/**
	 * Read what the ability describes.
	 *
	 * @param array<string, mixed> $input The checked input.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function read_data( array $input ) {
		return $this->run( $input );
	}
}

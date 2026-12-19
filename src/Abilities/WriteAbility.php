<?php
/**
 * A write ability made from a definition
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Abilities;

/**
 * Class WriteAbility
 *
 * EDD's write ability, answering from a definition registered with
 * SugarCommerce\EDD\Abilities. A plugin extends it once per ability
 * that changes something (kind `write` or `destroy`), with nothing in the
 * class:
 *
 *     final class ThingCreate extends WriteAbility {}
 *
 * Being EDD's, it is refused while the store has not let abilities change
 * its data (Downloads > Tools > AI), whoever asks.
 */
abstract class WriteAbility extends \EDD\Abilities\WriteAbility {

	use Defined;

	/**
	 * Make the change the ability describes.
	 *
	 * @param array<string, mixed> $input The checked input.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function write_data( array $input ) {
		return $this->run( $input );
	}
}

<?php
/**
 * A write ability made from a definition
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
 * Class WriteAbility
 *
 * EDD's write ability, answering from a definition registered with
 * ArrayPress\EDD\Register\Abilities. A plugin extends it once per ability
 * that changes something (kind `write` or `destroy`), with nothing in the
 * class:
 *
 *     final class ThingCreate extends WriteAbility {}
 *
 * Being EDD's, it is refused while the store has not let abilities change
 * its data (Downloads > Tools > AI), whoever asks. When the definition's
 * `note` names the order or customer a write changed, EDD notes there who
 * changed it.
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
		$answer = $this->run( $input );
		$note   = $this->definition()['note'] ?? null;

		if ( is_wp_error( $answer ) || ! is_callable( $note ) ) {
			return $answer;
		}

		$changed = call_user_func( $note, $input, $answer );

		if ( is_array( $changed ) && (int) ( $changed[0] ?? 0 ) > 0 && '' !== (string) ( $changed[1] ?? '' ) ) {
			$this->log_note( (int) $changed[0], (string) $changed[1] );
		}

		return $answer;
	}
}

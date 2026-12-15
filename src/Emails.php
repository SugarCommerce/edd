<?php
/**
 * Emails a plugin registers with EDD, sent on a store that has never shown them.
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register;

/**
 * Makes sure an email a plugin adds to EDD has its row before it is sent.
 *
 * EDD keeps each email's subject, wording and on/off switch in a row of its
 * emails table, and adds the row the first time Downloads > Emails lists the
 * email. An email type sent before that is meant to add the row itself, but
 * EDD's installer answers false when it runs nested inside the type's own
 * lookup (the row goes in, its id does not come back), so the type finds no
 * row, decides it is switched off, and sends nothing. On a new store the
 * first of every plugin email was dropped without a word.
 *
 * Register an email's ids once with {@see Emails::install_before_sending()}
 * and every send of them, from anywhere, installs the row first when it is
 * missing. {@see Emails::ensure_installed()} does the same for one email,
 * when it is called directly.
 *
 * @since 1.0.0
 */
final class Emails {

	/**
	 * The filter EDD runs at the end of an email type's should_send(), with
	 * the email's id appended.
	 *
	 * @since 1.0.0
	 */
	public const string SHOULD_SEND_FILTER = 'edd_should_send_email_';

	/**
	 * Install these emails' rows, when missing, before they are sent.
	 *
	 * Hooks EDD's should-send filter for each id. It only does anything when
	 * EDD said no, and then answers the question EDD asked -- is there a row,
	 * and is it switched on -- again, once the row is in. An email the store
	 * owner switched off stays off. Runs first, so a plugin's own filter on
	 * the same hook still has the last word.
	 *
	 * @param string ...$email_ids The emails' ids, as registered with EDD.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function install_before_sending( string ...$email_ids ): void {
		foreach ( $email_ids as $email_id ) {
			if ( '' === $email_id ) {
				continue;
			}

			add_filter( self::SHOULD_SEND_FILTER . $email_id, [ self::class, 'should_send' ], 1, 2 );
		}
	}

	/**
	 * Put an email's row in EDD's emails table, when it is not there yet.
	 *
	 * Installed through the email's template, as Downloads > Emails would,
	 * so the row carries the template's defaults: subject, heading, wording
	 * and whether it starts switched on.
	 *
	 * @param string $email_id The email's id, as registered with EDD.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function ensure_installed( string $email_id ): void {
		if ( '' === $email_id || ! function_exists( 'edd_get_email' ) || ! function_exists( 'edd_get_email_registry' ) ) {
			return;
		}

		if ( edd_get_email( $email_id ) ) {
			return;
		}

		$template = edd_get_email_registry()->get_email_by_id( $email_id );

		if ( $template && method_exists( $template, 'install' ) ) {
			$template->install();
		}
	}

	/**
	 * Whether an email should send, once its row is installed.
	 *
	 * The callback for {@see Emails::install_before_sending()}.
	 *
	 * @param mixed $should_send What EDD decided.
	 * @param mixed $email       The email type being sent.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function should_send( $should_send, $email = null ): bool {
		if ( $should_send ) {
			return true;
		}

		$email_id = self::email_id( $email );

		if ( '' === $email_id ) {
			return false;
		}

		self::ensure_installed( $email_id );

		$row = edd_get_email( $email_id );

		return $row && $row->is_enabled();
	}

	/**
	 * The id of the email being sent, from the type or, failing that, the filter's name.
	 *
	 * @param mixed $email The email type.
	 *
	 * @return string
	 */
	private static function email_id( $email ): string {
		if ( is_object( $email ) && method_exists( $email, 'get_id' ) ) {
			return (string) $email->get_id();
		}

		$filter = (string) current_filter();

		return str_starts_with( $filter, self::SHOULD_SEND_FILTER ) ? substr( $filter, strlen( self::SHOULD_SEND_FILTER ) ) : '';
	}
}

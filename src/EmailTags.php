<?php
/**
 * Email Tags
 *
 * @package     SugarCommerce\EDD
 * @copyright   Copyright (c) 2024, ArrayPress Limited
 * @license     GPL2+
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD;

use Throwable;

/**
 * Adds a plugin's tags to EDD's emails, through edd_add_email_tag().
 *
 *     EmailTags::register( [
 *         'sale_savings' => [
 *             'label'       => __( 'Sale Savings', 'my-plugin' ),
 *             'description' => __( 'What the order saved.', 'my-plugin' ),
 *             'callback'    => [ Tags::class, 'sale_savings' ],
 *             'contexts'    => [ 'order' ],
 *             'recipients'  => [ 'admin' ],
 *         ],
 *     ] );
 *
 * A tag takes:
 *
 *     callback     fn( int $object_id, ?object $object, Email|string $email ): string (required).
 *     label        What the tag is called in the editor. EDD makes one from the name when empty.
 *     description  What the tag shows.
 *     contexts     The emails it can be used in, by context. EDD's default is `order`.
 *     recipients   Who the emails can be to: admin, customer and so on. Any, by default.
 *
 * EDD reads its tags once, when an email first needs them. Tags registered
 * before that wait for it; after it, they are added straight away.
 *
 * EDD does not catch what a tag's callback throws, so one that throws breaks
 * the whole email. Each callback is wrapped: one that throws leaves its tag
 * empty, and the error goes to EDD's debug log.
 */
final class EmailTags {

	/**
	 * Add tags to EDD's emails.
	 *
	 * A tag without a callable `callback` is left out, with a notice.
	 *
	 * @param array<string, array<string, mixed>> $tags Tag name => definition.
	 *
	 * @return void
	 */
	public static function register( array $tags ): void {
		if ( did_action( 'edd_add_email_tags' ) ) {
			self::add( $tags );

			return;
		}

		add_action( 'edd_add_email_tags', static fn() => self::add( $tags ) );
	}

	/**
	 * Hand the tags to EDD.
	 *
	 * @param array<string, array<string, mixed>> $tags Tag name => definition.
	 *
	 * @return void
	 */
	private static function add( array $tags ): void {
		foreach ( $tags as $name => $tag ) {
			$name     = (string) $name;
			$callback = $tag['callback'] ?? null;

			if ( '' === $name || ! is_callable( $callback ) ) {
				_doing_it_wrong(
					__METHOD__,
					sprintf( 'The email tag "%s" needs a name and a callable callback.', esc_html( $name ) ),
					'1.0.0'
				);

				continue;
			}

			edd_add_email_tag(
				$name,
				(string) ( $tag['description'] ?? '' ),
				self::guard( $name, $callback ),
				(string) ( $tag['label'] ?? '' ),
				$tag['contexts'] ?? null,
				$tag['recipients'] ?? null
			);
		}
	}

	/**
	 * A tag's callback, made safe to call inside an email.
	 *
	 * What it returns becomes a string, null an empty one. A callback that
	 * throws gives an empty tag, logged to EDD's debug log.
	 *
	 * @param string   $name     The tag's name, for the log.
	 * @param callable $callback The tag's callback.
	 *
	 * @return callable
	 */
	private static function guard( string $name, callable $callback ): callable {
		return static function ( $object_id, $email_object = null, $email = null ) use ( $name, $callback ): string {
			try {
				return (string) ( call_user_func( $callback, $object_id, $email_object, $email ) ?? '' );
			} catch ( Throwable $e ) {
				edd_debug_log( sprintf( 'Email tag {%s}: %s', $name, $e->getMessage() ) );

				return '';
			}
		};
	}
}

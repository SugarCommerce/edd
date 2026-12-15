<?php
/**
 * Titles in EDD's admin header bar for a plugin's own pages
 *
 * @package     ArrayPress\EDD\Register
 * @copyright   Copyright 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @version     1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace ArrayPress\EDD\Register;

/**
 * Class PageTitles
 *
 * EDD heads every page under Downloads with its own bar, titled from the
 * page's slug unless told otherwise: a plugin's `edd-fee-rules-test` page
 * reads "Fee-rules-test". This names them, by page:
 *
 *     PageTitles::register( [
 *         'edd-fee-rules'      => __( 'Fee Rules', 'my-plugin' ),
 *         'edd-fee-rules-test' => __( 'Test a Cart', 'my-plugin' ),
 *     ] );
 *
 * Every registration shares one filter; a later title for the same page
 * replaces an earlier one.
 */
final class PageTitles {

	/**
	 * The titles, by page.
	 *
	 * @var array<string, string>
	 */
	private static array $titles = [];

	/**
	 * Whether the filter is hooked.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Name pages in EDD's header bar.
	 *
	 * @param array<string, string> $titles Titles, by page slug.
	 *
	 * @return void
	 */
	public static function register( array $titles ): void {
		foreach ( $titles as $page => $title ) {
			self::$titles[ (string) $page ] = (string) $title;
		}

		if ( ! self::$hooked ) {
			self::$hooked = true;

			add_filter( 'edd_settings_page_title', [ self::class, 'title' ], 10, 2 );
		}
	}

	/**
	 * The title for a page: its registered one, or EDD's.
	 *
	 * @param mixed  $title The title EDD worked out.
	 * @param string $page  The page's slug.
	 *
	 * @return mixed
	 */
	public static function title( $title, $page = '' ) {
		return self::$titles[ (string) $page ] ?? $title;
	}

	/**
	 * Forget every title (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$titles = [];
		self::$hooked = false;
	}
}

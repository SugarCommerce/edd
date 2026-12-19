<?php
/**
 * The list's cells.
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
 * Each returns escaped markup, built from what the entry already holds:
 * no cell asks the database anything.
 *
 * @since 1.0.0
 */
final class Cells {

	/**
	 * What was refused: the plugin's own cell (`subject.cell`), or the
	 * subject in bold.
	 *
	 * @param Log   $log   The log.
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function subject( Log $log, Entry $entry ): string {
		$cell = ( (array) $log->setting( 'subject', [] ) )['cell'] ?? null;

		return is_callable( $cell ) ? (string) $cell( $entry ) : '<strong>' . esc_html( $entry->subject ) . '</strong>';
	}

	/**
	 * Why: the reason, and the rule that matched under it.
	 *
	 * @param Log   $log   The log.
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function reason( Log $log, Entry $entry ): string {
		$html = esc_html( $log->reason_label( $entry->reason ) );

		if ( '' !== $entry->rule() ) {
			$html .= sprintf(
				'<br><span class="description">%s</span>',
				/* translators: %s: the rule that matched -- a pattern, a country. */
				esc_html( sprintf( __( 'Matched %s', 'sugarcommerce' ), $entry->rule() ) )
			);
		}

		return $html;
	}

	/**
	 * Who: the email given, or a dash when there was none.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function email( Entry $entry ): string {
		if ( '' === $entry->email ) {
			return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'No email given', 'sugarcommerce' ) . '</span>';
		}

		return sprintf( '<a href="mailto:%1$s">%2$s</a>', esc_attr( $entry->email ), esc_html( $entry->email ) );
	}

	/**
	 * What: the products in the cart, one a line.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function products( Entry $entry ): string {
		$names = Cart::names( $entry );

		if ( [] === $names ) {
			return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'Empty cart', 'sugarcommerce' ) . '</span>';
		}

		return implode( '<br>', array_map( 'esc_html', $names ) );
	}

	/**
	 * How much: the cart's total in its own currency.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function total( Entry $entry ): string {
		return esc_html( Cart::total( $entry ) );
	}
}

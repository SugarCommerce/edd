<?php
/**
 * A log's entries in WordPress's personal data export and erasure.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

use SugarCommerce\Privacy\PersonalData;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Export Personal Data and Erase Personal Data, for the refused
 * checkouts an address gave.
 *
 * Found by the email kept with the entry, the address the buyer typed or
 * the account's. The export carries what was kept about them: when, why,
 * what was refused (their country, their IP address), the browser where the
 * plugin kept it, and the cart. Erasing removes the entries outright --
 * nothing in them is a record anyone has to keep.
 *
 * @since 1.0.0
 */
final class Privacy {

	/**
	 * The group's key.
	 *
	 * @since 1.0.0
	 */
	public const string GROUP = 'refused-checkouts';

	/**
	 * For one log.
	 *
	 * @param Log $log The log.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly Log $log ) {}

	/**
	 * Register the exporter and the eraser with WordPress.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		$name = (string) $this->log->setting( 'name', '' );

		( new PersonalData( $this->log->id(), '' !== $name ? $name : $this->log->label(), [ self::GROUP => $this->group() ] ) )->register();
	}

	/**
	 * The group, as sugarcommerce/privacy takes it.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function group(): array {
		$log     = $this->log;
		$subject = (array) $log->setting( 'subject', [] );
		$name    = $subject['name'] ?? null;

		$fields = [
			'date_created' => [
				'label' => __( 'Date', 'sugarcommerce' ),
				'value' => static fn( array $row, $entry ): string => $entry instanceof Entry ? self::date( $entry ) : '',
			],
			'reason'       => [
				'label' => __( 'Reason', 'sugarcommerce' ),
				'value' => static fn( array $row, $entry ): string => $entry instanceof Entry ? $log->reason_label( $entry->reason ) : '',
			],
			'subject'      => [
				'label' => (string) ( $subject['label'] ?? __( 'Refused', 'sugarcommerce' ) ),
				// By its name where the plugin gives one: "Germany", not "DE".
				'value' => static fn( array $row, $entry ): string => $entry instanceof Entry
					? ( is_callable( $name ) ? (string) $name( $entry ) : $entry->subject )
					: '',
			],
			'email'        => __( 'Email', 'sugarcommerce' ),
		];

		// The plugin's own facts -- an IP address's browser -- by their labels.
		foreach ( (array) $log->setting( 'facts', [] ) as $key => $label ) {
			$fields[ 'fact_' . $key ] = [
				'label' => (string) $label,
				'value' => static fn( array $row, $entry ): string => $entry instanceof Entry ? $entry->fact( (string) $key ) : '',
			];
		}

		$fields['total']    = [
			'label' => __( 'Cart total', 'sugarcommerce' ),
			'value' => static fn( array $row, $entry ): string => $entry instanceof Entry ? Cart::total( $entry ) : '',
		];
		$fields['products'] = [
			'label' => __( 'Products', 'sugarcommerce' ),
			'value' => static fn( array $row, $entry ): string => $entry instanceof Entry ? implode( ', ', Cart::names( $entry ) ) : '',
		];

		return [
			'label'       => $log->label(),
			'description' => __( 'Checkouts the store refused, with the details kept about each.', 'sugarcommerce' ),
			'find'        => static fn( string $email, int $page, int $per_page ): array => $log->for_email( $email, $page, $per_page ),
			'per_page'    => Log::BATCH,
			'fields'      => $fields,
			'item_id'     => 'id',
			'erase'       => static function ( string $email ) use ( $log ): array {
				$removed = $log->erase( $email, Log::BATCH );

				return [
					'removed'  => $removed,
					'retained' => false,
					// A full batch may have more behind it: WordPress asks again.
					'done'     => $removed < Log::BATCH,
				];
			},
		];
	}

	/**
	 * When, in the site's time zone and formats.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function date( Entry $entry ): string {
		$time = strtotime( $entry->date_created . ' UTC' );

		return false === $time ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}

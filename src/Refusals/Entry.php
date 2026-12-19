<?php
/**
 * One refused checkout, as the list, the export and an action read it.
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
 * A row of EDD's logs table, with its two meta values read out.
 *
 * Where each part is kept, and why:
 *
 * * `title` is the subject -- the country code, the IP address -- so the
 *   list's search box finds it (EDD's logs search title and content).
 * * `content` is the email the buyer typed, so the same search finds an
 *   address, and a personal data request finds its rows by one column.
 * * `reason` is its own meta value, so the list can be narrowed to one.
 * * `facts` is everything else in one meta value: the rule that matched,
 *   the cart, and whatever the plugin added -- one insert per refusal.
 *
 * Built only from rows whose meta EDD's query has already read in one go
 * (its `update_meta_cache`), so reading an entry costs no query.
 *
 * @since 1.0.0
 */
final class Entry {

	/**
	 * An entry.
	 *
	 * @param int                  $id           The log row's id.
	 * @param string               $date_created When, in UTC (`Y-m-d H:i:s`).
	 * @param string               $reason       The reason's key.
	 * @param string               $subject      What was refused: a country code, an address.
	 * @param string               $email        The email the buyer gave, or ''.
	 * @param int                  $user_id      The signed-in account, or 0.
	 * @param array<string, mixed> $facts        The rule, the cart and the plugin's own facts.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $date_created,
		public readonly string $reason,
		public readonly string $subject,
		public readonly string $email,
		public readonly int $user_id,
		public readonly array $facts = [],
	) {}

	/**
	 * An entry from a row of EDD's logs table.
	 *
	 * @param object $log An `EDD\Logs\Log`, or anything with its fields.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function from_log( object $log ): self {
		$id    = (int) ( $log->id ?? 0 );
		$facts = function_exists( 'edd_get_log_meta' ) ? edd_get_log_meta( $id, Log::FACTS, true ) : [];

		return new self(
			$id,
			(string) ( $log->date_created ?? '' ),
			function_exists( 'edd_get_log_meta' ) ? (string) edd_get_log_meta( $id, Log::REASON, true ) : '',
			(string) ( $log->title ?? '' ),
			(string) ( $log->content ?? '' ),
			(int) ( $log->user_id ?? 0 ),
			is_array( $facts ) ? $facts : []
		);
	}

	/**
	 * One fact, as a string.
	 *
	 * @param string $key The fact's key.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function fact( string $key ): string {
		$value = $this->facts[ $key ] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The rule that matched -- a pattern, a country -- or ''.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function rule(): string {
		return $this->fact( 'rule' );
	}

	/**
	 * The cart's total when it was refused.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function total(): float {
		return (float) ( $this->facts['total'] ?? 0 );
	}

	/**
	 * The cart's currency.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function currency(): string {
		return $this->fact( 'currency' );
	}

	/**
	 * What was in the cart: a list of `id`, `price_id` and `quantity`.
	 *
	 * @return array<int, array{id: int, price_id: int|null, quantity: int}>
	 * @since 1.0.0
	 */
	public function products(): array {
		return Cart::clean_items( (array) ( $this->facts['products'] ?? [] ) );
	}
}

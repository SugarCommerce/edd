<?php
/**
 * One plugin's log of refused checkouts.
 *
 * @package     SugarCommerce\EDD\Refusals
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Refusals;

use InvalidArgumentException;
use SugarCommerce\CustomTables\Retention;

defined( 'ABSPATH' ) || exit;

/**
 * Refused checkouts in EDD's own logs table, under one log type.
 *
 * No table of its own: EDD's `edd_logs` is a general log with a `type`
 * column. A plugin's entries are one type -- kept to EDD's twenty
 * characters -- with the reason in a meta value.
 *
 * What a Log does, once listen() has hooked it:
 *
 * * writes an entry for a refusal (record()), with the cart and the email;
 * * lists them as a view of EDD's Tools > Logs (View, from `edd_log_views`);
 * * clears out entries older than the plugin's setting, a bounded batch a
 *   day (sugarcommerce/custom-tables's Retention, on WP-Cron);
 * * answers WordPress's personal data export and erasure for an address
 *   (Privacy, on sugarcommerce/privacy);
 * * names the type in EDD's log registry (`edd_registered_log_types`, since
 *   EDD 3.6.4). For a type that is not prunable that feeds only the table
 *   on Tools > Logs > Settings; the views there come from `edd_log_views`.
 *
 * @since 1.0.0
 */
final class Log {

	/**
	 * The meta key the reason is kept under.
	 *
	 * @since 1.0.0
	 */
	public const string REASON = 'refusal_reason';

	/**
	 * The meta key everything else is kept under.
	 *
	 * @since 1.0.0
	 */
	public const string FACTS = 'refusal_facts';

	/**
	 * The longest log type EDD's column holds.
	 *
	 * @since 1.0.0
	 */
	public const int TYPE_LENGTH = 20;

	/**
	 * The most entries one run of the clear-out removes, a batch at a time.
	 *
	 * @since 1.0.0
	 */
	public const int PRUNE_LIMIT = 1000;

	/**
	 * Entries removed at a time, by the clear-out and by an erasure; and
	 * entries a page of the personal data export.
	 *
	 * @since 1.0.0
	 */
	public const int BATCH = 100;

	/**
	 * The clear-out, once made.
	 *
	 * @since 1.0.0
	 */
	private ?Retention $retention = null;

	/**
	 * Whether listen() has run.
	 *
	 * @since 1.0.0
	 */
	private bool $listening = false;

	/**
	 * A log.
	 *
	 * @param string               $id     The plugin's id: hooks, the cron job, the
	 *                                     list's id and the personal data id start with it.
	 * @param array<string, mixed> $config See README.
	 *
	 * @throws InvalidArgumentException When the id or the type cannot be used.
	 * @since 1.0.0
	 */
	public function __construct( private readonly string $id, private array $config ) {
		if ( 1 !== preg_match( '/^[a-z0-9_-]{1,64}$/D', $id ) ) {
			throw new InvalidArgumentException( 'A refusal log id is lower-case letters, digits, underscores and hyphens.' );
		}

		$type = (string) ( $config['type'] ?? '' );

		if ( '' === $type || strlen( $type ) > self::TYPE_LENGTH || sanitize_key( $type ) !== $type ) {
			throw new InvalidArgumentException( 'A refusal log type is a key of at most 20 characters.' );
		}

		$this->config += [
			'label'   => '',
			'name'    => '',
			'reasons' => [],
			'days'    => 90,
			'subject' => [],
			'facts'   => [],
			'view'    => [],
		];
	}

	/**
	 * The plugin's id.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * The log type its entries are under.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function type(): string {
		return (string) $this->config['type'];
	}

	/**
	 * A setting, as given.
	 *
	 * @param string $key       The key.
	 * @param mixed  $otherwise When it is not set.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function setting( string $key, mixed $otherwise = null ): mixed {
		return $this->config[ $key ] ?? $otherwise;
	}

	/**
	 * What the log is called: its row in the table on EDD's Tools > Logs >
	 * Settings, its view there unless `view.label` says otherwise, and the
	 * personal data export.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function label(): string {
		return '' !== (string) $this->config['label'] ? (string) $this->config['label'] : __( 'Refused checkouts', 'sugarcommerce' );
	}

	/**
	 * What an entry's subject is called: the plugin's name for it
	 * ("Germany", not "DE") where it gives one.
	 *
	 * @param Entry $entry The entry.
	 *
	 * @return string Plain text.
	 * @since 1.0.0
	 */
	public function name( Entry $entry ): string {
		$name = ( (array) $this->config['subject'] )['name'] ?? null;

		return is_callable( $name ) ? (string) $name( $entry ) : $entry->subject;
	}

	/**
	 * The reasons, by key, in the plugin's words.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function reasons(): array {
		$reasons = $this->config['reasons'];
		$reasons = is_callable( $reasons ) ? $reasons() : $reasons;

		return array_map( 'strval', (array) $reasons );
	}

	/**
	 * A reason's words, or its key for one nobody registered.
	 *
	 * @param string $reason The reason's key.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function reason_label( string $reason ): string {
		return $this->reasons()[ $reason ] ?? $reason;
	}

	/**
	 * How many days an entry is kept; 0 keeps them for ever.
	 *
	 * Through `{id}_refusal_log_days`.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function days(): int {
		$days = $this->config['days'];
		$days = is_callable( $days ) ? $days() : $days;

		return max( 0, (int) apply_filters( $this->id . '_refusal_log_days', (int) $days ) );
	}

	/**
	 * Hook everything in: the view on EDD's Tools > Logs, the clear-out,
	 * the personal data tools and EDD's log registry. Once.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function listen(): self {
		if ( $this->listening ) {
			return $this;
		}

		$this->listening = true;

		$this->retention()->listen();

		( new Privacy( $this ) )->register();

		add_filter( 'edd_registered_log_types', [ $this, 'register_type' ] );

		if ( is_admin() ) {
			( new View( $this ) )->register();
		}

		return $this;
	}

	/**
	 * Write down a refused checkout.
	 *
	 * Called where the refusal is made, after the error is set. The cart and
	 * the email are read here; the plugin gives what only it knows.
	 *
	 * @param string               $reason  The reason's key.
	 * @param string               $subject What was refused: a country code, an address.
	 * @param array<string, mixed> $facts   The rule that matched (`rule`) and anything else to keep.
	 * @param array<string, mixed> $posted  The posted checkout data, for the email.
	 *
	 * @return int The entry's id, or 0 when nothing was written.
	 * @since 1.0.0
	 */
	public function record( string $reason, string $subject, array $facts = [], array $posted = [] ): int {
		if ( ! function_exists( 'edd_add_log' ) ) {
			return 0;
		}

		$reason  = sanitize_key( $reason );
		$subject = mb_substr( sanitize_text_field( $subject ), 0, 200 );
		$facts   = array_merge( Cart::snapshot(), $facts );
		$email   = Cart::email( $posted );

		/**
		 * Filter whether a refused checkout is written down.
		 *
		 * @param bool                 $record  Whether to write it.
		 * @param string               $reason  The reason's key.
		 * @param string               $subject What was refused.
		 * @param array<string, mixed> $facts   The rule, the cart and the plugin's facts.
		 * @param string               $email   The email given, or ''.
		 */
		if ( ! apply_filters( $this->id . '_record_refusal', true, $reason, $subject, $facts, $email ) ) {
			return 0;
		}

		$id = (int) edd_add_log(
			[
				// No object: a refusal is about a checkout that never became
				// an order. EDD asks for null to say so on purpose.
				'object_type' => null,
				'object_id'   => 0,
				'user_id'     => get_current_user_id(),
				'type'        => $this->type(),
				'title'       => $subject,
				'content'     => $email,
			]
		);

		if ( $id < 1 ) {
			return 0;
		}

		edd_add_log_meta( $id, self::REASON, $reason, true );
		edd_add_log_meta( $id, self::FACTS, $facts, true );

		/**
		 * Fires once a refused checkout is written down.
		 *
		 * @param int    $id      The entry's id.
		 * @param string $reason  The reason's key.
		 * @param string $subject What was refused.
		 */
		do_action( $this->id . '_refusal_recorded', $id, $reason, $subject );

		return $id;
	}

	/**
	 * A page of entries.
	 *
	 * The same queries however many rows the page holds. On a cold cache
	 * EDD's (BerlinDB's) query reads the matching ids, then those rows, then
	 * their meta -- `update_meta_cache` is on by default -- and Cart::prime()
	 * reads every product they name, with its meta, all at once.
	 *
	 * @param array<string, mixed> $query EDD log query arguments; the type is added.
	 *
	 * @return Entry[]
	 * @since 1.0.0
	 */
	public function entries( array $query = [] ): array {
		if ( ! function_exists( 'edd_get_logs' ) ) {
			return [];
		}

		$rows = edd_get_logs( $this->scoped( $query ) );

		$entries = array_map( [ Entry::class, 'from_log' ], array_filter( (array) $rows, 'is_object' ) );

		Cart::prime( $entries );

		return array_values( $entries );
	}

	/**
	 * How many entries match.
	 *
	 * @param array<string, mixed> $query EDD log query arguments; the type is added.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function count( array $query = [] ): int {
		if ( ! function_exists( 'edd_count_logs' ) ) {
			return 0;
		}

		return (int) edd_count_logs( array_diff_key( $this->scoped( $query ), array_flip( [ 'number', 'offset', 'orderby', 'order' ] ) ) );
	}

	/**
	 * One entry, if it is this log's.
	 *
	 * @param int $id The entry's id.
	 *
	 * @return Entry|null
	 * @since 1.0.0
	 */
	public function entry( int $id ): ?Entry {
		if ( $id < 1 ) {
			return null;
		}

		$entries = $this->entries(
			[
				'id'     => $id,
				'number' => 1,
			]
		);

		return $entries[0] ?? null;
	}

	/**
	 * The entries an email address gave, a page at a time, oldest first.
	 *
	 * @param string $email    The address.
	 * @param int    $page     From 1.
	 * @param int    $per_page How many a page.
	 *
	 * @return Entry[]
	 * @since 1.0.0
	 */
	public function for_email( string $email, int $page = 1, int $per_page = self::BATCH ): array {
		$email = strtolower( trim( $email ) );

		if ( '' === $email ) {
			return [];
		}

		return $this->entries(
			[
				'content' => $email,
				'number'  => max( 1, $per_page ),
				'offset'  => max( 0, $page - 1 ) * max( 1, $per_page ),
				'orderby' => 'id',
				'order'   => 'ASC',
			]
		);
	}

	/**
	 * Remove a batch of the entries an email address gave.
	 *
	 * @param string $email The address.
	 * @param int    $limit At most this many.
	 *
	 * @return int How many went.
	 * @since 1.0.0
	 */
	public function erase( string $email, int $limit = self::BATCH ): int {
		$email = strtolower( trim( $email ) );

		return '' === $email ? 0 : $this->remove( $this->ids( [ 'content' => $email ], $limit ) );
	}

	/**
	 * Remove a batch of entries made before a moment: the clear-out's sweep.
	 *
	 * @param string $before UTC, `Y-m-d H:i:s`; older entries go.
	 * @param int    $limit  At most this many.
	 *
	 * @return int How many went.
	 * @since 1.0.0
	 */
	public function sweep( string $before, int $limit ): int {
		if ( '' === $before ) {
			return 0;
		}

		return $this->remove(
			$this->ids(
				[
					'date_created_query' => [
						[
							'column'    => 'date_created',
							'before'    => $before,
							'inclusive' => false,
						],
					],
				],
				$limit
			)
		);
	}

	/**
	 * The clear-out: entries older than days(), a bounded batch at a time,
	 * from a daily WP-Cron job named `{id}_prune_refusals`.
	 *
	 * @return Retention
	 * @since 1.0.0
	 */
	public function retention(): Retention {
		if ( null !== $this->retention ) {
			return $this->retention;
		}

		$this->retention = ( new Retention( $this->id, [ 'job' => $this->job() ] ) )->register(
			'refusals',
			[
				'sweep'  => [ $this, 'sweep' ],
				'days'   => [ $this, 'days' ],
				'paused' => static fn(): bool => ! function_exists( 'edd_get_logs' ),
				'batch'  => self::BATCH,
				'limit'  => self::PRUNE_LIMIT,
			]
		);

		return $this->retention;
	}

	/**
	 * The daily clear-out's cron hook.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function job(): string {
		return $this->id . '_prune_refusals';
	}

	/**
	 * Name this log's type in EDD's log registry.
	 *
	 * Without it the table on Tools > Logs > Settings lists the type as
	 * "Unregistered log type: …". Not prunable there, and the clear-out
	 * stays the library's own: EDD's log pruning is off by default twice
	 * over, in EDD 3.7 -- a global switch, `log_pruning_enabled`
	 * (src/Cron/Components/LogPruning.php:78), and each type `enabled` =>
	 * false until it is turned on (src/Admin/Tools/LogSettings.php:164-167).
	 * Left to it, the buyers' emails and IP addresses in these entries would
	 * be kept for ever unless the store owner found both switches.
	 *
	 * @param array<string, array<string, mixed>> $types EDD's log types.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function register_type( $types ): array {
		$types = (array) $types;

		$types[ $this->type() ] = [
			'label'            => $this->label(),
			'table'            => 'edd_logs',
			'meta_table'       => 'edd_logmeta',
			'meta_foreign_key' => 'edd_log_id',
			'query_class'      => 'EDD\\Database\\Queries\\Log',
			'query_args'       => [ 'type' => $this->type() ],
			'prunable'         => false,
			'default_days'     => $this->days(),
			'description'      => (string) ( $this->config['description'] ?? '' ),
			'component'        => 'log',
		];

		return $types;
	}

	/**
	 * The ids of a batch of this log's entries, oldest first.
	 *
	 * @param array<string, mixed> $query EDD log query arguments.
	 * @param int                  $limit At most this many.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	private function ids( array $query, int $limit ): array {
		if ( ! function_exists( 'edd_get_logs' ) || $limit < 1 ) {
			return [];
		}

		$ids = edd_get_logs(
			$this->scoped( $query ) + [
				'fields'            => 'ids',
				'number'            => $limit,
				'orderby'           => 'id',
				'order'             => 'ASC',
				'update_meta_cache' => false,
			]
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Remove entries, each through EDD so its meta and caches go with it.
	 *
	 * @param int[] $ids The entries.
	 *
	 * @return int How many went.
	 * @since 1.0.0
	 */
	private function remove( array $ids ): int {
		$removed = 0;

		foreach ( $ids as $id ) {
			if ( edd_delete_log( (int) $id ) ) {
				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * A query held to this log's type, whatever it asked for.
	 *
	 * @param array<string, mixed> $query EDD log query arguments.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private function scoped( array $query ): array {
		unset( $query['type__in'], $query['type__not_in'] );

		$query['type'] = $this->type();

		return $query;
	}
}

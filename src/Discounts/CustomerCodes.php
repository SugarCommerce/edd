<?php
/**
 * Discount codes made for one customer.
 *
 * @package     SugarCommerce\EDD\Discounts
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\EDD\Discounts;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Single-use EDD discounts that only one customer may spend: a thank-you
 * code, a reward, a next-order coupon.
 *
 * Each is an ordinary EDD discount (edd_add_discount()), so it shows on the
 * Discounts screen and EDD counts its use and expires it. EDD 3.7 has no
 * "this customer only" on a discount, so the owner -- an EDD customer id,
 * or an email address for somebody who is not a customer yet -- is kept in
 * the discount's meta under the plugin's own key, and the
 * `edd_is_discount_valid` filter (hooks()) refuses everybody else.
 *
 * The plugin draws the codes (sugarcommerce/security's Code, as a rule),
 * so this package needs nothing beyond EDD; a drawn code another discount
 * has is drawn again.
 *
 * @since 1.0.0
 */
final class CustomerCodes {

	/**
	 * How many codes to draw before giving up on a free one.
	 *
	 * @since 1.0.0
	 */
	private const int TRIES = 5;

	/**
	 * The codes, by the meta key their owner is kept under.
	 *
	 * @param string $meta Discount meta key, the plugin's own: `edd_upsells_customer`.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly string $meta ) {}

	/**
	 * Refuse a code to anybody but its owner.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function hooks(): void {
		add_filter( 'edd_is_discount_valid', $this->only_for_owner( ... ), 10, 5 );
	}

	/**
	 * Make a code for one customer.
	 *
	 * The discount is what `$discount` says, made single use and once a
	 * customer, active, unless it says otherwise: `amount_type`, `amount`,
	 * `name`, `min_charge_amount`, `end_date` (ends()), `product_reqs`,
	 * `product_condition`, `excluded_products`, `categories`,
	 * `term_condition`, `scope`, as edd_add_discount() takes them.
	 *
	 * @param array<string, mixed> $discount The discount's fields; `code` is drawn.
	 * @param int|string           $owner    An EDD customer id, or an email address.
	 * @param Closure(): string    $draw     A new code each call.
	 *
	 * @return int The discount's id, or nought when none was made.
	 * @since 1.0.0
	 */
	public function make( array $discount, int|string $owner, Closure $draw ): int {
		$owner = self::owner_of( $owner );
		$code  = self::unused( $draw );

		if ( '' === $owner || '' === $code ) {
			return 0;
		}

		$id = (int) edd_add_discount(
			array_merge(
				[
					'status'            => 'active',
					'type'              => 'discount',
					'scope'             => 'global',
					'max_uses'          => 1,
					'once_per_customer' => 1,
				],
				$discount,
				[ 'code' => $code ]
			)
		);

		if ( $id > 0 ) {
			edd_add_adjustment_meta( $id, $this->meta, $owner, true );
		}

		return $id;
	}

	/**
	 * Who may spend a code: an EDD customer id, an email address, or
	 * nothing for a code made otherwise.
	 *
	 * @param int $discount_id Discount id.
	 *
	 * @return int|string
	 * @since 1.0.0
	 */
	public function owner( int $discount_id ): int|string {
		$owner = $discount_id > 0 ? (string) edd_get_adjustment_meta( $discount_id, $this->meta, true ) : '';

		return ctype_digit( $owner ) ? (int) $owner : $owner;
	}

	/**
	 * Whether somebody may spend a code.
	 *
	 * Somebody who has not said who they are yet -- a guest before typing
	 * an email -- is not refused: the checkout asks again with the email.
	 * A code locked to an email is theirs once the email is one of their
	 * customer record's, or their account's.
	 *
	 * @param int   $discount_id Discount id.
	 * @param mixed $user        An email, or a user id, as EDD passes it.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function belongs_to( int $discount_id, mixed $user ): bool {
		$owner = $this->owner( $discount_id );
		$user  = is_scalar( $user ) ? trim( (string) $user ) : '';

		if ( '' === $owner || 0 === $owner || '' === $user ) {
			return true;
		}

		$email    = is_email( $user ) ? strtolower( $user ) : '';
		$account  = '' === $email ? get_userdata( absint( $user ) ) : false;
		$customer = '' !== $email ? edd_get_customer_by( 'email', $email ) : edd_get_customer_by( 'user_id', absint( $user ) );

		// A shopper signed in may have no customer record yet; their
		// account's email may still be the owner's.
		if ( ! $customer && $account ) {
			$customer = edd_get_customer_by( 'email', $account->user_email );
		}

		if ( is_int( $owner ) ) {
			return $customer && (int) $customer->id === $owner;
		}

		if ( in_array( $owner, [ $email, $account ? strtolower( (string) $account->user_email ) : '' ], true ) ) {
			return true;
		}

		// The email may be one of several on a customer record (EDD looks
		// through them all), and the shopper that customer.
		$owners = edd_get_customer_by( 'email', $owner );

		return $owners && $customer && (int) $owners->id === (int) $customer->id;
	}

	/**
	 * The `edd_is_discount_valid` filter: refuse a code to anybody but its
	 * owner, saying why.
	 *
	 * @param mixed $valid       Whether EDD thinks it is valid.
	 * @param mixed $discount_id Discount id.
	 * @param mixed $code        Code.
	 * @param mixed $user        Email or user id.
	 * @param mixed $set_error   Whether to say why.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function only_for_owner( mixed $valid, mixed $discount_id, mixed $code = '', mixed $user = '', mixed $set_error = true ): bool {
		unset( $code );

		if ( ! $valid || $this->belongs_to( absint( $discount_id ), $user ) ) {
			return (bool) $valid;
		}

		if ( $set_error ) {
			edd_set_error( 'edd-discount-error', __( 'This code belongs to another customer.', 'sugarcommerce' ) );
		}

		return false;
	}

	/**
	 * Switch off a code nobody has spent, keeping it on the Discounts
	 * screen as a record. One spent, or already off, is left alone.
	 *
	 * @param int $discount_id Discount id.
	 *
	 * @return bool Whether it was switched off.
	 * @since 1.0.0
	 */
	public static function take_back( int $discount_id ): bool {
		$discount = $discount_id > 0 ? edd_get_discount( $discount_id ) : false;

		if ( ! $discount || (int) $discount->use_count > 0 || 'active' !== (string) $discount->status ) {
			return false;
		}

		return (bool) edd_update_discount( $discount_id, [ 'status' => 'inactive' ] );
	}

	/**
	 * When a code given now runs out: the end of the store's day, so many
	 * days from today, in UTC as EDD keeps it.
	 *
	 * The end of the day rather than this minute a month on, so "use it by
	 * 15 January" means all of 15 January wherever the store is.
	 *
	 * @param int $days Days it lasts; nought for no end.
	 *
	 * @return string|null `Y-m-d H:i:s` in UTC, or null for none.
	 * @since 1.0.0
	 */
	public static function ends( int $days ): ?string {
		if ( $days <= 0 ) {
			return null;
		}

		return ( new DateTimeImmutable( 'now', wp_timezone() ) )
			->modify( '+' . $days . ' days' )
			->setTime( 23, 59, 59 )
			->setTimezone( new DateTimeZone( 'UTC' ) )
			->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The date a code runs out, in the store's date format, or empty.
	 *
	 * @param object $discount The EDD discount.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function expires( object $discount ): string {
		$end = (string) ( $discount->end_date ?? '' );

		if ( '' === $end || str_starts_with( $end, '0000' ) ) {
			return '';
		}

		$time = strtotime( $end . ' UTC' );

		return false === $time ? '' : wp_date( (string) get_option( 'date_format' ), $time );
	}

	/**
	 * A discount's size: "10%" or "$5.00".
	 *
	 * A whole percentage without its decimals, so ten per cent reads "10%"
	 * rather than "10.00%".
	 *
	 * @param string $type   `percent` or `flat`.
	 * @param float  $amount Amount.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function rate( string $type, float $amount ): string {
		if ( 'flat' === $type ) {
			return (string) edd_currency_filter( edd_format_amount( $amount ) );
		}

		return number_format_i18n( $amount, floor( $amount ) === $amount ? 0 : 2 ) . '%';
	}

	/**
	 * The owner as kept: a customer id or a lowercase email, or empty.
	 *
	 * @param int|string $owner As given.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function owner_of( int|string $owner ): string {
		if ( is_int( $owner ) ) {
			return $owner > 0 ? (string) $owner : '';
		}

		$owner = strtolower( trim( $owner ) );

		return is_email( $owner ) ? $owner : '';
	}

	/**
	 * A code no discount has yet.
	 *
	 * A clash would hand somebody else's code over, so it is checked rather
	 * than hoped against.
	 *
	 * @param Closure(): string $draw A new code each call.
	 *
	 * @return string Empty when no free code turned up.
	 * @since 1.0.0
	 */
	private static function unused( Closure $draw ): string {
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$code = trim( (string) $draw() );

			if ( '' !== $code && ! edd_get_discount_by_code( $code ) ) {
				return $code;
			}
		}

		return '';
	}
}

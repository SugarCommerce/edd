<?php
/**
 * PHPUnit bootstrap.
 *
 * The library calls a handful of WordPress functions and EDD's logs API.
 * Both are stubbed here: WordPress's over globals a test can set (hooks, the
 * signed-in user and their capabilities, the admin flag, cron events,
 * transients), and EDD's logs as an array that answers the query arguments
 * the library sends -- type, id, title, content, search, a reason's meta, a
 * date clause, paging and `fields => ids`. EDD's logs table and Logs screen
 * are stubbed in stubs.php. A nonce is "nonce:" and its action; wp_die()
 * throws RefusalsDied. The plugins that use the library run it against EDD
 * itself in their integration suites.
 *
 * @package SugarCommerce\EDD\Refusals
 */

declare( strict_types=1 );

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once __DIR__ . '/stubs.php';

/**
 * Put every stub's state back.
 *
 * @return void
 */
function refusals_reset(): void {
	$GLOBALS['refusals_hooks']  = [];
	$GLOBALS['refusals_user']   = [ 'id' => 0, 'email' => '' ];
	$GLOBALS['refusals_admin']  = false;
	$GLOBALS['refusals_events'] = [];
	$GLOBALS['refusals_logs']   = [];
	$GLOBALS['refusals_next']   = 1;
	$GLOBALS['refusals_cart']   = [ 'total' => 0.0, 'currency' => 'USD', 'contents' => [] ];
	$GLOBALS['refusals_posts']  = [];
	$GLOBALS['refusals_primed'] = [];
	$GLOBALS['refusals_caps']   = [];
	$GLOBALS['refusals_store']  = [];
	$GLOBALS['refusals_drawn']  = [];
	$GLOBALS['refusals_zone']   = 'UTC';
	$_GET                       = [];
	$_POST                      = [];
	$_REQUEST                   = [];
}

refusals_reset();

// WordPress.

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return esc_html( $text );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['refusals_hooks'][ $hook ][] = [ $callback, $args ];

	return true;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['refusals_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
		$value = $callback( ...array_slice( array_merge( [ $value ], $args ), 0, max( 1, (int) $accepted ) ) );
	}

	return $value;
}

function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['refusals_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
		$callback( ...array_slice( $args, 0, max( 0, (int) $accepted ) ) );
	}
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_email( $email ) {
	return preg_replace( '/[^a-zA-Z0-9@._+\-]/', '', (string) $email );
}

function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

function absint( $value ) {
	return abs( (int) $value );
}

function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}

function get_current_user_id() {
	return (int) $GLOBALS['refusals_user']['id'];
}

function is_user_logged_in() {
	return get_current_user_id() > 0;
}

function wp_get_current_user() {
	return (object) [
		'ID'         => get_current_user_id(),
		'user_email' => $GLOBALS['refusals_user']['email'],
	];
}

function is_admin() {
	return (bool) $GLOBALS['refusals_admin'];
}

function wp_next_scheduled( $hook, $args = [] ) {
	return $GLOBALS['refusals_events'][ $hook . wp_json_encode( $args ) ] ?? false;
}

function wp_schedule_event( $time, $recurrence, $hook, $args = [] ) {
	$GLOBALS['refusals_events'][ $hook . wp_json_encode( $args ) ] = $time;

	return true;
}

function wp_schedule_single_event( $time, $hook, $args = [] ) {
	return wp_schedule_event( $time, 'once', $hook, $args );
}

function wp_clear_scheduled_hook( $hook, $args = [] ) {
	unset( $GLOBALS['refusals_events'][ $hook . wp_json_encode( $args ) ] );

	return 1;
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function get_option( $name, $default = false ) {
	return [ 'date_format' => 'Y-m-d', 'time_format' => 'H:i' ][ $name ] ?? $default;
}

function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, (int) $timestamp );
}

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

function add_query_arg( array $args, string $url ) {
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
}

function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}

function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function selected( $selected, $current = true, $display = true ) {
	return (string) $selected === (string) $current ? " selected='selected'" : '';
}

function current_user_can( $capability, ...$args ) {
	return in_array( $capability, $GLOBALS['refusals_caps'], true );
}

function wp_create_nonce( $action = -1 ) {
	return 'nonce:' . $action;
}

function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce:' . $action === $nonce ? 1 : false;
}

function wp_nonce_url( $url, $action = -1, $name = '_wpnonce' ) {
	return esc_html( add_query_arg( [ $name => wp_create_nonce( $action ) ], $url ) );
}

/**
 * What wp_die() throws, so a test can see it stop.
 */
final class RefusalsDied extends RuntimeException {}

function wp_die( $message = '', $title = '', $args = [] ) {
	throw new RefusalsDied( (string) $message );
}

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['refusals_store'][ $key ] = $value;

	return true;
}

function get_transient( $key ) {
	return $GLOBALS['refusals_store'][ $key ] ?? false;
}

function delete_transient( $key ) {
	unset( $GLOBALS['refusals_store'][ $key ] );

	return true;
}

function wp_get_admin_notice( $message, $args = [] ) {
	return sprintf( '<div class="notice notice-%s"><p>%s</p></div>', $args['type'] ?? 'info', $message );
}

function get_the_title( $id ) {
	return $GLOBALS['refusals_posts'][ (int) $id ] ?? '';
}

function _prime_post_caches( $ids, $terms = true, $meta = true ) {
	$GLOBALS['refusals_primed'][] = array_values( $ids );
}

// EDD.

function edd_get_cart_total() {
	return $GLOBALS['refusals_cart']['total'];
}

function edd_get_currency() {
	return $GLOBALS['refusals_cart']['currency'];
}

function edd_get_cart_contents() {
	return $GLOBALS['refusals_cart']['contents'];
}

function edd_get_price_option_name( $id, $price_id ) {
	return 1 === (int) $price_id ? 'Pro' : '';
}

// EDD's symbols are entities, as these are.
function edd_display_amount( $amount, $currency ) {
	return ( 'EUR' === $currency ? '&euro;' : '&#36;' ) . number_format( (float) $amount, 2 );
}

function edd_get_admin_url( $args = [] ) {
	return add_query_arg( $args, admin_url( 'edit.php?post_type=download' ) );
}

function edd_get_timezone_id() {
	return $GLOBALS['refusals_zone'];
}

function edd_add_log( $data = [] ) {
	if ( empty( $data['object_type'] ) && ! ( array_key_exists( 'object_type', $data ) && null === $data['object_type'] && empty( $data['object_id'] ) ) ) {
		return false;
	}

	$id = $GLOBALS['refusals_next']++;

	$GLOBALS['refusals_logs'][ $id ] = [
		'id'           => $id,
		'object_type'  => $data['object_type'],
		'object_id'    => (int) ( $data['object_id'] ?? 0 ),
		'user_id'      => (int) ( $data['user_id'] ?? 0 ),
		'type'         => (string) ( $data['type'] ?? '' ),
		'title'        => (string) ( $data['title'] ?? '' ),
		'content'      => (string) ( $data['content'] ?? '' ),
		'date_created' => (string) ( $data['date_created'] ?? gmdate( 'Y-m-d H:i:s' ) ),
		'meta'         => [],
	];

	return $id;
}

function edd_add_log_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['refusals_logs'][ $id ]['meta'][ $key ] = $value;

	return true;
}

function edd_get_log_meta( $id, $key = '', $single = false ) {
	return $GLOBALS['refusals_logs'][ $id ]['meta'][ $key ] ?? '';
}

function edd_delete_log( $id ) {
	if ( ! isset( $GLOBALS['refusals_logs'][ $id ] ) ) {
		return false;
	}

	unset( $GLOBALS['refusals_logs'][ $id ] );

	return true;
}

/**
 * The rows a query matches, as EDD's logs query would answer the library.
 *
 * @param array $args Query arguments.
 *
 * @return array
 */
function refusals_match( array $args ): array {
	$GLOBALS['refusals_queries'][] = $args;

	$rows = array_filter(
		$GLOBALS['refusals_logs'],
		static function ( array $row ) use ( $args ): bool {
			foreach ( [ 'id', 'type', 'title', 'content' ] as $column ) {
				if ( isset( $args[ $column ] ) && (string) $row[ $column ] !== (string) $args[ $column ] ) {
					return false;
				}
			}

			if ( ! empty( $args['search'] ) && ! str_contains( $row['title'] . ' ' . $row['content'], (string) $args['search'] ) ) {
				return false;
			}

			foreach ( (array) ( $args['meta_query'] ?? [] ) as $clause ) {
				if ( ( $row['meta'][ $clause['key'] ] ?? null ) !== $clause['value'] ) {
					return false;
				}
			}

			foreach ( (array) ( $args['date_created_query'] ?? [] ) as $clause ) {
				if ( isset( $clause['before'] ) && $row['date_created'] >= $clause['before'] ) {
					return false;
				}

				if ( isset( $clause['after'] ) && $row['date_created'] < $clause['after'] ) {
					return false;
				}
			}

			return true;
		}
	);

	if ( 'ASC' === ( $args['order'] ?? 'DESC' ) ) {
		ksort( $rows );
	} else {
		krsort( $rows );
	}

	return array_slice( array_values( $rows ), (int) ( $args['offset'] ?? 0 ), ! empty( $args['number'] ) ? (int) $args['number'] : null );
}

function edd_get_logs( $args = [] ) {
	$rows = refusals_match( $args );

	if ( 'ids' === ( $args['fields'] ?? '' ) ) {
		return array_column( $rows, 'id' );
	}

	return array_map( static fn( array $row ): object => (object) $row, $rows );
}

function edd_count_logs( $args = [] ) {
	return count( refusals_match( $args + [ 'number' => 0 ] ) );
}

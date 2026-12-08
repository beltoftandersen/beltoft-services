<?php
/**
 * The per-customer data cache of the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

defined( 'ABSPATH' ) || exit;

/**
 * Plain arrays in the object cache (Redis on the site), one entry per customer, view, argument and language. The key holds the
 * customer's id and the customer's data version; every entry also carries the id it was made for and is refused when another
 * customer asks (a second guard behind the key). Invalidation moves the version (see Invalidation): old entries are never read
 * again and leave by their TTL. A global version drops everyone's entries (settings, products, a new build).
 *
 * Only data that is the same for every request of the customer belongs here. Live readings, progress and anything with a secret
 * do not (the views keep those in their own live part).
 */
final class Cache {

	public const GROUP = 'beltoft_v2';

	/**
	 * Seconds an entry lives when nothing bumps the version first (the safety net).
	 */
	public const TTL = 600;

	/**
	 * Safety-net seconds, filter beltoft_services_v2_cache_ttl; never below 10.
	 */
	public static function ttl(): int {
		/**
		 * Seconds a customer's cached view data lives when no change bumps the customer's version first.
		 *
		 * @param int $seconds Default 600.
		 */
		return max( 10, (int) apply_filters( 'beltoft_services_v2_cache_ttl', self::TTL ) );
	}

	/**
	 * A new random version string.
	 */
	private static function fresh(): string {
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );
	}

	/**
	 * The customer's data version; made on first use.
	 *
	 * @param int $user_id Customer.
	 */
	public static function version( int $user_id ): string {
		$name    = 'ver:u' . $user_id;
		$version = wp_cache_get( $name, self::GROUP );

		if ( ! is_string( $version ) || '' === $version ) {
			$version = self::fresh();
			wp_cache_set( $name, $version, self::GROUP, 30 * DAY_IN_SECONDS );
		}

		return $version;
	}

	/**
	 * The global version; made on first use.
	 */
	public static function global_version(): string {
		$version = wp_cache_get( 'ver:global', self::GROUP );

		if ( ! is_string( $version ) || '' === $version ) {
			$version = self::fresh();
			wp_cache_set( 'ver:global', $version, self::GROUP, 30 * DAY_IN_SECONDS );
		}

		return $version;
	}

	/**
	 * What the customer sees changed: the next read builds again.
	 *
	 * @param int $user_id Customer.
	 */
	public static function bump( int $user_id ): void {
		if ( $user_id > 0 ) {
			wp_cache_set( 'ver:u' . $user_id, self::fresh(), self::GROUP, 30 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Something every customer sees changed.
	 */
	public static function bump_global(): void {
		wp_cache_set( 'ver:global', self::fresh(), self::GROUP, 30 * DAY_IN_SECONDS );
	}

	/**
	 * The cache key.
	 *
	 * @param int    $user_id Customer.
	 * @param string $view    View name.
	 * @param string $arg     View argument (a server's slug), or ''.
	 * @param string $lang    Language code.
	 */
	public static function key( int $user_id, string $view, string $arg, string $lang ): string {
		return implode(
			':',
			array(
				Shell::build(),
				sanitize_key( $lang ),
				// The currency the request prices in (a customer may have one fixed that is not the language's): price texts carry it.
				'c' . sanitize_key( function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '' ),
				sanitize_key( $view ),
				md5( $arg ),
				'u' . $user_id,
				'v' . self::version( $user_id ),
				'g' . self::global_version(),
			)
		);
	}

	/**
	 * The cached array, or the one the builder makes (stored for the TTL). A builder that returns null stores nothing.
	 *
	 * @param int      $user_id Customer (the logged-in user the route already checked).
	 * @param string   $view    View name.
	 * @param string   $arg     View argument.
	 * @param string   $lang    Language code.
	 * @param callable $build   Builder: returns the plain array, or null when there is nothing to keep.
	 * @return array<string, mixed>|null
	 */
	public static function remember( int $user_id, string $view, string $arg, string $lang, callable $build ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}

		$key    = self::key( $user_id, $view, $arg, $lang );
		$stored = wp_cache_get( $key, self::GROUP );

		if ( is_array( $stored ) && isset( $stored['uid'], $stored['data'] ) && $user_id === (int) $stored['uid'] && is_array( $stored['data'] ) ) {
			return $stored['data'];
		}

		$data = $build();

		if ( ! is_array( $data ) ) {
			return null;
		}

		wp_cache_set( $key, array( 'uid' => $user_id, 'data' => $data ), self::GROUP, self::ttl() );

		return $data;
	}
}

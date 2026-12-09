<?php
/**
 * The language of an order.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices;

defined( 'ABSPATH' ) || exit;

/**
 * Text written onto an order later (usage lines, the period of a line) is written in the language the customer ordered in: the
 * order meta named by the setting usage_order_language_meta picks an installed WordPress locale.
 */
final class OrderLanguage {

	/**
	 * Runs a callback in the language of an order: the order meta named by the setting usage_order_language_meta ("da", "da_DK")
	 * picks an installed WordPress locale; the site's locale is put back afterwards, also when the callback throws. Locale only: the
	 * language runner is not used here, because it may also put the customer currency in force and the paths that write order lines
	 * must not change amounts (see run_for_mail()).
	 *
	 * @param \WC_Order $order Order.
	 * @param callable  $fn    What to run.
	 */
	public static function run( \WC_Order $order, callable $fn ): void {
		self::switched( $order, $fn, false );
	}

	/**
	 * Like run(), for an email: the callback also runs through the language runner of the site (the filter
	 * beltoft_services_language_runner), so the links the site's language plugin translates by the request's language (account pages,
	 * shop pages) are those of the customer's language. Only emails use this. The code is the first two letters of the locale ("da",
	 * "en"); an English customer runs through the runner as "en", so a request on a Danish page does not leak Danish links into it.
	 * The language is the order's own; with no order, or an order with no language, the customer's (customer_locale()). No language
	 * found: the callback runs as it is.
	 *
	 * @param \WC_Order|null|false $order   Order, if the mail has one.
	 * @param callable             $fn      What to run.
	 * @param int                  $user_id Customer, for a mail with no order language.
	 */
	public static function run_for_mail( $order, callable $fn, int $user_id = 0 ): void {
		self::switched( $order instanceof \WC_Order ? $order : null, $fn, true, $user_id );
	}

	/**
	 * The body of run() and run_for_mail().
	 *
	 * @param \WC_Order|null $order   Order.
	 * @param callable       $fn      What to run.
	 * @param bool           $runner  Whether to use the language runner.
	 * @param int            $user_id Customer.
	 */
	private static function switched( ?\WC_Order $order, callable $fn, bool $runner, int $user_id = 0 ): void {
		$key    = trim( (string) Settings::get( 'usage_order_language_meta' ) );
		$locale = $order && '' !== $key ? self::locale_for( (string) $order->get_meta( $key ) ) : '';

		$customer = $user_id ?: ( $order ? (int) $order->get_customer_id() : 0 );

		if ( '' === $locale && $runner ) {
			$locale = self::customer_locale( $customer );
		}

		// A customer with no language to go by gets the site's language, not the language of whoever triggered the mail: an administrator
		// working in a Danish screen must not make an English customer's mail Danish. The customer's own request is their own signal.
		if ( '' === $locale && $runner && $customer > 0 && get_current_user_id() !== $customer ) {
			$locale = self::site_locale();
		}

		// The filter WooCommerce's locale set up leaves behind when its restore is stood down (the language plugin does that): it is
		// the state of the request, not of a mail.
		$had_filter = (bool) has_filter( 'plugin_locale', 'get_locale' );
		$switched   = '' !== $locale && determine_locale() !== $locale && switch_to_locale( $locale );

		try {
			if ( $runner && '' !== $locale ) {
				self::through_runner( strtolower( substr( $locale, 0, 2 ) ), $fn );
			} else {
				$fn();
			}
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}

			if ( ! $had_filter && has_filter( 'plugin_locale', 'get_locale' ) ) {
				remove_filter( 'plugin_locale', 'get_locale' );
			}
		}
	}

	/**
	 * The installed WordPress locale of the site itself (the language setting, else en_US).
	 */
	private static function site_locale(): string {
		$wplang = (string) get_option( 'WPLANG' );

		return '' !== $wplang ? $wplang : 'en_US';
	}

	/**
	 * Locales found per customer in this request.
	 *
	 * @var array<string, string>
	 */
	private static $customer_cache = array();

	/**
	 * Forgets the locales found per customer (tests, long jobs).
	 */
	public static function forget(): void {
		self::$customer_cache = array();
	}

	/**
	 * The installed WordPress locale of a customer that has no order language to go by, or '' (the site's language, as before). First hit
	 * wins: (1) the language of the customer's most recent order that has one (of the last ten); (2) what the site says, through the filter
	 * beltoft_services_customer_language ( string $language, int $user_id ); (3) the customer's own WordPress locale (user meta
	 * "locale"), when it is an installed locale other than the site's.
	 *
	 * @param int $user_id Customer.
	 */
	public static function customer_locale( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}

		$key = trim( (string) Settings::get( 'usage_order_language_meta' ) ) . '|' . $user_id;

		if ( isset( self::$customer_cache[ $key ] ) ) {
			return self::$customer_cache[ $key ];
		}

		$locale = '';
		$meta   = trim( (string) Settings::get( 'usage_order_language_meta' ) );

		if ( '' !== $meta && function_exists( 'wc_get_orders' ) ) {
			// The newest orders (ten at most, whatever the order storage); the first with a language that is installed decides.
			$ids = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 10, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' ) );

			foreach ( (array) $ids as $id ) {
				$order = wc_get_order( (int) $id );
				$found = $order instanceof \WC_Order ? self::locale_for( (string) $order->get_meta( $meta ) ) : '';

				if ( '' !== $found ) {
					$locale = $found;
					break;
				}
			}
		}

		if ( '' === $locale ) {
			/**
			 * The language the site knows for a customer, for a mail with no order to take it from: a code ("da") or a locale ("da_DK"),
			 * '' when it knows none.
			 *
			 * @param string $language Language so far ('').
			 * @param int    $user_id  Customer.
			 */
			$locale = self::locale_for( (string) apply_filters( 'beltoft_services_customer_language', '', $user_id ) );
		}

		if ( '' === $locale ) {
			$own    = self::locale_for( (string) get_user_meta( $user_id, 'locale', true ) );
			$locale = '' !== $own && $own !== get_locale() ? $own : '';
		}

		self::$customer_cache[ $key ] = $locale;

		return $locale;
	}

	/**
	 * Runs a callback through the language runner of the site's language plugin, when there is one: function ( string $language,
	 * callable $fn ) puts the request in a language for the length of the callback and returns its result, also when it throws. With no
	 * runner the callback runs as it is.
	 *
	 * @param string   $language Language code ("da").
	 * @param callable $fn       What to run.
	 * @return mixed What the callback returned.
	 */
	public static function through_runner( string $language, callable $fn ) {
		/**
		 * The runner that puts the request in a language for the length of a callback.
		 *
		 * @param callable|null $runner function ( string $language, callable $fn ): mixed.
		 */
		$runner = apply_filters( 'beltoft_services_language_runner', null );

		return is_callable( $runner ) ? $runner( $language, $fn ) : $fn();
	}

	/**
	 * The installed WordPress locale for a language value: the same code ("da_DK", "da-DK"), else the first installed locale of that
	 * language ("da"), else ''.
	 *
	 * @param string $value Language as the order keeps it.
	 */
	public static function locale_for( string $value ): string {
		$value = strtolower( str_replace( '-', '_', trim( $value ) ) );

		if ( '' === $value ) {
			return '';
		}

		$installed = array_merge( array( 'en_US' ), get_available_languages() );

		foreach ( $installed as $locale ) {
			if ( strtolower( $locale ) === $value ) {
				return $locale;
			}
		}

		foreach ( $installed as $locale ) {
			if ( strtolower( strtok( $locale, '_' ) ) === $value ) {
				return $locale;
			}
		}

		return '';
	}
}

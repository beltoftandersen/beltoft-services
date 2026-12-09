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
	 * picks an installed WordPress locale; the site's locale is put back afterwards, also when the callback throws. With a language
	 * resolved, the callback also runs through the language runner of the site (the filter beltoft_services_language_runner), so the
	 * links the site's language plugin translates by the request's language (account pages, shop pages) are those of that language.
	 * The language code is the first two letters of the locale ("da", "en"); an English order is run through the runner too, so a
	 * request on a Danish page still builds English links. No language resolved: the callback runs as it is.
	 *
	 * @param \WC_Order $order Order.
	 * @param callable  $fn    What to run.
	 */
	public static function run( \WC_Order $order, callable $fn ): void {
		$key      = trim( (string) Settings::get( 'usage_order_language_meta' ) );
		$locale   = '' !== $key ? self::locale_for( (string) $order->get_meta( $key ) ) : '';
		$switched = '' !== $locale && determine_locale() !== $locale && switch_to_locale( $locale );

		try {
			if ( '' !== $locale ) {
				self::through_runner( strtolower( substr( $locale, 0, 2 ) ), $fn );
			} else {
				$fn();
			}
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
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

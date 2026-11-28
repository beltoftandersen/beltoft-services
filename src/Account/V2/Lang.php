<?php
/**
 * The languages of the v2 dashboard and the places of its two addresses.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

defined( 'ABSPATH' ) || exit;

/**
 * A fixed list: a value from the request is only ever looked up here, never used as a locale.
 */
final class Lang {

	/**
	 * Language code => locale, the v2 base slug and the slug of the classic My Account.
	 */
	public const ALL = array(
		'da' => array( 'locale' => 'da_DK', 'base' => 'min-konto-v2', 'classic' => 'min-konto' ),
		'en' => array( 'locale' => 'en_US', 'base' => 'my-account-v2', 'classic' => 'my-account' ),
	);

	/**
	 * A language code from a request value: the code when it is on the list, else 'en'.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function code( $value ): string {
		$value = is_string( $value ) ? strtolower( $value ) : '';

		return isset( self::ALL[ $value ] ) ? $value : 'en';
	}

	/**
	 * Whether a request value is on the list.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function known( $value ): bool {
		return is_string( $value ) && isset( self::ALL[ strtolower( $value ) ] );
	}

	/**
	 * The address of the v2 dashboard, with a trailing slash.
	 *
	 * @param string $code Language code.
	 */
	public static function base_url( string $code ): string {
		$code = self::code( $code );

		return home_url( '/' . $code . '/' . self::ALL[ $code ]['base'] . '/' );
	}

	/**
	 * The address of the current My Account.
	 *
	 * @param string $code Language code.
	 */
	public static function classic_url( string $code ): string {
		$code = self::code( $code );

		return home_url( '/' . $code . '/' . self::ALL[ $code ]['classic'] . '/' );
	}

	/**
	 * Runs a callback with the texts of a language (the locale is switched back afterwards).
	 *
	 * @param string   $code Language code.
	 * @param callable $fn   Callback.
	 * @return mixed
	 */
	public static function with( string $code, callable $fn ) {
		$locale = self::ALL[ self::code( $code ) ]['locale'];
		$switch = function_exists( 'switch_to_locale' ) && determine_locale() !== $locale && switch_to_locale( $locale );

		try {
			return $fn();
		} finally {
			if ( $switch ) {
				restore_previous_locale();
			}
		}
	}
}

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
	 * Language code => locale, the v2 base slug, the slug of the classic My Account and the date format of the language ('' keeps the site's own).
	 */
	public const ALL = array(
		'da' => array( 'locale' => 'da_DK', 'base' => 'min-konto-v2', 'classic' => 'min-konto', 'date' => 'j. F Y' ),
		'en' => array( 'locale' => 'en_US', 'base' => 'my-account-v2', 'classic' => 'my-account', 'date' => '' ),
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
	 * The path part of the dashboard's address for a language: the classic My Account's own while the switch is on (Takeover), else the
	 * dashboard's own. The two bases are constants, not read from the account page: the page's slug is the same two words in both languages.
	 *
	 * @param string $code Language code.
	 */
	public static function base( string $code ): string {
		$info = self::ALL[ self::code( $code ) ];

		return Takeover::on() ? $info['classic'] : $info['base'];
	}

	/**
	 * The address of the v2 dashboard, with a trailing slash.
	 *
	 * @param string $code Language code.
	 */
	public static function base_url( string $code ): string {
		$code = self::code( $code );

		return home_url( '/' . $code . '/' . self::base( $code ) . '/' );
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
		$info   = self::ALL[ self::code( $code ) ];
		$locale = $info['locale'];
		$switch = function_exists( 'switch_to_locale' ) && determine_locale() !== $locale && switch_to_locale( $locale );
		// Dates read as the language writes them ("27. december 2026"): every builder asks the date_format option, so it is answered here.
		$format = '' === $info['date'] ? null : static fn() => $info['date'];

		if ( $format ) {
			add_filter( 'pre_option_date_format', $format );
		}

		/**
		 * The runner of the site's language plugin: function ( string $language, callable $fn ) that puts the request in a language for
		 * the length of the callback and returns what it returns. With it, names that plugin translates by the request's language (a
		 * payment gateway's title, the shop's page links) are those of the answer's language. With no runner the callback runs as it is.
		 *
		 * @param callable|null $runner Runner.
		 */
		$runner = apply_filters( 'beltoft_services_language_runner', null );

		try {
			return is_callable( $runner ) ? $runner( self::code( $code ), $fn ) : $fn();
		} finally {
			if ( $format ) {
				remove_filter( 'pre_option_date_format', $format );
			}

			if ( $switch ) {
				restore_previous_locale();
			}
		}
	}
}

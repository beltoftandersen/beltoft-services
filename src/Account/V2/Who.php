<?php
/**
 * The mark of the dashboard that tells the page's script which login it runs under, before the boot call has answered.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

defined( 'ABSPATH' ) || exit;

/**
 * The page of the dashboard is the same for everybody and its script keeps a copy of the last views in the tab (for a fast return). The
 * script must never show the copy of one customer to the next one in the same tab, and it cannot read the login cookies. So each login
 * gets a mark the script can read: a cookie that holds a keyed hash of the user and the session, nothing else. The script keeps and reads
 * its copies under that mark and keeps nothing without it. A new login (also of the same customer) gives a new mark; logging out removes it.
 */
final class Who {

	public const COOKIE = 'bsv2_who';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'set_logged_in_cookie', array( __CLASS__, 'on_login' ), 10, 6 );
		add_action( 'clear_auth_cookie', array( __CLASS__, 'forget' ) );
	}

	/**
	 * The mark of one login.
	 *
	 * @param int    $user_id User.
	 * @param string $token   Session token.
	 */
	public static function mark( int $user_id, string $token ): string {
		return substr( hash_hmac( 'sha256', $user_id . '|' . $token, wp_salt( 'nonce' ) ), 0, 24 );
	}

	/**
	 * A login cookie is set: set the mark beside it, for as long.
	 *
	 * @param string $cookie     The login cookie (not used).
	 * @param int    $expire     When the browser drops the cookie (0: with the browser session).
	 * @param int    $expiration When the login ends (not used).
	 * @param int    $user_id    User.
	 * @param string $scheme     Scheme (not used).
	 * @param string $token      Session token.
	 */
	public static function on_login( $cookie, $expire, $expiration, $user_id, $scheme = '', $token = '' ): void {
		unset( $cookie, $expiration, $scheme );
		self::send( self::mark( (int) $user_id, (string) $token ), (int) $expire );
	}

	/**
	 * The boot call: a login made before this mark existed gets it now (for the browser session).
	 *
	 * @param int $user_id User.
	 */
	public static function keep( int $user_id ): void {
		$mark = self::mark( $user_id, (string) wp_get_session_token() );
		$have = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ) ) : '';

		if ( ! hash_equals( $mark, $have ) ) {
			self::send( $mark, 0 );
		}
	}

	/**
	 * Logged out: no mark.
	 */
	public static function forget(): void {
		self::send( '', time() - YEAR_IN_SECONDS );
	}

	/**
	 * Send the cookie. The script must read it, so it is not HttpOnly; it holds no secret and gives no access.
	 *
	 * @param string $value  Value.
	 * @param int    $expire Expiry.
	 */
	private static function send( string $value, int $expire ): void {
		/**
		 * Lets a test see the mark that would be sent.
		 *
		 * @param string $value  Value.
		 * @param int    $expire Expiry.
		 */
		do_action( 'beltoft_services_v2_who_sent', $value, $expire );

		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expire,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}
}

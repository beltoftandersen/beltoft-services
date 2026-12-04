<?php
/**
 * Fresh tokens for a page that is older than its tokens.
 *
 * A public page comes from the page cache (up to 12 hours old) and a visitor can leave it open for hours, while a guest's
 * token lives 12 to 24 hours: the add to the cart was then refused with "Cookie check failed". assets/fresh-nonces.js asks
 * this action for the visitor's own two tokens when a request is refused for that reason, and sends the request again.
 * The answer is never cached and is the same pair of tokens the visitor would get by loading the page again.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Domains;

use BeltoftServices\RateLimit;

defined( 'ABSPATH' ) || exit;

final class FreshNonces {

	public const ACTION = 'beltoft_services_fresh_nonces';
	public const HANDLE = 'beltoft-services-fresh-nonces';

	/** Renewals one visitor may ask for in a minute. */
	private const LIMIT = 30;

	public static function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'answer' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'answer' ) );
	}

	/**
	 * The two tokens of the visitor of this request.
	 *
	 * @return array{store: string, rest: string}
	 */
	public static function tokens(): array {
		return array(
			'store' => wp_create_nonce( 'wc_store_api' ),
			'rest'  => wp_create_nonce( 'wp_rest' ),
		);
	}

	public static function answer(): void {
		nocache_headers();

		if ( RateLimit::exceeded( get_current_user_id() > 0 ? get_current_user_id() : RateLimit::visitor(), 'fresh-nonces', self::LIMIT ) ) {
			wp_send_json( array( 'code' => 'rate_limited' ), 429 );
		}

		wp_send_json( self::tokens() );
	}

	/** Loads the script (once) with the address of the action; a script that sends tokens names HANDLE as a dependency. */
	public static function enqueue(): void {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/fresh-nonces.js', BELTOFT_SERVICES_FILE ), array(), \BeltoftServices\Assets::version( 'assets/fresh-nonces.js' ), true );
		wp_localize_script( self::HANDLE, 'beltoftServicesFresh', array( 'url' => admin_url( 'admin-ajax.php?action=' . self::ACTION ) ) );
	}
}

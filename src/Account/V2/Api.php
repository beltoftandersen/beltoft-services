<?php
/**
 * The data route and the boot call of the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Api\Routes;
use BeltoftServices\Monitoring\LiveUsage;

defined( 'ABSPATH' ) || exit;

/**
 * GET beltoft-services/v1/v2/data/<route>?lang=da|en: logged-in customers only, WordPress cookie authentication with the wp_rest nonce
 * (core refuses a cookie request without it), rate limited per customer. The customer is always the logged-in user.
 *
 * The boot is admin-ajax.php?action=beltoft_services_v2_boot&lang=&route=: the one place that hands out the nonce (cookie
 * authentication works there without one), together with the first view so a page load makes one request.
 */
final class Api {

	public const BOOT_ACTION = 'beltoft_services_v2_boot';

	/**
	 * Requests per minute and customer to the data route.
	 */
	public const RATE_LIMIT = 60;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_ajax_' . self::BOOT_ACTION, array( __CLASS__, 'boot' ) );
		add_action( 'wp_ajax_nopriv_' . self::BOOT_ACTION, array( __CLASS__, 'boot_guest' ) );
	}

	/**
	 * The route.
	 */
	public static function routes(): void {
		register_rest_route(
			Routes::NAMESPACE,
			'/v2/data(?:/(?P<route>[a-zA-Z0-9_/-]*))?',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'lang' => array( 'type' => 'string', 'required' => false ),
				),
			)
		);
	}

	/**
	 * GET v2/data/<route>.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function get( \WP_REST_Request $request ): \WP_REST_Response {
		$limited = Routes::limited( $request, self::RATE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$lang = $request->get_param( 'lang' );

		if ( null !== $lang && ! Lang::known( $lang ) ) {
			return Routes::error( 'beltoft_services_v2_lang', __( 'This language is not available.', 'beltoft-services' ), 400 );
		}

		$answer   = Router::answer( get_current_user_id(), (string) $request->get_param( 'route' ), Lang::code( $lang ) );
		$response = new \WP_REST_Response( $answer['body'], $answer['status'] );
		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
	}

	/**
	 * The boot for a visitor who is not logged in: nothing but the status.
	 */
	public static function boot_guest(): void {
		nocache_headers();
		wp_send_json( array( 'code' => 'beltoft_services_v2_login', 'login' => wp_login_url( Lang::base_url( Lang::code( $_GET['lang'] ?? '' ) ) ) ), 401 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, only a value from a fixed list is used.
	}

	/**
	 * The boot: nonce, the customer's name, the live-bar config and the first view.
	 */
	public static function boot(): void {
		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The boot only reads; it is the call that creates the nonce.
		$lang  = Lang::code( $_GET['lang'] ?? '' );
		$route = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user  = wp_get_current_user();

		$out = Lang::with(
			$lang,
			static function () use ( $user, $route, $lang ): array {
				$first = Router::answer( (int) $user->ID, $route, $lang );

				return array(
					'build'  => Shell::build(),
					'user'   => array( 'id' => (int) $user->ID, 'name' => $user->display_name ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'rest'   => esc_url_raw( rest_url( Routes::NAMESPACE . '/v2/data/' ) ),
					'logout' => wp_logout_url( Lang::base_url( $lang ) ),
					'usage'  => LiveUsage::config(),
					'first'  => array( 'status' => $first['status'] ) + $first['body'],
				);
			}
		);

		wp_send_json( $out );
	}
}

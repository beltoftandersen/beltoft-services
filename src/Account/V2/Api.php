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
	 * The data call the page itself uses: the same answer as the REST route, through admin-ajax.php (which does not register every REST
	 * route of every plugin first: about 100 ms less per call, measured on staging). A nonce of its own, handed out by the boot.
	 */
	public const DATA_ACTION = 'beltoft_services_v2_data';

	public const NONCE = 'beltoft_services_v2';

	/**
	 * Requests per minute and customer to the data route.
	 */
	public const RATE_LIMIT = 120;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_ajax_' . self::BOOT_ACTION, array( __CLASS__, 'boot' ) );
		add_action( 'wp_ajax_nopriv_' . self::BOOT_ACTION, array( __CLASS__, 'boot_guest' ) );
		add_action( 'wp_ajax_' . self::DATA_ACTION, array( __CLASS__, 'ajax_data' ) );
		add_action( 'wp_ajax_nopriv_' . self::DATA_ACTION, array( __CLASS__, 'boot_guest' ) );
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
		// One count for every view (the same as the admin-ajax path): a count per address would give each page of a list its own.
		/** This filter is documented in src/Api/Routes.php */
		$max = (int) apply_filters( 'beltoft_services_rest_rate_limit', self::RATE_LIMIT, 'v2-data' );

		if ( \BeltoftServices\RateLimit::exceeded( get_current_user_id(), 'v2-data', $max, Routes::WINDOW ) ) {
			$limited = new \WP_REST_Response( array( 'code' => 'beltoft_services_rate_limited', 'message' => __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ) ), 429 );
			$limited->header( 'Retry-After', (string) ( Routes::WINDOW - ( time() % Routes::WINDOW ) ) );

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
	 * The data call of the page: ?route=&lang=&n=<nonce>. 401 for a guest (boot_guest), 403 without a valid nonce, 429 over the limit.
	 */
	public static function ajax_data(): void {
		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store' );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is checked on the next line.
		$nonce = isset( $_GET['n'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['n'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_send_json( array( 'code' => 'beltoft_services_v2_nonce', 'message' => __( 'Please reload the page.', 'beltoft-services' ) ), 403 );
		}

		/** This filter is documented in src/Api/Routes.php */
		if ( \BeltoftServices\RateLimit::exceeded( get_current_user_id(), 'v2-data', (int) apply_filters( 'beltoft_services_rest_rate_limit', self::RATE_LIMIT, 'v2-data' ), Routes::WINDOW ) ) {
			wp_send_json( array( 'code' => 'beltoft_services_rate_limited', 'message' => __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ) ), 429 );
		}

		if ( isset( $_GET['lang'] ) && ! Lang::known( wp_unslash( $_GET['lang'] ) ) ) {
			wp_send_json( array( 'code' => 'beltoft_services_v2_lang', 'message' => __( 'This language is not available.', 'beltoft-services' ) ), 400 );
		}

		$route  = isset( $_GET['route'] ) && is_string( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : '';
		$answer = Router::answer( get_current_user_id(), $route, Lang::code( isset( $_GET['lang'] ) ? wp_unslash( $_GET['lang'] ) : '' ) );
		// phpcs:enable

		wp_send_json( $answer['body'], $answer['status'] );
	}

	/**
	 * The boot for a visitor who is not logged in: nothing but the status.
	 */
	public static function boot_guest(): void {
		nocache_headers();
		$lang = Lang::code( $_GET['lang'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a value from a fixed list is used.

		// On the account address the dashboard's own address IS the login page for a visitor (the script adds redirect_to), so the login address is it, without a second redirect_to.
		wp_send_json( array( 'code' => 'beltoft_services_v2_login', 'login' => Takeover::on() ? Lang::base_url( $lang ) : wp_login_url( Lang::base_url( $lang ) ) ), 401 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, only a value from a fixed list is used.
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
		$route = isset( $_GET['route'] ) && is_string( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user  = wp_get_current_user();

		if ( \BeltoftServices\RateLimit::exceeded( (int) $user->ID, 'v2-boot', self::RATE_LIMIT, Routes::WINDOW ) ) {
			wp_send_json( array( 'code' => 'beltoft_services_rate_limited', 'message' => __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ) ), 429 );
		}

		// The mark the script keeps its copies of the views under (a login made before the mark existed gets it here).
		Who::keep( (int) $user->ID );

		$out = Lang::with(
			$lang,
			static function () use ( $user, $route, $lang ): array {
				$first = Router::answer( (int) $user->ID, $route, $lang );

				return array(
					'build'  => Shell::build(),
					'user'   => array( 'id' => (int) $user->ID, 'name' => $user->display_name, 'email' => (string) $user->user_email ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'n'      => wp_create_nonce( self::NONCE ),
					'rest'   => esc_url_raw( rest_url( Routes::NAMESPACE . '/v2/data/' ) ),
					// What the existing account script reads (assets/api.js): the resource routes, the step-up route and the words of the code dialog.
					'api'    => array(
						'root'    => esc_url_raw( rest_url( Routes::NAMESPACE . '/resources/' ) ),
						'stepUp'  => esc_url_raw( rest_url( Routes::NAMESPACE . '/step-up/send' ) ),
						'strings' => array(
							'stepTitle'  => __( 'Enter the code we emailed you', 'beltoft-services' ),
							/* translators: %s: the account email address with most of the name hidden. */
							'stepText'   => __( 'We sent a code to %s. It works once for 10 minutes.', 'beltoft-services' ),
							'stepSent'   => __( 'Check your email.', 'beltoft-services' ),
							'stepCode'   => __( 'Code from the email', 'beltoft-services' ),
							'stepResend' => __( 'Send a new code', 'beltoft-services' ),
							'stepGo'     => __( 'Continue', 'beltoft-services' ),
							'stepCancel' => __( 'Cancel', 'beltoft-services' ),
						),
					),
					'data'   => admin_url( 'admin-ajax.php?action=' . self::DATA_ACTION ),
					// WordPress gives the address escaped for HTML (&amp;); the script sets it as a link's address, so it gets the plain one.
					'logout' => wp_specialchars_decode( wp_logout_url( Lang::base_url( $lang ) ) ),
					'usage'  => LiveUsage::config(),
					// The flags of the menu entries that only some customers have (a menu item names one in `when`): the shell is the same for everybody.
					'menu'   => self::menu_flags( (int) $user->ID ),
					/**
					 * What the dashboard tells about this customer besides who they are, by key (counts, flash): a script draws each under
					 * ui.part( 'boot.<key>' ). Only values for this customer alone; the page itself is the same for everybody.
					 *
					 * @param array<string, mixed> $extras Extras so far.
					 * @param int                  $user   The customer.
					 */
					'extras' => (array) apply_filters( 'beltoft_services_v2_boot', array(), (int) $user->ID ),
					'first'  => array( 'status' => $first['status'] ) + $first['body'],
				);
			}
		);

		wp_send_json( $out );
	}

	/**
	 * The flags of the optional menu entries this customer has.
	 *
	 * @param int $user_id Customer.
	 * @return array<int, string>
	 */
	private static function menu_flags( int $user_id ): array {
		/**
		 * Filters the menu flags of a customer: a feature adds the flag its optional menu entry names in `when` when the customer has such a service.
		 *
		 * @param array<int, string> $flags   Flags so far.
		 * @param int                $user_id Customer.
		 */
		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'beltoft_services_v2_menu_flags', array(), $user_id ) ) ) );
	}
}

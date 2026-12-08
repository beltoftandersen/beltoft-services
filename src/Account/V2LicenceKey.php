<?php
/**
 * The plugin licence key of Account details > Licenses, read on request: a key is a secret, so no answer of the dashboard carries it.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account;

use BeltoftServices\Api\Routes;
use BeltoftServices\RateLimit;

defined( 'ABSPATH' ) || exit;

/**
 * POST resources/licence-keys/<licence id>: the key of one licence of the logged-in customer, with the REST nonce the cookie login needs.
 * The licence must be one the Licenses tab shows the customer (the owner check of beltoft-licenses, the tab's own list) and its key must be
 * shown (filter beltoft_licenses_account_show_key); anything else answers 404 and says nothing of whether the licence exists. The answer
 * is never cached. A customer may ask 30 times a minute (the floor of every reveal route).
 */
final class V2LicenceKey {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * The route.
	 */
	public static function routes(): void {
		register_rest_route(
			Routes::NAMESPACE,
			'/resources/licence-keys/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reveal' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array( 'id' => array( 'type' => 'integer', 'minimum' => 1, 'required' => true ) ),
			)
		);
	}

	/**
	 * The key of a licence, or null when it is not the customer's, not on the Licenses tab or not to be shown.
	 *
	 * @param int $user_id    Customer.
	 * @param int $license_id Licence.
	 */
	public static function key_of( int $user_id, int $license_id ): ?string {
		if ( $user_id <= 0 || ! class_exists( '\BeltoftLicenses\Account\Endpoint' ) ) {
			return null;
		}

		foreach ( V2AccountPanes::license_views( $user_id ) as $view ) {
			if ( (int) $view['id'] !== $license_id ) {
				continue;
			}

			if ( ! \BeltoftLicenses\Account\Endpoint::owns( (array) $view['license'], $user_id ) || empty( $view['show_key'] ) || '' === (string) $view['key'] ) {
				return null;
			}

			return (string) $view['key'];
		}

		return null;
	}

	/**
	 * The answer.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function reveal( \WP_REST_Request $request ): \WP_REST_Response {
		$user = get_current_user_id();

		if ( RateLimit::exceeded( $user, 'beltoft-services:licence-key-floor', RateLimit::REVEAL_FLOOR_LIMIT, MINUTE_IN_SECONDS ) ) {
			return self::quiet( Routes::error( 'beltoft_services_rate_limited', __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ), 429 ) );
		}

		$key = self::key_of( $user, (int) $request->get_param( 'id' ) );

		if ( null === $key ) {
			return self::quiet( Routes::error( 'beltoft_services_no_key', __( 'The license key is not available.', 'beltoft-services' ), 404 ) );
		}

		return self::quiet( new \WP_REST_Response( array( 'key' => $key ), 200 ) );
	}

	/**
	 * Never cached, by the browser or a proxy.
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	private static function quiet( \WP_REST_Response $response ): \WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}

<?php
/**
 * The step "Review and pay" of an order page in the dashboard: what the page needs to show the shop's checkout in a frame, and the dashboard
 * route of the service an order made.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftLicenses\Licenses;
use BeltoftServices\Api\Routes;
use BeltoftServices\Product;
use BeltoftServices\ThankYou;

defined( 'ABSPATH' ) || exit;

/**
 * Two things, both for the logged-in customer only:
 *
 * - describe( $checkout ): added to the answer of an order route (servers/order, databases/order) after the cart line was placed. It holds the
 *   address of the checkout as the frame loads it (the marker bs_embed=1 is the site theme's: it prints the page without its frame), the plain
 *   address for a plain navigation, whether the frame may be used (the cart holds nothing that is not a service: otherwise the customer
 *   is sent to the normal checkout, never a dead end) and the words of the step.
 * - GET beltoft-services/v1/v2/pay/route?order=<id>: the route of the service the order made, '' while there is none (the page then goes to
 *   the list of its area). Foreign and missing orders give the same answer.
 */
final class PayStep {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 6 );
	}

	/**
	 * The scripts of the step, before the order pages that use it.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/pay-logic.js', 'assets/v2/pay.js' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Routes::NAMESPACE,
			'/v2/pay/route',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'route_answer' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'order' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				),
			)
		);
	}

	/**
	 * The words of the step.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'title'   => __( 'Review and pay', 'beltoft-services' ),
			'back'    => __( 'Back to the choices', 'beltoft-services' ),
			'loading' => __( 'Loading the payment step.', 'beltoft-services' ),
			'failed'  => __( 'The payment step did not load.', 'beltoft-services' ),
			'open'    => __( 'Open the checkout', 'beltoft-services' ),
			'done'    => __( 'Payment received. Opening your service.', 'beltoft-services' ),
		);
	}

	/**
	 * What the order page needs to show the step. Call it after the line is in the cart.
	 *
	 * @param string $checkout The checkout address (wc_get_checkout_url(), of the language of the page).
	 * @return array{url: string, src: string, route: string, framed: bool, t: array<string, string>}
	 */
	public static function describe( string $checkout ): array {
		self::keep_cart_session();

		return array(
			'url'    => $checkout,
			'src'    => add_query_arg( 'bs_embed', '1', $checkout ),
			'route'  => esc_url_raw( rest_url( Routes::NAMESPACE . '/v2/pay/route' ) ),
			'framed' => '' !== $checkout && self::cart_is_services_only(),
			't'      => self::words(),
		);
	}

	/**
	 * The frame is a new request that must see the cart this request just filled. A REST request does not set the shop's session cookie (a
	 * logged-in customer counts as having a session, so the shop never sends it) and saves the session only at shutdown: the frame then
	 * loaded an empty cart, in every second try. Both are done here, as the shop does on its own pages.
	 */
	private static function keep_cart_session(): void {
		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( ! is_object( $session ) ) {
			return;
		}

		if ( method_exists( $session, 'set_customer_session_cookie' ) && ! headers_sent() ) {
			$session->set_customer_session_cookie( true );
		}

		if ( method_exists( $session, 'save_data' ) ) {
			$session->save_data();
		}
	}

	/**
	 * Does the cart hold service lines only (what the order page just placed, and earlier service lines)? A product that is not a service
	 * (a domain, a plugin) is a reason to show the normal checkout, which shows the whole cart as the shop always did.
	 */
	public static function cart_is_services_only(): bool {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart || $cart->is_empty() ) {
			return false;
		}

		foreach ( $cart->get_cart() as $item ) {
			$item = (array) $item;

			if ( ! Product::is_service( (int) ( $item['variation_id'] ?? 0 ) ?: (int) ( $item['product_id'] ?? 0 ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * GET v2/pay/route.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function route_answer( \WP_REST_Request $request ): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'route' => self::route_for_order( (int) $request->get_param( 'order' ), get_current_user_id() ) ), 200 );
		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
	}

	/**
	 * The dashboard route of the first service of the customer's own order that has a page, or '' (the order is not theirs, does not exist, or
	 * has no service yet: the services are made in the background after payment).
	 *
	 * @param int $order_id Order.
	 * @param int $user     Customer.
	 */
	public static function route_for_order( int $order_id, int $user ): string {
		$order = $order_id > 0 && $user > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

		if ( ! $order instanceof \WC_Order || (int) $order->get_customer_id() !== $user || ! class_exists( Licenses::class ) ) {
			return '';
		}

		$endpoints = array_keys( (array) apply_filters( 'beltoft_services_v2_service_routes', array() ) );

		foreach ( ThankYou::resources( $order ) as $resource ) {
			$license = $resource->license();

			if ( ! is_array( $license ) || (int) ( $license['user_id'] ?? 0 ) !== $user ) {
				continue;
			}

			// Each area answers for its own services only (ClassicRoute checks the type and the owner).
			foreach ( $endpoints as $endpoint ) {
				$route = (string) apply_filters( 'beltoft_services_v2_classic_route', '', (string) $endpoint, (string) (int) $license['id'], $user );

				if ( '' !== $route && false === strpos( $route, '..' ) ) {
					return $route;
				}
			}
		}

		return '';
	}
}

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
		register_rest_route(
			Routes::NAMESPACE,
			'/v2/pay/billing',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'billing_answer' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * GET v2/pay/billing: the billing data in use now (read again after the customer saved the address in the step).
	 */
	public static function billing_answer(): \WP_REST_Response {
		if ( function_exists( 'wc_load_cart' ) && function_exists( 'WC' ) && ! WC()->cart ) {
			wc_load_cart();
		}

		$response = new \WP_REST_Response( self::billing( get_current_user_id() ), 200 );
		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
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
			'done'    => __( 'Order received. Opening your service.', 'beltoft-services' ),
			'busy'    => __( 'Payment in progress.', 'beltoft-services' ),
			'billingTitle' => __( 'Billing address', 'beltoft-services' ),
			'billingLine'  => __( 'Add your billing address to continue.', 'beltoft-services' ),
			'change'       => __( 'Change', 'beltoft-services' ),
		);
	}

	/**
	 * What the order page needs to show the step. Call it after the line is in the cart.
	 *
	 * @param string $checkout The checkout address (wc_get_checkout_url(), of the language of the page).
	 * @return array{url: string, src: string, route: string, framed: bool, t: array<string, string>}
	 */
	public static function describe( string $checkout ): array {
		return array(
			'url'    => $checkout,
			'src'    => add_query_arg( 'bs_embed', '1', $checkout ),
			'route'  => esc_url_raw( rest_url( Routes::NAMESPACE . '/v2/pay/route' ) ),
			'framed' => '' !== $checkout && self::cart_is_services_only(),
			'billing' => self::billing( get_current_user_id() ),
			'billingRoute' => (string) rest_url( Routes::NAMESPACE . '/v2/pay/billing' ),
			't'      => self::words(),
		);
	}

	/**
	 * Are the customer's saved billing details complete for the checkout: every field the checkout requires of this customer (its own list for
	 * the customer's country, as WC_Checkout builds it) has a value. Never cached: it is read for the customer on every call. A feature adds
	 * its own rules (a business needs a company and a VAT number) through the filter beltoft_services_v2_billing_missing.
	 *
	 * @param int $user Customer.
	 * @return array{complete: bool, missing: array<int, string>, lines: array<int, string>, route: string}
	 */
	public static function billing( int $user ): array {
		$missing = array();
		$lines   = array();

		if ( $user > 0 && function_exists( 'WC' ) && WC()->customer && WC()->countries ) {
			$saved = new \WC_Customer( $user );

			// The list the checkout builds for this customer's country (WC_Checkout::init_fields: the country's address fields, then the site's
			// own filter), not the one the checkout object cached for an earlier country.
			$country_of = (string) $saved->get_billing_country();
			$fields     = (array) apply_filters( 'woocommerce_checkout_fields', array( 'billing' => WC()->countries->get_address_fields( $country_of, 'billing_' ), 'shipping' => array(), 'account' => array(), 'order' => array() ) );

			foreach ( (array) ( $fields['billing'] ?? array() ) as $key => $field ) {
				$key   = (string) $key;
				$value = is_callable( array( $saved, 'get_' . $key ) ) ? $saved->{'get_' . $key}() : get_user_meta( $user, $key, true );

				// The email falls back to the account's, as the checkout does; a field with a default (private or business) has its default.
				if ( '' === trim( (string) $value ) && 'billing_email' === $key ) {
					$value = (string) get_userdata( $user )->user_email;
				}
				if ( '' === trim( (string) $value ) && isset( $field['default'] ) ) {
					$value = (string) $field['default'];
				}

				if ( ! empty( $field['required'] ) && '' === trim( (string) $value ) ) {
					$missing[] = $key;
				}
			}

			/**
			 * More missing billing fields (names of checkout fields), from rules the checkout validates itself.
			 *
			 * @param array<int, string> $missing Missing fields so far.
			 * @param int                $user    Customer.
			 */
			$missing = array_values( array_unique( array_map( 'strval', (array) apply_filters( 'beltoft_services_v2_billing_missing', $missing, $user ) ) ) );

			$customer = $saved;
			$country  = (string) $customer->get_billing_country();
			$names    = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
			$parts    = array(
				trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() ),
				(string) $customer->get_billing_company(),
				(string) $customer->get_billing_address_1(),
				(string) $customer->get_billing_address_2(),
				trim( $customer->get_billing_postcode() . ' ' . $customer->get_billing_city() ),
				(string) ( $names[ $country ] ?? $country ),
			);
			$lines    = array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );
		} else {
			$missing[] = 'billing_first_name';
		}

		return array(
			'complete' => array() === $missing,
			'missing'  => $missing,
			'lines'    => $lines,
			'route'    => 'billing/addresses',
		);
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

		// The hidden usage account line a pay as you go order brings for the customer's card is part of the service order.
		$usage = (int) get_option( \BeltoftServices\Usage\Account::OPTION_PRODUCT, 0 );

		foreach ( $cart->get_cart() as $item ) {
			$item = (array) $item;

			if ( $usage > 0 && (int) ( $item['product_id'] ?? 0 ) === $usage ) {
				continue;
			}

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

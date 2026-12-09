<?php
/**
 * The order route of the New database page in the v2 dashboard: the plan in, the cart and the checkout address out.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

use BeltoftServices\Account\PickerCart;
use BeltoftServices\Checkout\OrderOptions;
use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\PayStep;
use BeltoftServices\Api\Routes;
use BeltoftServices\Proxmox\Backup\BackupField;
use BeltoftServices\Proxmox\Vm\ServerPicker;

defined( 'ABSPATH' ) || exit;

/**
 * POST beltoft-services/v1/databases/order. A logged-in customer only (WordPress checks the REST nonce of the cookie, so a request without
 * it is a guest and is refused with 401). The plan goes through DbPicker::place(): the same check and the same cart line as the classic
 * page, nothing is decided here. The answer is { checkout: <address> } or, with 422, { code, message, errors: { <field>: <message> } }
 * with the fields of the classic page (plan, form). The rate limit is the classic picker's.
 */
final class V2OrderRoute {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Routes::NAMESPACE,
			'/databases/order',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'order' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Checks the plan and puts the database in the cart.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function order( \WP_REST_Request $request ): \WP_REST_Response {
		$user  = get_current_user_id();
		$lang  = $request->get_param( 'lang' );
		$plan  = $request->get_param( 'plan' );
		$value = is_scalar( $plan ) ? (string) $plan : '';
		$chosen = OrderOptions::from_request( $request->get_param( 'options' ) );
		$run   = static function () use ( $user, $value, $chosen ): \WP_REST_Response {
			$limited = PickerCart::limited( $user );

			if ( null !== $limited ) {
				return self::refusal( array( 'form' => $limited ), 429, 'beltoft_services_rate_limited' );
			}

			// WooCommerce leaves its cart unloaded on custom REST routes.
			if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
				wc_load_cart();
			}

			// The database and its add-ons are one step: a refusal or an error leaves nothing of this attempt in the cart.
			$result = OrderOptions::run(
				static function () use ( $user, $value ): array {
					$placed = DbPicker::place( array( ServerPicker::PLAN => $value ), $user );

					// The database stays the first line (the order summary names the first), whatever an earlier try left beside it.
					$database = array() === $placed['errors'] ? DbIpField::new_database() : null;

					if ( null !== $database && WC()->cart ) {
						BackupField::server_first( WC()->cart, $database['key'] );
					}

					return $placed;
				},
				'database',
				absint( $value ),
				$chosen,
				$user,
				__( 'The database could not be added. Please try again.', 'beltoft-services' )
			);

			if ( array() !== $result['errors'] ) {
				return self::refusal( $result['errors'], $result['status'], 'beltoft_services_order_invalid' );
			}

			return new \WP_REST_Response( array( 'checkout' => $result['redirect'], 'pay' => PayStep::describe( (string) $result['redirect'] ) ), 200 );
		};

		// The words and the checkout address are those of the language of the page.
		$response = Lang::known( $lang ) ? Lang::with( (string) $lang, $run ) : $run();
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * A refusal with the messages by field.
	 *
	 * @param array<string, string> $errors Messages by field.
	 * @param int                   $status HTTP status.
	 * @param string                $code   Error code.
	 */
	private static function refusal( array $errors, int $status, string $code ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'code'    => $code,
				'message' => (string) reset( $errors ),
				'errors'  => $errors,
				'data'    => array( 'status' => $status ),
			),
			$status
		);
	}
}

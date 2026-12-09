<?php
/**
 * The order route of the New server page in the v2 dashboard: the choices in, the cart and the checkout address out.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftServices\Account\PickerCart;
use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\PayStep;
use BeltoftServices\Api\Routes;
use BeltoftServices\Apps\AppField;
use BeltoftServices\Checkout\OrderOptions;

defined( 'ABSPATH' ) || exit;

/**
 * POST beltoft-services/v1/servers/order. A logged-in customer only (WordPress checks the REST nonce of the cookie, so a request without
 * it is a guest and is refused with 401). The choices are the same as the classic form's, under short names, and go through
 * ServerPicker::place(): the same check and the same cart line as the classic page, nothing is decided here. The answer is
 * { checkout: <address> } or, with 422, { code, message, errors: { <field>: <message> } } with the fields of the classic page (plan,
 * backups, os, app, name, ssh_key, form) and `options.<id>` for an add-on choice (the `options` object of the body, see OrderOptions). The rate limit is the classic picker's.
 */
final class V2OrderRoute {

	/**
	 * The short name of each choice and the field of the classic form it stands for.
	 */
	private const FIELDS = array(
		'plan'    => ServerPicker::PLAN,
		'backups' => ServerPicker::BACKUP,
		'os'      => OsField::POST_KEY,
		'app'     => AppField::POST_APP,
		'version' => AppField::POST_VERSION,
		'tier'    => AppField::POST_TIER,
		'domain'  => AppField::POST_DOMAIN,
		'zone'    => AppField::POST_ZONE,
		'sub'     => AppField::POST_SUB,
		'own'     => AppField::POST_OWN,
		'name'    => ServerName::POST_KEY,
		'ssh_key' => SshKeyField::POST_KEY,
	);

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
			'/servers/order',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'order' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Checks the choices and puts the server in the cart.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function order( \WP_REST_Request $request ): \WP_REST_Response {
		$user = get_current_user_id();
		$lang = $request->get_param( 'lang' );
		$post = array();

		foreach ( self::FIELDS as $short => $field ) {
			$value = $request->get_param( $short );

			if ( 'backups' === $short ) {
				$post[ $field ] = rest_sanitize_boolean( $value ) ? '1' : '';
			} elseif ( is_scalar( $value ) ) {
				$post[ $field ] = (string) $value;
			}
		}

		$chosen = OrderOptions::from_request( $request->get_param( 'options' ) );
		$run    = static function () use ( $user, $post, $chosen ): \WP_REST_Response {
			$limited = PickerCart::limited( $user );

			if ( null !== $limited ) {
				return self::refusal( array( 'form' => $limited ), 429, 'beltoft_services_rate_limited' );
			}

			// WooCommerce leaves its cart unloaded on custom REST routes.
			if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
				wc_load_cart();
			}

			Offers::reset();
			$result = ServerPicker::place( ServerPicker::values( $post ), $user );

			if ( array() !== $result['errors'] ) {
				return self::refusal( $result['errors'], 422, 'beltoft_services_order_invalid' );
			}

			// The add-ons of the classic checkout's lines, put in the cart by each feature's own code after the server.
			$refused = OrderOptions::apply( 'server', (int) ServerPicker::values( $post )['plan'], $chosen, $user );

			if ( array() !== $refused ) {
				$errors = array();

				foreach ( $refused as $id => $message ) {
					$errors[ 'options.' . $id ] = $message;
				}

				return self::refusal( $errors, 422, 'beltoft_services_order_invalid' );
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

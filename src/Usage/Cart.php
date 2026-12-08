<?php
/**
 * The checkout rules of pay-as-you-go services.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage;

use BeltoftServices\Billing\CartFlow;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A pay-as-you-go variation (meta `_beltoft_services_billing` = usage) is not a subscription product to
 * WooCommerce Subscriptions or beltoft-licenses (the filter `woocommerce_is_subscription`), so its order
 * line makes an ordinary license with no expiry, one per server, and no subscription of its own. The card
 * is required: the cart gets the hidden "Usage account" subscription product when the customer has no
 * account (it makes WooCommerce Subscriptions and the Stripe gateway save the payment method, with a setup
 * intent when the total is 0), and a payment method that cannot be charged later is refused. An account
 * on hold takes no new service, and an account with no paid usage invoice is limited in how many it runs.
 */
final class Cart {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_is_subscription', array( __CLASS__, 'is_subscription' ), 20, 3 );
		add_filter( 'woocommerce_add_to_cart_handler', array( __CLASS__, 'add_to_cart_handler' ), 20, 2 );
		add_filter( 'woocommerce_attribute_label', array( __CLASS__, 'attribute_label' ), 10, 2 );
		add_filter( 'beltoft_services_cart_companion', array( __CLASS__, 'companion' ), 10, 3 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'sync_account_line' ) );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'sync_account_line' ) );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'sync_account_line' ) );
		add_filter( 'woocommerce_cart_needs_payment', array( __CLASS__, 'needs_payment' ), 30, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'check_store_api' ), 10, 2 );
	}

	/**
	 * Filter beltoft_services_cart_companion: the hidden usage account line belongs to the service next to it. It is never
	 * removed by a new line, and adding it removes nothing.
	 *
	 * @param mixed $keep Earlier answer.
	 * @param mixed $line Existing cart line.
	 * @param mixed $new  Line being added.
	 */
	public static function companion( $keep, $line = array(), $new = array() ): bool {
		$account = (int) get_option( Account::OPTION_PRODUCT, 0 );

		return true === $keep || ( $account > 0 && ( ( is_array( $line ) && (int) ( $line['product_id'] ?? 0 ) === $account ) || ( is_array( $new ) && (int) ( $new['product_id'] ?? 0 ) === $account ) ) );
	}

	/**
	 * A pay-as-you-go variation is not a subscription product.
	 *
	 * @param mixed $is         Whether it is.
	 * @param mixed $product_id Product id.
	 * @param mixed $product    Product.
	 */
	public static function is_subscription( $is, $product_id = 0, $product = null ): bool {
		return $is && ! ( $product instanceof \WC_Product && Rates::is_usage( $product ) );
	}

	/**
	 * An add-to-cart link of a pay as you go product (`?add-to-cart=<parent>&variation_id=<plan>`) goes through the variable
	 * handler. WooCommerce Subscriptions maps the type variable-subscription to it only for a product it sees as a subscription,
	 * and the pay as you go parent is not one (is_subscription() above), so without this WooCommerce took the simple handler and
	 * refused the line with "Please choose product options".
	 *
	 * @param mixed $handler Handler name.
	 * @param mixed $product Product being added.
	 */
	public static function add_to_cart_handler( $handler, $product = null ) {
		if ( 'variable-subscription' === $handler && $product instanceof \WC_Product_Variable && Rates::is_usage( $product ) ) {
			return 'variable';
		}

		return $handler;
	}

	/**
	 * A custom attribute shows its slug when WooCommerce cannot find its name on the variation: the Billing
	 * attribute of a pay-as-you-go plan reads "billing" in the cart next to "Plan". It gets its capital back.
	 *
	 * @param mixed $label Label.
	 * @param mixed $name  Attribute name as stored.
	 */
	public static function attribute_label( $label, $name = '' ): string {
		$label = (string) $label;

		return 'billing' === $label && 'billing' === sanitize_title( (string) $name ) ? __( 'Billing', 'beltoft-services' ) : $label;
	}

	/**
	 * Pay-as-you-go units in a cart (renewals and switches excluded).
	 *
	 * @param \WC_Cart|null $cart Cart; the current one when null.
	 */
	public static function usage_units( ?\WC_Cart $cart = null ): int {
		$cart  = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		$units = 0;

		foreach ( $cart ? $cart->get_cart() : array() as $item ) {
			if ( CartFlow::has( $item, CartFlow::EXISTING_SERVICE ) ) {
				continue;
			}

			if ( ! empty( $item['variation_id'] ) && Rates::is_usage( (int) $item['variation_id'] ) ) {
				$units += (int) $item['quantity'];
			}
		}

		return $units;
	}

	/**
	 * Pay-as-you-go services ordered in the cart, for the new-account limit: like usage_units(), without extra disks and IPv4 addresses, which
	 * belong to a server or a database.
	 *
	 * @param \WC_Cart|null $cart Cart (default: the current one).
	 */
	public static function service_units( ?\WC_Cart $cart = null ): int {
		$cart  = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		$addons = 0;

		foreach ( $cart ? $cart->get_cart() : array() as $item ) {
			$driver = \BeltoftServices\Product::driver_for( (int) ( $item['product_id'] ?? 0 ) );

			if ( $driver instanceof \BeltoftServices\Drivers\UsageItems && $driver->usage_is_addon() && ! CartFlow::has_value( $item, CartFlow::EXISTING_SERVICE ) && ! empty( $item['variation_id'] ) && Rates::is_usage( (int) $item['variation_id'] ) ) {
				$addons += (int) $item['quantity'];
			}
		}

		return max( 0, self::usage_units( $cart ) - $addons );
	}

	/**
	 * The cart key of the hidden account line, or ''.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	private static function account_key( \WC_Cart $cart ): string {
		$id = (int) get_option( Account::OPTION_PRODUCT );

		foreach ( $id > 0 ? $cart->get_cart() : array() as $key => $item ) {
			if ( (int) $item['product_id'] === $id ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * A cart with pay-as-you-go units and no account for the customer holds the hidden account line; a cart
	 * without units does not, except the account's own renewal cart.
	 */
	public static function sync_account_line(): void {
		static $busy = false;

		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( $busy || ! $cart instanceof \WC_Cart ) {
			return;
		}

		$busy = true;

		try {
			$key = self::account_key( $cart );

			// The account's own renewal (a usage invoice paid from the order-pay page) holds the line: it is not ours to drop.
			if ( '' !== $key && CartFlow::is_renewal( $cart->get_cart()[ $key ] ?? array() ) ) {
				return;
			}

			$need = self::usage_units( $cart ) > 0 && null === Account::for_user( get_current_user_id(), Account::ESTABLISHED );

			if ( $need && '' === $key ) {
				$cart->add_to_cart( Account::product_id() );
			} elseif ( ! $need && '' !== $key ) {
				$cart->remove_cart_item( $key );
			}
		} finally {
			$busy = false;
		}
	}

	/**
	 * A cart with the account line needs a payment method even when it totals 0.
	 *
	 * @param mixed         $needs Whether it needs payment.
	 * @param \WC_Cart|null $cart  Cart.
	 */
	public static function needs_payment( $needs, $cart = null ): bool {
		if ( $needs ) {
			return true;
		}

		$cart = $cart instanceof \WC_Cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );

		return $cart instanceof \WC_Cart && '' !== self::account_key( $cart ) && self::usage_units( $cart ) > 0;
	}

	/**
	 * An account without a card whose customer does hold a saved card (the token events that link it were missed, for example a
	 * card saved before the account moved off a retired provider): the account takes the default card now, so a customer with a
	 * saved card is never asked to add one. True when the account has a card afterwards.
	 *
	 * @param int              $user_id Customer.
	 * @param \WC_Subscription $account Usage account.
	 */
	private static function follow_saved_card( int $user_id, \WC_Subscription $account ): bool {
		if ( null === \BeltoftServices\Card\Card::default_token( $user_id ) ) {
			return false;
		}

		try {
			\BeltoftServices\Card\Card::sync( $user_id, false );
		} catch ( \Throwable $e ) {
			unset( $e );

			return false;
		}

		$fresh = wcs_get_subscription( $account->get_id() );

		return $fresh instanceof \WC_Subscription && self::card_ok( $fresh );
	}

	/**
	 * Can the account be charged by the card it carries: a payment method that is not manual and, for a token gateway, a
	 * saved token that still exists and has not expired (Account::chargeable; an account that is not active, as one ending at
	 * its period's end, is judged by the same card test).
	 *
	 * @param \WC_Subscription $account Usage account.
	 */
	private static function card_ok( \WC_Subscription $account ): bool {
		if ( $account->has_status( 'active' ) ) {
			return Account::chargeable( $account );
		}

		$method = (string) $account->get_payment_method();

		return Account::has_card( $account ) && ( ! \BeltoftServices\Card\Card::needs_token( $method ) || \BeltoftServices\Card\Card::usable( \BeltoftServices\Card\Card::token_details( $account ) ) );
	}

	/**
	 * Why this order of pay-as-you-go services is refused: a list of plain messages, empty when it may go on.
	 *
	 * @param int    $user_id  Customer (0 for a guest who is registering).
	 * @param string $gateway  Chosen payment method id.
	 * @param int    $units    Pay-as-you-go units ordered now.
	 * @return string[]
	 */
	public static function problems( int $user_id, string $gateway, int $units, ?int $services = null ): array {
		if ( $units < 1 ) {
			return array();
		}

		$problems = array();
		$account  = Account::for_user( $user_id, Account::ESTABLISHED );

		if ( $account ) {
			if ( $account->has_status( 'on-hold' ) ) {
				$problems[] = __( 'Your usage account has an unpaid invoice. Pay it before you order more pay as you go services.', 'beltoft-services' );
			} elseif ( ! self::card_ok( $account ) && ! self::follow_saved_card( $user_id, $account ) ) {
				$problems[] = __( 'Pay as you go needs a card saved on your usage account. Add one under your payment methods first.', 'beltoft-services' );
			}
		} else {
			$methods = function_exists( 'WC' ) ? WC()->payment_gateways()->payment_gateways() : array();

			if ( '' === $gateway || ! isset( $methods[ $gateway ] ) || ! $methods[ $gateway ]->supports( 'subscriptions' ) ) {
				$problems[] = __( 'Pay as you go needs a card that can be charged later. Choose a card as the payment method.', 'beltoft-services' );
			}
		}

		// The new-account limit counts services: an extra disk belongs to its server.
		$limit = self::limit_problem( $user_id, $account, null === $services ? $units : $services );

		if ( null !== $limit ) {
			$problems[] = $limit;
		}

		return $problems;
	}

	/**
	 * The refusal of a new account that would run more pay-as-you-go services than it may before its first usage invoice is paid
	 * (setting usage_new_limit), or null.
	 *
	 * @param int                   $user_id Customer.
	 * @param \WC_Subscription|null $account The customer's usage account, if any.
	 * @param int                   $units   Pay-as-you-go units ordered now.
	 */
	public static function limit_problem( int $user_id, ?\WC_Subscription $account, int $units ): ?string {
		$limit = (int) Settings::get( 'usage_new_limit' );

		if ( $limit > 0 && ! Trusted::established( $user_id, $account ) && count( Account::services( $user_id ) ) + $units > $limit ) {
			return sprintf(
				/* translators: %d: number of services. */
				_n( 'A new account can run %d pay as you go service until its first usage invoice is paid. Contact us if you need more before then.', 'A new account can run %d pay as you go services until its first usage invoice is paid. Contact us if you need more before then.', $limit, 'beltoft-services' ),
				$limit
			);
		}

		return null;
	}

	/**
	 * Classic checkout. WooCommerce has verified the checkout nonce.
	 *
	 * @param mixed $data   Posted checkout data.
	 * @param mixed $errors Validation errors.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! $errors instanceof \WP_Error || ! is_array( $data ) ) {
			return;
		}

		foreach ( self::problems( get_current_user_id(), (string) ( $data['payment_method'] ?? '' ), self::usage_units(), self::service_units() ) as $message ) {
			$errors->add( 'beltoft_services_usage', $message );
		}
	}

	/**
	 * Block checkout (Store API): the same rules.
	 *
	 * @param mixed $order   Order being built.
	 * @param mixed $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order is refused.
	 */
	public static function check_store_api( $order, $request ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- action signature.
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$problems = self::problems( (int) $order->get_customer_id(), (string) $order->get_payment_method(), self::usage_units(), self::service_units() );

		if ( $problems ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'beltoft_services_usage', esc_html( $problems[0] ), 400 );
		}
	}
}

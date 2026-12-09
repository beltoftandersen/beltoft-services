<?php
/**
 * The "Priority support" box of the classic checkout.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Support;

use BeltoftServices\Checkout\CheckBox;
use BeltoftServices\Product;

defined( 'ABSPATH' ) || exit;

/**
 * One box, shown when the cart holds a new service and the customer does not have priority support (a visitor may tick it;
 * the account is made at checkout). Ticked, the cart holds one line of the priority support product.
 */
final class PriorityField {

	public const AJAX  = 'beltoft_services_priority_field';
	public const NONCE = 'beltoft-services-priority-field';

	/** Cart item key of a line added by the box: it sits beside the other purchase of the cart (CartCompanion). */
	public const WITH = 'beltoft_services_priority_with';

	public static function register(): void {
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render' ) );
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'beltoft_services_cart_companion', array( __CLASS__, 'companion' ), 10, 3 );
		add_filter( 'beltoft_services_order_options', array( __CLASS__, 'order_options' ), 40, 4 );
		add_filter( 'beltoft_services_order_apply', array( __CLASS__, 'order_apply' ), 40, 4 );
	}

	/**
	 * Filter beltoft_services_cart_companion: a line added by the box keeps the cart as it is, and stays when the customer
	 * changes the other purchase (another plan, for example).
	 *
	 * @param mixed $keep Answer so far.
	 * @param mixed $line Existing line.
	 * @param mixed $new  Line being added.
	 */
	public static function companion( $keep, $line = array(), $new = array() ) {
		if ( true === $keep ) {
			return true;
		}

		return ( is_array( $new ) && isset( $new[ self::WITH ] ) ) || ( is_array( $line ) && isset( $line[ self::WITH ] ) );
	}

	/** Is there a box: the product is sold, the customer has none, and the cart holds another service. */
	public static function offered(): bool {
		return null !== Priority::product() && ! Priority::has( get_current_user_id() ) && self::other_service();
	}

	/** Does the cart hold a service other than priority support? */
	private static function other_service(): bool {
		foreach ( function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array() as $item ) {
			$driver = Product::driver_for( (int) ( $item['product_id'] ?? 0 ) );

			if ( $driver && PriorityDriver::ID !== $driver->id() ) {
				return true;
			}
		}

		return false;
	}

	/** Cart keys of the priority support lines. */
	private static function keys(): array {
		$keys = array();

		foreach ( function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array() as $key => $item ) {
			$driver = Product::driver_for( (int) ( $item['product_id'] ?? 0 ) );

			if ( $driver && PriorityDriver::ID === $driver->id() ) {
				$keys[] = (string) $key;
			}
		}

		return $keys;
	}

	/**
	 * The label (with the price and its period) and the help of the box.
	 *
	 * @param \WC_Product $product The priority support product.
	 * @return array{label: string, hint: string}
	 */
	private static function words( \WC_Product $product ): array {
		$price  = CheckBox::price( $product );
		$period = \BeltoftServices\Billing\Subscriptions::product_period( $product );
		/* translators: %s: the price, such as 49 kr. */
		$label = sprintf( __( 'Priority support, %s', 'beltoft-services' ), $price );
		if ( '' !== $period ) {
			/* translators: 1: the price, such as 49 kr., 2: the period it is billed in, such as month */
			$label = sprintf( __( 'Priority support, %1$s per %2$s', 'beltoft-services' ), $price, $period );
		}

		return array( 'label' => $label, 'hint' => __( 'An answer within 4 hours, from 8 to 22 every day, weekends included. Covers every service on your account.', 'beltoft-services' ) );
	}

	/**
	 * Filter beltoft_services_order_options: the box as a choice of an order page (the order is the other service the box needs).
	 *
	 * @param mixed $options Options so far.
	 * @param mixed $kind    Kind of the order.
	 * @param mixed $variation Plan variation id.
	 * @param mixed $user    Customer.
	 * @return array<int, mixed>
	 */
	public static function order_options( $options, $kind = '', $variation = 0, $user = 0 ): array {
		unset( $kind, $variation );

		$options = is_array( $options ) ? $options : array();
		$product = Priority::product();

		if ( null === $product || Priority::has( (int) $user ) ) {
			return $options;
		}

		$words     = self::words( $product );
		$options[] = array( 'id' => 'priority', 'type' => 'check', 'label' => $words['label'], 'hint' => $words['hint'], 'order' => 30 );

		return $options;
	}

	/**
	 * Filter beltoft_services_order_apply: the box, through the function the classic box's call runs.
	 *
	 * @param mixed $errors Refusals so far.
	 * @param mixed $kind   Kind of the order.
	 * @param mixed $values The offered options' values.
	 * @return array<string, string>
	 */
	public static function order_apply( $errors, $kind = '', $values = array() ): array {
		unset( $kind );

		$errors = is_array( $errors ) ? $errors : array();

		if ( ! is_array( $values ) ) {
			return $errors;
		}

		// Not offered (the customer has it, or it is not sold): a line of an earlier try goes.
		if ( ! isset( $values['priority'] ) ) {
			self::choose( false );
		} elseif ( ! self::choose( '1' === (string) $values['priority'] )['ok'] ) {
			$errors['priority'] = \BeltoftServices\Checkout\OrderOptions::refusal();
		}

		return $errors;
	}

	public static function render(): void {
		if ( ! self::offered() ) {
			return;
		}

		$words = self::words( Priority::product() );
		$html  = CheckBox::html( 'beltoft_services_priority', self::AJAX, self::NONCE, array() !== self::keys(), $words['label'], $words['hint'] );

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in CheckBox::html().
	}

	public static function assets(): void {
		if ( CheckBox::on_checkout() && self::offered() ) {
			CheckBox::enqueue();
		}
	}

	public static function ajax(): void {
		$answer = CheckBox::answer( self::NONCE, array( __CLASS__, 'choose' ) );

		wp_send_json( $answer[0], $answer[1] );
	}

	/**
	 * Makes the cart hold one line (on) or none (off).
	 *
	 * @param bool $on Wanted.
	 * @return array{ok: bool, on: bool}
	 */
	public static function choose( bool $on ): array {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart || ( $on && ! self::offered() ) ) {
			return array( 'ok' => false, 'on' => array() !== self::keys() );
		}

		$keys = self::keys();

		foreach ( $on ? array_slice( $keys, 1 ) : $keys as $key ) {
			$cart->remove_cart_item( $key );
		}

		if ( $on && array() === self::keys() && ! $cart->add_to_cart( Priority::product()->get_id(), 1, 0, array(), array( self::WITH => 'cart' ) ) ) {
			return array( 'ok' => false, 'on' => false );
		}

		return array( 'ok' => true, 'on' => array() !== self::keys() );
	}
}

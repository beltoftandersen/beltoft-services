<?php
/**
 * The add-on choices that go with a new service, as data for an order page and as the one way to apply them.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Checkout;

defined( 'ABSPATH' ) || exit;

/**
 * The classic checkout offers the add-ons of a new server or database (extra addresses, extra disk, managed, priority support, ...) as
 * fields that change the cart through each feature's own code. An order page that does not run the checkout (the dashboard's) needs the
 * same choices as plain data and the same cart in the end. This class is that seam; it names no feature:
 *
 * - options(): the choices an order of a kind and plan offers, collected from the filter `beltoft_services_order_options`. Each answer is
 *   a list of arrays `{ id, type (check|select), label, hint, choices: [{ value, label, disabled }], order }`; the label, hint and prices
 *   are the classic field's own words.
 * - apply(): after the new service is in the cart, the filter `beltoft_services_order_apply` lets each feature put its line in the cart or
 *   take it out, with the same function the classic field's wc-ajax call runs, and give back a refusal by option id. A choice that is
 *   not sent is "off", so the cart ends as the customer's choices say, whatever an earlier try left in it.
 *
 * A kind is the word the order page gives: `server` or `database`.
 */
final class OrderOptions {

	/**
	 * The refusal of a choice the order does not offer, or one the cart did not take.
	 */
	public static function refusal(): string {
		return __( 'The order could not be changed. Reload the page and try again.', 'beltoft-services' );
	}

	/**
	 * The choices an order of this kind and plan offers.
	 *
	 * @param string $kind      Kind of the order (`server`, `database`).
	 * @param int    $variation Variation id of the plan (as the order page lists it).
	 * @param int    $user      Customer.
	 * @return array<int, array{id: string, type: string, label: string, hint: string, choices: array<int, array{value: string, label: string, disabled: bool}>, order: int}>
	 */
	public static function options( string $kind, int $variation, int $user ): array {
		/**
		 * The add-on choices an order offers: a feature adds its own.
		 *
		 * @param array<int, array<string, mixed>> $options   Options so far.
		 * @param string                           $kind      `server` or `database`.
		 * @param int                              $variation Variation id of the plan.
		 * @param int                              $user      Customer.
		 */
		$all = apply_filters( 'beltoft_services_order_options', array(), $kind, $variation, $user );
		$out = array();

		foreach ( is_array( $all ) ? $all : array() as $option ) {
			if ( ! is_array( $option ) || ! isset( $option['id'], $option['type'] ) || ! in_array( $option['type'], array( 'check', 'select' ), true ) || '' === (string) $option['id'] ) {
				continue;
			}

			$choices = array();

			foreach ( (array) ( $option['choices'] ?? array() ) as $choice ) {
				$choices[] = array(
					'value'    => (string) ( $choice['value'] ?? '' ),
					'label'    => (string) ( $choice['label'] ?? '' ),
					'disabled' => ! empty( $choice['disabled'] ),
				);
			}

			$out[ (string) $option['id'] ] = array(
				'id'       => (string) $option['id'],
				'type'     => (string) $option['type'],
				'label'    => (string) ( $option['label'] ?? '' ),
				'hint'     => (string) ( $option['hint'] ?? '' ),
				'choices'  => $choices,
				'disabled' => ! empty( $option['disabled'] ),
				'labels'   => self::labels( $option['labels'] ?? array() ),
				'order'    => (int) ( $option['order'] ?? 50 ),
			);
		}

		uasort( $out, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );

		return array_values( $out );
	}

	/**
	 * The label an option has for the value chosen for another option: `{ <other id>: { <value>: <label> } }`, as plain strings. The server
	 * builds each with the functions the cart uses, so the page never works out a price.
	 *
	 * @param mixed $raw Labels as a feature gave them.
	 * @return array<string, array<string, string>>
	 */
	private static function labels( $raw ): array {
		$out = array();

		foreach ( is_array( $raw ) ? $raw : array() as $other => $map ) {
			foreach ( is_array( $map ) ? $map : array() as $value => $label ) {
				if ( is_scalar( $label ) && '' !== (string) $other ) {
					$out[ (string) $other ][ (string) $value ] = (string) $label;
				}
			}
		}

		return $out;
	}

	/**
	 * Places the new service and puts the choices in the cart as one step: when the service is refused, a choice is refused or anything throws,
	 * the lines this attempt added are taken out again, so the cart is as it was (lines that were there before are never touched).
	 *
	 * @param callable             $place     Puts the service in the cart: array{redirect: string, errors: array<string, string>}.
	 * @param string               $kind      Kind of the order.
	 * @param int                  $variation Variation id of the plan the customer chose.
	 * @param array<string, mixed> $chosen    The customer's choices by option id.
	 * @param int                  $user      Customer.
	 * @param string               $failed    What is said when something throws.
	 * @return array{redirect: string, errors: array<string, string>, status: int}
	 */
	public static function run( callable $place, string $kind, int $variation, array $chosen, int $user, string $failed ): array {
		// Everything that can be refused is judged first, so a refused try never touches the cart (an earlier try stays as it was).
		$refused = self::check( $kind, $variation, $chosen, $user );

		if ( array() !== $refused ) {
			return self::refused( $refused );
		}

		$cart     = function_exists( 'WC' ) ? WC()->cart : null;
		$snapshot = $cart ? $cart->get_cart_contents() : array();

		try {
			$result = $place();

			if ( array() !== $result['errors'] ) {
				self::restore( $snapshot );

				return array( 'redirect' => '', 'errors' => $result['errors'], 'status' => 422 );
			}

			$refused = self::apply( $kind, $variation, $chosen, $user );

			if ( array() !== $refused ) {
				self::restore( $snapshot );

				return self::refused( $refused );
			}

			return array( 'redirect' => (string) $result['redirect'], 'errors' => array(), 'status' => 200 );
		} catch ( \Throwable $e ) {
			self::restore( $snapshot );

			return array( 'redirect' => '', 'errors' => array( 'form' => $failed ), 'status' => 500 );
		}
	}

	/**
	 * Refusals by option id as the order route answers them.
	 *
	 * @param array<string, string> $refused Refusals by option id.
	 * @return array{redirect: string, errors: array<string, string>, status: int}
	 */
	private static function refused( array $refused ): array {
		$errors = array();

		foreach ( $refused as $id => $message ) {
			$errors[ 'options.' . $id ] = $message;
		}

		return array( 'redirect' => '', 'errors' => $errors, 'status' => 422 );
	}

	/**
	 * Puts the cart back as it was before the attempt: the same lines under the same keys (an earlier try stays whole), as the backups
	 * swap sets contents.
	 *
	 * @param array<string, array<string, mixed>> $snapshot The cart's contents before the attempt.
	 */
	private static function restore( array $snapshot ): void {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart ) {
			return;
		}

		$cart->set_cart_contents( $snapshot );
		$cart->calculate_totals();
		$cart->set_session();
	}

	/**
	 * Reads what the customer chose against what the order offers.
	 *
	 * @param string               $kind      Kind of the order.
	 * @param int                  $variation Variation id of the plan.
	 * @param array<string, mixed> $chosen    The customer's choices by option id.
	 * @param int                  $user      Customer.
	 * @return array{0: array<string, string>, 1: array<string, string>} Refusals by option id, the offered options' values by id.
	 */
	private static function read( string $kind, int $variation, array $chosen, int $user ): array {
		$offered = array_column( self::options( $kind, $variation, $user ), null, 'id' );
		$errors  = array();
		$values  = array();

		foreach ( $chosen as $id => $value ) {
			if ( ! isset( $offered[ (string) $id ] ) ) {
				// A choice the order does not offer (another plan's, or a made-up one) is refused, never ignored.
				if ( is_scalar( $value ) && ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'false', 'off' ), true ) ) {
					$errors[ (string) $id ] = self::refusal();
				}
			}
		}

		foreach ( $offered as $id => $option ) {
			$raw = $chosen[ $id ] ?? '';

			if ( ! is_scalar( $raw ) ) {
				$errors[ $id ] = self::refusal();
				$raw           = '';
			}

			$raw = strtolower( trim( (string) $raw ) );

			if ( 'check' === $option['type'] ) {
				// A tick is on or off; any other word is not a tick.
				if ( ! in_array( $raw, array( '', '0', 'false', 'off', 'no', '1', 'true', 'on', 'yes' ), true ) ) {
					$errors[ $id ] = self::refusal();
				}

				$values[ $id ] = in_array( $raw, array( '1', 'true', 'on', 'yes' ), true ) ? '1' : '0';
			} else {
				$values[ $id ] = $raw;
			}
		}

		return array( $errors, $values );
	}

	/**
	 * Judges every choice before the cart is touched: the shape, what the plan offers, and each feature's own limits (the filter
	 * `beltoft_services_order_check`, answered with the feature's classic rule). Nothing is put in the cart.
	 *
	 * @param string               $kind      Kind of the order.
	 * @param int                  $variation Variation id of the plan the customer chose.
	 * @param array<string, mixed> $chosen    The customer's choices by option id.
	 * @param int                  $user      Customer.
	 * @return array<string, string> Refusals by option id; empty when every choice can be put in the cart.
	 */
	public static function check( string $kind, int $variation, array $chosen, int $user ): array {
		list( $errors, $values ) = self::read( $kind, $variation, $chosen, $user );

		if ( array() !== $errors ) {
			return $errors;
		}

		/**
		 * Judges the choices a feature owns, without changing the cart.
		 *
		 * @param array<string, string> $errors    Refusals so far.
		 * @param string                $kind      `server` or `database`.
		 * @param array<string, string> $values    The offered options' values by id.
		 * @param int                   $variation Variation id of the plan.
		 * @param int                   $user      Customer.
		 */
		$errors = apply_filters( 'beltoft_services_order_check', array(), $kind, $values, $variation, $user );

		return is_array( $errors ) ? array_map( 'strval', $errors ) : array();
	}

	/**
	 * Puts the choices in the cart. Call it after the new service is in the cart.
	 *
	 * @param string               $kind      Kind of the order.
	 * @param int                  $variation Variation id of the plan the customer chose.
	 * @param array<string, mixed> $chosen    The customer's choices by option id (`1`/`0` for a check, the value for a select).
	 * @param int                  $user      Customer.
	 * @return array<string, string> Refusals by option id; empty when every choice is in the cart.
	 */
	public static function apply( string $kind, int $variation, array $chosen, int $user ): array {
		list( $errors, $values ) = self::read( $kind, $variation, $chosen, $user );

		if ( array() !== $errors ) {
			return $errors;
		}

		/**
		 * Puts each feature's choices in the cart: a feature reads its own ids from $values (every offered id is there, a choice that was not made
		 * as `0` or an empty text) and adds a refusal under its id to $errors.
		 *
		 * @param array<string, string> $errors    Refusals so far.
		 * @param string                $kind      `server` or `database`.
		 * @param array<string, string> $values    The offered options' values by id.
		 * @param int                   $user      Customer.
		 */
		$errors = apply_filters( 'beltoft_services_order_apply', array(), $kind, $values, $user );

		return is_array( $errors ) ? array_map( 'strval', $errors ) : array();
	}

	/**
	 * What an order route reads of its body: the `options` object, as plain strings by id.
	 *
	 * @param mixed $raw The request's `options` parameter.
	 * @return array<string, mixed>
	 */
	public static function from_request( $raw ): array {
		$out = array();

		foreach ( is_array( $raw ) ? $raw : array() as $id => $value ) {
			if ( is_string( $id ) && '' !== $id ) {
				$out[ $id ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : $value;
			}
		}

		return $out;
	}
}

<?php
/**
 * The writes that change what the customer sees in the v2 dashboard: each one moves that customer's cache version.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * One listener per write path (the table is in the plan, .internal/plans/2026-11-27-dashboard-v2-shell.md section 2c). The customer
 * of a licence is its user_id, and also the user whose own e-mail address the licence carries (a licence held by e-mail only is
 * listed for the customer with that address, beltoft-licenses Endpoint::licenses_for_user()). Live values (power, bars, progress
 * percent) have no hook on purpose: they are not cached.
 */
final class Invalidation {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'beltoft_services_resource_saved', array( __CLASS__, 'on_resource' ), 10, 1 );

		foreach ( array( 'beltoft_licenses_license_created', 'beltoft_licenses_activated', 'beltoft_licenses_deactivated' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_license' ), 10, 1 );
		}

		add_action( 'beltoft_licenses_license_updated', array( __CLASS__, 'on_license_updated' ), 10, 2 );
		add_action( 'beltoft_licenses_status_changed', array( __CLASS__, 'on_license' ), 10, 1 );
		add_action( 'beltoft_licenses_expiry_changed', array( __CLASS__, 'on_license' ), 10, 1 );

		foreach ( array( 'woocommerce_subscription_status_updated', 'woocommerce_subscription_date_updated', 'woocommerce_subscription_payment_complete', 'woocommerce_subscription_payment_failed' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_subscription' ), 10, 1 );
		}

		// A note to the customer, a deleted or trashed order and a refund change what the order pages and lists show, as a status change does.
		foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_delete_order', 'woocommerce_trash_order', 'woocommerce_order_refunded' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_order_id' ), 10, 1 );
		}

		add_action( 'woocommerce_new_customer_note', array( __CLASS__, 'on_customer_note' ), 10, 1 );
		add_action( 'update_option_beltoft_services_settings', array( Cache::class, 'bump_global' ) );
		add_action( 'add_option_beltoft_services_settings', array( Cache::class, 'bump_global' ) );
		add_action( 'save_post_product', array( Cache::class, 'bump_global' ) );
		add_action( 'profile_update', array( __CLASS__, 'on_user' ), 10, 1 );
		add_action( 'user_register', array( __CLASS__, 'on_user' ), 10, 1 );
		add_action( 'updated_user_meta', array( __CLASS__, 'on_user_meta' ), 10, 3 );
		add_action( 'added_user_meta', array( __CLASS__, 'on_user_meta' ), 10, 3 );
		add_action( 'deleted_user_meta', array( __CLASS__, 'on_user_meta' ), 10, 3 );
		add_action( 'delete_user', array( __CLASS__, 'on_user' ), 10, 1 );
	}

	/**
	 * Resource::set stored values.
	 *
	 * @param mixed $resource Resource.
	 */
	public static function on_resource( $resource ): void {
		if ( $resource instanceof Resource ) {
			self::license( (array) $resource->license() );
		}
	}

	/**
	 * A licence changed.
	 *
	 * @param mixed $license License row.
	 */
	public static function on_license( $license ): void {
		self::license( (array) $license );
	}

	/**
	 * A licence was updated: the old and the new holder both lose their cached view.
	 *
	 * @param mixed $after  Row after.
	 * @param mixed $before Row before.
	 */
	public static function on_license_updated( $after, $before = array() ): void {
		self::license( (array) $after );
		self::license( (array) $before );
	}

	/**
	 * A subscription changed.
	 *
	 * @param mixed $subscription Subscription.
	 */
	public static function on_subscription( $subscription ): void {
		if ( is_object( $subscription ) && method_exists( $subscription, 'get_customer_id' ) ) {
			Cache::bump( (int) $subscription->get_customer_id() );
		} elseif ( is_numeric( $subscription ) && function_exists( 'wcs_get_subscription' ) ) {
			$object = wcs_get_subscription( (int) $subscription );
			$object ? Cache::bump( (int) $object->get_customer_id() ) : null;
		}
	}

	/**
	 * An order changed status.
	 *
	 * @param mixed $order_id Order id.
	 */
	public static function on_order_id( $order_id ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;

		if ( $order ) {
			Cache::bump( (int) $order->get_customer_id() );
		}
	}

	/**
	 * A note was added to an order for the customer (woocommerce_new_customer_note gets an array with the order id).
	 *
	 * @param mixed $data Array with order_id and customer_note.
	 */
	public static function on_customer_note( $data ): void {
		$id = is_array( $data ) ? (int) ( $data['order_id'] ?? 0 ) : 0;

		if ( $id > 0 ) {
			self::on_order_id( $id );
		}
	}

	/**
	 * A user was created, edited or deleted (the e-mail address decides which licences are theirs).
	 *
	 * @param mixed $user_id User id.
	 */
	public static function on_user( $user_id ): void {
		Cache::bump( (int) $user_id );
	}

	/**
	 * The e-mail verification marker of beltoft-licenses changed, or a billing detail (country, company, address, VAT number): the price
	 * and VAT wording the cached pages carry follow the billing country.
	 *
	 * @param mixed $meta_id  Meta id.
	 * @param mixed $user_id  User id.
	 * @param mixed $meta_key Key.
	 */
	public static function on_user_meta( $meta_id, $user_id, $meta_key ): void {
		$key = (string) $meta_key;

		if ( 'beltoft_licenses_unverified_email' === $key || 0 === strpos( $key, 'billing_' ) || 0 === strpos( $key, 'shipping_' ) || 'is_vat_exempt' === $key ) {
			Cache::bump( (int) $user_id );
		}
	}

	/**
	 * Moves the version of the licence's customer and of the user whose address it carries.
	 *
	 * @param array<string, mixed> $license License row.
	 */
	private static function license( array $license ): void {
		$user_id = (int) ( $license['user_id'] ?? 0 );

		if ( $user_id > 0 ) {
			Cache::bump( $user_id );
		}

		$email = (string) ( $license['email'] ?? '' );

		if ( '' !== $email ) {
			$user = get_user_by( 'email', $email );

			if ( $user ) {
				Cache::bump( (int) $user->ID );
			}
		}
	}
}

<?php
/** Extra disk selector for a new-server classic checkout. @package BeltoftServices */

namespace BeltoftServices\Proxmox\Disk;

use BeltoftServices\Billing\CartFlow;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Backup\CartSwap;
use BeltoftServices\Proxmox\Vm\OsField;
use BeltoftServices\Proxmox\Vm\ProxmoxDriver;
use BeltoftServices\Usage\Rates;

defined( 'ABSPATH' ) || exit;

final class DiskField {
	public const AJAX = 'beltoft_services_disk_field';
	private const NONCE = 'beltoft-services-disk-field';
	private static int $server_swap_depth = 0;

	public static function register(): void {
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render' ) );
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'clean_orphan' ) );
		add_filter( 'beltoft_services_order_options', array( __CLASS__, 'order_options' ), 10, 3 );
		add_filter( 'beltoft_services_order_check', array( __CLASS__, 'order_check' ), 10, 4 );
		add_filter( 'beltoft_services_order_apply', array( __CLASS__, 'order_apply' ), 10, 3 );
	}

	/**
	 * Filter beltoft_services_order_options: the extra disk of a new server, with the sizes sold with a server of its billing.
	 *
	 * @param mixed $options   Options so far.
	 * @param mixed $kind      `server` or `database`.
	 * @param mixed $variation Plan variation id.
	 * @return array<int, mixed>
	 */
	public static function order_options( $options, $kind = '', $variation = 0 ): array {
		$options = is_array( $options ) ? $options : array();
		$plan    = 'server' === $kind ? wc_get_product( (int) $variation ) : null;

		if ( ! $plan instanceof \WC_Product_Variation ) {
			return $options;
		}

		$usage = Rates::is_usage( $plan );
		$sizes = self::sizes_for( $usage );

		if ( array() === $sizes ) {
			return $options;
		}

		$choices = array( array( 'value' => '0', 'label' => __( 'None', 'beltoft-services' ) ) );

		foreach ( $sizes as $id => $size ) {
			$numbers   = Product::plan( $size->get_parent_id(), $id );
			$choices[] = array( 'value' => (string) $id, 'label' => self::size_label( (int) $numbers['disk_gb'], $size, $usage ) );
		}

		// The classic step says under a pay-as-you-go server's add-ons that they are billed by the hour, like the server.
		$hint      = $usage ? \BeltoftServices\Usage\Breakdown::addon_note_text( false ) : '';
		$options[] = array( 'id' => 'disk', 'type' => 'select', 'label' => __( 'Extra disk', 'beltoft-services' ), 'hint' => $hint, 'choices' => $choices, 'order' => 40 );

		return $options;
	}

	/**
	 * Filter beltoft_services_order_apply: the disk, through the function the classic select's call runs (a size that is not sold with this
	 * server is refused by it).
	 *
	 * @param mixed $errors Refusals so far.
	 * @param mixed $kind   `server` or `database`.
	 * @param mixed $values The offered options' values.
	 * @return array<string, string>
	 */
	public static function order_apply( $errors, $kind = '', $values = array() ): array {
		$errors = is_array( $errors ) ? $errors : array();

		if ( 'server' !== $kind || ! is_array( $values ) ) {
			return $errors;
		}

		// No size is sold with this server: a disk line of an earlier try goes.
		if ( ! isset( $values['disk'] ) ) {
			self::choose( 0 );

			return $errors;
		}

		$raw = (string) $values['disk'];

		if ( self::problem( $raw, self::cart_server_usage() ) || ! self::choose( (int) $raw ) ) {
			$errors['disk'] = self::failed_text();
		}

		return $errors;
	}

	/**
	 * Filter beltoft_services_order_check: a size that is not sold with this server is refused before the cart is touched.
	 *
	 * @param mixed $errors    Refusals so far.
	 * @param mixed $kind      `server` or `database`.
	 * @param mixed $values    The offered options' values.
	 * @param mixed $variation Plan variation id.
	 * @return array<string, string>
	 */
	public static function order_check( $errors, $kind = '', $values = array(), $variation = 0 ): array {
		$errors = is_array( $errors ) ? $errors : array();
		$plan   = 'server' === $kind ? wc_get_product( (int) $variation ) : null;

		if ( $plan instanceof \WC_Product_Variation && is_array( $values ) && isset( $values['disk'] ) && self::problem( (string) $values['disk'], Rates::is_usage( $plan ) ) ) {
			$errors['disk'] = self::failed_text();
		}

		return $errors;
	}

	/**
	 * Whether a posted size is refused: not a number, or not sold with a server of this billing. None ('' or 0) is always fine.
	 *
	 * @param string $raw   Posted variation id.
	 * @param bool   $usage Pay as you go server.
	 */
	private static function problem( string $raw, bool $usage ): bool {
		if ( '' === $raw ) {
			return false;
		}

		return 1 !== preg_match( '/^[0-9]{1,12}$/D', $raw ) || ( 0 !== (int) $raw && ! isset( self::sizes_for( $usage )[ (int) $raw ] ) );
	}

	/**
	 * The classic select's words for a size it could not take.
	 */
	private static function failed_text(): string {
		return __( 'The extra disk could not be changed. Reload checkout and try again.', 'beltoft-services' );
	}

	/** The sole new server in the cart, independent of whether backups are offered. */
	public static function cart_server(): ?array {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! $cart || OsField::cart_is_existing_server() ) {
			return null;
		}
		$found = null;
		foreach ( $cart->get_cart() as $key => $item ) {
			$driver = Product::driver_for( (int) ( $item['product_id'] ?? 0 ) );
			if ( ! $driver || ProxmoxDriver::ID !== $driver->id() ) {
				continue;
			}
			if ( null !== $found || CartFlow::has_value( $item, CartFlow::BOUGHT_BEFORE ) ) {
				return null;
			}
			$found = array( 'key' => $key, 'item' => $item );
		}
		return $found;
	}

	/** Published, purchasable variations whose plan specifies a positive disk size: pay as you go ones, and subscriptions. */
	public static function sizes(): array {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 30, 'meta_key' => Product::META_DRIVER, 'meta_value' => DiskDriver::ID ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Service catalogue is small and bounded.
		$out = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product_Variable ) {
				continue;
			}
			// The children, not the available variations: WooCommerce hides a pay as you go variation (it has no price at checkout).
			foreach ( array_map( 'wc_get_product', $product->get_children() ) as $variation ) {
				if ( ! $variation instanceof \WC_Product_Variation || 'publish' !== $variation->get_status() ) {
					continue;
				}
				$plan = Product::plan( (int) $id, $variation->get_id() );
				$sold = Rates::is_usage( $variation ) || ( class_exists( '\\WC_Subscriptions_Product' ) && \WC_Subscriptions_Product::is_subscription( $variation ) );
				if ( $sold && $variation->is_purchasable() && $variation->is_in_stock() && (int) ( $plan['disk_gb'] ?? 0 ) > 0 ) {
					$out[ $variation->get_id() ] = $variation;
				}
			}
		}
		return $out;
	}

	/**
	 * The sizes sold with a server: those of the kind of the server (a pay as you go server gets pay as you go sizes, a monthly one
	 * monthly sizes), so no monthly subscription lands in a pay as you go order.
	 *
	 * @param bool $usage Whether the server is pay as you go.
	 * @return array<int, \WC_Product_Variation> Variation id => variation.
	 */
	public static function sizes_for( bool $usage ): array {
		return array_filter( self::sizes(), static fn( $variation ) => Rates::is_usage( $variation ) === $usage );
	}

	/**
	 * Is the new server of the cart pay as you go?
	 */
	public static function cart_server_usage(): bool {
		$server = self::cart_server();

		return null !== $server && Rates::is_usage( (int) ( $server['item']['variation_id'] ?? 0 ) );
	}

	/** The variation id of the chosen extra disk, 0 for none. */
	public static function selected_variation(): int {
		$key = self::selected_key();

		return '' === $key ? 0 : (int) ( WC()->cart->get_cart()[ $key ]['variation_id'] ?? 0 );
	}

	private static function selected_key(): string {
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $key => $item ) {
			if ( 'cart_server' === ( $item['beltoft_services_disk_for'] ?? null ) ) {
				return (string) $key;
			}
		}
		return '';
	}

	public static function render(): void {
		if ( ! self::cart_server() || ! self::sizes_for( self::cart_server_usage() ) ) {
			return;
		}
		$usage = self::cart_server_usage();
		$key = self::selected_key();
		$selected = $key ? (int) ( WC()->cart->get_cart()[ $key ]['variation_id'] ?? 0 ) : 0;
		echo '<p class="form-row form-row-wide beltoft-services-disk-field"><label for="beltoft_services_disk_size">' . esc_html__( 'Extra disk', 'beltoft-services' ) . '</label>';
		echo '<select id="beltoft_services_disk_size" data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '"><option value="0">' . esc_html__( 'None', 'beltoft-services' ) . '</option>';
		foreach ( self::sizes_for( $usage ) as $id => $variation ) {
			$plan = Product::plan( $variation->get_parent_id(), $id );
			$label = self::size_label( (int) $plan['disk_gb'], $variation, (bool) $usage );
			echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $selected, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * The text of one size in the select: "10 GB: +€4 per month incl. VAT, billed by the hour" (pay as you go) or "10 GB: €5 per month excluding VAT".
	 * The figure is in the shop's tax display and the words say which.
	 *
	 * @param int                   $gb        Size.
	 * @param \WC_Product_Variation $variation Size variation.
	 * @param bool                  $usage     The server is pay as you go.
	 */
	public static function size_label( int $gb, \WC_Product_Variation $variation, bool $usage ): string {
		if ( $usage ) {
			$rates = (array) Rates::for_usage( $variation );

			return sprintf( '%d GB: %s %s', $gb, Rates::plus_per_month( (float) ( $rates['cap'] ?? 0 ), $variation ), 'incl' === \BeltoftServices\Billing\TaxNote::display() ? __( 'incl. VAT, billed by the hour', 'beltoft-services' ) : __( 'excl. VAT, billed by the hour', 'beltoft-services' ) );
		}

		$period = class_exists( '\\WC_Subscriptions_Product' ) && function_exists( 'wcs_get_subscription_period_strings' ) && \WC_Subscriptions_Product::is_subscription( $variation )
			? (string) wcs_get_subscription_period_strings( max( 1, (int) \WC_Subscriptions_Product::get_interval( $variation ) ), (string) \WC_Subscriptions_Product::get_period( $variation ) )
			: '';

		return sprintf( '%d GB: %s', $gb, \BeltoftServices\Proxmox\Vm\ServerPicker::price_text( (float) wc_get_price_excluding_tax( $variation ), $period, $variation ) );
	}

	public static function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || ! self::cart_server() || ! self::sizes_for( self::cart_server_usage() ) ) {
			return;
		}
		CartSwap::enqueue();
		wp_enqueue_script( 'beltoft-services-disk-field', plugins_url( 'assets/disk-field.js', BELTOFT_SERVICES_FILE ), array( 'jquery', 'beltoft-services-status', 'beltoft-services-cart-swap' ), \BeltoftServices\Assets::version( 'assets/disk-field.js' ), true );
		wp_localize_script( 'beltoft-services-disk-field', 'beltoftServicesDiskField', array( 'url' => \WC_AJAX::get_endpoint( self::AJAX ), 'failed' => __( 'The extra disk could not be changed. Reload checkout and try again.', 'beltoft-services' ) ) );
	}

	public static function ajax(): void {
		$answer = CartSwap::answer(
			self::NONCE,
			static function (): array {
				// The disk and, when the box is on the page, the backups choice: both are applied (CartSwap).
				$raw  = $_POST['disk'] ?? $_POST['variation_id'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in CartSwap::answer().
				$disk = null === $raw ? null : absint( wp_unslash( $raw ) );
				$with = isset( $_POST['with'] ) ? '1' === sanitize_text_field( wp_unslash( $_POST['with'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in CartSwap::answer().

				return CartSwap::apply( $with, $disk );
			}
		);

		wp_send_json( $answer[0], $answer[1] );
	}

	public static function choose( int $variation_id ): bool {
		$cart = WC()->cart;
		if ( ! $cart || ! self::cart_server() ) {
			return false;
		}
		$variation = 0 === $variation_id ? null : ( self::sizes_for( self::cart_server_usage() )[ $variation_id ] ?? false );
		if ( false === $variation ) {
			return false;
		}
		$key = self::selected_key();
		if ( null === $variation ) {
			if ( $key ) {
				$cart->remove_cart_item( $key );
			}
			return true;
		}
		if ( $key && self::selected_variation() === $variation_id ) {
			return true; // Already chosen: a resent choice changes nothing.
		}
		$attributes = array();
		foreach ( $variation->get_attributes() as $name => $value ) {
			$attributes[ 'attribute_' . $name ] = $value;
		}
		$added = $cart->add_to_cart( $variation->get_parent_id(), 1, $variation_id, $attributes, array( 'beltoft_services_disk_for' => 'cart_server' ) );
		if ( $added && $key ) {
			$cart->remove_cart_item( $key );
		}
		return (bool) $added;
	}

	/** Keep an attached disk while a server cart line is being replaced. */
	public static function during_server_swap( callable $swap ): bool {
		self::$server_swap_depth++;
		try {
			return (bool) $swap();
		} finally {
			self::$server_swap_depth--;
			if ( 0 === self::$server_swap_depth ) {
				self::clean_orphan();
			}
		}
	}

	/** Checkout's one-item cart rule must leave the attached disk during this replacement. Public for a theme's own cart rule: no caller in this plugin. */
	public static function server_swap_in_progress(): bool {
		return self::$server_swap_depth > 0;
	}

	/** A removed server must not leave an unprovisionable disk in the cart. */
	public static function clean_orphan(): void {
		if ( self::$server_swap_depth > 0 ) {
			return;
		}
		if ( self::cart_server() ) {
			return;
		}
		$key = self::selected_key();
		if ( $key && WC()->cart ) {
			WC()->cart->remove_cart_item( $key );
		}
	}
}

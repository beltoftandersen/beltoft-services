<?php
/**
 * Billing in the v2 dashboard: the subscription list and the page of one subscription.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\SubscriptionPages;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Billing\SubscriptionNames;
use BeltoftServices\Usage\Account as UsageAccount;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from what the classic templates read: SubscriptionPages::groups() and ::row() for the list, the subscription's own
 * getters and wcs_get_all_user_actions_for_subscription() for the page. The static part holds what only a write changes; the live part holds
 * the actions (their links carry a nonce), the auto-renew switch, the line links and the usage.
 */
final class Subs {

	/**
	 * The customer's subscription, or null when it is not theirs (or does not exist, or is in the trash).
	 *
	 * @param int    $user_id Customer.
	 * @param string $id      Subscription id from the route.
	 */
	public static function owned( int $user_id, string $id ): ?\WC_Subscription {
		$sub = function_exists( 'wcs_get_subscription' ) && ctype_digit( $id ) ? wcs_get_subscription( (int) $id ) : null;

		return $sub instanceof \WC_Subscription && 'trash' !== $sub->get_status() && $user_id > 0 && (int) $sub->get_user_id() === $user_id ? $sub : null;
	}

	/**
	 * A date as the classic page prints it in full.
	 *
	 * @param int $time Timestamp.
	 */
	private static function date( int $time ): string {
		return $time > 0 ? wp_date( (string) get_option( 'date_format' ), $time ) : '';
	}

	/**
	 * One row of the list.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 * @return array<string, string>
	 */
	public static function row( \WC_Subscription $sub ): array {
		$row = (array) self::shown( $sub, static fn() => SubscriptionPages::row( $sub ) );

		return array(
			'id'     => (string) $sub->get_id(),
			'route'  => 'billing/subscriptions/' . $sub->get_id(),
			'url'    => (string) $row['url'],
			'name'   => Text::plain_text( $row['name'] ),
			'sub'    => Text::plain_text( $row['sub'] ),
			'status' => Text::plain_text( $row['status'] ),
			'tone'   => (string) $row['tone'],
			'price'  => Text::plain_text( $row['price'] ),
			'note'   => Text::plain_text( $row['note'] ),
			'ended'  => '' !== $row['ended'],
		);
	}

	/**
	 * The list: live subscriptions, then the ended ones (the pay as you go account is the usage card, not a row).
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function listing( int $user_id ): array {
		$groups = SubscriptionPages::groups( $user_id );

		return array(
			'rows'  => array_map( array( __CLASS__, 'row' ), $groups['live'] ),
			'ended' => array_map( array( __CLASS__, 'row' ), $groups['ended'] ),
			'payg'  => null !== UsageAccount::for_user( $user_id ),
		);
	}

	/**
	 * The item lines of a subscription or an order, as the classic totals table prints them.
	 *
	 * @param \WC_Abstract_Order $order Subscription or order.
	 * @return array<int, array<string, mixed>>
	 */
	public static function lines( \WC_Abstract_Order $order ): array {
		return (array) self::shown( $order, static fn() => self::lines_of( $order ) );
	}

	/**
	 * The item lines, in the display of prices in force.
	 *
	 * @param \WC_Abstract_Order $order Subscription or order.
	 * @return array<int, array<string, mixed>>
	 */
	private static function lines_of( \WC_Abstract_Order $order ): array {
		$lines = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's hook.
				continue;
			}

			$meta = array();

			foreach ( $item->get_formatted_meta_data() as $entry ) {
				$meta[] = array( 'key' => Text::plain_text( (string) $entry->display_key ), 'value' => Text::plain_text( (string) $entry->display_value ) );
			}

			$lines[] = array(
				'id'    => (int) $item_id,
				'name'  => Text::plain_text( (string) apply_filters( 'woocommerce_order_item_name', self::line_name( $item ), $item, false ) ), // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's hook.
				'qty'   => (int) $item->get_quantity(),
				'meta'  => $meta,
				'total' => Text::plain_text( (string) $order->get_formatted_line_subtotal( $item ) ),
			);
		}

		return $lines;
	}

	/**
	 * How the subscription is paid, with the gateway's own title (in the language of the page) as the overview does; WooCommerce Subscriptions'
	 * "Via ..." text only when there is no gateway.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 */
	private static function payment_text( \WC_Subscription $sub ): string {
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$gateway  = $gateways[ (string) $sub->get_payment_method() ] ?? null;

		if ( $gateway instanceof \WC_Payment_Gateway && '' !== trim( wp_strip_all_tags( (string) $gateway->get_title() ) ) ) {
			return trim( wp_strip_all_tags( (string) $gateway->get_title() ) );
		}

		// No gateway: a manual renewal. WooCommerce Subscriptions' own text capitalises the second word ("Via Manual Renewal"); this line does not.
		if ( $sub->is_manual() ) {
			return __( 'Via manual renewal', 'beltoft-services' );
		}

		return (string) $sub->get_payment_method_to_display( 'customer' );
	}

	/**
	 * The name of an item line in the language of the page: the words of the order and cart lines, else the product's own (translated)
	 * title for a product without variations, else the name stored with the order (which is in the language it was bought in).
	 *
	 * @param \WC_Order_Item $item Item.
	 */
	private static function line_name( \WC_Order_Item $item ): string {
		$name = \BeltoftServices\LineNames::display_name( $item );

		if ( $item instanceof \WC_Order_Item_Product && $name === (string) $item->get_name() ) {
			$product = $item->get_product();

			if ( $product instanceof \WC_Product && ! $product instanceof \WC_Product_Variation && '' !== $product->get_name() ) {
				return $product->get_name();
			}
		}

		return $name;
	}

	/**
	 * The totals rows (label, value) of a subscription or an order.
	 *
	 * @param array<string, array<string, string>> $totals The rows of get_order_item_totals().
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function totals( array $totals ): array {
		$out = array();

		foreach ( $totals as $row ) {
			// The tax name is stored with the order in the language it was bought in: the word VAT is written in the language of the page.
			$label = (string) preg_replace( '/\bVAT\b/', __( 'VAT', 'beltoft-services' ), (string) ( $row['label'] ?? '' ) );
			// The value of a total can say "(includes 3,13 € VAT 25%)" with the stored rate name: the shop's own rate label filter writes it in the page's language.
			$value = (string) preg_replace_callback(
				'/\bVAT\s+\d+(?:[.,]\d+)?\s?%/u',
				static fn( array $m ): string => (string) apply_filters( 'woocommerce_rate_label', $m[0] ), // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's hook.
				(string) ( $row['value'] ?? '' )
			);
			$out[] = array( 'label' => Text::plain_text( $label ), 'value' => Text::plain_text( $value ) );
		}

		return $out;
	}

	/**
	 * The notes the shop left for the customer.
	 *
	 * @param \WC_Abstract_Order $order Subscription or order.
	 * @return array<int, array{date: string, text: string}>
	 */
	public static function notes( \WC_Abstract_Order $order ): array {
		$out = array();

		foreach ( (array) $order->get_customer_order_notes() as $note ) {
			$out[] = array(
				'date' => wp_date( (string) get_option( 'date_format' ), (int) strtotime( (string) $note->comment_date_gmt . ' UTC' ) ),
				'text' => Text::plain_text( (string) $note->comment_content ),
			);
		}

		return $out;
	}

	/**
	 * The address lines of an order or subscription (billing, shipping when the order ships), as the classic customer details print them.
	 *
	 * @param \WC_Abstract_Order $order Subscription or order.
	 * @return array<string, array<int, string>>
	 */
	public static function addresses( \WC_Abstract_Order $order ): array {
		$out  = array( 'billing' => self::address_lines( (string) $order->get_formatted_billing_address( '' ) ) );
		$more = array_filter( array( (string) $order->get_billing_phone(), (string) $order->get_billing_email() ) );

		$out['billing'] = array_merge( $out['billing'], array_map( array( Text::class, 'plain_text' ), $more ) );

		if ( ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() ) {
			$out['shipping'] = self::address_lines( (string) $order->get_formatted_shipping_address( '' ) );
		}

		return $out;
	}

	/**
	 * A formatted address (lines joined by <br/>) as plain lines.
	 *
	 * @param string $html Address.
	 * @return array<int, string>
	 */
	public static function address_lines( string $html ): array {
		$lines = preg_split( '/<br\s*\/?>/i', $html ) ?: array();

		return array_values( array_filter( array_map( static fn( string $line ): string => trim( Text::plain_text( $line ) ), $lines ), static fn( string $line ): bool => '' !== $line ) );
	}

	/**
	 * The dates the classic details table lists, in full.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 * @return array<int, array{label: string, value: string}>
	 */
	private static function dates( \WC_Subscription $sub ): array {
		// phpcs:disable WordPress.WP.I18n.TextDomainMismatch,WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce Subscriptions' own sentences and hook.
		$types = apply_filters(
			'wcs_subscription_details_table_dates_to_display',
			array(
				'start_date'              => _x( 'Start date', 'customer subscription table header', 'woocommerce-subscriptions' ),
				'last_order_date_created' => _x( 'Last order date', 'customer subscription table header', 'woocommerce-subscriptions' ),
				'next_payment'            => _x( 'Next payment date', 'customer subscription table header', 'woocommerce-subscriptions' ),
				'end'                     => _x( 'End date', 'customer subscription table header', 'woocommerce-subscriptions' ),
				'trial_end'               => _x( 'Trial end date', 'customer subscription table header', 'woocommerce-subscriptions' ),
			),
			$sub
		);
		// phpcs:enable
		$out = array();

		foreach ( (array) $types as $type => $label ) {
			$time = (int) $sub->get_time( (string) $type, 'gmt' );

			if ( $time > 0 ) {
				$out[] = array( 'label' => Text::plain_text( (string) $label ), 'value' => self::date( $time ) );
			}
		}

		return $out;
	}

	/**
	 * The orders of a subscription (the first one, the renewals and the switches), newest first, as the related orders table lists them.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 * @return array<int, array<string, mixed>>
	 */
	private static function related( \WC_Subscription $sub ): array {
		$out = array();

		foreach ( array_slice( array_values( (array) $sub->get_related_orders( 'ids', array( 'parent', 'renewal', 'switch' ) ) ), 0, 100 ) as $id ) {
			$order = wc_get_order( (int) $id );

			// Only an order of the subscription's own customer (one moved to another customer by hand is not shown here).
			if ( $order instanceof \WC_Order && (int) $order->get_customer_id() === (int) $sub->get_user_id() ) {
				$out[] = Orders::row( $order );
			}
		}

		return $out;
	}

	/**
	 * The page of one subscription: what only a write changes.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 * @return array<string, mixed>
	 */
	public static function detail( \WC_Subscription $sub ): array {
		$names  = SubscriptionNames::names( $sub );
		$payg   = UsageAccount::is_account( $sub );
		$status = $sub->get_status();
		$ended  = in_array( $status, SubscriptionPages::ENDED, true );
		$when   = (int) $sub->get_time( 'end', 'gmt' );
		$when   = $when > 0 ? $when : (int) $sub->get_time( 'cancelled', 'gmt' );
		$totals = (array) self::shown( $sub, static fn() => $sub->get_order_item_totals() );

		unset( $totals['payment_method'] ); // The payment method is a line of the details.

		return array(
			'id'       => $sub->get_id(),
			'number'   => (string) $sub->get_order_number(),
			'name'     => Text::plain_text( '' !== $names ? $names : __( 'Pay as you go account', 'beltoft-services' ) ),
			'status'   => Text::plain_text( wcs_get_subscription_status_name( $status ) ),
			'tone'     => SubscriptionPages::tone( $status ),
			'ended'    => $ended ? ( $when > 0 ? sprintf( /* translators: %s: date. */ __( 'This subscription ended on %s.', 'beltoft-services' ), self::date( $when ) ) : __( 'This subscription has ended.', 'beltoft-services' ) ) : '',
			'payg'     => $payg,
			'dates'    => self::dates( $sub ),
			'payment'  => $sub->get_time( 'next_payment' ) > 0 ? Text::plain_text( self::payment_text( $sub ) ) : '',
			'lines'    => $payg ? array() : self::lines( $sub ),
			'totals'   => $payg ? array() : self::totals( $totals ),
			'notes'    => self::notes( $sub ),
			'related'  => self::related( $sub ),
			'address'  => self::addresses( $sub ),
			'classic'  => (string) $sub->get_view_order_url(),
		);
	}

	/**
	 * Runs a callback in the display of prices (with or without VAT) the classic pages show for this order or subscription. The classic
	 * page decides it from the request (the site's currency plugin: what the order was charged, the customer's own tax situation); the
	 * dashboard's data call is not a page, so it would show the shop's stored display. An order that carries tax shows prices with it.
	 *
	 * @param \WC_Abstract_Order $order Order or subscription.
	 * @param callable          $fn    Callback.
	 * @return mixed
	 */
	public static function shown( \WC_Abstract_Order $order, callable $fn ) {
		if ( ! wc_tax_enabled() ) {
			return $fn();
		}

		$mode  = (float) $order->get_total_tax() > 0 ? 'incl' : 'excl';
		$force = static fn() => $mode;

		add_filter( 'pre_option_woocommerce_tax_display_cart', $force, 5 );
		add_filter( 'pre_option_woocommerce_tax_display_shop', $force, 5 );

		try {
			return $fn();
		} finally {
			remove_filter( 'pre_option_woocommerce_tax_display_cart', $force, 5 );
			remove_filter( 'pre_option_woocommerce_tax_display_shop', $force, 5 );
		}
	}

	/**
	 * A link as a plain address: WooCommerce hands out some links escaped for HTML (&amp;), which a request must not carry.
	 *
	 * @param string $url Link.
	 */
	public static function url( string $url ): string {
		return html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * The classic way an action is carried out: a link of the status handler (a nonce in a plain request) is followed in place; anything else
	 * (the cart, the checkout, the payment method form) is a page of its own.
	 *
	 * @param string $url Action link.
	 */
	public static function mode( string $url ): string {
		return false !== strpos( $url, 'change_subscription_to=' ) ? 'get' : 'open';
	}

	/**
	 * The live part of a subscription page: what the customer may do now, with the links WooCommerce Subscriptions gives (each carries a
	 * nonce that follows the subscription's status), the auto-renew switch, the line links and the usage of a pay as you go account.
	 *
	 * @param \WC_Subscription $sub     Subscription.
	 * @param int              $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function live( \WC_Subscription $sub, int $user_id ): array {
		$actions = array();

		foreach ( wcs_get_all_user_actions_for_subscription( $sub, $user_id ) as $key => $action ) {
			if ( empty( $action['url'] ) ) {
				continue;
			}

			$actions[] = array(
				'key'   => sanitize_key( (string) $key ),
				'label' => Text::plain_text( (string) ( $action['name'] ?? '' ) ),
				'url'   => self::url( (string) $action['url'] ),
				'mode'  => self::mode( self::url( (string) $action['url'] ) ),
			);
		}

		return array(
			'actions' => $actions,
			'renew'   => self::toggle( $sub, $user_id ),
			'items'   => self::item_links( $sub ),
			'related' => Orders::actions_of( self::related( $sub ), $sub ),
			'usage'   => UsageAccount::is_account( $sub ) ? Usage::block( $user_id, true ) : null,
		);
	}

	/**
	 * The auto-renew switch as the classic details table draws it: shown when the customer may toggle it, with the nonce of the
	 * admin-ajax call the switch makes.
	 *
	 * @param \WC_Subscription $sub     Subscription.
	 * @param int              $user_id Customer.
	 * @return array<string, mixed>|null
	 */
	private static function toggle( \WC_Subscription $sub, int $user_id ): ?array {
		if ( ! class_exists( '\WCS_My_Account_Auto_Renew_Toggle' ) || ! \WCS_My_Account_Auto_Renew_Toggle::can_user_toggle_auto_renewal( $sub, $user_id ) ) {
			return null;
		}

		return array(
			'on'      => ! $sub->is_manual(),
			'id'      => $sub->get_id(),
			'nonce'   => wp_create_nonce( 'toggle-auto-renew-' . $sub->get_id() ),
			'url'     => admin_url( 'admin-ajax.php' ),
			// Turning it on needs a payment method (the classic switch does nothing without one).
			'can_on'  => $sub->is_manual() ? (bool) wc_get_payment_gateway_by_order( $sub ) : true,
		);
	}

	/**
	 * The links of the lines: remove (a request with a nonce) and the switch link, by line id.
	 *
	 * @param \WC_Subscription $sub Subscription.
	 * @return array<int, array<string, string>>
	 */
	private static function item_links( \WC_Subscription $sub ): array {
		$out    = array();
		$remove = function_exists( 'wcs_can_items_be_removed' ) && wcs_can_items_be_removed( $sub ) && class_exists( '\WCS_Remove_Item' );

		foreach ( $sub->get_items() as $item_id => $item ) {
			$entry = array( 'remove' => '', 'switch' => '', 'switch_text' => '' );

			if ( $remove && wcs_can_item_be_removed( $item, $sub ) ) {
				$entry['remove'] = self::url( (string) \WCS_Remove_Item::get_remove_url( $sub->get_id(), $item_id ) );
			}

			if ( class_exists( '\WC_Subscriptions_Switcher' ) && 'shop_subscription' === $sub->get_type() && \WC_Subscriptions_Switcher::can_item_be_switched_by_user( $item, $sub ) ) {
				$entry['switch']      = self::url( (string) \WC_Subscriptions_Switcher::get_switch_url( $item_id, $item, $sub ) );
				$entry['switch_text'] = Text::plain_text( (string) apply_filters( 'woocommerce_subscriptions_switch_link_text', get_option( \WC_Subscriptions_Admin::$option_prefix . '_switch_button_text', __( 'Switch', 'woocommerce-subscriptions' ) ), $item_id, $item, $sub ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch,WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce Subscriptions' own text and hook.
			}

			if ( '' !== $entry['remove'] || '' !== $entry['switch'] ) {
				$out[ (int) $item_id ] = $entry;
			}
		}

		return $out;
	}
}

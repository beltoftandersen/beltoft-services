<?php
/**
 * The Billing area of the v2 dashboard: subscriptions, orders, payment methods, addresses and credit, with the page of one subscription and
 * of one order.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\Billing;
use BeltoftServices\Account\V2\View;

defined( 'ABSPATH' ) || exit;

/**
 * Routes: billing (the first tab), billing/<tab>, billing/subscriptions/<id> and billing/orders/<id>. Every value comes from the functions the
 * classic pages read (Subs, Orders, Methods, Addresses, Credit, Usage). build() holds what only a write changes and calls no outside system;
 * live() holds what carries a nonce (the actions of a subscription or an order, the delete and default links of a card, the nonce of a form)
 * and what changes without a write the cache hears (the usage estimate, the credit wallet, the saved cards, the invoices).
 */
final class Views implements View {

	/**
	 * The first part of every address of the area.
	 */
	public const SEGMENT = 'billing';

	/**
	 * The tabs, as slug => the classic endpoint (the classic Billing tab bar's own keys).
	 */
	public const TABS = array(
		'subscriptions'   => 'subscriptions',
		'orders'          => 'orders',
		'payment-methods' => 'payment-methods',
		'addresses'       => 'edit-address',
		'credit'          => 'credit',
	);

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter(
			'beltoft_services_v2_views',
			static function ( $views ) {
				$views   = is_array( $views ) ? $views : array();
				$views[] = new self();

				return $views;
			},
			10
		);
		// The address pane holds the values of the form: it is built again after any change of an address (the classic form, an admin).
		add_action( 'woocommerce_customer_save_address', array( __CLASS__, 'address_changed' ), 10, 1 );
		add_action( 'updated_user_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'added_user_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		// The order list is built again when an order is made or saved (a new order starts as pending: no status change is heard).
		add_action( 'woocommerce_new_order', array( __CLASS__, 'order_saved' ), 10, 1 );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'order_saved' ), 10, 1 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 65 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 35 );
	}

	/**
	 * An address was saved: the customer's address pane is built again.
	 *
	 * @param mixed $user_id Customer.
	 */
	public static function address_changed( $user_id ): void {
		\BeltoftServices\Account\V2\Cache::bump( (int) $user_id );
	}

	/**
	 * An order was made or saved: its customer's lists are built again.
	 *
	 * @param mixed $order_id Order id.
	 */
	public static function order_saved( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( $order && (int) $order->get_customer_id() > 0 ) {
			\BeltoftServices\Account\V2\Cache::bump( (int) $order->get_customer_id() );
		}
	}

	/**
	 * A billing or shipping field of a customer changed.
	 *
	 * @param mixed $meta_id  Meta id.
	 * @param mixed $user_id  Customer.
	 * @param mixed $meta_key Key.
	 */
	public static function meta_changed( $meta_id, $user_id, $meta_key ): void {
		if ( is_string( $meta_key ) && ( 0 === strpos( $meta_key, 'billing_' ) || 0 === strpos( $meta_key, 'shipping_' ) ) ) {
			\BeltoftServices\Account\V2\Cache::bump( (int) $user_id );
		}
	}

	/**
	 * The scripts of the area: the decisions, the page, the other tabs. They use what the server page shares, so they come after it.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/embed-logic.js', 'assets/v2/bill-logic.js', 'assets/v2/billing.js', 'assets/v2/bill-tabs.js' ) );
	}

	/**
	 * The words of the area that are not in its data (the menu and the frame).
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + Words::shell();
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the shop's account endpoints of billing: orders, one order, subscriptions, one
	 * subscription, payment methods, addresses, credit and the gift card page. Endpoints that do something (add, delete or default card, pay
	 * for an order, change a subscription's payment method) are not answered: WooCommerce keeps them.
	 *
	 * @param mixed $route Route so far.
	 * @param mixed $key   Endpoint key.
	 * @param mixed $value Value after the endpoint.
	 * @param mixed $user  Customer.
	 */
	public static function classic_route( $route, $key = '', $value = '', $user = 0 ): string {
		if ( '' !== (string) $route ) {
			return (string) $route;
		}

		$value = trim( (string) $value, '/' );
		$user  = (int) $user;
		$base  = self::SEGMENT . '/';

		switch ( (string) $key ) {
			case 'subscriptions':
				return '' === $value ? $base . 'subscriptions' : '';
			case 'view-subscription':
				return ctype_digit( $value ) && null !== Subs::owned( $user, $value ) ? $base . 'subscriptions/' . $value : '';
			case 'orders':
				if ( '' === $value || '1' === $value ) {
					return $base . 'orders';
				}

				return 1 === preg_match( '/^(?:[2-9]|[1-9][0-9]{1,3})$/D', $value ) ? $base . 'orders/p' . $value : '';
			case 'view-order':
				return ctype_digit( $value ) && null !== Orders::owned( $user, $value ) ? $base . 'orders/' . $value : '';
			case 'payment-methods':
				return '' === $value ? $base . 'payment-methods' : '';
			case 'add-payment-method':
				// The card form of the payment provider is drawn inside the dashboard (a frame, see Methods::add_url()).
				return '' === $value && '' !== Methods::add_url() ? $base . 'payment-methods/add' : '';
			case 'edit-address':
				return in_array( $value, array( '', 'billing', 'shipping' ), true ) ? $base . 'addresses' : '';
			case 'credit':
			case 'gift-cards':
				return '' === $value && Credit::active() ? $base . 'credit' : '';
		}

		return '';
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || self::SEGMENT !== $segments[0] ) {
			return null;
		}

		$count = count( $segments );

		if ( 1 === $count ) {
			return array( 'name' => 'billing', 'arg' => '' );
		}

		if ( ! isset( self::TABS[ $segments[1] ] ) ) {
			return null;
		}

		if ( 2 === $count ) {
			return array( 'name' => 'billing', 'arg' => (string) $segments[1] );
		}

		// billing/orders/p2: the second page of the order list (the arg is "orders:2").
		if ( 3 === $count && 'orders' === $segments[1] && 1 === preg_match( '/^p([2-9]|[1-9][0-9]{1,3})$/D', (string) $segments[2], $page ) ) {
			return array( 'name' => 'billing', 'arg' => 'orders:' . $page[1] );
		}

		// billing/payment-methods/add: the card form of the payment provider.
		if ( 3 === $count && 'payment-methods' === $segments[1] && 'add' === $segments[2] ) {
			return array( 'name' => 'billing_add_card', 'arg' => '' );
		}

		if ( 3 === $count && ctype_digit( (string) $segments[2] ) ) {
			if ( 'subscriptions' === $segments[1] ) {
				return array( 'name' => 'billing_subscription', 'arg' => (string) $segments[2] );
			}

			if ( 'orders' === $segments[1] ) {
				return array( 'name' => 'billing_order', 'arg' => (string) $segments[2] );
			}
		}

		return null;
	}

	/**
	 * The owner check, before the cache is asked: a tab is the customer's own; a subscription or an order must belong to the customer.
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		if ( 'billing_subscription' === $name ) {
			return null !== Subs::owned( $user_id, $arg );
		}

		if ( 'billing_order' === $name ) {
			return null !== Orders::owned( $user_id, $arg );
		}

		if ( 'billing_add_card' === $name ) {
			return '' !== Methods::add_url();
		}

		return 'credit' !== $arg || Credit::active();
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => __( 'Billing', 'beltoft-services' ), 'route' => self::SEGMENT, 'order' => 130, 'icon' => 'M3 6h18v12H3zM3 10h18M7 15h4' ) );
	}

	/**
	 * The tabs of the customer: the classic Billing tab bar's list (the pages the customer has), with the classic address of each.
	 *
	 * @return array<int, array{slug: string, title: string, classic: string}>
	 */
	private static function tabs( int $user_id ): array {
		$by_endpoint = array_flip( self::TABS );
		$tabs        = array();

		foreach ( Billing::tabs() as $tab ) {
			if ( isset( $by_endpoint[ $tab['endpoint'] ] ) ) {
				$tabs[] = array( 'slug' => $by_endpoint[ $tab['endpoint'] ], 'title' => (string) $tab['label'], 'classic' => (string) $tab['url'] );
			}
		}

		// WooCommerce Subscriptions adds its menu item only on the account page itself, not in the dashboard's data call: a customer with a
		// subscription has the tab all the same.
		$slugs = array_column( $tabs, 'slug' );

		if ( ! in_array( 'subscriptions', $slugs, true ) && function_exists( 'wcs_user_has_subscription' ) && wcs_user_has_subscription( $user_id ) ) {
			array_unshift( $tabs, array( 'slug' => 'subscriptions', 'title' => __( 'Subscriptions', 'beltoft-services' ), 'classic' => (string) wc_get_account_endpoint_url( 'subscriptions' ) ) );
		}

		return $tabs;
	}

	/**
	 * Runs a callback with the shop's request in the language of the answer, so the links WooCommerce gives (checkout, cart, account
	 * endpoints) are the pages of that language, as on the classic page. The site's language plugin does it: the filter
	 * beltoft_services_language_runner gives a callable function ( string $language, callable $fn ) that returns what the callback
	 * returns and puts the language back, also when the callback throws. With no runner the callback runs as it is.
	 *
	 * @param callable $fn Callback.
	 * @return mixed
	 */
	private static function in_language( callable $fn ) {
		/**
		 * The runner that puts the request in a language for the length of a callback.
		 *
		 * @param callable|null $runner function ( string $language, callable $fn ): mixed.
		 */
		$runner = apply_filters( 'beltoft_services_language_runner', null );

		if ( ! is_callable( $runner ) ) {
			return $fn();
		}

		return $runner( strtolower( substr( determine_locale(), 0, 2 ) ), $fn );
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		return self::in_language( fn() => $this->built( $user_id, $name, $arg ) );
	}

	/**
	 * The static part.
	 *
	 * @param int    $user_id Customer.
	 * @param string $name    View.
	 * @param string $arg     Argument.
	 * @return array<string, mixed>|null
	 */
	private function built( int $user_id, string $name, string $arg ): ?array {
		$words = Words::data();

		if ( 'billing_subscription' === $name ) {
			$sub = Subs::owned( $user_id, $arg );

			return $sub ? array( 'kind' => 'subscription', 't' => $words ) + Subs::detail( $sub ) : null;
		}

		if ( 'billing_order' === $name ) {
			$order = Orders::owned( $user_id, $arg );

			return $order ? array( 'kind' => 'order', 't' => $words ) + Orders::detail( $order ) : null;
		}

		if ( 'billing_add_card' === $name ) {
			return array( 'kind' => 'add_card', 'embed' => Methods::add_url(), 't' => $words );
		}

		$tabs = self::tabs( $user_id );
		$page = 1;

		if ( 0 === strpos( $arg, 'orders:' ) ) {
			$page = (int) substr( $arg, 7 );
			$arg  = 'orders';
		}

		$tab  = '' !== $arg ? $arg : (string) ( $tabs[0]['slug'] ?? 'subscriptions' );
		$pane = array();

		if ( 'subscriptions' === $tab ) {
			$pane = Subs::listing( $user_id );
		} elseif ( 'orders' === $tab ) {
			$pane = Orders::listing( $user_id, $page );
		} elseif ( 'addresses' === $tab ) {
			$pane = Addresses::pane( $user_id );
		}

		return array(
			'kind' => 'tab',
			'tab'  => $tab,
			'tabs' => $tabs,
			'pane' => $pane,
			't'    => $words,
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		return self::in_language( fn() => $this->lived( $user_id, $name, $arg, $static ) );
	}

	/**
	 * The live part.
	 *
	 * @param int                  $user_id Customer.
	 * @param string               $name    View.
	 * @param string               $arg     Argument.
	 * @param array<string, mixed> $static  The static part.
	 * @return array<string, mixed>
	 */
	private function lived( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'billing_subscription' === $name ) {
			$sub = Subs::owned( $user_id, $arg );

			return $sub ? Subs::live( $sub, $user_id ) : array();
		}

		if ( 'billing_order' === $name ) {
			$order = Orders::owned( $user_id, $arg );

			return $order ? Orders::live( $order ) : array();
		}

		switch ( (string) ( $static['tab'] ?? '' ) ) {
			case 'subscriptions':
				return array( 'usage' => Usage::block( $user_id, false ) );
			case 'orders':
				// The ids come from the cached list: an order that is no longer the customer's is left out.
				return array( 'actions' => Orders::actions_of( array_values( array_filter( (array) ( $static['pane']['rows'] ?? array() ), static fn( $row ) => is_array( $row ) && null !== Orders::owned( $user_id, (string) ( $row['id'] ?? '' ) ) ) ) ) );
			case 'payment-methods':
				return Methods::live( $user_id );
			case 'addresses':
				return Addresses::live( $user_id );
			case 'credit':
				return Credit::live( $user_id );
		}

		return array();
	}
}

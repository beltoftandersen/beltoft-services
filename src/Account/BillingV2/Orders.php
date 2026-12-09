<?php
/**
 * Billing in the v2 dashboard: the order list and the page of one order.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Usage\InvoiceView;

defined( 'ABSPATH' ) || exit;

/**
 * The list is the classic orders query (the same filter) and the columns of the classic table; the page is what the classic order view and
 * its details table print. The actions are wc_get_account_orders_actions(): what other plugins add to the orders list (the invoice download
 * of odoowoo-invoices, a reorder) comes through the same filter, with the gate each of them keeps. What the classic page prints after the
 * order table (the invoice list, the reverse charge sentence, Order again) is taken from that hook's own output, so no plugin's rule is
 * repeated here.
 */
final class Orders {

	/**
	 * Orders on one page of the list; the next page is the route billing/orders/p<n>.
	 */
	public const LIMIT = 100;

	/**
	 * The customer's order (a shop order, not a subscription or a refund), or null when it is not theirs.
	 *
	 * @param int    $user_id Customer.
	 * @param string $id      Order id from the route.
	 */
	public static function owned( int $user_id, string $id ): ?\WC_Order {
		$order = ctype_digit( $id ) ? wc_get_order( (int) $id ) : false;

		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || ( function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order ) ) ) {
			return null;
		}

		return $user_id > 0 && (int) $order->get_customer_id() === $user_id ? $order : null;
	}

	/**
	 * The colour group of an order status.
	 *
	 * @param string $status Order status.
	 */
	public static function tone( string $status ): string {
		if ( in_array( $status, array( 'completed', 'processing' ), true ) ) {
			return 'ok';
		}

		if ( in_array( $status, array( 'pending', 'on-hold' ), true ) ) {
			return 'busy';
		}

		return 'failed' === $status ? 'bad' : 'off';
	}

	/**
	 * One row, as the classic table prints it: number, date, status, "total for n items".
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function row( \WC_Order $order ): array {
		$count = (int) $order->get_item_count();
		$date  = $order->get_date_created();

		return array(
			'id'     => $order->get_id(),
			'route'  => 'billing/orders/' . $order->get_id(),
			'url'    => (string) $order->get_view_order_url(),
			'number' => (string) $order->get_order_number(),
			'date'   => $date ? wp_date( (string) get_option( 'date_format' ), $date->getTimestamp() ) : '',
			'status' => Text::plain_text( wc_get_order_status_name( $order->get_status() ) ),
			'tone'   => self::tone( $order->get_status() ),
			/* translators: 1: formatted order total, 2: number of items bought. */
			'total'  => Text::plain_text( sprintf( _n( '%1$s for %2$d item', '%1$s for %2$d items', $count, 'woocommerce' ), (string) Subs::shown( $order, static fn() => $order->get_formatted_order_total() ), $count ) ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own sentence, so its translation is used.
		);
	}

	/**
	 * The list: the classic query for the customer, newest first.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function listing( int $user_id, int $page = 1 ): array {
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter of the My Account orders query.
		$query = apply_filters( 'woocommerce_my_account_my_orders_query', array( 'customer' => $user_id, 'page' => max( 1, $page ), 'paginate' => true, 'limit' => self::LIMIT ) );
		$found = wc_get_orders( is_array( $query ) ? $query + array( 'customer' => $user_id ) : array( 'customer' => $user_id ) );
		$rows  = array();

		foreach ( is_object( $found ) && isset( $found->orders ) ? $found->orders : (array) $found as $order ) {
			// A customer's own orders only, whatever the filter did to the query.
			if ( $order instanceof \WC_Order && (int) $order->get_customer_id() === $user_id ) {
				$rows[] = self::row( $order );
			}
		}

		$pages = is_object( $found ) && isset( $found->max_num_pages ) ? max( 1, (int) $found->max_num_pages ) : 1;

		// A page past the last (an old link, orders deleted since) is the last page, not an empty list without a pager. WooCommerce counts no
		// pages for such a page, so the first page tells how many there are.
		if ( $page > 1 && array() === $rows ) {
			$first = self::listing( $user_id, 1 );

			if ( $page > $first['pages'] ) {
				return 1 === $first['pages'] ? $first : self::listing( $user_id, $first['pages'] );
			}
		}

		return array(
			'rows'  => array_slice( $rows, 0, self::LIMIT ),
			'page'  => max( 1, $page ),
			'pages' => $pages,
		);
	}

	/**
	 * What the customer may do with an order, from the list's own function. "View" is the page itself.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int, array{key: string, label: string, url: string, mode: string, kind: string}>
	 */
	public static function actions( \WC_Order $order ): array {
		$out = array();

		foreach ( wc_get_account_orders_actions( $order ) as $key => $action ) {
			if ( 'view' === $key || empty( $action['url'] ) ) {
				continue;
			}

			$out[] = array(
				'key'   => sanitize_key( (string) $key ),
				// The shop's own "Cancel" is Danish with an accent in its language pack; this plugin's word is the one the rest of the dashboard uses.
				'label' => 'cancel' === $key ? __( 'Cancel', 'beltoft-services' ) : Text::plain_text( (string) ( $action['name'] ?? '' ) ),
				'url'   => Subs::url( (string) $action['url'] ),
				// A cancel link of the shop is followed in place (it carries a nonce); everything else is a page or a download.
				'mode'  => 'cancel' === $key ? 'get' : 'open',
				'kind'  => false !== strpos( (string) $action['url'], 'admin-post.php' ) ? 'invoice' : 'action',
			);
		}

		return $out;
	}

	/**
	 * The actions of the rows of a related orders table, by order id (the classic table offers Pay on the last order only).
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @param \WC_Subscription|null            $sub  The subscription the table belongs to.
	 * @return array<int, array<int, array<string, string>>>
	 */
	public static function actions_of( array $rows, ?\WC_Subscription $sub = null ): array {
		$out  = array();
		$last = $sub ? (int) $sub->get_last_order( 'ids', 'any' ) : 0;

		foreach ( $rows as $row ) {
			$order = wc_get_order( (int) ( $row['id'] ?? 0 ) );

			if ( ! $order instanceof \WC_Order ) {
				continue;
			}

			$list = self::actions( $order );

			if ( $sub ) {
				$list = array_values( array_filter( $list, static fn( array $a ): bool => 'pay' !== $a['key'] || $order->get_id() === $last ) );
			}

			$out[ $order->get_id() ] = $list;
		}

		return $out;
	}

	/**
	 * The downloads of an order (a link with the order's key, no nonce).
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int, array<string, string>>
	 */
	private static function downloads( \WC_Order $order ): array {
		$out = array();

		if ( ! $order->has_downloadable_item() || ! $order->is_download_permitted() ) {
			return $out;
		}

		foreach ( $order->get_downloadable_items() as $download ) {
			$out[] = array(
				'name' => Text::plain_text( (string) ( $download['download_name'] ?? $download['product_name'] ?? '' ) ),
				'url'  => Subs::url( (string) ( $download['download_url'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * The page of one order: what only a write changes.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function detail( \WC_Order $order ): array {
		$lines = Subs::lines( $order );
		$date  = $order->get_date_created();

		// A usage invoice shows its usage rows as lines (the classic order table does the same through InvoiceView).
		foreach ( InvoiceView::rows( $order ) as $usage ) {
			$lines[] = array(
				'id'    => 0,
				'name'  => Text::plain_text( $usage['name'] ),
				'qty'   => 0,
				'meta'  => '' !== $usage['detail'] ? array( array( 'key' => '', 'value' => Text::plain_text( $usage['detail'] ) ) ) : array(),
				'total' => Text::plain_text( $usage['amount'] ),
			);
		}

		return array(
			'id'        => $order->get_id(),
			'number'    => (string) $order->get_order_number(),
			'date'      => $date ? wc_format_datetime( $date ) : '',
			'status'    => Text::plain_text( wc_get_order_status_name( $order->get_status() ) ),
			'tone'      => self::tone( $order->get_status() ),
			'lines'     => $lines,
			'totals'    => Subs::totals( (array) Subs::shown( $order, static fn() => $order->get_order_item_totals() ) ),
			'note'      => Text::plain_text( (string) $order->get_customer_note() ),
			'notes'     => Subs::notes( $order ),
			'downloads' => self::downloads( $order ),
			'subs'      => self::subscriptions( $order ),
			'address'   => Subs::addresses( $order ),
			'classic'   => (string) $order->get_view_order_url(),
		);
	}

	/**
	 * The subscriptions an order belongs to, as the classic "Related subscriptions" table lists them.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int, array<string, mixed>>
	 */
	private static function subscriptions( \WC_Order $order ): array {
		$out = array();

		if ( ! function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			return $out;
		}

		foreach ( wcs_get_subscriptions_for_order( $order, array( 'order_type' => 'any' ) ) as $sub ) {
			if ( $sub instanceof \WC_Subscription && (int) $sub->get_user_id() === (int) $order->get_customer_id() ) {
				$out[] = Subs::row( $sub ) + array( 'next' => Text::plain_text( (string) $sub->get_date_to_display( 'next_payment' ) ) );
			}
		}

		return $out;
	}

	/**
	 * What the classic page prints after the order table, read from the hook's own output: the links (the invoices, Order again) and the
	 * sentences (the reverse charge note). The table of related subscriptions is left out here: the page builds it itself.
	 *
	 * @param \WC_Order $order Order.
	 * @return array{links: array<int, array{label: string, url: string, kind: string}>, texts: array<int, string>}
	 */
	public static function after( \WC_Order $order ): array {
		$callback = 'WC_Subscriptions_Order::add_subscriptions_to_view_order_templates';
		$priority = has_action( 'woocommerce_order_details_after_order_table', $callback );

		if ( false !== $priority ) {
			remove_action( 'woocommerce_order_details_after_order_table', $callback, $priority );
		}

		ob_start();
		do_action( 'woocommerce_order_details_after_order_table', $order ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's hook.
		$html = (string) ob_get_clean();

		if ( false !== $priority ) {
			add_action( 'woocommerce_order_details_after_order_table', $callback, $priority, 1 );
		}

		return self::parse( $html );
	}

	/**
	 * The links and sentences of a piece of markup.
	 *
	 * @param string $html Markup a hook printed.
	 * @return array{links: array<int, array{label: string, url: string, kind: string}>, texts: array<int, string>}
	 */
	public static function parse( string $html ): array {
		$out = array( 'links' => array(), 'texts' => array() );

		if ( '' === trim( $html ) ) {
			return $out;
		}

		$dom  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			$url   = (string) $a->getAttribute( 'href' );
			$label = trim( (string) preg_replace( '/\s+/', ' ', $a->textContent ) );

			if ( '' === $url || '' === $label ) {
				continue;
			}

			$out['links'][] = array( 'label' => $label, 'url' => $url, 'kind' => false !== strpos( $url, 'admin-post.php' ) ? 'invoice' : 'link' );
		}

		foreach ( $dom->getElementsByTagName( 'p' ) as $p ) {
			if ( 0 === $p->getElementsByTagName( 'a' )->length && '' !== trim( $p->textContent ) ) {
				$out['texts'][] = trim( (string) preg_replace( '/\s+/', ' ', $p->textContent ) );
			}
		}

		return $out;
	}

	/**
	 * The live part of an order page: the actions (some carry a nonce), the invoices and what the plugins print after the table.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function live( \WC_Order $order ): array {
		$after    = self::after( $order );
		$invoices = array_values( array_filter( $after['links'], static fn( array $l ): bool => 'invoice' === $l['kind'] ) );

		return array(
			// The invoices are listed in full below the table: the list's one "Download invoice" button is not repeated.
			'actions'  => array_values( array_filter( self::actions( $order ), static fn( array $a ): bool => array() === $invoices || 'invoice' !== $a['kind'] ) ),
			'invoices' => $invoices,
			'links'    => array_values( array_filter( $after['links'], static fn( array $l ): bool => 'invoice' !== $l['kind'] ) ),
			'texts'    => $after['texts'],
		);
	}
}

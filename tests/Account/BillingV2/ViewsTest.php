<?php
/**
 * The Billing area of the v2 dashboard: the same facts as the classic pages, nothing for another customer, live facts never cached.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\BillingV2;

use BeltoftServices\Account\BillingV2\Addresses;
use BeltoftServices\Account\BillingV2\Orders;
use BeltoftServices\Account\BillingV2\Subs;
use BeltoftServices\Account\BillingV2\Views;
use BeltoftServices\Account\SubscriptionPages;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Tests\Usage\UsageTestCase;
use BeltoftServices\Usage\Estimate;

require_once dirname( __DIR__, 2 ) . '/Usage/UsageTestCase.php';

final class ViewsTest extends UsageTestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();

		$this->user = $this->new_user();
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		Estimate::reset();
		parent::tear_down();
	}

	private function sub( int $user, string $name, string $status = 'active' ): \WC_Subscription {
		$sub = wcs_create_subscription( array( 'customer_id' => $user, 'billing_period' => 'month', 'billing_interval' => 1, 'status' => 'pending' ) );
		$p   = new \WC_Product_Simple();
		$p->set_name( $name );
		$p->set_regular_price( '5' );
		$p->save();
		$sub->add_product( $p, 1 );
		$sub->save();
		$sub->update_status( 'active' );

		if ( 'active' !== $status ) {
			$sub->update_status( $status );
		}

		return wcs_get_subscription( $sub->get_id() );
	}

	private function order( int $user, string $status = 'completed' ): \WC_Order {
		$order = wc_create_order( array( 'customer_id' => $user ) );
		$p     = new \WC_Product_Simple();
		$p->set_name( 'Thing' );
		$p->set_regular_price( '12.5' );
		$p->save();
		$order->add_product( $p, 2 );
		$order->set_billing_first_name( 'Test' );
		$order->set_billing_country( 'DK' );
		$order->calculate_totals();
		$order->set_status( $status );
		$order->save();

		return $order;
	}

	private function answer( string $route, ?int $user = null ): array {
		return Router::answer( $user ?? $this->user, $route, 'en' );
	}

	public function test_the_order_list_pages_and_a_link_of_the_shop_is_a_plain_address(): void {
		$view = new Views();

		$this->assertSame( array( 'name' => 'billing', 'arg' => 'orders:2' ), $view->route( array( 'billing', 'orders', 'p2' ) ) );
		$this->assertNull( $view->route( array( 'billing', 'orders', 'p1' ) ) );
		$this->assertNull( $view->route( array( 'billing', 'subscriptions', 'p2' ) ) );
		$this->assertSame( 'https://x.test/?a=1&order=2', Subs::url( 'https://x.test/?a=1&amp;order=2' ) );

		$order = $this->order( $this->user, 'pending' );
		$live  = $this->answer( 'billing/orders/' . $order->get_id() )['body']['live'];

		foreach ( $live['actions'] as $action ) {
			$this->assertStringNotContainsString( '&amp;', $action['url'], $action['key'] );
		}

		// The page past the last is the last page (one order here), not an empty list.
		$page = $this->answer( 'billing/orders/p2' )['body']['data']['pane'];
		$this->assertSame( 1, $page['page'] );
		$this->assertCount( 1, $page['rows'] );
	}

	public function test_the_price_display_of_an_order_is_set_only_while_it_is_formatted(): void {
		$order = $this->order( $this->user );
		$seen  = Subs::shown( $order, static fn() => has_filter( 'pre_option_woocommerce_tax_display_cart' ) );

		$this->assertFalse( has_filter( 'pre_option_woocommerce_tax_display_cart' ), 'The display is put back.' );
		$this->assertSame( wc_tax_enabled(), false !== $seen, 'While formatting, a display is fixed (when the shop charges tax).' );
	}

	public function test_a_customer_with_a_subscription_has_the_subscriptions_tab(): void {
		$this->sub( $this->user, 'Plan A' );
		$slugs = array_column( $this->answer( 'billing' )['body']['data']['tabs'], 'slug' );

		$this->assertSame( 'subscriptions', $slugs[0] );
	}

	public function test_a_view_is_built_inside_the_language_runner_of_the_site(): void {
		$seen   = array();
		$runner = static function () use ( &$seen ) {
			return static function ( string $language, callable $fn ) use ( &$seen ) {
				$seen[] = $language;

				return $fn();
			};
		};
		$user   = self::factory()->user->create( array( 'role' => 'customer' ) );

		add_filter( 'beltoft_services_language_runner', $runner );
		$page = ( new Views() )->build( $user, 'billing', 'orders' );
		remove_filter( 'beltoft_services_language_runner', $runner );

		$this->assertSame( array( 'en' ), $seen, 'The runner gets the two letters of the language of the answer.' );
		$this->assertIsArray( $page, 'What the callback built is what the view gives.' );
		$this->assertIsArray( ( new Views() )->build( $user, 'billing', 'orders' ), 'With no runner the view is built as it is.' );
	}

	public function test_the_routes_are_the_areas_and_nothing_else(): void {
		$view = new Views();

		$this->assertSame( array( 'name' => 'billing', 'arg' => '' ), $view->route( array( 'billing' ) ) );
		$this->assertSame( array( 'name' => 'billing', 'arg' => 'payment-methods' ), $view->route( array( 'billing', 'payment-methods' ) ) );
		$this->assertSame( array( 'name' => 'billing_subscription', 'arg' => '12' ), $view->route( array( 'billing', 'subscriptions', '12' ) ) );
		$this->assertSame( array( 'name' => 'billing_order', 'arg' => '12' ), $view->route( array( 'billing', 'orders', '12' ) ) );
		$this->assertNull( $view->route( array( 'billing', 'nothing' ) ) );
		$this->assertNull( $view->route( array( 'billing', 'orders', 'abc' ) ) );
		$this->assertNull( $view->route( array( 'billing', 'credit', '1' ) ) );
		$this->assertNull( $view->route( array( 'servers' ) ) );
		$this->assertSame( 'billing', $view->menu()[0]['route'] );
		$this->assertSame( 'Billing', $view->menu()[0]['label'] );
		$this->assertSame( 401, $this->answer( 'billing', 0 )['status'] );
	}

	public function test_the_subscription_tab_lists_what_the_classic_list_lists(): void {
		$old   = $this->sub( $this->user, 'Old live' );
		$ended = $this->sub( $this->user, 'Gone', 'cancelled' );
		$other = $this->sub( $this->new_user(), 'Not mine' );
		$body  = $this->answer( 'billing/subscriptions' )['body'];
		$data  = $body['data'];

		$this->assertSame( 'billing', $body['name'] );
		$this->assertSame( 'subscriptions', $data['tab'] );
		$groups = SubscriptionPages::groups( $this->user );
		$this->assertSame( array_map( static fn( $s ) => (string) $s->get_id(), $groups['live'] ), array_column( $data['pane']['rows'], 'id' ) );
		$this->assertSame( array( (string) $ended->get_id() ), array_column( $data['pane']['ended'], 'id' ) );
		$this->assertNotContains( (string) $other->get_id(), array_column( $data['pane']['rows'], 'id' ) );

		$row     = $data['pane']['rows'][0];
		$classic = SubscriptionPages::row( $old );
		$this->assertSame( 'billing/subscriptions/' . $old->get_id(), $row['route'] );
		$this->assertSame( $classic['url'], $row['url'], 'The way out is the classic address.' );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( $classic['price'] ), ENT_QUOTES, 'UTF-8' ), $row['price'], 'The price is the one WooCommerce formatted.' );
		$this->assertSame( $classic['status'], $row['status'] );
		$this->assertSame( 'ok', $row['tone'] );
		$this->assertSame( array( 'subscriptions', 'orders', 'payment-methods', 'addresses' ), array_slice( array_column( $data['tabs'], 'slug' ), 0, 4 ) );
	}

	public function test_a_subscription_page_has_what_the_classic_page_has_and_the_actions_are_live(): void {
		$sub  = $this->sub( $this->user, 'Plan A' );
		$body = $this->answer( 'billing/subscriptions/' . $sub->get_id() )['body'];
		$data = $body['data'];

		$this->assertSame( 'billing_subscription', $body['name'] );
		$this->assertSame( (string) $sub->get_order_number(), $data['number'] );
		$this->assertSame( 'Plan A', $data['name'] );
		$this->assertSame( 'Active', $data['status'] );
		$this->assertSame( array( 'Plan A' ), array_column( $data['lines'], 'name' ) );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( $sub->get_formatted_line_subtotal( current( $sub->get_items() ) ) ), ENT_QUOTES, 'UTF-8' ), $data['lines'][0]['total'] );
		$totals = (array) $sub->get_order_item_totals();
		unset( $totals['payment_method'] );
		$this->assertSame( array_column( $totals, 'label' ), array_column( $data['totals'], 'label' ) );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( (string) $totals['order_total']['value'] ), ENT_QUOTES, 'UTF-8' ), end( $data['totals'] )['value'] );

		// What carries a nonce is live: the cached part has none.
		$cached = (string) wp_json_encode( wp_cache_get( Cache::key( $this->user, 'billing_subscription', (string) $sub->get_id(), 'en' ), Cache::GROUP ) );
		$this->assertStringNotContainsString( '_wpnonce', $cached );
		$this->assertStringNotContainsString( 'change_subscription_to', $cached );
		$keys = array_column( $body['live']['actions'], 'key' );
		$this->assertContains( 'cancel', $keys );
		$cancel = $body['live']['actions'][ array_search( 'cancel', $keys, true ) ];
		$this->assertSame( 'get', $cancel['mode'] );
		$this->assertStringContainsString( '_wpnonce=', $cancel['url'] );
		$this->assertSame( array_keys( wcs_get_all_user_actions_for_subscription( $sub, $this->user ) ), $keys, 'The offered actions are the ones WooCommerce Subscriptions gives.' );

		// A status change is seen at once: the actions follow the status.
		$sub->update_status( 'cancelled' );
		$again = $this->answer( 'billing/subscriptions/' . $sub->get_id() )['body'];
		$this->assertNotContains( 'cancel', array_column( $again['live']['actions'], 'key' ) );
		$this->assertSame( 'Cancelled', $again['data']['status'] );
		$this->assertNotSame( '', $again['data']['ended'] );
	}

	public function test_a_subscription_or_order_of_another_customer_is_refused_and_nothing_is_built(): void {
		$sub      = $this->sub( $this->user, 'Mine' );
		$order    = $this->order( $this->user );
		$intruder = $this->new_user();
		wp_set_current_user( $intruder );

		foreach ( array( 'billing/subscriptions/' . $sub->get_id(), 'billing/orders/' . $order->get_id() ) as $route ) {
			$answer = Router::answer( $intruder, $route, 'en' );
			$this->assertSame( 403, $answer['status'], $route );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'billing_subscription', (string) $sub->get_id(), 'en' ), Cache::GROUP ) );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'billing_order', (string) $order->get_id(), 'en' ), Cache::GROUP ) );

		// An order id is not a subscription id and the other way round.
		wp_set_current_user( $this->user );
		$this->assertSame( 403, $this->answer( 'billing/orders/' . $sub->get_id() )['status'] );
		$this->assertSame( 403, $this->answer( 'billing/subscriptions/' . $order->get_id() )['status'] );

		// Their own lists hold none of ours.
		wp_set_current_user( $intruder );
		$this->assertSame( array(), Router::answer( $intruder, 'billing/orders', 'en' )['body']['data']['pane']['rows'] );
		$this->assertSame( array(), Router::answer( $intruder, 'billing/subscriptions', 'en' )['body']['data']['pane']['rows'] );
	}

	public function test_the_order_list_and_page_state_what_woocommerce_states(): void {
		$order = $this->order( $this->user, 'processing' );
		$this->order( $this->new_user() );
		$list = $this->answer( 'billing/orders' );

		$this->assertSame( array( $order->get_id() ), array_column( $list['body']['data']['pane']['rows'], 'id' ) );
		$row = $list['body']['data']['pane']['rows'][0];
		$this->assertSame( 'billing/orders/' . $order->get_id(), $row['route'] );
		$this->assertSame( wc_get_order_status_name( 'processing' ), $row['status'] );
		$this->assertSame( html_entity_decode( wp_strip_all_tags( sprintf( _n( '%1$s for %2$d item', '%1$s for %2$d items', 2, 'woocommerce' ), $order->get_formatted_order_total(), 2 ) ), ENT_QUOTES, 'UTF-8' ), $row['total'] );

		$page = $this->answer( 'billing/orders/' . $order->get_id() );
		$data = $page['body']['data'];
		$this->assertSame( 200, $page['status'] );
		$this->assertSame( array( 'Thing' ), array_column( $data['lines'], 'name' ) );
		$this->assertSame( 2, $data['lines'][0]['qty'] );
		$totals = $order->get_order_item_totals();
		$this->assertSame( array_column( array_values( $totals ), 'label' ), array_column( $data['totals'], 'label' ) );
		$this->assertSame( array( 'Test' ), array( explode( ' ', $data['address']['billing'][0] )[0] ) );
	}

	public function test_the_stored_rate_name_in_a_total_is_written_by_the_rate_label_filter(): void {
		add_filter( 'woocommerce_rate_label', static fn( $label ) => preg_replace( '/^VAT (\d+%)$/', '$1 Moms', (string) $label ) );

		$out = Subs::totals( array( 'order_total' => array( 'label' => 'Total:', 'value' => '25,00 € <small>(includes 5,00 € VAT 25%)</small>' ) ) );

		$this->assertSame( '25,00 € (includes 5,00 € 25% Moms)', $out[0]['value'] );
	}

	public function test_the_cancel_button_of_an_order_has_the_dashboards_word(): void {
		add_filter(
			'woocommerce_my_account_my_orders_actions',
			static fn( $actions ) => $actions + array( 'cancel' => array( 'url' => 'https://x.test/?cancel_order=1', 'name' => 'Annullér' ) )
		);

		$labels = array_column( Orders::actions( $this->order( $this->user, 'pending' ) ), 'label', 'key' );

		$this->assertSame( __( 'Cancel', 'beltoft-services' ), $labels['cancel'] ?? null );
	}

	public function test_what_the_plugins_print_after_the_order_table_is_taken_as_links_and_sentences(): void {
		$out = Orders::parse( '<section class="odoowoo-invoices"><h2>Invoices</h2><ul><li><a href="https://x.test/wp-admin/admin-post.php?action=odoowoo_invoice&amp;order=5&amp;invoice=9">Download invoice 12</a></li></ul></section><p class="beltoft-eu-vat-reverse-charge">Reverse charge: VAT is to be accounted for by the customer.</p><p class="order-again"><a href="https://x.test/?order_again=5&amp;_wpnonce=abc">Order again</a></p>' );

		$this->assertSame( array( 'invoice', 'link' ), array_column( $out['links'], 'kind' ) );
		$this->assertSame( 'Download invoice 12', $out['links'][0]['label'] );
		$this->assertSame( 'https://x.test/wp-admin/admin-post.php?action=odoowoo_invoice&order=5&invoice=9', $out['links'][0]['url'] );
		$this->assertSame( array( 'Reverse charge: VAT is to be accounted for by the customer.' ), $out['texts'] );
		$this->assertSame( array( 'links' => array(), 'texts' => array() ), Orders::parse( '' ) );
	}

	public function test_an_invoice_the_hook_prints_is_offered_and_only_for_the_owner(): void {
		$order = $this->order( $this->user );
		$print = static function ( $o ): void {
			echo '<section class="odoowoo-invoices"><ul><li><a href="' . esc_url( admin_url( 'admin-post.php?action=odoowoo_invoice&order=' . $o->get_id() . '&invoice=7' ) ) . '">Download invoice A1</a></li></ul></section>';
		};
		add_action( 'woocommerce_order_details_after_order_table', $print );

		$live = $this->answer( 'billing/orders/' . $order->get_id() )['body']['live'];
		$this->assertSame( array( 'Download invoice A1' ), array_column( $live['invoices'], 'label' ) );
		$this->assertContains( 'invoice', array_column( $live['invoices'], 'kind' ) );

		// A stranger gets nothing: the refusal is before anything is read.
		$intruder = $this->new_user();
		wp_set_current_user( $intruder );
		$this->assertSame( 403, Router::answer( $intruder, 'billing/orders/' . $order->get_id(), 'en' )['status'] );
		remove_action( 'woocommerce_order_details_after_order_table', $print );
	}

	public function test_the_payment_methods_tab_is_live_and_a_needed_card_cannot_be_deleted(): void {
		$token = new \WC_Payment_Token_CC();
		$token->set_token( 'tok_1' );
		$token->set_gateway_id( 'fakecard' );
		$token->set_card_type( 'visa' );
		$token->set_last4( '4242' );
		$token->set_expiry_month( '12' );
		$token->set_expiry_year( '2099' );
		$token->set_user_id( $this->user );
		$token->set_default( true );
		$token->save();

		$body = $this->answer( 'billing/payment-methods' )['body'];
		$this->assertSame( array(), $body['data']['pane'], 'The saved cards are never part of the cached answer.' );
		$row = $body['live']['rows'][0];
		$this->assertSame( $token->get_id(), $row['id'] );
		$this->assertStringContainsString( '4242', $row['method'] );
		$this->assertTrue( $row['default'] );
		$this->assertSame( '', $row['needed'] );
		$this->assertStringContainsString( 'delete-payment-method', $row['delete'] );

		add_filter( 'beltoft_services_card_delete_needed', static fn() => 'This card is needed.' );
		$needed = $this->answer( 'billing/payment-methods' )['body']['live']['rows'][0];
		$this->assertSame( 'This card is needed.', $needed['needed'] );
		$this->assertSame( '', $needed['delete'], 'The guard of the classic page is the guard here: no delete link.' );
		remove_all_filters( 'beltoft_services_card_delete_needed' );
	}

	public function test_the_address_tab_has_the_fields_of_the_classic_form_and_its_nonce(): void {
		update_user_meta( $this->user, 'billing_first_name', 'Anna' );
		update_user_meta( $this->user, 'billing_country', 'DK' );
		$body  = $this->answer( 'billing/addresses' )['body'];
		$cards = $body['data']['pane']['cards'];

		$this->assertSame( 'billing', $cards[0]['type'] );
		$keys = array_column( $cards[0]['fields'], 'key' );
		$this->assertContains( 'billing_first_name', $keys );
		$this->assertContains( 'billing_country', $keys );
		$this->assertSame( array_keys( WC()->countries->get_address_fields( 'DK', 'billing_' ) ), array_values( array_intersect( array_keys( WC()->countries->get_address_fields( 'DK', 'billing_' ) ), $keys ) ), 'Every field of the classic form is a field here.' );
		$first = $cards[0]['fields'][ array_search( 'billing_first_name', $keys, true ) ];
		$this->assertSame( 'Anna', $first['value'] );
		$this->assertTrue( $first['required'] );
		$this->assertNotEmpty( $cards[0]['countries'] );

		$live = $body['live'];
		$this->assertTrue( (bool) wp_verify_nonce( $live['nonce'], 'woocommerce-edit_address' ) );
		$this->assertStringContainsString( 'edit-address', $live['posts']['billing'] );
		$this->assertStringNotContainsString( $live['nonce'], (string) wp_json_encode( $body['data'] ), 'The nonce is not in the cached part.' );
	}

	public function test_a_customer_without_an_address_starts_with_the_default_customer_country(): void {
		delete_user_meta( $this->user, 'billing_country' );
		$cards   = $this->answer( 'billing/addresses' )['body']['data']['pane']['cards'];
		$keys    = array_column( $cards[0]['fields'], 'key' );
		$country = $cards[0]['fields'][ array_search( 'billing_country', $keys, true ) ];
		$default = wc_get_customer_default_location();

		$this->assertNotSame( '', $country['value'] );
		$this->assertSame( (string) $default['country'], $country['value'], 'The country the checkout starts with.' );
	}

	public function test_the_credit_tab_exists_only_while_gift_credit_is_on(): void {
		if ( ! \BeltoftServices\GiftCredit\GiftCredit::active() ) {
			$this->assertSame( 403, $this->answer( 'billing/credit' )['status'] );
			$this->assertNotContains( 'credit', array_column( $this->answer( 'billing' )['body']['data']['tabs'], 'slug' ) );
		} else {
			$this->assertSame( 200, $this->answer( 'billing/credit' )['status'] );
		}
	}

	public function test_no_answer_holds_markup_or_a_secret(): void {
		$sub   = $this->sub( $this->user, 'Plan A' );
		$order = $this->order( $this->user );

		foreach ( array( 'billing', 'billing/orders', 'billing/payment-methods', 'billing/addresses', 'billing/subscriptions/' . $sub->get_id(), 'billing/orders/' . $order->get_id() ) as $route ) {
			$data = (string) wp_json_encode( $this->answer( $route )['body']['data'] );
			$this->assertDoesNotMatchRegularExpression( '/<[a-z]+[ >]/i', $data, $route );
			$this->assertStringNotContainsString( '_wpnonce', $data, $route );
			$this->assertStringNotContainsString( 'BELTOFT_SERVICES_KEY', $data, $route );
		}
	}

	public function test_the_usage_block_is_the_estimate_of_the_classic_card_and_live(): void {
		$account = $this->usage_account( $this->user );
		$body    = $this->answer( 'billing/subscriptions' )['body'];

		$this->assertTrue( $body['data']['pane']['payg'] );
		$this->assertNotContains( (string) $account->get_id(), array_column( $body['data']['pane']['rows'], 'id' ), 'The account is the card, not a row.' );
		$this->assertArrayHasKey( 'usage', $body['live'] );

		$page = $this->answer( 'billing/subscriptions/' . $account->get_id() )['body'];
		$this->assertTrue( $page['data']['payg'] );
		$this->assertSame( array(), $page['data']['lines'], 'Nothing to total: the amount is the usage.' );
		$this->assertSame( 'billing/subscriptions/' . $account->get_id(), $page['live']['usage']['route'] ?? 'billing/subscriptions/' . $account->get_id() );
	}

	public function test_a_page_past_the_last_is_the_last_page(): void {
		$this->order( $this->user );
		$this->order( $this->user );
		$this->order( $this->user );
		add_filter( 'woocommerce_my_account_my_orders_query', static fn( $q ) => array_merge( (array) $q, array( 'limit' => 2 ) ) );

		$list = Orders::listing( $this->user, 9 );

		remove_all_filters( 'woocommerce_my_account_my_orders_query' );

		$this->assertSame( 2, $list['pages'] );
		$this->assertSame( 2, $list['page'] );
		$this->assertNotEmpty( $list['rows'], 'The last page, not an empty list without a pager.' );
	}
}

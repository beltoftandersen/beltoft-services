<?php
/**
 * The step "Review and pay" of the order pages: what the order routes add to their answer, and the route of the service an order made.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\PayStep;
use BeltoftServices\Tests\TestCase;

final class PayStepTest extends TestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();
		$this->fake_driver();
		do_action( 'rest_api_init' );
		$this->user = (int) self::factory()->user->create( array( 'user_email' => 'pay.owner@example.org' ) );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_v2_classic_route' );
		remove_all_filters( 'beltoft_services_v2_service_routes' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function route( int $order ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', '/beltoft-services/v1/v2/pay/route' );
		$request->set_param( 'order', $order );

		return rest_do_request( $request );
	}

	public function test_a_visitor_gets_401(): void {
		wp_set_current_user( 0 );

		$this->assertSame( 401, $this->route( 1 )->get_status() );
	}

	public function test_foreign_and_missing_orders_answer_alike(): void {
		$other = (int) self::factory()->user->create();
		$order = wc_create_order( array( 'customer_id' => $other ) );
		$order->save();

		$foreign = $this->route( $order->get_id() );
		$missing = $this->route( 99999999 );

		$this->assertSame( 200, $foreign->get_status() );
		$this->assertSame( $missing->get_data(), $foreign->get_data() );
		$this->assertSame( array( 'route' => '' ), $foreign->get_data() );
		$this->assertStringContainsString( 'no-store', (string) $foreign->get_headers()['Cache-Control'] );
	}

	public function test_an_own_order_without_a_service_yet_has_no_route(): void {
		$order = wc_create_order( array( 'customer_id' => $this->user ) );
		$order->save();

		$this->assertSame( '', PayStep::route_for_order( $order->get_id(), $this->user ) );
	}

	public function test_the_route_is_the_one_an_area_gives_for_the_own_service_only(): void {
		$product = $this->service_product( 'fake' );
		$order   = wc_create_order( array( 'customer_id' => $this->user ) );
		$order->save();
		$license = $this->service_license( $product, array( 'fire' => false, 'user_id' => $this->user, 'order_id' => $order->get_id() ) );
		$seen    = array();

		\BeltoftServices\Resource::create( $license, \BeltoftServices\Drivers\Registry::get( 'fake' ), array(), array( 'state' => 'ready' ) );
		$this->assertNotEmpty( \BeltoftServices\ThankYou::resources( $order ), 'The order has its service.' );

		add_filter( 'beltoft_services_v2_service_routes', static fn( $r ) => array( 'things' => 'things' ) + (array) $r );
		add_filter(
			'beltoft_services_v2_classic_route',
			static function ( $route, $key, $value, $user ) use ( &$seen, $license ) {
				$seen[] = array( $key, $value, $user );

				return 'things' === $key && (string) $license['id'] === $value ? 'things/one' : $route;
			},
			10,
			4
		);

		$this->assertSame( 'things/one', PayStep::route_for_order( $order->get_id(), $this->user ) );
		$this->assertSame( array( 'things', (string) $license['id'], $this->user ), $seen[0] );

		$other = (int) self::factory()->user->create();
		$this->assertSame( '', PayStep::route_for_order( $order->get_id(), $other ), 'Another customer gets no route for this order.' );
	}

	public function test_the_step_is_framed_only_for_a_cart_of_services(): void {
		WC()->cart->empty_cart();
		$this->assertFalse( PayStep::describe( 'https://x.test/checkout/' )['framed'], 'An empty cart has nothing to pay.' );

		WC()->cart->add_to_cart( $this->service_product( 'fake' )->get_id() );
		$step = PayStep::describe( home_url( '/checkout/' ) );
		$this->assertTrue( $step['framed'] );
		$this->assertSame( home_url( '/checkout/' ), $step['url'] );
		$this->assertStringContainsString( 'bs_embed=1', $step['src'] );
		$this->assertArrayHasKey( 'title', $step['t'] );

		WC()->cart->add_to_cart( $this->product_plain()->get_id() );
		$this->assertFalse( PayStep::describe( home_url( '/checkout/' ) )['framed'], 'Other things in the cart: the normal checkout.' );
		WC()->cart->empty_cart();
	}

	public function test_the_usage_account_line_does_not_stop_the_frame(): void {
		WC()->cart->empty_cart();
		$usage = $this->product_plain();
		update_option( \BeltoftServices\Usage\Account::OPTION_PRODUCT, $usage->get_id() );
		WC()->cart->add_to_cart( $this->service_product( 'fake' )->get_id() );
		WC()->cart->add_to_cart( $usage->get_id() );
		$this->assertTrue( PayStep::describe( home_url( '/checkout/' ) )['framed'], 'The usage line a pay as you go order brings is part of the order.' );
		delete_option( \BeltoftServices\Usage\Account::OPTION_PRODUCT );
		WC()->cart->empty_cart();
	}

	private function with_customer( array $meta ): int {
		$user = self::factory()->user->create( array( 'role' => 'customer', 'user_email' => 'christian.beltoft+paytest@gmail.com' ) );

		foreach ( $meta as $key => $value ) {
			update_user_meta( $user, $key, $value );
		}
		wp_set_current_user( $user );
		WC()->customer = new \WC_Customer( $user, true );

		foreach ( $meta as $key => $value ) {
			if ( 0 === strpos( $key, 'billing_' ) && is_callable( array( WC()->customer, 'set_' . $key ) ) ) {
				WC()->customer->{'set_' . $key}( $value );
			}
		}

		return $user;
	}

	public function test_billing_is_incomplete_for_a_customer_without_a_name_and_an_address(): void {
		$user = $this->with_customer( array() );
		$bill = PayStep::billing( $user );

		$this->assertFalse( $bill['complete'] );
		$this->assertContains( 'billing_first_name', $bill['missing'] );
		$this->assertContains( 'billing_address_1', $bill['missing'] );
		$this->assertSame( 'billing/addresses', $bill['route'] );
		$this->assertFalse( PayStep::describe( home_url( '/checkout/' ) )['billing']['complete'], 'describe() carries the same answer, read per customer' );
	}

	public function test_billing_is_complete_when_every_field_the_checkout_requires_has_a_value(): void {
		$user = $this->with_customer(
			array(
				'billing_first_name' => 'Pay',
				'billing_last_name'  => 'Test',
				'billing_address_1'  => 'Testvej 1',
				'billing_postcode'   => '8000',
				'billing_city'       => 'Aarhus',
				'billing_country'    => 'DK',
				'billing_phone'      => '12345678',
			)
		);
		$bill = PayStep::billing( $user );

		$this->assertSame( array(), array_diff( $bill['missing'], array( 'billing_phone' ) ), 'Only what the checkout of this site requires is asked for.' );
		$this->assertContains( 'Testvej 1', $bill['lines'] );
		$this->assertContains( '8000 Aarhus', $bill['lines'] );
	}

	public function test_a_feature_can_add_a_rule_the_checkout_validates_itself(): void {
		$user   = $this->with_customer( array( 'billing_first_name' => 'Pay' ) );
		$before = PayStep::billing( $user )['missing'];
		$add    = static function ( $missing ) {
			$missing[] = 'billing_eu_vat_number';

			return $missing;
		};
		add_filter( 'beltoft_services_v2_billing_missing', $add );
		$after = PayStep::billing( $user )['missing'];
		remove_filter( 'beltoft_services_v2_billing_missing', $add );

		$this->assertSame( array_merge( $before, array( 'billing_eu_vat_number' ) ), $after );
	}

	public function test_the_words_have_no_em_dash_or_middle_dot(): void {
		foreach ( PayStep::words() as $word ) {
			$this->assertStringNotContainsString( "\u{2014}", $word );
			$this->assertStringNotContainsString( "\u{00B7}", $word );
		}
	}

	private function product_plain(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Plain ' . wp_generate_password( 5, false ) );
		$product->set_regular_price( '5' );
		$product->set_status( 'publish' );
		$product->save();

		return $product;
	}
}

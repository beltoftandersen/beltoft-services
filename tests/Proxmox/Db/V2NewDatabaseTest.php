<?php
/**
 * The New database page of the v2 dashboard: the view's data is what the classic picker builds, the order route puts the same cart line in
 * the cart as the classic form, and a refusal says the same words at the same field. FakeClient only: nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Proxmox\Db;

use BeltoftServices\Account\V2\Router;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Db\Databases;
use BeltoftServices\Proxmox\Db\DbNeedsServer;
use BeltoftServices\Proxmox\Db\DbPicker;
use BeltoftServices\Proxmox\Db\V2NewWords;
use BeltoftServices\Proxmox\Db\V2Views;
use BeltoftServices\Proxmox\Vm\Offers;
use BeltoftServices\Proxmox\Vm\ServerPicker;
use BeltoftServices\Proxmox\Vm\V2Words;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Tests\Proxmox\Backup\BackupTestCase;

require_once dirname( __DIR__ ) . '/Backup/BackupTestCase.php';

class V2NewDatabaseTest extends BackupTestCase {

	/**
	 * Plan variations: small and big (PostgreSQL).
	 *
	 * @var array<string, \WC_Product_Variation>
	 */
	private $v = array();

	/**
	 * The customer.
	 *
	 * @var int
	 */
	private $user = 0;

	public function set_up(): void {
		parent::set_up();
		$this->seed_private_nets();

		$product = new \WC_Product_Variable();
		$product->set_name( 'Managed database' );
		$product->set_status( 'publish' );
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Plan' );
		$attr->set_options( array( 'Small', 'Big' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$product->set_attributes( array( $attr ) );
		$product->update_meta_data( Product::META_DRIVER, 'proxmox-db' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, 'db-' . wp_generate_password( 5, false ) );

		foreach ( array( 'cluster' => 'lab', 'template' => '9100', 'major' => '18', 'cores' => '1', 'memory_mb' => '2048', 'disk_gb' => '20', 'backup_days' => '0' ) as $key => $value ) {
			$product->update_meta_data( Product::META_PLAN . $key, $value );
		}

		$product->save();
		Product::remember_slug( (string) $product->get_meta( \BeltoftLicenses\Software::META_SLUG ) );

		foreach ( array( 'Small' => '25', 'Big' => '45' ) as $name => $price ) {
			$v = new \WC_Product_Variation();
			$v->set_parent_id( $product->get_id() );
			$v->set_attributes( array( 'plan' => $name ) );
			$v->set_regular_price( $price );
			$v->set_status( 'publish' );

			if ( 'Big' === $name ) {
				$v->update_meta_data( Product::META_PLAN . 'cores', '4' );
				$v->update_meta_data( Product::META_PLAN . 'memory_mb', '8192' );
				$v->update_meta_data( Product::META_PLAN . 'disk_gb', '120' );
			}

			$v->save();
			$this->v[ $name ] = $v;
		}

		$this->user = self::factory()->user->create();
		wp_set_current_user( $this->user );
		WC()->cart->empty_cart();
		wc_clear_notices();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		WC()->cart->empty_cart();
		wc_clear_notices();
		remove_all_filters( 'beltoft_services_db_needs_server_url' );
		remove_all_filters( 'beltoft_services_db_picker_products' );
		remove_all_filters( 'beltoft_services_picker_rate_limit' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * A second managed database product of an engine, one plan.
	 *
	 * @param string $engine Engine id.
	 */
	private function engine_product( string $engine ): \WC_Product_Variation {
		$product = new \WC_Product_Variable();
		$product->set_name( 'Zz engine ' . $engine );
		$product->set_status( 'publish' );
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Plan' );
		$attr->set_options( array( 'Only' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$product->set_attributes( array( $attr ) );
		$product->update_meta_data( Product::META_DRIVER, 'proxmox-db' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, 'db-' . wp_generate_password( 5, false ) );

		foreach ( array( 'cluster' => 'lab', 'template' => '9200', 'engine' => $engine, 'cores' => '1', 'memory_mb' => '4096', 'disk_gb' => '20' ) as $key => $value ) {
			$product->update_meta_data( Product::META_PLAN . $key, $value );
		}

		$product->save();
		Product::remember_slug( (string) $product->get_meta( \BeltoftLicenses\Software::META_SLUG ) );

		$v = new \WC_Product_Variation();
		$v->set_parent_id( $product->get_id() );
		$v->set_attributes( array( 'plan' => 'Only' ) );
		$v->set_regular_price( '30' );
		$v->set_status( 'publish' );
		$v->save();

		return $v;
	}

	/**
	 * The page's answer for a customer.
	 *
	 * @param int $user Customer.
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function page( int $user ): array {
		wp_set_current_user( $user );
		wp_cache_flush();

		return Router::answer( $user, 'databases/new', 'en' );
	}

	/**
	 * A call of the order route.
	 *
	 * @param int                  $user Customer (0 for a guest).
	 * @param array<string, mixed> $body Choices.
	 */
	private function order( int $user, array $body ): \WP_REST_Response {
		wp_set_current_user( $user );
		$request = new \WP_REST_Request( 'POST', '/beltoft-services/v1/databases/order' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * What the cart holds as the checkout will read it (no hash, no product object).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(): array {
		$out = array();

		foreach ( WC()->cart->get_cart() as $line ) {
			$out[] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'variation'    => $line['variation'],
				'quantity'     => (int) $line['quantity'],
				'keys'         => array_values( array_diff( array_keys( $line ), array( 'key', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax' ) ) ),
			);
		}

		return $out;
	}

	// -- The view ------------------------------------------------------------------------------------

	public function test_the_page_states_what_the_classic_picker_builds(): void {
		$answer = $this->page( $this->user );
		$data   = $answer['body']['data'];
		$plans  = DbPicker::plans();

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'database_new', $answer['body']['name'] );
		$this->assertTrue( $data['ready'] );
		$this->assertSame( array_keys( $plans ), array_column( $data['plans'], 'id' ) );
		$this->assertSame( $this->v['Small']->get_id(), $data['first'] );
		$this->assertSame( array_keys( DbPicker::engines( $plans ) ), array_column( $data['engines'], 'id' ) );

		foreach ( $data['plans'] as $card ) {
			$plan = $plans[ $card['id'] ];

			$this->assertSame( $plan['name'], $card['name'] );
			$this->assertSame( DbPicker::engine_id( $plan ), $card['engine'] );
			$this->assertSame( DbPicker::specs( $plan ), $card['specs'] );
			$this->assertSame( DbPicker::card_texts( $plan ), $card['texts'] );
			$this->assertSame( DbPicker::summary( $plan ), $card['texts']['summary'] );
			$this->assertSame( $plan['in_stock'], $card['stock'] );
		}

		$small = $data['plans'][0];
		$this->assertSame( array( 'PostgreSQL 18', '1 vCPU', '2 GB RAM', '20 GB data disk' ), $small['specs'] );
		$this->assertSame( ServerPicker::price_text( 25.0, (string) $plans[ $this->v['Small']->get_id() ]['period'] ), $small['texts']['price'] );
		$this->assertSame( 'Small: ' . $small['texts']['price'], $small['texts']['summary'], 'The summary line is the classic one.' );
		$this->assertSame( array( 'unavailable' => '' ), $answer['body']['live'], 'A free private network: nothing blocks.' );
	}

	public function test_two_engines_are_listed_in_registry_order_with_their_lines_and_logos(): void {
		$valkey = $this->engine_product( 'valkey' );
		$data   = $this->page( $this->user )['body']['data'];

		$this->assertSame( array( 'postgres', 'valkey' ), array_column( $data['engines'], 'id' ) );
		$this->assertSame( 'Relational database', $data['engines'][0]['line'] );
		$this->assertSame( 'In-memory key-value store, Redis compatible', $data['engines'][1]['line'] );
		$this->assertSame( \BeltoftServices\Proxmox\Db\DbEngines::name( 'valkey' ), $data['engines'][1]['name'] );
		$this->assertStringContainsString( 'valkey.svg', $data['engines'][1]['logo']['url'] );
		$this->assertContains( $valkey->get_id(), array_column( array_filter( $data['plans'], static fn( $p ) => 'valkey' === $p['engine'] ), 'id' ) );
	}

	public function test_an_address_names_its_choices_as_the_classic_page_does(): void {
		$data = $this->page( $this->user )['body']['data'];

		$this->assertSame( array( 'plan' => 'plan', 'engine' => 'engine' ), $data['query'] );
		$this->assertStringContainsString( 'plan=', add_query_arg( 'plan', $this->v['Big']->get_id(), DbPicker::url() ) );
	}

	public function test_the_notice_is_the_classic_one_in_parts_for_a_customer_without_a_server_only(): void {
		$data = $this->page( $this->user )['body']['data'];
		$parts = DbNeedsServer::parts();

		$this->assertSame( array( 'postgres' ), array_keys( $data['notices'] ) );
		$this->assertSame( $parts['text'], $data['notices']['postgres']['text'] );
		$this->assertSame( $parts['link'], $data['notices']['postgres']['link']['label'] );
		$this->assertSame( DbNeedsServer::url(), $data['notices']['postgres']['link']['url'] );
		$this->assertSame( wp_strip_all_tags( DbNeedsServer::message( true ) ), $parts['text'] . ' ' . $parts['link'] );
		$this->assertSame( $parts['text'] . ' ' . $parts['link'], DbNeedsServer::message( false ) );
	}

	public function test_no_private_network_blocks_continue_and_says_why_on_every_read(): void {
		$this->seed_private_nets( 0 );
		$body = $this->page( $this->user )['body'];

		$this->assertSame( \BeltoftServices\Proxmox\Network\PrivateNets::unavailable_message(), $body['live']['unavailable'] );
		$this->assertFalse( $body['data']['plans'][0]['stock'], 'A plan with no network to give is out of stock, as on the classic card.' );
	}

	public function test_a_guest_gets_nothing_and_a_customer_cannot_read_it_as_another(): void {
		$this->assertSame( 401, Router::answer( 0, 'databases/new', 'en' )['status'] );

		wp_set_current_user( $this->user );
		$other = self::factory()->user->create();
		$view  = new V2Views();

		$this->assertTrue( $view->allowed( $this->user, 'database_new', '' ) );
		$this->assertFalse( $view->allowed( $other, 'database_new', '' ) );
		$this->assertFalse( $view->allowed( 0, 'database_new', '' ) );
		$this->assertSame( 403, Router::answer( $other, 'databases/new', 'en' )['status'] );
	}

	public function test_the_data_holds_nothing_private(): void {
		$one  = $this->page( $this->user )['body'];
		$json = (string) wp_json_encode( $one );

		foreach ( array( wp_create_nonce( 'wp_rest' ), DbPicker::NONCE, DbPicker::FIELD ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	public function test_the_route_is_the_new_page_and_no_slug_of_a_database(): void {
		$view = new V2Views();

		$this->assertSame( array( 'name' => 'database_new', 'arg' => '' ), $view->route( array( 'databases', 'new' ) ) );
		$this->assertSame( 'database', $view->route( array( 'databases', 'new', 'access' ) )['name'] );
		$this->assertSame( 'database', $view->route( array( 'databases', 'pg-1' ) )['name'] );
	}

	public function test_a_shop_with_no_plan_says_so(): void {
		add_filter( 'beltoft_services_db_picker_products', static fn() => array() );
		$data = $this->page( $this->user )['body']['data'];
		remove_all_filters( 'beltoft_services_db_picker_products' );

		$this->assertFalse( $data['ready'] );
		$this->assertSame( array(), $data['plans'] );
		$this->assertSame( 0, $data['first'] );
	}

	public function test_a_plan_out_of_stock_is_in_the_data_and_is_not_the_start(): void {
		$this->v['Small']->set_stock_status( 'outofstock' );
		$this->v['Small']->save();
		$data = $this->page( $this->user )['body']['data'];

		$this->assertFalse( $data['plans'][0]['stock'] );
		$this->assertSame( $this->v['Big']->get_id(), $data['first'] );
	}

	public function test_a_pay_as_you_go_card_says_what_the_classic_card_says(): void {
		$plan  = array(
			'name'         => 'Pay',
			'variation_id' => 0,
			'period'       => 'month',
			'price'        => 0.0,
			'usage'        => array( 'hourly' => 0.0226, 'cap' => 16.5 ),
		);
		$texts = DbPicker::card_texts( $plan );
		$base  = ServerPicker::payg_lines( 16.5, 0.0226, null );

		$this->assertSame( $base['cap'] . ' ' . $base['words'], $texts['price'] );
		$this->assertSame( $base['hourly'], $texts['hourly'] );
		$this->assertSame( 'Pay, pay as you go: ' . \BeltoftServices\Usage\Rates::terms( 0.0226, 16.5 ), $texts['summary'] );
	}

	public function test_the_list_button_opens_the_page_inside_the_dashboard_and_the_classic_one_keeps_its_own(): void {
		$list = Router::answer( $this->user, 'databases', 'en' )['body']['data'];
		$area = ServiceArea::get( Databases::class );

		$this->assertNotEmpty( $list['buttons'] );
		$this->assertSame( 'databases/new', $list['buttons'][0]['route'] );
		$this->assertSame( $area->url_new(), $list['buttons'][0]['url'], 'The classic address stays as the way out.' );
		$this->assertSame( $area->url_new(), $area->buttons()[0]['url'] );
		$this->assertArrayNotHasKey( 'route', $area->buttons()[0], 'The classic list is unchanged.' );
	}

	public function test_the_words_are_the_classic_sentences_and_in_one_place(): void {
		$own    = V2NewWords::words();
		$shared = V2Words::strings();

		$this->assertSame( array(), array_values( array_intersect( array_keys( $own ), array_keys( $shared ) ) ) );
		$this->assertSame( 'New database', V2Views::words( array() )['new_database'] );
		$this->assertSame( 'Continue to checkout', $own['dbNewContinue'] );
		$this->assertSame( 'Choose a plan. You pay on the next page.', $own['dbNewIntro'] );

		$data = $this->page( $this->user )['body']['data'];
		$this->assertSame( $shared + $own, $data['t'] );

		foreach ( $own as $word ) {
			$this->assertDoesNotMatchRegularExpression( '/[\x{2014}\x{00B7}]/u', $word, 'No em dash and no middle dot in customer text.' );
		}
	}

	// -- The order route -----------------------------------------------------------------------------

	public function test_the_route_is_registered_for_post_only(): void {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/beltoft-services/v1/databases/order', $routes );
		$this->assertSame( array( 'POST' ), array_keys( $routes['/beltoft-services/v1/databases/order'][0]['methods'] ) );
		$this->assertSame( rest_url( 'beltoft-services/v1/databases/order' ), $this->page( $this->user )['body']['data']['order'] );
	}

	public function test_a_guest_is_refused_and_nothing_is_added(): void {
		$response = $this->order( 0, array( 'plan' => (string) $this->v['Small']->get_id() ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	public function test_a_good_order_gives_the_checkout_address_and_the_cart_line(): void {
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['Big']->get_id(), 'lang' => 'en' ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( wc_get_checkout_url(), $data['checkout'] );
		$this->assertSame( wc_get_checkout_url(), $data['pay']['url'], 'The step shows the checkout of the shop, not a hardcoded address.' );
		$this->assertStringContainsString( 'bs_embed=1', $data['pay']['src'] );
		$this->assertTrue( $data['pay']['framed'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertCount( 1, $this->lines() );
		$this->assertSame( $this->v['Big']->get_id(), $this->lines()[0]['variation_id'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function plans_by_name(): array {
		return array(
			'the small plan' => array( 'Small' ),
			'the big plan'   => array( 'Big' ),
		);
	}

	/**
	 * The cart line the route makes is the cart line the classic form makes for the same plan: the same product, variation, attributes and
	 * the same keys on the line.
	 *
	 * @dataProvider plans_by_name
	 *
	 * @param string $name Plan.
	 */
	public function test_the_cart_line_is_the_one_the_classic_form_makes( string $name ): void {
		$id      = (string) $this->v[ $name ]->get_id();
		$classic = DbPicker::process( array( DbPicker::FIELD => wp_create_nonce( DbPicker::NONCE ), ServerPicker::PLAN => $id ), $this->user );

		$this->assertSame( array(), $classic['errors'] );
		$want = $this->lines();
		$this->assertCount( 1, $want );
		WC()->cart->empty_cart();

		$response = $this->order( $this->user, array( 'plan' => $id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $classic['redirect'], $response->get_data()['checkout'] );
		$this->assertSame( $want, $this->lines() );
	}

	public function test_another_plan_replaces_the_earlier_try(): void {
		$this->order( $this->user, array( 'plan' => (string) $this->v['Small']->get_id() ) );
		$this->order( $this->user, array( 'plan' => (string) $this->v['Big']->get_id() ) );

		$this->assertCount( 1, $this->lines() );
		$this->assertSame( $this->v['Big']->get_id(), $this->lines()[0]['variation_id'] );
	}

	public function test_a_refusal_says_the_classic_words_at_the_classic_field(): void {
		$none = $this->order( $this->user, array( 'plan' => '999999' ) );
		$this->assertSame( 422, $none->get_status() );
		$this->assertSame( array( 'plan' => 'Choose a plan.' ), $none->get_data()['errors'] );
		$this->assertSame( 'Choose a plan.', $none->get_data()['message'] );
		$this->assertSame( 'beltoft_services_order_invalid', $none->get_data()['code'] );
		$this->assertSame( 422, $none->get_data()['data']['status'] );

		$this->assertSame( array( 'plan' => 'Choose a plan.' ), $this->order( $this->user, array() )->get_data()['errors'] );
		$this->assertSame( array( 'plan' => 'Choose a plan.' ), $this->order( $this->user, array( 'plan' => array( '1' ) ) )->get_data()['errors'] );

		$this->v['Small']->set_stock_status( 'outofstock' );
		$this->v['Small']->save();
		$classic = DbPicker::process( array( DbPicker::FIELD => wp_create_nonce( DbPicker::NONCE ), ServerPicker::PLAN => (string) $this->v['Small']->get_id() ), $this->user );
		$stock   = $this->order( $this->user, array( 'plan' => (string) $this->v['Small']->get_id() ) );

		$this->assertSame( $classic['errors'], $stock->get_data()['errors'] );
		$this->assertCount( 0, $this->lines() );

		$this->seed_private_nets( 0 );
		$this->v['Small']->set_stock_status( 'instock' );
		$this->v['Small']->save();
		$net = $this->order( $this->user, array( 'plan' => (string) $this->v['Big']->get_id() ) );
		$this->assertSame( array( 'plan' => \BeltoftServices\Proxmox\Network\PrivateNets::unavailable_message() ), $net->get_data()['errors'] );
	}

	public function test_a_subscription_payment_in_the_cart_is_refused_in_the_form_and_stays(): void {
		$simple = new \WC_Product_Simple();
		$simple->set_name( 'Other' );
		$simple->set_regular_price( '5' );
		$simple->set_status( 'publish' );
		$simple->save();

		$item = array( 'product_id' => $simple->get_id(), 'subscription_renewal' => array( 'subscription_id' => 1 ) );
		$key  = md5( (string) wp_json_encode( $item ) );
		$cart = WC()->cart->get_cart_contents();

		$cart[ $key ] = array_merge( array( 'key' => $key, 'variation_id' => 0, 'variation' => array(), 'quantity' => 1, 'data' => $simple ), $item );
		WC()->cart->set_cart_contents( $cart );

		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['Small']->get_id() ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'form' => 'Finish or remove the subscription payment in your cart first.' ), $response->get_data()['errors'] );
		$this->assertSame( array( $key ), array_keys( WC()->cart->get_cart() ) );
	}

	public function test_the_shops_refusal_of_an_add_is_the_text_of_the_form(): void {
		add_filter(
			'woocommerce_add_cart_item_data',
			static function () {
				throw new \Exception( 'No room for that.' );
			}
		);
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['Small']->get_id() ) );
		remove_all_filters( 'woocommerce_add_cart_item_data' );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'form' => 'No room for that.' ), $response->get_data()['errors'] );
	}

	public function test_the_classic_rate_limit_applies_and_says_429(): void {
		add_filter( 'beltoft_services_picker_rate_limit', static fn() => 2 );
		$body = array( 'plan' => (string) $this->v['Small']->get_id() );

		$this->assertSame( 200, $this->order( $this->user, $body )->get_status() );
		$this->assertSame( 200, $this->order( $this->user, $body )->get_status() );
		$third = $this->order( $this->user, $body );

		$this->assertSame( 429, $third->get_status() );
		$this->assertSame( array( 'form' => 'Too many tries. Please wait a while and try again.' ), $third->get_data()['errors'] );
	}

	public function test_nothing_but_the_plan_is_read(): void {
		$response = $this->order(
			$this->user,
			array(
				'plan'         => (string) $this->v['Small']->get_id(),
				'variation_id' => $this->v['Big']->get_id(),
				'quantity'     => 50,
				'redirect'     => 'https://evil.example/',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( wc_get_checkout_url(), $response->get_data()['checkout'] );
		$this->assertSame( $this->v['Small']->get_id(), $this->lines()[0]['variation_id'] );
		$this->assertSame( 1, $this->lines()[0]['quantity'] );
	}
}

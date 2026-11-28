<?php
/**
 * What the MCP tools say about prices: pay as you go first, add-ons, the quote, the card and the credit. Amounts must be
 * the ones Breakdown gives the checkout.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Mcp;

require_once dirname( __DIR__ ) . '/Support/Ipv4Product.php';

use BeltoftServices\Api\Tokens;
use BeltoftServices\Mcp\Endpoint;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Vm\Offers;
use BeltoftServices\Tests\Usage\UsageTestCase;
use BeltoftServices\Usage\Breakdown;
use BeltoftServices\Usage\Rates;

require_once dirname( __DIR__ ) . '/Usage/UsageTestCase.php';
require_once __DIR__ . '/CallsTools.php';
require_once __DIR__ . '/DatabaseFixture.php';

/**
 * Pricing text of the MCP tools.
 */
final class PricingTest extends UsageTestCase {

	use CallsTools;
	use \BeltoftServices\Tests\Support\FakeCurrency;
	use DatabaseFixture;
	use \BeltoftServices\Tests\Support\Ipv4Product;

	/**
	 * @var int
	 */
	private $user = 0;

	/**
	 * @var array<string, \WC_Product_Variation>
	 */
	private $server = array();

	/**
	 * @var array<string, \WC_Product_Variation>
	 */
	private $db = array();

	public function set_up(): void {
		parent::set_up();

		// The shop currency first: the usage account is made in it, and a customer's credit has to be in their account's currency.
		update_option( 'woocommerce_currency', 'EUR' );
		$this->user = $this->new_user();
		$this->usage_account( $this->user );
		$this->save_cluster( array( 'templates' => "9000 = Debian 12", 'default_template' => '9000' ) );
		$this->server = $this->usage_product( '0' );
		$this->db     = $this->database_product();
		$this->settings( array( 'usage_new_limit' => 0, 'db_disk_max_gb' => 1000, 'db_disk_step_gb' => 10, 'gift_credit' => 1 ) );
		$this->mcp_set_up();
		add_filter( 'beltoft_services_mcp_rate_limit', '__return_zero' );
		update_option( 'woocommerce_currency', 'EUR' );
		Offers::reset();
	}

	public function tear_down(): void {
		$this->fake_currency_down();
		$this->mcp_tear_down();
		Offers::reset();
		update_option( 'woocommerce_currency', 'USD' );
		parent::tear_down();
	}

	private function read(): string {
		return $this->oauth( $this->user, Tokens::READ );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function call( string $tool, array $args = array() ): array {
		return $this->json( $this->tool( $tool, $args, $this->read() ) );
	}

	public function test_database_plans_lead_with_pay_as_you_go_and_list_storage_and_ip_options(): void {
		$out  = $this->call( 'catalog', array( 'kind' => 'database_plans' ) );
		$plan = $out['plans'][0];

		$this->assertSame( (int) $this->db['u-0-0']->get_id(), $plan['variation_id'] );
		$this->assertEquals( 45.0, $plan['price']['max_per_month'] );
		$this->assertEqualsWithDelta( 45 / 730, $plan['price']['hourly'], 0.0001 );
		$this->assertTrue( $plan['price']['excl_vat'] );
		$this->assertSame( 'EUR', $plan['price']['currency'] );
		$this->assertStringContainsString( 'per hour, max', $plan['price']['text'] );
		$this->assertArrayNotHasKey( 'monthly', $plan, 'Monthly is hidden.' );
		$this->assertArrayNotHasKey( 'period', $plan );

		$this->assertNull( $plan['options']['public_ipv4'], 'An IPv4 address is an add-on of its own, bought in the dashboard.' );

		$this->assertCount( 1, $plan['options']['extra_storage'] );
		$step = $plan['options']['extra_storage'][0];
		$this->assertSame( 50, $step['extra_gb'] );
		$this->assertSame( 90, $step['data_disk_gb'] );
		$this->assertEquals( 4.0, $step['adds']['max_per_month'] );
		$this->assertEqualsWithDelta( 4 / 730, $step['adds']['hourly'], 0.0001 );
		$this->assertSame( 1000, $plan['options']['max_data_disk_gb'] );
		$this->assertStringContainsString( 'added later in the dashboard', $plan['options']['storage_note'] );
		$this->assertStringContainsString( 'never smaller', $plan['options']['storage_note'] );
		$this->assertStringContainsString( 'order_database', $out['note'] );
	}

	public function test_a_database_plan_says_what_the_add_on_covers_and_where_to_add_it(): void {
		$plan = $this->call( 'catalog', array( 'kind' => 'database_plans' ) )['plans'][0];
		$this->assertSame( 0, $plan['backup_days'], 'The listed plan is the one without backups.' );
		$this->assertNull( $plan['managed_addon'], 'Not sold: nothing to say.' );

		$managed = new \WC_Product_Subscription();
		$managed->set_name( 'Managed' );
		$managed->set_status( 'publish' );
		$managed->set_regular_price( '32.06' );
		$managed->update_meta_data( '_subscription_price', '32.06' );
		$managed->update_meta_data( '_subscription_period', 'month' );
		$managed->update_meta_data( '_subscription_period_interval', '1' );
		$managed->update_meta_data( \BeltoftServices\Product::META_DRIVER, \BeltoftServices\Proxmox\Managed\ManagedDriver::ID );
		$managed->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$managed->update_meta_data( \BeltoftLicenses\Software::META_SLUG, 'managed-' . wp_generate_password( 5, false ) );
		$managed->save();
		\BeltoftServices\Proxmox\Addon\AddonCart::reset_products();

		$plan = $this->call( 'catalog', array( 'kind' => 'database_plans' ) )['plans'][0];
		$this->assertNotNull( $plan['managed_addon'] );
		$this->assertNotSame( '', $plan['managed_addon']['price_per_month'] );
		$this->assertStringContainsString( 'My account', $plan['managed_addon']['where'] );
		$this->assertStringContainsString( 'billed per started 15 minutes', $plan['managed_addon']['includes'] );
		$this->assertStringNotContainsString( '30 days', $plan['managed_addon']['includes'], 'Backups are a separate option, not part of Managed.' );
		$this->assertArrayHasKey( 'daily_backups', $plan['options'] );
		$this->assertNull( $plan['options']['daily_backups'], 'This fixture has no Daily backups variation.' );
	}

	public function test_a_plan_of_a_monthly_product_is_not_listed(): void {
		$plans = $this->call( 'catalog', array( 'kind' => 'database_plans' ) )['plans'];

		$this->assertArrayNotHasKey( 'monthly', $plans[0] );
		$this->assertSame( array( (int) $this->db['u-0-0']->get_id() ), array_column( $plans, 'variation_id' ), 'Only the pay as you go plan is listed.' );
	}

	public function test_no_pay_as_you_go_plan_means_no_plan_in_the_catalog(): void {
		$this->db['u-0-0']->set_status( 'private' );
		$this->db['u-0-0']->save();
		$this->server['u-None']->set_status( 'private' );
		$this->server['u-None']->save();
		Offers::reset();

		$this->assertSame( array(), $this->call( 'catalog', array( 'kind' => 'database_plans' ) )['plans'] );
		$this->assertSame( array(), $this->call( 'catalog', array( 'kind' => 'server_plans' ) )['plans'] );
	}

	public function test_server_plans_in_catalog_have_the_same_price_shape_and_backups_as_an_add_on(): void {
		$plan = $this->call( 'catalog', array( 'kind' => 'server_plans' ) )['plans'][0];

		$this->assertEquals( 15.0, $plan['price']['max_per_month'] );
		$this->assertEqualsWithDelta( 15 / 730, $plan['price']['hourly'], 0.0001 );
		$this->assertTrue( $plan['price']['excl_vat'] );
		$this->assertArrayNotHasKey( 'pay_as_you_go', $plan );
		$this->assertArrayNotHasKey( 'with_backups', $plan );
		$this->assertTrue( $plan['backups']['available'] );
		$this->assertEquals( 3.0, $plan['backups']['adds']['max_per_month'] );
		$this->assertEquals( 18.0, $plan['backups']['total_with_backups']['max_per_month'] );

		$listed = $this->call( 'list_server_plans' )['plans'][0];
		$this->assertSame( $plan['price'], $listed['price'] );
		$this->assertEquals( 3.0, $listed['backups']['adds']['max_per_month'] );
	}

	public function test_the_quote_of_a_database_with_50_gb_is_the_checkouts_breakdown(): void {
		$quote = $this->call( 'price_quote', array( 'plan' => $this->db['u-0-0']->get_id(), 'extra_storage_gb' => 50 ) );
		$parts = Breakdown::parts( $this->db['u-50-0'] );

		$this->assertEquals( 49.0, $quote['max_per_month'] );
		$this->assertEquals( $parts['max'], $quote['max_per_month'] );
		$this->assertSame( round( $parts['hourly'], 4 ), $quote['hourly'] );
		$this->assertSame( '€49', $quote['max_per_month_text'] );
		$this->assertEquals( array( 45.0, 4.0 ), array_column( $quote['lines'], 'per_month' ) );
		$this->assertSame( array( '€45 per month', '+€4 per month' ), array_column( $quote['lines'], 'text' ) );
		$this->assertTrue( $quote['excl_vat'] );
		$this->assertSame( 'database', $quote['kind'] );
	}

	public function test_a_public_ipv4_is_not_part_of_a_quote(): void {
		$out = $this->tool( 'price_quote', array( 'plan' => $this->db['u-0-0']->get_id(), 'public_ipv4' => true ), $this->read() );

		$this->assertTrue( $out['isError'] );
		$this->assertStringContainsString( 'add-on with its own subscription', wp_json_encode( $out ) );
	}

	public function test_a_public_ipv4_is_priced_as_a_pay_as_you_go_line_of_the_database_quote(): void {
		$this->ipv4_product();

		for ( $i = 1; $i <= 4; $i++ ) {
			\BeltoftServices\Proxmox\Network\IpPool::add( '198.51.100.' . $i );
		}

		$quote = $this->call( 'price_quote', array( 'plan' => $this->db['u-0-0']->get_id(), 'public_ipv4' => true ) );

		$this->assertEquals( 47.04, $quote['max_per_month'], 'The plan plus the address at its cap (the monthly price).' );
		$this->assertEquals( array( 45.0, 2.04 ), array_column( $quote['lines'], 'per_month' ) );
		$this->assertSame( 'Public IPv4 address', $quote['lines'][1]['label'] );

		// A server has no address in a quote or an order here: it is added in the dashboard.
		$this->assertTrue( $this->tool( 'price_quote', array( 'plan' => (int) $this->server['u-None']->get_id(), 'public_ipv4' => true ), $this->read() )['isError'] );
	}

	public function test_the_quote_of_a_plan_alone_and_of_a_server_with_backups(): void {
		$alone = $this->call( 'price_quote', array( 'plan' => $this->db['u-0-0']->get_id() ) );
		$this->assertEquals( 45.0, $alone['max_per_month'] );
		$this->assertCount( 1, $alone['lines'] );

		$server = $this->call( 'price_quote', array( 'plan' => $this->server['u-None']->get_id(), 'backups' => true ) );
		$this->assertEquals( 18.0, $server['max_per_month'] );
		$this->assertEquals( array( 15.0, 3.0 ), array_column( $server['lines'], 'per_month' ) );
		$this->assertEquals( Breakdown::parts( $this->server['u-Daily'] )['max'], $server['max_per_month'] );
		$this->assertSame( 'server', $server['kind'] );
	}

	public function test_the_quote_refuses_what_is_not_offered(): void {
		$plan = (int) $this->db['u-0-0']->get_id();

		$this->assertTrue( $this->tool( 'price_quote', array( 'plan' => $plan, 'extra_storage_gb' => 7 ), $this->read() )['isError'] );
		$this->assertTrue( $this->tool( 'price_quote', array( 'plan' => 999999 ), $this->read() )['isError'] );
		$this->assertTrue( $this->tool( 'price_quote', array( 'plan' => (int) $this->server['u-None']->get_id(), 'public_ipv4' => true ), $this->read() )['isError'] );
		$this->assertTrue( $this->tool( 'price_quote', array( 'plan' => $plan, 'backups' => true ), $this->read() )['isError'] );
	}

	public function test_billing_summary_says_card_credit_and_usage(): void {
		if ( ! class_exists( '\Bgca\Plugin' ) || ! \Bgca\Plugin::requirements_met() ) {
			$this->environment_missing( 'The gift card plugin and its add-on are not loaded.' );
		}

		$none = $this->call( 'billing_summary' )['account'];
		$this->assertTrue( $none['card_saved'] );
		$this->assertTrue( $none['credit']['enabled'] );
		$this->assertEquals( 0.0, $none['credit']['balance'] );

		$this->assertGreaterThan( 0, \Bgca\Wallet::create( $this->user, 2500, \Bgcw\GiftCard\Source::ORDER, 'EUR', 'Seed' ) );
		$some = $this->call( 'billing_summary' )['account'];
		$this->assertEquals( 25.0, $some['credit']['balance'] );
		$this->assertSame( '€25.00', $some['credit']['text'] );
		$this->assertStringContainsString( 'not enough to order', $some['credit']['note'] );
		$this->assertStringContainsString( 'VAT', $some['vat_note'] );

		$this->assertArrayHasKey( 'account', $this->call( 'usage_summary' ) );
	}

	public function test_a_customer_without_a_card_is_told_so(): void {
		$other = $this->new_user();
		$out   = $this->json( $this->tool( 'billing_summary', array(), $this->oauth( $other ) ) );

		$this->assertFalse( $out['account']['card_saved'] );
		$this->assertNull( $out['account']['usage_this_month'] );
	}

	public function test_the_model_is_in_the_instructions_and_texts_are_plain(): void {
		$text = Endpoint::instructions( Tokens::READ );

		$this->assertStringContainsString( 'pay as you go', $text );
		$this->assertStringContainsString( 'saved card', $text );
		$this->assertStringContainsString( 'extra storage', $text );
		$this->assertStringContainsString( 'public IPv4', $text );

		$all = wp_json_encode( array( $this->call( 'catalog', array( 'kind' => 'database_plans' ) ), $this->call( 'catalog', array( 'kind' => 'server_plans' ) ), $this->call( 'billing_summary' ), $text ) );
		$this->assertStringNotContainsString( '—', $all );
		$this->assertStringNotContainsString( '·', $all );
		$this->assertStringNotContainsString( 'password', $all );
	}

	private function dkk_owner(): void {
		update_option( \BeltoftServices\Domains\Prices::OPTION, array( 'com' => array( 'create' => 8.0, 'renew' => 8.0, 'transfer' => 8.0, 'restricted' => false, 'price' => 12 ) ) );
		$this->fake_currency_up( 'EUR' );
		$this->fake_user_currencies( array( $this->user => 'DKK' ) );
		$this->fake_amounts( array( 'DKK' => array( 'domain_price_overrides' => "com=119\n" ) ) );
	}

	public function test_the_whole_mcp_call_is_answered_in_the_token_owners_currency_and_the_window_closes(): void {
		$this->dkk_owner();
		$this->fake_runner();

		$out = $this->call( 'catalog', array( 'kind' => 'domain_prices' ) );

		$this->assertSame( 'DKK', $out['currency'], 'No literal EUR.' );
		$this->assertSame( array( array( 'ending' => 'com', 'price_per_year' => 119 ) ), $out['endings'], 'The DKK line, never the euro price.' );
		$this->assertSame( 'EUR', \BeltoftServices\Currency::current(), 'The window is closed.' );
	}

	public function test_with_no_way_to_put_the_owners_currency_in_force_only_the_money_tools_are_refused_and_as_a_tool_error(): void {
		$this->dkk_owner();
		$this->fake_runner( false );

		$money = $this->post( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => 'catalog', 'arguments' => array( 'kind' => 'domain_prices' ) ) ), $this->read() );
		$this->assertSame( 200, $money->get_status(), 'A tool error is still a JSON-RPC answer.' );
		$result = $money->get_data()['result'];
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'DKK', $result['content'][0]['text'] );

		$init = $this->post( array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => array() ), $this->read() );
		$this->assertSame( 200, $init->get_status() );
		$this->assertArrayHasKey( 'result', $init->get_data() );
		$list = $this->post( array( 'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => array() ), $this->read() );
		$this->assertNotEmpty( $list->get_data()['result']['tools'] );

		$this->assertFalse( $this->tool( 'list_services', array(), $this->read() )['isError'], 'A tool with no money works.' );
	}

	public function test_an_owner_in_the_shop_currency_is_answered_as_before_with_the_currency_code_added(): void {
		update_option( \BeltoftServices\Domains\Prices::OPTION, array( 'com' => array( 'create' => 8.0, 'renew' => 8.0, 'transfer' => 8.0, 'restricted' => false, 'price' => 12 ) ) );

		$out = $this->call( 'catalog', array( 'kind' => 'domain_prices' ) );

		$this->assertSame( 'EUR', $out['currency'] );
		$this->assertSame( array( array( 'ending' => 'com', 'price_per_year' => 12 ) ), $out['endings'] );
	}

	public function test_a_token_request_to_a_money_route_runs_in_the_owners_currency(): void {
		$this->dkk_owner();
		$this->fake_runner();
		$seen = '';
		add_filter( 'rest_request_after_callbacks', function ( $response ) use ( &$seen ) {
			$seen = \BeltoftServices\Currency::current();
			return $response;
		}, 5 );
		$prop = new \ReflectionProperty( Tokens::class, 'current' );
		$prop->setAccessible( true );
		$prop->setValue( null, array( 'uuid' => 'u', 'user' => $this->user, 'scope' => Tokens::READ ) );
		wp_set_current_user( $this->user );

		$gate = Tokens::gate( null, rest_get_server(), new \WP_REST_Request( 'GET', '/beltoft-services/v1/domains/check' ) );

		$prop->setValue( null, null );
		$this->assertNotNull( $gate, 'The gate answered inside the window.' );
		$this->assertSame( 'DKK', $seen );
		$this->assertSame( 'EUR', \BeltoftServices\Currency::current() );
	}

	public function test_a_token_request_through_the_currency_window_is_counted_once_by_the_rate_limit(): void {
		$this->dkk_owner();
		$this->fake_runner();
		add_filter( 'beltoft_services_token_rate_limit', static fn() => 4 );
		$prop = new \ReflectionProperty( Tokens::class, 'current' );
		$prop->setAccessible( true );
		$prop->setValue( null, array( 'uuid' => 'rate-' . wp_generate_uuid4(), 'user' => $this->user, 'scope' => Tokens::READ ) );
		wp_set_current_user( $this->user );

		$statuses = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$gate       = Tokens::gate( null, rest_get_server(), new \WP_REST_Request( 'GET', '/beltoft-services/v1/domains/check' ) );
			$statuses[] = $gate instanceof \WP_REST_Response ? $gate->get_status() : ( is_wp_error( $gate ) ? (int) ( $gate->get_error_data()['status'] ?? 0 ) : 0 );
		}
		$prop->setValue( null, null );

		$this->assertNotContains( 429, array_slice( $statuses, 0, 4 ), 'A limit of 4 allows four calls: the nested dispatch is not a second count.' );
		$this->assertSame( 429, $statuses[4], 'The fifth is over the limit.' );
	}
}

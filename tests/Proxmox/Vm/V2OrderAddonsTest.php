<?php
/**
 * The add-on choices of the New server page of the v2 dashboard: the page gets them as data with the classic checkout's words and prices, and
 * the order route puts the same lines in the cart as the classic fields do for the same choices. FakeClient only.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Proxmox\Vm;

use BeltoftServices\Account\V2\Router;
use BeltoftServices\Checkout\OrderOptions;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Addon\AddonCart;
use BeltoftServices\Proxmox\Disk\DiskField;
use BeltoftServices\Proxmox\Ipv4\Ipv4Field;
use BeltoftServices\Proxmox\Managed\ManagedDriver;
use BeltoftServices\Proxmox\Managed\ManagedField;
use BeltoftServices\Proxmox\Network\IpPool;
use BeltoftServices\Proxmox\Vm\Offers;
use BeltoftServices\Proxmox\Vm\Picked;
use BeltoftServices\Proxmox\Vm\ServerPicker;
use BeltoftServices\Support\PriorityDriver;
use BeltoftServices\Support\PriorityField;
use BeltoftServices\Tests\Proxmox\Backup\BackupTestCase;
use BeltoftServices\Tests\Support\Ipv4Product;

require_once dirname( __DIR__ ) . '/Backup/BackupTestCase.php';

class V2OrderAddonsTest extends BackupTestCase {

	use Ipv4Product;

	/**
	 * Server variations by "<plan>-<backups>".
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

	/**
	 * The IPv4 address product: m (monthly) and u (pay as you go).
	 *
	 * @var array<string, \WC_Product_Variation>
	 */
	private $ipv4 = array();

	/**
	 * The two sizes of extra disk sold with a server.
	 *
	 * @var array<int, \WC_Product_Variation>
	 */
	private $disks = array();

	public function set_up(): void {
		parent::set_up();

		$this->save_cluster(
			array(
				'templates'        => "9000 = Debian 12\n9001 = Ubuntu 24.04",
				'default_template' => '9000',
			)
		);

		$this->v = $this->variable_product( array( 'None' => '10', 'Daily' => '12' ) );
		$this->ipv4 = $this->ipv4_product();
		$this->subscription( ManagedDriver::ID, 'Managed', '299' );
		$this->subscription( PriorityDriver::ID, 'Priority support', '49' );
		$this->disks = array( $this->disk( '50 GB', 50, '5' ), $this->disk( '100 GB', 100, '9' ) );
		AddonCart::reset_products();

		$this->user = self::factory()->user->create();
		wp_set_current_user( $this->user );
		Offers::reset();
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
		remove_all_filters( 'beltoft_services_picker_rate_limit' );
		AddonCart::reset_products();
		Offers::reset();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * A monthly subscription of a driver.
	 *
	 * @param string $driver Driver id.
	 * @param string $name   Name.
	 * @param string $price  Monthly price.
	 */
	private function subscription( string $driver, string $name, string $price ): \WC_Product {
		$product = new \WC_Product_Subscription();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( $price );
		$product->update_meta_data( '_subscription_price', $price );
		$product->update_meta_data( '_subscription_period', 'month' );
		$product->update_meta_data( '_subscription_period_interval', '1' );
		$product->update_meta_data( Product::META_DRIVER, $driver );
		$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, $driver . '-' . wp_generate_password( 5, false ) );
		$product->save();

		return wc_get_product( $product->get_id() );
	}

	/**
	 * A size of extra disk (a variation of the disk product).
	 *
	 * @param string $label Size as the attribute says it.
	 * @param int    $gb    Size.
	 * @param string $price Monthly price.
	 */
	private function disk( string $label, int $gb, string $price ): \WC_Product_Variation {
		static $parent = null;

		if ( null === $parent || ! wc_get_product( $parent ) ) {
			$product = new \WC_Product_Variable_Subscription();
			$product->set_name( 'Extra disk ' . wp_generate_password( 5, false ) );
			$product->set_status( 'publish' );
			$attribute = new \WC_Product_Attribute();
			$attribute->set_name( 'Size' );
			$attribute->set_options( array( '50 GB', '100 GB' ) );
			$attribute->set_variation( true );
			$product->set_attributes( array( $attribute ) );
			$product->update_meta_data( Product::META_DRIVER, 'proxmox-disk' );
			$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
			$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, 'disk-' . wp_generate_password( 5, false ) );
			$product->save();
			$parent = $product->get_id();
		}

		$variation = new \WC_Product_Subscription_Variation();
		$variation->set_parent_id( $parent );
		$variation->set_attributes( array( 'size' => $label ) );
		$variation->set_regular_price( $price );
		$variation->update_meta_data( '_subscription_price', $price );
		$variation->update_meta_data( '_subscription_period', 'month' );
		$variation->update_meta_data( '_subscription_period_interval', '1' );
		$variation->update_meta_data( '_subscription_length', '0' );
		$variation->set_status( 'publish' );
		$variation->update_meta_data( Product::META_PLAN . 'disk_gb', (string) $gb );
		$variation->save();
		\WC_Product_Variable::sync( $parent );

		return wc_get_product( $variation->get_id() );
	}

	/**
	 * The page's data.
	 *
	 * @return array<string, mixed>
	 */
	private function page(): array {
		wp_set_current_user( $this->user );
		wp_cache_flush();

		return Router::answer( $this->user, 'servers/new', 'en' )['body']['data'];
	}

	/**
	 * The options of a plan as the page sends them.
	 *
	 * @param array<string, mixed>  $data Page data.
	 * @param \WC_Product_Variation $plan Plan.
	 * @return array<string, array<string, mixed>> By id.
	 */
	private function options_of( array $data, \WC_Product_Variation $plan ): array {
		foreach ( $data['plans'] as $card ) {
			if ( $card['id'] === $plan->get_id() ) {
				return array_column( $data['optionSets'][ $card['options'] ], null, 'id' );
			}
		}

		$this->fail( 'The plan is not on the page.' );
	}

	/**
	 * A call of the order route.
	 *
	 * @param array<string, mixed> $body Choices.
	 */
	private function order( array $body ): \WP_REST_Response {
		wp_set_current_user( $this->user );
		Offers::reset();
		$request = new \WP_REST_Request( 'POST', '/beltoft-services/v1/servers/order' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * What the cart holds as the checkout will read it: the lines with their add-on keys and what they cost.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(): array {
		WC()->cart->calculate_totals();
		$out = array();

		foreach ( WC()->cart->get_cart() as $line ) {
			$out[] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'quantity'     => (int) $line['quantity'],
				'picked'       => $line[ Picked::KEY ] ?? null,
				'disk_for'     => $line['beltoft_services_disk_for'] ?? null,
				'ipv4_for'     => $line['beltoft_services_ipv4_for'] ?? null,
				'managed_for'  => $line['beltoft_services_managed_for'] ?? null,
				'priority'     => $line[ PriorityField::WITH ] ?? null,
				'subtotal'     => (string) $line['line_subtotal'],
			);
		}

		return $out;
	}

	/**
	 * The cart the classic checkout makes: the server from the picker, then each field's own change (what its wc-ajax call runs).
	 *
	 * @param int                  $plan    Plan variation id.
	 * @param array<string, mixed> $classic Choices: ipv4 (count), managed, priority (bool), disk (variation id).
	 * @return array<int, array<string, mixed>>
	 */
	private function classic( int $plan, array $classic ): array {
		WC()->cart->empty_cart();
		wc_clear_notices();
		Offers::reset();
		$result = ServerPicker::place( ServerPicker::values( array( ServerPicker::PLAN => (string) $plan, 'beltoft_services_server_name' => 'web', \BeltoftServices\Proxmox\Vm\OsField::POST_KEY => '9000' ) ), $this->user );
		$this->assertSame( array(), $result['errors'] );

		if ( isset( $classic['disk'] ) ) {
			$this->assertTrue( DiskField::choose( (int) $classic['disk'] ) );
		}

		if ( isset( $classic['ipv4'] ) ) {
			$this->assertTrue( Ipv4Field::choose( (int) $classic['ipv4'] )['ok'] );
		}

		if ( isset( $classic['managed'] ) ) {
			$this->assertTrue( ManagedField::choose( (bool) $classic['managed'] )['ok'] );
		}

		if ( isset( $classic['priority'] ) ) {
			$this->assertTrue( PriorityField::choose( (bool) $classic['priority'] )['ok'] );
		}

		$lines = $this->lines();
		WC()->cart->empty_cart();

		return $lines;
	}

	// -- The data -----------------------------------------------------------------------------------

	public function test_the_page_offers_each_add_on_with_the_classic_words_and_prices(): void {
		$options = $this->options_of( $this->page(), $this->v['a-None'] );

		$this->assertSame( array( 'ipv4', 'managed', 'priority', 'disk' ), array_keys( $options ), 'In the order of the classic step.' );

		$this->assertSame( 'select', $options['ipv4']['type'] );
		$this->assertStringStartsWith( 'Extra IPv4 addresses, ', $options['ipv4']['label'] );
		$this->assertStringContainsString( 'Your server includes one IPv4 address.', $options['ipv4']['hint'] );
		$this->assertSame( range( 0, \BeltoftServices\Proxmox\Ipv4\Ipv4Meta::max_extra() ), array_map( 'intval', array_column( $options['ipv4']['choices'], 'value' ) ) );

		$this->assertSame( 'check', $options['managed']['type'] );
		$this->assertStringStartsWith( 'Managed, ', $options['managed']['label'] );
		$this->assertStringContainsString( '299', $options['managed']['label'] );
		$this->assertStringContainsString( 'per month', $options['managed']['label'] );
		$this->assertStringContainsString( 'We install operating system updates', $options['managed']['hint'] );

		$this->assertSame( 'check', $options['priority']['type'] );
		$this->assertStringStartsWith( 'Priority support, ', $options['priority']['label'] );
		$this->assertStringContainsString( '49', $options['priority']['label'] );
		$this->assertStringContainsString( 'An answer within 4 hours', $options['priority']['hint'] );

		$this->assertSame( 'Extra disk', $options['disk']['label'] );
		$this->assertSame( array( '0', (string) $this->disks[0]->get_id(), (string) $this->disks[1]->get_id() ), array_column( $options['disk']['choices'], 'value' ) );
		$this->assertSame( 'None', $options['disk']['choices'][0]['label'] );
		$this->assertSame( DiskField::size_label( 50, $this->disks[0], false ), $options['disk']['choices'][1]['label'], 'The size and its price as the classic select says it.' );
	}

	public function test_a_plan_without_its_own_address_gets_a_box_and_addresses_beyond_the_pool_cannot_be_picked(): void {
		$this->v['b-None']->update_meta_data( Product::META_PLAN . 'public_ip', '0' );
		$this->v['b-None']->save();
		Offers::reset();

		$options = $this->options_of( $this->page(), $this->v['b-None'] );
		$this->assertSame( 'check', $options['ipv4']['type'] );
		$this->assertStringStartsWith( 'IPv4 address, ', $options['ipv4']['label'] );
		$this->assertStringContainsString( 'A server with an IPv6 address only', $options['ipv4']['hint'] );

		$free = IpPool::available_for_addon();
		$this->assertGreaterThan( 0, $free );
		$choices = $this->options_of( $this->page(), $this->v['a-None'] )['ipv4']['choices'];

		foreach ( $choices as $choice ) {
			$this->assertSame( (int) $choice['value'] > $free, $choice['disabled'], 'More than the pool can give is shown but cannot be picked.' );
		}

		$this->backup_wipe();
		$none = $this->options_of( $this->page(), $this->v['a-None'] )['ipv4'];
		$this->assertTrue( $none['disabled'] );
		$this->assertStringContainsString( 'No IPv4 address is free right now.', $none['hint'] );
	}

	public function test_an_add_on_that_is_not_sold_is_not_offered(): void {
		wp_delete_post( (int) \BeltoftServices\Proxmox\Managed\ManagedCart::product()->get_id(), true );
		AddonCart::reset_products();
		$options = $this->options_of( $this->page(), $this->v['a-None'] );

		$this->assertArrayNotHasKey( 'managed', $options );
		$this->assertArrayHasKey( 'priority', $options );
	}

	// -- The cart is the classic one ----------------------------------------------------------------

	public function test_every_add_on_makes_the_cart_the_classic_fields_make(): void {
		$plan    = $this->v['a-None']->get_id();
		$classic = $this->classic( $plan, array( 'disk' => $this->disks[1]->get_id(), 'ipv4' => 2, 'managed' => true, 'priority' => true ) );

		$this->assertCount( 6, $classic, 'The server, the disk, two addresses, managed and priority support.' );

		$reply = $this->order(
			array(
				'plan'    => (string) $plan,
				'name'    => 'web',
				'os'      => '9000',
				'options' => array( 'disk' => (string) $this->disks[1]->get_id(), 'ipv4' => '2', 'managed' => '1', 'priority' => '1' ),
			)
		);

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$this->assertSame( $classic, $this->lines(), 'Line by line: the same lines, add-on keys and prices.' );
		$this->assertNotEmpty( $reply->get_data()['pay']['framed'], 'Every line is a service: the payment step opens in the dashboard.' );
	}

	public function test_each_add_on_alone_makes_the_classic_cart(): void {
		$plan = $this->v['a-None']->get_id();

		foreach ( array(
			array( array( 'ipv4' => 1 ), array( 'ipv4' => '1' ) ),
			array( array( 'managed' => true ), array( 'managed' => 'true' ) ),
			array( array( 'priority' => true ), array( 'priority' => true ) ),
			array( array( 'disk' => $this->disks[0]->get_id() ), array( 'disk' => (string) $this->disks[0]->get_id() ) ),
			array( array(), array() ),
		) as $case ) {
			$expected = $this->classic( $plan, $case[0] );
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => $case[1] ) );

			$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
			$this->assertSame( $expected, $this->lines(), wp_json_encode( $case ) );
			WC()->cart->empty_cart();
		}
	}

	public function test_a_plan_with_backups_and_add_ons_makes_the_classic_cart(): void {
		$plan     = $this->v['b-None']->get_id();
		$expected = $this->classic( $plan, array( 'ipv4' => 3, 'managed' => true ) );
		$reply    = $this->order( array( 'plan' => (string) $plan, 'backups' => true, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => 3, 'managed' => true ) ) );

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );

		$lines = $this->lines();
		$this->assertSame( $this->v['b-Daily']->get_id(), $lines[0]['variation_id'], 'The Daily variation of the plan.' );
		$this->assertSame( 3, count( array_filter( $lines, static fn( $l ) => null !== $l['ipv4_for'] ) ) );
		$this->assertSame( $expected[1], $lines[1], 'The add-on lines are the classic ones.' );
	}

	public function test_a_second_order_leaves_only_what_it_chose(): void {
		$plan = $this->v['a-None']->get_id();
		$this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'disk' => (string) $this->disks[0]->get_id(), 'ipv4' => '2', 'managed' => '1', 'priority' => '1' ) ) );
		$this->assertCount( 6, WC()->cart->get_cart() );

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'managed' => '1' ) ) );

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$actual = $this->lines();
		$this->assertSame( $this->classic( $plan, array( 'managed' => true ) ), $actual, 'What the second order did not choose is out of the cart.' );
	}

	public function test_a_pay_as_you_go_server_gets_the_pay_as_you_go_lines_the_classic_fields_add(): void {
		foreach ( array( 'b-None', 'b-Daily' ) as $key ) {
			$this->v[ $key ]->update_meta_data( \BeltoftServices\Usage\Rates::META_BILLING, 'usage' );
			$this->v[ $key ]->update_meta_data( \BeltoftServices\Usage\Rates::META_MONTHLY, '16' );
			$this->v[ $key ]->save();
		}

		$usage_disk = $this->disk( '50 GB', 50, '0' );
		$usage_disk->update_meta_data( \BeltoftServices\Usage\Rates::META_BILLING, 'usage' );
		$usage_disk->update_meta_data( \BeltoftServices\Usage\Rates::META_MONTHLY, '4' );
		$usage_disk->save();
		Offers::reset();

		$plan    = $this->v['b-None']->get_id();
		$options = $this->options_of( $this->page(), $this->v['b-None'] );

		$this->assertTrue( \BeltoftServices\Usage\Rates::is_usage( $this->v['b-None'] ) );
		$this->assertSame( array( '0', (string) $usage_disk->get_id() ), array_column( $options['disk']['choices'], 'value' ), 'A pay as you go server is offered pay as you go sizes only.' );
		$this->assertStringContainsString( 'billed by the hour', $options['disk']['choices'][1]['label'] );
		$this->assertStringContainsString( 'billed by the hour', $options['ipv4']['label'], 'The address terms are the pay as you go ones.' );
		$this->assertStringContainsString( 'per month', $options['disk']['choices'][1]['label'], 'The size says its period.' );
		$this->assertSame( 'Billed by the hour, like the server.', $options['disk']['hint'], 'The classic step says it under the add-ons of a pay as you go server.' );
		foreach ( array( 'ipv4', 'managed', 'priority' ) as $id ) {
			if ( isset( $options[ $id ] ) ) {
				$this->assertMatchesRegularExpression( '/per month|per hour|\/hour|\/month|billed by the hour/', $options[ $id ]['label'], $id . ' says its billing period on a pay as you go plan.' );
			}
		}

		$expected = $this->classic( $plan, array( 'disk' => $usage_disk->get_id(), 'ipv4' => 2, 'managed' => true ) );
		$reply    = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'disk' => (string) $usage_disk->get_id(), 'ipv4' => '2', 'managed' => '1' ) ) );

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$actual = $this->lines();
		$this->assertSame( $expected, $actual );
		$this->assertSame( array( $this->ipv4['u']->get_id(), $this->ipv4['u']->get_id() ), array_values( array_map( static fn( $l ) => $l['variation_id'], array_filter( $actual, static fn( $l ) => null !== $l['ipv4_for'] ) ) ) );

		// The pay as you go size is refused for a monthly server, and the monthly one for a pay as you go server.
		WC()->cart->empty_cart();
		$bad = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'disk' => (string) $this->disks[0]->get_id() ) ) );
		$this->assertSame( 422, $bad->get_status() );
		$this->assertArrayHasKey( 'options.disk', $bad->get_data()['errors'] );
	}

	// -- Refusals -----------------------------------------------------------------------------------

	public function test_too_many_addresses_are_refused_and_not_rounded(): void {
		$plan = $this->v['a-None']->get_id();
		$max  = \BeltoftServices\Proxmox\Ipv4\Ipv4Meta::max_extra();

		foreach ( array( (string) ( $max + 1 ), '-1', 'two', '1.5', '999' ) as $bad ) {
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => $bad ) ) );

			$this->assertSame( 422, $reply->get_status(), $bad );
			$this->assertSame( array( 'options.ipv4' ), array_keys( $reply->get_data()['errors'] ), $bad );
			$this->assertSame( 'The IPv4 address could not be changed. Reload the page and try again.', $reply->get_data()['errors']['options.ipv4'] );
		}
	}

	public function test_more_addresses_than_the_pool_has_are_refused(): void {
		$plan = $this->v['a-None']->get_id();
		$this->backup_wipe();
		IpPool::add( '192.0.2.201' );
		IpPool::add( '192.0.2.202' );
		$this->assertSame( 1, IpPool::available_for_addon(), 'Two free, one kept for a new server.' );

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '3' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertSame( 'No IPv4 address is free right now. You can add one later from your dashboard.', $reply->get_data()['errors']['options.ipv4'] );
		$this->assertSame( 0, count( array_filter( $this->lines(), static fn( $l ) => null !== $l['ipv4_for'] ) ) );
	}

	public function test_a_disk_size_that_is_not_sold_with_a_server_is_refused(): void {
		$plan  = $this->v['a-None']->get_id();
		$other = $this->v['b-None']->get_id();

		foreach ( array( (string) $other, '999999', 'big', '-5' ) as $bad ) {
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'disk' => $bad ) ) );

			$this->assertSame( 422, $reply->get_status(), $bad );
			$this->assertSame( array( 'options.disk' ), array_keys( $reply->get_data()['errors'] ), $bad );
		}
	}

	public function test_a_choice_the_plan_does_not_offer_is_refused(): void {
		$plan = $this->v['a-None']->get_id();

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'storage' => '50', 'backups' => '1' ) ) );
		$this->assertSame( 422, $reply->get_status(), 'Extra storage and backups choices belong to a database.' );
		$this->assertSame( array( 'options.storage', 'options.backups' ), array_keys( $reply->get_data()['errors'] ) );

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'managed' => array( 'x' ) ) ) );
		$this->assertSame( 422, $reply->get_status(), 'A list is no value.' );

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'priority' => '0', 'bogus' => '0' ) ) );
		$this->assertSame( 200, $reply->get_status(), 'A choice that is off is nothing to refuse.' );
	}

	public function test_a_refused_choice_leaves_no_payment_step(): void {
		$plan  = $this->v['a-None']->get_id();
		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '99' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertArrayNotHasKey( 'checkout', $reply->get_data() );
		$this->assertArrayNotHasKey( 'pay', $reply->get_data() );
	}

	// -- Nothing half-built, nothing stale, every label true ----------------------------------------

	/**
	 * An unrelated line (a simple product) that must survive whatever an order does.
	 */
	private function unrelated(): string {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Mug' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '5' );
		$product->save();
		$key = WC()->cart->add_to_cart( $product->get_id() );
		$this->assertNotFalse( $key );

		return (string) $key;
	}

	public function test_a_refusal_in_the_second_option_leaves_the_cart_as_it_was(): void {
		$mug  = $this->unrelated();
		$plan = $this->v['a-None']->get_id();

		$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'disk' => (string) $this->disks[0]->get_id(), 'ipv4' => '99' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertSame( array( $mug ), array_map( 'strval', array_keys( WC()->cart->get_cart() ) ), 'The server and the disk of this attempt are out; the mug stays.' );
	}

	public function test_a_callback_that_throws_leaves_the_cart_as_it_was(): void {
		$mug = $this->unrelated();
		add_filter(
			'beltoft_services_order_apply',
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			99
		);

		$reply = $this->order( array( 'plan' => (string) $this->v['a-None']->get_id(), 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '1', 'managed' => '1' ) ) );
		remove_all_filters( 'beltoft_services_order_apply' );

		$this->assertSame( 500, $reply->get_status() );
		$this->assertSame( 'The server could not be added. Please try again.', $reply->get_data()['errors']['form'] );
		$this->assertSame( array( $mug ), array_map( 'strval', array_keys( WC()->cart->get_cart() ) ) );
	}

	public function test_an_address_line_of_an_earlier_try_goes_when_the_plan_no_longer_offers_it(): void {
		$plan = (string) $this->v['a-None']->get_id();
		$this->order( array( 'plan' => $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '2', 'managed' => '1' ) ) );
		$this->assertCount( 4, WC()->cart->get_cart() );

		// The address product is gone (as it is for a plan of another billing): the page no longer offers the choice.
		wp_delete_post( $this->ipv4['m']->get_parent_id(), true );
		AddonCart::reset_products();
		$this->assertArrayNotHasKey( 'ipv4', $this->options_of( $this->page(), $this->v['a-None'] ) );

		$reply = $this->order( array( 'plan' => $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'managed' => '1' ) ) );

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$this->assertSame( 0, count( array_filter( $this->lines(), static fn( $l ) => null !== $l['ipv4_for'] ) ), 'The stale address lines are out.' );
		$this->assertCount( 2, WC()->cart->get_cart(), 'The server and managed.' );
	}

	/**
	 * The first number of a label's text: its price.
	 *
	 * @param string $label Label.
	 */
	private function amount( string $label ): float {
		$this->assertSame( 1, preg_match( '/([0-9]+(?:\.[0-9]+)?)/', str_replace( array( ',', 'IPv4' ), '', $label ), $m ), $label );

		return (float) $m[1];
	}

	public function test_every_label_states_the_price_of_its_cart_line(): void {
		$plan    = $this->v['a-None']->get_id();
		$options = $this->options_of( $this->page(), $this->v['a-None'] );
		$this->classic( $plan, array() );

		$cases = array(
			'ipv4'     => array( $this->amount( $options['ipv4']['label'] ), array( 'ipv4' => '1' ), static fn( $l ) => null !== $l['ipv4_for'] ),
			'managed'  => array( $this->amount( $options['managed']['label'] ), array( 'managed' => '1' ), static fn( $l ) => null !== $l['managed_for'] ),
			'priority' => array( $this->amount( $options['priority']['label'] ), array( 'priority' => '1' ), static fn( $l ) => null !== $l['priority'] ),
		);

		foreach ( $this->disks as $i => $disk ) {
			$label = $options['disk']['choices'][ $i + 1 ]['label'];
			$cases[ 'disk' . $i ] = array( $this->amount( substr( $label, strpos( $label, ':' ) + 1 ) ), array( 'disk' => (string) $disk->get_id() ), static fn( $l ) => null !== $l['disk_for'] );
		}

		foreach ( $cases as $name => $case ) {
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $plan, 'name' => 'web', 'os' => '9000', 'options' => $case[1] ) );
			$this->assertSame( 200, $reply->get_status(), $name );
			$lines = array_values( array_filter( $this->lines(), $case[2] ) );

			$this->assertCount( 1, $lines, $name );
			$this->assertEqualsWithDelta( $case[0], (float) $lines[0]['subtotal'], 0.001, $name . ': the label says what the cart charges' );
		}
	}

	/**
	 * The cart's lines as a test compares them: key, product, variation, quantity and the plugin's own line data, in order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cart_state(): array {
		$out = array();

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$own = array_filter( $item, static fn( $k ) => 0 === strpos( (string) $k, 'beltoft_services_' ), ARRAY_FILTER_USE_KEY );
			ksort( $own );
			$out[] = array( 'key' => (string) $key, 'product' => (int) $item['product_id'], 'variation' => (int) $item['variation_id'], 'quantity' => (int) $item['quantity'], 'own' => $own );
		}

		return $out;
	}

	public function test_a_refused_try_leaves_an_earlier_valid_try_whole(): void {
		$plan = (string) $this->v['a-None']->get_id();
		$ok   = $this->order( array( 'plan' => $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '2', 'managed' => '1' ) ) );
		$this->assertSame( 200, $ok->get_status(), wp_json_encode( $ok->get_data() ) );
		$before = $this->cart_state();
		$this->assertCount( 4, $before );

		$bad = $this->order( array( 'plan' => $plan, 'name' => 'web', 'os' => '9000', 'options' => array( 'ipv4' => '99', 'managed' => '1' ) ) );
		$this->assertSame( 422, $bad->get_status() );
		$this->assertArrayHasKey( 'options.ipv4', $bad->get_data()['errors'] );
		$this->assertSame( 'The IPv4 address could not be changed. Reload the page and try again.', $bad->get_data()['errors']['options.ipv4'] );
		$this->assertSame( $before, $this->cart_state(), 'A refusal touches nothing: line by line the same cart.' );

		// An error that nobody foresaw, after the cart was changed, is put right too.
		add_filter(
			'beltoft_services_order_apply',
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			99
		);
		$boom = $this->order( array( 'plan' => $plan, 'name' => 'web2', 'os' => '9000', 'options' => array( 'ipv4' => '1' ) ) );
		remove_all_filters( 'beltoft_services_order_apply' );
		$this->assertSame( 500, $boom->get_status() );
		$this->assertSame( $before, $this->cart_state(), 'After a rollback the cart holds exactly what it held.' );
	}

	public function test_the_fields_come_in_the_order_of_the_classic_step(): void {
		$ids = array_column( $this->options_of( $this->page(), $this->v['a-None'] ), 'id' );
		$this->assertSame( array( 'ipv4', 'managed', 'priority', 'disk' ), array_values( array_intersect( array( 'ipv4', 'managed', 'priority', 'disk' ), $ids ) ) );
		$this->assertSame( array( 'ipv4', 'managed', 'priority', 'disk' ), $ids );
	}
}

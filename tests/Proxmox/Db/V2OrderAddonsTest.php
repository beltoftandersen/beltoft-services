<?php
/**
 * The add-on choices of the New database page of the v2 dashboard: the page gets them as data with the classic checkout's words and prices, and
 * the order route puts the same lines in the cart as the classic fields do for the same choices. FakeClient only.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Proxmox\Db;

use BeltoftServices\Account\V2\Router;
use BeltoftServices\Checkout\OrderOptions;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Addon\AddonCart;
use BeltoftServices\Proxmox\Backup\BackupField;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Db\DbDiskField;
use BeltoftServices\Proxmox\Db\DbPicker;
use BeltoftServices\Proxmox\Ipv4\Ipv4Field;
use BeltoftServices\Proxmox\Managed\ManagedDriver;
use BeltoftServices\Proxmox\Managed\ManagedField;
use BeltoftServices\Support\PriorityDriver;
use BeltoftServices\Support\PriorityField;
use BeltoftServices\Proxmox\Vm\ServerPicker;
use BeltoftServices\Tests\Proxmox\Backup\BackupTestCase;
use BeltoftServices\Tests\Support\Ipv4Product;

require_once dirname( __DIR__ ) . '/Backup/BackupTestCase.php';

class V2OrderAddonsTest extends BackupTestCase {

	use Ipv4Product;

	/**
	 * Database variations: e<extra GB>-<n|d>.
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
		$product->set_name( 'Database ' . wp_generate_password( 5, false ) );
		$product->set_status( 'publish' );
		$attrs = array();

		foreach ( array( 'Extra storage' => array( 'None', '50 GB' ), 'Backups' => array( 'None', 'Daily' ) ) as $name => $options ) {
			$a = new \WC_Product_Attribute();
			$a->set_name( $name );
			$a->set_options( $options );
			$a->set_visible( true );
			$a->set_variation( true );
			$attrs[] = $a;
		}

		$product->set_attributes( $attrs );
		$product->update_meta_data( Product::META_DRIVER, 'proxmox-db' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, 'db-' . wp_generate_password( 5, false ) );

		foreach ( array( 'cluster' => 'lab', 'template' => '9100', 'engine' => 'postgres', 'major' => '18', 'cores' => '1', 'memory_mb' => '2048', 'disk_gb' => '20', 'public_ip' => '0' ) as $key => $value ) {
			$product->update_meta_data( Product::META_PLAN . $key, $value );
		}

		$product->save();
		Product::remember_slug( (string) $product->get_meta( \BeltoftLicenses\Software::META_SLUG ) );

		foreach ( array( 0 => array( 'None', 12 ), 50 => array( '50 GB', 16 ) ) as $extra => $set ) {
			foreach ( array( 'n' => 'None', 'd' => 'Daily' ) as $code => $backups ) {
				$v = new \WC_Product_Variation();
				$v->set_parent_id( $product->get_id() );
				$v->set_attributes( array( 'extra-storage' => $set[0], 'backups' => $backups ) );
				$v->set_regular_price( (string) ( $set[1] + ( 'd' === $code ? 3 : 0 ) ) );
				$v->set_status( 'publish' );
				$v->update_meta_data( Product::META_PLAN . 'extra_disk_gb', (string) $extra );
				$v->update_meta_data( Product::META_PLAN . 'backup_days', 'd' === $code ? '30' : '' );
				$v->save();
				$this->v[ 'e' . $extra . '-' . $code ] = $v;
			}
		}

		\WC_Product_Variable::sync( $product->get_id() );
		$this->ipv4_product();
		$this->subscription( ManagedDriver::ID, 'Managed', '299' );
		$this->subscription( PriorityDriver::ID, 'Priority support', '49' );
		AddonCart::reset_products();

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
		remove_all_filters( 'beltoft_services_picker_rate_limit' );
		AddonCart::reset_products();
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
	 * The page's data.
	 *
	 * @return array<string, mixed>
	 */
	private function page(): array {
		wp_set_current_user( $this->user );
		wp_cache_flush();

		return Router::answer( $this->user, 'databases/new', 'en' )['body']['data'];
	}

	/**
	 * The options of the plan as the page sends them.
	 *
	 * @param array<string, mixed> $data Page data.
	 * @return array<string, array<string, mixed>> By id.
	 */
	private function options_of( array $data ): array {
		$this->assertCount( 1, $data['plans'], 'The plan with its storage steps and backups is listed once.' );
		$this->assertSame( $this->v['e0-n']->get_id(), $data['plans'][0]['id'] );

		return array_column( $data['optionSets'][ $data['plans'][0]['options'] ], null, 'id' );
	}

	/**
	 * A call of the order route.
	 *
	 * @param array<string, mixed> $body Choices.
	 */
	private function order( array $body ): \WP_REST_Response {
		wp_set_current_user( $this->user );
		$request = new \WP_REST_Request( 'POST', '/beltoft-services/v1/databases/order' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * What the cart holds: the lines with their add-on keys and what they cost.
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
				'ipv4_for'     => $line['beltoft_services_ipv4_for'] ?? null,
				'managed_for'  => $line['beltoft_services_managed_for'] ?? null,
				'priority'     => $line[ PriorityField::WITH ] ?? null,
				'subtotal'     => (string) $line['line_subtotal'],
			);
		}

		return $out;
	}

	/**
	 * The cart the classic checkout makes: the database from the picker, then each field's own change.
	 *
	 * @param array<string, mixed> $classic Choices: storage (GB), backups, managed, priority (bool), ipv4 (count).
	 * @return array<int, array<string, mixed>>
	 */
	private function classic( array $classic ): array {
		WC()->cart->empty_cart();
		wc_clear_notices();
		$result = DbPicker::place( array( ServerPicker::PLAN => (string) $this->v['e0-n']->get_id() ), $this->user );
		$this->assertSame( array(), $result['errors'] );

		if ( isset( $classic['storage'] ) ) {
			$this->assertTrue( DbDiskField::swap( (int) $classic['storage'] )['ok'] );
		}

		if ( isset( $classic['backups'] ) ) {
			$this->assertTrue( BackupField::swap( (bool) $classic['backups'] )['ok'] );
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
		$options = $this->options_of( $this->page() );

		$this->assertSame( array( 'backups', 'ipv4', 'managed', 'priority', 'storage' ), array_keys( $options ) );

		$this->assertSame( 'check', $options['backups']['type'] );
		$this->assertSame( BackupField::label( $this->v['e0-n'], $this->v['e0-d'], Backups::price_difference( $this->v['e0-n'], $this->v['e0-d'] ) ), $options['backups']['label'] );
		$this->assertStringContainsString( 'The whole database server is backed up every night and kept for 30 days.', $options['backups']['hint'] );

		$this->assertSame( 'select', $options['storage']['type'] );
		$this->assertSame( 'Extra storage', $options['storage']['label'] );
		$this->assertSame( array( '0', '50' ), array_column( $options['storage']['choices'], 'value' ) );
		$this->assertSame( 'No extra storage', $options['storage']['choices'][0]['label'] );
		$this->assertSame( DbDiskField::step_label( 50, $this->v['e0-n'], $this->v['e50-n'] ), $options['storage']['choices'][1]['label'] );
		$this->assertStringContainsString( 'Storage can only be made larger, not smaller.', $options['storage']['hint'] );

		$this->assertSame( 'check', $options['ipv4']['type'], 'One address, a box.' );
		$this->assertStringStartsWith( 'IPv4 address, ', $options['ipv4']['label'] );
		$this->assertStringContainsString( 'Reach the database from anywhere', $options['ipv4']['hint'] );
		$this->assertStringStartsWith( 'Managed, ', $options['managed']['label'] );
		$this->assertStringContainsString( 'We install updates, act on the database', $options['managed']['hint'], 'The database wording.' );
		$this->assertStringStartsWith( 'Priority support, ', $options['priority']['label'] );
	}

	public function test_a_step_that_cannot_be_bought_is_shown_and_cannot_be_picked(): void {
		$this->v['e50-n']->set_stock_status( 'outofstock' );
		$this->v['e50-n']->save();
		$storage = $this->options_of( $this->page() )['storage'];

		$this->assertTrue( $storage['choices'][1]['disabled'] );
		$this->assertFalse( $storage['choices'][0]['disabled'] );
		$this->assertStringContainsString( 'Some sizes are not available right now.', $storage['hint'] );
	}

	// -- The cart is the classic one ----------------------------------------------------------------

	public function test_every_add_on_makes_the_cart_the_classic_fields_make(): void {
		$expected = $this->classic( array( 'storage' => 50, 'backups' => true, 'ipv4' => 1, 'managed' => true, 'priority' => true ) );

		$this->assertCount( 4, $expected, 'The database, an address, managed and priority support.' );
		$this->assertSame( $this->v['e50-d']->get_id(), $expected[0]['variation_id'], 'Storage and backups are one variation.' );

		$reply = $this->order(
			array(
				'plan'    => (string) $this->v['e0-n']->get_id(),
				'options' => array( 'storage' => '50', 'backups' => '1', 'ipv4' => '1', 'managed' => '1', 'priority' => '1' ),
			)
		);

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$this->assertSame( $expected, $this->lines(), 'Line by line: the same lines, add-on keys and prices.' );
		$this->assertNotEmpty( $reply->get_data()['pay']['framed'] );
	}

	public function test_each_add_on_alone_makes_the_classic_cart(): void {
		foreach ( array(
			array( array( 'storage' => 50 ), array( 'storage' => '50' ) ),
			array( array( 'backups' => true ), array( 'backups' => true ) ),
			array( array( 'ipv4' => 1 ), array( 'ipv4' => '1' ) ),
			array( array( 'managed' => true ), array( 'managed' => '1' ) ),
			array( array( 'priority' => true ), array( 'priority' => 'on' ) ),
			array( array(), array() ),
		) as $case ) {
			$expected = $this->classic( $case[0] );
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => $case[1] ) );

			$this->assertSame( 200, $reply->get_status(), wp_json_encode( $case ) . wp_json_encode( $reply->get_data() ) );
			$this->assertSame( $expected, $this->lines(), wp_json_encode( $case ) );
			WC()->cart->empty_cart();
		}
	}

	public function test_a_second_order_leaves_only_what_it_chose(): void {
		$plan = (string) $this->v['e0-n']->get_id();
		$this->order( array( 'plan' => $plan, 'options' => array( 'storage' => '50', 'backups' => '1', 'ipv4' => '1', 'managed' => '1', 'priority' => '1' ) ) );
		$this->assertCount( 4, WC()->cart->get_cart() );

		$reply = $this->order( array( 'plan' => $plan, 'options' => array( 'managed' => '1' ) ) );

		$this->assertSame( 200, $reply->get_status(), wp_json_encode( $reply->get_data() ) );
		$actual = $this->lines();
		$this->assertSame( $this->classic( array( 'managed' => true ) ), $actual );
		$this->assertSame( $this->v['e0-n']->get_id(), $actual[0]['variation_id'], 'The storage and backups of the first try are gone.' );
	}

	// -- Refusals -----------------------------------------------------------------------------------

	public function test_a_storage_size_that_is_not_on_the_ladder_is_refused(): void {
		$plan = (string) $this->v['e0-n']->get_id();

		foreach ( array( '75', '999999', 'big', '-50', '50.5' ) as $bad ) {
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => $plan, 'options' => array( 'storage' => $bad ) ) );

			$this->assertSame( 422, $reply->get_status(), $bad );
			$this->assertSame( array( 'options.storage' ), array_keys( $reply->get_data()['errors'] ), $bad );
			$this->assertSame( 'The extra storage could not be changed. Please reload the page and try again.', $reply->get_data()['errors']['options.storage'] );
		}
	}

	public function test_a_step_that_cannot_be_bought_is_refused(): void {
		$this->v['e50-n']->set_stock_status( 'outofstock' );
		$this->v['e50-n']->save();

		$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => array( 'storage' => '50' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertArrayHasKey( 'options.storage', $reply->get_data()['errors'] );
	}

	public function test_backups_that_the_plan_does_not_offer_are_refused(): void {
		$this->v['e0-d']->set_status( 'private' );
		$this->v['e0-d']->save();
		$plan = (string) $this->v['e0-n']->get_id();

		$this->assertArrayNotHasKey( 'backups', $this->options_of( $this->page() ) );

		$reply = $this->order( array( 'plan' => $plan, 'options' => array( 'backups' => '1' ) ) );
		$this->assertSame( 422, $reply->get_status() );
		$this->assertSame( array( 'options.backups' ), array_keys( $reply->get_data()['errors'] ) );
	}

	public function test_a_choice_of_a_server_is_refused_on_a_database_order(): void {
		$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => array( 'disk' => '5', 'ipv4' => '3' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertArrayHasKey( 'options.disk', $reply->get_data()['errors'], 'The extra disk is a server choice.' );
		$this->assertArrayHasKey( 'options.ipv4', $reply->get_data()['errors'], 'A database takes one address, not three.' );
	}

	// -- Every label states what the cart charges -------------------------------------------------------

	/**
	 * The first number of a label's text: its price.
	 *
	 * @param string $label Label.
	 */
	private function amount( string $label ): float {
		$this->assertSame( 1, preg_match( '/\+\D*([0-9]+(?:\.[0-9]+)?)/', str_replace( ',', '', $label ), $m ), $label );

		return (float) $m[1];
	}

	/**
	 * The backups option and what the cart charges extra for backups, for each storage step of the plan.
	 *
	 * @param bool $usage Pay as you go.
	 */
	private function walk_backups( bool $usage ): void {
		$data    = $this->page();
		$options = $this->options_of( $data );
		$labels  = $options['backups']['labels']['storage'];

		$this->assertSame( array( '0', '50' ), array_map( 'strval', array_keys( $labels ) ), 'A label for every storage step.' );

		foreach ( array( 0, 50 ) as $extra ) {
			$without = $this->classic( array( 'storage' => $extra ) );
			$with    = $this->classic( array( 'storage' => $extra, 'backups' => true ) );
			$paid    = $usage
				? \BeltoftServices\Usage\Rates::monthly_difference( wc_get_product( $without[0]['variation_id'] ), wc_get_product( $with[0]['variation_id'] ) )
				: (float) $with[0]['subtotal'] - (float) $without[0]['subtotal'];

			$this->assertGreaterThan( 0, $paid );
			$this->assertEqualsWithDelta( $paid, $this->amount( $labels[ (string) $extra ] ), 0.001, 'Storage ' . $extra . ': the label says what the cart charges.' );
		}

		$this->assertNotSame( $labels['0'], $labels['50'], 'The two steps have different differences, so the label must follow the storage.' );
	}

	public function test_the_backups_label_is_true_for_every_storage_step(): void {
		$this->v['e50-d']->set_regular_price( '20' );
		$this->v['e50-d']->save();
		$this->walk_backups( false );
	}

	public function test_the_backups_label_is_true_for_every_storage_step_of_a_pay_as_you_go_plan(): void {
		foreach ( array( 'e0-n' => '12', 'e0-d' => '15', 'e50-n' => '16', 'e50-d' => '22' ) as $key => $monthly ) {
			$this->v[ $key ]->update_meta_data( \BeltoftServices\Usage\Rates::META_BILLING, 'usage' );
			$this->v[ $key ]->update_meta_data( \BeltoftServices\Usage\Rates::META_MONTHLY, $monthly );
			$this->v[ $key ]->set_regular_price( '0' );
			$this->v[ $key ]->save();
		}

		$options = $this->options_of( $this->page() );
		$this->assertStringContainsString( 'Billed by the hour, like the database.', $options['backups']['hint'] );
		$this->assertStringContainsString( 'Billed by the hour, like the database.', $options['storage']['hint'] );
		$this->assertStringContainsString( 'per month', $options['storage']['choices'][1]['label'] );
		$this->assertStringContainsString( 'per month', $options['backups']['label'] );
		$this->walk_backups( true );
	}

	public function test_the_other_labels_state_the_price_of_their_cart_line(): void {
		$options = $this->options_of( $this->page() );
		$storage = $this->amount( preg_replace( '/^\+[0-9]+ GB/', '', $options['storage']['choices'][1]['label'] ) );
		$none    = $this->classic( array() );
		$step    = $this->classic( array( 'storage' => 50 ) );

		$this->assertEqualsWithDelta( (float) $step[0]['subtotal'] - (float) $none[0]['subtotal'], $storage, 0.001, 'Extra storage.' );

		foreach ( array( 'managed' => 'managed_for', 'priority' => 'priority', 'ipv4' => 'ipv4_for' ) as $id => $key ) {
			$label = $options[ $id ]['label'];
			WC()->cart->empty_cart();
			$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => array( $id => '1' ) ) );
			$line  = array_values( array_filter( $this->lines(), static fn( $l ) => null !== $l[ $key ] ) );

			$this->assertSame( 200, $reply->get_status(), $id );
			$this->assertCount( 1, $line, $id );
			$this->assertEqualsWithDelta( (float) $line[0]['subtotal'], $this->amount( '+' . str_replace( 'IPv4', '', $label ) ), 0.001, $id );
		}
	}

	// -- Nothing half-built -------------------------------------------------------------------------

	public function test_a_refusal_in_the_second_option_leaves_the_cart_as_it_was(): void {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Mug' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '5' );
		$product->save();
		$mug = (string) WC()->cart->add_to_cart( $product->get_id() );

		$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => array( 'storage' => '50', 'managed' => '1', 'ipv4' => '9' ) ) );

		$this->assertSame( 422, $reply->get_status() );
		$this->assertSame( array( $mug ), array_map( 'strval', array_keys( WC()->cart->get_cart() ) ) );

		add_filter(
			'beltoft_services_order_apply',
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			99
		);
		$reply = $this->order( array( 'plan' => (string) $this->v['e0-n']->get_id(), 'options' => array( 'managed' => '1' ) ) );
		remove_all_filters( 'beltoft_services_order_apply' );

		$this->assertSame( 500, $reply->get_status() );
		$this->assertSame( 'The database could not be added. Please try again.', $reply->get_data()['errors']['form'] );
		$this->assertSame( array( $mug ), array_map( 'strval', array_keys( WC()->cart->get_cart() ) ) );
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
		$plan = (string) $this->v['e0-n']->get_id();
		$ok   = $this->order( array( 'plan' => $plan, 'options' => array( 'storage' => '50', 'managed' => '1', 'ipv4' => '1' ) ) );
		$this->assertSame( 200, $ok->get_status(), wp_json_encode( $ok->get_data() ) );
		$before = $this->cart_state();
		$this->assertGreaterThanOrEqual( 3, count( $before ) );

		$bad = $this->order( array( 'plan' => $plan, 'options' => array( 'storage' => '75', 'managed' => '1' ) ) );
		$this->assertSame( 422, $bad->get_status() );
		$this->assertSame( 'The extra storage could not be changed. Please reload the page and try again.', $bad->get_data()['errors']['options.storage'] );
		$this->assertSame( $before, $this->cart_state() );

		add_filter(
			'beltoft_services_order_apply',
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			99
		);
		$boom = $this->order( array( 'plan' => $plan, 'options' => array( 'managed' => '1' ) ) );
		remove_all_filters( 'beltoft_services_order_apply' );
		$this->assertSame( 500, $boom->get_status() );
		$this->assertSame( $before, $this->cart_state() );
	}

	public function test_the_fields_come_in_the_order_of_the_classic_step(): void {
		$ids = array_column( $this->options_of( $this->page() ), 'id' );
		$this->assertSame( array( 'backups', 'ipv4', 'managed', 'priority', 'storage' ), $ids );
	}
}

<?php
/**
 * The Server licences area of the v2 dashboard: the same facts as the classic page, the key only in the live part and only for its owner,
 * nothing for another customer. The registrar is the fake client; nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Licences;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Domains\FakeClient as Registrar;
use BeltoftServices\Licences\KeyDriver;
use BeltoftServices\Licences\KeyMove;
use BeltoftServices\Licences\KeyOrder;
use BeltoftServices\Licences\KeyPanel;
use BeltoftServices\Licences\Licences;
use BeltoftServices\Licences\V2Views;
use BeltoftServices\Resource;
use BeltoftServices\Tests\TestCase;

final class V2PanesTest extends TestCase {

	private Registrar $op;

	/** @var array<int, array<string, mixed>> Mails sent. */
	private array $mails = array();

	public function set_up(): void {
		parent::set_up();
		$this->mails = array();
		delete_option( Registrar::OPTION );
		$this->op = new Registrar( true );
		add_filter( 'beltoft_services_domains_client', fn() => $this->op );
		add_filter(
			'pre_wp_mail',
			function ( $pre, $args ) {
				$this->mails[] = $args;
				return true;
			},
			10,
			2
		);
		$key = base64_encode( str_repeat( 'k', 32 ) );
		add_filter( 'beltoft_services_key', fn() => $key );
		$this->settings( array( 'admin_email' => 'admin@example.com' ) );
		KeyOrder::register();
		KeyMove::register();
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_domains_client' );
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'beltoft_services_key' );
		remove_all_filters( 'beltoft_services_licence_moves_per_day' );
		delete_option( Registrar::OPTION );
		parent::tear_down();
	}

	/**
	 * A provisioned, ready licence.
	 *
	 * @param array<string, mixed> $o tier, kind, ip, user.
	 */
	private function ready( array $o = array() ): Resource {
		$o      += array( 'tier' => 'pro', 'kind' => 'edition', 'ip' => '203.0.113.10', 'user' => 0 );
		$plan    = array( 'lic_kind' => $o['kind'], 'lic_tier' => $o['tier'], 'lic_server' => 'edition' === $o['kind'] ? 'vps' : '', 'lic_label' => '' );
		$product = $this->service_product( KeyDriver::ID, $plan, array( 'slug' => 'lic-' . wp_generate_password( 6, false ) ) );
		$user    = $o['user'] > 0 ? (int) $o['user'] : (int) self::factory()->user->create();
		$order   = wc_create_order( array( 'customer_id' => $user ) );
		$order->set_currency( 'EUR' );
		$line = new \WC_Order_Item_Product();
		$line->set_props( array( 'name' => 'License', 'quantity' => 1, 'subtotal' => 30.0, 'total' => 30.0 ) );
		$order->add_item( $line );
		$order->save();
		$license = $this->service_license( $product, array( 'fire' => false, 'user_id' => $user, 'order_id' => $order->get_id() ) );
		$r       = Resource::create( $license, new KeyDriver(), $plan, array( 'lic_ip' => $o['ip'], 'lic_attach' => 0, 'order_item_id' => (int) $line->get_id() ) );
		$this->assertInstanceOf( Resource::class, $r );
		$result = ( new KeyDriver() )->provision( Resource::find( $r->id() ) );
		$this->assertTrue( $result->is_done(), $result->error() );
		$r->set( $result->meta() + array( 'state' => 'ready', 'desired' => 'ready' ) );

		return Resource::find( $r->id() );
	}

	private function user( Resource $r ): int {
		return (int) $r->license()['user_id'];
	}

	private function slug( Resource $r ): string {
		return ( new V2Views() )->segment_of( $r->license() );
	}

	private function answer( Resource $r ): array {
		wp_set_current_user( $this->user( $r ) );

		return Router::answer( $this->user( $r ), 'licences/' . $this->slug( $r ), 'en' );
	}

	public function test_the_page_states_what_the_classic_builders_state(): void {
		$r      = $this->ready();
		$answer = $this->answer( $r );
		$live   = $answer['body']['live'];

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'licences_page', $answer['body']['name'] );
		$this->assertSame( KeyPanel::label( $r ), $answer['body']['data']['name'] );
		$this->assertSame( KeyPanel::facts( $r ), $live['facts'] );
		$this->assertSame( array( 'License', 'Server address', 'Valid on', 'Status' ), array_column( $live['facts'], 'label' ) );
		$this->assertSame( '203.0.113.10', $live['facts'][1]['value'] );
		$this->assertSame( 'ready', $live['phase'] );
		$this->assertSame( KeyOrder::key_text( $r ), $live['key']['text'], 'The key is shown the way the classic page shows it.' );
		$this->assertSame( KeyPanel::how( $r, true ), $live['key']['how'] );
		$this->assertSame( KeyMove::model( $r ), $live['move'] );
		$this->assertSame( array(), $live['move']['own'], 'An edition has no server to pick.' );
		$this->assertSame( '', $live['move']['limited'] );
	}

	public function test_the_key_is_in_the_live_part_only_never_in_the_cached_part_or_the_cache(): void {
		$r    = $this->ready();
		$key  = KeyOrder::key_text( $r );
		$one  = $this->answer( $r );
		$slug = $this->slug( $r );

		$this->assertNotSame( '', $key );
		$this->assertStringNotContainsString( substr( (string) wp_json_encode( $key ), 1, -1 ), (string) wp_json_encode( $one['body']['data'] ) );
		$this->assertStringContainsString( substr( (string) wp_json_encode( $key ), 1, -1 ), (string) wp_json_encode( $one['body']['live'] ) );
		$this->assertStringNotContainsString( 'FAKE-KEY', (string) wp_json_encode( wp_cache_get( Cache::key( $this->user( $r ), 'licences_page', $slug, 'en' ), Cache::GROUP ) ), 'The stored copy of the cache holds no key.' );

		$list = Router::answer( $this->user( $r ), 'licences', 'en' );
		$this->assertStringNotContainsString( 'FAKE-KEY', (string) wp_json_encode( $list ) );
	}

	public function test_a_licence_being_prepared_or_ended_shows_no_key(): void {
		$r      = $this->ready();
		$stored = (string) $r->get( 'lic_key' );
		$r->set( array( 'lic_key' => '' ) );
		$live = $this->answer( Resource::find( $r->id() ) )['body']['live'];
		$this->assertSame( 'preparing', $live['phase'] );
		$this->assertNull( $live['key'] );
		$this->assertNull( $live['move'] );

		$r->set( array( 'lic_key' => $stored, 'state' => 'failed' ) );
		$live = $this->answer( Resource::find( $r->id() ) )['body']['live'];
		$this->assertSame( 'ended', $live['phase'] );
		$this->assertNull( $live['key'] );
	}

	public function test_another_customer_gets_403_and_never_the_key(): void {
		$r        = $this->ready();
		$key      = KeyOrder::key_text( $r );
		$slug     = $this->slug( $r );
		$intruder = (int) self::factory()->user->create();
		wp_set_current_user( $intruder );

		$denied = Router::answer( $intruder, 'licences/' . $slug, 'en' );
		$this->assertSame( 403, $denied['status'] );
		$this->assertSame( array( 'code', 'message' ), array_keys( $denied['body'] ) );
		$this->assertStringNotContainsString( 'FAKE-KEY', (string) wp_json_encode( $denied ) );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'licences_page', $slug, 'en' ), Cache::GROUP ) );
		$this->assertSame( 403, Router::answer( $intruder, 'licences/' . $r->license()['id'], 'en' )['status'] );
		$this->assertSame( array(), Router::answer( $intruder, 'licences', 'en' )['body']['data']['rows'] );
		$this->assertSame( 401, Router::answer( 0, 'licences', 'en' )['status'] );
	}

	public function test_the_list_holds_the_classic_rows(): void {
		$r      = $this->ready();
		$answer = Router::answer( $this->user( $r ), 'licences', 'en' );
		$row    = ServiceArea::get( Licences::class )->row( \BeltoftLicenses\Account\View::license( $r->license() ), $r );

		wp_set_current_user( $this->user( $r ) );
		$answer = Router::answer( $this->user( $r ), 'licences', 'en' );
		$this->assertSame( 'licences_list', $answer['body']['name'] );
		$this->assertSame( array( $r->id() ), array_column( $answer['body']['data']['rows'], 'id' ) );
		$this->assertSame( $row['name'], $answer['body']['data']['rows'][0]['name'] );
		$this->assertSame( 'licences/' . $this->slug( $r ), $answer['body']['data']['rows'][0]['route'] );
		$this->assertSame( $row['state'], $answer['body']['live']['rows'][ $r->id() ]['state'] );
		$this->assertSame( '203.0.113.10', $answer['body']['live']['rows'][ $r->id() ]['details'] );
		$this->assertSame( array( 'label' => 'Order a license' ), array_intersect_key( $answer['body']['data']['buttons'][0] ?? array( 'label' => 'Order a license' ), array( 'label' => 1 ) ) );
	}

	public function test_an_addon_offers_the_customers_own_servers_and_a_limit_says_when(): void {
		$r    = $this->ready( array( 'kind' => 'addon', 'tier' => 'cloudlinux-solo' ) );
		$move = $this->answer( $r )['body']['live']['move'];
		$this->assertSame( array(), $move['own'], 'No Plesk server of this customer here.' );
		$this->assertSame( '', $move['moves'], 'Only an edition moves its add-ons with it.' );

		$this->assertTrue( \BeltoftServices\Jobs::start_action( $r, KeyMove::ACTION, 'Change server address', array( 'ip' => '203.0.113.60' ) ) );
		$this->run_jobs();
		$move = $this->answer( Resource::find( $r->id() ) )['body']['live']['move'];
		$this->assertNotSame( '', $move['limited'], 'The sentence of the daily limit stands where the form was.' );
	}

	public function test_the_menu_entry_and_words(): void {
		$this->assertSame( array( 'label' => 'Server licenses', 'route' => 'licences', 'order' => 80, 'icon' => 'M4 16a4 4 0 1 0 8 0a4 4 0 1 0-8 0M11 13l9-9M16 8l3 3' ), ( new V2Views() )->menu()[0] );
		$this->assertSame( 'You have no server licenses yet.', apply_filters( 'beltoft_services_v2_strings', array() )['licences_none'] );
	}
}

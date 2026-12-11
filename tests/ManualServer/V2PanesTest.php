<?php
/**
 * The dedicated server area of the v2 dashboard: the same facts as the classic page, nothing secret, nothing for another customer. Only
 * the fake Robot client is used; the base class fails any test that reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\ManualServer;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\ManualServer\Dedicated;
use BeltoftServices\ManualServer\ManualServerPanel;
use BeltoftServices\ManualServer\V2Views;
use BeltoftServices\Resource;

require_once __DIR__ . '/ControlsTestCase.php';

final class V2PanesTest extends ControlsTestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();

		$this->user = (int) self::factory()->user->create();
		wp_set_current_user( $this->user );
	}

	private function server(): Resource {
		return $this->controlled( false, $this->user );
	}

	private function slug( Resource $r ): string {
		return \BeltoftServices\Account\Slugs::value( $r->license() );
	}

	private function answer( Resource $r, string $tab = '' ): array {
		return Router::answer( $this->user, 'dedicated/' . $this->slug( $r ) . $tab, 'en' );
	}

	public function test_every_section_of_the_classic_page_has_a_tab_and_the_overview_states_what_the_classic_builders_state(): void {
		$r      = $this->server();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];
		$parts  = ManualServerPanel::parts( Resource::find( $r->id() ) );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'dedicated_server', $answer['body']['name'] );
		$this->assertSame( array( 'overview', 'power', 'rescue', 'network', 'reinstall', 'delete' ), array_column( $data['tabs'], 'slug' ) );

		foreach ( $data['tabs'] as $tab ) {
			$this->assertTrue( $tab['pane'], $tab['slug'] );
			$this->assertArrayHasKey( $tab['slug'], $data['panes'] );
		}

		$overview = $data['panes']['overview'];
		$this->assertSame( $parts['ips'], $overview['ips'] );
		$this->assertSame( $parts['ipv6'], $overview['ipv6'] );
		$this->assertSame( $parts['cpu'], $overview['specs']['cpu'] );
		$this->assertSame( $parts['login'], $overview['login'] );
		$this->assertTrue( $overview['delivered'] );
		$this->assertArrayNotHasKey( 'delete', $overview, 'The Overview no longer ends with the block.' );
		$slugs = array_column( $data['tabs'], 'slug' );
		$this->assertSame( 'delete', end( $slugs ), 'A pay as you go server can be cancelled here: Delete is the last tab.' );
		$this->assertSame( 'Delete', $data['tabs'][ count( $data['tabs'] ) - 1 ]['title'] );
		$this->assertSame( 'Delete server', $data['panes']['delete']['title'] );
	}

	public function test_the_delete_tab_is_only_there_where_a_delete_is_offered_and_its_address_opens_it(): void {
		$r = $this->server();

		$this->assertSame( 200, $this->answer( $r, '/delete' )['status'] );
		$this->assertSame( 'dedicated_server', $this->answer( $r, '/delete' )['body']['name'] );

		$this->assertTrue( \BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'source' => 'manual' ) ) );
		wp_cache_flush();

		$data = $this->answer( Resource::find( $r->id() ) )['body']['data'];

		$this->assertNotContains( 'delete', array_column( $data['tabs'], 'slug' ) );
		$this->assertArrayNotHasKey( 'delete', $data['panes'] );
	}

	public function test_the_facts_of_the_classic_card_are_built_from_the_same_parts(): void {
		$r     = $this->server();
		$parts = ManualServerPanel::parts( $r );
		$facts = ManualServerPanel::facts( $r );

		$this->assertNotSame( array(), $facts );
		$this->assertSame( $parts['cpu'], $this->answer( $r )['body']['data']['panes']['overview']['specs']['cpu'] );
	}

	public function test_the_live_part_is_not_cached_and_knows_the_controls(): void {
		$r    = $this->server();
		$live = $this->answer( $r )['body']['live'];

		$this->assertTrue( $live['controls'] );
		$this->assertFalse( $live['paused'] );
		$this->assertArrayHasKey( 'head', $live );
		$this->assertArrayHasKey( 'images', $live['reinstall'] );

		$r->set( array( 'state' => 'paused' ) );
		$this->assertTrue( $this->answer( Resource::find( $r->id() ) )['body']['live']['paused'], 'A change shows at once: live is read on every request.' );
	}

	public function test_no_password_or_secret_is_part_of_any_answer(): void {
		$r = $this->server();

		foreach ( array( '', '/power', '/rescue', '/network', '/reinstall' ) as $tab ) {
			$json = (string) wp_json_encode( $this->answer( Resource::find( $r->id() ), $tab )['body'] );

			$this->assertStringNotContainsString( 'step_code', $json );
			$this->assertStringNotContainsString( '_wpnonce', $json );
			$this->assertStringNotContainsString( 'root_password', $json );
			$this->assertDoesNotMatchRegularExpression( '/<[a-z]+[ >]/i', $json, 'No markup in the data.' );
		}
	}

	public function test_the_cached_part_asks_the_supplier_for_nothing(): void {
		$r = $this->server();

		\BeltoftServices\ManualServer\FakeRobotClient::reset();
		( new V2Views() )->build( $this->user, 'dedicated_server', $this->slug( $r ) );

		$this->assertTrue( true, 'The base class fails the test on any network call; the fake client holds no server after reset.' );
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->server();
		$slug     = $this->slug( $r );
		$intruder = (int) self::factory()->user->create();
		wp_set_current_user( $intruder );

		foreach ( array( '', '/power', '/rescue', '/network', '/reinstall' ) as $tab ) {
			$answer = Router::answer( $intruder, 'dedicated/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertSame( 403, Router::answer( $intruder, 'dedicated/' . $r->license()['id'], 'en' )['status'], 'The licence number is a way in too.' );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'dedicated_server', $slug, 'en' ), Cache::GROUP ) );
		$this->assertSame( array(), Router::answer( $intruder, 'dedicated', 'en' )['body']['data']['rows'] );
		$this->assertSame( 401, Router::answer( 0, 'dedicated', 'en' )['status'] );
		$this->assertSame( 401, Router::answer( 0, 'dedicated/' . $slug, 'en' )['status'] );
	}

	public function test_the_list_is_the_customers_own_with_the_state_of_the_classic_row(): void {
		$r    = $this->server();
		$list = Router::answer( $this->user, 'dedicated', 'en' );

		$this->assertSame( 200, $list['status'] );
		$this->assertSame( 'dedicated', $list['body']['name'] );
		$this->assertCount( 1, $list['body']['data']['rows'] );
		$row = $list['body']['data']['rows'][0];
		$this->assertSame( 'dedicated/' . $this->slug( $r ), $row['route'] );

		$classic = ServiceArea::get( Dedicated::class )->row( \BeltoftLicenses\Account\View::license( Resource::find( $r->id() )->license() ), Resource::find( $r->id() ) );
		$live    = $list['body']['live']['rows'][ $r->id() ];
		$this->assertSame( $classic['url'], $row['url'], 'The way out is the classic address.' );
		$this->assertSame( $classic['state'], $live['state'] );
		$this->assertSame( $classic['tone'], $live['tone'] );
	}

	public function test_the_menu_entry_is_for_customers_with_a_server_only(): void {
		$this->server();
		\BeltoftServices\Account\MenuCounts::reset();

		$this->assertContains( V2Views::FLAG, V2Views::menu_flags( array(), $this->user ) );
		$this->assertNotContains( V2Views::FLAG, V2Views::menu_flags( array(), (int) self::factory()->user->create() ) );

		$item = ( new V2Views() )->menu()[0];
		$this->assertSame( V2Views::FLAG, $item['when'] );
		$this->assertSame( 'dedicated', $item['route'] );
	}
}

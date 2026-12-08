<?php
/**
 * The backup storage area of the v2 dashboard: the same facts as the classic page, nothing secret, nothing for another customer. Only the
 * fake storage client is used; nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Storage;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Resource;
use BeltoftServices\Storage\Boxes;
use BeltoftServices\Storage\Storage;
use BeltoftServices\Storage\StorageCommands;
use BeltoftServices\Storage\StoragePanel;
use BeltoftServices\Storage\V2Views;

require_once __DIR__ . '/StorageTestCase.php';

final class V2PanesTest extends StorageTestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();

		$this->user = (int) self::factory()->user->create();
		wp_set_current_user( $this->user );
	}

	private function box(): Resource {
		return $this->ready_storage( array( 'user' => $this->user ) );
	}

	private function slug( Resource $r ): string {
		return \BeltoftServices\Account\Slugs::value( $r->license() );
	}

	private function answer( Resource $r, string $tab = '' ): array {
		return Router::answer( $this->user, 'storage/' . $this->slug( $r ) . $tab, 'en' );
	}

	public function test_every_section_of_the_classic_page_has_a_tab_and_the_panes_state_what_the_classic_builders_state(): void {
		$r      = $this->box();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];
		$c      = Boxes::connection( Resource::find( $r->id() ) );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'storage_box', $answer['body']['name'] );
		$this->assertSame( array( 'overview', 'access', 'snapshots', 'commands' ), array_column( $data['tabs'], 'slug' ) );

		foreach ( $data['tabs'] as $tab ) {
			$this->assertTrue( $tab['pane'], $tab['slug'] );
			$this->assertArrayHasKey( $tab['slug'], $data['panes'] );
			$this->assertNotSame( '', $tab['classic'] );
		}

		$overview = $data['panes']['overview'];
		$this->assertSame( $c['host'], $overview['host'] );
		$this->assertSame( $c['user'], $overview['user'] );
		$this->assertSame( Boxes::PORT_SFTP, $overview['port_sftp'] );
		$this->assertSame( Boxes::PORT_SSH, $overview['port_ssh'] );

		$tools = array();

		foreach ( $data['panes']['commands']['tools'] as $tool ) {
			$tools[ $tool['tool'] ] = $tool['lines'];
		}

		$this->assertSame( StorageCommands::for( (string) $c['host'], (string) $c['user'] ), $tools, 'The commands are the classic ones.' );
		$this->assertNotSame( array(), $tools );
	}

	public function test_the_live_part_is_what_the_provider_says_and_is_not_cached(): void {
		$r    = $this->box();
		$live = $this->answer( $r )['body']['live'];
		$c    = Boxes::connection( Resource::find( $r->id() ) );

		$this->assertTrue( $live['set_up'] );
		$this->assertFalse( $live['off'] );
		$this->assertSame( StoragePanel::status_text( Resource::find( $r->id() ) ), $live['facts']['status'] );
		$this->assertSame( Boxes::size_text( (int) $c['size_bytes'] ), $live['facts']['size'] );
		$this->assertSame( $c['country'], $live['facts']['location'] );
		$this->assertSame( (int) $c['percent'], $live['usage']['percent'] );
		$this->assertSame( array( 'ssh' => (bool) $c['ssh'], 'smb' => (bool) $c['smb'], 'webdav' => (bool) $c['webdav'] ), $live['access'] );
		$this->assertSame( array(), $live['snapshots'] );
		$this->assertSame( (string) ( (array) Resource::find( $r->id() )->get( 'storage_snapshot_plan' ) )['every'] ?? 'off', $live['plan']['every'] );

		// A snapshot made after the page was cached shows at once: the list is read on every request.
		$id = Boxes::id( Resource::find( $r->id() ) );
		$this->assertIsArray( $this->client->create_snapshot( $id, 'manual-test' ) );
		Boxes::forget_snapshots( $r );
		$again = $this->answer( Resource::find( $r->id() ) )['body'];
		$this->assertCount( 1, $again['live']['snapshots'] );
		$this->assertFalse( $again['live']['snapshots'][0]['automatic'] );
	}

	public function test_a_box_on_hold_shows_its_facts_and_no_snapshots(): void {
		$r = $this->box();
		$r->set( array( 'state' => 'paused' ) );
		$live = $this->answer( Resource::find( $r->id() ) )['body']['live'];

		$this->assertTrue( $live['off'] );
		$this->assertSame( \BeltoftServices\Storage\StoragePanel::status_text( Resource::find( $r->id() ) ), $live['facts']['status'] );
		$this->assertArrayNotHasKey( 'snapshots', $live );
	}

	public function test_a_box_that_is_not_set_up_says_so(): void {
		$r    = $this->storage_resource( array( 'user' => $this->user ) );
		$live = $this->answer( $r )['body']['live'];

		$this->assertFalse( $live['set_up'] );
		$this->assertArrayNotHasKey( 'facts', $live );
	}

	public function test_no_password_or_secret_is_part_of_any_answer(): void {
		$r      = $this->box();
		$secret = Boxes::password( Resource::find( $r->id() ) );
		$this->assertNotEmpty( $secret );

		foreach ( array( '', '/access', '/snapshots', '/commands' ) as $tab ) {
			$json = (string) wp_json_encode( $this->answer( Resource::find( $r->id() ), $tab )['body'] );

			$this->assertStringNotContainsString( (string) $secret, $json, 'The password is revealed by a call, never sent with the page.' );
			$this->assertStringNotContainsString( 'step_code', $json );
			$this->assertStringNotContainsString( '_wpnonce', $json );
			$this->assertStringNotContainsString( (string) $r->get( 'storage_password' ), $json, 'Not even the stored, encrypted copy.' );
			$this->assertDoesNotMatchRegularExpression( '/<[a-z]+[ >]/i', $json, 'No markup in the data.' );
		}

		$cached = wp_json_encode( wp_cache_get( Cache::key( $this->user, 'storage_box', $this->slug( $r ), 'en' ), Cache::GROUP ) );
		$this->assertStringNotContainsString( (string) $secret, (string) $cached );
	}

	public function test_the_cached_part_asks_the_provider_for_nothing(): void {
		$r = $this->box();
		$r->set( array( 'storage_checked_at' => 0 ) );
		delete_transient( Boxes::SNAPSHOTS_CACHE . $r->id() );

		( new V2Views() )->build( $this->user, 'storage_box', $this->slug( $r ) );

		$this->assertSame( 0, (int) Resource::find( $r->id() )->get( 'storage_checked_at' ), 'build() reads what the site stored; the provider is asked in live() only.' );
		$this->assertFalse( get_transient( Boxes::SNAPSHOTS_CACHE . $r->id() ) );
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->box();
		$slug     = $this->slug( $r );
		$intruder = (int) self::factory()->user->create();
		wp_set_current_user( $intruder );

		foreach ( array( '', '/access', '/snapshots', '/commands' ) as $tab ) {
			$answer = Router::answer( $intruder, 'storage/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertSame( 403, Router::answer( $intruder, 'storage/' . $r->license()['id'], 'en' )['status'], 'The licence number is a way in too.' );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'storage_box', $slug, 'en' ), Cache::GROUP ) );
		$this->assertSame( array(), Router::answer( $intruder, 'storage', 'en' )['body']['data']['rows'] );
		$this->assertSame( 401, Router::answer( 0, 'storage', 'en' )['status'] );
		$this->assertSame( 401, Router::answer( 0, 'storage/' . $slug, 'en' )['status'] );
	}

	public function test_the_list_is_the_customers_own_with_the_state_of_the_classic_row(): void {
		$r    = $this->box();
		$list = Router::answer( $this->user, 'storage', 'en' );

		$this->assertSame( 200, $list['status'] );
		$this->assertSame( 'storage', $list['body']['name'] );
		$this->assertCount( 1, $list['body']['data']['rows'] );
		$row = $list['body']['data']['rows'][0];
		$this->assertSame( 'storage/' . $this->slug( $r ), $row['route'] );

		$classic = ServiceArea::get( Storage::class )->row( \BeltoftLicenses\Account\View::license( Resource::find( $r->id() )->license() ), Resource::find( $r->id() ) );
		$live    = $list['body']['live']['rows'][ $r->id() ];
		$this->assertSame( $classic['name'], $row['name'] );
		$this->assertSame( $classic['url'], $row['url'], 'The way out is the classic address.' );
		$this->assertSame( $classic['state'], $live['state'] );
		$this->assertSame( $classic['tone'], $live['tone'] );
		$this->assertSame( $classic['details'], $live['details'] );
	}

	public function test_the_menu_entry_is_for_customers_with_a_box_only(): void {
		$this->box();
		\BeltoftServices\Account\MenuCounts::reset();

		$this->assertContains( V2Views::FLAG, V2Views::menu_flags( array(), $this->user ) );
		$this->assertNotContains( V2Views::FLAG, V2Views::menu_flags( array(), (int) self::factory()->user->create() ) );

		$item = ( new V2Views() )->menu()[0];
		$this->assertSame( V2Views::FLAG, $item['when'] );
		$this->assertSame( 'storage', $item['route'] );
	}

	public function test_the_shell_is_the_same_for_everybody_and_hides_the_entry_until_the_boot_names_the_flag(): void {
		$guest = \BeltoftServices\Account\V2\Shell::html( 'en' );
		$this->box();
		$mine = \BeltoftServices\Account\V2\Shell::html( 'en' );

		$this->assertSame( $guest, $mine, 'The shell does not depend on the customer.' );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*/storage/" data-v2 data-route="storage" data-when="storage" hidden style="--ico:[^"]+">#', $mine );
	}
}

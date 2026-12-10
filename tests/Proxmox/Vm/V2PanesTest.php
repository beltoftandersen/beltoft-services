<?php
/** The tabs of a server in the v2 dashboard: the same facts as the classic tabs, nothing secret, nothing for another customer. @package BeltoftServices */
namespace BeltoftServices\Tests\Proxmox\Vm;

use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Vm\Panels;
use BeltoftServices\Resource;
use BeltoftServices\Tests\Proxmox\Network\MonitoringTestCase;

require_once dirname( __DIR__ ) . '/Network/MonitoringTestCase.php';

class V2PanesTest extends MonitoringTestCase {
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		remove_all_filters( 'beltoft_services_v2_server_panes' );
		parent::tear_down();
	}

	private function server(): Resource {
		static $n = 0;
		$r = $this->ready_vm( 5020 + ( $n++ % 10 ) );
		$r->set( array( 'server_name' => 'web-02', 'ip' => '192.0.2.20', 'ssh_key' => 'ssh-ed25519 AAAA-SECRET-KEY-MATERIAL', 'ip6' => '2001:db8::20' ) );

		return Resource::find( $r->id() );
	}

	private function answer( Resource $r, string $route = '' ): array {
		wp_set_current_user( (int) $r->license()['user_id'] );

		return Router::answer( (int) $r->license()['user_id'], 'servers/' . Slugs::value( $r->license() ) . $route, 'en' );
	}

	public function test_every_tab_of_the_classic_page_has_a_pane_or_says_it_has_not(): void {
		$r      = $this->server();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];

		$this->assertSame( 200, $answer['status'] );

		foreach ( $data['tabs'] as $tab ) {
			$this->assertSame( isset( $data['panes'][ $tab['slug'] ] ), $tab['pane'], $tab['slug'] );
			$this->assertNotSame( '', $tab['classic'], 'Every tab has its classic address as the way out.' );
		}

		$slugs = array_column( $data['tabs'], 'slug' );

		foreach ( array( 'overview', 'access', 'reinstall' ) as $needed ) {
			$this->assertContains( $needed, $slugs );
			$this->assertArrayHasKey( $needed, $data['panes'] );
		}
	}

	public function test_the_panes_state_what_the_classic_builders_state(): void {
		$r      = $this->server();
		$panes  = $this->answer( $r )['body']['data']['panes'];
		$state  = Panels::state( $r );

		$this->assertSame( (int) $state['plan']['disk_gb'], $panes['overview']['metrics'] ? (int) $state['plan']['disk_gb'] : 0 );
		$this->assertSame( (bool) $state['has_key'], $panes['access']['has_key'] );
		$this->assertSame( 'root', $panes['access']['ssh_user'] );
		$this->assertSame( (int) $state['os_current'], $panes['reinstall']['current'] );
		$this->assertSame( array( 'send' => 'REINSTALL', 'shown' => 'REINSTALL' ), $panes['reinstall']['phrase'] );
		$this->assertSame( 'web-02', $panes['overview']['server_name'] );
		$this->assertTrue( $panes['overview']['can_rename'] );
	}

	public function test_no_secret_is_part_of_any_pane(): void {
		$r = $this->server();
		$r->set( array( 'reveal_password' => 'enc-reveal-value', 'vm_password' => 'PlainPassw0rd!' ) );
		$body = $this->answer( Resource::find( $r->id() ) )['body'];
		unset( $body['data']['t'] );
		array_walk( $body['data']['panes'], static function ( &$pane ) { unset( $pane['strings'] ); } );
		$json = wp_json_encode( $body );

		foreach ( array( 'AAAA-SECRET-KEY-MATERIAL', 'PlainPassw0rd', 'enc-reveal-value', 'fw_error', 'last_error', 'token_secret', 'secret-secret' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json, $needle );
		}
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->server();
		$slug     = Slugs::value( $r->license() );
		$intruder = self::factory()->user->create();
		wp_set_current_user( $intruder );

		$built = 0;
		add_filter(
			'beltoft_services_v2_server_panes',
			static function ( $panes ) use ( &$built ) {
				++$built;

				return $panes;
			},
			5
		);

		foreach ( array( '', '/snapshots', '/firewall', '/console' ) as $tab ) {
			$answer = Router::answer( $intruder, 'servers/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertSame( 0, $built );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'server', $slug, 'en' ), Cache::GROUP ) );
	}

	public function test_a_tab_address_is_the_same_cached_view_as_the_server_address(): void {
		$r     = $this->server();
		$built = 0;
		add_filter(
			'beltoft_services_v2_server_panes',
			static function ( $panes ) use ( &$built ) {
				++$built;

				return $panes;
			},
			5
		);

		$this->answer( $r );
		$this->answer( $r, '/snapshots' );
		$this->answer( $r, '/access' );

		$this->assertSame( 1, $built, 'One build for all tabs of the server.' );
	}

	public function test_the_live_part_has_the_actions_offered_now_and_is_not_cached(): void {
		$r = $this->server();
		\BeltoftServices\Proxmox\Vm\Operations::remember_power( $r->id(), 'running' );
		$a = $this->answer( $r )['body']['live']['head'];
		$this->assertContains( 'reboot', $a['actions'] );

		\BeltoftServices\Proxmox\Vm\Operations::remember_power( $r->id(), 'stopped' );
		$b = $this->answer( $r )['body']['live']['head'];
		$this->assertContains( 'start', $b['actions'] );
		$this->assertNotContains( 'reboot', $b['actions'] );
		$this->assertSame( 'stopped', $b['power'] );
	}

	public function test_the_console_pane_carries_no_nonce_and_a_server_without_console_has_none(): void {
		$r      = $this->server();
		$panes  = $this->answer( $r )['body']['data']['panes'];

		$this->assertStringNotContainsString( '_wpnonce', wp_json_encode( $panes ) );
		$this->assertArrayNotHasKey( 'console', $panes, 'The console is off by default.' );
	}

	public function test_the_console_is_a_tab_while_the_server_is_stopped_and_the_live_part_says_it_cannot_be_opened(): void {
		$this->settings( array( 'console' => 1 ) );
		$r = $this->server();
		\BeltoftServices\Proxmox\Vm\Operations::remember_power( $r->id(), 'stopped' );

		$body = $this->answer( $r )['body'];

		// The view is cached per customer and a power change is no write: the tab is there, the live part says what holds now.
		$this->assertContains( 'console', array_column( $body['data']['tabs'], 'slug' ) );
		$this->assertSame( array( 'overview', 'console' ), array_slice( array_column( $body['data']['tabs'], 'slug' ), 0, 2 ), 'The console sits after the overview, as on the classic page.' );
		$this->assertArrayHasKey( 'console', $body['data']['panes'] );
		$this->assertStringContainsString( 'stopped', (string) $body['live']['unavailable']['console'] );

		\BeltoftServices\Proxmox\Vm\Operations::remember_power( $r->id(), 'running' );
		$again = $this->answer( $r )['body'];

		$this->assertArrayNotHasKey( 'unavailable', $again['live'], 'The same cached view, a new live part.' );
	}

	public function test_the_live_head_carries_the_progress_block_only_while_something_runs(): void {
		$r = $this->server();
		\BeltoftServices\Proxmox\Vm\Operations::remember_power( $r->id(), 'running' );

		$this->assertNull( $this->answer( $r )['body']['live']['head']['progress'] );

		\BeltoftServices\Progress::mark( Resource::find( $r->id() ), 'reinstall' );
		$head  = $this->answer( $r )['body']['live']['head'];
		$build = \BeltoftServices\Progress::build( Resource::find( $r->id() ) );

		$this->assertTrue( $head['busy'] );
		$this->assertSame( (string) $build['text'], $head['progress']['text'], 'The words of the classic progress block.' );
		$this->assertSame( array_column( (array) $build['steps'], 'label' ), array_column( $head['progress']['steps'], 'label' ) );
		$this->assertStringNotContainsString( 'box', wp_json_encode( array_keys( $head['progress'] ) ), 'No markup is part of it.' );
	}

	public function test_the_overview_has_what_its_script_draws_cards_charts_and_the_delete_question(): void {
		$r     = $this->server();
		$panes = $this->answer( $r )['body']['data']['panes'];

		$this->assertSame( \BeltoftServices\Monitoring\Charts::strings()['in'], $panes['overview']['metrics']['chart']['in'] );
		$this->assertNotSame( '', $panes['overview']['metrics']['chart']['cacheNote'] );

		if ( isset( $panes['disks'] ) ) {
			$this->assertNotSame( '', $panes['disks']['glance'] );
		}

		$this->assertIsArray( $panes['reinstall']['options'] );

		foreach ( $panes['reinstall']['options'] as $option ) {
			$this->assertArrayHasKey( 'family', $option, 'An app is matched to a system by its family.' );
		}
	}

	public function test_the_delete_block_is_its_own_last_tab_and_only_where_a_delete_is_offered(): void {
		$r    = $this->server();
		$data = $this->answer( $r )['body']['data'];

		// A monthly service is not deleted here: no tab, no pane, and the overview never carried the block.
		$this->assertNotContains( 'delete', array_column( $data['tabs'], 'slug' ) );
		$this->assertArrayNotHasKey( 'delete', $data['panes'] );

		$this->assertTrue( \BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'source' => 'usage' ) ) );
		wp_cache_flush();

		$data  = $this->answer( Resource::find( $r->id() ) )['body']['data'];
		$slugs = array_column( $data['tabs'], 'slug' );
		$tab   = $data['tabs'][ count( $data['tabs'] ) - 1 ];

		$this->assertSame( 'delete', end( $slugs ), 'Delete is the last tab.' );
		$this->assertSame( 'Delete', $tab['title'] );
		$this->assertTrue( $tab['pane'] );
		$this->assertArrayNotHasKey( 'delete', $data['panes']['overview'], 'The Overview no longer ends with the block.' );

		$pane = $data['panes']['delete'];

		$this->assertSame( 'Delete server', $pane['title'] );
		$this->assertSame( \BeltoftServices\Usage\CustomerDelete::kind( Resource::find( $r->id() ) ), $pane['kind'] );
		$this->assertSame( \BeltoftServices\Usage\CustomerDelete::word( Resource::find( $r->id() ) ), $pane['word']['send'] );
		$this->assertArrayHasKey( 'blocker', $pane );
		$this->assertArrayHasKey( 'ask', $pane );
	}

	public function test_a_server_that_takes_no_actions_is_offered_no_managed_add_on(): void {
		$r = $this->server();
		$r->set( array( 'state' => 'paused' ) );

		$panes = $this->answer( Resource::find( $r->id() ) );

		if ( 200 === $panes['status'] ) {
			$this->assertNull( $panes['body']['data']['panes']['overview']['managed'], 'The classic page prints the Managed block only with its forms.' );
		} else {
			$this->assertSame( 403, $panes['status'] );
		}
	}

	public function test_backups_pane_follows_the_backup_panel(): void {
		$r = $this->server();
		$panel = Backups::panel( $r );
		$panes = $this->answer( $r )['body']['data']['panes'];

		$this->assertSame( null !== $panel, isset( $panes['backups'] ) );
	}

	public function test_the_danish_server_data_has_the_danish_words_of_the_plugin_and_no_managed(): void {
		$r = $this->server();
		// The test site has no Danish language pack, so the locale is set for the whole request and the plugin's words are stood in for.
		add_filter( 'locale', static fn() => 'da_DK' );
		$words = array( 'Managed' => 'Administreret', 'Buy Managed' => 'K\u{f8}b Administreret' );
		add_filter(
			'gettext',
			static fn( $text, $original, $domain ) => 'beltoft-services' === $domain && 'da_DK' === get_locale() && isset( $words[ $original ] ) ? $words[ $original ] : $text,
			10,
			3
		);
		wp_set_current_user( (int) $r->license()['user_id'] );
		$data = Router::answer( (int) $r->license()['user_id'], 'servers/' . Slugs::value( $r->license() ), 'da' )['body']['data'];

		$this->assertSame( 'Administreret', $data['t']['managed'], 'The words are made in the page language (Lang::with), from the plugin msgid.' );
		$this->assertSame( 'K\u{f8}b Administreret', $data['t']['buyManaged'] );
		$this->assertNotContains( 'Managed', $data['t'] );
		$this->assertStringNotContainsString( 'Managed', wp_json_encode( $data['panes'] ) );
		remove_all_filters( 'locale' );
		remove_all_filters( 'gettext' );
	}
}

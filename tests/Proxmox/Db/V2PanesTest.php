<?php
/**
 * The tabs of a managed database in the v2 dashboard: the same facts as the classic page, nothing secret, nothing for another customer.
 * Only the fake client is used; mail goes to the owner's address.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Proxmox\Db;

use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Drivers\Registry;
use BeltoftServices\Jobs;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Db\DbAccess;
use BeltoftServices\Proxmox\Db\DbCard;
use BeltoftServices\Proxmox\Db\DbDriver;
use BeltoftServices\Proxmox\Db\DbGuest;
use BeltoftServices\Proxmox\Pve\Clusters;
use BeltoftServices\Proxmox\Pve\FakeClient;
use BeltoftServices\Proxmox\Network\PrivateNets;
use BeltoftServices\Proxmox\Vm\ProxmoxDriver;
use BeltoftServices\Proxmox\Vm\ProxmoxJobs;
use BeltoftServices\Proxmox\Vm\Schema;
use BeltoftServices\Resource;
use BeltoftServices\Tests\TestCase;

class V2DbPanesDriver extends DbDriver {

	public function nap( int $seconds ): void {
		unset( $seconds );
	}
}

class V2PanesTest extends TestCase {

	private const SECRET = 'secret-secret-secret-1';
	private const OWNER  = 'christian.beltoft@gmail.com';

	/** @var FakeClient */
	private $fake;

	/** @var array<int, array<string, mixed>> */
	private $mails = array();

	public function set_up(): void {
		parent::set_up();

		$key = base64_encode( random_bytes( 32 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test key.
		add_filter( 'beltoft_services_key', fn() => $key );

		$this->mails = array();
		add_filter(
			'pre_wp_mail',
			function ( $pre, $atts ) {
				unset( $pre );
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
		add_filter( 'beltoft_services_proxmox_pause', fn() => function ( int $seconds ): void {
			$this->fake->elapse( $seconds );
		}, 20 );

		$this->wipe();
		delete_option( Clusters::OPTION );
		$this->settings( array( 'task_wait' => 5, 'pause_all' => 0, 'admin_email' => self::OWNER, 'monitor_alerts' => 'on' ) );

		$this->fake = new FakeClient( true );
		add_filter( 'beltoft_services_proxmox_client', fn() => $this->fake );
		add_filter(
			'beltoft_services_drivers',
			function ( $drivers ) {
				$drivers['proxmox-db'] = new V2DbPanesDriver();
				$drivers['proxmox']    = new ProxmoxDriver();
				return $drivers;
			}
		);

		$this->fake->add_node( 'node-a' );
		$this->fake->add_vm(
			array(
				'vmid'     => 9100,
				'node'     => 'node-a',
				'name'     => 'postgres-template',
				'template' => 1,
				'config'   => array(
					'scsi0'  => 'disk-store:vm-9100-disk-0,size=10G',
					'net0'   => 'virtio=AA:BB:CC:DD:EE:FF,bridge=vmbr0',
					'memory' => 512,
					'cores'  => 1,
				),
			)
		);
		$this->save_cluster();
		$this->assertTrue( PrivateNets::add( 1000, '10.64.0.0/28' ) );
		set_transient( \BeltoftServices\Proxmox\Pve\Placement::CAPACITY_PREFIX . 'lab', array( array( 'node' => 'node-a', 'status' => 'online', 'maxmem' => 68719476736, 'mem' => 0 ) ), HOUR_IN_SECONDS );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		as_unschedule_all_actions( Jobs::SWEEP, array(), Jobs::GROUP );
		ProxmoxJobs::unschedule();
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_key' );
		remove_all_filters( 'beltoft_services_proxmox_client' );
		remove_all_filters( 'beltoft_services_proxmox_pause' );
		remove_all_filters( 'pre_wp_mail' );
		delete_option( Clusters::OPTION );
		$this->wipe();
		ProxmoxJobs::unschedule();
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;

		foreach ( array( 'vms', 'ips', 'private_ips', 'private_nets' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture reset.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::tables()[ $table ] ) );
		}
	}

	/**
	 * @param array<string, mixed> $over Cluster overrides.
	 */
	private function save_cluster( array $over = array() ): void {
		$this->assertTrue(
			Clusters::save(
				'lab',
				array_merge(
					array(
						'label'                  => 'Lab cluster',
						'api_url'                => 'https://pve.example.invalid:8006',
						'token_id'               => 'svc@pve!beltoft',
						'token_secret'           => self::SECRET,
						'client'                 => 'fake',
						'pool_api'               => 'pools',
						'nodes'                  => 'node-a',
						'storage'                => 'disk-store',
						'cloudinit_storage'      => 'ci-store',
						'backup_storage'         => 'backup-store',
						'bridge'                 => 'vmbr9',
						'private_bridge'         => 'vmbr2',
						'boot_disk'              => 'scsi0',
						'gateway'                => '192.0.2.1',
						'nameservers'            => '192.0.2.53',
						'prefix'                 => '24',
						'vmid_min'               => '5000',
						'vmid_max'               => '5099',
						'templates'              => '9100 = PostgreSQL 18',
						'template_families_text' => '9100 = postgres-18',
						'vendor_snippet'         => 'local:snippets/vm-vendor-cloudinit-v2.yaml',
						'db_vendor_snippet'      => 'local:snippets/vm-vendor-cloudinit-db-v1.yaml',
						'block_smtp'             => '1',
					),
					$over
				)
			)
		);

		// Jobs that walk the clusters only touch one that keeps its fake state.
		$stored        = get_option( Clusters::OPTION );
		$stored['lab'] = array_merge( $stored['lab'], array( 'persist' => 1 ) );
		update_option( Clusters::OPTION, $stored, false );
	}

	/**
	 * A database that is built and ready, with a healthy guest.
	 *
	 * @param array<string, mixed> $plan    Plan overrides.
	 * @param bool                $backups True: its plan has the Daily backups option (30 days, unless the overrides say otherwise); false: a database without it.
	 */
	private function ready_db( array $plan = array(), bool $backups = true ): Resource {
		$product = $this->service_product(
			'proxmox-db',
			array_merge( array( 'cluster' => 'lab', 'template' => 9100, 'engine' => 'postgres', 'major' => 18, 'cores' => 2, 'memory_mb' => 4096, 'disk_gb' => 20, 'public_ip' => 0 ), $backups ? array( 'backup_days' => 30 ) : array(), $plan ),
			array( 'max' => 3 )
		);
		$license = $this->service_license( $product, array( 'fire' => false, 'email' => self::OWNER ) );
		$r       = Resource::create( $license, Registry::get( 'proxmox-db' ), Product::plan( $product->get_id() ) );
		$this->assertInstanceOf( Resource::class, $r );

		$driver = Registry::get( 'proxmox-db' );
		$first  = $driver->provision( Resource::find( $r->id() ) );
		$this->assertTrue( $first->is_poll(), $first->error() );
		$request = (string) Resource::find( $r->id() )->get( 'db_request' );
		$this->fake->set_guest_file( 5000, DbGuest::STATUS, wp_json_encode( array( 'request' => $request, 'state' => 'ready', 'step' => 'complete', 'updated' => gmdate( 'c' ) ) ) );
		$this->fake->set_guest_file( 5000, DbGuest::CREDENTIALS, wp_json_encode( array( 'request' => $request, 'password' => 'Abcdefghijklmnopqrstuvwxyz012345', 'ca_pem' => "-----BEGIN CERTIFICATE-----\nMIIBszCCAVmgAwIBAgIUQ2VydGlmaWNhdGVGb3JUZXN0aW5nMAoGCCqGSM49BAMC\n-----END CERTIFICATE-----\n", 'fingerprint' => '00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF' ) ) );
		$this->assertTrue( $driver->provision( Resource::find( $r->id() ) )->is_poll() );
		$this->health( array( 'ok' => true ) );
		$done = $driver->provision( Resource::find( $r->id() ) );
		$this->assertTrue( $done->is_done(), $done->error() );
		$this->assertTrue( Resource::find( $r->id() )->set( array_merge( $done->meta(), array( 'state' => 'ready', 'desired' => 'ready', 'task' => null )) ) );

		return Resource::find( $r->id() );
	}

	/**
	 * Writes the guest's health file.
	 *
	 * @param array<string, mixed> $over Values over a healthy reading.
	 */
	private function health( array $over = array(), bool $raw = false ): void {
		$this->fake->set_guest_file( 5000, DbGuest::HEALTH, $raw ? (string) $over['raw'] : wp_json_encode( array_merge( array( 'updated' => gmdate( 'c' ), 'ok' => true, 'connections' => 3, 'disk_percent' => 10, 'last_dump' => time() - HOUR_IN_SECONDS, 'bans' => 0, 'cert_expires' => time() + 300 * DAY_IN_SECONDS ), $over ) ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */

	public function test_every_tab_of_the_classic_page_has_a_pane_and_a_way_out(): void {
		$r      = $this->ready_db();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'database', $answer['body']['name'] );

		foreach ( $data['tabs'] as $tab ) {
			$this->assertSame( isset( $data['panes'][ $tab['slug'] ] ), $tab['pane'], $tab['slug'] );
			$this->assertNotSame( '', $tab['classic'], 'Every tab has its classic address as the way out.' );
		}

		foreach ( array( 'overview', 'access', 'network', 'backups', 'password' ) as $needed ) {
			$this->assertContains( $needed, array_column( $data['tabs'], 'slug' ) );
			$this->assertArrayHasKey( $needed, $data['panes'] );
		}
	}

	public function test_the_delete_block_is_its_own_last_tab_and_only_where_a_delete_is_offered(): void {
		$r    = $this->ready_db();
		$data = $this->answer( $r )['body']['data'];

		$this->assertNotContains( 'delete', array_column( $data['tabs'], 'slug' ), 'A monthly database is not deleted here.' );
		$this->assertArrayNotHasKey( 'delete', $data['panes'] );

		$this->assertTrue( \BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'source' => 'usage' ) ) );
		wp_cache_flush();

		$data  = $this->answer( Resource::find( $r->id() ) )['body']['data'];
		$slugs = array_column( $data['tabs'], 'slug' );
		$tab   = $data['tabs'][ count( $data['tabs'] ) - 1 ];

		$this->assertSame( 'delete', end( $slugs ), 'Delete is the last tab.' );
		$this->assertSame( 'Delete', $tab['title'] );
		$this->assertTrue( $tab['pane'] );
		$this->assertArrayNotHasKey( 'delete', $data['panes']['overview'] );
		$this->assertSame( 'Delete database', $data['panes']['delete']['title'] );
		$this->assertSame( \BeltoftServices\Usage\CustomerDelete::word( Resource::find( $r->id() ) ), $data['panes']['delete']['word']['send'] );
	}

	public function test_the_panes_state_what_the_classic_builder_states(): void {
		$r     = $this->ready_db();
		$view  = DbCard::view( $r );
		$panes = $this->answer( $r )['body']['data']['panes'];

		$this->assertSame( 'ready', $panes['overview']['kind'] );
		$this->assertSame( (string) $view['engine'], $panes['overview']['engine'] );
		$this->assertSame( (string) $view['size'], $panes['overview']['size'] );
		$this->assertSame( (string) $view['host'], $panes['overview']['host'] );
		$this->assertSame( (int) $view['port'], $panes['overview']['port'] );
		$this->assertSame( (string) $view['user'], $panes['overview']['user'] );
		$this->assertSame( count( $view['connections'] ), count( $panes['overview']['connections'] ) );
		$this->assertSame( (int) $view['storage']['gb'], $panes['overview']['storage']['gb'] );
		$this->assertStringContainsString( (string) $view['storage']['gb'] . ' GB', $panes['overview']['storage']['text'], 'The storage block always says how much storage there is.' );
		$this->assertNotSame( '', (string) ( $panes['overview']['managed']['text'] ?? 'x' ) );
		$this->assertSame( (int) $view['backups']['days'], $panes['backups']['days'] );
		$this->assertSame( array( 'send', 'shown' ), array_keys( $panes['password']['phrase'] ) );
		$this->assertSame( array( 'send', 'shown' ), array_keys( $panes['access']['phrase'] ) );
		$this->assertSame( (int) $view['access']['max'], $panes['access']['max'] );
	}

	public function test_no_secret_is_part_of_any_answer(): void {
		$r    = $this->ready_db();
		$body = $this->answer( $r )['body'];
		$json = (string) wp_json_encode( $body );

		$this->assertStringNotContainsString( 'Abcdefghijklmnopqrstuvwxyz012345', $json, 'The password is revealed by a call, never sent with the page.' );
		$this->assertStringNotContainsString( 'BEGIN CERTIFICATE', $json );
		$this->assertStringNotContainsString( '_wpnonce', $json, 'The certificate link carries a nonce: the page builds it.' );
		$this->assertStringContainsString( 'PASSWORD', $json, 'The connection lines hold the word the page replaces.' );
		$this->assertArrayNotHasKey( 'mac', $body['data']['panes']['network']['view'] );
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->ready_db();
		$slug     = Slugs::value( $r->license() );
		$intruder = self::factory()->user->create();
		wp_set_current_user( $intruder );

		foreach ( array( '', '/access', '/backups', '/password' ) as $tab ) {
			$answer = Router::answer( $intruder, 'databases/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'database', $slug, 'en' ), Cache::GROUP ) );
	}

	public function test_the_live_part_follows_the_power_and_is_not_cached(): void {
		$r = $this->ready_db();
		$a = $this->answer( $r )['body'];

		$this->assertSame( 'running', $a['live']['head']['power'] );
		$this->assertTrue( $a['live']['head']['show_power'] );
		$this->assertFalse( $a['live']['flags']['stopped'] );
		$this->assertTrue( $a['live']['flags']['can_reveal'] );
		$this->assertContains( 'shutdown', $a['live']['head']['actions'] );

		Resource::find( $r->id() )->set( array( 'power' => 'stopped' ) );
		$b = $this->answer( Resource::find( $r->id() ) )['body'];

		$this->assertSame( $a['data']['panes']['overview']['host'], $b['data']['panes']['overview']['host'] );
		$this->assertSame( DbCard::view( Resource::find( $r->id() ) )['stopped'], $b['live']['flags']['stopped'], 'The live flags are those of the classic builder, read again.' );
	}

	public function test_the_list_is_the_customers_own_and_cached_as_long_as_the_base(): void {
		$r    = $this->ready_db();
		$uid  = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$list = Router::answer( $uid, 'databases', 'en' );

		$this->assertSame( 200, $list['status'] );
		$this->assertCount( 1, $list['body']['data']['rows'] );
		$this->assertSame( 'databases/' . Slugs::value( $r->license() ), $list['body']['data']['rows'][0]['route'] );
		$this->assertContains( 'databases', \BeltoftServices\Account\V2\Shell::long_cached() );

		$other = self::factory()->user->create();
		wp_set_current_user( $other );
		$empty = Router::answer( $other, 'databases', 'en' );
		$this->assertSame( array(), $empty['body']['data']['rows'] );
	}

	public function test_a_list_row_carries_the_flags_of_the_head(): void {
		$r   = $this->ready_db();
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$list = Router::answer( $uid, 'databases', 'en' )['body'];
		$head = $this->answer( $r )['body']['live']['head'];
		$row  = $list['live']['rows'][ $r->id() ];

		$this->assertSame( $head['show_power'], $row['show_power'] );
		$this->assertSame( $head['power'], $row['power'] );
		$this->assertSame( $head['power_busy'], $row['power_busy'] );
	}

	public function test_the_overview_block_takes_the_place_of_the_classic_databases_section(): void {
		$r   = $this->ready_db();
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$ov = Router::answer( $uid, 'overview', 'en' )['body']['data'];

		$this->assertContains( 'databases', array_column( $ov['blocks'], 'key' ) );
		$this->assertNotContains( 'databases', array_column( $ov['sections'], 'key' ) );
	}

	private function answer( Resource $r, string $route = '' ): array {
		wp_set_current_user( (int) $r->license()['user_id'] );

		return Router::answer( (int) $r->license()['user_id'], 'databases/' . Slugs::value( $r->license() ) . $route, 'en' );
	}
}

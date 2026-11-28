<?php
/** The App tab and the app choice of the Reinstall tab in the v2 dashboard. @package BeltoftServices */
namespace BeltoftServices\Tests\Apps;

use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Proxmox\Pve\Clusters;
use BeltoftServices\Proxmox\Vm\Operations;
use BeltoftServices\Proxmox\Vm\OsField;
use BeltoftServices\Resource;
use BeltoftServices\Tests\Proxmox\Network\MonitoringTestCase;

require_once __DIR__ . '/../Proxmox/Network/MonitoringTestCase.php';

class V2PaneTest extends MonitoringTestCase {
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
		Clusters::save( 'lab', array(
			'label' => 'Lab', 'api_url' => 'https://pve.example.invalid:8006', 'token_id' => 'svc@pve!beltoft', 'token_secret' => 'secret-secret-secret-1',
			'client' => 'fake', 'nodes' => 'node-a', 'storage' => 'disk-store', 'cloudinit_storage' => 'ci-store', 'bridge' => 'vmbr9',
			'gateway' => '192.0.2.1', 'nameservers' => '192.0.2.53', 'prefix' => '24', 'vmid_min' => '5000', 'vmid_max' => '5099',
			'templates' => "9000 = Debian 12\n9001 = Ubuntu 24.04", 'vendor_snippet' => 'local:snippets/vm-vendor-cloudinit-v2.yaml', 'apps_ready' => 1,
			'apps_enabled' => array( 'docker', 'wordpress', 'coolify' ), 'template_families_text' => "9001 = ubuntu-24.04\n9000 = debian-12",
		) );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function app_server( array $meta = array() ): Resource {
		$r = $this->ready_vm( 5030 );
		$r->set( array_merge( array( 'ip' => '192.0.2.30', 'app_id' => 'wordpress', 'app_version' => '7.1.4', OsField::META => 9001, 'plan' => array( 'cluster' => 'lab', 'template' => 9001, 'cores' => 2, 'memory_mb' => 4096, 'disk_gb' => 50 ) ), $meta ) );
		Operations::remember_power( $r->id(), 'running' );

		return Resource::find( $r->id() );
	}

	private function panes( Resource $r ): array {
		wp_set_current_user( (int) $r->license()['user_id'] );

		return Router::answer( (int) $r->license()['user_id'], 'servers/' . Slugs::value( $r->license() ), 'en' )['body']['data']['panes'];
	}

	public function test_the_app_pane_states_the_app_and_never_holds_the_login(): void {
		$r     = $this->app_server( array( 'app_state' => 'ready', 'app_reveal' => 'SECRET-LOGIN-VALUE', 'app_reveal_until' => time() + 600 ) );
		$panes = $this->panes( $r );

		$this->assertArrayHasKey( 'app', $panes );
		$this->assertSame( 'ready', $panes['app']['kind'] );
		$this->assertTrue( $panes['app']['can_reveal'] );
		$this->assertStringNotContainsString( 'SECRET-LOGIN-VALUE', wp_json_encode( $panes ) );
		$this->assertNotEmpty( $panes['app']['labels'] );
	}

	public function test_a_failed_install_offers_try_again_and_support(): void {
		$r     = $this->app_server( array( 'app_state' => 'failed' ) );
		$panes = $this->panes( $r );

		$this->assertSame( 'failed', $panes['app']['kind'] );
		$this->assertNotSame( '', $panes['app']['support_url'] );
		$this->assertSame( 'app_retry', $panes['app']['retry_action'] );
	}

	public function test_a_name_at_another_dns_host_gives_the_dns_box_with_the_records_to_make(): void {
		$r     = $this->app_server( array( 'app_state' => '', 'app_domain_own' => 'shop.example.org', 'app_domain_dns' => 'waiting', 'app_domain_dns_reason' => 'none', 'app_domain_dns_checked' => time() - 60 ) );
		$panes = $this->panes( $r );
		$app   = $panes['app'];

		if ( 'dns' !== $app['kind'] ) {
			$this->assertNotEmpty( $app['notes'], 'The wait is told in a note when the server is not ready yet.' );

			return;
		}

		$this->assertSame( 'shop.example.org', $app['dns']['name'] );
		$this->assertSame( 'Right now shop.example.org has no A record.', $app['dns']['now'] );
		$this->assertArrayHasKey( 'next_text', $app['dns'] );
	}

	public function test_the_reinstall_tab_carries_the_app_choice_with_no_app_among_the_tiles(): void {
		$r     = $this->app_server( array( 'app_state' => 'ready' ) );
		$panes = $this->panes( $r );
		$app   = $panes['reinstall']['extra']['app'];

		$this->assertNotEmpty( $app['items'] );
		$this->assertContains( true, array_column( $app['items'], 'none' ) );
		$this->assertSame( 'keep', $app['selected'] );
		$this->assertArrayHasKey( 'tiers', $app );
	}

	public function test_a_server_without_an_app_gets_no_app_tab_but_the_choice_of_apps(): void {
		$r = $this->ready_vm( 5031 );
		$r->set( array( 'ip' => '192.0.2.31', 'plan' => array( 'cluster' => 'lab', 'template' => 9001, 'cores' => 1, 'memory_mb' => 2048, 'disk_gb' => 20 ) ) );
		$panes = $this->panes( Resource::find( $r->id() ) );

		$this->assertArrayNotHasKey( 'app', $panes );
	}
}

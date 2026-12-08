<?php
/** What bumps a customer's v2 cache version. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Resource;
use BeltoftServices\Tests\Proxmox\Network\MonitoringTestCase;

require_once dirname( __DIR__, 2 ) . '/Proxmox/Network/MonitoringTestCase.php';

class InvalidationTest extends MonitoringTestCase {
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
	}

	private function owner( Resource $r ): int {
		return (int) $r->license()['user_id'];
	}

	public function test_a_resource_write_bumps_its_owner_only(): void {
		$r     = $this->ready_vm();
		$mine  = $this->owner( $r );
		$other = self::factory()->user->create();
		$a     = Cache::version( $mine );
		$b     = Cache::version( $other );

		$r->set( array( 'ip' => '192.0.2.77' ) );

		$this->assertNotSame( $a, Cache::version( $mine ) );
		$this->assertSame( $b, Cache::version( $other ) );
	}

	public function test_a_progress_marker_is_a_resource_write(): void {
		$r    = $this->ready_vm();
		$mine = $this->owner( $r );
		$a    = Cache::version( $mine );

		\BeltoftServices\Progress::mark( $r, 'reboot', 'Restart' );

		$this->assertNotSame( $a, Cache::version( $mine ) );
	}

	public function test_a_licence_change_bumps_its_owner(): void {
		$r    = $this->ready_vm();
		$mine = $this->owner( $r );
		$a    = Cache::version( $mine );

		\BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'status' => 'suspended' ) );

		$this->assertNotSame( $a, Cache::version( $mine ) );
	}

	public function test_a_guest_licence_with_the_customers_email_bumps_that_customer(): void {
		$user  = self::factory()->user->create( array( 'user_email' => 'guest-match@example.com' ) );
		$a     = Cache::version( $user );
		$r     = $this->ready_vm();
		$other = Cache::version( $this->owner( $r ) );

		\BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'email' => 'guest-match@example.com', 'user_id' => null ) );

		$this->assertNotSame( $a, Cache::version( $user ) );
		$this->assertNotSame( $other, Cache::version( $this->owner( $r ) ), 'The old owner loses it too.' );
	}

	public function test_a_subscription_status_change_bumps_the_subscription_customer(): void {
		$user = self::factory()->user->create();
		$sub  = wcs_create_subscription( array( 'customer_id' => $user, 'billing_period' => 'month', 'billing_interval' => 1, 'status' => 'active' ) );
		$a    = Cache::version( $user );
		$b    = Cache::version( self::factory()->user->create() );

		$sub->update_status( 'on-hold' );

		$this->assertNotSame( $a, Cache::version( $user ) );
		$this->assertNotSame( '', $b );
	}

	public function test_an_order_status_change_bumps_the_order_customer(): void {
		$user  = self::factory()->user->create();
		$order = wc_create_order( array( 'customer_id' => $user ) );
		$a     = Cache::version( $user );

		$order->update_status( 'processing' );

		$this->assertNotSame( $a, Cache::version( $user ) );
	}

	public function test_settings_and_product_edits_bump_the_global_version(): void {
		$g = Cache::global_version();
		$this->settings( array( 'welcome_servers_url' => 'https://example.com/x' ) );
		$this->assertNotSame( $g, Cache::global_version() );

		$g       = Cache::global_version();
		$product = $this->service_product( 'proxmox', array( 'cluster' => 'lab' ) );
		$product->set_name( 'Renamed' );
		$product->save();
		$this->assertNotSame( $g, Cache::global_version() );
	}

	public function test_a_changed_email_bumps_the_user(): void {
		$user = self::factory()->user->create();
		$a    = Cache::version( $user );

		wp_update_user( array( 'ID' => $user, 'user_email' => 'new-address@example.com' ) );

		$this->assertNotSame( $a, Cache::version( $user ) );
	}

	public function test_a_billing_detail_bumps_the_user_and_an_unrelated_meta_does_not(): void {
		$user = self::factory()->user->create();
		$a    = Cache::version( $user );

		update_user_meta( $user, 'nickname_extra', 'x' );
		$this->assertSame( $a, Cache::version( $user ) );

		update_user_meta( $user, 'billing_country', 'DK' );
		$b = Cache::version( $user );
		$this->assertNotSame( $a, $b );

		update_user_meta( $user, 'billing_vat_number', 'DK123' );
		$this->assertNotSame( $b, Cache::version( $user ), 'A meta added for the first time bumps as well.' );
	}

	public function test_an_order_note_for_the_customer_a_trash_and_a_refund_bump_the_order_customer(): void {
		$user  = self::factory()->user->create();
		$order = wc_create_order( array( 'customer_id' => $user ) );

		foreach ( array(
			static fn() => do_action( 'woocommerce_new_customer_note', array( 'order_id' => $order->get_id(), 'customer_note' => 'Hello' ) ),
			static fn() => do_action( 'woocommerce_trash_order', $order->get_id() ),
			static fn() => do_action( 'woocommerce_order_refunded', $order->get_id(), 0 ),
			static fn() => do_action( 'woocommerce_delete_order', $order->get_id() ),
		) as $fire ) {
			$a = Cache::version( $user );
			$fire();
			$this->assertNotSame( $a, Cache::version( $user ) );
		}
	}

	public function test_the_currency_is_part_of_the_cache_key(): void {
		$a = Cache::key( 5, 'server_new', '', 'en' );
		add_filter( 'woocommerce_currency', static fn() => 'DKK' );
		$b = Cache::key( 5, 'server_new', '', 'en' );
		remove_all_filters( 'woocommerce_currency' );

		$this->assertNotSame( $a, $b );
	}
}

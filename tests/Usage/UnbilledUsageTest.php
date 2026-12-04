<?php
/**
 * Usage that must not go unbilled or be billed twice (review 2026-12-04): a resource that breaks the meter, a meter that
 * did not run for days, a ready service whose ready time was never recorded, a plan that is gone, and a usage invoice
 * that is trashed, deleted or opened again after its rows were given back.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Usage;

use BeltoftServices\Resource;
use BeltoftServices\Usage\Ledger;
use BeltoftServices\Usage\Meter;
use BeltoftServices\Usage\Renewal;

require_once __DIR__ . '/UsageTestCase.php';

class UnbilledUsageTest extends UsageTestCase {

	/** @var string[] Subjects of the admin mails sent. */
	private array $alerts = array();

	/** @var int Variation whose product cannot be loaded. */
	public int $broken = 0;

	public function set_up(): void {
		parent::set_up();
		$this->alerts = array();
		$this->broken = 0;
		delete_option( "beltoft_services_usage_meter_last" );
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		add_filter( 'woocommerce_product_class', array( $this, 'break_product' ), 10, 4 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		remove_filter( 'woocommerce_product_class', array( $this, 'break_product' ), 10 );
		parent::tear_down();
	}

	public function catch_mail( $pre, $atts ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- filter signature.
		$this->alerts[] = (string) $atts['subject'];

		return true;
	}

	/** Loading the broken variation fails hard (an Error is not caught by wc_get_product()). */
	public function break_product( $class, $type = '', $post_type = '', $id = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- filter signature.
		if ( $this->broken > 0 && (int) $id === $this->broken ) {
			throw new \Error( 'broken product' );
		}

		return $class;
	}

	private function sent( string $text ): array {
		return array_values( array_filter( $this->alerts, static fn( $s ) => false !== strpos( $s, $text ) ) );
	}

	private function rows( int $resource_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::table() . ' WHERE resource_id = %d ORDER BY hour_bucket', $resource_id ), ARRAY_A );
	}

	private function hours( int $resource, int $user, int $hours ): void {
		$now   = Ledger::hour( time() );
		$month = (int) strtotime( gmdate( 'Y-m-01 00:00:00', $now ) . ' UTC' );
		$base  = $now - $month > 400 * HOUR_IN_SECONDS ? $now : $month - 15 * DAY_IN_SECONDS;
		for ( $i = 0; $i < $hours; $i++ ) {
			Ledger::record( $resource, $user, 'server', 1.0, 'hour', 0.02260274, $base - ( 1 + $i ) * HOUR_IN_SECONDS );
		}
	}

	private function fees( \WC_Order $order ): array {
		return array_values( $order->get_items( 'fee' ) );
	}

	public function test_a_resource_that_breaks_does_not_stop_the_ones_after_it(): void {
		$bad  = $this->usage_product();
		$good = $this->usage_product();
		$user = $this->new_user();
		$a    = $this->usage_vm( $bad['u-None'], $user, 5 );
		$b    = $this->usage_vm( $good['u-None'], $user, 5 );
		$this->assertGreaterThan( $a->id(), $b->id() );

		$this->broken = $bad['u-None']->get_id();
		$written      = Meter::run( time() );

		$this->assertGreaterThanOrEqual( 5, $written );
		$this->assertSame( array(), $this->rows( $a->id() ) );
		$this->assertGreaterThanOrEqual( 5, count( $this->rows( $b->id() ) ), 'The resource after the broken one is metered.' );
		$this->assertNotNull( Resource::find( $a->id() )->get( Meter::UNMETERED_SINCE ), 'The broken one is owed its hours.' );
		$this->assertCount( 1, $this->sent( 'Usage meter failed' ) );

		// Once it works again its hours are written from the first one it missed.
		$this->broken = 0;
		Meter::run( time() );
		$this->assertGreaterThanOrEqual( 5, count( $this->rows( $a->id() ) ) );
		$this->assertNull( Resource::find( $a->id() )->get( Meter::UNMETERED_SINCE ) );
	}

	public function test_a_meter_that_did_not_run_for_days_writes_every_hour_it_missed(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 200 );
		$now  = time();

		Meter::run( $now - 100 * HOUR_IN_SECONDS );
		$this->assertCount( 48, $this->rows( $r->id() ), 'The first run looks back 48 hours.' );

		Meter::run( $now );
		$this->assertCount( 148, $this->rows( $r->id() ), 'The 100 hours the meter did not run are written, not only the last 48.' );
	}

	public function test_a_stop_longer_than_the_bound_is_caught_up_to_the_bound_and_the_admin_is_told(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 2000 );
		$now  = time();

		Meter::run( $now - 1500 * HOUR_IN_SECONDS );
		Meter::run( $now );

		$this->assertCount( 48 + Meter::MAX_CATCHUP_HOURS, $this->rows( $r->id() ) );
		$this->assertCount( 1, $this->sent( 'Usage meter did not run' ) );
	}

	public function test_a_ready_service_without_a_ready_time_is_billed_from_now_and_the_admin_is_told(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 100 );
		// As after a licence was moved to pay as you go by hand: ready, but the time was never recorded.
		$r->set( array( Meter::READY_AT => null ) );
		$now = time();

		Meter::run( $now );
		$ready = Resource::find( $r->id() )->get( Meter::READY_AT );
		$this->assertNotNull( $ready );
		$this->assertEqualsWithDelta( $now, (int) $ready, 5 );
		$this->assertSame( array(), $this->rows( $r->id() ), 'Nothing is billed for the time before it was noticed.' );
		$this->assertCount( 1, $this->sent( 'no ready time' ) );

		Meter::run( $now + 3 * HOUR_IN_SECONDS );
		$this->assertCount( 3, $this->rows( $r->id() ) );
	}

	public function test_a_service_that_is_not_ready_gets_no_ready_time(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 100 );
		$r->set( array( Meter::READY_AT => null, 'state' => 'failed' ) );

		Meter::run( time() );
		$this->assertNull( Resource::find( $r->id() )->get( Meter::READY_AT ) );
		$this->assertSame( array(), $this->sent( 'no ready time' ) );
	}

	public function test_a_service_whose_plan_is_gone_is_owed_its_hours_and_the_admin_is_told(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 5 );

		wp_delete_post( $v['u-None']->get_id(), true );
		wc_delete_product_transients( $v['u-None']->get_parent_id() );

		$this->assertSame( 0, Meter::run( time() ) );
		$this->assertNotNull( Resource::find( $r->id() )->get( Meter::UNMETERED_SINCE ) );
		$this->assertCount( 1, $this->sent( 'not metered' ) );
	}

	public function test_a_plan_without_a_price_tells_the_admin_and_nothing_is_owed(): void {
		$v    = $this->usage_product();
		$user = $this->new_user();
		$r    = $this->usage_vm( $v['u-None'], $user, 5 );

		$plan = wc_get_product( $v['u-None']->get_id() );
		$plan->update_meta_data( \BeltoftServices\Usage\Rates::META_MONTHLY, '' );
		$plan->save();

		$this->assertSame( 0, Meter::run( time() ) );
		$this->assertSame( 0, Meter::run( time() ) );
		$this->assertCount( 1, $this->sent( 'has no price' ) );
		$this->assertNull( Resource::find( $r->id() )->get( Meter::UNMETERED_SINCE ), 'The time without a price is not billed later.' );
	}

	public function test_a_trashed_unpaid_usage_invoice_gives_its_rows_back(): void {
		$user = $this->new_user();
		$sub  = $this->usage_account( $user );
		$this->hours( 601, $user, 20 );

		$order = wcs_create_renewal_order( $sub );
		$this->assertCount( 1, $this->fees( $order ) );
		$this->assertCount( 0, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ) );

		$order->delete( false );
		$this->assertCount( 20, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ), 'A trashed invoice frees its rows.' );
	}

	public function test_a_deleted_unpaid_usage_invoice_gives_its_rows_back_and_a_paid_one_keeps_them(): void {
		$user = $this->new_user();
		$sub  = $this->usage_account( $user );
		$this->hours( 602, $user, 20 );

		$order = wcs_create_renewal_order( $sub );
		$order->delete( true );
		$this->assertCount( 20, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ), 'A deleted invoice frees its rows.' );

		$paid = wcs_create_renewal_order( $sub );
		$paid->payment_complete();
		wc_get_order( $paid->get_id() )->delete( false );
		$this->assertCount( 0, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ), 'Paid usage is never billed again.' );
	}

	public function test_a_cancelled_usage_invoice_that_is_opened_again_takes_its_rows_back(): void {
		$user = $this->new_user();
		$sub  = $this->usage_account( $user );
		$this->hours( 603, $user, 20 );

		$order = wcs_create_renewal_order( $sub );
		$order->update_status( 'cancelled' );
		$this->assertCount( 20, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ) );

		$order = wc_get_order( $order->get_id() );
		$order->update_status( 'pending' );

		$this->assertCount( 0, Ledger::unbilled( $user, time() + DAY_IN_SECONDS ), 'The order that can be paid again holds its rows again.' );
		$this->assertSame( 'yes', (string) wc_get_order( $order->get_id() )->get_meta( Renewal::META_LINES ) );
		$this->assertCount( 0, $this->fees( wcs_create_renewal_order( $sub ) ), 'The next renewal bills nothing twice.' );
	}

	public function test_a_cancelled_usage_invoice_paid_after_its_rows_were_billed_elsewhere_tells_the_admin(): void {
		$user = $this->new_user();
		$sub  = $this->usage_account( $user );
		$this->hours( 604, $user, 20 );

		$first = wcs_create_renewal_order( $sub );
		$first->update_status( 'cancelled' );
		$next = wcs_create_renewal_order( $sub );
		$this->assertCount( 1, $this->fees( $next ) );

		// A late payment lands on the cancelled order.
		wc_get_order( $first->get_id() )->payment_complete();

		$this->assertCount( 1, $this->sent( 'billed twice' ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test read.
		$this->assertSame( 20, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Ledger::table() . ' WHERE order_id = %d', $next->get_id() ) ), 'The rows stay with the order that holds them.' );
	}
}

<?php
/**
 * Subject and heading of the renewal emails for a usage invoice.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Usage;

use BeltoftServices\Usage\Ledger;
use BeltoftServices\Usage\Threshold;

require_once __DIR__ . '/UsageTestCase.php';

/**
 * Usage orders get usage words in each email; other renewals keep WooCommerce Subscriptions' words.
 */
class EmailsTest extends UsageTestCase {

	private function email( string $id, \WC_Order $order ): \WC_Email {
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email->id === $id ) {
				$email->object = $order;
				return $email;
			}
		}
		$this->fail( 'No email ' . $id );
	}

	/**
	 * A usage renewal for the month before this one (so the month words are fixed).
	 */
	private function usage_order( bool $paid ): \WC_Order {
		$user  = $this->new_user();
		$sub   = $this->usage_account( $user );
		$start = (int) strtotime( '2026-10-01 00:00:00 UTC' );

		for ( $i = 0; $i < 10; $i++ ) {
			Ledger::record( 501, $user, 'server', 1.0, 'hour', 0.02, $start + $i * HOUR_IN_SECONDS );
		}
		$order = wcs_create_renewal_order( $sub );
		// A fixed invoice date, in the site time zone; the usage itself is October's: the invoice is named by its date.
		$order->set_date_created( '2026-12-11 12:00:00' );
		$order->save();
		$this->assertSame( 'yes', $order->get_meta( '_beltoft_services_usage_lines' ) );

		if ( $paid ) {
			$order->set_status( 'completed' );
			$order->save();
		}

		return $order;
	}

	public function test_a_paid_usage_invoice_has_the_usage_words_in_both_customer_emails(): void {
		$order = $this->usage_order( true );

		foreach ( array( 'customer_completed_renewal_order', 'customer_processing_renewal_order' ) as $id ) {
			$email = $this->email( $id, $order );
			$this->assertSame( 'Your usage invoice of December 11, 2026', $email->get_subject(), $id );
			$this->assertSame( 'Usage invoice of December 11, 2026', $email->get_heading(), $id );
		}
	}

	public function test_a_filter_that_replaces_the_text_of_an_email_id_does_not_replace_the_usage_text(): void {
		// A language plugin stores a default subject and heading per email id and puts them on these hooks at priority 20.
		foreach ( array( 'customer_renewal_invoice', 'customer_processing_renewal_order', 'customer_completed_renewal_order' ) as $id ) {
			add_filter( 'woocommerce_email_subject_' . $id, static fn() => 'Stored subject', 20, 3 );
			add_filter( 'woocommerce_email_heading_' . $id, static fn() => 'Stored heading', 20, 3 );
		}

		$unpaid = $this->usage_order( false );
		$email  = $this->email( 'customer_renewal_invoice', $unpaid );
		$this->assertSame( 'Your usage invoice of December 11, 2026 needs payment', $email->get_subject() );
		$this->assertSame( 'Usage invoice needs payment', $email->get_heading() );

		$unpaid->set_status( 'completed' );
		$unpaid->save();

		foreach ( array( 'customer_completed_renewal_order', 'customer_processing_renewal_order' ) as $id ) {
			$email = $this->email( $id, $unpaid );
			$this->assertSame( 'Your usage invoice of December 11, 2026', $email->get_subject(), $id );
			$this->assertSame( 'Usage invoice of December 11, 2026', $email->get_heading(), $id );
		}
	}

	public function test_an_unpaid_usage_invoice_asks_for_payment(): void {
		$order = $this->usage_order( false );
		$email = $this->email( 'customer_renewal_invoice', $order );

		$this->assertSame( 'Your usage invoice of December 11, 2026 needs payment', $email->get_subject() );
		$this->assertSame( 'Usage invoice needs payment', $email->get_heading() );
	}

	public function test_the_admin_email_names_the_invoice(): void {
		$order = $this->usage_order( true );
		$email = $this->email( 'new_renewal_order', $order );

		$this->assertSame( 'Usage invoice #' . $order->get_order_number() . ' of December 11, 2026', $email->get_subject() );
		$this->assertSame( 'Usage invoice', $email->get_heading() );
	}

	public function test_an_early_charge_says_early_in_every_email(): void {
		$order = $this->usage_order( false );
		$order->update_meta_data( '_beltoft_services_usage_early', 'yes' );
		$order->save();

		$this->assertSame( 'Usage invoice (early) #' . $order->get_order_number() . ' of December 11, 2026', $this->email( 'new_renewal_order', $order )->get_subject() );
		$this->assertSame( 'Usage invoice (early)', $this->email( 'new_renewal_order', $order )->get_heading() );
		$this->assertSame( 'Your usage invoice (early) of December 11, 2026 needs payment', $this->email( 'customer_renewal_invoice', $order )->get_subject() );

		$order->set_status( 'processing' );
		$order->save();
		$this->assertSame( 'Your usage invoice (early) of December 11, 2026', $this->email( 'customer_processing_renewal_order', $order )->get_subject() );
		$this->assertSame( 'Usage invoice (early) of December 11, 2026', $this->email( 'customer_processing_renewal_order', $order )->get_heading() );
	}

	public function test_the_threshold_marks_its_order_as_early(): void {
		$user = $this->new_user();
		$sub  = $this->usage_account( $user );
		for ( $i = 0; $i < 3000; $i++ ) {
			Ledger::record( 501, $user, 'server', 1.0, 'hour', 0.02, Ledger::hour( time() ) - ( $i + 1 ) * HOUR_IN_SECONDS );
		}

		$this->assertTrue( Threshold::check( $sub ) );
		$order = $sub->get_last_order( 'all', 'renewal' );
		$this->assertSame( 'yes', $order->get_meta( '_beltoft_services_usage_early' ) );
	}

	public function test_a_normal_renewal_keeps_the_subscriptions_words(): void {
		$user  = $this->new_user();
		$sub   = $this->usage_account( $user );
		$order = wcs_create_renewal_order( $sub );
		$this->assertSame( '', (string) $order->get_meta( '_beltoft_services_usage_lines' ), 'No usage rows: a plain renewal.' );

		foreach ( array( 'new_renewal_order', 'customer_processing_renewal_order', 'customer_completed_renewal_order', 'customer_renewal_invoice' ) as $id ) {
			$email = $this->email( $id, $order );
			$this->assertStringNotContainsString( 'Usage invoice', $email->get_heading(), $id );
			$this->assertStringNotContainsString( 'sage invoice', $email->get_subject(), $id );
		}
		$this->assertSame( 'New subscription renewal order', $this->email( 'new_renewal_order', $order )->get_heading() );
	}

	public function test_the_usage_subject_and_heading_go_through_the_per_email_filters_so_a_plugin_sees_them(): void {
		$order = $this->usage_order( true );
		$order->update_status( 'completed' );
		$order = wc_get_order( $order->get_id() );

		foreach ( array( 'subject' => 'usage invoice', 'heading' => 'Usage invoice' ) as $kind => $needle ) {
			$seen = false;
			$f    = static function ( $text ) use ( &$seen, $needle ) {
				$seen = $seen || false !== stripos( (string) $text, $needle );
				return $text . ' [da]';
			};
			add_filter( 'woocommerce_email_' . $kind . '_customer_completed_renewal_order', $f, 10 );
			$email = $this->email( 'customer_completed_renewal_order', $order );
			$out   = 'subject' === $kind ? $email->get_subject() : $email->get_heading();
			remove_filter( 'woocommerce_email_' . $kind . '_customer_completed_renewal_order', $f, 10 );

			$this->assertTrue( $seen, $kind . ' is passed through the filter' );
			$this->assertStringNotContainsString( '[da]', $out, $kind . ' is not replaced by it' );
		}
	}
}

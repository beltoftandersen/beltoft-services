<?php
/**
 * A page older than its tokens renews them: the action gives the visitor's own tokens, guests included, and the three
 * scripts that add a domain to the cart send their requests through assets/fresh-nonces.js.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Domains;

use BeltoftServices\Domains\FreshNonces;
use BeltoftServices\Domains\OrderDomain;
use BeltoftServices\Domains\Search;
use BeltoftServices\Tests\TestCase;

final class FreshNoncesTest extends TestCase {

	public function test_the_action_answers_guests_and_customers(): void {
		$this->assertNotFalse( has_action( 'wp_ajax_' . FreshNonces::ACTION, array( FreshNonces::class, 'answer' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_nopriv_' . FreshNonces::ACTION, array( FreshNonces::class, 'answer' ) ) );
	}

	public function test_the_tokens_are_valid_for_the_visitor(): void {
		wp_set_current_user( 0 );
		$guest = FreshNonces::tokens();
		$this->assertNotFalse( wp_verify_nonce( $guest['store'], 'wc_store_api' ) );
		$this->assertNotFalse( wp_verify_nonce( $guest['rest'], 'wp_rest' ) );

		wp_set_current_user( self::factory()->user->create() );
		$customer = FreshNonces::tokens();
		$this->assertNotSame( $guest['rest'], $customer['rest'] );
		$this->assertNotFalse( wp_verify_nonce( $customer['rest'], 'wp_rest' ) );
	}

	public function test_the_scripts_that_add_a_domain_load_the_renewal(): void {
		Search::enqueue_assets();
		OrderDomain::enqueue();

		$this->assertTrue( wp_script_is( FreshNonces::HANDLE, 'enqueued' ) );
		$this->assertContains( FreshNonces::HANDLE, wp_scripts()->registered['beltoft-services-domain-search']->deps );
		$this->assertContains( FreshNonces::HANDLE, wp_scripts()->registered[ OrderDomain::HANDLE ]->deps );
		$this->assertStringContainsString( 'admin-ajax.php?action=' . FreshNonces::ACTION, (string) wp_scripts()->get_data( FreshNonces::HANDLE, 'data' ) );

		$assets = BELTOFT_SERVICES_PATH . 'assets/';
		foreach ( array( 'domain-search.js' => 2, 'order-domain.js' => 1, 'domain.js' => 1 ) as $file => $count ) {
			$this->assertSame( $count, substr_count( (string) file_get_contents( $assets . $file ), 'beltoftServicesFetch' ), $file );
		}
	}

	public function test_a_dead_token_is_renewed_and_the_request_sent_again(): void {
		$node = trim( (string) shell_exec( 'command -v node' ) );

		if ( '' === $node ) {
			$this->environment_missing( 'node is not installed.' );
		}

		$out = (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/js/fresh-nonces-check.js' ) . ' ' . escapeshellarg( BELTOFT_SERVICES_PATH ) . ' 2>&1' );

		$this->assertStringContainsString( 'FRESH NONCES OK', $out, $out );
		$this->assertStringNotContainsString( 'FAIL', $out, $out );
	}
}

<?php
/**
 * The classic pages the dashboard draws in a frame (card form, two-factor wizard) and the licence key read on request: who may ask, what the
 * answers hold, and that no key is in any data of the dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Router;
use BeltoftServices\Account\V2AccountPanes;
use BeltoftServices\Account\V2LicenceKey;
use BeltoftServices\Tests\TestCase;

final class EmbedTest extends TestCase {

	private int $user = 0;

	/** @var callable */
	private $gateway;

	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
		do_action( 'rest_api_init' );
		$this->user = (int) self::factory()->user->create( array( 'user_email' => 'embed.owner@example.org' ) );
		wp_set_current_user( $this->user );
		$this->gateway = static fn() => array( 'fake' => new class() extends \WC_Payment_Gateway {} );
	}

	public function tear_down(): void {
		remove_all_filters( 'woocommerce_available_payment_gateways' );
		remove_all_filters( 'beltoft_licenses_account_show_key' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function licence( int $user, string $email = 'embed.owner@example.org' ): array {
		$license = \BeltoftLicenses\Licenses::create( array( 'product_slug' => 'plug-embed', 'user_id' => $user, 'email' => $email, 'max_activations' => 2 ) );
		$this->assertIsArray( $license );

		return $license;
	}

	private function key_call( int $id, string $method = 'POST' ): \WP_REST_Response {
		return rest_do_request( new \WP_REST_Request( $method, '/beltoft-services/v1/resources/licence-keys/' . $id ) );
	}

	// -- the card form page ----------------------------------------------------------------------

	public function test_the_card_page_embeds_the_shops_page_without_a_nonce_and_only_with_a_gateway(): void {
		$none = Router::answer( $this->user, 'billing/payment-methods/add', 'en' );
		$this->assertSame( 403, $none['status'], 'No gateway that takes a card: nothing to embed.' );

		add_filter( 'woocommerce_available_payment_gateways', $this->gateway );
		$answer = Router::answer( $this->user, 'billing/payment-methods/add', 'en' );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'add_card', $answer['body']['data']['kind'] );
		$embed = (string) $answer['body']['data']['embed'];
		$this->assertStringContainsString( 'add-payment-method', $embed );
		$this->assertStringContainsString( 'bs_embed=1', $embed );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $embed, PHP_URL_HOST ), 'The frame is of this site only.' );
		$this->assertStringNotContainsString( 'nonce', strtolower( (string) wp_json_encode( $answer['body'] ) ) );
	}

	public function test_a_visitor_gets_401_on_the_card_page(): void {
		add_filter( 'woocommerce_available_payment_gateways', $this->gateway );
		wp_set_current_user( 0 );

		$this->assertSame( 401, Router::answer( 0, 'billing/payment-methods/add', 'en' )['status'] );
	}

	public function test_the_payment_methods_tab_offers_the_card_page_not_the_classic_address(): void {
		add_filter( 'woocommerce_available_payment_gateways', $this->gateway );
		$live = Router::answer( $this->user, 'billing/payment-methods', 'en' )['body']['live'];

		$this->assertTrue( $live['add'], 'A flag: the button goes to billing/payment-methods/add.' );
	}

	// -- the scripts -------------------------------------------------------------------------

	public function test_the_frame_component_checks_the_sender_on_both_sides(): void {
		$ui    = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/ui.js' );
		$logic = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/embed-logic.js' );
		$page  = (string) file_get_contents( BELTOFT_SERVICES_PATH . '../beltoft-site-main/theme/js/account-embed.js' );

		$this->assertStringContainsString( 'new URL( String( o.src ), doc.baseURI ).origin !== origin', $ui, 'Only a page of this origin is framed.' );
		$this->assertStringContainsString( 'logic.read( ev, origin, frame.contentWindow )', $ui );
		$this->assertStringContainsString( 'ev.origin !== origin', $logic );
		$this->assertStringContainsString( 'ev.source !== source', $logic );

		if ( '' !== $page ) {
			$this->assertStringContainsString( 'window.location.origin );', $page, 'The page sends to its own origin only.' );
			$this->assertStringNotContainsString( "postMessage( {", str_replace( 'window.parent.postMessage( {', '', $page ) );
		}
	}

	// -- the licence key -----------------------------------------------------------------------

	public function test_the_owner_reads_the_key_and_it_is_never_cached(): void {
		$license  = $this->licence( $this->user );
		$response = $this->key_call( (int) $license['id'] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'key' => (string) $license['license_key'] ), $response->get_data() );
		$this->assertStringContainsString( 'no-store', (string) ( $response->get_headers()['Cache-Control'] ?? '' ) );
		$this->assertSame( 404, $this->key_call( (int) $license['id'], 'GET' )->get_status(), 'It is a POST: a link or a prefetch reads nothing.' );
	}

	public function test_another_customer_gets_404_and_no_key(): void {
		$license = $this->licence( $this->user );
		$other   = (int) self::factory()->user->create( array( 'user_email' => 'embed.other@example.org' ) );
		wp_set_current_user( $other );
		\BeltoftLicenses\Account\Endpoint::forget_user_licenses();

		$response = $this->key_call( (int) $license['id'] );

		$this->assertSame( 404, $response->get_status() );
		$this->assertStringNotContainsString( (string) $license['license_key'], (string) wp_json_encode( $response->get_data() ) );
		$this->assertNull( V2LicenceKey::key_of( $other, (int) $license['id'] ) );
	}

	public function test_a_visitor_gets_401_and_no_key(): void {
		$license = $this->licence( $this->user );
		wp_set_current_user( 0 );

		$response = $this->key_call( (int) $license['id'] );

		$this->assertSame( 401, $response->get_status() );
		$this->assertStringNotContainsString( (string) $license['license_key'], (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_a_licence_whose_key_the_shop_hides_answers_404(): void {
		$license = $this->licence( $this->user );
		add_filter( 'beltoft_licenses_account_show_key', '__return_false' );

		$this->assertSame( 404, $this->key_call( (int) $license['id'] )->get_status() );
		$this->assertFalse( Router::answer( $this->user, 'account', 'en' )['body']['live']['licenses']['rows'][0]['show_key'], 'The button is not offered either.' );
	}

	public function test_an_unknown_licence_answers_the_same_as_another_customers(): void {
		$this->assertSame( 404, $this->key_call( 999999 )->get_status() );
	}

	public function test_the_key_is_in_no_answer_of_the_dashboard(): void {
		$license = $this->licence( $this->user );
		\BeltoftServices\Account\V2\Cache::bump( $this->user );

		foreach ( array( 'account', 'account/licenses', 'billing', '' ) as $route ) {
			$json = (string) wp_json_encode( Router::answer( $this->user, $route, 'en' )['body'] );
			$this->assertStringNotContainsString( (string) $license['license_key'], $json, 'route ' . $route );
		}

		$rows = Router::answer( $this->user, 'account', 'en' )['body']['live']['licenses']['rows'];
		$this->assertTrue( $rows[0]['show_key'] );
		$this->assertArrayNotHasKey( 'key', $rows[0] );
		$this->assertArrayNotHasKey( 'key', V2AccountPanes::build( $this->user )['panes']['licenses'] );
	}

	public function test_an_api_token_never_reaches_the_key_route(): void {
		$allowed = new \ReflectionMethod( \BeltoftServices\Api\Tokens::class, 'allowed' );
		$allowed->setAccessible( true );

		$this->assertSame( 0, preg_match( (string) $allowed->invoke( null ), '/beltoft-services/v1/resources/licence-keys/5' ) );
	}

	public function test_too_many_asks_in_a_minute_are_refused_with_429(): void {
		$license = $this->licence( $this->user );

		for ( $i = 0; $i < \BeltoftServices\RateLimit::REVEAL_FLOOR_LIMIT; ++$i ) {
			$this->assertSame( 200, $this->key_call( (int) $license['id'] )->get_status() );
		}

		$this->assertSame( 429, $this->key_call( (int) $license['id'] )->get_status() );
	}
}

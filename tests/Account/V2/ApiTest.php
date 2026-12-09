<?php
/** The data route, the boot and the shell of the v2 dashboard: who may read what, and what the cache keeps. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\Overview;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Api;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Shell;
use BeltoftServices\Proxmox\Vm\Operations;
use BeltoftServices\Resource;
use BeltoftServices\Tests\Proxmox\Network\MonitoringTestCase;

require_once dirname( __DIR__, 2 ) . '/Proxmox/Network/MonitoringTestCase.php';

class ApiTest extends MonitoringTestCase {
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
		Overview::reset();
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_server_tabs' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function server( string $ip = '192.0.2.10' ): Resource {
		static $n = 0;
		$r = $this->ready_vm( 5000 + ( $n++ % 10 ) );
		$r->set( array( 'server_name' => 'web-01', 'ip' => $ip ) );

		return Resource::find( $r->id() );
	}

	private function slug( Resource $r ): string {
		return Slugs::value( $r->license() );
	}

	private function get( string $route, string $lang = 'en', ?array $extra = null ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', '/beltoft-services/v1/v2/data/' . $route );
		$request->set_param( 'lang', $lang );

		foreach ( (array) $extra as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	// -- Who may read ------------------------------------------------------------------------

	public function test_a_visitor_who_is_not_logged_in_gets_401_on_every_view(): void {
		$r = $this->server();
		wp_set_current_user( 0 );

		foreach ( array( '', 'overview', 'servers', 'servers/' . $this->slug( $r ) ) as $route ) {
			$response = $this->get( $route );
			$this->assertSame( 401, $response->get_status(), $route );
			$this->assertSame( 'rest_forbidden', $response->get_data()['code'], $route );
			$this->assertSame( array( 'status' => 401 ), $response->get_data()['data'], 'Nothing but the status.' );
		}
	}

	public function test_the_routes_need_a_login_and_nothing_else_is_registered_for_guests(): void {
		$routes = rest_get_server()->get_routes();
		$found  = array_filter( array_keys( $routes ), static fn( $route ) => str_contains( $route, '/beltoft-services/v1/v2/' ) );
		$this->assertNotEmpty( $found );

		foreach ( $found as $route ) {
			foreach ( $routes[ $route ] as $handler ) {
				$this->assertSame( 'is_user_logged_in', $handler['permission_callback'], $route );
			}
		}
	}

	public function test_another_customer_cannot_open_a_server_and_nothing_is_built_or_cached_for_them(): void {
		$r        = $this->server();
		$slug     = $this->slug( $r );
		$intruder = self::factory()->user->create();
		wp_set_current_user( $intruder );

		$built = 0;
		add_filter(
			'beltoft_services_server_tabs',
			static function ( $tabs ) use ( &$built ) {
				++$built;

				return $tabs;
			}
		);

		$response = $this->get( 'servers/' . $slug );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'This service is not available.', $response->get_data()['message'] );
		$this->assertSame( 0, $built, 'The server page was never built.' );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'server', $slug, 'en' ), Cache::GROUP ) );
		$this->assertStringNotContainsString( '192.0.2.10', wp_json_encode( $response->get_data() ) );

		// By the licence number too, and for a server that does not exist: the same answer.
		$this->assertSame( 403, $this->get( 'servers/' . (int) $r->license()['id'] )->get_status() );
		$this->assertSame( 403, $this->get( 'servers/no-such-server' )->get_status() );
	}

	public function test_a_customer_with_the_slug_of_a_server_of_their_own_never_gets_the_other_ones_data(): void {
		$a = $this->server( '192.0.2.10' );
		$b = $this->server( '192.0.2.99' );
		wp_set_current_user( (int) $b->license()['user_id'] );

		$response = $this->get( 'servers/' . $this->slug( $a ) );
		$this->assertSame( 403, $response->get_status() );

		$own = $this->get( 'servers/' . $this->slug( $b ) );
		$this->assertSame( 200, $own->get_status() );
		$this->assertSame( '192.0.2.99', $own->get_data()['data']['ip'] );
	}

	public function test_the_owner_of_a_server_gets_no_read_only_flag(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$answer = $this->get( 'servers/' . $this->slug( $r ) );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertArrayNotHasKey( 'read_only', $answer->get_data()['live'] );
	}

	public function test_a_guest_licence_matched_by_email_opens_as_in_the_classic_list_for_that_customer_only(): void {
		$r = $this->server();
		$r->license(); // The licence has a user_id; a licence held by e-mail only has none.
		global $wpdb;
		$wpdb->update( \BeltoftLicenses\Install::tables()['licenses'], array( 'user_id' => null, 'email' => 'match-me@example.com' ), array( 'id' => (int) $r->license()['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture.
		Resource::memo_flush();
		$user = self::factory()->user->create( array( 'user_email' => 'match-me@example.com' ) );
		wp_set_current_user( $user );

		// The classic list shows and opens such a licence (read only); every action route still asks for the owner. Someone else gets nothing.
		$seen = $this->get( 'servers/' . (int) $r->license()['id'] );
		$this->assertSame( 200, $seen->get_status() );
		$this->assertFalse( $r->owned_by( $user ) );

		// The page is read only for them: the live part says so (per customer, never cached), and no write route lets them in.
		$this->assertTrue( $seen->get_data()['live']['read_only'] );
		foreach ( array( '/resources/' . $r->id() . '/actions/reboot', '/resources/' . $r->id() . '/delete' ) as $write ) {
			$refused = rest_do_request( new \WP_REST_Request( 'POST', '/beltoft-services/v1' . $write ) );
			$this->assertSame( 403, $refused->get_status(), $write );
		}

		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'someone-else@example.com' ) ) );
		$this->assertSame( 403, $this->get( 'servers/' . (int) $r->license()['id'] )->get_status() );
	}

	public function test_an_unknown_language_is_refused_and_a_known_one_switches_the_texts(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );

		$this->assertSame( 400, $this->get( 'servers', 'xx' )->get_status() );
		$this->assertSame( 400, $this->get( 'servers', '../../etc' )->get_status() );
		$this->assertSame( 200, $this->get( 'servers', 'da' )->get_status() );
	}

	// -- What is returned ---------------------------------------------------------------------

	public function test_a_server_page_states_what_the_classic_overview_tab_states(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );

		$body = $this->get( 'servers/' . $this->slug( $r ) )->get_data();
		$data = $body['data'];

		$this->assertSame( 'server', $body['name'] );
		$this->assertSame( '192.0.2.10', $data['ip'] );
		$this->assertSame( '2 vCPU, 4 GB RAM, 30 GB disk', $data['plan'] );
		$this->assertSame( 'root', $data['ssh_user'] );
		$this->assertSame( 'overview', $data['tabs'][0]['slug'] );
		$this->assertStringContainsString( '/', $data['classic'] );
		$this->assertArrayHasKey( 'server', $body['live'] );

		// The words the page shows (data.t, the panes' strings) are text for the customer, not data: the secret check reads the rest.
		unset( $body['data']['t'] );
		array_walk( $body['data']['panes'], static function ( &$pane ) { unset( $pane['strings'] ); } );
		$json = wp_json_encode( $body );

		foreach ( array( 'last_error', '"password"', 'secret', 'token', 'remote_id', 'uuid' ) as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $json, $word );
		}
	}

	public function test_the_overview_has_the_values_of_overview_data(): void {
		$r = $this->server();
		$user = (int) $r->license()['user_id'];
		wp_set_current_user( $user );

		$body = $this->get( '' )->get_data();

		$this->assertSame( 'overview', $body['name'] );
		$this->assertSame( 1, $body['data']['blocks'][0]['count'] );
		$this->assertSame( $r->id(), $body['data']['blocks'][0]['rows'][0]['id'] );
		$this->assertSame( 'servers/' . $this->slug( $r ), $body['data']['blocks'][0]['rows'][0]['route'] );
		$this->assertArrayNotHasKey( 'bars', $body['data']['blocks'][0]['rows'][0], 'The static part holds no live values.' );
		$this->assertArrayHasKey( $r->id(), $body['live']['blocks']['servers'] );
		$keys = array_column( $body['data']['sections'], 'key' );
		$this->assertNotContains( 'domains', $keys, 'The domains block of the dashboard takes the place of the classic section.' );
		$this->assertContains( 'domains', array_column( $body['data']['blocks'], 'key' ) );
	}

	public function test_the_list_rows_equal_the_classic_rows(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		Overview::reset();
		$classic = \BeltoftServices\Account\OverviewData::data()['servers'][0];

		$body = $this->get( 'servers' )->get_data();
		$row  = $body['data']['rows'][0];

		foreach ( array( 'id', 'url', 'name', 'details', 'renews' ) as $key ) {
			$this->assertSame( $classic[ $key ], $row[ $key ], $key );
		}

		$live = Servers_Live::of( $r );
		$this->assertSame( $classic['state'], $live['state'] );
		$this->assertSame( $classic['tone'], $live['tone'] );
		$this->assertSame( $classic['bars'], $live['bars'] );
	}

	// -- The cache ----------------------------------------------------------------------------

	public function test_the_second_read_comes_from_the_cache_but_the_live_part_is_fresh(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$built = 0;
		add_filter(
			'beltoft_services_server_tabs',
			static function ( $tabs ) use ( &$built ) {
				++$built;

				return $tabs;
			}
		);

		Operations::remember_power( $r->id(), 'running' );
		$first = $this->get( 'servers/' . $this->slug( $r ) )->get_data();
		Operations::remember_power( $r->id(), 'stopped' );
		$second = $this->get( 'servers/' . $this->slug( $r ) )->get_data();

		$this->assertSame( 1, $built, 'The page was built once.' );
		$this->assertSame( $first['data'], $second['data'] );
		$this->assertSame( 'Running', $first['live']['server']['state'] );
		$this->assertSame( 'Stopped', $second['live']['server']['state'] );
	}

	public function test_a_write_to_the_service_makes_the_next_read_build_again(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$slug = $this->slug( $r );

		$this->assertSame( '192.0.2.10', $this->get( 'servers/' . $slug )->get_data()['data']['ip'] );
		$r->set( array( 'ip' => '192.0.2.55' ) );

		$this->assertSame( '192.0.2.55', $this->get( 'servers/' . $slug )->get_data()['data']['ip'] );
	}

	public function test_two_customers_get_their_own_values_for_the_same_view(): void {
		$a = $this->server( '192.0.2.10' );
		$b = $this->server( '192.0.2.99' );

		wp_set_current_user( (int) $a->license()['user_id'] );
		$list_a = $this->get( 'servers' )->get_data();
		wp_set_current_user( (int) $b->license()['user_id'] );
		$list_b = $this->get( 'servers' )->get_data();

		$this->assertCount( 1, $list_a['data']['rows'] );
		$this->assertCount( 1, $list_b['data']['rows'] );
		$this->assertSame( $a->id(), $list_a['data']['rows'][0]['id'] );
		$this->assertSame( $b->id(), $list_b['data']['rows'][0]['id'] );
	}

	public function test_the_live_rows_leave_out_a_service_that_is_not_the_customers_even_when_the_cached_list_names_it(): void {
		$a = $this->server( '192.0.2.10' );
		$b = $this->server( '192.0.2.99' );
		$user = (int) $a->license()['user_id'];
		wp_set_current_user( $user );

		$live = ( new \BeltoftServices\Proxmox\Vm\V2Views() )->live( $user, 'servers', '', array( 'rows' => array( array( 'id' => $a->id() ), array( 'id' => $b->id() ) ) ) );

		$this->assertSame( array( $a->id() ), array_keys( $live['rows'] ) );
	}

	public function test_the_rate_limit_answers_429(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		add_filter( 'beltoft_services_rest_rate_limit', static fn() => 2 );

		$codes = array();

		for ( $i = 0; $i < 4; $i++ ) {
			$codes[] = $this->get( 'servers' )->get_status();
		}

		remove_all_filters( 'beltoft_services_rest_rate_limit' );
		$this->assertContains( 429, $codes );
	}

	public function test_the_rate_limit_counts_every_view_together_not_each_address_apart(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		add_filter( 'beltoft_services_rest_rate_limit', static fn() => 2 );

		$codes = array();

		foreach ( array( 'servers', '', 'billing/orders/p2', 'billing/orders/p3', 'billing/orders/p4' ) as $route ) {
			$codes[] = $this->get( $route )->get_status();
		}

		remove_all_filters( 'beltoft_services_rest_rate_limit' );
		$this->assertContains( 429, $codes, 'five different addresses in a minute with a limit of two' );
	}

	// -- The boot ----------------------------------------------------------------------------

	private function boot( array $query, string $method = '' ): array {
		$_GET = $query;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', fn() => static function () {
			throw new \WPDieException( 'done' );
		} );
		add_filter( 'wp_die_handler', fn() => static function () {
			throw new \WPDieException( 'done' );
		} );
		ob_start();

		try {
			if ( is_user_logged_in() ) {
				'' === $method ? Api::boot() : Api::$method();
			} else {
				Api::boot_guest();
			}
		} catch ( \WPDieException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		}

		$out = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$_GET = array();

		return (array) json_decode( $out, true );
	}

	public function test_the_boot_gives_a_nonce_and_the_first_view_to_a_customer(): void {
		$r = $this->server();
		$user = (int) $r->license()['user_id'];
		wp_set_current_user( $user );

		$out = $this->boot( array( 'lang' => 'en', 'route' => 'servers' ) );

		$this->assertNotEmpty( $out['nonce'] );
		$this->assertSame( 1, wp_verify_nonce( $out['nonce'], 'wp_rest' ) );
		$this->assertSame( $user, $out['user']['id'] );
		$this->assertSame( 200, $out['first']['status'] );
		$this->assertSame( $r->id(), $out['first']['data']['rows'][0]['id'] );
		$this->assertSame( Shell::build(), $out['build'] );
		$this->assertArrayHasKey( 'url', $out['usage'] );
		// The script sets these as they are: the log out address is a plain one (an escaped & would lose the nonce), the email is the customer's.
		$this->assertStringNotContainsString( '&amp;', $out['logout'] );
		$this->assertStringContainsString( '&_wpnonce=', $out['logout'] );
		$this->assertSame( get_userdata( $user )->user_email, $out['user']['email'] );
	}

	public function test_the_boot_gives_a_visitor_who_is_not_logged_in_no_nonce_and_no_data(): void {
		$this->server();
		wp_set_current_user( 0 );

		$out = $this->boot( array( 'lang' => 'en', 'route' => 'servers' ) );

		$this->assertSame( 'beltoft_services_v2_login', $out['code'] );
		$this->assertArrayNotHasKey( 'nonce', $out );
		$this->assertArrayNotHasKey( 'first', $out );
	}

	public function test_the_boot_refuses_the_first_view_of_someone_elses_server(): void {
		$r = $this->server();
		wp_set_current_user( self::factory()->user->create() );

		$out = $this->boot( array( 'lang' => 'en', 'route' => 'servers/' . $this->slug( $r ) ) );

		$this->assertSame( 403, $out['first']['status'] );
		$this->assertArrayNotHasKey( 'data', $out['first'] );
	}

	public function test_the_page_data_call_needs_the_nonce_the_boot_handed_out(): void {
		$r    = $this->server();
		$user = (int) $r->license()['user_id'];
		wp_set_current_user( $user );
		$n = $this->boot( array( 'lang' => 'en', 'route' => '' ) )['n'];

		$ok = $this->boot( array( 'lang' => 'en', 'route' => 'servers', 'n' => $n ), 'ajax_data' );
		$this->assertSame( $r->id(), $ok['data']['rows'][0]['id'] );

		foreach ( array( '', 'nonsense', wp_create_nonce( 'wp_rest' ) ) as $bad ) {
			$out = $this->boot( array( 'lang' => 'en', 'route' => 'servers', 'n' => $bad ), 'ajax_data' );
			$this->assertSame( 'beltoft_services_v2_nonce', $out['code'], 'nonce: ' . $bad );
			$this->assertArrayNotHasKey( 'data', $out );
		}
	}

	public function test_the_page_data_call_gives_a_guest_nothing_and_another_customer_no_server(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$n = $this->boot( array( 'lang' => 'en', 'route' => '' ) )['n'];

		wp_set_current_user( 0 );
		$guest = $this->boot( array( 'lang' => 'en', 'route' => 'servers', 'n' => $n ), 'ajax_data' );
		$this->assertSame( 'beltoft_services_v2_login', $guest['code'] );

		// A nonce is tied to the user: customer B cannot use customer A's.
		wp_set_current_user( self::factory()->user->create() );
		$other = $this->boot( array( 'lang' => 'en', 'route' => 'servers/' . $this->slug( $r ), 'n' => $n ), 'ajax_data' );
		$this->assertSame( 'beltoft_services_v2_nonce', $other['code'] );

		$own_n = $this->boot( array( 'lang' => 'en', 'route' => '' ) )['n'];
		$other = $this->boot( array( 'lang' => 'en', 'route' => 'servers/' . $this->slug( $r ), 'n' => $own_n ), 'ajax_data' );
		$this->assertSame( 'beltoft_services_forbidden', $other['code'] );
		$this->assertArrayNotHasKey( 'data', $other );
	}

	public function test_the_page_data_call_refuses_an_unknown_language(): void {
		$r = $this->server();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$n   = $this->boot( array( 'lang' => 'en', 'route' => '' ) )['n'];
		$out = $this->boot( array( 'lang' => 'zz', 'route' => 'servers', 'n' => $n ), 'ajax_data' );

		$this->assertSame( 'beltoft_services_v2_lang', $out['code'] );
	}

	// -- The shell ----------------------------------------------------------------------------

	public function test_the_shell_is_the_same_for_every_visitor_and_holds_nothing_personal(): void {
		$r    = $this->server();
		$user = (int) $r->license()['user_id'];
		wp_update_user( array( 'ID' => $user, 'display_name' => 'Ada Lovelace', 'user_email' => 'ada-secret@example.com' ) );

		wp_set_current_user( 0 );
		$guest = Shell::html( 'en' );
		wp_set_current_user( $user );
		$nonce = wp_create_nonce( 'wp_rest' );
		$mine  = Shell::html( 'en' );
		wp_set_current_user( self::factory()->user->create( array( 'display_name' => 'Someone Else' ) ) );
		$other = Shell::html( 'en' );

		$this->assertSame( $guest, $mine );
		$this->assertSame( $guest, $other );

		foreach ( array( 'Ada', 'Lovelace', 'ada-secret', 'Someone Else', $nonce, '_wpnonce', 'wp_rest' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $mine, $needle );
		}
	}

	public function test_the_shell_is_hidden_from_search_engines_and_has_one_per_language(): void {
		$html = Shell::html( 'en' );
		$this->assertStringContainsString( '<meta name="robots" content="noindex, nofollow, noarchive">', $html );
		$this->assertStringContainsString( 'lang="en"', $html );
		$this->assertStringNotContainsString( 'canonical', $html );
		$this->assertStringContainsString( 'lang="da"', Shell::html( 'da' ) );
		$this->assertStringContainsString( 'my-account-v2', $html );
		$this->assertStringContainsString( 'min-konto-v2', Shell::html( 'da' ) );
	}

	public function test_the_shell_answers_its_own_paths_only(): void {
		$this->assertSame( array( 'lang' => 'en', 'route' => '' ), Shell::match( '/en/my-account-v2/' ) );
		$this->assertSame( array( 'lang' => 'en', 'route' => '' ), Shell::match( '/en/my-account-v2' ) );
		$this->assertSame( array( 'lang' => 'da', 'route' => 'servers/web-01' ), Shell::match( '/da/min-konto-v2/servers/web-01/' ) );
		$this->assertNull( Shell::match( '/en/my-account/' ) );
		$this->assertNull( Shell::match( '/da/my-account-v2/' ), 'The Danish address is not served under the English slug.' );
		$this->assertNull( Shell::match( '/en/my-account-v2x/' ) );
		$this->assertNull( Shell::match( '/my-account-v2/' ) );
		$this->assertNull( Shell::match( '/en/my-account-v2/../wp-admin/' ) );
		$this->assertNull( Shell::match( '/en/my-account-v2/servers/UPPER/' ) );
		$this->assertNull( Shell::match( '/en/my-account-v2/a/b/c/d/' ), 'Four levels are not a route.' );
		$this->assertNull( Shell::match( '/en/my-account-v2/' . str_repeat( 'x', 81 ) . '/' ) );
	}

	public function test_the_page_cache_does_not_treat_the_shell_path_as_private(): void {
		// The nginx rule (map $bp_cache_uri_skip) skips these; the shell paths must not match it, or nothing is cached.
		$rule = '~*^/(?:[a-z][a-z]/)?(?:cart|checkout|my-account|wishlist|lost-password|reset-password|kurv|kasse|min-konto)(?:/|$)';
		$re   = '#' . substr( $rule, 3 ) . '#i';

		$this->assertSame( 1, preg_match( $re, '/en/my-account/' ), 'The classic dashboard is skipped.' );
		$this->assertSame( 0, preg_match( $re, '/en/my-account-v2/' ) );
		$this->assertSame( 0, preg_match( $re, '/da/min-konto-v2/servers/web-01/' ) );
	}
}

/**
 * The live part of a row, read the way the classic row reads it.
 */
final class Servers_Live {
	/**
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	public static function of( Resource $r ): array {
		return \BeltoftServices\Proxmox\Vm\Servers::live( $r );
	}
}

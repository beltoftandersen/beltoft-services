<?php
/**
 * The Account details area of the v2 dashboard: the same facts and forms as the classic My Account pages, only the customer's own, no secret
 * in any answer. Nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account;

use BeltoftServices\Account\ApiTokens;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Account\V2AccountPanes;
use BeltoftServices\Account\V2AccountView;
use BeltoftServices\Api\Tokens;
use BeltoftServices\Oauth\Grants;
use BeltoftServices\Oauth\Schema;
use BeltoftServices\Tests\TestCase;

final class V2AccountTest extends TestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
		do_action( 'rest_api_init' );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->user = self::factory()->user->create( array( 'first_name' => 'Ann', 'last_name' => 'Lee', 'display_name' => 'Ann L', 'user_email' => 'ann.v2acct@example.org' ) );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		remove_all_filters( 'beltoft_services_v2_views_test' );
		remove_all_filters( 'wp_redirect' );
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function answer( string $route = 'account', ?int $as = null ): array {
		return Router::answer( $as ?? $this->user, $route, 'en' );
	}

	/** A token of a customer, and the secret it was made with. */
	private function token( int $user, string $name = 'CI', string $scope = Tokens::READ ): array {
		$made = Tokens::create( $user, $name, $scope );
		$this->assertIsArray( $made );

		return $made;
	}

	// -- who may read -------------------------------------------------------------------------

	public function test_a_visitor_who_is_not_logged_in_gets_401_on_both_routes(): void {
		wp_set_current_user( 0 );

		foreach ( array( 'account', 'account/api-tokens', 'support' ) as $route ) {
			$answer = Router::answer( 0, $route, 'en' );
			$this->assertSame( 401, $answer['status'], $route );
			$this->assertArrayNotHasKey( 'data', $answer['body'], $route );
		}

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/beltoft-services/v1/v2/data/account' ) );
		$this->assertSame( 401, $response->get_status() );
	}

	public function test_another_customer_gets_403_and_nothing_is_built(): void {
		$other = self::factory()->user->create();
		$built = 0;
		add_filter( 'beltoft_services_v2_common_words', static function ( $words ) use ( &$built ) {
			++$built;

			return $words;
		} );

		// The logged-in customer is the only one an answer is made for; a request cannot name another.
		$answer = $this->answer( 'account', $other );

		$this->assertSame( 403, $answer['status'] );
		$this->assertArrayNotHasKey( 'data', $answer['body'] );
		$this->assertSame( 0, $built, 'Nothing was built for a customer who is not the logged-in one.' );
		$this->assertFalse( ( new V2AccountView() )->allowed( $other, 'account', '' ) );
		$this->assertTrue( ( new V2AccountView() )->allowed( $this->user, 'account', '' ) );
	}

	// -- the pages ----------------------------------------------------------------------------

	public function test_the_account_page_has_the_tabs_of_what_the_customer_has(): void {
		$this->settings( array( 'mcp_enabled' => 0 ) );
		Cache::bump_global();
		$answer = $this->answer();

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'account', $answer['body']['name'] );
		$this->assertSame( array( 'details', 'api-tokens' ), array_column( $answer['body']['data']['tabs'], 'slug' ), 'Without two-factor login, the Claude connector, licenses and downloads.' );

		foreach ( $answer['body']['data']['tabs'] as $tab ) {
			$this->assertArrayHasKey( $tab['slug'], $answer['body']['data']['panes'] );
			$this->assertNotSame( '', $tab['classic'], 'Every tab has a classic address.' );
		}

		// A tab the customer asked for by address is the same answer.
		$this->assertSame( $answer['body']['data'], $this->answer( 'account/api-tokens' )['body']['data'] );
	}

	public function test_the_details_are_the_users_and_the_nonce_is_the_classic_forms(): void {
		$live = $this->answer()['body']['live']['details'];

		$this->assertSame( array( 'first_name' => 'Ann', 'last_name' => 'Lee', 'display_name' => 'Ann L', 'email' => 'ann.v2acct@example.org' ), $live['values'] );
		$this->assertSame( 1, wp_verify_nonce( $live['nonce'], 'save_account_details' ) );
	}

	public function test_the_details_form_posts_to_the_edit_account_page_that_prints_the_notices(): void {
		$url = $this->answer()['body']['data']['panes']['details']['url'];

		$this->assertStringContainsString( 'edit-account', $url );
	}

	public function test_account_notices_come_from_the_filter_as_plain_live_data(): void {
		$this->assertSame( array(), $this->answer()['body']['live']['notices'] );

		add_filter(
			'beltoft_services_v2_account_notices',
			static fn( $rows, $user ) => array_merge(
				$rows,
				array(
					array( 'text' => '<b>Confirm</b> your address', 'label' => 'Send again', 'url' => 'https://example.org/resend?x=1' ),
					array( 'text' => 'Only text', 'label' => 'No address so no button', 'url' => '' ),
					array( 'text' => '  ' ),
				)
			),
			10,
			2
		);
		$live = $this->answer()['body']['live']['notices'];

		$this->assertSame(
			array(
				array( 'text' => 'Confirm your address', 'label' => 'Send again', 'url' => 'https://example.org/resend?x=1' ),
				array( 'text' => 'Only text', 'label' => '', 'url' => '' ),
			),
			$live
		);
		$this->assertArrayNotHasKey( 'notices', $this->answer()['body']['data'], 'Notices are live, never built into the cached part.' );
	}

	public function test_woocommerce_saves_the_fields_the_page_posts_with_the_nonce_it_gave(): void {
		$live = $this->answer()['body']['live']['details'];
		// The fields the page posts (account-logic.js accountFields): a changed first name and the other values as they were.
		$_POST = $_REQUEST = array(
			'action'                     => 'save_account_details',
			'save-account-details-nonce' => $live['nonce'],
			'account_first_name'         => 'Anna',
			'account_last_name'          => 'Lee',
			'account_display_name'       => 'Ann L',
			'account_email'              => 'ann.v2acct@example.org',
		);
		add_filter( 'wp_redirect', static function () {
			throw new \RuntimeException( 'redirect' );
		} );

		try {
			\WC_Form_Handler::save_account_details();
			$this->fail( 'The classic handler saves and redirects.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		}

		$this->assertSame( 'Anna', get_user_meta( $this->user, 'first_name', true ) );
		wc_clear_notices();
		$this->assertSame( 'Anna', $this->answer()['body']['live']['details']['values']['first_name'], 'The live part reads what was saved at once.' );
	}

	public function test_a_wrong_current_password_is_refused_by_woocommerce_and_nothing_changes(): void {
		$live = $this->answer()['body']['live']['details'];
		$hash = (string) get_userdata( $this->user )->user_pass;
		$_POST = $_REQUEST = array(
			'action'                     => 'save_account_details',
			'save-account-details-nonce' => $live['nonce'],
			'account_first_name'         => 'Ann',
			'account_last_name'          => 'Lee',
			'account_display_name'       => 'Ann L',
			'account_email'              => 'ann.v2acct@example.org',
			'password_current'           => 'not-the-password',
			'password_1'                 => 'Another-pass-1',
			'password_2'                 => 'Another-pass-1',
		);

		\WC_Form_Handler::save_account_details();

		$notices = wc_get_notices( 'error' );
		wc_clear_notices();
		$this->assertNotEmpty( $notices );
		$this->assertSame( 'Your current password is incorrect.', wp_strip_all_tags( (string) $notices[0]['notice'] ) );
		$this->assertSame( $hash, (string) get_userdata( $this->user )->user_pass );
	}

	// -- tokens -------------------------------------------------------------------------------

	public function test_the_tokens_are_the_customers_own_and_no_secret_is_in_any_answer(): void {
		$other = self::factory()->user->create();
		$mine  = $this->token( $this->user, 'Mine' );
		$theirs = $this->token( $other, 'Theirs' );
		$answer = $this->answer();
		$json   = (string) wp_json_encode( $answer );
		$rows   = $answer['body']['live']['api-tokens']['rows'];

		$this->assertSame( array( 'Mine' ), array_column( $rows, 'name' ) );
		$this->assertSame( $mine['uuid'], $rows[0]['uuid'] );
		$this->assertStringNotContainsString( $theirs['uuid'], $json );
		$this->assertStringNotContainsString( 'Theirs', $json );

		foreach ( array( $mine['password'], $theirs['password'], str_replace( ' ', '', $mine['password'] ), str_replace( ' ', '', $theirs['password'] ) ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $json, 'A token is shown once, in the reply to the post that made it.' );
		}

		$this->assertStringNotContainsString( 'user_pass', $json );
		$this->assertStringNotContainsString( (string) get_userdata( $this->user )->user_pass, $json );
	}

	public function test_a_token_of_another_customer_cannot_be_revoked_through_the_classic_form(): void {
		$other  = self::factory()->user->create();
		$theirs = $this->token( $other, 'Theirs' );
		$live   = $this->answer()['body']['live']['api-tokens'];

		$result = ApiTokens::process( $this->user, array( 'action' => 'revoke', 'uuid' => $theirs['uuid'], 'nonce' => $live['nonce'] ) );

		$this->assertFalse( $result['ok'] );
		$this->assertCount( 1, Tokens::all( $other ), 'The other customer\'s token is still there.' );
	}

	public function test_the_tokens_are_read_on_every_request_and_never_cached(): void {
		$first = $this->answer();
		$this->assertSame( array(), $first['body']['live']['api-tokens']['rows'] );

		$this->token( $this->user, 'New one' );
		$second = $this->answer();

		$this->assertSame( array( 'New one' ), array_column( $second['body']['live']['api-tokens']['rows'], 'name' ) );
		$this->assertSame( $first['body']['data'], $second['body']['data'], 'The cached part is the same; the tokens are the live part.' );
		$this->assertNotSame( $first['body']['live']['api-tokens']['nonce'] ?? '', '' );
	}

	public function test_the_live_nonce_makes_a_token_through_the_classic_form_and_full_access_needs_the_code(): void {
		$live = $this->answer()['body']['live']['api-tokens'];

		$made = ApiTokens::process( $this->user, array( 'action' => 'create', 'name' => 'CI', 'scope' => 'read', 'nonce' => $live['nonce'] ) );
		$this->assertTrue( $made['ok'] );
		$this->assertNotSame( '', $made['password'] );

		$full = ApiTokens::process( $this->user, array( 'action' => 'create', 'name' => 'Full', 'scope' => 'full', 'secret' => '000000', 'nonce' => $live['nonce'] ) );
		$this->assertFalse( $full['ok'] );
		$this->assertSame( '', $full['password'] );
		$this->assertSame( 'emailed', $live['step']['kind'] );
		$this->assertContains( ApiTokens::PURPOSE, \BeltoftServices\StepUp::purposes() );

		$bad = ApiTokens::process( $this->user, array( 'action' => 'create', 'name' => 'X', 'scope' => 'read', 'nonce' => 'bad' ) );
		$this->assertFalse( $bad['ok'], 'A form with a wrong nonce is refused.' );
	}

	public function test_the_scopes_are_the_classic_ones_with_full_access_last(): void {
		$pane = $this->answer()['body']['data']['panes']['api-tokens'];

		$this->assertSame( array( 'read', 'actions', 'full' ), array_column( $pane['scopes'], 'value' ) );
		$this->assertSame( ApiTokens::PURPOSE, $pane['purpose'] );
		$this->assertSame( ApiTokens::FIELD, $pane['field'] );
	}

	public function test_the_guide_is_the_one_the_classic_page_prints(): void {
		$this->settings( array( 'api_docs_url' => '' ) );
		Cache::bump( $this->user );
		$pane = $this->answer()['body']['data']['panes']['api-tokens'];

		$this->assertSame( ApiTokens::guide( (string) get_userdata( $this->user )->user_login, rest_url( 'beltoft-services/v1/' ) ), $pane['guide'] );

		$this->settings( array( 'api_docs_url' => 'https://docs.example.org/api' ) );
		Cache::bump_global();
		$pane = $this->answer()['body']['data']['panes']['api-tokens'];

		$this->assertNull( $pane['guide'] );
		$this->assertSame( 'https://docs.example.org/api', $pane['docs_url'] );
	}

	// -- the connector ------------------------------------------------------------------------

	public function test_the_claude_tab_is_there_only_when_the_connector_is_on_and_holds_no_secret(): void {
		$this->settings( array( 'mcp_enabled' => 0 ) );
		Cache::bump_global();
		$this->assertNotContains( 'claude', array_column( $this->answer()['body']['data']['tabs'], 'slug' ) );

		$this->assertTrue( Schema::ready() );
		$this->settings( array( 'mcp_enabled' => 1 ) );
		Cache::bump_global();
		$answer = $this->answer();
		$login  = (string) get_userdata( $this->user )->user_login;

		$this->assertContains( 'claude', array_column( $answer['body']['data']['tabs'], 'slug' ) );
		$this->assertSame( ApiTokens::command( \BeltoftServices\Mcp\Endpoint::url(), $login, '' ), $answer['body']['data']['panes']['claude']['command'] );
		$this->assertStringContainsString( 'YOUR_TOKEN', $answer['body']['data']['panes']['claude']['command'], 'The command is the template: a token is never in it.' );
		$this->assertTrue( $answer['body']['live']['claude']['allowed'] );

		\BeltoftServices\Mcp\Access::set_user( $this->user, false );
		$this->assertFalse( $this->answer()['body']['live']['claude']['allowed'], 'The switch is read live.' );
	}

	public function test_connected_apps_are_the_customers_own(): void {
		$this->settings( array( 'mcp_enabled' => 1 ) );
		Cache::bump_global();
		$other = self::factory()->user->create();
		$insert = new \ReflectionMethod( Grants::class, 'insert' );
		$insert->setAccessible( true );
		$insert->invoke( null, 'refresh', 'secret-mine-' . wp_generate_password( 8, false ), 'fam-mine', 'client-x', $this->user, 'read', time(), time() + HOUR_IN_SECONDS );
		$insert->invoke( null, 'refresh', 'secret-theirs-' . wp_generate_password( 8, false ), 'fam-theirs', 'client-x', $other, 'read', time(), time() + HOUR_IN_SECONDS );

		$apps = $this->answer()['body']['live']['claude']['apps'];
		$json = (string) wp_json_encode( $apps );

		$this->assertCount( 1, $apps );
		$this->assertSame( 'fam-mine', $apps[0]['family'] );
		$this->assertStringNotContainsString( 'fam-theirs', $json );
		$this->assertStringNotContainsString( 'secret-', $json, 'No grant secret is in an answer.' );

		$nonce = $this->answer()['body']['live']['claude']['nonce'];
		$this->assertFalse( ApiTokens::process( $this->user, array( 'action' => 'disconnect', 'family' => 'fam-theirs', 'nonce' => $nonce ) )['ok'], 'Another customer\'s app cannot be disconnected.' );
		$this->assertTrue( ApiTokens::process( $this->user, array( 'action' => 'disconnect', 'family' => 'fam-mine', 'nonce' => $nonce ) )['ok'] );
		$this->assertCount( 1, Grants::connections( $other ) );
	}

	// -- licenses, downloads, security --------------------------------------------------------

	public function test_the_licenses_tab_shows_the_plugin_licenses_without_their_key(): void {
		$license = \BeltoftLicenses\Licenses::create( array( 'product_slug' => 'plug-v2acct', 'user_id' => $this->user, 'email' => 'ann.v2acct@example.org', 'max_activations' => 2 ) );
		$this->assertIsArray( $license );
		Cache::bump( $this->user );

		$answer = $this->answer();
		$json   = (string) wp_json_encode( $answer );

		$this->assertContains( 'licenses', array_column( $answer['body']['data']['tabs'], 'slug' ) );
		$this->assertCount( 1, $answer['body']['live']['licenses']['rows'] );
		$this->assertSame( 1, wp_verify_nonce( $answer['body']['live']['licenses']['rows'][0]['nonce'], 'beltoft_licenses_free_site_' . $license['id'] ) );
		$this->assertStringNotContainsString( (string) $license['license_key'], $json, 'The key is shown on the classic page only.' );
		$this->assertSame( \BeltoftLicenses\Account\Endpoint::url_for_license( $license ) ? V2AccountPanes::licenses_url() : '', $answer['body']['data']['panes']['licenses']['url'] );
	}

	public function test_another_customers_license_is_never_listed(): void {
		$other = self::factory()->user->create( array( 'user_email' => 'other.v2acct@example.org' ) );
		\BeltoftLicenses\Licenses::create( array( 'product_slug' => 'plug-v2acct', 'user_id' => $other, 'email' => 'other.v2acct@example.org', 'max_activations' => 1 ) );
		Cache::bump( $this->user );

		$this->assertNotContains( 'licenses', array_column( $this->answer()['body']['data']['tabs'], 'slug' ) );
		$this->assertArrayNotHasKey( 'licenses', $this->answer()['body']['live'] );
	}

	public function test_the_security_tab_embeds_the_two_factor_page_without_its_frame(): void {
		$this->assertNotContains( 'security', array_column( $this->answer()['body']['data']['tabs'], 'slug' ), 'No two-factor plugin, no tab.' );

		add_shortcode( 'wp-2fa-setup-form', '__return_empty_string' );
		WC()->query->query_vars['security'] = 'security';
		Cache::bump( $this->user );
		$answer = $this->answer();

		$this->assertContains( 'security', array_column( $answer['body']['data']['tabs'], 'slug' ) );
		$this->assertStringContainsString( 'security', $answer['body']['data']['panes']['security']['embed'] );
		$this->assertSame( add_query_arg( 'bs_embed', '1', (string) V2AccountPanes::two_factor_url() ), $answer['body']['data']['panes']['security']['embed'] );
		$this->assertStringNotContainsString( 'bs_classic', wp_json_encode( $answer['body'] ), 'No way back into the classic frame.' );

		remove_shortcode( 'wp-2fa-setup-form' );
		unset( WC()->query->query_vars['security'] );
	}

	// -- support, menu ------------------------------------------------------------------------

	public function test_the_support_page_has_the_contact_address_and_no_tickets_without_the_support_plugin(): void {
		add_filter( 'beltoft_services_support_url', static fn() => 'https://example.org/support/' );
		$answer = $this->answer( 'support' );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'account_support', $answer['body']['name'] );
		$this->assertSame( 'https://example.org/support/', $answer['body']['data']['contact'] );
		$this->assertSame( '', $answer['body']['live']['tickets'] );
	}

	public function test_the_menu_ends_with_support_and_account_details(): void {
		$menu = Router::menu();
		$last = array_slice( array_column( $menu, 'route' ), -2 );

		$this->assertSame( array( 'support', 'account' ), $last, 'Account details is the last entry, support the one before it.' );
		$this->assertSame( 'Account details', end( $menu )['label'] );
	}

	public function test_the_shared_shell_has_a_log_out_place_without_the_customers_link(): void {
		$html = \BeltoftServices\Account\V2\Shell::html( 'en' );

		$this->assertStringContainsString( 'id="bs-v2-rail-logout"', $html );
		$this->assertMatchesRegularExpression( '#<a class="bs-v2__rail-logout" id="bs-v2-rail-logout" data-logout hidden>Log out</a>#', $html, 'No address: the logout link carries a nonce of the customer, the boot answer gives it.' );
		$this->assertStringNotContainsString( 'action=logout', $html );
		$this->assertStringNotContainsString( '_wpnonce', $html );
	}

	public function test_no_word_of_the_page_is_empty_and_the_names_start_with_acct(): void {
		foreach ( \BeltoftServices\Account\V2AccountWords::words() as $key => $text ) {
			$this->assertStringStartsWith( 'acct', $key );
			$this->assertNotSame( '', $text, $key );
			$this->assertStringNotContainsString( '—', $text, 'No em dash in customer text.' );
			$this->assertStringNotContainsString( '·', $text, 'No middle dot in customer text.' );
		}
	}

	public function test_an_address_deeper_than_a_tab_or_naming_no_tab_is_no_route(): void {
		$view = new V2AccountView();

		$this->assertNotNull( $view->route( array( 'account' ) ) );
		$this->assertNotNull( $view->route( array( 'account', 'api-tokens' ) ) );
		$this->assertNull( $view->route( array( 'account', 'x', 'y', 'z' ) ) );
		$this->assertNull( $view->route( array( 'account', 'details', 'y' ) ) );
		$this->assertNull( $view->route( array( 'account', 'nothing' ) ) );
	}
}

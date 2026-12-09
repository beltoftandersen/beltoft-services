<?php
/**
 * The switch that puts the dashboard on the address of the classic My Account: off changes nothing, on redirects, serves and refuses
 * exactly as the rules say.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\Shell;
use BeltoftServices\Account\V2\Takeover;
use BeltoftServices\Domains\FakeClient as Registrar;
use BeltoftServices\Licences\KeyDriver;
use BeltoftServices\Licences\KeyMove;
use BeltoftServices\Licences\KeyOrder;
use BeltoftServices\Resource;
use BeltoftServices\Settings;
use BeltoftServices\Tests\TestCase;

/**
 * A caught redirect (wp_safe_redirect would end the request).
 */
final class TakeoverRedirect extends \RuntimeException {

	public string $to = '';
	public int $status = 0;
}

final class TakeoverTest extends TestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();
		$this->user = (int) self::factory()->user->create();
		wp_set_current_user( $this->user );
		$this->request( '/en/my-account/' );
		add_filter(
			'wp_redirect',
			static function ( $location, $status ) {
				$e     = new TakeoverRedirect( 'redirect' );
				$e->to = (string) $location;
				$e->status = (int) $status;
				throw $e;
			},
			10,
			2
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_redirect' );
		remove_all_filters( 'beltoft_services_v2_classic_route' );
		unset( $_SERVER['HTTP_X_BS_CLASSIC'], $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/';
		unset( $GLOBALS['wp']->query_vars['orders'], $GLOBALS['wp']->query_vars['view-order'], $GLOBALS['wp']->query_vars['edit-account'], $GLOBALS['wp']->query_vars['lost-password'], $GLOBALS['wp']->query_vars['payment-methods'], $GLOBALS['wp']->query_vars['edit-address'], $GLOBALS['wp']->query_vars['customer-logout'], $GLOBALS['wp']->query_vars['order-pay'], $GLOBALS['wp']->query_vars['add-payment-method'] );
		parent::tear_down();
	}

	private function on( bool $on = true ): void {
		$this->settings( array( Takeover::SETTING => $on ? 1 : 0 ) );
	}

	private function request( string $uri, string $method = 'GET' ): void {
		$_SERVER['REQUEST_URI']    = $uri;
		$_SERVER['REQUEST_METHOD'] = $method;
		unset( $_SERVER['HTTP_X_BS_CLASSIC'], $_SERVER['HTTP_SEC_FETCH_DEST'] );
	}

	/**
	 * Runs the redirect decision: the redirect it makes, or null.
	 */
	private function redirected( string $uri, string $method = 'GET' ): ?TakeoverRedirect {
		$this->request( $uri, $method );

		try {
			Takeover::route();
		} catch ( TakeoverRedirect $e ) {
			return $e;
		}

		return null;
	}

	/**
	 * Makes the request an endpoint of the shop (the key WooCommerce knows, the value after it).
	 */
	private function endpoint( string $key, string $value = '' ): void {
		$GLOBALS['wp']->query_vars[ $key ] = $value;
	}

	public function test_the_switch_is_a_setting_and_is_off_by_default(): void {
		$field = Settings::fields()[ Takeover::SETTING ];

		$this->assertSame( 'checkbox', $field['type'] );
		$this->assertSame( 0, $field['default'] );
		$this->assertFalse( Takeover::on() );
	}

	public function test_off_nothing_changes_the_dashboard_stays_on_its_own_address_and_no_request_is_touched(): void {
		$this->assertSame( home_url( '/en/my-account-v2/' ), Lang::base_url( 'en' ) );
		$this->assertSame( home_url( '/da/min-konto-v2/' ), Lang::base_url( 'da' ) );
		$this->assertSame( array( 'lang' => 'en', 'route' => 'servers' ), Shell::match( '/en/my-account-v2/servers' ) );
		$this->assertNull( Shell::match( '/en/my-account/servers' ) );
		$this->assertNull( $this->redirected( '/en/my-account-v2/servers/x/' ) );
		$this->endpoint( 'orders' );
		add_filter( 'beltoft_services_v2_classic_route', static fn() => 'billing/orders' );
		$this->assertNull( $this->redirected( '/en/my-account/orders/' ), 'The classic address is left alone.' );
		$this->assertStringContainsString( 'Open the current My Account', Shell::html( 'en' ) );
	}

	public function test_on_the_bases_are_the_account_pages_own(): void {
		$this->on();

		$this->assertSame( home_url( '/en/my-account/' ), Lang::base_url( 'en' ) );
		$this->assertSame( home_url( '/da/min-konto/' ), Lang::base_url( 'da' ) );
		$this->assertSame( home_url( '/en/my-account/' ), Lang::classic_url( 'en' ), 'Forms are still posted to the account address.' );
		$this->assertSame( array( 'lang' => 'da', 'route' => 'billing/orders' ), Shell::match( '/da/min-konto/billing/orders' ) );
		$this->assertNull( Shell::match( '/en/my-account-v2/servers' ), 'The old address is not the shell any more.' );
	}

	public function test_on_the_old_addresses_lead_to_the_same_route_at_the_new_base_with_a_302(): void {
		$this->on();

		$e = $this->redirected( '/en/my-account-v2/servers/web-1/snapshots/' );
		$this->assertSame( 302, $e->status );
		$this->assertSame( home_url( '/en/my-account/servers/web-1/snapshots/' ), $e->to );

		$e = $this->redirected( '/da/min-konto-v2/' );
		$this->assertSame( home_url( '/da/min-konto/' ), $e->to );

		$e = $this->redirected( '/en/my-account-v2/servers/new/?plan=5' );
		$this->assertSame( home_url( '/en/my-account/servers/new/?plan=5' ), $e->to, 'A query is kept.' );

		wp_set_current_user( 0 );
		$this->assertSame( 302, $this->redirected( '/en/my-account-v2/billing/' )->status, 'Also for a visitor.' );
	}

	public function test_a_navigation_is_a_request_without_the_classic_header_and_for_a_document(): void {
		$this->assertTrue( Takeover::navigation() );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
		$this->assertTrue( Takeover::navigation() );

		foreach ( array( 'empty', 'iframe', 'frame', 'image', 'script' ) as $dest ) {
			$_SERVER['HTTP_SEC_FETCH_DEST'] = $dest;
			$this->assertFalse( Takeover::navigation(), $dest );
		}

		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
		$_SERVER['HTTP_X_BS_CLASSIC']   = '1';
		$this->assertFalse( Takeover::navigation(), 'The header of the dashboard\'s own fetch wins over the browser\'s.' );
	}

	public function test_the_shell_answers_only_a_logged_in_navigation_that_reads_to_a_route_a_view_owns(): void {
		$this->on();
		$serves = static fn( string $path ): bool => ( $m = Shell::match( $path ) ) && Takeover::serves( $m );

		foreach ( array( '/en/my-account/', '/en/my-account/servers/', '/en/my-account/servers/x/snapshots/', '/en/my-account/servers/new/', '/da/min-konto/account/security/', '/en/my-account/billing/orders/12/', '/en/my-account/support/', '/en/my-account/domains/add/', '/en/my-account/databases/new/' ) as $path ) {
			$this->request( $path );
			$this->assertTrue( $serves( $path ), $path );
		}

		foreach ( array( '/en/my-account/lost-password/', '/en/my-account/customer-logout/', '/en/my-account/order-pay/12/', '/en/my-account/add-payment-method/', '/en/my-account/nonsense/' ) as $path ) {
			$this->request( $path );
			$this->assertFalse( $serves( $path ), $path . ' is the shop\'s.' );
		}

		$this->request( '/en/my-account/servers/' );
		$_SERVER['HTTP_X_BS_CLASSIC'] = '1';
		$this->assertFalse( $serves( '/en/my-account/servers/' ), 'A script\'s read of a classic page reaches WooCommerce.' );
		unset( $_SERVER['HTTP_X_BS_CLASSIC'] );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
		$this->assertFalse( $serves( '/en/my-account/' ), 'An embedded page is the shop\'s.' );
		unset( $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$this->request( '/en/my-account/servers/', 'POST' );
		$this->assertFalse( $serves( '/en/my-account/servers/' ), 'A post is never the shell.' );
		$this->request( '/en/my-account/?beltoft_licenses_download=12&_wpnonce=abc' );
		$this->assertFalse( $serves( '/en/my-account/' ), 'A request that carries an action is the shop\'s.' );
		$this->request( '/en/my-account/?utm_source=mail' );
		$this->assertTrue( $serves( '/en/my-account/' ), 'Tracking arguments are harmless.' );
		wp_set_current_user( 0 );
		$this->request( '/en/my-account/servers/' );
		$this->assertFalse( $serves( '/en/my-account/servers/' ), 'A visitor gets the login page, never the shell.' );
	}

	public function test_the_shell_on_the_account_address_has_no_way_into_the_classic_frame_and_holds_nothing_of_the_visitor(): void {
		$this->on();
		$one = Shell::html( 'en', 'servers' );
		wp_set_current_user( (int) self::factory()->user->create() );
		$two = Shell::html( 'en', 'servers' );

		$this->assertSame( $one, $two );
		$this->assertStringNotContainsString( 'Open the current My Account', $one );
		$this->assertStringNotContainsString( 'bs-v2__rail-other', $one );
		$this->assertStringContainsString( '"classic":""', $one, 'The words say no link: the scripts leave the buttons out.' );
		$this->assertStringContainsString( '"other_tab":""', $one );
		$this->assertStringContainsString( 'data-base="' . home_url( '/en/my-account/' ) . '"', $one );
		$this->assertStringContainsString( 'data-classic="' . home_url( '/en/my-account/' ) . '"', $one, 'Forms are still posted there.' );
	}

	public function test_the_build_id_changes_with_the_switch(): void {
		$src = file_get_contents( BELTOFT_SERVICES_PATH . 'src/Account/V2/Shell.php' );

		$this->assertStringContainsString( "Takeover::on() ? 'switch'", $src, 'A cached page of the other mode must reload once.' );
	}

	public function test_an_endpoint_is_redirected_by_its_key_to_the_route_a_feature_gives(): void {
		$this->on();
		$seen = array();
		add_filter(
			'beltoft_services_v2_classic_route',
			static function ( $route, $key, $value, $user ) use ( &$seen ) {
				$seen[] = array( $key, $value, $user );

				return 'orders' === $key ? 'billing/orders' : $route;
			},
			10,
			4
		);
		$this->endpoint( 'orders' );
		$e = $this->redirected( '/da/min-konto/ordrer/' );

		$this->assertSame( 302, $e->status );
		$this->assertSame( home_url( '/da/min-konto/billing/orders/' ), $e->to, 'By key, so the Danish address works.' );
		$this->assertSame( array( array( 'orders', '', $this->user ) ), $seen );
	}

	public function test_a_query_with_an_action_or_a_marker_is_never_redirected_and_a_harmless_one_is_carried(): void {
		$this->on();
		add_filter( 'beltoft_services_v2_classic_route', static fn( $route, $key ) => 'orders' === $key ? 'billing/orders' : $route, 10, 2 );
		$this->endpoint( 'orders' );

		foreach ( array( '?_wpnonce=abc', '?pay_for_order=true&key=wc_order_x', '?change_payment_method=12', '?beltoft_licenses_download=3', '?cancel_subscription=1', '?' . Takeover::STAY . '=1', '?redirect_to=http://example.com/' ) as $query ) {
			$this->assertNull( $this->redirected( '/en/my-account/orders/' . $query ), $query );
		}

		$this->assertSame( home_url( '/en/my-account/billing/orders/?utm_source=mail' ), $this->redirected( '/en/my-account/orders/?utm_source=mail' )->to );
	}

	public function test_a_script_an_embedded_page_a_post_and_a_visitor_are_not_redirected(): void {
		$this->on();
		add_filter( 'beltoft_services_v2_classic_route', static fn( $route, $key ) => 'orders' === $key ? 'billing/orders' : $route, 10, 2 );
		$this->endpoint( 'orders' );
		$this->assertNotNull( $this->redirected( '/en/my-account/orders/' ) );

		$this->request( '/en/my-account/orders/' );
		$_SERVER['HTTP_X_BS_CLASSIC'] = '1';
		Takeover::route();
		unset( $_SERVER['HTTP_X_BS_CLASSIC'] );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty';
		Takeover::route();
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
		Takeover::route();
		$this->assertNull( $this->redirected( '/en/my-account/orders/', 'POST' ) );
		wp_set_current_user( 0 );
		$this->assertNull( $this->redirected( '/en/my-account/orders/' ), 'A visitor gets the login page of the shop.' );
	}

	public function test_an_endpoint_nobody_answers_for_is_left_to_the_shop(): void {
		$this->on();

		foreach ( array( 'lost-password', 'customer-logout', 'order-pay', 'add-payment-method' ) as $key ) {
			$this->endpoint( $key, '12' );
			$this->assertNull( $this->redirected( '/en/my-account/' . $key . '/12/' ), $key );
			unset( $GLOBALS['wp']->query_vars[ $key ] );
		}
	}

	public function test_a_route_that_no_view_owns_is_not_followed(): void {
		$this->on();
		add_filter( 'beltoft_services_v2_classic_route', static fn() => 'nonsense/here' );
		$this->endpoint( 'orders' );
		$this->assertNull( $this->redirected( '/en/my-account/orders/' ) );
	}

	public function test_an_address_that_is_already_the_route_is_answered_by_the_shell_not_redirected_again(): void {
		$this->on();
		add_filter( 'beltoft_services_v2_classic_route', static fn( $route, $key ) => 'orders' === $key ? 'billing/orders' : $route, 10, 2 );
		$this->endpoint( 'orders' );
		$this->assertNull( $this->redirected( '/en/my-account/billing/orders/' ), 'No loop.' );
	}

	public function test_a_visitor_at_a_dashboard_only_address_goes_to_the_login_page_and_back(): void {
		$this->on();
		wp_set_current_user( 0 );

		$e = $this->redirected( '/en/my-account/servers/web-1/?utm_source=x' );

		$this->assertSame( 302, $e->status );
		$this->assertStringStartsWith( home_url( '/en/my-account/' ) . '?redirect_to=', $e->to );
		parse_str( (string) wp_parse_url( $e->to, PHP_URL_QUERY ), $q );
		$this->assertSame( home_url( '/en/my-account/servers/web-1/?utm_source=x' ), $q['redirect_to'], 'Back to the page that was asked for, on this site.' );

		$this->assertNull( $this->redirected( '/en/my-account/' ), 'The base is the login page itself.' );
		$this->assertNull( $this->redirected( '/en/my-account/lost-password/' ) );
		$this->endpoint( 'orders' );
		$this->assertNull( $this->redirected( '/en/my-account/orders/' ), 'A shop endpoint is the login page too.' );
	}

	public function test_every_feature_answers_for_its_own_endpoint_and_for_its_new_page(): void {
		$u = $this->user;
		$r = static fn( string $key, string $value = '' ): string => (string) apply_filters( 'beltoft_services_v2_classic_route', '', $key, $value, $u );

		$this->assertSame( 'servers', $r( \BeltoftServices\Account\ServerLinks::slug() ) );
		$this->assertSame( 'servers/new', $r( \BeltoftServices\Account\ServerLinks::slug(), 'new' ) );
		$this->assertSame( 'databases', $r( ServiceArea::find( 'databases' )->slug() ) );
		$this->assertSame( 'databases/new', $r( ServiceArea::find( 'databases' )->slug(), 'new' ) );
		$this->assertSame( 'domains', $r( ServiceArea::find( 'domains' )->slug() ) );
		$this->assertSame( 'domains/add', $r( ServiceArea::find( 'domains' )->slug(), 'add' ) );
		$this->assertSame( 'email', $r( ServiceArea::find( 'email' )->slug() ) );
		$this->assertSame( 'ssl', $r( ServiceArea::find( 'ssl' )->slug() ) );
		$this->assertSame( 'licences', $r( ServiceArea::find( 'licences' )->slug() ) );
		$this->assertSame( 'apps', $r( ServiceArea::find( 'apps' )->slug() ) );
		$this->assertSame( 'storage', $r( ServiceArea::get( \BeltoftServices\Storage\Storage::class )->slug() ) );
		$this->assertSame( 'dedicated', $r( ServiceArea::get( \BeltoftServices\ManualServer\Dedicated::class )->slug() ) );

		$this->assertSame( 'billing/subscriptions', $r( 'subscriptions' ) );
		$this->assertSame( 'billing/orders', $r( 'orders' ) );
		$this->assertSame( 'billing/orders/p3', $r( 'orders', '3' ) );
		$this->assertSame( '', $r( 'orders', 'abc' ) );
		$this->assertSame( 'billing/payment-methods', $r( 'payment-methods' ) );
		$this->assertSame( 'billing/addresses', $r( 'edit-address' ) );
		$this->assertSame( 'billing/addresses', $r( 'edit-address', 'billing' ) );
		$this->assertSame( 'account', $r( 'edit-account' ) );

		foreach ( array( 'lost-password', 'customer-logout', 'delete-payment-method', 'set-default-payment-method', 'subscription-payment-method', 'order-pay', 'order-received', 'tickets' ) as $key ) {
			$this->assertSame( '', $r( $key, '1' ), $key . ' is not the dashboard\'s.' );
		}

		$this->assertSame( '', $r( ServiceArea::find( 'databases' )->slug(), 'no-such-database' ), 'A name that is no service of this customer\'s.' );
	}

	public function test_one_order_leads_to_its_page_only_for_its_customer(): void {
		$mine  = wc_create_order( array( 'customer_id' => $this->user ) );
		$other = wc_create_order( array( 'customer_id' => (int) self::factory()->user->create() ) );
		$r     = fn( string $value ): string => (string) apply_filters( 'beltoft_services_v2_classic_route', '', 'view-order', $value, $this->user );

		$this->assertSame( 'billing/orders/' . $mine->get_id(), $r( (string) $mine->get_id() ) );
		$this->assertSame( '', $r( (string) $other->get_id() ) );
		$this->assertSame( '', $r( '999999' ) );
	}

	public function test_a_service_leads_to_its_page_by_slug_number_and_tab_and_a_second_hop_stays_put(): void {
		$this->on();
		KeyOrder::register();
		KeyMove::register();
		$key = base64_encode( str_repeat( 'k', 32 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test key.
		add_filter( 'beltoft_services_key', fn() => $key );
		add_filter( 'beltoft_services_domains_client', fn() => new Registrar( true ) );

		$plan    = array( 'lic_kind' => 'edition', 'lic_tier' => 'pro', 'lic_server' => 'vps', 'lic_label' => '' );
		$product = $this->service_product( KeyDriver::ID, $plan, array( 'slug' => 'lic-' . wp_generate_password( 6, false ) ) );
		$order   = wc_create_order( array( 'customer_id' => $this->user ) );
		$order->save();
		$license = $this->service_license( $product, array( 'fire' => false, 'user_id' => $this->user, 'order_id' => $order->get_id() ) );
		$res     = Resource::create( $license, new KeyDriver(), $plan, array( 'lic_ip' => '203.0.113.10', 'lic_attach' => 0 ) );
		$this->assertInstanceOf( Resource::class, $res );
		$res->set( array( 'state' => 'ready', 'desired' => 'ready' ) );

		$licence = (array) Resource::find( $res->id() )->license();
		$slug    = Slugs::for_license( $licence );
		$this->assertNotSame( '', $slug );
		$seg  = ServiceArea::find( 'licences' )->slug();
		$id   = (int) $licence['id'];
		$ask  = fn( string $value, int $user = 0 ): string => (string) apply_filters( 'beltoft_services_v2_classic_route', '', $seg, $value, $user ?: $this->user );
		$plain = sanitize_title( $slug );

		$this->assertSame( 'licences/' . $plain, $ask( $slug ) );
		$this->assertSame( 'licences/' . $plain . '/overview', $ask( $slug . '/overview' ) );
		$this->assertSame( 'licences/' . $plain, $ask( (string) $id ), 'The licence number is accepted too.' );
		$this->assertSame( '', $ask( $slug, (int) self::factory()->user->create() ), 'Another customer gets nothing.' );

		// Second hop: the address the customer was sent to is the dashboard's own, so the shell answers it.
		wp_set_current_user( $this->user );
		$this->endpoint( $seg, $plain . '/overview' );
		$this->assertNull( $this->redirected( '/en/my-account/licences/' . $plain . '/overview/' ), 'No loop.' );
		$this->endpoint( $seg, $id . '/overview' );
		$this->assertSame( home_url( '/en/my-account/licences/' . $plain . '/overview/' ), $this->redirected( '/en/my-account/licences/' . $id . '/overview/' )->to, 'By number to the name.' );
		unset( $GLOBALS['wp']->query_vars[ $seg ] );
		remove_all_filters( 'beltoft_services_key' );
		remove_all_filters( 'beltoft_services_domains_client' );
	}

	public function test_the_order_pages_may_carry_their_choices_and_nothing_else(): void {
		$keys = (array) apply_filters( 'beltoft_services_v2_classic_query_keys', array() );

		$this->assertContains( 'plan', $keys );
		$this->assertContains( 'engine', $keys );
		$this->assertTrue( Takeover::harmless( array( 'plan' => '3', 'engine' => 'postgres' ) ) );
		$this->assertFalse( Takeover::harmless( array( 'plan' => '3', '_wpnonce' => 'x' ) ) );
		$this->assertTrue( Takeover::harmless( array() ) );
	}

	public function test_no_address_of_the_dashboard_leads_into_the_classic_frame(): void {
		$this->on();
		$json = wp_json_encode( array( \BeltoftServices\Account\V2AccountPanes::build( $this->user ), \BeltoftServices\Account\V2AccountPanes::tabs( $this->user ) ) );

		$this->assertStringNotContainsString( Takeover::STAY, (string) $json );
		$this->assertFalse( method_exists( \BeltoftServices\Account\V2AccountPanes::class, 'stay' ) );
	}

	public function test_a_tab_the_customer_has_not_leads_to_the_account_page_not_to_the_classic_frame(): void {
		$u = $this->user;
		$r = static fn( string $key ): string => (string) apply_filters( 'beltoft_services_v2_classic_route', '', $key, '', $u );

		// A customer without two-factor login, licences or downloads has none of the three tabs.
		$this->assertSame( 'account', $r( 'security' ) );
		$this->assertSame( 'account', $r( 'downloads' ) );
		$this->assertSame( 'account', $r( \BeltoftLicenses\Account\Endpoint::slug() ) );
	}

	public function test_the_card_form_page_leads_to_the_dashboard_page_that_embeds_it_and_the_frame_itself_reaches_the_shop(): void {
		$this->on();
		$gateway = static fn() => array( 'fake' => new class() extends \WC_Payment_Gateway {} );
		add_filter( 'woocommerce_available_payment_gateways', $gateway );
		$u = $this->user;
		$r = static fn( string $value = '' ): string => (string) apply_filters( 'beltoft_services_v2_classic_route', '', 'add-payment-method', $value, $u );

		$this->assertSame( 'billing/payment-methods/add', $r() );
		$this->assertSame( '', $r( '1' ), 'Only the page itself.' );

		$this->endpoint( 'add-payment-method' );
		$e = $this->redirected( '/en/my-account/add-payment-method/' );
		$this->assertSame( home_url( '/en/my-account/billing/payment-methods/add/' ), $e->to );

		// The frame: another document inside the page (Sec-Fetch-Dest iframe), asking with bs_embed, is the shop's, whatever it carries.
		$this->assertNull( $this->redirected( '/en/my-account/add-payment-method/?' . Takeover::EMBED . '=1' ) );
		$this->request( '/en/my-account/add-payment-method/' );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
		Takeover::route();
		$this->assertFalse( Takeover::harmless( array( Takeover::EMBED => '1' ) ), 'bs_embed is never a harmless argument, so the shell never answers it.' );
		remove_filter( 'woocommerce_available_payment_gateways', $gateway );
		$this->assertSame( '', $r(), 'No gateway that takes a card: the shop keeps the page.' );
	}

	public function test_every_fetch_of_a_classic_page_in_the_dashboard_says_so_in_a_header(): void {
		$files = array( 'account.js', 'billing.js', 'domains.js', 'servers.js' );

		foreach ( $files as $file ) {
			$src = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/' . $file );

			preg_match_all( '/\.fetch\(([^;]*?)\)\s*\n?\s*\.then|window\.fetch\( url, (init|\{[^}]*\})/s', $src, $m );
			$this->assertGreaterThan( 0, substr_count( $src, "'X-BS-Classic': '1'" ), $file );
		}

		foreach ( glob( BELTOFT_SERVICES_PATH . 'assets/v2/*.js' ) as $path ) {
			$name = basename( $path );

			if ( in_array( $name, array( 'app.js', 'ui.js', 'server-tabs.js', 'databases.js' ), true ) || in_array( $name, $files, true ) ) {
				continue;
			}

			$this->assertStringNotContainsString( 'fetch(', (string) file_get_contents( $path ), $name . ' fetches a page of its own: it must send X-BS-Classic or be reviewed here.' );
		}
	}
}

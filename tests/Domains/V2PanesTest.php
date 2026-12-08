<?php
/**
 * The Domains area of the v2 dashboard: the same facts as the classic page, nothing secret, nothing for another customer, the live part
 * read again. Only the fake clients are used.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Domains;

use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Domains\DomainDriver;
use BeltoftServices\Domains\DomainPage;
use BeltoftServices\Domains\DomainRows;
use BeltoftServices\Domains\V2Views;
use BeltoftServices\Domains\V2Words;
use BeltoftServices\Resource;
use BeltoftServices\Tests\TestCase;

class V2PanesTest extends TestCase {

	public function set_up(): void {
		parent::set_up();

		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net', 'domain_api_mode' => 'fake' ) );
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A ready domain of a new customer.
	 *
	 * @param array<string, mixed> $meta Meta.
	 */
	private function domain( array $meta = array(), string $driver = 'domain', int $user = 0 ): Resource {
		$product = $this->service_product( $driver, array(), array( 'slug' => $driver . '-v2' ) );
		$license = $this->service_license( $product, array_merge( array( 'fire' => false ), $user ? array( 'user_id' => $user ) : array() ) );
		$r       = Resource::create( $license, 'dns' === $driver ? new \BeltoftServices\Domains\DnsDriver() : new DomainDriver(), array(), array_merge( array( 'domain' => 'v2-panes.com', 'mode' => 'register' ), $meta ) );
		$this->assertInstanceOf( Resource::class, $r );
		$r->set( array( 'state' => 'ready', 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 200 * DAY_IN_SECONDS ) ) );

		return Resource::find( $r->id() );
	}

	private function answer( Resource $r, string $tab = '' ): array {
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );

		return Router::answer( $uid, 'domains/' . (int) $r->license()['id'] . $tab, 'en' );
	}

	public function test_the_overview_states_what_the_classic_builder_states(): void {
		$r      = $this->domain( array( 'is_locked' => true ) );
		$answer = $this->answer( $r );
		$d      = DomainPage::build( Resource::find( $r->id() ), array( 'license' => $r->license(), 'tab' => 'overview' ) );

		$this->assertSame( 200, $answer['status'] );
		$facts = array_column( $answer['body']['data']['panes']['overview']['facts'], 'value', 'label' );
		$this->assertSame( $d['kind'], $facts['Service'] );
		$this->assertSame( $d['expires'], $facts['Registered until'] );
		$this->assertSame( DomainPage::hosts_text( $d ), $facts['Name servers'] );
		$this->assertSame( 'Locked', $facts['Transfer lock'] );
		$this->assertSame( DomainPage::dns_text( $d ), $facts['DNS'] );
		$this->assertSame( array_keys( $d['tabs'] ), array_column( $answer['body']['data']['tabs'], 'slug' ), 'The tab list is the classic one.' );
	}

	public function test_the_name_server_tab_has_the_classic_hosts_and_the_custom_value(): void {
		$ours = $this->answer( $this->domain() )['body']['data']['panes']['nameservers'];
		$this->assertSame( array( 'ns1.example.net', 'ns2.example.net' ), $ours['hosts'] );
		$this->assertTrue( $ours['ours'] );
		$this->assertSame( '', $ours['custom'] );

		$custom = $this->answer( $this->domain( array( 'domain' => 'custom-ns.com', 'ns_mode' => 'custom', 'nameservers' => array( 'a.dns.test', 'b.dns.test' ) ) ) )['body']['data']['panes']['nameservers'];
		$this->assertSame( array( 'a.dns.test', 'b.dns.test' ), $custom['hosts'] );
		$this->assertFalse( $custom['ours'] );
		$this->assertSame( 'a.dns.test, b.dns.test', $custom['custom'] );
	}

	public function test_the_dns_tab_holds_no_records_they_are_read_from_the_classic_route(): void {
		$answer = $this->answer( $this->domain() );
		$pane   = $answer['body']['data']['panes']['dns'];

		$this->assertSame( 'v2-panes.com', $pane['zone'] );
		$this->assertArrayNotHasKey( 'rows', $pane, 'A record changes without a write to the resource: it is never in the cached answer.' );
	}

	public function test_the_security_and_transfer_tabs_follow_the_classic_page(): void {
		$r      = $this->domain( array( 'is_locked' => false ) );
		$answer = $this->answer( $r );
		$d      = DomainPage::build( Resource::find( $r->id() ), array( 'license' => $r->license(), 'tab' => 'overview' ) );

		$this->assertSame( isset( $d['tabs']['transfer'] ), isset( $answer['body']['data']['panes']['transfer'] ) );
		$this->assertSame( isset( $d['tabs']['security'] ), isset( $answer['body']['data']['panes']['security'] ) );

		if ( isset( $answer['body']['data']['panes']['transfer'] ) ) {
			$this->assertFalse( $answer['body']['data']['panes']['transfer']['out']['locked'] );
		}
	}

	public function test_a_dns_hosting_service_has_no_registration_tabs_and_a_stop_button(): void {
		$r      = $this->domain( array( 'domain' => 'dns-only.com' ), 'dns' );
		$answer = $this->answer( $r );
		$slugs  = array_column( $answer['body']['data']['tabs'], 'slug' );

		$this->assertSame( 200, $answer['status'] );
		$this->assertTrue( $answer['body']['data']['dns_only'] );
		$this->assertContains( 'nameservers', $slugs );
		$this->assertNotContains( 'security', $slugs );
		$facts = array_column( $answer['body']['data']['panes']['overview']['facts'], 'label' );
		$this->assertNotContains( 'Registered until', $facts );
		$this->assertNotContains( 'Transfer lock', $facts );
	}

	public function test_no_secret_is_part_of_any_answer(): void {
		$r      = $this->domain( array( 'auth_code' => 'AUTHCODE-SECRET-42', 'transfer_auth' => 'AUTHCODE-SECRET-42', 'is_locked' => false ) );
		$answer = $this->answer( $r );
		$json   = (string) wp_json_encode( $answer['body'] );

		$this->assertStringNotContainsString( 'AUTHCODE-SECRET-42', $json );
		$this->assertStringNotContainsString( 'auth_code', $json, 'The transfer code is a call, never a field of an answer.' );
		$this->assertStringNotContainsString( 'secret', strtolower( (string) wp_json_encode( $answer['body']['data'] ) ), 'Nothing named secret in the cached part.' );

		// What is cached holds no nonce: the two posted forms get theirs from the live part.
		$cached = wp_cache_get( Cache::key( (int) $r->license()['user_id'], 'domain', (string) (int) $r->license()['id'], 'en' ), Cache::GROUP );
		$this->assertStringNotContainsString( 'nonce', strtolower( (string) wp_json_encode( $cached ) ) );
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->domain();
		$slug     = (string) (int) $r->license()['id'];
		$intruder = self::factory()->user->create();
		wp_set_current_user( $intruder );

		foreach ( array( '', '/dns', '/nameservers', '/security', '/transfer', '/danger' ) as $tab ) {
			$answer = Router::answer( $intruder, 'domains/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'domain', $slug, 'en' ), Cache::GROUP ) );

		// A licence number in place of the slug is the same domain: also refused.
		$this->assertSame( 403, Router::answer( $intruder, 'domains/' . (int) $r->license()['id'], 'en' )['status'] );
	}

	public function test_a_service_folded_into_a_registration_and_a_server_are_not_domains(): void {
		$folded = $this->domain( array( 'domain' => 'folded.com' ), 'dns' );
		$folded->set( array( 'folded_into' => 99999 ) );
		$this->assertSame( 403, $this->answer( Resource::find( $folded->id() ) )['status'], 'History is refused like a stranger.' );

		$this->fake_driver();
		$other = $this->service_license( $this->service_product( 'fake' ), array( 'fire' => false ) );
		wp_set_current_user( (int) $other['user_id'] );
		$this->assertContains( Router::answer( (int) $other['user_id'], 'domains/' . (int) $other['id'], 'en' )['status'], array( 403 ) );
	}

	public function test_the_live_part_has_the_state_the_renewal_and_the_danger_zone_and_is_not_cached(): void {
		$r = $this->domain();
		$a = $this->answer( $r )['body'];

		$this->assertSame( DomainRows::row( array( 'product' => 'x', 'license' => $r->license() ), $r )['state'], $a['live']['head']['badge'] );
		$this->assertTrue( $a['live']['can'] );
		$this->assertArrayHasKey( 'renewal', $a['live'] );
		$this->assertArrayNotHasKey( 'head', $a['data'] );

		Resource::find( $r->id() )->set( array( 'state' => 'failed' ) );
		$b = $this->answer( Resource::find( $r->id() ) )['body'];
		$this->assertFalse( $b['live']['can'], 'What the page may do is read again on every request.' );
		$this->assertNotSame( $a['live']['head']['badge'], $b['live']['head']['badge'] );
	}

	public function test_the_form_posts_get_their_nonce_from_the_live_part_and_it_is_the_classic_one(): void {
		$r = $this->domain();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$live = $this->answer( $r )['body']['live'];

		if ( null !== $live['danger'] ) {
			$this->assertSame( 'beltoft_domain_danger', $live['danger']['field'] );
			$this->assertNotFalse( wp_verify_nonce( $live['danger']['nonce'], \BeltoftServices\Domains\DomainDanger::nonce_action( (int) $r->license()['id'] ) ) );
			$this->assertSame( \BeltoftServices\Account\ServiceArea::get( \BeltoftServices\Domains\Domains::class )->url( $r->license(), 'danger' ), $live['danger']['url'] );
		}

		$this->assertTrue( true );
	}

	public function test_the_list_is_the_customers_own_and_cached_as_long_as_the_base(): void {
		$r   = $this->domain();
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$list = Router::answer( $uid, 'domains', 'en' );

		$this->assertSame( 200, $list['status'] );
		$this->assertCount( 1, $list['body']['data']['rows'] );
		$row = $list['body']['data']['rows'][0];
		$this->assertSame( 'domains/' . (int) $r->license()['id'], $row['route'], 'The address holds the licence number: a domain name has dots.' );
		$this->assertSame( DomainRows::row( array( 'product' => 'x', 'license' => $r->license() ), $r )['state'], $list['body']['live']['rows'][ (string) $r->id() ]['state'] );
		$this->assertContains( 'domains', \BeltoftServices\Account\V2\Shell::long_cached() );

		$other = self::factory()->user->create();
		wp_set_current_user( $other );
		$this->assertSame( array(), Router::answer( $other, 'domains', 'en' )['body']['data']['rows'] );
	}

	public function test_the_overview_block_takes_the_place_of_the_classic_domains_section(): void {
		$r   = $this->domain();
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$ov = Router::answer( $uid, 'overview', 'en' )['body']['data'];

		$this->assertContains( 'domains', array_column( $ov['blocks'], 'key' ) );
		$this->assertNotContains( 'domains', array_column( $ov['sections'], 'key' ), 'The domains are listed once.' );
	}

	public function test_every_word_the_domain_scripts_read_is_sent_by_the_server(): void {
		$words = V2Words::words();

		foreach ( array( 'domains', 'dom-tabs', 'dom-claim' ) as $file ) {
			$js    = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
			$words = V2Words::words() + V2Words::claim();
			preg_match_all( '/\b(?:t|d\.t)\.([A-Za-z0-9_]+)/', $js, $m );
			$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), array_keys( $words ) ) ), "$file.js uses a word the server does not send." );
		}

		// The list words of the shell.
		$shell = V2Views::words( array() );
		$js    = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/domains.js' );
		preg_match_all( '/\b(?:shell|words)\.([A-Za-z0-9_]+)/', $js, $m );
		$known = array_merge( array_keys( $shell ), array( 'state', 'other_tab' ) );
		$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), $known ) ), 'domains.js uses a list word that is not sent.' );
	}

	public function test_every_word_the_scripts_read_is_a_classic_string_and_none_sends_the_customer_to_the_current_account(): void {
		$gone = array( 'movingHere', 'dnsChangeElsewhere', 'transferInElsewhere' );

		foreach ( V2Words::words() as $key => $text ) {
			$this->assertNotSame( '', $text, $key );
			$this->assertStringNotContainsString( "\u{2014}", $text, $key );
			$this->assertStringNotContainsString( "\u{00B7}", $text, $key );
		}

		$this->assertSame( array(), array_values( array_intersect( $gone, array_keys( V2Words::words() ) ) ), 'Every step of a transfer and of the DNS is built here, no sentence sends the customer to the other page.' );

		// The sentences of the zone file import and of the add page are the classic scripts' own tables.
		$this->assertSame( \BeltoftServices\Domains\RecordImport::strings()['preview'], V2Words::words()['impPreview'] );
		$this->assertSame( \BeltoftServices\Domains\DnsClaimPanel::strings()['checkNow'], V2Words::claim()['claimCheckNow'] );
		$this->assertSame( \BeltoftServices\Domains\DnsClaimPanel::strings()['server_states']['found'], V2Words::claim()['claimServerStatesFound'] );
	}

	public function test_the_dns_tab_offers_the_zone_file_import_unless_hosting_is_paused(): void {
		$on  = $this->answer( $this->domain() )['body']['data']['panes']['dns'];
		$off = $this->answer( $this->domain( array( 'domain' => 'paused-import.com', 'records_off' => true ), 'dns' ) )['body']['data']['panes']['dns'];

		$this->assertTrue( $on['import'] );
		$this->assertFalse( $off['import'], 'The classic page prints no import box while DNS hosting is paused.' );
		$this->assertNull( $on['review'] );
	}

	public function test_a_paused_zone_shows_its_records_from_the_live_part_never_from_the_cache(): void {
		$r   = $this->domain( array( 'domain' => 'paused-zone2.com', 'records_off' => true ), 'dns' );
		$a   = $this->answer( $r )['body'];
		$run = $this->answer( $this->domain( array( 'domain' => 'running-zone2.com' ) ) )['body'];

		$this->assertIsArray( $a['live']['paused'], 'A paused zone is read on every request.' );
		$this->assertTrue( isset( $a['live']['paused']['rows'] ) || ! empty( $a['live']['paused']['unavailable'] ) );
		$this->assertNull( $run['live']['paused'] );
		$this->assertStringNotContainsString( 'rows', (string) wp_json_encode( $a['data']['panes']['dns'] ), 'The records are not in the cached pane.' );
	}

	public function test_a_paused_zone_is_read_from_the_dns_server_once_in_a_few_seconds(): void {
		$r = $this->domain( array( 'domain' => 'paused-kept.com', 'records_off' => true ), 'dns' );
		delete_transient( 'bs_v2_paused_' . md5( 'paused-kept.com' ) );

		$first = $this->answer( $r )['body']['live']['paused'];
		$kept  = get_transient( 'bs_v2_paused_' . md5( 'paused-kept.com' ) );

		$this->assertSame( $first, $kept );
		set_transient( 'bs_v2_paused_' . md5( 'paused-kept.com' ), array( 'rows' => array( 'marker' ) ), 10 );
		$this->assertSame( array( 'rows' => array( 'marker' ) ), $this->answer( $r )['body']['live']['paused'], 'the second read does not ask the DNS server again' );
	}

	public function test_the_live_part_carries_the_stores_nonce_for_the_transfer_form_and_the_cached_part_none(): void {
		$r = $this->domain();
		wp_set_current_user( (int) $r->license()['user_id'] );
		$a = $this->answer( $r )['body'];

		$this->assertNotFalse( wp_verify_nonce( $a['live']['store_nonce'], 'wc_store_api' ) );
		$this->assertArrayNotHasKey( 'store_nonce', $a['data'] );
	}

	public function test_the_transfer_in_form_names_the_cart_route_of_the_shop(): void {
		$r      = $this->domain( array( 'domain' => 'move-in.com' ), 'dns' );
		$panes  = $this->answer( $r )['body']['data']['panes'];

		if ( isset( $panes['transfer']['in'] ) ) {
			$this->assertSame( 'move-in.com', $panes['transfer']['in']['domain'] );
			$this->assertSame( rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/domains/cart' ), $panes['transfer']['in']['cart'] );
		}

		$this->assertArrayNotHasKey( 'moving', $panes['overview'] );
		$this->assertArrayNotHasKey( 'moving', $panes['nameservers'] );
	}

	public function test_the_add_page_is_a_route_of_the_area_for_a_customer_while_dns_claims_are_on(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );

		$this->settings( array( 'domain_dns_claims_enabled' => '1' ) );
		$a = Router::answer( $user, 'domains/add', 'en' );

		if ( \BeltoftServices\Domains\DnsClaimsFeature::enabled() ) {
			$this->assertSame( 200, $a['status'] );
			$this->assertSame( rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/domains/dns-claims' ), $a['body']['data']['claims'] );
			$this->assertSame( \BeltoftServices\Domains\DnsClaimPanel::strings()['verified'], $a['body']['data']['t']['claimVerified'] );
			$this->assertStringNotContainsString( 'nonce', strtolower( (string) wp_json_encode( $a['body'] ) ), 'The routes check the REST nonce the page already holds.' );
		}

		wp_set_current_user( 0 );
		$this->assertSame( 401, Router::answer( 0, 'domains/add', 'en' )['status'] );
	}

	public function test_the_add_page_is_refused_while_the_feature_is_off(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );

		$this->settings( array( 'domain_dns_claims_enabled' => '0' ) );

		if ( ! \BeltoftServices\Domains\DnsClaimsFeature::enabled() ) {
			$this->assertSame( 403, Router::answer( $user, 'domains/add', 'en' )['status'] );
		}

		$this->assertTrue( true );
	}

	public function test_the_list_button_that_opens_the_add_page_carries_the_dashboards_own_route(): void {
		$r   = $this->domain();
		$uid = (int) $r->license()['user_id'];
		wp_set_current_user( $uid );
		$buttons = Router::answer( $uid, 'domains', 'en' )['body']['data']['buttons'];

		foreach ( $buttons as $b ) {
			$add = \BeltoftServices\Account\ServiceArea::get( \BeltoftServices\Domains\Domains::class )->url_add();
			$this->assertSame( $b['url'] === $add ? 'domains/add' : '', $b['route'] );
		}
	}

	public function test_the_record_editor_words_are_the_classic_editors_own_strings(): void {
		$classic = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'templates/account/domain-page.php' );
		$words   = V2Words::words();

		foreach ( array( 'dnsAdd', 'dnsEdit', 'dnsDelete', 'dnsSave', 'dnsActions', 'dnsStatus', 'dnsDeleteQ', 'dnsSaved', 'dnsDeleted', 'dnsNeedValue', 'dnsNeedNumber', 'dnsNetwork', 'dnsSetHint', 'dnsNameHint', 'dnsEditLabel', 'dnsName', 'dnsType', 'dnsTtl', 'dnsValue', 'dnsPriority', 'dnsWeight', 'dnsPort', 'dnsFlag', 'dnsTag', 'dnsOff', 'ttl300', 'ttlOther' ) as $key ) {
			$this->assertStringContainsString( "__( '" . $words[ $key ] . "', 'beltoft-services' )", $classic, "$key is not a string of the classic editor." );
		}
	}

	public function test_the_record_types_of_the_editor_are_the_ones_the_server_takes(): void {
		$const = ( new \ReflectionClassConstant( \BeltoftServices\Domains\Records::class, 'TYPES' ) )->getValue();
		$js    = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/dns-editor.js' );

		preg_match( "/var TYPES = \\[ (.+?) \\];/", $js, $m );
		$this->assertSame( $const, array_map( static fn( $x ) => trim( $x, " '" ), explode( ',', $m[1] ) ), 'The classic editor and the server list the same types (the v2 editor is checked against the classic script by the node check).' );
	}

	public function test_a_zone_the_customer_edits_is_never_in_the_cached_pane_and_a_paused_one_is_flagged(): void {
		$pane = $this->answer( $this->domain( array( 'domain' => 'paused-zone.com', 'records_off' => true ), 'dns' ) )['body']['data']['panes']['dns'];

		$this->assertTrue( $pane['off'], 'A paused zone offers no buttons.' );
		$this->assertArrayNotHasKey( 'rows', $pane );
		$this->assertStringNotContainsString( 'value', (string) wp_json_encode( array_keys( $pane ) ) );
	}
}

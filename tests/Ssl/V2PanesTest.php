<?php
/**
 * The SSL certificates area of the v2 dashboard: the same facts as the classic page, no private key, nothing for another customer. The
 * registrar is the fake model; nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Ssl;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Resource;
use BeltoftServices\Ssl\Keys;
use BeltoftServices\Ssl\Operations;
use BeltoftServices\Ssl\Panels;
use BeltoftServices\Ssl\Ssl;
use BeltoftServices\Ssl\V2Views;

require_once __DIR__ . '/SslTestCase.php';

final class V2PanesTest extends SslTestCase {

	/** A built, ready certificate for a customer who is logged in. */
	private function mine( array $opts = array() ): Resource {
		$r = $this->built( $opts );
		wp_set_current_user( (int) $r->license()['user_id'] );

		return $r;
	}

	private function user( Resource $r ): int {
		return (int) $r->license()['user_id'];
	}

	private function route( Resource $r ): string {
		return 'ssl/' . ( new V2Views() )->segment_of( $r->license() );
	}

	private function answer( Resource $r, string $route = '' ): array {
		return Router::answer( $this->user( $r ), '' !== $route ? $route : $this->route( $r ), 'en' );
	}

	public function test_the_list_holds_the_classic_rows_and_a_route_to_each_page(): void {
		$r      = $this->mine();
		$answer = Router::answer( $this->user( $r ), 'ssl', 'en' );

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'ssl_list', $answer['body']['name'] );
		$row = ServiceArea::get( Ssl::class )->row( \BeltoftLicenses\Account\View::license( $r->license() ), $r );
		$this->assertSame( array( $r->id() ), array_column( $answer['body']['data']['rows'], 'id' ) );
		$this->assertSame( $row['name'], $answer['body']['data']['rows'][0]['name'] );
		$this->assertSame( $this->route( $r ), $answer['body']['data']['rows'][0]['route'] );
		$this->assertSame( $row['state'], $answer['body']['live']['rows'][ $r->id() ]['state'], 'The state is the classic row\'s, read live.' );
		$this->assertSame( Ssl::valid_to( $r ), $answer['body']['live']['rows'][ $r->id() ]['valid'] );
		$this->assertNotSame( '', $answer['body']['live']['rows'][ $r->id() ]['valid'] );
	}

	public function test_the_tone_of_a_row_follows_the_certificate_status_not_the_resource_state(): void {
		$r    = $this->mine();
		$area = ServiceArea::get( Ssl::class );
		$view = \BeltoftLicenses\Account\View::license( $r->license() );

		$this->assertSame( 'ready', (string) $r->get( 'state' ) );

		foreach ( array( 'FAI' => 'off', 'REJ' => 'off', 'EXP' => 'bad', 'REQ' => 'busy' ) as $status => $tone ) {
			$r->set( array( 'ssl_status' => $status ) );
			$row = $area->row( $view, Resource::find( $r->id() ) );

			$this->assertSame( $tone, $row['tone'], $status );
		}

		$r->set( array( 'ssl_status' => 'REQ' ) );
		$this->assertSame( Panels::status_text( Resource::find( $r->id() ) ), $area->row( $view, Resource::find( $r->id() ) )['state'] );

		$r->set( array( 'ssl_status' => 'ACT', 'ssl_cancelled' => 1 ) );
		$row = $area->row( $view, Resource::find( $r->id() ) );
		$this->assertSame( 'Cancelled', $row['state'] );
		$this->assertSame( 'off', $row['tone'] );

		$r->set( array( 'ssl_status' => 'ACT', 'ssl_cancelled' => 0, 'ssl_valid_to' => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) );
		$this->assertSame( 'ok', $area->row( $view, Resource::find( $r->id() ) )['tone'] );
	}

	public function test_the_page_states_what_the_classic_builders_state(): void {
		$r      = $this->mine();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];
		$live   = $answer['body']['live'];

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'ssl_page', $answer['body']['name'] );
		$this->assertSame( 'example.com', $data['name'] );
		$this->assertSame( Panels::note( $r ), $data['note'] );
		$this->assertSame( Panels::facts( $r ), $live['facts'] );
		$this->assertContains( 'status', array_column( $live['facts'], 'key' ) );
		$this->assertSame( Panels::status_text( $r ), $live['facts'][1]['value'] );

		$down = Panels::downloads_model( $r );
		$this->assertSame( array_keys( $down['parts'] ), array_column( $live['downloads']['parts'], 'part' ) );
		$this->assertSame( $down['pull'], $live['downloads']['pull'] );
		$this->assertSame( $down['key'], $live['downloads']['key'] );
		$this->assertSame( 'key', $live['downloads']['key'], 'A key we made is there to take.' );

		$offered = Operations::offered( $r );
		$this->assertSame( $offered['ssl_reissue'], $live['manage']['reissue'] );
		$this->assertSame( $offered['ssl_cancel'], $live['manage']['cancel']['label'] );
		$this->assertSame( array( 'send' => 'CANCEL', 'shown' => 'CANCEL' ), $live['manage']['cancel']['phrase'] );
		$this->assertTrue( $live['manage']['panel'] );
		$this->assertNull( $live['validation'], 'An issued certificate waits for no validation.' );
	}

	public function test_the_private_key_is_in_no_answer_and_a_taken_key_changes_the_offer(): void {
		$r      = $this->mine();
		$key    = (string) Keys::existing( $r );
		$answer = $this->answer( $r );
		$json   = (string) wp_json_encode( $answer );

		$this->assertNotSame( '', $key );
		$this->assertStringNotContainsString( 'PRIVATE', $json );
		$this->assertStringNotContainsString( substr( $key, 40, 30 ), $json, 'The key is taken by its own route, with the emailed code.' );
		$this->assertStringNotContainsString( 'BEGIN CERTIFICATE', $json, 'The certificate parts are read by their own route too.' );

		$this->assertNotNull( Keys::take( $r, $this->user( $r ) ) );
		$live = $this->answer( Resource::find( $r->id() ) )['body']['live'];
		$this->assertSame( 'gone', $live['downloads']['key'] );
	}

	public function test_a_smime_certificate_gives_the_p12_offer(): void {
		$r = $this->mine( array( 'product' => 60, 'total' => 29.0, 'meta' => array( 'ssl_name' => 'christian.beltoft@gmail.com', 'ssl_domain' => 'gmail.com', 'ssl_validation' => 'email', 'ssl_approver' => 'christian.beltoft@gmail.com', 'ssl_person' => 'Test Person' ) ) );
		$this->assertTrue( \BeltoftServices\Ssl\Provision::is_smime( $r ) );

		$live = $this->answer( $r )['body']['live'];
		$this->assertTrue( $live['downloads']['smime'] );
		$this->assertSame( 'p12', $live['downloads']['key'] );
		$this->assertSame( 'Email address', $live['facts'][0]['label'] );
		$this->assertSame( Panels::downloads_model( $r )['key'], $live['downloads']['key'] );
	}

	public function test_a_certificate_waiting_for_validation_gives_the_records_as_the_shared_guide_does(): void {
		$r = $this->mine();
		$r->set(
			array(
				'ssl_status'          => 'REQ',
				'ssl_validation'      => 'dns',
				'ssl_validation_rows' => array( array( 'type' => 'dns', 'domain' => 'example.com', 'name' => '_abc123.example.com', 'value' => 'abc123.validation.authority.example', 'status' => 'manual' ) ),
			)
		);
		$r    = Resource::find( $r->id() );
		$live = $this->answer( $r )['body']['live'];

		$v = $live['validation'];
		$this->assertCount( 1, $v['guides'] );
		$this->assertSame( 'Validate example.com for the certificate', $v['guides'][0]['title'] );
		$this->assertSame( '_abc123', $v['guides'][0]['records'][0]['label'] );
		$this->assertSame( 'abc123.validation.authority.example', $v['guides'][0]['records'][0]['value'] );
		$this->assertCount( 2, $v['guides'][0]['steps'], 'Log in, add the records: no Check now, the authority looks for them.' );
		$this->assertNull( $v['guides'][0]['check'] );
		$this->assertSame( Panels::validation_model( $r, (array) $r->get( 'ssl_validation_rows' ) )['guides'][0]['title'], $v['guides'][0]['title'] );

		// A file for the website keeps its own list.
		$r->set( array( 'ssl_validation' => 'file', 'ssl_validation_rows' => array( array( 'type' => 'file', 'domain' => 'example.com', 'name' => 'http://example.com/.well-known/pki-validation/x.txt', 'value' => 'content', 'status' => 'manual' ) ) ) );
		$v = $this->answer( Resource::find( $r->id() ) )['body']['live']['validation'];
		$this->assertSame( array(), $v['guides'] );
		$this->assertSame( 'content', $v['files'][0]['value'] );
		$this->assertNotSame( '', $v['files_intro'] );

		// An approval email names the address and has no records.
		$r->set( array( 'ssl_validation' => 'email', 'ssl_validation_rows' => array( array( 'type' => 'email', 'value' => 'admin@example.com', 'status' => 'manual' ) ) ) );
		$v = $this->answer( Resource::find( $r->id() ) )['body']['live']['validation'];
		$this->assertStringContainsString( 'admin@example.com', $v['intro'][0] );
		$this->assertSame( array(), $v['guides'] );
	}

	public function test_the_change_of_validation_offers_the_methods_the_classic_form_does(): void {
		$r = $this->mine();
		$r->set( array( 'ssl_status' => 'REQ', 'ssl_validation' => 'dns', 'ssl_validation_rows' => array( array( 'type' => 'dns', 'domain' => 'example.com', 'name' => '_a.example.com', 'value' => 'v.example', 'status' => 'manual' ) ) ) );
		$r      = Resource::find( $r->id() );
		$change = $this->answer( $r )['body']['live']['manage']['change'];

		$this->assertSame( array( 'dns', 'file', 'email' ), array_keys( $change['methods'] ) );
		$this->assertFalse( $change['multi'] );
		$this->assertContains( 'admin@example.com', $change['approvers'] );
		$this->assertSame( Panels::manage_model( $r, Operations::offered( $r ) )['change'], $change );
	}

	public function test_another_customer_gets_403_and_nothing_is_built_for_them(): void {
		$r        = $this->mine();
		$slug     = ( new V2Views() )->segment_of( $r->license() );
		$intruder = (int) self::factory()->user->create();
		wp_set_current_user( $intruder );

		$denied = Router::answer( $intruder, 'ssl/' . $slug, 'en' );
		$this->assertSame( 403, $denied['status'] );
		$this->assertSame( array( 'code', 'message' ), array_keys( $denied['body'] ), 'Nothing but the refusal.' );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'ssl_page', $slug, 'en' ), Cache::GROUP ) );
		$this->assertSame( 403, Router::answer( $intruder, 'ssl/' . $r->license()['id'], 'en' )['status'], 'The licence number is no way round the check.' );
		$this->assertSame( array(), Router::answer( $intruder, 'ssl', 'en' )['body']['data']['rows'], 'Their list holds none of ours.' );
		$this->assertSame( 401, Router::answer( 0, 'ssl', 'en' )['status'] );
	}

	public function test_a_live_fact_is_not_cached_and_a_write_is_seen(): void {
		$r    = $this->mine();
		$one  = $this->answer( $r );
		$days = $one['body']['live']['facts'][1]['value'];
		$this->assertStringContainsString( 'Active', $days );

		$r->set( array( 'ssl_cancelled' => 1 ) );
		$two = $this->answer( Resource::find( $r->id() ) );
		$this->assertSame( 'Cancelled', $two['body']['live']['facts'][1]['value'], 'Status is read on every request.' );
		$this->assertArrayNotHasKey( 'facts', $two['body']['data'], 'No live fact in the cached part.' );
		$this->assertArrayNotHasKey( 'manage', $two['body']['data'] );
	}

	public function test_no_user_is_401_and_an_unknown_name_is_not_found(): void {
		$r = $this->mine();
		$this->assertSame( 401, Router::answer( 0, $this->route( $r ), 'en' )['status'] );
		$this->assertContains( Router::answer( $this->user( $r ), 'ssl/not-mine', 'en' )['status'], array( 403, 404 ) );
	}

	public function test_the_menu_entry_comes_after_email_and_the_words_are_classic_ones(): void {
		$entries = ( new V2Views() )->menu();
		$this->assertSame( array( 'label' => 'SSL certificates', 'route' => 'ssl', 'order' => 70, 'icon' => 'M12 3l7 3v5c0 4.6-3 8.2-7 10-4-1.8-7-5.4-7-10V6zM9 12l2 2 4-4' ), $entries[0] );
		$this->assertSame( 'You have no SSL certificates yet.', apply_filters( 'beltoft_services_v2_strings', array() )['ssl_none'] );
	}
}

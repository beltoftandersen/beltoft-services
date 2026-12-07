<?php
/**
 * The Email area of the v2 dashboard: the same facts as the classic page, nothing secret, nothing for another customer. Only the fake mail
 * client is used; nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Mail;

use BeltoftServices\Mail\V2Views;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Mail\Aliases;
use BeltoftServices\Mail\Email;
use BeltoftServices\Mail\MailAccess;
use BeltoftServices\Mail\MailSettings;
use BeltoftServices\Mail\MailView;
use BeltoftServices\Mail\Mailboxes;
use BeltoftServices\Resource;

require_once __DIR__ . '/MailTestCase.php';

final class V2PanesTest extends MailTestCase {

	private int $user = 0;

	public function set_up(): void {
		parent::set_up();

		$this->user = self::factory()->user->create();
		wp_set_current_user( $this->user );
	}

	/** A ready domain with two mailboxes and one alias. */
	private function seeded( string $domain = 'seed.example' ): Resource {
		$r = $this->ready_mail( $domain, array(), $this->user );
		$this->create_box( $r, 'info', 'Info desk' );
		$this->create_box( Resource::find( $r->id() ), 'sales' );
		$this->mailcow->set_usage( 'info@' . $domain, 2560 * 1048576 );
		$this->assertIsArray( Aliases::create( Resource::find( $r->id() ), 'team', array( 'info@' . $domain, 'sales@' . $domain ) ) );

		return Resource::find( $r->id() );
	}

	private function answer( Resource $r, string $tab = '' ): array {
		return Router::answer( $this->user, 'email/' . V2Views::segment_of( $r->license() ) . $tab, 'en' );
	}

	public function test_every_tab_of_the_classic_page_has_a_pane_and_a_way_out(): void {
		$r      = $this->seeded();
		$answer = $this->answer( $r );
		$data   = $answer['body']['data'];

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'email_domain', $answer['body']['name'] );
		$this->assertSame( array( 'overview', 'aliases', 'dns', 'settings' ), array_column( $data['tabs'], 'slug' ), 'The tabs are the classic list.' );
		$this->assertSame( array_values( ( new \ReflectionMethod( Email::class, 'nav' ) )->invoke( \BeltoftServices\Account\ServiceArea::get( Email::class ) ) ), array_column( $data['tabs'], 'title' ) );

		foreach ( $data['tabs'] as $tab ) {
			$this->assertTrue( $tab['pane'], $tab['slug'] );
			$this->assertArrayHasKey( $tab['slug'], $data['panes'] );
			$this->assertNotSame( '', $tab['classic'] );
		}

		$this->assertSame( 'seed.example', $data['name'] );
	}

	public function test_the_panes_state_what_the_classic_builder_states(): void {
		$r     = $this->seeded();
		$view  = MailView::data( $r );
		$panes = $this->answer( $r )['body']['data']['panes'];

		$this->assertSame( (int) $view['limits']['mailboxes'], $panes['overview']['limits']['mailboxes'] );
		$this->assertSame( (int) $view['limits']['aliases'], $panes['overview']['limits']['aliases'] );
		$this->assertSame( MailView::size( (int) $view['limits']['quota_mb'] ), $panes['overview']['limits']['quota'] );
		$this->assertSame( (int) $view['plan']['limits']['domains'], $panes['overview']['limits']['domains'] );
		$this->assertSame( \BeltoftServices\Mail\MailPassword::hint(), $panes['overview']['password']['hint'] );
		$this->assertSame( array( 'send', 'shown' ), array_keys( $panes['overview']['phrase'] ) );
		$this->assertSame( 'DELETE', $panes['overview']['phrase']['send'] );

		// The DNS tab: the records the classic guide lists, with its own state words.
		$records = $panes['dns']['guide']['records'];
		$this->assertSame( count( $view['dns']['guide']['records'] ), count( $records ) );
		$this->assertSame( array_column( $view['dns']['guide']['records'], 'key' ), array_column( $records, 'key' ) );
		$this->assertSame( array_column( $view['dns']['guide']['records'], 'value' ), array_column( $records, 'value' ) );
		$this->assertSame( 0, $panes['dns']['guide']['found'] );
		$this->assertSame( count( $records ), $panes['dns']['guide']['total'] );
		$this->assertSame( 'dns', $panes['dns']['guide']['check']['kind'] );
		$this->assertCount( 3, $panes['dns']['guide']['steps'], 'Log in, make the records, come back.' );
		$this->assertContains( 'mx', array_column( $records, 'key' ) );

		// The Connect tab: the mail server and the ports a mail program uses.
		$this->assertSame( MailSettings::host(), $panes['settings']['host'] );
		$this->assertSame( MailView::IMAP_PORT, $panes['settings']['imap'] );
		$this->assertSame( array( MailView::SMTP_SSL, MailView::SMTP_TLS ), $panes['settings']['smtp'] );
		$this->assertSame( MailView::POP_PORT, $panes['settings']['pop'] );
		$this->assertCount( 2, $panes['settings']['send'], 'The sending limits of the settings, as sentences.' );
	}

	public function test_the_live_part_is_what_the_mail_server_says(): void {
		$r    = $this->seeded();
		$live = $this->answer( $r )['body']['live'];

		$this->assertSame( array( 'info@seed.example', 'sales@seed.example' ), array_column( $live['mailboxes'], 'email' ) );
		$this->assertSame( array_column( Mailboxes::all( $r ), 'email' ), array_column( $live['mailboxes'], 'email' ), 'The mailboxes are the classic builder\'s.' );
		$this->assertSame( 'Info desk', $live['mailboxes'][0]['name'] );
		$this->assertSame( '2.5 GB of 10 GB (25%)', $live['mailboxes'][0]['usage'] );
		$this->assertSame( 25, $live['mailboxes'][0]['percent'] );
		$this->assertTrue( $live['mailboxes'][0]['reveal'], 'A password nobody has shown yet can be shown once.' );

		$this->assertSame( array( 'team@seed.example' ), array_column( $live['aliases'], 'address' ) );
		$this->assertSame( array( 'info@seed.example', 'sales@seed.example' ), $live['aliases'][0]['goto'] );

		$this->assertSame( '2 of 5 mailboxes in your plan', $live['counts']['used'] );
		$this->assertSame( '1 of 50 aliases used.', $live['counts']['aliases'] );
		$this->assertFalse( $live['counts']['boxes_full'] );
		$this->assertSame( 'ready', $live['head']['kind'] );
		$this->assertSame( 'DNS records needed', $live['head']['badge'], 'The status word is the classic one.' );
		$this->assertFalse( $live['head']['working'] );

		// A mailbox made after the page was cached shows at once: the list is never cached.
		$this->create_box( Resource::find( $r->id() ), 'late' );
		$again = $this->answer( Resource::find( $r->id() ) )['body'];
		$this->assertCount( 3, $again['live']['mailboxes'] );
		$this->assertSame( 'info@seed.example', $again['live']['mailboxes'][0]['email'] );
	}

	public function test_no_password_or_secret_is_part_of_any_answer(): void {
		$r      = $this->seeded();
		$secret = (string) \BeltoftServices\Crypto::decrypt( (string) ( (array) Resource::find( $r->id() )->get( MailAccess::META ) )['info@seed.example']['pw'] );
		$this->assertNotSame( '', $secret );

		foreach ( array( '', '/aliases', '/dns', '/settings' ) as $tab ) {
			$json = (string) wp_json_encode( $this->answer( Resource::find( $r->id() ), $tab )['body'] );

			$this->assertStringNotContainsString( $secret, $json, 'The password is revealed by a call, never sent with the page.' );
			$this->assertStringNotContainsString( 'step_code', $json );
			$this->assertStringNotContainsString( '_wpnonce', $json );
			$this->assertStringNotContainsString( 'mail_api_key', $json );
			$this->assertDoesNotMatchRegularExpression( '/<[a-z]+[ >]/i', $json, 'No markup in the data.' );
		}

		// The stored copy the cache keeps holds no password either.
		$cached = wp_json_encode( wp_cache_get( Cache::key( $this->user, 'email_domain', V2Views::segment_of( $r->license() ), 'en' ), Cache::GROUP ) );
		$this->assertStringNotContainsString( $secret, (string) $cached );
	}

	public function test_the_cached_part_asks_the_mail_server_for_nothing(): void {
		$r = $this->seeded();
		$this->mailcow->calls();
		$before = count( $this->mailcow->calls() );

		( new \BeltoftServices\Mail\V2Views() )->build( $this->user, 'email_domain', V2Views::segment_of( $r->license() ) );

		$this->assertSame( $before, count( $this->mailcow->calls() ), 'build() reads what the site stored; the mail server is asked in live() only.' );
	}

	public function test_another_customer_never_causes_a_pane_to_be_built(): void {
		$r        = $this->seeded();
		$slug     = V2Views::segment_of( $r->license() );
		$intruder = self::factory()->user->create();
		wp_set_current_user( $intruder );

		foreach ( array( '', '/aliases', '/dns', '/settings' ) as $tab ) {
			$answer = Router::answer( $intruder, 'email/' . $slug . $tab, 'en' );
			$this->assertSame( 403, $answer['status'], $tab );
			$this->assertSame( array( 'code', 'message' ), array_keys( $answer['body'] ), 'Nothing but the refusal.' );
		}

		// The licence number is a way in too: it is refused the same.
		$this->assertSame( 403, Router::answer( $intruder, 'email/' . $r->license()['id'], 'en' )['status'] );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'email_domain', $slug, 'en' ), Cache::GROUP ) );

		// Their list holds none of ours.
		$this->assertSame( array(), Router::answer( $intruder, 'email', 'en' )['body']['data']['rows'] );
		$this->assertSame( 401, Router::answer( 0, 'email', 'en' )['status'] );
	}

	public function test_the_list_is_the_customers_own_with_state_and_mailboxes_used(): void {
		$r    = $this->seeded();
		$list = Router::answer( $this->user, 'email', 'en' );

		$this->assertSame( 200, $list['status'] );
		$this->assertSame( 'email_domains', $list['body']['name'] );
		$this->assertCount( 1, $list['body']['data']['rows'] );
		$row = $list['body']['data']['rows'][0];
		$this->assertSame( 'email/' . V2Views::segment_of( $r->license() ), $row['route'] );
		$this->assertSame( 'seed.example', $row['name'] );

		$classic = \BeltoftServices\Account\ServiceArea::get( Email::class )->row( \BeltoftLicenses\Account\View::license( $r->license() ), $r );
		$live    = $list['body']['live']['rows'][ $r->id() ];
		$this->assertSame( $classic['state'], $live['state'] );
		$this->assertSame( $classic['tone'], $live['tone'] );
		$this->assertSame( '2 of 5 mailboxes', $live['details'] );
		$this->assertSame( $classic['url'], $row['url'], 'The way out is the classic address.' );
	}

	public function test_an_extra_domain_of_the_plan_has_its_page_and_the_plan_lists_both(): void {
		$root = $this->seeded( 'root.example' );
		$this->proof['check_txt'] = array( 'status' => 'found', 'servers' => array(), 'reason' => 'found' );
		$child = \BeltoftServices\Mail\MailDomains::add( $root, 'second.example' );
		$this->assertInstanceOf( Resource::class, $child );

		$data = $this->answer( $root )['body']['data']['panes']['overview'];
		$this->assertSame( array( 'root.example', 'second.example' ), array_column( $data['plan']['members'], 'domain' ) );
		$this->assertTrue( $data['plan']['show'] );
		$this->assertSame( '2 of 3 domains', $data['plan']['count'] );
		$this->assertNotSame( '', $data['plan']['members'][1]['route'] );

		$page = $this->answer( Resource::find( $child->id() ) );
		$this->assertSame( 200, $page['status'] );
		$this->assertFalse( $page['body']['data']['panes']['overview']['plan']['is_root'] );
		$this->assertSame( 'root.example', $page['body']['data']['panes']['overview']['plan']['root']['domain'] );
	}

	public function test_the_overview_block_takes_the_place_of_the_classic_email_section(): void {
		$r  = $this->seeded();
		$ov = Router::answer( $this->user, 'overview', 'en' )['body']['data'];

		$this->assertContains( 'mail', array_column( $ov['blocks'], 'key' ) );
		$this->assertNotContains( 'mail', array_column( $ov['sections'], 'key' ), 'The email area is not listed twice.' );

		$block = $ov['blocks'][ array_search( 'mail', array_column( $ov['blocks'], 'key' ), true ) ];
		$this->assertSame( 'mail', $block['replaces'] );
		$this->assertSame( 'email', $block['route'] );
		$this->assertSame( 'seed.example', $block['rows'][0]['name'] );
		$this->assertSame( 'email/' . V2Views::segment_of( $r->license() ), $block['rows'][0]['route'] );
	}

	public function test_a_domain_that_is_not_ready_says_what_the_classic_page_says(): void {
		$r = $this->mail_resource( 'wait.example', array(), array(), $this->user );
		$r->set( array( 'state' => 'provisioning', 'desired' => 'ready' ) );
		$this->assertTrue( $this->answer( Resource::find( $r->id() ) )['body']['live']['head']['kind'] === 'building' );

		$live = $this->answer( Resource::find( $r->id() ) )['body']['live'];
		$this->assertNull( $live['mailboxes'], 'Nothing is read from the mail server before the domain is ready.' );
		$this->assertNotSame( '', $live['head']['wait'] . $live['head']['message'] );
		$this->assertSame( \BeltoftServices\Mail\MailView::wait_text( MailView::data( Resource::find( $r->id() ) ) )['building'], $live['head']['wait'] );
	}
	public function test_a_domain_that_waits_for_the_proof_has_the_proof_record_and_a_check_button(): void {
		$r = $this->mail_resource( 'proofwait.example', array(), array(), $this->user );
		\BeltoftServices\Jobs::enqueue( $r->id() );
		$this->run_jobs( 3 );
		$r = Resource::find( $r->id() );

		$answer = $this->answer( $r );
		$data   = $answer['body']['data']['panes'];
		$this->assertSame( 'building', $answer['body']['live']['head']['kind'] );
		$this->assertTrue( $data['overview']['proof'], 'The Mailboxes tab offers the proof check, as the classic page does.' );
		$this->assertSame( 'proof', $data['dns']['guide']['check']['kind'] );
		$this->assertSame( 'TXT', $data['dns']['guide']['records'][0]['type'] );
		$this->assertStringContainsString( '_beltoft-verify', $data['dns']['guide']['records'][0]['name'] );
		$this->assertSame( \BeltoftServices\Domains\DnsRecordsGuide::proof_purpose(), $data['dns']['guide']['records'][0]['purpose'] );
		$this->assertNull( $answer['body']['live']['mailboxes'] );
	}

	public function test_a_failed_proof_can_be_tried_again_through_the_same_route(): void {
		$this->proof['check_txt'] = array( 'status' => 'missing', 'servers' => array(), 'reason' => 'not_found' );
		$r = $this->mail_resource( 'failedwait.example', array( 'mail_proof_until' => time() - 60 ), array(), $this->user );
		\BeltoftServices\Jobs::enqueue( $r->id() );
		$this->run_jobs( 3 );
		$r = Resource::find( $r->id() );
		$this->assertSame( 'failed', $r->get( 'state' ) );

		$answer = $this->answer( $r );
		$this->assertSame( 'failed', $answer['body']['live']['head']['kind'] );
		$this->assertSame( 'retry', $answer['body']['data']['panes']['dns']['guide']['check']['kind'] );
		$this->assertSame( 'Try again', $answer['body']['data']['panes']['dns']['guide']['check']['label'] );
		$this->assertStringContainsString( 'You can try again until', $answer['body']['live']['head']['wait'] );
		$this->assertSame( '', $answer['body']['live']['head']['message'], 'A failed proof that can be tried again has no contact us sentence.' );
	}

	public function test_a_running_change_is_in_the_live_part_and_the_cached_part_never_holds_it(): void {
		$r = $this->seeded();
		\BeltoftServices\Jobs::start_action( $r, Mailboxes::DNS_CHECK, 'Checking the DNS records' );
		$a = $this->answer( Resource::find( $r->id() ) );

		$this->assertTrue( $a['body']['live']['head']['working'] );
		$this->assertSame( 'Checking the DNS records', $a['body']['live']['head']['label'] );
		$this->assertStringNotContainsString( 'Checking the DNS records', (string) wp_json_encode( $a['body']['data'] ) );
	}
}

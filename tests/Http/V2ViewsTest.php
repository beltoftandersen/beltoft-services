<?php
/**
 * The Apps area of the v2 dashboard: the same rows and facts as the classic page, nothing for another customer, no secret in an answer.
 * No real request is ever made: the recorder answers every call.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Http;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Cache;
use BeltoftServices\Account\V2\Router;
use BeltoftServices\Drivers\Registry;
use BeltoftServices\Http\AccountApps;
use BeltoftServices\Http\Connections;
use BeltoftServices\Http\HttpDriver;
use BeltoftServices\Http\V2Views;
use BeltoftServices\Jobs;
use BeltoftServices\Product;
use BeltoftServices\Reconciler;
use BeltoftServices\Resource;
use BeltoftServices\Tests\TestCase;

final class V2ViewsTest extends TestCase {

	private const SECRET = 'S3cret-Value-Never-Shown';

	/** @var array<int, array<string, mixed>> Mails caught. */
	private $mails = array();

	public function set_up(): void {
		parent::set_up();

		$key = base64_encode( random_bytes( 32 ) );
		add_filter( 'beltoft_services_key', fn() => $key );
		delete_option( Connections::OPTION );

		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		as_unschedule_all_actions( Jobs::SWEEP, array(), Jobs::GROUP );
		$this->settings( array( 'admin_email' => 'ops@example.com' ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_key' );
		delete_option( Connections::OPTION );

		parent::tear_down();
	}

	/**
	 * Records a mail instead of sending it.
	 *
	 * @param mixed                $pre  Short-circuit value.
	 * @param array<string, mixed> $atts Mail arguments.
	 * @return bool
	 */
	public function catch_mail( $pre, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * Saves the connection 'svc'.
	 *
	 * @param array<string, mixed> $over Overrides of the form input.
	 */
	private function connection( array $over = array() ): void {
		$input = array_merge(
			array(
				'label'             => 'Service',
				'base_url'          => 'https://api.example.com/v1',
				'auth'              => 'hmac',
				'secret'            => self::SECRET,
				'endpoints'         => array(
					'provision'   => array( 'method' => 'POST', 'path' => '/tenants' ),
					'pause'       => array( 'method' => 'POST', 'path' => '/tenants/{resource_id}/pause' ),
					'resume'      => array( 'method' => 'POST', 'path' => '/tenants/{resource_id}/resume' ),
					'update_plan' => array( 'method' => 'PUT', 'path' => '/tenants/{remote_id}/plan' ),
					'delete'      => array( 'method' => 'DELETE', 'path' => '/tenants/{remote_id}' ),
					'usage'       => array( 'method' => 'GET', 'path' => '/tenants/{resource_id}/usage' ),
				),
				'body_template'     => '{"tenant":"{resource_id}","email":"{email}","key":"{license_key}","customer":{customer_id},"limit":{limit},"plan":{plan},"note":"for {email}"}',
				'remote_id_field'   => 'data.id',
				'usage_used_field'  => 'used',
				'usage_limit_field' => 'limit',
				'open_url'          => 'https://app.example.com/open?t={token}',
				'open_label'        => 'Open app',
			),
			$over
		);

		$this->assertTrue( Connections::save( 'svc', $input ) );
	}

	/**
	 * A resource of an HTTP service product on connection 'svc'.
	 *
	 * @param array<string, mixed> $plan    Product plan values.
	 * @param array<string, mixed> $license License columns.
	 * @return Resource
	 */
	private function resource( array $plan = array( 'limit' => 5 ), array $license = array() ): Resource {
		$product = $this->service_product( 'http', $plan, array( 'connection' => 'svc', 'max' => 3 ) );
		$row     = $this->service_license( $product, array_merge( array( 'fire' => false ), $license ) );

		$resource = Resource::create( $row, $this->driver(), Product::plan( $product->get_id() ) );
		$this->assertInstanceOf( Resource::class, $resource );

		return $resource;
	}

	/**
	 * The registered HTTP driver.
	 */
	private function driver(): HttpDriver {
		$driver = Registry::get( 'http' );
		$this->assertInstanceOf( HttpDriver::class, $driver );

		return $driver;
	}

	/**
	 * Runs one reconcile step now (any retry wait skipped) and returns the fresh resource.
	 *
	 * @param Resource $r Resource.
	 */
	private function step( Resource $r ): Resource {
		$r->set( array( 'next_attempt_at' => null ) );
		Reconciler::step( Resource::find( $r->id() ) );

		return Resource::find( $r->id() );
	}

	/**
	 * An HTTP response for the recorder.
	 *
	 * @param int                  $code    Status.
	 * @param mixed                $body    Body (arrays are JSON-encoded).
	 * @param array<string, mixed> $headers Headers.
	 * @return array<string, mixed>
	 */
	private static function answer( int $code, $body = '', array $headers = array() ): array {
		return array(
			'headers'  => $headers,
			'body'     => is_array( $body ) ? wp_json_encode( $body ) : (string) $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Answers each request with the next of $answers; the last one repeats.
	 *
	 * @param array<int, mixed> $answers Responses or WP_Errors.
	 */
	private function answers( array $answers ): void {
		$this->respond_with(
			static function () use ( &$answers ) {
				return count( $answers ) > 1 ? array_shift( $answers ) : $answers[0];
			}
		);
	}


	/** A ready app whose usage the service told us. */
	private function ready(): Resource {
		$this->connection();
		$resource = $this->resource();
		$this->answers( array( self::answer( 201, array( 'data' => array( 'id' => 'rem-1' ) ) ), self::answer( 200, array( 'used' => 2, 'limit' => 5 ) ) ) );
		$fresh = $this->step( $resource );
		$this->driver()->status( $fresh );

		return Resource::find( $fresh->id() );
	}

	private function user( Resource $r ): int {
		return (int) $r->license()['user_id'];
	}

	private function slug( Resource $r ): string {
		return ( new V2Views() )->segment_of( $r->license() );
	}

	private function page_of( Resource $r ): array {
		wp_set_current_user( $this->user( $r ) );

		return Router::answer( $this->user( $r ), 'apps/' . $this->slug( $r ), 'en' );
	}

	public function test_the_list_and_the_page_state_what_the_classic_area_states(): void {
		$r = $this->ready();
		wp_set_current_user( $this->user( $r ) );
		$list = Router::answer( $this->user( $r ), 'apps', 'en' );
		$row  = ServiceArea::get( AccountApps::class )->row( \BeltoftLicenses\Account\View::license( $r->license() ), $r );

		$this->assertSame( 200, $list['status'] );
		$this->assertSame( 'apps_list', $list['body']['name'] );
		$this->assertSame( array( $r->id() ), array_column( $list['body']['data']['rows'], 'id' ) );
		$this->assertSame( $row['name'], $list['body']['data']['rows'][0]['name'] );
		$this->assertSame( 'apps/' . $this->slug( $r ), $list['body']['data']['rows'][0]['route'] );
		$live = $list['body']['live']['rows'][ $r->id() ];
		$this->assertSame( $row['state'], $live['state'] );
		$this->assertSame( '2 of 5', $live['details'] );
		$this->assertSame( 'Open app', $live['open']['label'] );
		$this->assertFalse( $live['open']['internal'] );

		$page = $this->page_of( $r );
		$this->assertSame( 'apps_page', $page['body']['name'] );
		$this->assertSame( array( 'label' => 'Usage', 'value' => '2 of 5' ), $page['body']['live']['fact'] );
		$this->assertSame( $this->driver()->account_fact( $r )['value'], $page['body']['live']['fact']['value'] );
		$this->assertSame( $row['name'], $page['body']['data']['name'] );
		$this->assertSame( 'ready', $page['body']['live']['head']['group'] );
		$this->assertNull( $page['body']['live']['extra'], 'Not a counted service.' );
	}

	public function test_the_open_address_is_the_route_without_a_nonce_or_a_token_and_follows_the_state(): void {
		$r    = $this->ready();
		$json = (string) wp_json_encode( $this->page_of( $r ) );

		$this->assertStringContainsString( '/resources/' . $r->id() . '/open', str_replace( '\\/', '/', $json ) );
		$this->assertStringNotContainsString( '_wpnonce', $json );
		$this->assertStringNotContainsString( 'app.example.com', $json, 'The token is made when the route is followed.' );
		$this->assertStringNotContainsString( self::SECRET, $json );

		$r->set( array( 'state' => 'paused' ) );
		$this->assertNull( $this->page_of( Resource::find( $r->id() ) )['body']['live']['open'], 'A paused app has no Open button.' );
	}

	public function test_an_app_with_a_page_of_its_own_in_the_dashboard_opens_there(): void {
		$r = $this->ready();
		add_filter( 'beltoft_services_account_app_url', static fn() => 'https://example.test/my-account/odoowoo/1/' );
		add_filter( 'beltoft_services_v2_app_route', static fn() => 'odoowoo' );

		$open = $this->page_of( $r )['body']['live']['open'];
		$this->assertTrue( $open['internal'] );
		$this->assertSame( 'odoowoo', $open['route'] );
		$this->assertSame( 'https://example.test/my-account/odoowoo/1/', $open['url'], 'The classic address is the way out when no route is given.' );

		remove_all_filters( 'beltoft_services_v2_app_route' );
		$this->assertSame( '', $this->page_of( $r )['body']['live']['open']['route'] );
		remove_all_filters( 'beltoft_services_account_app_url' );
	}

	public function test_another_customer_gets_403_and_nothing_is_built_for_them(): void {
		$r        = $this->ready();
		$slug     = $this->slug( $r );
		$intruder = (int) self::factory()->user->create();
		wp_set_current_user( $intruder );

		$denied = Router::answer( $intruder, 'apps/' . $slug, 'en' );
		$this->assertSame( 403, $denied['status'] );
		$this->assertSame( array( 'code', 'message' ), array_keys( $denied['body'] ) );
		$this->assertFalse( wp_cache_get( Cache::key( $intruder, 'apps_page', $slug, 'en' ), Cache::GROUP ) );
		$this->assertSame( 403, Router::answer( $intruder, 'apps/' . $r->license()['id'], 'en' )['status'] );
		$this->assertSame( array(), Router::answer( $intruder, 'apps', 'en' )['body']['data']['rows'] );
		$this->assertSame( 401, Router::answer( 0, 'apps', 'en' )['status'] );
	}

	public function test_a_live_fact_is_not_cached(): void {
		$r = $this->ready();
		$this->assertSame( '2 of 5', $this->page_of( $r )['body']['live']['fact']['value'] );

		set_transient( 'beltoft_services_http_usage_' . $r->id(), array( 'used' => 4, 'limit' => 5 ), 600 );
		$again = $this->page_of( Resource::find( $r->id() ) );
		$this->assertArrayNotHasKey( 'fact', $again['body']['data'] );
		$this->assertContains( $again['body']['live']['fact']['value'], array( '2 of 5', '4 of 5' ) );
	}

	public function test_the_overview_block_takes_the_place_of_the_classic_apps_section(): void {
		$r = $this->ready();
		wp_set_current_user( $this->user( $r ) );
		$ov = Router::answer( $this->user( $r ), 'overview', 'en' )['body']['data'];

		$this->assertContains( 'apps', array_column( $ov['blocks'], 'key' ) );
		$this->assertNotContains( 'apps', array_column( $ov['sections'], 'key' ), 'The apps are not listed twice.' );
		$block = $ov['blocks'][ array_search( 'apps', array_column( $ov['blocks'], 'key' ), true ) ];
		$this->assertSame( 'apps', $block['replaces'] );
		$this->assertSame( 'apps', $block['route'] );
		$this->assertSame( 'apps/' . $this->slug( $r ), $block['rows'][0]['route'] );
	}

	public function test_the_menu_entry_comes_after_the_licences(): void {
		$this->assertSame( array( 'label' => 'Apps', 'route' => 'apps', 'order' => 110, 'icon' => 'M4 5h16v14H4zM4 9h16M7 7h.01M10 7h.01' ), ( new V2Views() )->menu()[0] );
	}
}

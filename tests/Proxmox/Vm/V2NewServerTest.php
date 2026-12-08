<?php
/**
 * The New server page of the v2 dashboard: the view's data is what the classic picker builds, the order route puts the same cart line in the
 * cart as the classic form, and a refusal says the same words at the same field. FakeClient only: nothing reaches a network.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Proxmox\Vm;

use BeltoftServices\Account\V2\Router;
use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Apps\AppField;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Vm\Offers;
use BeltoftServices\Proxmox\Vm\OsField;
use BeltoftServices\Proxmox\Vm\Picked;
use BeltoftServices\Proxmox\Vm\ServerName;
use BeltoftServices\Proxmox\Vm\ServerPicker;
use BeltoftServices\Proxmox\Vm\SshKeyField;
use BeltoftServices\Proxmox\Vm\V2NewWords;
use BeltoftServices\Proxmox\Vm\V2Words;
use BeltoftServices\Tests\Proxmox\Backup\BackupTestCase;

require_once dirname( __DIR__ ) . '/Backup/BackupTestCase.php';

class V2NewServerTest extends BackupTestCase {

	/**
	 * Variations by "<plan>-<backups>".
	 *
	 * @var array<string, \WC_Product_Variation>
	 */
	private $v = array();

	/**
	 * The customer.
	 *
	 * @var int
	 */
	private $user = 0;

	public function set_up(): void {
		parent::set_up();

		$this->save_cluster(
			array(
				'templates'              => "9000 = Debian 12\n9001 = Ubuntu 24.04",
				'default_template'       => '9000',
				'vendor_snippet'         => 'local:snippets/vm-vendor-cloudinit-v2.yaml',
				'apps_ready'             => 1,
				'apps_enabled'           => array( 'docker', 'wordpress', 'coolify' ),
				'template_families_text' => "9001 = ubuntu-24.04\n9000 = debian-12",
			)
		);

		$this->v = $this->variable_product( array( 'None' => '10', 'Daily' => '12' ) );

		// Plan b is the bigger one.
		foreach ( array( 'b-None', 'b-Daily' ) as $key ) {
			foreach ( array( 'cores' => '4', 'memory_mb' => '8192', 'disk_gb' => '100' ) as $field => $value ) {
				$this->v[ $key ]->update_meta_data( Product::META_PLAN . $field, $value );
			}

			$this->v[ $key ]->save();
		}

		$this->user = self::factory()->user->create();
		wp_set_current_user( $this->user );
		Offers::reset();
		WC()->cart->empty_cart();
		wc_clear_notices();

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		WC()->cart->empty_cart();
		wc_clear_notices();
		remove_all_filters( 'beltoft_services_picker_can_buy' );
		remove_all_filters( 'beltoft_services_picker_rate_limit' );
		Offers::reset();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * The page's answer for a customer.
	 *
	 * @param int $user Customer.
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function page( int $user ): array {
		wp_set_current_user( $user );
		wp_cache_flush();

		return Router::answer( $user, 'servers/new', 'en' );
	}

	/**
	 * A call of the order route.
	 *
	 * @param int                  $user Customer (0 for a guest).
	 * @param array<string, mixed> $body Choices.
	 */
	private function order( int $user, array $body ): \WP_REST_Response {
		wp_set_current_user( $user );
		Offers::reset();
		$request = new \WP_REST_Request( 'POST', '/beltoft-services/v1/servers/order' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * What the cart holds as the checkout will read it (no hash, no product object).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(): array {
		$out = array();

		foreach ( WC()->cart->get_cart() as $line ) {
			$out[] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'variation'    => $line['variation'],
				'quantity'     => (int) $line['quantity'],
				'picked'       => $line[ Picked::KEY ] ?? null,
			);
		}

		return $out;
	}

	private function ed25519(): string {
		$str = static fn( string $s ): string => pack( 'N', strlen( $s ) ) . $s;

		return 'ssh-ed25519 ' . base64_encode( $str( 'ssh-ed25519' ) . $str( random_bytes( 32 ) ) ) . ' me@host'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a test key.
	}

	// -- The view ------------------------------------------------------------------------------------

	public function test_the_page_states_what_the_classic_picker_builds(): void {
		$answer = $this->page( $this->user );
		$data   = $answer['body']['data'];

		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'server_new', $answer['body']['name'] );
		$this->assertTrue( $data['ready'] );
		$this->assertSame( array(), $answer['body']['live'] );

		$plans = Offers::plans();
		$this->assertSame( array_keys( $plans ), array_column( $data['plans'], 'id' ) );
		$this->assertSame( $this->v['a-None']->get_id(), $data['first'] );

		foreach ( $data['plans'] as $card ) {
			$plan = $plans[ $card['id'] ];

			$this->assertSame( $plan['name'], $card['name'] );
			$this->assertSame( ServerPicker::specs( $plan ), $card['specs'] );
			$this->assertSame( array( (int) $plan['cores'], (int) $plan['memory_mb'], (int) $plan['disk_gb'] ), array( $card['cores'], $card['memory_mb'], $card['disk_gb'] ) );
			$this->assertSame( ServerPicker::card_texts( $plan ), $card['texts'] );
			$this->assertSame( ! empty( $plan['backups'] ), $card['backups'] );
			$this->assertSame( $plan['in_stock'], $card['stock'] );
		}

		$a = $data['plans'][0]['texts'];
		$period = (string) $plans[ $this->v['a-None']->get_id() ]['period'];
		$this->assertSame( ServerPicker::price_text( 10.0, $period ), $a['price'] );
		$this->assertSame( 'a: ' . $a['price'], $a['summary'] );
		$this->assertSame( 'a with daily backups: ' . ServerPicker::price_text( 12.0, $period ), $a['summary_backups'] );
		$this->assertStringContainsString( 'Daily backups', $a['backups_label'] );
	}

	public function test_the_system_and_the_apps_are_the_classic_fields_as_data(): void {
		$data = $this->page( $this->user )['body']['data'];
		$plan = Offers::plans()[ $this->v['a-None']->get_id() ];
		$set  = $data['sets'][ $data['plans'][0]['set'] ];
		$os   = OsField::choice_for( (int) $plan['product_id'], (int) $plan['variation_id'] );

		$this->assertSame( (int) $os['default'], $set['system']['default'] );
		$this->assertSame( array( 9000, 9001 ), array_column( $set['system']['options'], 'id' ) );
		$this->assertSame( array( 'debian-12', 'ubuntu-24.04' ), array_column( $set['system']['options'], 'family' ) );
		$this->assertNotEmpty( $set['system']['groups'] );

		$offer = AppField::offer_for( (int) $plan['product_id'], (int) $plan['variation_id'] );
		$apps  = $set['apps'];

		$this->assertSame( array_merge( array( '' ), array_keys( $offer['apps'] ) ), array_column( $apps['items'], 'app' ) );
		$this->assertTrue( $apps['items'][0]['none'] );
		$this->assertTrue( $apps['items'][0]['checked'] );
		$this->assertSame( 'No app', $apps['items'][0]['name'] );
		$this->assertSame( (int) $offer['os'], $set['app_os'] );

		foreach ( $apps['items'] as $item ) {
			$this->assertFalse( $item['disabled'], 'Which tile a plan is too small for is decided by the page from the numbers.' );

			if ( $item['none'] ) {
				continue;
			}

			$choice = $offer['apps'][ $item['app'] ];
			$first  = reset( $choice['choices'] );
			$this->assertSame( AppField::minimum( $first ), $item['min'] );
			$this->assertSame( AppField::needs( $first ), $item['why'] );
			$this->assertNotEmpty( $item['versions'] );
		}

		// The plan that is too small for the app has the numbers the page compares with.
		$coolify = array_values( array_filter( $apps['items'], static fn( $i ) => 'coolify' === $i['app'] ) )[0];
		$this->assertTrue( $coolify['min']['cores'] > (int) $plan['cores'] || $coolify['min']['memory_mb'] > (int) $plan['memory_mb'] || $coolify['min']['disk_gb'] > (int) $plan['disk_gb'] );
	}

	public function test_an_address_names_its_choices_as_the_classic_page_does(): void {
		$data = $this->page( $this->user )['body']['data'];

		$this->assertSame( array( 'plan' => 'plan' ) + ServerPicker::prefill_fields(), $data['query'] );
		$this->assertSame( ServerPicker::BACKUP, $data['query']['backups'] );
		$this->assertSame( OsField::POST_KEY, $data['query']['os'] );
		$this->assertSame( $this->v['a-None']->get_id(), $data['first'], 'The plan the page starts on when the address names none.' );
		$this->assertStringContainsString( 'plan=' . $this->v['b-None']->get_id(), ServerPicker::url( $this->v['b-None']->get_id() ), 'The classic link says ?plan=; the page reads it from the address.' );
	}

	public function test_the_data_is_the_same_for_every_customer_and_holds_nothing_private(): void {
		$other = self::factory()->user->create( array( 'user_email' => 'private-mail@example.test', 'user_login' => 'private-login' ) );
		$one   = $this->page( $this->user )['body'];
		$two   = $this->page( $other )['body'];

		$this->assertSame( $one['data'], $two['data'], 'Nothing in it belongs to a customer who has no licences or domains.' );

		$json = (string) wp_json_encode( $one );

		foreach ( array( 'private-mail@example.test', 'private-login', wp_create_nonce( 'wp_rest' ), 'beltoft-services-picker', ServerPicker::NONCE ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	public function test_a_guest_gets_nothing_and_a_customer_cannot_read_it_as_another(): void {
		$this->assertSame( 401, Router::answer( 0, 'servers/new', 'en' )['status'] );

		// The owner check is the customer's own login, before the cache is asked.
		wp_set_current_user( $this->user );
		$other = self::factory()->user->create();
		$view  = new \BeltoftServices\Proxmox\Vm\V2Views();

		$this->assertTrue( $view->allowed( $this->user, 'server_new', '' ) );
		$this->assertFalse( $view->allowed( $other, 'server_new', '' ) );
		$this->assertFalse( $view->allowed( 0, 'server_new', '' ) );
		$this->assertSame( 403, Router::answer( $other, 'servers/new', 'en' )['status'] );
	}

	public function test_the_route_is_the_new_page_and_no_slug_of_a_server(): void {
		$view = new \BeltoftServices\Proxmox\Vm\V2Views();

		$this->assertSame( array( 'name' => 'server_new', 'arg' => '' ), $view->route( array( 'servers', 'new' ) ) );
		$this->assertSame( 'server', $view->route( array( 'servers', 'new', 'access' ) )['name'] );
		$this->assertSame( 'server', $view->route( array( 'servers', 'web-1' ) )['name'] );
	}

	public function test_a_shop_with_no_plan_says_so(): void {
		add_filter( 'beltoft_services_picker_products', static fn() => array() );
		Offers::reset();
		$data = $this->page( $this->user )['body']['data'];
		remove_all_filters( 'beltoft_services_picker_products' );

		$this->assertFalse( $data['ready'] );
		$this->assertSame( array(), $data['plans'] );
		$this->assertSame( 0, $data['first'] );
	}

	public function test_a_plan_out_of_stock_is_in_the_data_and_is_not_the_start(): void {
		$this->v['a-None']->set_stock_status( 'outofstock' );
		$this->v['a-None']->save();
		Offers::reset();
		$data = $this->page( $this->user )['body']['data'];

		$this->assertFalse( $data['plans'][0]['stock'] );
		$this->assertSame( $this->v['b-None']->get_id(), $data['first'] );
	}

	public function test_a_pay_as_you_go_card_says_what_the_classic_card_says(): void {
		$plan = array(
			'name'         => 'Pay',
			'variation_id' => 0,
			'period'       => 'month',
			'price'        => 0.0,
			'usage'        => array( 'hourly' => 0.0226, 'cap' => 16.5, 'backups_hourly' => 0.0283, 'backups_cap' => 20.6 ),
			'backups'      => array( 'variation_id' => 1, 'extra' => 4.1, 'days' => 7 ),
		);
		$texts = ServerPicker::card_texts( $plan );
		$base  = ServerPicker::payg_lines( 16.5, 0.0226, null );
		$with  = ServerPicker::payg_lines( 20.6, 0.0283, null );
		$strip = static fn( string $html ): string => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

		$this->assertSame( $base['cap'] . ' ' . $base['words'], $texts['price'] );
		$this->assertSame( $base['hourly'], $texts['hourly'] );
		$this->assertSame( $with['cap'] . ' ' . $with['words'], $texts['price_backups'] );
		$this->assertSame( $with['hourly'], $texts['hourly_backups'] );
		$this->assertSame( $base['cap'] . ' ' . $base['words'] . $base['hourly'], $strip( ServerPicker::payg_spans( 16.5, 0.0226, null, 'test' ) ), 'The classic card prints the same four pieces.' );
		$this->assertSame( 'Pay, pay as you go: ' . \BeltoftServices\Usage\Rates::terms( 0.0226, 16.5 ), $texts['summary'] );
		$this->assertSame( 'Pay with daily backups, pay as you go: ' . \BeltoftServices\Usage\Rates::terms( 0.0283, 20.6 ), $texts['summary_backups'] );
	}

	public function test_the_list_button_opens_the_page_inside_the_dashboard_and_the_classic_one_keeps_its_own(): void {
		$list = Router::answer( $this->user, 'servers', 'en' )['body']['data'];

		$this->assertNotEmpty( $list['buttons'] );
		$this->assertSame( 'servers/new', $list['buttons'][0]['route'] );
		$this->assertSame( ServerLinks::url_new(), $list['buttons'][0]['url'], 'The classic address stays as the way out.' );
		$this->assertSame( ServerLinks::url_new(), \BeltoftServices\Proxmox\Vm\Servers::buttons()[0]['url'] );
		$this->assertArrayNotHasKey( 'route', \BeltoftServices\Proxmox\Vm\Servers::buttons()[0], 'The classic list is unchanged.' );

		// The same button is an entry of the Create menu of the bar.
		$create = array_values( array_filter( \BeltoftServices\Account\V2\Shell::create_links(), static fn( array $e ): bool => 'servers/new' === $e['route'] ) );
		$this->assertCount( 1, $create );
		$this->assertSame( 'Create a server', $create[0]['label'] );
	}

	public function test_the_words_are_the_classic_sentences_and_in_one_place(): void {
		$own    = V2NewWords::words();
		$shared = V2Words::strings();

		$this->assertSame( array(), array_values( array_intersect( array_keys( $own ), array_keys( $shared ) ) ) );
		$this->assertSame( 'New server', \BeltoftServices\Proxmox\Vm\V2Views::words( array() )['new_server'] );
		$this->assertSame( 'Continue to checkout', $own['newContinue'] );
		$this->assertSame( 'Server name', $shared['serverName'] );
		$this->assertSame( 'Operating system', $shared['operatingSystem'] );

		$data = $this->page( $this->user )['body']['data'];
		$this->assertSame( $shared + $own, $data['t'] );

		foreach ( array_merge( $own, $data['sets'][0]['apps']['strings'] ) as $word ) {
			$this->assertDoesNotMatchRegularExpression( '/[\x{2014}\x{00B7}]/u', $word, 'No em dash and no middle dot in customer text.' );
		}
	}

	// -- The order route -----------------------------------------------------------------------------

	public function test_the_route_is_registered_for_post_only(): void {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/beltoft-services/v1/servers/order', $routes );
		$this->assertSame( array( 'POST' ), array_keys( $routes['/beltoft-services/v1/servers/order'][0]['methods'] ) );
		$this->assertSame( rest_url( 'beltoft-services/v1/servers/order' ), $this->page( $this->user )['body']['data']['order'] );
	}

	public function test_a_guest_is_refused_and_nothing_is_added(): void {
		$response = $this->order( 0, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertCount( 0, $this->lines() );
	}

	public function test_a_request_without_the_cookie_nonce_is_a_guest(): void {
		// WordPress reads the login cookie only with a valid wp_rest nonce; without it the request has no user and the route says 401.
		wp_set_current_user( 0 );
		$request = new \WP_REST_Request( 'POST', '/beltoft-services/v1/servers/order' );
		$request->set_body_params( array( 'plan' => (string) $this->v['a-None']->get_id() ) );

		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );
	}

	public function test_a_good_order_gives_the_checkout_address_and_the_cart_line(): void {
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000', 'name' => 'web-01' ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( wc_get_checkout_url(), $data['checkout'] );
		$this->assertSame( wc_get_checkout_url(), $data['pay']['url'], 'The step shows the checkout of the shop, not a hardcoded address.' );
		$this->assertStringContainsString( 'bs_embed=1', $data['pay']['src'] );
		$this->assertTrue( $data['pay']['framed'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertCount( 1, $this->lines() );
		$this->assertSame( 'web-01', $this->lines()[0]['picked']['name'] );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function same_as_classic(): array {
		return array(
			'a plan and a system'    => array( array( 'plan' => 'a', 'os' => '9001' ) ),
			'with backups and a name' => array( array( 'plan' => 'a', 'backups' => true, 'os' => '9000', 'name' => 'web-01' ) ),
			'the bigger plan'        => array( array( 'plan' => 'b', 'os' => '9000', 'name' => 'big' ) ),
			'an app'                 => array( array( 'plan' => 'b', 'os' => '9000', 'app' => 'docker', 'version' => '' ) ),
			'an own domain'          => array( array( 'plan' => 'b', 'os' => '9000', 'app' => 'wordpress', 'domain' => 'own', 'own' => 'Shop.Elsewhere.Test' ) ),
			'a key'                  => array( array( 'plan' => 'a', 'os' => '9000', 'ssh_key' => 'KEY' ) ),
		);
	}

	/**
	 * The cart line the route makes is the cart line the classic form makes for the same choices: the same product, variation, attributes and
	 * the same choices on the line.
	 *
	 * @dataProvider same_as_classic
	 *
	 * @param array<string, mixed> $choice Choices (short names; plan is a or b).
	 */
	public function test_the_cart_line_is_the_one_the_classic_form_makes( array $choice ): void {
		$choice['plan'] = (string) $this->v[ $choice['plan'] . '-None' ]->get_id();

		if ( isset( $choice['ssh_key'] ) ) {
			$choice['ssh_key'] = $this->ed25519();
		}

		$names = array(
			'plan'    => ServerPicker::PLAN,
			'backups' => ServerPicker::BACKUP,
			'os'      => OsField::POST_KEY,
			'app'     => AppField::POST_APP,
			'version' => AppField::POST_VERSION,
			'domain'  => AppField::POST_DOMAIN,
			'own'     => AppField::POST_OWN,
			'name'    => ServerName::POST_KEY,
			'ssh_key' => SshKeyField::POST_KEY,
		);
		$post  = array( ServerPicker::FIELD => wp_create_nonce( ServerPicker::NONCE ) );

		foreach ( $choice as $short => $value ) {
			$post[ $names[ $short ] ] = true === $value ? '1' : (string) $value;
		}

		Offers::reset();
		$classic = ServerPicker::process( $post, $this->user );
		$this->assertSame( array(), $classic['errors'], 'The classic form takes these choices.' );
		$want = $this->lines();
		$this->assertCount( 1, $want );
		WC()->cart->empty_cart();

		$response = $this->order( $this->user, $choice );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( $classic['redirect'], $response->get_data()['checkout'] );
		$this->assertSame( $want, $this->lines() );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function refused(): array {
		return array(
			'no plan'         => array( array( 'plan' => '' ), 'plan', 'Choose a plan.' ),
			'unknown plan'    => array( array( 'plan' => '99999999' ), 'plan', 'Choose a plan.' ),
			'unknown system'  => array( array( 'os' => '1234' ), 'os', 'Choose an operating system for your server.' ),
			'no system'       => array( array( 'os' => '' ), 'os', 'Choose an operating system for your server.' ),
			'unknown app'     => array( array( 'app' => 'nextcloud' ), 'app', 'Choose one of the listed apps, or none.' ),
			'unknown version' => array( array( 'app' => 'docker', 'version' => '0.1' ), 'app', 'Choose one of the listed versions.' ),
			'foreign zone'    => array( array( 'plan' => 'b-None', 'app' => 'wordpress', 'domain' => '1', 'zone' => 'theirs.example' ), 'app', 'Choose one of your domains that uses our name servers.' ),
			'too small plan'  => array( array( 'app' => 'coolify' ), 'app', '' ),
			'a bad key'       => array( array( 'ssh_key' => 'not a key' ), 'ssh_key', '' ),
			'a long name'     => array( array( 'name' => str_repeat( 'a', 64 ) ), 'name', '' ),
			'a name with html' => array( array( 'name' => '<b>x</b>' ), 'name', '' ),
		);
	}

	/**
	 * @dataProvider refused
	 *
	 * @param array<string, mixed> $over    Choices to change.
	 * @param string               $field   Field the message is for.
	 * @param string               $message Message, '' for any.
	 */
	public function test_a_refusal_names_the_field_and_the_classic_words_and_adds_nothing( array $over, string $field, string $message ): void {
		$body     = array_merge( array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ), $over );
		// A plan named by its key is that variation (the bigger plan has room for an app).
		$body['plan'] = isset( $this->v[ $body['plan'] ] ) ? (string) $this->v[ $body['plan'] ]->get_id() : $body['plan'];
		$response = $this->order( $this->user, $body );
		$data     = $response->get_data();

		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( $field, $data['errors'] );
		$this->assertSame( reset( $data['errors'] ), $data['message'] );

		if ( '' !== $message ) {
			$this->assertSame( $message, $data['errors'][ $field ] );
		}

		// The classic form says the same.
		$post = array( ServerPicker::FIELD => wp_create_nonce( ServerPicker::NONCE ), ServerPicker::PLAN => $body['plan'] );
		$map  = array( 'os' => OsField::POST_KEY, 'app' => AppField::POST_APP, 'version' => AppField::POST_VERSION, 'domain' => AppField::POST_DOMAIN, 'zone' => AppField::POST_ZONE, 'ssh_key' => SshKeyField::POST_KEY, 'name' => ServerName::POST_KEY );

		foreach ( $body as $short => $value ) {
			if ( isset( $map[ $short ] ) ) {
				$post[ $map[ $short ] ] = (string) $value;
			}
		}

		Offers::reset();
		$this->assertSame( ServerPicker::process( $post, $this->user )['errors'], $data['errors'] );
		$this->assertCount( 0, $this->lines(), 'Nothing was added.' );
	}

	public function test_backups_the_plan_does_not_offer_are_refused(): void {
		$this->v['b-Daily']->set_status( 'private' );
		$this->v['b-Daily']->save();
		Offers::reset();
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['b-None']->get_id(), 'os' => '9000', 'backups' => true ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'Backups are not offered for this plan.', $response->get_data()['errors']['backups'] );
	}

	public function test_a_plan_out_of_stock_and_a_site_rule_are_refused_at_the_plan(): void {
		$this->v['a-None']->set_stock_status( 'outofstock' );
		$this->v['a-None']->save();
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ) );
		$this->assertSame( 'That plan is out of stock. Choose another plan.', $response->get_data()['errors']['plan'] );

		$this->v['a-None']->set_stock_status( 'instock' );
		$this->v['a-None']->save();
		add_filter( 'beltoft_services_picker_can_buy', '__return_false' );
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ) );
		$this->assertSame( 'This plan cannot be ordered right now.', $response->get_data()['errors']['plan'] );
	}

	public function test_a_subscription_payment_in_the_cart_is_refused_in_the_form_and_stays(): void {
		$simple = new \WC_Product_Simple();
		$simple->set_name( 'Other' );
		$simple->set_regular_price( '5' );
		$simple->set_status( 'publish' );
		$simple->save();

		$item = array( 'product_id' => $simple->get_id(), 'subscription_renewal' => array( 'subscription_id' => 1 ) );
		$key  = md5( (string) wp_json_encode( $item ) );
		$cart = WC()->cart->get_cart_contents();

		$cart[ $key ] = array_merge( array( 'key' => $key, 'variation_id' => 0, 'variation' => array(), 'quantity' => 1, 'data' => $simple ), $item );
		WC()->cart->set_cart_contents( $cart );

		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'form' => 'Finish or remove the subscription payment in your cart first.' ), $response->get_data()['errors'] );
		$this->assertSame( array( $key ), array_keys( WC()->cart->get_cart() ) );
	}

	public function test_the_shops_refusal_of_an_add_is_the_text_of_the_form(): void {
		add_filter(
			'woocommerce_add_cart_item_data',
			static function () {
				throw new \Exception( 'No room for that.' );
			}
		);
		$response = $this->order( $this->user, array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' ) );
		remove_all_filters( 'woocommerce_add_cart_item_data' );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'form' => 'No room for that.' ), $response->get_data()['errors'] );
	}

	public function test_the_classic_rate_limit_applies_and_says_429(): void {
		add_filter( 'beltoft_services_picker_rate_limit', static fn() => 2 );
		$body = array( 'plan' => (string) $this->v['a-None']->get_id(), 'os' => '9000' );

		$this->assertSame( 200, $this->order( $this->user, $body )->get_status() );
		$this->assertSame( 200, $this->order( $this->user, $body )->get_status() );
		$third = $this->order( $this->user, $body );

		$this->assertSame( 429, $third->get_status() );
		$this->assertSame( array( 'form' => 'Too many tries. Please wait a while and try again.' ), $third->get_data()['errors'] );
	}

	public function test_nothing_but_the_known_choices_is_read(): void {
		$response = $this->order(
			$this->user,
			array(
				'plan'     => (string) $this->v['a-None']->get_id(),
				'os'       => '9000',
				'variation_id' => $this->v['b-None']->get_id(),
				'quantity' => 50,
				'redirect' => 'https://evil.example/',
				'name'     => array( 'x' ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( wc_get_checkout_url(), $response->get_data()['checkout'] );
		$this->assertSame( $this->v['a-None']->get_id(), $this->lines()[0]['variation_id'] );
		$this->assertSame( 1, $this->lines()[0]['quantity'] );
		$this->assertSame( '', $this->lines()[0]['picked']['name'] );
	}
}

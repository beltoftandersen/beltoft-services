<?php
/**
 * Shared helpers for the test suite.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests;

use BeltoftServices\Product;
use BeltoftServices\Settings;
use BeltoftServices\Tests\Support\FakeDriver;

/**
 * Base test case: settings, Action Scheduler runner and an HTTP recorder.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Requests seen by the recorder.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>}>
	 */
	protected $http_calls = array();

	/**
	 * Answers requests; null means a plain 200 with an empty body.
	 *
	 * @var callable|null
	 */
	protected $http_responder = null;

	/**
	 * Seconds the Proxmox status re-reads would have slept.
	 *
	 * @var int[]
	 */
	protected $pauses = array();

	/**
	 * A test that needs something outside this repository (a sibling plugin, a node, a file) that is not there.
	 * Skips with the reason in the output; with BELTOFT_TESTS_STRICT=1 (a release check, CI) it fails instead, so a
	 * green run cannot hide that a whole area was not exercised.
	 *
	 * @param string $why What is missing.
	 */
	protected function environment_missing( string $why ): void {
		if ( getenv( 'BELTOFT_TESTS_STRICT' ) ) {
			$this->fail( 'Missing test environment (BELTOFT_TESTS_STRICT is set): ' . $why );
		}

		$this->markTestSkipped( 'MISSING ENVIRONMENT: ' . $why );
	}

	/**
	 * Ids of one kind that belong to an optional feature, which the tests of the shared code leave out of exact lists.
	 * The feature's test bootstrap answers beltoft_services_tests_optional_<kind> (hosting: tests/Hosting/bootstrap-hosting.php);
	 * its own tests assert its part.
	 *
	 * @param string $kind For example driver_ids, mcp_tools, email_ids.
	 * @return string[]
	 */
	protected function optional( string $kind ): array {
		return array_values( (array) apply_filters( 'beltoft_services_tests_optional_' . $kind, array() ) );
	}

	/**
	 * A map without the entries (by key) of an optional feature; see optional().
	 *
	 * @param array<string, mixed> $map  Map.
	 * @param string               $kind Kind of optional keys.
	 * @return array<string, mixed>
	 */
	protected function without_optional( array $map, string $kind ): array {
		return array_diff_key( $map, array_flip( $this->optional( $kind ) ) );
	}

	/**
	 * Options that a test which commits (a table, an order purge) leaves behind and that the tests after it must find as they were.
	 *
	 * @var array<string, mixed>
	 */
	private array $kept_options = array();

	public function set_up(): void {
		parent::set_up();

		foreach ( array( 'woocommerce_currency', 'admin_email', 'beltoft_services_settings' ) as $name ) {
			$this->kept_options[ $name ] = get_option( $name, null );
		}
		// The IPv4 pool mails (running low, empty) are the subject of their own test; elsewhere an emptied pool must not add a mail.
		add_filter( 'beltoft_services_ipv4_alerts', '__return_false' );
		// A feature with static memos of its own resets them here (hosting: tests/Hosting/bootstrap-hosting.php).
		do_action( 'beltoft_services_tests_reset' );
		// The per-request read memo is a static: a test that opened an account page or switched it on must not leave it on.
		\BeltoftServices\Resource::memo_end();
		\BeltoftServices\Usage\Catalog::forget();
		\BeltoftServices\Usage\Items::reset();
		\BeltoftServices\Proxmox\Addon\AddonCart::reset_products();
		// The licenses activation table is outside WordPress' per-test rollback. A domain resource
		// from an earlier test would be picked up by the daily sync during unrelated alert tests.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Isolated PHPUnit fixture reset.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'beltoft_licenses_activations WHERE kind = %s', 'domain' ) );
		// The daily domain jobs are scheduled once per test database and fall due by the wall clock,
		// so run_jobs() would run them in whichever test comes after their time. Tests call them directly.
		// A test that commits (a schema install, the licence clean-up) leaves its queued plugin jobs behind, and the next
		// test that reads "the first queued job" picks one of those up. Every test starts with none queued.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Isolated PHPUnit fixture reset, fixed names.
		$wpdb->query( $wpdb->prepare( "DELETE a FROM {$wpdb->prefix}actionscheduler_actions a JOIN {$wpdb->prefix}actionscheduler_groups g ON g.group_id = a.group_id WHERE g.slug = %s AND a.status = %s", 'beltoft-services', 'pending' ) );

		// A feature adds the recurring hooks of its own through the filter (hosting: tests/Hosting/bootstrap-hosting.php).
		foreach ( apply_filters( 'beltoft_services_tests_clear_hooks', array( \BeltoftServices\Domains\Sync::HOOK, \BeltoftServices\Domains\Sync::DELEGATION_HOOK, \BeltoftServices\Domains\Sync::HEALTH_HOOK, 'beltoft_services_domain_prices', \BeltoftServices\Domains\Security::HOOK ) ) as $hook ) {
			as_unschedule_all_actions( $hook, array(), 'beltoft-services' );
		}

		$this->order_floor = $this->highest_order_id();
		$this->licence_floor = $this->highest_licence_ids();

		$this->http_calls     = array();
		$this->http_responder = null;

		// The low private network pool mail is tested on its own; other tests count mails and seed one or two networks.
		update_option( \BeltoftServices\Alerts::POOL_OPTION, 'zero', false );

		add_filter( 'pre_http_request', array( $this, 'record_http' ), 10, 3 );

		// A public DNS lookup (an app on the customer's own domain) answers "nothing there" and never reaches the network; a test sets its own answers.
		add_filter( 'beltoft_services_dns_resolve', static fn( $answer ) => null === $answer ? array() : $answer );

		// The ownership check asks the delegated name servers first: by default they "cannot be reached", so nothing in a test
		// run reaches the network (the system resolver filter above answers instead). A test sets its own proof answers.
		add_filter(
			'beltoft_services_dns_proof_result',
			static fn( $result, $call ) => null === $result && in_array( $call, array( 'delegation', 'check_txt' ), true ) ? array( 'status' => 'unknown', 'reason' => 'test_no_network', 'ns' => array(), 'ips' => array(), 'ds' => null, 'ours' => false, 'servers' => array() ) : $result,
			5,
			2
		);

		// Re-reads of a lagging Proxmox status never sleep in tests; the pauses are counted.
		$this->pauses = array();
		add_filter(
			'beltoft_services_proxmox_pause',
			fn() => function ( int $seconds ): void {
				$this->pauses[] = $seconds;
			}
		);
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_http' ), 10 );
		\BeltoftServices\Currency::reset();
		\BeltoftServices\Resource::memo_end();

		parent::tear_down();

		// After the rollback: only what a test committed is left to repair or delete.
		foreach ( $this->kept_options as $name => $value ) {
			if ( null === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}

		$this->purge_committed_orders();
	}

	/** Highest order or subscription id when the test started. */
	private int $order_floor = 0;

	/** @var array<string, int> Highest id per beltoft-licenses table when the test started. */
	private array $licence_floor = array();

	/**
	 * The licence and activation tables that a committed test leaves rows in.
	 *
	 * @return array<string, string> Name => table.
	 */
	private function licence_tables(): array {
		$tables = \BeltoftLicenses\Install::tables();

		return array_intersect_key( $tables, array_flip( array( 'licenses', 'activations' ) ) );
	}

	/**
	 * @return array<string, int>
	 */
	private function highest_licence_ids(): array {
		global $wpdb;
		$out = array();
		foreach ( $this->licence_tables() as $name => $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test fixture bookkeeping, fixed names.
			$out[ $name ] = (int) $wpdb->get_var( "SELECT MAX(id) FROM `{$table}`" );
		}

		return $out;
	}

	/**
	 * The highest id in the orders tables (posts and, where it exists, HPOS).
	 */
	private function highest_order_id(): int {
		global $wpdb;
		$types = "'shop_order','shop_subscription','shop_order_refund','shop_order_placehold'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test fixture bookkeeping, fixed names.
		$high = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type IN ({$types})" );
		$hpos = $wpdb->prefix . 'wc_orders';
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) ) {
			$high = max( $high, (int) $wpdb->get_var( "SELECT MAX(id) FROM {$hpos}" ) );
		}
		// phpcs:enable

		return $high;
	}

	/**
	 * Force-deletes the orders and subscriptions this test made, so their lines go with them. wcs_create_renewal_order()
	 * commits the test's transaction, and what is committed survives the rollback: without this the order lines of
	 * every such test pile up in the shared test database.
	 */
	private function purge_committed_orders(): void {
		global $wpdb;
		$types = "'shop_order','shop_subscription','shop_order_refund','shop_order_placehold'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test fixture cleanup.
		$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$types}) AND ID > %d", $this->order_floor ) ) );
		$hpos = $wpdb->prefix . 'wc_orders';
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$hpos} WHERE id > %d", $this->order_floor ) ) ) );
		}
		// phpcs:enable

		// Newest first: refunds and renewals before the parents they point at.
		rsort( $ids );

		foreach ( array_unique( $ids ) as $id ) {
			$order = wc_get_order( $id );

			if ( $order ) {
				$order->delete( true );
			}
		}

		foreach ( $this->licence_tables() as $name => $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test fixture cleanup, fixed names.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id > %d", $this->licence_floor[ $name ] ?? 0 ) );
		}

		// The test transaction runs with autocommit off: make the deletes stick (nothing else is pending after the rollback)
		// and release the table locks the reads above took, or a test that installs the schema in another process waits for them.
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture cleanup.
	}

	/**
	 * The pre_http_request recorder.
	 *
	 * @param mixed                $preempt Pre-empted response.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     URL.
	 * @return mixed
	 */
	public function record_http( $preempt, $args, $url ) {
		$this->http_calls[] = array(
			'url'  => $url,
			'args' => $args,
		);

		if ( null !== $this->http_responder ) {
			return call_user_func( $this->http_responder, $url, $args );
		}

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Every HTTP request made so far.
	 *
	 * @return array<int, array{url: string, args: array<string, mixed>}>
	 */
	protected function http_calls(): array {
		return $this->http_calls;
	}

	/**
	 * Sets what the recorder answers. The callable gets the URL and the arguments and
	 * returns an HTTP response array or a WP_Error.
	 *
	 * @param callable $responder Responder.
	 */
	protected function respond_with( callable $responder ): void {
		$this->http_responder = $responder;
	}

	/**
	 * Creates a FakeDriver and registers it through the beltoft_services_drivers filter for
	 * the current test (WP_UnitTestCase restores the hooks afterwards).
	 *
	 * @param string $id Driver id (and kind); 'fake' by default.
	 * @return FakeDriver
	 */
	protected function fake_driver( string $id = 'fake' ): FakeDriver {
		$fake = new FakeDriver( $id );

		add_filter(
			'beltoft_services_drivers',
			static function ( $drivers ) use ( $fake ) {
				$drivers[ $fake->id() ] = $fake;
				return $drivers;
			}
		);

		return $fake;
	}

	/**
	 * Creates a saved, licensed service product.
	 *
	 * $extra keys: slug, retention, trial_requires_payment ('yes'|'no'), connection, max
	 * (sites per license), variations (a list of plan overrides, each optionally with 'max';
	 * makes a variable product).
	 *
	 * @param string               $driver Driver id.
	 * @param array<string, mixed> $plan   Plan values by field key.
	 * @param array<string, mixed> $extra  Other settings.
	 * @return \WC_Product
	 */
	protected function service_product( string $driver = 'fake', array $plan = array(), array $extra = array() ): \WC_Product {
		$variations = isset( $extra['variations'] ) ? (array) $extra['variations'] : array();
		$product    = $variations ? new \WC_Product_Variable() : new \WC_Product_Simple();

		$product->set_name( 'Service ' . wp_generate_password( 6, false ) );
		$product->set_status( 'publish' );

		if ( $variations ) {
			$attribute = new \WC_Product_Attribute();
			$attribute->set_name( 'Tier' );
			$attribute->set_options( array_map( 'strval', array_keys( array_values( $variations ) ) ) );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$product->set_attributes( array( $attribute ) );
		} else {
			$product->set_regular_price( '10' );
		}

		$product->update_meta_data( \BeltoftLicenses\Software::META_LICENSED, 'yes' );
		$product->update_meta_data( \BeltoftLicenses\Software::META_SLUG, (string) ( $extra['slug'] ?? 'test-service' ) );
		$product->update_meta_data( Product::META_DRIVER, $driver );
		$product->update_meta_data( Product::META_CONNECTION, (string) ( $extra['connection'] ?? '' ) );
		$product->update_meta_data( Product::META_RETENTION, isset( $extra['retention'] ) ? (string) $extra['retention'] : '' );
		$product->update_meta_data( Product::META_TRIAL_PAID, (string) ( $extra['trial_requires_payment'] ?? 'yes' ) );

		if ( isset( $extra['max'] ) ) {
			$product->update_meta_data( \BeltoftLicenses\Product::META_MAX, (string) $extra['max'] );
		}

		foreach ( $plan as $key => $value ) {
			$product->update_meta_data( Product::META_PLAN . $key, is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value );
		}

		$product->save();

		if ( '' !== $driver ) {
			Product::remember_slug( (string) ( $extra['slug'] ?? 'test-service' ) );
		}

		foreach ( array_values( $variations ) as $index => $overrides ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( 'tier' => (string) $index ) );
			$variation->set_regular_price( '10' );
			$variation->set_status( 'publish' );

			foreach ( (array) $overrides as $key => $value ) {
				if ( 'max' === $key ) {
					$variation->update_meta_data( \BeltoftLicenses\Product::META_MAX, (string) $value );
				} else {
					$variation->update_meta_data( Product::META_PLAN . $key, is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value );
				}
			}

			$variation->save();
		}

		if ( $variations ) {
			\WC_Product_Variable::sync( $product->get_id() );
		}

		return wc_get_product( $product->get_id() );
	}

	/**
	 * Creates a license for a product. With $data['fire'] = false the creation listeners
	 * (beltoft_licenses_license_created) are detached while it is created; the license is the
	 * same normal license.
	 *
	 * @param \WC_Product          $product Product (simple or variable parent).
	 * @param array<string, mixed> $data    Columns for Licenses::create(), plus 'fire'.
	 * @return array<string, mixed>
	 */
	protected function service_license( \WC_Product $product, array $data = array() ): array {
		$fire = ! array_key_exists( 'fire', $data ) || $data['fire'];
		unset( $data['fire'] );

		$data = array_merge(
			array(
				'product_id'      => $product->get_id(),
				'product_slug'    => (string) $product->get_meta( \BeltoftLicenses\Software::META_SLUG ),
				'email'           => 'customer@example.com',
				'user_id'         => self::factory()->user->create(),
				'max_activations' => \BeltoftLicenses\Product::max_activations( $product ),
				'source'          => 'order',
			),
			$data
		);

		global $wp_filter;
		$saved = $wp_filter['beltoft_licenses_license_created'] ?? null;

		if ( ! $fire ) {
			unset( $wp_filter['beltoft_licenses_license_created'] );
		}

		$license = \BeltoftLicenses\Licenses::create( $data );

		if ( ! $fire && null !== $saved ) {
			$wp_filter['beltoft_licenses_license_created'] = $saved;
		}

		$this->assertIsArray( $license, 'The license was created.' );

		return $license;
	}

	/**
	 * Seeds a cluster's capacity cache: every node online, 64 GiB, nothing committed.
	 *
	 * @param string   $cluster Cluster id.
	 * @param string[] $nodes   Node names.
	 */
	protected function seed_capacity( string $cluster = 'lab', array $nodes = array( 'node-a' ) ): void {
		$rows = array();

		foreach ( $nodes as $node ) {
			$rows[] = array(
				'node'   => $node,
				'status' => 'online',
				'maxmem' => 68719476736,
				'mem'    => 0,
			);
		}

		set_transient( 'beltoft_services_proxmox_capacity_' . $cluster, $rows, HOUR_IN_SECONDS );
	}

	/**
	 * Merges settings over the saved ones.
	 *
	 * @param array<string, mixed> $values Settings.
	 */
	/**
	 * An IPv4 add-on holding the main address of a server or database (linked, not run): what makes a VM want a public IPv4
	 * under the one rule (Ipv4Meta::main_wanted). Tests that used the old database plan field `public_ip` use this.
	 *
	 * @param Resource $parent Server or database.
	 */
	protected function public_ip_addon( \BeltoftServices\Resource $parent ): \BeltoftServices\Resource {
		static $n = 0;
		++$n;
		$product = $this->service_product( \BeltoftServices\Proxmox\Ipv4\Ipv4Driver::ID, array(), array( 'slug' => 'ipv4-main-' . $n . '-' . wp_generate_password( 4, false ) ) );
		$license = $this->service_license( $product, array( 'fire' => false, 'user_id' => (int) ( $parent->license()['user_id'] ?? 0 ) ) );
		$addon   = \BeltoftServices\Resource::create( $license, \BeltoftServices\Drivers\Registry::get( \BeltoftServices\Proxmox\Ipv4\Ipv4Driver::ID ), Product::plan( $product->get_id() ), array( 'server_license' => (int) ( $parent->license()['id'] ?? 0 ), \BeltoftServices\Proxmox\Ipv4\Ipv4Meta::ROLE => 'main' ) );
		$this->assertInstanceOf( \BeltoftServices\Resource::class, $addon );

		return $addon;
	}

	/**
	 * Gives back every IPv4 add-on of a server or database (the add-on ended): the VM no longer wants a public IPv4.
	 *
	 * @param \BeltoftServices\Resource $parent Server or database.
	 */
	protected function public_ip_off( \BeltoftServices\Resource $parent ): void {
		foreach ( \BeltoftServices\Proxmox\Ipv4\Ipv4Meta::for_parent( $parent ) as $addon ) {
			$this->assertTrue( $addon->set( array( \BeltoftServices\Proxmox\Ipv4\Ipv4Meta::ENDED => true ) ) );
		}
	}

	protected function settings( array $values ): void {
		$current = get_option( Settings::OPTION, array() );
		update_option( Settings::OPTION, array_merge( is_array( $current ) ? $current : array(), $values ) );
	}

	/**
	 * Runs the pending Action Scheduler actions of group beltoft-services that are due,
	 * repeatedly, until none is due. Fails the test when an action ends as failed (Action
	 * Scheduler swallows exceptions) or when actions are still due after $max_rounds.
	 *
	 * @param int $max_rounds Rounds before giving up.
	 */
	protected function run_jobs( int $max_rounds = 100 ): void {
		for ( $round = 0; $round < $max_rounds; $round++ ) {
			$ids = as_get_scheduled_actions(
				array(
					'group'        => 'beltoft-services',
					'status'       => \ActionScheduler_Store::STATUS_PENDING,
					'date'         => time(),
					'date_compare' => '<=',
					'per_page'     => -1,
					'orderby'      => 'date',
					'order'        => 'ASC',
				),
				'ids'
			);

			if ( empty( $ids ) ) {
				return;
			}

			foreach ( $ids as $id ) {
				\ActionScheduler::runner()->process_action( $id, 'Tests' );

				if ( \ActionScheduler_Store::STATUS_FAILED === \ActionScheduler::store()->get_status( $id ) ) {
					$messages = array();
					foreach ( \ActionScheduler::logger()->get_logs( $id ) as $entry ) {
						$messages[] = $entry->get_message();
					}

					$this->fail( sprintf( 'Action %d (%s) failed: %s', $id, \ActionScheduler::store()->fetch_action( $id )->get_hook(), implode( ' | ', $messages ) ) );
				}
			}
		}

		$this->fail( sprintf( 'Jobs were still due after %d rounds.', $max_rounds ) );
	}

	/**
	 * A new mailbox the way a customer asks for it: the request checks and keeps the password (\BeltoftServices\Mail\Mailboxes::plan_create, reserve), the
	 * shared action is queued (\BeltoftServices\Jobs::start_action) and the jobs are run. Returns what the old synchronous call returned: the address and
	 * size, or an error. A refusal of the request keeps its code; a job that ended without success is a WP_Error `job` whose message is
	 * the outcome text (last_result).
	 *
	 * @param \BeltoftServices\Resource $r     Resource.
	 * @param mixed    $local Local part.
	 * @param string   $name  Display name.
	 * @param int      $size  Size in MB.
	 * @return array{email:string,quota_mb:int}|\WP_Error
	 */
	protected function create_box( \BeltoftServices\Resource $r, $local, string $name = '', int $size = 0 ) {
		$r    = \BeltoftServices\Resource::find( $r->id() ) ?? $r;
		$plan = \BeltoftServices\Mail\Mailboxes::plan_create( $r, $local, $name, $size );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		\BeltoftServices\Resource::find( $r->id() )->set( array( \BeltoftServices\Jobs::RESULT => null ) );
		$queued = \BeltoftServices\Jobs::start_action( $r, \BeltoftServices\Mail\Mailboxes::CREATE, 'Creating the mailbox', $plan, static fn() => \BeltoftServices\Mail\Mailboxes::reserve( $r, $plan['email'] ) );

		if ( is_wp_error( $queued ) ) {
			return $queued;
		}

		$this->run_jobs();

		return $this->outcome( $r, array( 'email' => $plan['email'], 'quota_mb' => $plan['quota'] ) );
	}

	/**
	 * A new password the way a customer asks for it (see create_box).
	 *
	 * @param \BeltoftServices\Resource $r     Resource.
	 * @param mixed    $email Address.
	 * @return true|\WP_Error
	 */
	protected function reset_box( \BeltoftServices\Resource $r, $email ) {
		$r     = \BeltoftServices\Resource::find( $r->id() ) ?? $r;
		$email = \BeltoftServices\Mail\Mailboxes::plan_password( $r, $email );

		if ( is_wp_error( $email ) ) {
			return $email;
		}

		\BeltoftServices\Resource::find( $r->id() )->set( array( \BeltoftServices\Jobs::RESULT => null ) );
		$queued = \BeltoftServices\Jobs::start_action( $r, \BeltoftServices\Mail\Mailboxes::PASSWORD, 'Setting a new password', array( 'email' => $email ), static fn() => \BeltoftServices\Mail\Mailboxes::reserve( $r, $email ) );

		if ( is_wp_error( $queued ) ) {
			return $queued;
		}

		$this->run_jobs();

		return $this->outcome( $r, true );
	}

	/**
	 * The outcome of the last action of a resource: the given value when it was done, else an error `job` with the outcome text.
	 *
	 * @param \BeltoftServices\Resource $r  Resource.
	 * @param mixed    $ok What to return when it was done.
	 * @return mixed|\WP_Error
	 */
	protected function outcome( \BeltoftServices\Resource $r, $ok = true ) {
		$last = \BeltoftServices\Resource::find( $r->id() )->get( \BeltoftServices\Jobs::RESULT );

		return is_array( $last ) && ! empty( $last['ok'] ) ? $ok : new \WP_Error( 'job', is_array( $last ) ? (string) $last['text'] : 'no outcome' );
	}

	/**
	 * Replaces the private network pool with this many free /28 networks (10.77.n.0/28, VLAN 3000+n).
	 *
	 * @param int $count Free networks.
	 */
	protected function seed_private_nets( int $count = 3 ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', \BeltoftServices\Proxmox\Vm\Schema::tables()['private_ips'] ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test fixture.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', \BeltoftServices\Proxmox\Vm\Schema::tables()['private_nets'] ) );

		for ( $i = 1; $i <= $count; $i++ ) {
			\BeltoftServices\Proxmox\Network\PrivateNets::add( 3000 + $i, '10.77.' . $i . '.0/28' );
		}
	}

	/**
	 * Sends the emailed step-up code of a purpose to a customer (the mail is captured, never sent) and returns the code.
	 *
	 * @param int    $user_id Customer.
	 * @param string $purpose Purpose.
	 */
	protected function emailed_step_code( int $user_id, string $purpose ): string {
		$mails   = array();
		$capture = static function ( $pre, $atts ) use ( &$mails ) {
			$mails[] = $atts;

			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		$sent = \BeltoftServices\StepUp::send( $user_id, $purpose );
		remove_filter( 'pre_wp_mail', $capture, 10 );

		$this->assertTrue( $sent );
		$this->assertSame( 1, preg_match( '/\b(\d{6})\b/', wp_strip_all_tags( (string) end( $mails )['message'] ), $m ), 'The mail has a six digit code.' );

		return $m[1];
	}
}

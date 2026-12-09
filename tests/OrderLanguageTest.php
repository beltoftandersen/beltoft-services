<?php
/**
 * OrderLanguage: the locale and the site's language runner, for the whole of an email.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests;

use BeltoftServices\Drivers\Registry;
use BeltoftServices\Emails\Emails;
use BeltoftServices\OrderLanguage;
use BeltoftServices\Resource;

/**
 * An email to a Danish customer builds its links inside the runner of the site's language plugin.
 */
final class OrderLanguageTest extends TestCase {

	/**
	 * Languages the runner was called with.
	 *
	 * @var string[]
	 */
	private $called = array();

	/**
	 * Language in force inside the runner ('' outside).
	 *
	 * @var string
	 */
	private $active = '';

	/**
	 * Mails caught.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	/**
	 * Whether the header of an email was rendered inside the runner.
	 *
	 * @var bool
	 */
	private $header_inside = false;

	/**
	 * Previous locale switcher.
	 *
	 * @var mixed
	 */
	private $switcher;

	public function set_up(): void {
		parent::set_up();

		$this->called        = array();
		$this->active        = '';
		$this->mails         = array();
		$this->header_inside = false;
		$this->settings( array( 'usage_order_language_meta' => '_bs_test_lang' ) );
		add_filter( 'get_available_languages', static fn( $l ) => array_merge( (array) $l, array( 'da_DK' ) ) );
		add_filter(
			'pre_wp_mail',
			function ( $pre, $atts ) {
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
		// The site's language plugin translates account links by the request's language: here a mark on every endpoint link.
		add_filter( 'woocommerce_get_endpoint_url', fn( $url ) => '' !== $this->active ? add_query_arg( 'reqlang', $this->active, $url ) : $url );
		// Subject and heading are asked while the mail is built, after the values: they must be inside the runner too.
		add_filter( 'woocommerce_email_subject_beltoft_services_deletion_warning', function ( $text ) { $this->header_inside = '' !== $this->active; return $text; } );

		$this->switcher                = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
	}

	public function tear_down(): void {
		$GLOBALS['wp_locale_switcher'] = $this->switcher;
		parent::tear_down();
	}

	/** Puts a runner on the filter. */
	private function runner(): void {
		add_filter(
			'beltoft_services_language_runner',
			fn() => function ( string $language, callable $fn ) {
				$this->called[] = $language;
				$before         = $this->active;
				$this->active   = $language;

				try {
					return $fn();
				} finally {
					$this->active = $before;
				}
			}
		);
	}

	/**
	 * A ready service on an order of the language.
	 *
	 * @param string $lang Language of the order ('' : none recorded).
	 */
	private function service( string $lang, int $user = 0 ): Resource {
		$this->fake_driver();
		$order = wc_create_order();
		$order->set_customer_id( $user );

		if ( '' !== $lang ) {
			$order->update_meta_data( '_bs_test_lang', $lang );
		}

		$order->save();
		$license = $this->service_license( $this->service_product( 'fake' ), array( 'fire' => false, 'order_id' => $order->get_id(), 'user_id' => $user, 'email' => 'christian.beltoft@gmail.com' ) );

		return Resource::find( Resource::create( $license, Registry::get( 'fake' ), array(), array( 'state' => 'ready' ) )->id() );
	}

	/** A customer with an order of the language ('' : a bare order). */
	private function customer( string $lang, string $locale = '' ): int {
		$user = self::factory()->user->create( array( 'role' => 'customer', 'user_email' => 'christian.beltoft+ol' . wp_generate_password( 6, false ) . '@gmail.com' ) );
		$o    = wc_create_order( array( 'customer_id' => $user ) );

		if ( '' !== $lang ) {
			$o->update_meta_data( '_bs_test_lang', $lang );
		}

		$o->save();

		if ( '' !== $locale ) {
			update_user_meta( $user, 'locale', $locale );
		}

		return $user;
	}

	private function send( Resource $r ): string {
		$this->assertTrue( Emails::get( 'beltoft_services_deletion_warning' )->trigger( $r, array( 'deletes_at' => time() + DAY_IN_SECONDS ) ) );
		$this->assertCount( 1, $this->mails );

		return (string) $this->mails[0]['message'];
	}

	public function test_a_danish_order_builds_the_whole_email_inside_the_runner(): void {
		$this->runner();
		$message = $this->send( $this->service( 'da' ) );

		$this->assertSame( array( 'da' ), $this->called );
		$this->assertStringContainsString( 'reqlang=da', $message );
		$this->assertTrue( $this->header_inside, 'The subject is built inside the runner.' );
		$this->assertSame( '', $this->active );
		$this->assertSame( 'en_US', determine_locale() );
	}

	public function test_an_english_order_runs_through_the_runner_as_en_so_a_danish_page_does_not_leak_into_it(): void {
		$this->runner();
		$message = $this->send( $this->service( 'en' ) );

		$this->assertSame( array( 'en' ), $this->called );
		$this->assertStringContainsString( 'reqlang=en', $message );
		$this->assertStringNotContainsString( 'reqlang=da', $message );
	}

	public function test_without_a_runner_the_email_is_as_before(): void {
		$message = $this->send( $this->service( 'da' ) );

		$this->assertSame( array(), $this->called );
		$this->assertStringNotContainsString( 'reqlang', $message );
	}

	public function test_an_order_with_no_language_recorded_does_not_use_the_runner(): void {
		$this->runner();
		$message = $this->send( $this->service( '' ) );

		$this->assertSame( array(), $this->called );
		$this->assertStringNotContainsString( 'reqlang', $message );
	}

	public function test_a_throwing_callback_leaves_neither_runner_nor_locale_in_force(): void {
		$this->runner();
		$order = wc_create_order();
		$order->update_meta_data( '_bs_test_lang', 'da' );
		$order->save();
		$inside = '';

		try {
			OrderLanguage::run_for_mail(
				$order,
				function () use ( &$inside ): void {
					$inside = determine_locale() . '/' . $this->active;
					throw new \RuntimeException( 'boom' );
				}
			);
			$this->fail( 'The exception must come out.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}

		$this->assertSame( 'da_DK/da', $inside );
		$this->assertSame( '', $this->active );
		$this->assertSame( 'en_US', determine_locale() );
	}

	public function test_run_for_order_lines_does_not_call_the_runner(): void {
		$this->runner();
		$order = wc_create_order();
		$order->update_meta_data( '_bs_test_lang', 'da' );
		$order->save();
		$inside = '';

		OrderLanguage::run(
			$order,
			function () use ( &$inside ): void {
				$inside = determine_locale() . '/' . $this->active;
			}
		);

		$this->assertSame( 'da_DK/', $inside, 'Locale only: money paths must not be put in a request language.' );
		$this->assertSame( array(), $this->called );
	}

	public function test_a_licence_order_with_no_language_takes_the_language_of_the_customers_recent_order(): void {
		$this->runner();
		$message = $this->send( $this->service( '', $this->customer( 'da' ) ) );

		$this->assertSame( array( 'da' ), $this->called );
		$this->assertStringContainsString( 'reqlang=da', $message );
	}

	public function test_the_customers_stored_locale_is_the_next_source_and_the_site_filter_the_one_before_it(): void {
		$this->runner();
		$this->send( $this->service( '', $this->customer( '', 'da_DK' ) ) );
		$this->assertSame( array( 'da' ), $this->called );

		$this->called = array();
		$this->mails  = array();
		OrderLanguage::forget();
		add_filter( 'beltoft_services_customer_language', fn() => 'da' );
		$this->send( $this->service( '', $this->customer( '' ) ) );
		$this->assertSame( array( 'da' ), $this->called );
	}

	public function test_a_customer_with_no_source_gets_the_sites_language_whoever_triggers_the_mail(): void {
		$this->runner();
		$message = $this->send( $this->service( '', $this->customer( '' ) ) );

		$this->assertSame( array( 'en' ), $this->called );
		$this->assertStringContainsString( 'reqlang=en', $message );
		$this->assertSame( '', OrderLanguage::customer_locale( 0 ) );
	}

	public function test_an_administrator_in_a_danish_screen_does_not_make_a_customers_mail_danish(): void {
		$this->runner();
		$customer = $this->customer( '' );
		$admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		switch_to_locale( 'da_DK' );
		$inside = '';

		try {
			OrderLanguage::run_for_mail( null, function () use ( &$inside ): void { $inside = determine_locale() . '/' . $this->active; }, $customer );
		} finally {
			restore_previous_locale();
		}

		$this->assertSame( 'en_US/en', $inside );
		$this->assertSame( 'en_US', determine_locale() );

		// The customer asking for their own code in their Danish page keeps that language.
		wp_set_current_user( $customer );
		switch_to_locale( 'da_DK' );

		try {
			OrderLanguage::run_for_mail( null, function () use ( &$inside ): void { $inside = determine_locale(); }, $customer );
		} finally {
			restore_previous_locale();
		}

		$this->assertSame( 'da_DK', $inside );
	}

	public function test_a_reused_email_object_does_not_carry_the_first_mails_language(): void {
		$this->runner();
		add_filter( 'gettext', static fn( $t, $o, $d ) => 'beltoft-services' === $d && 'da_DK' === determine_locale() ? 'DA:' . $t : $t, 10, 3 );
		$email = Emails::get( 'beltoft_services_deletion_warning' );
		$da    = $this->service( 'da' );
		$en    = $this->service( 'en' );

		// The same email object is reused: its first translated subject must not stick to it.
		foreach ( array( $da, $en, $da, $en ) as $i => $r ) {
			$this->mails = array();
			$this->assertTrue( $email->trigger( $r, array( 'deletes_at' => time() + DAY_IN_SECONDS ) ) );
			$expect_da = 0 === $i % 2;
			$this->assertSame( $expect_da, 0 === strpos( (string) $this->mails[0]['subject'], 'DA:' ), 'mail ' . $i . ': ' . $this->mails[0]['subject'] );
			$this->assertSame( 'en_US', determine_locale() );
		}
	}

	public function test_the_confirmation_code_subject_follows_each_customer_when_one_process_sends_several(): void {
		$this->runner();
		add_filter( 'gettext', static fn( $t, $o, $d ) => 'beltoft-services' === $d && 'da_DK' === determine_locale() ? 'DA:' . $t : $t, 10, 3 );
		$call = new \ReflectionMethod( \BeltoftServices\StepUp::class, 'mail' );
		$call->setAccessible( true );

		foreach ( array( 'da', 'en', 'da', 'en' ) as $i => $lang ) {
			$this->mails = array();
			$call->invoke( null, get_userdata( $this->customer( $lang ) ), 'password', '123456' );
			$this->assertSame( 'da' === $lang, 0 === strpos( (string) $this->mails[0]['subject'], 'DA:' ), 'mail ' . $i );
		}
	}

	public function test_the_plugin_locale_filter_woocommerce_leaves_behind_does_not_outlive_the_mail(): void {
		OrderLanguage::run_for_mail( null, static function (): void { add_filter( 'plugin_locale', 'get_locale' ); } );
		$this->assertFalse( has_filter( 'plugin_locale', 'get_locale' ) );

		add_filter( 'plugin_locale', 'get_locale' );
		OrderLanguage::run_for_mail( null, static function (): void { add_filter( 'plugin_locale', 'get_locale' ); } );
		$this->assertNotFalse( has_filter( 'plugin_locale', 'get_locale' ), 'A filter that was there before the mail stays.' );
		remove_filter( 'plugin_locale', 'get_locale' );
	}

	public function test_a_deleted_order_and_an_order_in_a_language_not_installed_fall_back_without_error(): void {
		$this->runner();
		$order = wc_create_order();
		$order->update_meta_data( '_bs_test_lang', 'xx' );
		$order->save();
		OrderLanguage::run_for_mail( $order, static function (): void {}, 0 );
		OrderLanguage::run_for_mail( false, static function (): void {}, 0 );
		$this->assertSame( array(), $this->called );
	}

	public function test_the_confirmation_code_mail_runs_in_the_customers_language(): void {
		$this->runner();
		$user = $this->customer( 'da' );
		$call = new \ReflectionMethod( \BeltoftServices\StepUp::class, 'mail' );
		$call->setAccessible( true );

		$this->assertTrue( $call->invoke( null, get_userdata( $user ), 'password', '123456' ) );
		$this->assertSame( array( 'da' ), $this->called );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_connected_app_notice_without_a_service_runs_in_the_customers_language(): void {
		$this->runner();
		\BeltoftServices\Mcp\Told::send( $this->customer( '', 'da_DK' ), null, 'app_action', 'did something' );

		$this->assertSame( array( 'da' ), $this->called );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_usage_invoice_subject_is_built_in_the_order_language(): void {
		$this->runner();
		$order = wc_create_order();
		$order->update_meta_data( \BeltoftServices\Usage\Renewal::META_LINES, '[]' );
		$order->update_meta_data( '_bs_test_lang', 'da' );
		$order->save();

		\BeltoftServices\Usage\Emails::customer_subject( 'x', $order );

		$this->assertSame( array( 'da' ), $this->called );
	}
}

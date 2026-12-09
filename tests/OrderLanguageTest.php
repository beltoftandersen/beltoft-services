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
		add_action( 'woocommerce_email_header', function (): void { $this->header_inside = $this->header_inside || '' !== $this->active; } );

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
	private function service( string $lang ): Resource {
		$this->fake_driver();
		$order = wc_create_order();

		if ( '' !== $lang ) {
			$order->update_meta_data( '_bs_test_lang', $lang );
		}

		$order->save();
		$license = $this->service_license( $this->service_product( 'fake' ), array( 'fire' => false, 'order_id' => $order->get_id(), 'email' => 'christian.beltoft@gmail.com' ) );

		return Resource::find( Resource::create( $license, Registry::get( 'fake' ), array(), array( 'state' => 'ready' ) )->id() );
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
		$this->assertTrue( $this->header_inside, 'The template is rendered inside the runner.' );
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
			OrderLanguage::run(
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
}

<?php
/**
 * JobActions: the driver of a customer action runs in the language of the customer's order.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests;

use BeltoftServices\Drivers\Registry;
use BeltoftServices\Drivers\StepResult;
use BeltoftServices\Jobs;
use BeltoftServices\Resource;
use BeltoftServices\Tests\Support\FakeDriver;

/**
 * The sentence a driver builds inside a job is built in the customer's language.
 */
final class JobActionsLanguageTest extends TestCase {

	/**
	 * Locale seen inside the driver call.
	 *
	 * @var string
	 */
	private $seen = '';

	/**
	 * A ready service on a licence whose order has the given language ('' : no order).
	 *
	 * @param string $lang  Language of the order.
	 * @param bool   $throw Whether the driver throws.
	 */
	private function service( string $lang, bool $throw = false ): Resource {
		$this->settings( array( 'usage_order_language_meta' => '_bs_test_lang' ) );
		add_filter( 'get_available_languages', static fn( $l ) => array_merge( (array) $l, array( 'da_DK' ) ) );
		add_filter(
			'gettext',
			static fn( $text ) => 'Your server was reinstalled.' === $text && 'da_DK' === determine_locale() ? 'DA reinstalled' : $text
		);

		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();

		$test   = $this;
		$driver = new class( 'fake', $test, $throw ) extends FakeDriver {
			/** @var JobActionsLanguageTest */
			private $test;
			/** @var bool */
			private $throw;

			public function __construct( string $id, $test, bool $throw ) {
				parent::__construct( $id );
				$this->test  = $test;
				$this->throw = $throw;
			}

			public function act( Resource $r, string $action, array $args ): StepResult {
				$this->test->note( determine_locale() );

				if ( $this->throw ) {
					throw new \RuntimeException( 'boom' );
				}

				return StepResult::done( array( Jobs::TEXT => __( 'Your server was reinstalled.', 'beltoft-services' ) ), 'Reinstalled' );
			}
		};
		$driver->customer_actions = array( 'tidy' => 'Tidy up' );
		add_filter(
			'beltoft_services_drivers',
			static function ( $drivers ) use ( $driver ) {
				$drivers['fake'] = $driver;
				return $drivers;
			},
			20
		);

		$data = array( 'fire' => false );

		if ( '' !== $lang ) {
			$order = wc_create_order();
			$order->update_meta_data( '_bs_test_lang', $lang );
			$order->save();
			$data['order_id'] = $order->get_id();
		}

		$license = $this->service_license( $this->service_product( 'fake', array(), array( 'max' => 3 ) ), $data );

		return Resource::create( $license, Registry::get( 'fake' ), array(), array( 'state' => 'ready', 'desired' => 'ready' ) );
	}

	/**
	 * Called by the test driver.
	 *
	 * @param string $locale Locale inside the call.
	 */
	public function note( string $locale ): void {
		$this->seen = $locale;
	}

	public function test_the_sentence_is_built_in_the_language_of_the_order_and_the_locale_is_put_back(): void {
		$before = determine_locale();
		$r      = $this->service( 'da' );

		Jobs::act( $r->id(), 'tidy', array() );

		$this->assertSame( 'da_DK', $this->seen );
		$this->assertSame( 'DA reinstalled', Resource::find( $r->id() )->get( Jobs::RESULT )['text'] );
		$this->assertSame( $before, determine_locale() );
	}

	public function test_without_a_stored_language_nothing_is_switched(): void {
		$before = determine_locale();
		$r      = $this->service( '' );

		Jobs::act( $r->id(), 'tidy', array() );

		$this->assertSame( $before, $this->seen );
		$this->assertSame( 'Your server was reinstalled.', Resource::find( $r->id() )->get( Jobs::RESULT )['text'] );
	}

	public function test_the_locale_is_put_back_when_the_driver_throws(): void {
		$before = determine_locale();
		$r      = $this->service( 'da', true );

		Jobs::act( $r->id(), 'tidy', array() );

		$this->assertSame( 'da_DK', $this->seen );
		$this->assertSame( $before, determine_locale() );
	}
}

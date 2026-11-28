<?php
/** The per-customer cache of the v2 dashboard. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Cache;

class CacheTest extends \WP_UnitTestCase {
	public function set_up(): void {
		parent::set_up();
		wp_cache_flush();
	}

	private function counter(): \stdClass {
		$c        = new \stdClass();
		$c->calls = 0;

		return $c;
	}

	public function test_a_second_read_is_served_from_the_cache(): void {
		$c     = $this->counter();
		$build = static function () use ( $c ) {
			++$c->calls;

			return array( 'n' => $c->calls );
		};

		$first  = Cache::remember( 7, 'overview', '', 'en', $build );
		$second = Cache::remember( 7, 'overview', '', 'en', $build );

		$this->assertSame( 1, $c->calls );
		$this->assertSame( $first, $second );
	}

	public function test_a_bump_makes_the_next_read_rebuild_for_that_customer_only(): void {
		$c     = $this->counter();
		$build = static function () use ( $c ) {
			++$c->calls;

			return array( 'n' => $c->calls );
		};

		Cache::remember( 7, 'overview', '', 'en', $build );
		Cache::remember( 8, 'overview', '', 'en', $build );
		$this->assertSame( 2, $c->calls );

		Cache::bump( 7 );
		Cache::remember( 8, 'overview', '', 'en', $build );
		$this->assertSame( 2, $c->calls, 'Another customer keeps the cache.' );

		Cache::remember( 7, 'overview', '', 'en', $build );
		$this->assertSame( 3, $c->calls );
	}

	public function test_two_customers_never_share_a_value(): void {
		Cache::remember( 7, 'overview', '', 'en', static fn() => array( 'who' => 'seven' ) );
		$other = Cache::remember( 8, 'overview', '', 'en', static fn() => array( 'who' => 'eight' ) );

		$this->assertSame( 'eight', $other['who'] );
		$this->assertStringContainsString( ':u7:', Cache::key( 7, 'overview', '', 'en' ) );
		$this->assertNotSame( Cache::key( 7, 'overview', '', 'en' ), Cache::key( 8, 'overview', '', 'en' ) );
	}

	public function test_a_value_stored_for_another_customer_under_a_forged_key_is_refused(): void {
		Cache::remember( 7, 'overview', '', 'en', static fn() => array( 'who' => 'seven' ) );
		$key = Cache::key( 7, 'overview', '', 'en' );
		$raw = wp_cache_get( $key, Cache::GROUP );
		$this->assertIsArray( $raw );

		// A copy of customer 7's entry sitting under customer 8's key must not be returned to customer 8.
		wp_cache_set( Cache::key( 8, 'overview', '', 'en' ), $raw, Cache::GROUP, 60 );
		$mine = Cache::remember( 8, 'overview', '', 'en', static fn() => array( 'who' => 'eight' ) );

		$this->assertSame( 'eight', $mine['who'] );
	}

	public function test_language_view_and_argument_are_part_of_the_key(): void {
		$keys = array(
			Cache::key( 7, 'overview', '', 'en' ),
			Cache::key( 7, 'overview', '', 'da' ),
			Cache::key( 7, 'server', 'web-01', 'en' ),
			Cache::key( 7, 'server', 'web-02', 'en' ),
		);

		$this->assertCount( 4, array_unique( $keys ) );
	}

	public function test_the_global_version_drops_everyones_entries(): void {
		$c     = $this->counter();
		$build = static function () use ( $c ) {
			++$c->calls;

			return array( 'n' => $c->calls );
		};

		Cache::remember( 7, 'overview', '', 'en', $build );
		Cache::bump_global();
		Cache::remember( 7, 'overview', '', 'en', $build );

		$this->assertSame( 2, $c->calls );
	}

	public function test_the_ttl_has_a_filter_and_never_goes_below_ten_seconds(): void {
		$this->assertSame( 600, Cache::ttl() );
		add_filter( 'beltoft_services_v2_cache_ttl', static fn() => 1 );
		$this->assertSame( 10, Cache::ttl() );
		remove_all_filters( 'beltoft_services_v2_cache_ttl' );
	}

	public function test_a_failed_build_is_not_stored(): void {
		$c = $this->counter();
		Cache::remember( 7, 'overview', '', 'en', static function () use ( $c ) {
			++$c->calls;

			return null;
		} );
		Cache::remember( 7, 'overview', '', 'en', static function () use ( $c ) {
			++$c->calls;

			return array( 'ok' => true );
		} );

		$this->assertSame( 2, $c->calls );
	}
}

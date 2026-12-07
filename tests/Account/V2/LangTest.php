<?php
/**
 * The language a view of the dashboard is built in.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Tests\TestCase;

/**
 * Lang::with().
 */
final class LangTest extends TestCase {

	public function test_the_callback_runs_inside_the_language_runner_of_the_site(): void {
		$seen   = array();
		$runner = static function () use ( &$seen ) {
			return static function ( string $language, callable $fn ) use ( &$seen ) {
				$seen[] = $language;

				return $fn();
			};
		};

		add_filter( 'beltoft_services_language_runner', $runner );
		$out = Lang::with( 'da', static fn() => 'built|' . get_option( 'date_format' ) );
		remove_filter( 'beltoft_services_language_runner', $runner );

		$this->assertSame( array( 'da' ), $seen, 'The runner gets the code of the answer language.' );
		$this->assertSame( 'built|j. F Y', $out, 'The callback ran with the date format of the language, and its result is given back.' );
		$this->assertNotSame( 'j. F Y', get_option( 'date_format' ), 'The date format is put back.' );
	}

	public function test_with_no_runner_the_callback_runs_as_it_is(): void {
		$this->assertSame( 'x', Lang::with( 'en', static fn() => 'x' ) );
		$this->assertSame( 'en', Lang::code( 'zz' ), 'A code that is not on the list is English.' );
	}
}

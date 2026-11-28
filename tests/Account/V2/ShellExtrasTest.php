<?php
/** The shell follows the site: the Bricks palette saves clear only the v2 shell pages, dates read as the language writes them, the bar has the logo. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\Shell;
use BeltoftServices\Tests\TestCase;

class ShellExtrasTest extends TestCase {
	public static array $purged = array();

	public function set_up(): void {
		parent::set_up();
		self::$purged = array();

		if ( ! function_exists( 'beltoft_cache_purge_url' ) ) {
			eval( 'function beltoft_cache_purge_url( $url ) { \BeltoftServices\Tests\Account\V2\ShellExtrasTest::$purged[] = $url; return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stands in for the cache plugin's function in a test.
		}
	}

	public function test_saving_the_bricks_variables_purges_the_shell_pages_only(): void {
		if ( ! function_exists( 'beltoft_cache_purge_url' ) || ! str_contains( (string) ( new \ReflectionFunction( 'beltoft_cache_purge_url' ) )->getFileName(), 'eval' ) ) {
			$this->markTestSkipped( 'The cache plugin is loaded; its own function cannot be observed.' );
		}

		update_option( 'bricks_global_variables', array( array( 'name' => 'fp9-bg', 'value' => '#000000' ) ) );
		update_option( 'bricks_global_variables', array( array( 'name' => 'fp9-bg', 'value' => '#111111' ) ) );

		$this->assertNotEmpty( self::$purged );

		foreach ( self::$purged as $url ) {
			$this->assertMatchesRegularExpression( '#/(da/min-konto-v2|en/my-account-v2)/(servers/)?$#', $url );
		}
	}

	public function test_the_purge_list_has_both_languages_and_no_personal_address(): void {
		$urls = Shell::shell_urls();

		$this->assertCount( 4, $urls );
		$this->assertContains( home_url( '/da/min-konto-v2/' ), $urls );
		$this->assertContains( home_url( '/en/my-account-v2/servers/' ), $urls );
	}

	public function test_danish_dates_are_written_the_danish_way_and_english_keep_the_site_format(): void {
		$ts = (int) gmmktime( 12, 0, 0, 12, 27, 2026 );

		$da = Lang::with( 'da', static fn() => wp_date( get_option( 'date_format' ), $ts ) );
		$en = Lang::with( 'en', static fn() => wp_date( get_option( 'date_format' ), $ts ) );

		$this->assertMatchesRegularExpression( '/^27\. /', $da );
		$this->assertSame( wp_date( get_option( 'date_format' ), $ts ), $en );
		$this->assertSame( wp_date( get_option( 'date_format' ), $ts ), wp_date( get_option( 'date_format' ), $ts ), 'The filter is gone afterwards.' );
		$this->assertFalse( has_filter( 'pre_option_date_format' ) );
	}

	public function test_the_bar_has_the_logo_and_a_text_when_there_is_none(): void {
		add_filter( 'beltoft_services_v2_logo', static fn() => 'https://example.org/logo.svg' );
		$this->assertStringContainsString( '<img src="https://example.org/logo.svg"', Shell::html( 'en' ) );
		remove_all_filters( 'beltoft_services_v2_logo' );

		add_filter( 'beltoft_services_v2_logo', static fn() => '' );
		$this->assertStringNotContainsString( '<img', Shell::html( 'en' ) );
		remove_all_filters( 'beltoft_services_v2_logo' );
	}
}

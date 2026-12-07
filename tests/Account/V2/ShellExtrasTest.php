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
			$this->assertMatchesRegularExpression( '#/(da/min-konto-v2|en/my-account-v2)/([a-z0-9-]+/)?$#', $url );
		}
	}

	public function test_the_purge_list_has_both_languages_and_no_personal_address(): void {
		$urls = Shell::shell_urls();

		$this->assertCount( 2 * ( 1 + count( Shell::long_cached() ) ), $urls );
		$this->assertContains( home_url( '/da/min-konto-v2/' ), $urls );
		$this->assertContains( home_url( '/en/my-account-v2/servers/' ), $urls );
		$this->assertContains( home_url( '/da/min-konto-v2/databases/' ), $urls );
		$this->assertContains( home_url( '/en/my-account-v2/domains/' ), $urls );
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

	public function test_the_owners_design_values_come_from_bricks_variables_and_only_safe_ones(): void {
		update_option(
			'bricks_global_variables',
			array(
				array( 'id' => 'a1', 'name' => 'v2-text-size-body', 'value' => '17px' ),
				array( 'id' => 'a2', 'name' => 'v2-menu-width', 'value' => '240px' ),
				array( 'id' => 'a3', 'name' => 'v2-dot-size', 'value' => '10px' ),
				array( 'id' => 'a4', 'name' => 'v2-font-text', 'value' => '"DM Sans", Inter, sans-serif' ),
				array( 'id' => 'c1', 'name' => 'v2-button-second-border', 'value' => '#8a84c7' ),
				array( 'id' => 'p1', 'name' => 'fp9-cyan', 'value' => '#C9BEFF' ),
				array( 'id' => 'c2', 'name' => 'v2-button-main-bg', 'value' => 'var(--fp9-cyan)' ),
				array( 'id' => 'c6', 'name' => 'v2-button-main-bg-hover', 'value' => 'var(--fp9-not-in-bricks)' ),
				array( 'id' => 'c3', 'name' => 'v2-button-main-text', 'value' => 'red' ),
				array( 'id' => 'c4', 'name' => 'v2-button-danger', 'value' => 'var(--other);} body{display:none' ),
				array( 'id' => 'c5', 'name' => 'v2-button-second-text', 'value' => 'url(//evil)' ),
				array( 'id' => 'b1', 'name' => 'v2-text-size-title', 'value' => '20px;} body{display:none' ),
				array( 'id' => 'b2', 'name' => 'v2-font-heading', 'value' => 'x; background:url(//evil)' ),
				array( 'id' => 'b3', 'name' => 'v2-edge', 'value' => '10px' ),
				array( 'id' => 'b4', 'name' => 'v2-unknown', 'value' => '10px' ),
				array( 'id' => 'b5', 'name' => 'v2-content-width', 'value' => 'calc(100% - 1px)' ),
			)
		);

		$css = \BeltoftServices\Account\V2\Shell::design();

		$this->assertSame( ':root{--v2-text-size-body:17px;--v2-menu-width:240px;--v2-dot-size:10px;--v2-font-text:"DM Sans", Inter, sans-serif;--v2-button-second-border:#8a84c7;--v2-button-main-bg:var(--fp9-cyan);}', $css );

		$html = \BeltoftServices\Account\V2\Shell::html( 'en' );
		$this->assertStringContainsString( '<style id="bs-v2-design">' . $css . '</style>', $html );
		$this->assertGreaterThan( strpos( $html, 'tokens.css' ), strpos( $html, 'bs-v2-design' ), 'After the sheets, so the value wins over tokens.css.' );

		delete_option( 'bricks_global_variables' );
		$this->assertSame( '', \BeltoftServices\Account\V2\Shell::design() );
		$this->assertStringNotContainsString( 'bs-v2-design', \BeltoftServices\Account\V2\Shell::html( 'en' ) );
	}

	public function test_every_design_value_the_owner_may_set_is_a_token_of_the_sheet(): void {
		$sheet = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/tokens.css' );

		foreach ( array_merge( \BeltoftServices\Account\V2\Shell::DESIGN_SIZES, \BeltoftServices\Account\V2\Shell::DESIGN_FONTS, \BeltoftServices\Account\V2\Shell::DESIGN_COLOURS ) as $token ) {
			$this->assertStringContainsString( "\t--v2-$token: ", $sheet, $token );
		}
	}
}

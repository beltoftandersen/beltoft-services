<?php
/** A feature in another plugin gives the dashboard a script of its own plugin: only a plain file inside the plugins folder, its version in the build id. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Shell;
use BeltoftServices\Tests\TestCase;

class ScriptSourcesTest extends TestCase {
	private string $dir = '';

	public function set_up(): void {
		parent::set_up();
		$this->dir = WP_PLUGIN_DIR . '/zz-v2-seam-test';
		wp_mkdir_p( $this->dir );
		file_put_contents( $this->dir . '/a.js', '// a' );
		file_put_contents( $this->dir . '/b.txt', 'b' );
	}

	public function tear_down(): void {
		remove_all_filters( 'beltoft_services_v2_script_files' );
		@unlink( $this->dir . '/a.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A test clean-up.
		@unlink( $this->dir . '/b.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A test clean-up.
		@rmdir( $this->dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A test clean-up.
		parent::tear_down();
	}

	public function test_a_file_of_another_plugin_is_loaded_after_the_plugins_own_with_its_own_version(): void {
		$own = count( Shell::view_script_sources() );

		add_filter( 'beltoft_services_v2_script_files', fn( $f ) => array_merge( (array) $f, array( array( 'file' => $this->dir . '/a.js', 'url' => 'https://example.org/wp-content/plugins/zz-v2-seam-test/a.js' ) ) ) );

		$sources = Shell::view_script_sources();

		$this->assertCount( $own + 1, $sources );
		$this->assertSame( 'https://example.org/wp-content/plugins/zz-v2-seam-test/a.js', $sources[ $own ]['url'] );
		$this->assertSame( filemtime( $this->dir . '/a.js' ) . '-' . filesize( $this->dir . '/a.js' ), $sources[ $own ]['version'] );
		$this->assertStringContainsString( 'zz-v2-seam-test/a.js?ver=' . $sources[ $own ]['version'], Shell::html( 'en' ), 'The page loads it, after the plugin\'s own scripts and before the engine.' );
	}

	public function test_a_file_outside_the_plugins_folder_a_missing_one_and_a_non_script_are_refused(): void {
		$own = count( Shell::view_script_sources() );

		add_filter(
			'beltoft_services_v2_script_files',
			fn( $f ) => array_merge(
				(array) $f,
				array(
					array( 'file' => ABSPATH . 'wp-config.php', 'url' => 'https://example.org/x.js' ),
					array( 'file' => '/etc/hostname', 'url' => 'https://example.org/y.js' ),
					array( 'file' => $this->dir . '/../zz-v2-seam-test/b.txt', 'url' => 'https://example.org/b.txt' ),
					array( 'file' => $this->dir . '/missing.js', 'url' => 'https://example.org/m.js' ),
					array( 'file' => $this->dir . '/a.js', 'url' => 'javascript:alert(1)' ),
					array( 'file' => $this->dir . '/a.js' ),
					'not an entry',
				)
			)
		);

		$this->assertCount( $own, Shell::view_script_sources() );
	}

	public function test_a_file_that_names_its_area_is_not_on_every_page_but_listed_for_the_engine(): void {
		add_filter(
			'beltoft_services_v2_script_files',
			fn( $f ) => array_merge(
				(array) $f,
				array(
					array( 'file' => $this->dir . '/a.js', 'url' => 'https://example.org/wp-content/plugins/zz-v2-seam-test/a.js', 'segment' => 'zz-area' ),
				)
			)
		);

		$sources = Shell::view_script_sources();
		$last    = end( $sources );
		$html    = Shell::html( 'en' );

		$this->assertSame( 'zz-area', $last['segment'] );
		$this->assertStringNotContainsString( "zz-v2-seam-test/a.js?ver=" . $last['version'] . "' ", $html );
		$this->assertSame( 0, preg_match( '#<script[^>]+src=[^>]*zz-v2-seam-test/a\.js#', $html ), 'No script tag: the engine loads it when the area is opened.' );
		$this->assertSame( 1, preg_match( '#<script type="application/json" id="bs-v2-lazy">(.*?)</script>#s', $html, $m ) );
		$this->assertSame( array( 'zz-area' => array( 'https://example.org/wp-content/plugins/zz-v2-seam-test/a.js?ver=' . $last['version'] ) ), json_decode( $m[1], true ) );
	}

	public function test_a_segment_that_is_not_a_plain_one_makes_the_file_an_ordinary_one(): void {
		add_filter( 'beltoft_services_v2_script_files', fn( $f ) => array_merge( (array) $f, array( array( 'file' => $this->dir . '/a.js', 'url' => 'https://example.org/a.js', 'segment' => '../"x' ) ) ) );

		$sources = Shell::view_script_sources();

		$this->assertSame( '', end( $sources )['segment'] );
	}

	public function test_the_page_shows_lines_in_the_shape_of_its_address_until_the_view_is_drawn(): void {
		$base   = Shell::html( 'en' );
		$list   = Shell::html( 'en', 'servers' );
		$deeper = Shell::html( 'en', 'servers/abc/network' );

		$this->assertStringContainsString( 'v2-frame', $base );
		$this->assertStringContainsString( 'v2-cols', $base, 'The overview: blocks side by side.' );
		$this->assertStringNotContainsString( 'v2-header__back', $list );
		$this->assertStringContainsString( 'v2-header__row', $list, 'A list: a title and its rows.' );
		$this->assertStringNotContainsString( 'v2-header__back', $deeper, 'The trail in the bar is the way back.' );
		$this->assertStringContainsString( 'v2-header is-detail', $deeper, 'A deeper page: the head of one thing and tabs.' );
		$this->assertStringContainsString( 'v2-tabs__list', $deeper );
		$this->assertStringNotContainsString( 'servers', strstr( $deeper, 'id="bs-v2-view"' ) ? substr( (string) strstr( $deeper, 'id="bs-v2-view"' ), 0, 1500 ) : '', 'Only lines: nothing of the address is in them.' );
	}

	public function test_the_same_file_is_listed_once(): void {
		$own   = count( Shell::view_script_sources() );
		$entry = array( 'file' => $this->dir . '/a.js', 'url' => 'https://example.org/a.js' );

		add_filter( 'beltoft_services_v2_script_files', fn( $f ) => array_merge( (array) $f, array( $entry, $entry ) ) );

		$this->assertCount( $own + 1, Shell::view_script_sources() );
	}
}

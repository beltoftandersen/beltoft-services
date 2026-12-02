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

	public function test_the_same_file_is_listed_once(): void {
		$own   = count( Shell::view_script_sources() );
		$entry = array( 'file' => $this->dir . '/a.js', 'url' => 'https://example.org/a.js' );

		add_filter( 'beltoft_services_v2_script_files', fn( $f ) => array_merge( (array) $f, array( $entry, $entry ) ) );

		$this->assertCount( $own + 1, Shell::view_script_sources() );
	}
}

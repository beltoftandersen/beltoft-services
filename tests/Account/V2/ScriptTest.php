<?php
/** The v2 script keeps to the rules that protect the customer's data. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

class ScriptTest extends \WP_UnitTestCase {
	private function js(): string {
		return (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );
	}

	private const FILES = array( 'app', 'ui', 'servers', 'server-tabs' );

	public function test_no_text_of_the_server_is_put_in_as_html(): void {
		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );

			foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'new Function' ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $js, "$file: $needle" );
			}
		}
	}

	public function test_nothing_of_the_customer_goes_to_local_storage_or_a_cookie(): void {
		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
			$this->assertStringNotContainsString( 'localStorage', $js, $file );
			$this->assertStringNotContainsString( 'document.cookie', $js, $file );
		}
	}

	public function test_every_word_the_views_use_exists_in_the_server_strings(): void {
		$js = '';

		foreach ( array( 'servers', 'server-tabs' ) as $file ) {
			$js .= (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
		}

		preg_match_all( '/\bt\.([A-Za-z0-9_]+)/', $js, $m );
		$words = \BeltoftServices\Proxmox\Vm\V2Panes::strings();

		$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), array_keys( $words ) ) ), 'A view uses a word the server does not send.' );
	}

	public function test_the_views_call_only_routes_that_exist(): void {
		$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/servers.js' ) . (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/server-tabs.js' );
		preg_match_all( "/call\( ctx, (?:d\.id|x\.id) \+ '\/([a-z-]+)/", $js, $m );
		$known = array( 'metrics', 'usage-alerts', 'delete', 'grow', 'reveal', 'firewall', 'actions', 'dns-check', 'app-reveal' );

		$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), $known ) ), 'A view calls a route that is not one of the existing routes.' );
	}

	public function test_the_stored_copy_is_cleared_at_logout_and_on_401(): void {
		$js = $this->js();
		$this->assertStringContainsString( "addEventListener( 'click', storeClear )", $js );
		$this->assertMatchesRegularExpression( '/function toLogin\(\) \{\s*storeClear\(\);/', $js );
	}

	public function test_it_sends_the_login_cookie_only_to_its_own_site_and_uses_the_existing_live_script(): void {
		$js = $this->js();
		$this->assertStringContainsString( "credentials: 'same-origin'", $js );
		$this->assertStringContainsString( 'beltoft_services_v2_nonce', $js );
		$this->assertStringContainsString( 'usage-live.js', $js );
	}
}

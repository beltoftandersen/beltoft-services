<?php
/** The v2 script keeps to the rules that protect the customer's data. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

class ScriptTest extends \WP_UnitTestCase {
	private function js(): string {
		return (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );
	}

	public function test_no_text_of_the_server_is_put_in_as_html(): void {
		$js = $this->js();

		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'new Function' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $js, $needle );
		}
	}

	public function test_nothing_of_the_customer_goes_to_local_storage_or_a_cookie(): void {
		$js = $this->js();
		$this->assertStringNotContainsString( 'localStorage', $js );
		$this->assertStringNotContainsString( 'document.cookie', $js );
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

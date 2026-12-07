<?php
/**
 * The decisions of the v2 dashboard's scripts, run in node (no browser): assets/fw-match.js, assets/v2/server-logic.js, assets/v2/app-logic.js, assets/v2/db-logic.js, assets/v2/mail-logic.js.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Tests\TestCase;

final class LogicScriptTest extends TestCase {

	public function test_the_decisions_of_the_scripts_hold(): void {
		$node = trim( (string) shell_exec( 'command -v node' ) );

		if ( '' === $node ) {
			$this->environment_missing( 'node is not installed.' );
		}

		$out = (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( dirname( __DIR__, 2 ) . '/js/v2-logic-check.js' ) . ' ' . escapeshellarg( BELTOFT_SERVICES_PATH ) . ' 2>&1' );

		$this->assertStringContainsString( 'V2 LOGIC OK', $out, $out );
		$this->assertStringNotContainsString( 'FAIL', $out, $out );
	}

	public function test_the_logic_files_touch_no_page_and_no_network(): void {
		foreach ( array( 'assets/fw-match.js', 'assets/v2/server-logic.js', 'assets/v2/app-logic.js', 'assets/v2/db-logic.js', 'assets/v2/dom-logic.js', 'assets/v2/mail-logic.js', 'assets/v2/bill-logic.js', 'assets/v2/ssl-logic.js', 'assets/v2/licences-logic.js', 'assets/v2/apps-logic.js' ) as $file ) {
			$code = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents( BELTOFT_SERVICES_PATH . $file ) );

			foreach ( array( 'document', 'fetch(', 'querySelector', 'localStorage', 'sessionStorage', 'XMLHttpRequest' ) as $word ) {
				$this->assertStringNotContainsString( $word, $code, "$file must stay a file of decisions only." );
			}
		}
	}
}

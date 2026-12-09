<?php
/**
 * The inner pages of the dashboard take the look of the classic account: the rules that make it, kept in the sheets.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Tests\TestCase;

final class ClassicLookTest extends TestCase {

	private function css( string $file ): string {
		return (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/' . $file );
	}

	public function test_the_column_is_the_classic_one_and_wide_pages_ask_for_the_wide_one(): void {
		$tokens = $this->css( 'tokens.css' );
		$shell  = $this->css( 'v2.css' );

		$this->assertStringContainsString( '--v2-content-width: var(--bs-page-width);', $tokens );
		$this->assertStringContainsString( '--v2-wide-width: 1112px;', $tokens );
		$this->assertStringContainsString( '.bs-v2__main:has(.v2-cols, .v2-charts, .v2-wide)', $shell );
		$this->assertStringContainsString( 'word-spacing: var(--v2-heading-spacing)', $shell );
	}

	public function test_status_ok_and_the_second_button_follow_the_classic_tokens(): void {
		$tokens = $this->css( 'tokens.css' );

		$this->assertStringContainsString( '--v2-status-ok: var(--bs-status-ok);', $tokens );
		$this->assertStringContainsString( '--v2-button-second-text: var(--v2-accent);', $tokens );
		$this->assertStringContainsString( '--v2-field-width: 520px;', $tokens );
	}

	public function test_headings_have_no_rule_and_facts_are_a_grid_of_cells(): void {
		$css = $this->css( 'components.css' );

		$this->assertMatchesRegularExpression( '/\.v2-section__head \{[^}]*margin: 0 0 var\(--v2-space-3\); \}/', $css );
		$this->assertDoesNotMatchRegularExpression( '/\.v2-section__head \{[^}]*border-bottom/', $css );
		$this->assertMatchesRegularExpression( '/\.v2-section__title \{[^}]*var\(--v2-text-size-title\)/', $css );
		$this->assertMatchesRegularExpression( '/\.v2-facts \{ display: grid;/', $css );
		$this->assertStringContainsString( '.v2-tabs ~ .v2-pane:not([aria-labelledby="v2-tab-overview"])', $css );
		$this->assertStringContainsString( '.v2-table.v2-table--servers td', $css );
		$this->assertStringContainsString( '.v2-btn:empty { display: none; }', $css );
	}
	public function test_the_page_phase_rules_of_the_first_group_are_in_the_sheet(): void {
		$css = $this->css( 'components.css' );

		$this->assertStringContainsString( '.v2-header.is-stacked {', $css );
		$this->assertStringContainsString( '.v2-fold {', $css );
		$this->assertStringContainsString( '.v2-fold.is-danger', $css );
		$this->assertStringContainsString( '.v2-btn.is-link', $css );
		$this->assertStringContainsString( '.v2-tiles .v2-tile { border-color: transparent; background: var(--v2-tile-bg); }', $css );
		$this->assertStringContainsString( '--v2-tile-bg: var(--v2-p-line4);', $this->css( 'tokens.css' ) );
		// The delete block is a folded row, not an always open card.
		foreach ( array( 'servers.js', 'databases.js', 'dedicated.js' ) as $file ) {
			$this->assertStringContainsString( "class: 'v2-fold is-danger'", $this->css( $file ), $file );
		}
	}
}

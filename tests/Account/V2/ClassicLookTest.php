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

	public function test_every_page_has_the_same_width(): void {
		$tokens = $this->css( 'tokens.css' );
		$shell  = $this->css( 'v2.css' );

		// Owner 2026-12-11: one page width on every page and tab, so nothing jumps sideways between them.
		$this->assertStringContainsString( '--v2-content-width: 1112px;', $tokens );
		$this->assertStringNotContainsString( '--v2-wide-width', $tokens );
		$this->assertStringNotContainsString( '.bs-v2__main:has(', $shell );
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
	}
	public function test_the_page_phase_rules_of_the_first_group_are_in_the_sheet(): void {
		$css = $this->css( 'components.css' );

		$this->assertStringContainsString( '.v2-header:has(> .v2-header__back) {', $css );
		$this->assertStringContainsString( '.v2-fold {', $css );
		$this->assertStringContainsString( '.v2-fold.is-danger', $css );
		$this->assertStringContainsString( '.v2-btn.is-link', $css );
		$this->assertStringContainsString( '.v2-tiles .v2-tile { border-color: transparent; background: var(--v2-tile-bg); }', $css );
		$this->assertStringContainsString( '--v2-tile-bg: var(--v2-p-line4);', $this->css( 'tokens.css' ) );
		// The delete block of a server, a database and a dedicated server is the Delete tab, not a fold on the Overview.
		foreach ( array( 'servers.js', 'databases.js', 'dedicated.js' ) as $file ) {
			$this->assertStringNotContainsString( "class: 'v2-fold is-danger'", $this->css( $file ), $file );
			$this->assertStringContainsString( 'panes.delete = function', $this->css( $file ), $file );
		}
	}

	public function test_the_merged_sheet_has_one_head_one_rows_variant_and_one_link_button(): void {
		$css = $this->css( 'components.css' );

		$this->assertStringNotContainsString( 'is-stacked', $css );
		$this->assertStringNotContainsString( 'facts--rows', $css );
		$this->assertSame( 1, substr_count( $css, '.v2-btn.is-link, ' ) );
		$this->assertStringContainsString( '.v2-facts.is-rows {', $css );
		$this->assertStringContainsString( '.bs-v2 p.v2-end, .v2-end { max-width: none;', $css );
		foreach ( array( 'servers.js', 'databases.js', 'dedicated.js', 'apps.js', 'billing.js', 'licences.js' ) as $file ) {
			$this->assertStringNotContainsString( 'is-stacked', $this->css( $file ), $file );
			$this->assertStringNotContainsString( 'facts--rows', $this->css( $file ), $file );
		}
	}

	public function test_the_console_screen_has_a_height_and_the_list_bars_share_their_columns(): void {
		$css = $this->css( 'components.css' );

		// noVNC scales the picture to its box: a box with only a minimum height gave a picture of 0 by 0.
		$this->assertStringContainsString( '.v2-console__screen { height: 60vh;', $css );
		// The bars of a list row are lines (name, bar, figure) on shared columns, and a figure never breaks.
		$this->assertStringContainsString( '.v2-table--servers .v2-stat:not([hidden]) { display: grid; grid-template-columns: subgrid;', $css );
		$this->assertStringContainsString( '.v2-table--servers .v2-stat__value { order: 3; text-align: right; white-space: nowrap; }', $css );
	}

	public function test_a_risky_button_asks_in_a_pop_up(): void {
		$js = $this->css( 'ui.js' );

		// Owner 2026-12-10: the question of a risky button is a pop-up as in the first dashboard, not a box in the page.
		$this->assertStringContainsString( "h( 'dialog', { class: 'v2-modal is-ask'", $js );
		$this->assertStringNotContainsString( 'asks in place', $js );
		// The pop-up closes when the answer is given: an open dialog keeps the page from being drawn with the outcome (a deleted website stayed on the page).
		$this->assertMatchesRegularExpression( '/close\( false \);\s+busy\( first, true \);\s+return run\.then/', $js );
		$this->assertStringNotContainsString( '.v2-header__actions .v2-confirm__ask', $this->css( 'components.css' ) );
		// Owner 2026-12-11: a press on the edge of the box inside the pop-up closed it; only a press on the dimmed page does.
		$this->assertStringContainsString( 'if ( downOutside && outside( event ) && ! yes.getAttribute(', $js );
		$this->assertStringNotContainsString( 'if ( event.target === dialog &&', $js );
	}

	public function test_the_page_stays_while_the_next_one_is_read(): void {
		$js = $this->css( 'app.js' );

		// Owner 2026-12-10: no frame of grey lines between two pages; the page stays and a line runs at the top.
		$this->assertStringContainsString( 'function drawWaiting( route )', $js );
		$this->assertSame( 2, substr_count( $js, 'drawLoading( route );' ), 'only the first page of a visit and drawWaiting draw the frame' );
		$this->assertStringContainsString( '.bs-v2__main[aria-busy="true"]::before', $this->css( 'v2.css' ) );
	}

	public function test_the_trail_in_the_bar_is_small_and_its_area_is_a_link(): void {
		$js = $this->css( 'app.js' );

		// Owner 2026-12-10: "Servers / name" in the bar is small text and the area leads to its list.
		$this->assertStringContainsString( "ui.h( 'a', { href: hereHref, 'data-v2': true }, [ area ] )", $js );
		$this->assertStringContainsString( "menuHere.classList.add( 'is-trail' );", $js );
		$this->assertStringContainsString( '.bs-v2__here.is-trail { font-family: inherit; font-size: var(--v2-text-size-small);', $this->css( 'v2.css' ) );
	}

	public function test_a_detail_page_has_no_back_link_above_it_the_trail_in_the_bar_is_the_way_back(): void {
		$ui = $this->css( 'ui.js' );
		$js = '';

		foreach ( glob( BELTOFT_SERVICES_PATH . 'assets/v2/*.js' ) as $file ) {
			$js .= (string) file_get_contents( $file );
		}

		$this->assertStringContainsString( "detail ? 'v2-header is-detail' : 'v2-header'", $ui );
		$this->assertStringContainsString( "head.classList.contains( 'is-detail' )", $this->css( 'app.js' ) );
		$this->assertStringContainsString( '.v2-header.is-detail {', $this->css( 'components.css' ) );
		// Only the add card page, which has no title and so no trail, keeps its back link.
		$this->assertSame( 2, substr_count( $js, 'back: { href:' ), 'the add card page and its frame' );
		$this->assertStringContainsString( "ctx.routeUrl( 'billing/payment-methods' ), label: ctx.shell.billing_methods", $js );

		$words = '';
		foreach ( glob( BELTOFT_SERVICES_PATH . 'src/*/V2Views.php' ) + glob( BELTOFT_SERVICES_PATH . 'src/Proxmox/*/V2Views.php' ) as $file ) {
			$words .= (string) file_get_contents( $file );
		}
		foreach ( array( 'apps_back', 'storage_back', 'email_back', 'dedicated_back', 'databases_back', 'licences_back', 'domains_back', 'ssl_back' ) as $key ) {
			$this->assertStringNotContainsString( "'" . $key . "'", $words, $key );
			$this->assertStringNotContainsString( 'shell.' . $key, $js, $key );
		}
		$this->assertStringNotContainsString( "'back'    =>", $words );
	}

	public function test_the_buttons_of_a_table_row_stay_on_one_line_in_a_wide_table_and_stack_on_a_phone(): void {
		$css = $this->css( 'components.css' );

		// The mailbox list, the storage list and every other row of buttons share this rule: no wrapped buttons at 1440 and 1024.
		$this->assertMatchesRegularExpression( '/@media \(min-width: 901px\) \{\s*\.v2-table td\.is-action:has\(> \.v2-actions\), \.v2-table td\.is-action:has\(> \.v2-row-actions\) \{ width: 1%; white-space: nowrap; \}\s*\.v2-table td\.is-action > \.v2-actions, \.v2-table td\.is-action > \.v2-row-actions \{ flex-wrap: nowrap; \}/', $css );
		$this->assertStringContainsString( ".v2-table td.is-action:has(> .v2-actions), .v2-table td.is-action:has(> .v2-row-actions) { grid-column: 1 / -1; grid-row: auto; text-align: left; }", $css, 'on a phone the buttons have their own line' );
		$this->assertStringContainsString( '.v2-table .is-action .v2-btn { white-space: nowrap; }', $css );
	}

	public function test_a_list_that_the_create_menu_covers_has_no_create_button_of_its_own_but_the_empty_state_keeps_one(): void {
		// Servers, databases and domains have the same order buttons in the bar's Create menu (their `create` filter listeners).
		foreach ( array( 'servers.js', 'databases.js', 'domains.js' ) as $file ) {
			$js = $this->css( $file );

			$this->assertDoesNotMatchRegularExpression( '/ui\.pageHeader\( \{\s*title: shell\.\w+,\s*actions:/', $js, $file );
			$this->assertStringContainsString( 'ui.emptyOffer(', $js, $file . ' keeps the button of the empty state' );
		}
	}

	public function test_a_header_with_a_title_and_a_way_back_is_a_detail_page_without_the_link(): void {
		$ui = (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/v2/ui.js' );

		$this->assertStringContainsString( 'var detail = !! o.detail || ( !! o.back && !! o.title );', $ui );
		$this->assertStringContainsString( 'if ( o.back && ! detail ) {', $ui );
	}

	public function test_a_pop_up_that_closes_leaves_the_results_on_the_page(): void {
		$ui = (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/v2/ui.js' );

		$this->assertStringContainsString( 'if ( toasts && toasts.parentNode === dialog ) {', $ui );
		$this->assertSame( 2, substr_count( $ui, 'keepToasts( dialog );' ), 'Both pop-ups (the risky button and the form) keep the results.' );
	}
}

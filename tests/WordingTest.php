<?php
/** One wording for sizes and prices on the website, the account pages, the emails and the dashboard. @package BeltoftServices */
namespace BeltoftServices\Tests;

use BeltoftServices\Billing\TaxNote;
use BeltoftServices\Proxmox\Vm\ServerPicker;

class WordingTest extends TestCase {
	public function test_a_server_size_names_memory_in_gigabytes(): void {
		$this->assertSame( '1 vCPU, 4 GB RAM, 40 GB disk', ServerPicker::plan_line( 1, 4096, 40 ) );
		$this->assertSame( '2 vCPU, 1.5 GB RAM, 20 GB disk', ServerPicker::plan_line( 2, 1536, 20 ) );
		// A size that is no whole or half GB keeps its exact MB; the decimal sign follows the language.
		$this->assertSame( '2000 MB RAM', ServerPicker::memory( 2000 ) );
		$this->assertSame( '1280 MB RAM', ServerPicker::memory( 1280 ) );
		$this->assertSame( '512 MB RAM', ServerPicker::memory( 512 ) );
		$comma = static function () {
			global $wp_locale;
			$wp_locale->number_format['decimal_point'] = ',';
		};
		$comma();
		$this->assertSame( '1,5 GB RAM', ServerPicker::memory( 1536 ) );
		$GLOBALS['wp_locale']->number_format['decimal_point'] = '.';
		$this->assertSame( '1 vCPU, 512 MB RAM, 10 GB disk', ServerPicker::plan_line( 1, 512, 10 ) );
	}

	public function test_a_whole_price_has_no_decimals_and_any_other_has_the_shops(): void {
		$this->assertSame( 0, TaxNote::decimals_for( 299.0 ) );
		$this->assertSame( 0, TaxNote::decimals_for( 19.001 ) );
		$this->assertSame( wc_get_price_decimals(), TaxNote::decimals_for( 15.2 ) );

		$whole = TaxNote::plain( 299.0, null, '', false );
		$part  = TaxNote::plain( 15.2, null, '', false );

		$this->assertStringNotContainsString( '.00', $whole );
		$this->assertStringNotContainsString( ',00', $whole );
		$this->assertStringContainsString( '15.20', $part );
		$this->assertSame( '299', preg_replace( '/[^0-9]/', '', $whole ) );
	}

	public function test_the_picker_and_the_account_panels_write_a_price_the_same_way(): void {
		$this->assertStringNotContainsString( '.00', ServerPicker::price_text( 299.0, 'month' ) );
		$this->assertStringContainsString( 'per month', ServerPicker::price_text( 299.0, 'month' ) );
		$this->assertSame( TaxNote::plain( 299.0, null, '', false ), TaxNote::text( 299.0, null, null, '', false ) );
	}

	public function test_the_hourly_and_cap_figures_keep_their_decimals_and_meaning(): void {
		$this->assertStringContainsString( '0.0226', \BeltoftServices\Usage\Rates::money( 0.0226, 4 ) );
		$this->assertSame( \BeltoftServices\Usage\Rates::cap_shown( 55.0 ), TaxNote::plain( 55.0, null ) );
	}

	public function test_the_order_summary_and_add_on_lines_say_per_month_and_per_hour(): void {
		$month = \BeltoftServices\Usage\Rates::per_month_line( 45.0 );
		$plus  = \BeltoftServices\Usage\Rates::plus_per_month_line( 5.0 );

		$this->assertStringEndsWith( ' per month', $month );
		$this->assertStringContainsString( '45', $month );
		$this->assertStringStartsWith( '+', $plus );
		$this->assertStringEndsWith( ' per month', $plus );
	}

	public function test_no_customer_price_text_is_left_with_a_slash_before_the_period(): void {
		$files = array( 'src/Usage/Rates.php', 'src/Usage/Summary.php', 'src/Usage/Renewal.php', 'src/Proxmox/Backup/Backups.php', 'src/Proxmox/Disk/DiskField.php', 'src/Support/PriorityField.php', 'src/Proxmox/Managed/ManagedField.php', 'src/Support/Priority.php' );

		foreach ( $files as $file ) {
			$code = (string) file_get_contents( dirname( __DIR__ ) . '/' . $file );
			$code = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $code );

			$this->assertDoesNotMatchRegularExpression( "#__\( '[^']*(/ month|/ hour|a month)#", $code, $file );
			$this->assertStringNotContainsString( "' / ' .", $code, $file );
		}
	}

	public function test_no_domain_price_text_is_left_with_a_slash_before_the_year(): void {
		foreach ( array( 'src/Domains/DomainQuery.php', 'src/Domains/OrderDomain.php', 'assets/domain-search.js' ) as $file ) {
			$code = (string) file_get_contents( dirname( __DIR__ ) . '/' . $file );

			$this->assertStringNotContainsString( "%s / year'", $code, $file );
			$this->assertStringContainsString( "%s per year'", $code, $file );
		}
	}
}

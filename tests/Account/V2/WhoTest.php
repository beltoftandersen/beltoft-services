<?php
/** The mark the page's script keeps its copies of the views under: one per login, nothing of the customer in it. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Who;
use BeltoftServices\Tests\TestCase;

final class WhoTest extends TestCase {
	/** @var array<int, array{0:string,1:int}> */
	private array $sent = array();

	public function set_up(): void {
		parent::set_up();
		$this->sent = array();
		add_action( 'beltoft_services_v2_who_sent', fn( $value, $expire ) => $this->sent[] = array( (string) $value, (int) $expire ), 10, 2 );
	}

	public function tear_down(): void {
		unset( $_COOKIE[ Who::COOKIE ] );
		remove_all_actions( 'beltoft_services_v2_who_sent' );
		parent::tear_down();
	}

	public function test_the_mark_differs_per_customer_and_per_login_and_holds_nothing_readable(): void {
		$a = Who::mark( 7, 'token-one' );

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{24}$/', $a );
		$this->assertSame( $a, Who::mark( 7, 'token-one' ) );
		$this->assertNotSame( $a, Who::mark( 8, 'token-one' ), 'another customer' );
		$this->assertNotSame( $a, Who::mark( 7, 'token-two' ), 'the same customer, a new login' );
		$this->assertStringNotContainsString( 'token-one', $a );
	}

	public function test_a_login_sets_the_mark_and_a_logout_removes_it(): void {
		$this->assertNotFalse( has_action( 'set_logged_in_cookie', array( Who::class, 'on_login' ) ) );
		$this->assertNotFalse( has_action( 'clear_auth_cookie', array( Who::class, 'forget' ) ) );

		do_action( 'set_logged_in_cookie', 'cookie', 123, 456, 7, 'logged_in', 'token-one' );
		$this->assertSame( array( Who::mark( 7, 'token-one' ), 123 ), end( $this->sent ) );

		do_action( 'clear_auth_cookie' );
		$last = end( $this->sent );
		$this->assertSame( '', $last[0] );
		$this->assertLessThan( time(), $last[1] );
	}

	public function test_the_boot_sends_the_mark_only_when_the_browser_does_not_hold_it(): void {
		$mark = Who::mark( 7, (string) wp_get_session_token() );

		Who::keep( 7 );
		$this->assertSame( array( array( $mark, 0 ) ), $this->sent );

		$_COOKIE[ Who::COOKIE ] = $mark;
		Who::keep( 7 );
		$this->assertCount( 1, $this->sent, 'held: not sent again' );

		$_COOKIE[ Who::COOKIE ] = Who::mark( 8, 'x' );
		Who::keep( 7 );
		$this->assertCount( 2, $this->sent, 'the mark of another login is replaced' );
	}

	public function test_the_script_keeps_and_reads_its_copies_only_under_the_mark(): void {
		$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );

		$this->assertStringContainsString( Who::COOKIE . '=', $js, 'the script reads the cookie the server sets' );
		$this->assertSame( 1, preg_match_all( '/^\tfunction loginMark\(/m', $js ), 'the reader exists' );
		$this->assertSame( 0, preg_match( '/^\tvar loginMark\b/m', $js ), 'and no variable of the page hides it' );
		$this->assertStringContainsString( "return mark ? 'bsv2:' + build + ':' + mark + ':' + route : '';", $js );
		$this->assertSame( 0, preg_match( '/\.cookie\s*=[^=]/', $js ), 'the script never writes a cookie' );
		// Every read and write of a copy goes through storeKey (the two fixed keys hold no data of a view).
		preg_match_all( '/sessionStorage\.(?:getItem|setItem)\(\s*([^,)]+)/', $js, $m );
		foreach ( $m[1] as $key ) {
			$key = trim( $key );
			$this->assertTrue( in_array( $key, array( 'key', "'bsv2:user'", "'bsv2:reloaded'" ), true ) || 0 === strpos( $key, 'storeKey(' ), $key );
		}
	}
}

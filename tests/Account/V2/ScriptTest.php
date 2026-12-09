<?php
/** The v2 script keeps to the rules that protect the customer's data. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

class ScriptTest extends \WP_UnitTestCase {
	private function js(): string {
		return (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );
	}

	private const FILES = array( 'app', 'ui', 'overview', 'servers', 'server-tabs', 'network-tabs', 'console-tab', 'app-tab', 'databases', 'db-tabs', 'domains', 'dom-tabs', 'email', 'mail-tabs', 'account', 'account-tabs', 'billing', 'bill-tabs', 'storage', 'storage-tabs', 'dedicated', 'ded-tabs', 'ssl', 'licences', 'apps', 'dom-claim', 'server-new', 'database-new', 'embed-logic', 'pay', 'pay-logic' );

	public function test_no_text_of_the_server_is_put_in_as_html(): void {
		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );

			foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'new Function' ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $js, "$file: $needle" );
			}
		}
	}

	public function test_an_address_from_a_reply_is_gone_to_only_through_the_checked_helper(): void {
		// The three that build their own address: the login page (app), the helper itself (ui), the certificate download (databases).
		$own = array( 'app', 'ui', 'databases' );

		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );

			if ( ! in_array( $file, $own, true ) ) {
				$this->assertSame( 0, preg_match( '/location\s*\.\s*(assign|replace)\s*\(|location(\.href)?\s*=[^=]/', $js ), "$file goes to an address without ui.leave()" );
			}
		}

		$ui = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/ui.js' );
		$this->assertStringContainsString( "new URL( String( url ), doc.baseURI ).protocol", $ui, 'the address is read the way the browser reads it' );
		$this->assertStringContainsString( 'if ( URL_ATTR[ key ] && ! safeUrl( String( attrs[ key ] ) ) ) {', $ui );
	}

	/** A variable of a script with the name of one of its functions takes the function's place when the script runs (found on staging 2026-12-07). */
	public function test_no_variable_of_a_script_hides_one_of_its_functions(): void {
		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
			preg_match_all( '/^\tfunction ([A-Za-z0-9_$]+)\s*\(/m', $js, $functions );
			preg_match_all( '/^\tvar ([A-Za-z0-9_$]+)\b/m', $js, $variables );

			$this->assertSame( array(), array_values( array_intersect( $functions[1], $variables[1] ) ), "$file: a variable and a function share a name" );
		}
	}

	public function test_nothing_of_the_customer_goes_to_local_storage_or_a_cookie(): void {
		foreach ( self::FILES as $file ) {
			$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
			$this->assertStringNotContainsString( 'localStorage', $js, $file );
			$this->assertStringNotContainsString( 'document.cookie', $js, $file );
			$this->assertSame( 0, preg_match( '/\.cookie\s*=[^=]/', $js ), "$file writes a cookie" );
		}
	}

	/** The scripts of the server page and the words each may use besides the shared ones (the feature's own, sent with its panes). */
	private const TAB_SCRIPTS = array(
		'servers'      => array(),
		'server-tabs'  => array(),
		'network-tabs' => array( \BeltoftServices\Proxmox\Network\V2Panes::class, 'words' ),
		'console-tab'  => array( \BeltoftServices\Proxmox\Console\V2Pane::class, 'words' ),
		'app-tab'      => array(),
		'databases'    => array( \BeltoftServices\Proxmox\Db\V2Words::class, 'words' ),
		'db-tabs'      => array( \BeltoftServices\Proxmox\Db\V2Words::class, 'words' ),
		'email'        => array( \BeltoftServices\Mail\V2Words::class, 'words' ),
		'mail-tabs'    => array( \BeltoftServices\Mail\V2Words::class, 'words' ),
		'account'      => array( \BeltoftServices\Account\V2AccountWords::class, 'words' ),
		'account-tabs' => array( \BeltoftServices\Account\V2AccountWords::class, 'words' ),
		'billing'      => array( \BeltoftServices\Account\BillingV2\Words::class, 'words' ),
		'bill-tabs'    => array( \BeltoftServices\Account\BillingV2\Words::class, 'words' ),
		'storage'      => array( \BeltoftServices\Storage\V2Words::class, 'words' ),
		'storage-tabs' => array( \BeltoftServices\Storage\V2Words::class, 'words' ),
		'dedicated'    => array( \BeltoftServices\ManualServer\V2Words::class, 'words' ),
		'ded-tabs'     => array( \BeltoftServices\ManualServer\V2Words::class, 'words' ),
		'ssl'          => array( \BeltoftServices\Ssl\V2Words::class, 'words' ),
		'licences'     => array( \BeltoftServices\Licences\V2Words::class, 'words' ),
		'apps'         => array( \BeltoftServices\Http\V2Words::class, 'words' ),
		'server-new'   => array( \BeltoftServices\Proxmox\Vm\V2NewWords::class, 'words' ),
		'database-new' => array( \BeltoftServices\Proxmox\Db\V2NewWords::class, 'words' ),
	);

	public function test_every_word_a_script_uses_is_sent_by_the_server_and_a_feature_owns_its_words(): void {
		$shared = \BeltoftServices\Proxmox\Vm\V2Words::strings();

		foreach ( self::TAB_SCRIPTS as $file => $own ) {
			$js    = (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
			$words = $shared + ( $own ? (array) call_user_func( $own ) : array() );
			preg_match_all( '/\bt\.([A-Za-z0-9_]+)/', $js, $m );

			$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), array_keys( $words ) ) ), "$file.js uses a word the server does not send." );

			if ( $own ) {
				$this->assertSame( array(), array_values( array_intersect( array_keys( (array) call_user_func( $own ) ), array_keys( $shared ) ) ), "A word of $file.js is in two places." );
			}
		}

		// The machine's word list holds no word only another feature's script uses.
		$machine = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/servers.js' ) . (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/server-tabs.js' ) . (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app-tab.js' );
		preg_match_all( '/\bt\.([A-Za-z0-9_]+)/', $machine . (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/network-tabs.js' ) . (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/console-tab.js' ), $all );
		preg_match_all( '/\bt\.([A-Za-z0-9_]+)/', $machine, $mine );
		$foreign = array_diff( array_intersect( array_keys( $shared ), array_unique( $all[1] ) ), array_unique( $mine[1] ) );
		$shared_by_two = array( 'actions', 'address', 'cancel', 'done', 'failed', 'nameOptional', 'network', 'ok', 'queued', 'status' );

		$this->assertSame( array(), array_values( array_diff( $foreign, $shared_by_two ) ), 'A word only another feature uses belongs to that feature.' );
	}

	public function test_the_views_call_only_routes_that_exist(): void {
		$js = '';

		foreach ( array_keys( self::TAB_SCRIPTS ) as $file ) {
			$js .= (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
		}

		preg_match_all( "/call\( ctx, (?:d\.id|x\.id) \+ '\/([a-z-]+)/", $js, $m );
		$known = array( 'metrics', 'usage-alerts', 'delete', 'grow', 'reveal', 'firewall', 'actions', 'dns-check', 'app-reveal', 'db-reveal', 'db-access', 'dns-records', 'domain-authcode', 'mail', 'mail-reveal', 'mail-domains', 'storage-password', 'dedicated', 'ssl-panel', 'dns-import', 'dns-adopt', 'transfer-dns-check', 'transfer-registry-check', 'transfer-dns-confirm', 'transfer-code' );

		$this->assertSame( array(), array_values( array_diff( array_unique( $m[1] ), $known ) ), 'A view calls a route that is not one of the existing routes.' );
	}

	public function test_the_stored_copy_is_cleared_at_logout_and_on_401(): void {
		$js = $this->js();
		$this->assertStringContainsString( "addEventListener( 'click', storeClear )", $js );
		$this->assertMatchesRegularExpression( '/function toLogin\( body \) \{[^}]*\}\s*storeClear\(\);/', $js );
	}

	public function test_it_sends_the_login_cookie_only_to_its_own_site_and_uses_the_existing_live_script(): void {
		$js = $this->js();
		$this->assertStringContainsString( "credentials: 'same-origin'", $js );
		$this->assertStringContainsString( 'beltoft_services_v2_nonce', $js );
		$this->assertStringContainsString( 'usage-live.js', $js );
	}

	public function test_an_order_button_is_off_while_the_request_runs_and_a_second_press_sends_nothing(): void {
		foreach ( array( 'server-new.js', 'database-new.js' ) as $file ) {
			$code = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/' . $file ) );

			$this->assertStringContainsString( "go.getAttribute( 'aria-busy' ) ) { return; }", $code, $file . ': a press while busy returns first.' );
			$this->assertLessThan( strpos( $code, 'ui.busy( go, true )' ), strpos( $code, "go.getAttribute( 'aria-busy' )" ), $file );
			$this->assertLessThan( strpos( $code, 'beltoftApi.call( d.order' ), strpos( $code, 'ui.busy( go, true )' ), $file . ': the button is off before the request is sent.' );
			// Every way out of the request turns the button on again: the answer, a refusal and a failure.
			$this->assertGreaterThanOrEqual( 3, substr_count( $code, 'ui.busy( go, false )' ), $file );
		}

		$ui = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/ui.js' );
		$this->assertMatchesRegularExpression( "/function busy\\( el, on \\) \\{.*?aria-busy', 'true'.*?el\\.disabled = true/s", $ui, 'busy() switches the button off.' );
	}

	public function test_a_pane_in_use_is_held_and_the_rules_of_the_classic_page_are_kept(): void {
		$root = BELTOFT_SERVICES_PATH . 'assets/v2/';
		// Line breaks and indentation are the formatter's; the checks read the code with every run of white space as one space.
		$read = static fn( string $file ): string => (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( $root . $file ) );
		$app  = $read( 'app.js' );
		$tabs = $read( 'server-tabs.js' ) . $read( 'network-tabs.js' ) . $read( 'app-tab.js' );
		$main = $read( 'servers.js' );

		// A background refresh draws only the head while a console is open, a firewall list is not sent or a password is on screen.
		$this->assertStringContainsString( 'def.partial( body, ctx(), view )', $app );
		$this->assertStringContainsString( "[data-v2-hold], [data-console-screen]:not([hidden])", $main );
		$this->assertStringContainsString( 'head.parentNode.replaceChild( header( body, ctx ), head )', $main );
		$this->assertGreaterThanOrEqual( 3, substr_count( $tabs, "'data-v2-hold'" ) );

		// The button that showed a password hides itself: it must still be there when the answer comes.
		$this->assertStringNotContainsString( 'show = null;', $tabs );

		// Firewall: an apply that failed can be sent again, and the SSH warning is worked out before anything is sent.
		$this->assertStringContainsString( "&& 'failed' !== state.data.state", $tabs );
		$this->assertStringContainsString( 'fw.sshOk( state.draft.rules, state.data.my_ip )', $tabs );
		$this->assertStringContainsString( 'fs.notIncluded', $tabs );

		// A first private network is a new one; a wait that ran out is never called a failure.
		$this->assertStringContainsString( "else if ( name ) { args.net = 'new'; }", $tabs );
		// How a job ends (a wait that ran out claims nothing) is decided in server-logic.js and run by LogicScriptTest.
		$this->assertStringContainsString( 'logic.outcome( result, opts, t )', $main );
		$this->assertStringNotContainsString( 'beltoftApi.follow', $tabs, 'A job is followed by act() only.' );

		// A form closes before the view is read again, a long job is followed for ten minutes, a running job locks the other buttons.
		$this->assertStringContainsString( 'if ( ok && opts.close ) { opts.close(); }', $main );
		$this->assertStringContainsString( 'rounds: opts.rounds || 150', $main );
		$this->assertStringContainsString( 'data-v2-locked', $main );
	}

	public function test_the_engine_names_no_view_and_every_view_script_registers_itself(): void {
		$app = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );

		foreach ( array( 'bsV2Servers', "'server'", "'servers'", "'overview'", 'panes.' ) as $name ) {
			$this->assertStringNotContainsString( $name, $app, 'The engine draws what registered itself; it knows no view.' );
		}

		// The overview draws the blocks of other views through their own parts; it names none of them.
		$overview = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/overview.js' ) );
		$this->assertStringNotContainsString( 'servers', $overview );
		$this->assertStringContainsString( "ui.parts[ 'overview.' + b.key ]", $overview );

		// A read that drew nothing sets the wait anew: a view that reads itself again never stops by accident.
		$this->assertGreaterThanOrEqual( 3, substr_count( $app, 'rearm( route )' ) );

		$shell = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'src/Account/V2/Shell.php' );
		$this->assertStringNotContainsString( 'servers', $shell, 'The page lists no script, address or word of a view; the views add them.' );

		$files = \BeltoftServices\Account\V2\Shell::view_scripts();
		$this->assertContains( 'assets/v2/overview.js', $files );
		$this->assertContains( 'assets/v2/servers.js', $files );
		$this->assertLessThan( array_search( 'assets/v2/server-tabs.js', $files, true ), array_search( 'assets/v2/servers.js', $files, true ), 'A tab script comes after the script of its page.' );
		$this->assertSame( array( 'servers', 'databases', 'domains' ), array_values( array_intersect( array( 'servers', 'databases', 'domains' ), \BeltoftServices\Account\V2\Shell::long_cached() ) ) );

		foreach ( array( 'overview', 'servers', 'databases', 'domains' ) as $file ) {
			$this->assertStringContainsString( 'ui.view( {', (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" ) );
		}
	}

	public function test_a_script_or_address_a_filter_adds_is_refused_unless_it_is_plain(): void {
		add_filter( 'beltoft_services_v2_scripts', static fn( $files ) => array_merge( (array) $files, array( '../wp-config.php', 'https://evil.example/x.js', 'assets/v2/missing.js', 'assets/v2/ui.js', 'assets/v2/app.js', 'assets/api.js', 'assets/account.js' ) ), 99 );
		add_filter( 'beltoft_services_v2_long_cached', static fn( $routes ) => array_merge( (array) $routes, array( 'a/b', 'UPPER', '', 'extra' ) ), 99 );

		$files = \BeltoftServices\Account\V2\Shell::view_scripts();
		$this->assertNotContains( '../wp-config.php', $files );
		$this->assertNotContains( 'https://evil.example/x.js', $files );
		$this->assertNotContains( 'assets/v2/missing.js', $files );
		$this->assertNotContains( 'assets/v2/ui.js', $files, 'The page\'s own scripts are loaded once by the page: a second ui.js would empty the list of views.' );
		$this->assertNotContains( 'assets/v2/app.js', $files );
		$this->assertNotContains( 'assets/api.js', $files );
		$this->assertContains( 'assets/account.js', $files, 'Another script of the plugin may be added.' );
		$this->assertContains( 'extra', \BeltoftServices\Account\V2\Shell::long_cached() );
		$this->assertNotContains( 'a/b', \BeltoftServices\Account\V2\Shell::long_cached() );
		$this->assertNotContains( 'UPPER', \BeltoftServices\Account\V2\Shell::long_cached() );

		remove_all_filters( 'beltoft_services_v2_scripts', 99 );
		remove_all_filters( 'beltoft_services_v2_long_cached', 99 );
	}

	public function test_no_line_of_a_v2_script_is_too_long_to_review(): void {
		// The scripts are formatted (wp-prettier, 140 columns; a comment or a long word may run a little over).
		foreach ( array_merge( (array) glob( BELTOFT_SERVICES_PATH . 'assets/v2/*.js' ), array( BELTOFT_SERVICES_PATH . 'assets/fw-match.js' ) ) as $file ) {
			foreach ( explode( "\n", (string) file_get_contents( $file ) ) as $n => $line ) {
				$this->assertLessThanOrEqual( 160, strlen( str_replace( "\t", '    ', $line ) ), basename( $file ) . ' line ' . ( $n + 1 ) );
			}
		}
	}

	public function test_every_script_is_loaded_after_the_ones_it_reads_from(): void {
		$files = \BeltoftServices\Account\V2\Shell::view_scripts();
		$at    = static fn( string $file ): int => (int) array_search( 'assets/' . $file, $files, true );

		foreach ( array(
			array( 'v2/server-logic.js', 'v2/servers.js' ),
			array( 'v2/servers.js', 'v2/server-tabs.js' ),
			array( 'v2/server-tabs.js', 'v2/network-tabs.js' ),
			array( 'fw-match.js', 'v2/network-tabs.js' ),
			array( 'v2/server-tabs.js', 'v2/console-tab.js' ),
			array( 'v2/server-tabs.js', 'v2/app-tab.js' ),
			array( 'v2/app-logic.js', 'v2/app-tab.js' ),
			array( 'v2/servers.js', 'v2/databases.js' ),
			array( 'v2/server-tabs.js', 'v2/databases.js' ),
			array( 'v2/db-logic.js', 'v2/databases.js' ),
			array( 'v2/databases.js', 'v2/db-tabs.js' ),
			array( 'v2/network-tabs.js', 'v2/db-tabs.js' ),
			array( 'v2/servers.js', 'v2/domains.js' ),
			array( 'v2/overview-logic.js', 'v2/overview.js' ),
			array( 'v2/dom-logic.js', 'v2/domains.js' ),
			array( 'v2/domains.js', 'v2/dom-tabs.js' ),
			array( 'v2/server-tabs.js', 'v2/dom-tabs.js' ),
			array( 'v2/domains.js', 'v2/dom-claim.js' ),
			array( 'v2/dom-logic.js', 'v2/dom-claim.js' ),
			array( 'v2/servers.js', 'v2/email.js' ),
			array( 'v2/server-tabs.js', 'v2/email.js' ),
			array( 'v2/mail-logic.js', 'v2/email.js' ),
			array( 'v2/email.js', 'v2/mail-tabs.js' ),
			array( 'v2/servers.js', 'v2/account.js' ),
			array( 'v2/account-logic.js', 'v2/account.js' ),
			array( 'v2/account.js', 'v2/account-tabs.js' ),
			array( 'v2/servers.js', 'v2/billing.js' ),
			array( 'v2/bill-logic.js', 'v2/billing.js' ),
			array( 'v2/billing.js', 'v2/bill-tabs.js' ),
			array( 'v2/servers.js', 'v2/storage.js' ),
			array( 'v2/server-tabs.js', 'v2/storage.js' ),
			array( 'v2/storage-logic.js', 'v2/storage.js' ),
			array( 'v2/storage.js', 'v2/storage-tabs.js' ),
			array( 'v2/servers.js', 'v2/dedicated.js' ),
			array( 'v2/server-tabs.js', 'v2/dedicated.js' ),
			array( 'v2/ded-logic.js', 'v2/dedicated.js' ),
			array( 'v2/dedicated.js', 'v2/ded-tabs.js' ),
			array( 'v2/servers.js', 'v2/ssl.js' ),
			array( 'v2/server-tabs.js', 'v2/ssl.js' ),
			array( 'v2/ssl-logic.js', 'v2/ssl.js' ),
			array( 'v2/servers.js', 'v2/licences.js' ),
			array( 'v2/server-tabs.js', 'v2/licences.js' ),
			array( 'v2/licences-logic.js', 'v2/licences.js' ),
			array( 'v2/servers.js', 'v2/apps.js' ),
			array( 'v2/server-tabs.js', 'v2/apps.js' ),
			array( 'v2/apps-logic.js', 'v2/apps.js' ),
			array( 'v2/servers.js', 'v2/server-new.js' ),
			array( 'v2/server-tabs.js', 'v2/server-new.js' ),
			array( 'v2/order-logic.js', 'v2/server-new.js' ),
			array( 'v2/databases.js', 'v2/database-new.js' ),
			array( 'v2/order-logic.js', 'v2/database-new.js' ),
		) as $pair ) {
			$this->assertContains( 'assets/' . $pair[0], $files );
			$this->assertContains( 'assets/' . $pair[1], $files );
			$this->assertLessThan( $at( $pair[1] ), $at( $pair[0] ), $pair[0] . ' must load before ' . $pair[1] );
		}
	}

	public function test_what_a_script_reads_from_another_exists_there(): void {
		$read = static fn( string $file ): string => (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/' . $file );
		$keys = static function ( string $js, string $object ): array {
			// The members of "window.<object> = { a: a, b: b }" and of later "<alias>.x = ..." lines.
			preg_match( '/window\.' . $object . ' = \{(.*?)\};/s', $js, $m );
			preg_match_all( '/^\s*([A-Za-z0-9_]+)\s*:/m', (string) ( $m[1] ?? '' ), $k );

			return $k[1];
		};

		$ui     = $keys( $read( 'v2/ui.js' ), 'bsV2UI' );
		$shared = $keys( $read( 'v2/servers.js' ), 'bsV2Servers' );
		preg_match_all( '/^\tS\.([A-Za-z0-9_]+) = /m', $read( 'v2/server-tabs.js' ), $more );
		$shared = array_merge( $shared, $more[1] );
		$logic  = array(
			'v2/servers.js'      => $keys( $read( 'v2/server-logic.js' ), 'bsV2ServerLogic' ) ?: array(),
			'v2/server-tabs.js'  => array(),
			'v2/app-tab.js'      => array(),
		);
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/server-logic.js' ), $sl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/app-logic.js' ), $al );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'fw-match.js' ), $fl );
		$members = static function ( string $body ): array {
			preg_match_all( '/([A-Za-z0-9_]+)\s*:/', $body, $k );

			return $k[1];
		};
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/db-logic.js' ), $dl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/dom-logic.js' ), $ml );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/mail-logic.js' ), $el );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/account-logic.js' ), $cl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/bill-logic.js' ), $bl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/storage-logic.js' ), $stl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/ded-logic.js' ), $dedl );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/ssl-logic.js' ), $sx );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/licences-logic.js' ), $lx );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/apps-logic.js' ), $ax );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/overview-logic.js' ), $ol );
		preg_match( '/var api = \{(.*?)\};/s', $read( 'v2/order-logic.js' ), $ordl );
		$logic = array(
			'v2/ssl.js'         => $members( (string) $sx[1] ),
			'v2/licences.js'    => $members( (string) $lx[1] ),
			'v2/apps.js'        => $members( (string) $ax[1] ),
			'v2/overview.js'    => $members( (string) $ol[1] ),
			'v2/server-new.js'  => $members( (string) $ordl[1] ),
			'v2/database-new.js' => $members( (string) $ordl[1] ),
			'v2/domains.js'     => $members( (string) $ml[1] ),
			'v2/dom-tabs.js'    => $members( (string) $ml[1] ),
			'v2/dom-claim.js'   => $members( (string) $ml[1] ),
			'v2/email.js'       => $members( (string) $el[1] ),
			'v2/mail-tabs.js'   => $members( (string) $el[1] ),
			'v2/account.js'      => $members( (string) $cl[1] ),
			'v2/account-tabs.js' => $members( (string) $cl[1] ),
			'v2/billing.js'     => $members( (string) $bl[1] ),
			'v2/bill-tabs.js'   => $members( (string) $bl[1] ),
			'v2/storage.js'     => $members( (string) $stl[1] ),
			'v2/storage-tabs.js' => $members( (string) $stl[1] ),
			'v2/dedicated.js'   => $members( (string) $dedl[1] ),
			'v2/ded-tabs.js'    => $members( (string) $dedl[1] ),
			'v2/databases.js'   => $members( (string) $dl[1] ),
			'v2/db-tabs.js'     => $members( (string) $dl[1] ),
			'v2/servers.js'     => $members( (string) $sl[1] ),
			'v2/server-tabs.js' => $members( (string) $sl[1] ),
			'v2/app-tab.js'     => $members( (string) $al[1] ),
		);

		$this->assertContains( 'view', $ui );
		$this->assertContains( 'act', $shared );
		$this->assertContains( 'lines', $shared );
		$this->assertContains( 'outcome', $logic['v2/servers.js'] );

		foreach ( array( 'v2/overview.js', 'v2/servers.js', 'v2/server-tabs.js', 'v2/network-tabs.js', 'v2/console-tab.js', 'v2/app-tab.js', 'v2/databases.js', 'v2/db-tabs.js', 'v2/domains.js', 'v2/dom-tabs.js', 'v2/email.js', 'v2/mail-tabs.js', 'v2/account.js', 'v2/account-tabs.js', 'v2/billing.js', 'v2/bill-tabs.js', 'v2/storage.js', 'v2/storage-tabs.js', 'v2/dedicated.js', 'v2/ded-tabs.js', 'v2/ssl.js', 'v2/licences.js', 'v2/apps.js', 'v2/dom-claim.js', 'v2/server-new.js', 'v2/database-new.js' ) as $file ) {
			// Comments name files ("the components of ui.js"): only the code is read.
			$js = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $read( $file ) );
			preg_match_all( '/\bui\.([A-Za-z0-9_]+)/', $js, $u );
			$this->assertSame( array(), array_values( array_diff( array_unique( $u[1] ), $ui ) ), "$file reads a member ui.js does not have." );

			if ( 'v2/servers.js' !== $file && 'v2/overview.js' !== $file ) {
				preg_match_all( '/\bS\.([A-Za-z0-9_]+)/', $js, $x );
				$this->assertSame( array(), array_values( array_diff( array_unique( $x[1] ), $shared ) ), "$file reads a member servers.js and server-tabs.js do not share." );
			}

			if ( isset( $logic[ $file ] ) ) {
				preg_match_all( '/\blogic\.([A-Za-z0-9_]+)/', $js, $l );
				$this->assertSame( array(), array_values( array_diff( array_unique( $l[1] ), $logic[ $file ] ) ), "$file reads a decision its logic file does not have." );
			}
		}

		preg_match_all( '/\bfw\.([A-Za-z0-9_]+)/', $read( 'v2/network-tabs.js' ), $f );
		$this->assertSame( array(), array_values( array_diff( array_unique( $f[1] ), $members( (string) $fl[1] ) ) ), 'network-tabs.js reads a member fw-match.js does not have.' );
	}

	public function test_the_words_a_tab_reads_from_the_classic_tab_exist_there(): void {
		$read  = static fn( string $file ): string => (string) file_get_contents( BELTOFT_SERVICES_PATH . "assets/v2/$file.js" );
		$words = static function ( string $js, string $prefix ): array {
			preg_match_all( '/\b' . $prefix . '\.([A-Za-z0-9_]+)/', $js, $m );

			return array_values( array_unique( $m[1] ) );
		};
		$net = $read( 'network-tabs' );

		// fs is the firewall pane's strings, s the network and IPv6 panes', cs the console pane's.
		$this->assertSame( array(), array_values( array_diff( $words( $net, 'fs' ), array_keys( \BeltoftServices\Proxmox\Network\FirewallTab::strings() ) ) ), 'A firewall word is missing.' );
		$this->assertSame( array(), array_values( array_diff( $words( $net, 's' ), array_keys( \BeltoftServices\Proxmox\Network\NetworkTab::strings() + \BeltoftServices\Proxmox\Network\Ipv6Tab::strings() ) ) ), 'A network word is missing.' );
		$this->assertSame( array(), array_values( array_diff( $words( $read( 'console-tab' ), 'cs' ), array_keys( \BeltoftServices\Proxmox\Console\ConsoleTab::strings() ) ) ), 'A console word is missing.' );
	}

	public function test_the_checklist_component_and_the_monitoring_charts_are_there_for_other_areas(): void {
		$ui  = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/ui.js' );
		$srv = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/servers.js' );
		$css = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/components.css' );

		$this->assertMatchesRegularExpression( '/^\t\tchecklist: checklist,$/m', $ui );
		$this->assertMatchesRegularExpression( '/^\t\tmonitoring: monitoring,$/m', $srv );
		$this->assertStringContainsString( '.v2-checklist__item', $css );
		$this->assertMatchesRegularExpression( '/^\t\trecords: records,$/m', $ui );
		$this->assertStringContainsString( '.v2-records__item', $css );
		$this->assertDoesNotMatchRegularExpression( '/hosting/i', $ui . $css, 'The core names no feature.' );
	}

	/** The rules of the engine that a review found missing: each stays in the source. */
	public function test_the_engine_keeps_its_review_rules(): void {
		$js = $this->js();

		// A dead session leads to the login page the server names, also from a call of a view.
		$this->assertStringContainsString( "root.setAttribute( 'data-login', body.login )", $js );
		$this->assertStringContainsString( 'function guardCalls()', $js );
		// What the customer did is read fresh, and the numbers beside the menu come from the boot call.
		$this->assertStringContainsString( 'function dropArea(', $js );
		$this->assertStringContainsString( 'function askCounts()', $js );
		// A dialog does not outlive the page it was opened on; the link keeps its query string.
		$this->assertStringContainsString( 'function closeDialogs()', $js );
		$this->assertStringContainsString( 'true, url.search + url.hash )', $js );
		// The reload marker of a build is cleared when the tab runs the build.
		$this->assertStringContainsString( "sessionStorage.removeItem( 'bsv2:reloaded' )", $js );
		// The frame's quiet timer does nothing for a customer who has left.
		$this->assertStringContainsString( '! box.isConnected', (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/ui.js' ) );
	}
	/** A view drawn from the stored copy reads before the boot answer: its calls wait for the REST root, never go to an address of the page. */
	public function test_a_call_before_the_boot_answer_waits_for_the_rest_root(): void {
		$js  = $this->js();
		$api = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/api.js' );
		$this->assertStringContainsString( 'return state.holder || { pending: holderLater };', $js );
		$this->assertStringContainsString( 'state.holderSet( state.holder );', $js );
		$this->assertStringContainsString( 'holder.pending.then(', $api );
	}

	/** A deleted server's monitoring reads nothing more, and an answer 404 ends the reading. */
	public function test_the_monitoring_of_a_deleted_server_stops(): void {
		$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/servers.js' );
		$this->assertStringContainsString( 'gone[ d.id ] = true;', $js );
		$this->assertStringContainsString( 'if ( gone[ d.id ] ) {', $js );
		$this->assertStringContainsString( '404 === reply.status', $js );
	}
}

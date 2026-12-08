<?php
/** The shell follows the site: the Bricks palette saves clear only the v2 shell pages, dates read as the language writes them, the bar has the logo. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\Shell;
use BeltoftServices\Tests\TestCase;

class ShellExtrasTest extends TestCase {
	public static array $purged = array();

	public function set_up(): void {
		parent::set_up();
		self::$purged = array();

		if ( ! function_exists( 'beltoft_cache_purge_url' ) ) {
			eval( 'function beltoft_cache_purge_url( $url ) { \BeltoftServices\Tests\Account\V2\ShellExtrasTest::$purged[] = $url; return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stands in for the cache plugin's function in a test.
		}
	}

	public function test_saving_the_bricks_variables_purges_the_shell_pages_only(): void {
		if ( ! function_exists( 'beltoft_cache_purge_url' ) || ! str_contains( (string) ( new \ReflectionFunction( 'beltoft_cache_purge_url' ) )->getFileName(), 'eval' ) ) {
			$this->markTestSkipped( 'The cache plugin is loaded; its own function cannot be observed.' );
		}

		update_option( 'bricks_global_variables', array( array( 'name' => 'fp9-bg', 'value' => '#000000' ) ) );
		update_option( 'bricks_global_variables', array( array( 'name' => 'fp9-bg', 'value' => '#111111' ) ) );

		$this->assertNotEmpty( self::$purged );

		foreach ( self::$purged as $url ) {
			$this->assertMatchesRegularExpression( '#/(da/min-konto-v2|en/my-account-v2)/([a-z0-9-]+/)?$#', $url );
		}
	}

	public function test_the_purge_list_has_both_languages_and_no_personal_address(): void {
		$urls = Shell::shell_urls();

		$this->assertCount( 2 * ( 1 + count( Shell::long_cached() ) ), $urls );
		$this->assertContains( home_url( '/da/min-konto-v2/' ), $urls );
		$this->assertContains( home_url( '/en/my-account-v2/servers/' ), $urls );
		$this->assertContains( home_url( '/da/min-konto-v2/databases/' ), $urls );
		$this->assertContains( home_url( '/en/my-account-v2/domains/' ), $urls );
	}

	public function test_danish_dates_are_written_the_danish_way_and_english_keep_the_site_format(): void {
		$ts = (int) gmmktime( 12, 0, 0, 12, 27, 2026 );

		$da = Lang::with( 'da', static fn() => wp_date( get_option( 'date_format' ), $ts ) );
		$en = Lang::with( 'en', static fn() => wp_date( get_option( 'date_format' ), $ts ) );

		$this->assertMatchesRegularExpression( '/^27\. /', $da );
		$this->assertSame( wp_date( get_option( 'date_format' ), $ts ), $en );
		$this->assertSame( wp_date( get_option( 'date_format' ), $ts ), wp_date( get_option( 'date_format' ), $ts ), 'The filter is gone afterwards.' );
		$this->assertFalse( has_filter( 'pre_option_date_format' ) );
	}

	public function test_the_bar_has_the_logo_and_a_text_when_there_is_none(): void {
		add_filter( 'beltoft_services_v2_logo', static fn() => 'https://example.org/logo.svg' );
		$this->assertStringContainsString( '<img src="https://example.org/logo.svg"', Shell::html( 'en' ) );
		remove_all_filters( 'beltoft_services_v2_logo' );

		add_filter( 'beltoft_services_v2_logo', static fn() => '' );
		$this->assertStringNotContainsString( '<img', Shell::html( 'en' ) );
		remove_all_filters( 'beltoft_services_v2_logo' );
	}

	public function test_the_owners_design_values_come_from_bricks_variables_and_only_safe_ones(): void {
		update_option(
			'bricks_global_variables',
			array(
				array( 'id' => 'a1', 'name' => 'v2-text-size-body', 'value' => '17px' ),
				array( 'id' => 'a2', 'name' => 'v2-menu-width', 'value' => '240px' ),
				array( 'id' => 'a3', 'name' => 'v2-dot-size', 'value' => '10px' ),
				array( 'id' => 'a4', 'name' => 'v2-font-text', 'value' => '"DM Sans", Inter, sans-serif' ),
				array( 'id' => 'c1', 'name' => 'v2-button-second-border', 'value' => '#8a84c7' ),
				array( 'id' => 'p1', 'name' => 'fp9-cyan', 'value' => '#C9BEFF' ),
				array( 'id' => 'c2', 'name' => 'v2-button-main-bg', 'value' => 'var(--fp9-cyan)' ),
				array( 'id' => 'c6', 'name' => 'v2-button-main-bg-hover', 'value' => 'var(--fp9-not-in-bricks)' ),
				array( 'id' => 'c3', 'name' => 'v2-button-main-text', 'value' => 'red' ),
				array( 'id' => 'c4', 'name' => 'v2-button-danger', 'value' => 'var(--other);} body{display:none' ),
				array( 'id' => 'c5', 'name' => 'v2-button-second-text', 'value' => 'url(//evil)' ),
				array( 'id' => 'b1', 'name' => 'v2-text-size-title', 'value' => '20px;} body{display:none' ),
				array( 'id' => 'b2', 'name' => 'v2-font-heading', 'value' => 'x; background:url(//evil)' ),
				array( 'id' => 'b3', 'name' => 'v2-edge', 'value' => '10px' ),
				array( 'id' => 'b4', 'name' => 'v2-unknown', 'value' => '10px' ),
				array( 'id' => 'b5', 'name' => 'v2-content-width', 'value' => 'calc(100% - 1px)' ),
			)
		);

		$css = \BeltoftServices\Account\V2\Shell::design();

		$this->assertSame( ':root{--v2-text-size-body:17px;--v2-menu-width:240px;--v2-dot-size:10px;--v2-font-text:"DM Sans", Inter, sans-serif;--v2-button-second-border:#8a84c7;--v2-button-main-bg:var(--fp9-cyan);}', $css );

		$html = \BeltoftServices\Account\V2\Shell::html( 'en' );
		$this->assertStringContainsString( '<style id="bs-v2-design">' . $css . '</style>', $html );
		$this->assertGreaterThan( strpos( $html, 'tokens.css' ), strpos( $html, 'bs-v2-design' ), 'After the sheets, so the value wins over tokens.css.' );

		delete_option( 'bricks_global_variables' );
		$this->assertSame( '', \BeltoftServices\Account\V2\Shell::design() );
		$this->assertStringNotContainsString( 'bs-v2-design', \BeltoftServices\Account\V2\Shell::html( 'en' ) );
	}

	public function test_every_design_value_the_owner_may_set_is_a_token_of_the_sheet(): void {
		$sheet = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/tokens.css' );

		foreach ( array_merge( \BeltoftServices\Account\V2\Shell::DESIGN_SIZES, \BeltoftServices\Account\V2\Shell::DESIGN_FONTS, \BeltoftServices\Account\V2\Shell::DESIGN_COLOURS ) as $token ) {
			$this->assertStringContainsString( "\t--v2-$token: ", $sheet, $token );
		}
	}

	public function test_the_menu_has_the_classic_order_and_every_entry_its_own_place(): void {
		$menu   = \BeltoftServices\Account\V2\Router::menu();
		$orders = array_column( $menu, 'order' );

		$this->assertSame( array_values( array_unique( $orders ) ), $orders, 'No two entries share an order: the places do not depend on the sort being stable.' );

		// The classic My Account's order (Tabs, Storage after Licences, Dedicated after Storage, Billing near the end); Support and Account details close the v2 menu.
		$expected = array( '', 'servers', 'databases', 'domains', 'email', 'ssl', 'licences', 'storage', 'dedicated', 'apps', 'billing', 'support', 'account' );
		$routes   = array_values( array_intersect( array_column( $menu, 'route' ), $expected ) );

		$this->assertSame( $expected, $routes );
	}

	public function test_the_menu_between_the_other_plugins_leaves_room_for_web_hosting_at_30_and_odoowoo_after_apps(): void {
		$by = array_column( \BeltoftServices\Account\V2\Router::menu(), 'order', 'route' );

		$this->assertGreaterThan( $by['servers'], 30 );
		$this->assertLessThan( $by['databases'], 30, 'Web hosting (the hosting plugin, order 30) comes between Servers and Databases.' );
		$this->assertGreaterThan( $by['apps'], 120, 'OdooWoo (the portal plugin, order 120) directly after Apps.' );
		$this->assertLessThan( $by['billing'], 120 );
	}

	public function test_every_area_that_is_a_view_names_its_classic_tab_for_the_menu_numbers_and_the_activity_links(): void {
		$routes = \BeltoftServices\Account\V2\BootExtras::routes();

		foreach ( array( 'ssl' => 'ssl', 'licences' => 'licences', 'apps' => 'apps', 'storage' => 'storage', 'dedicated' => 'dedicated' ) as $key => $segment ) {
			$area = \BeltoftServices\Account\ServiceArea::find( $key );

			$this->assertNotNull( $area, $key );
			$this->assertSame( $segment, $routes[ $area->slug() ] ?? null, $key );
		}
	}

	public function test_the_menu_is_one_button_on_a_phone_that_names_the_list_it_opens_and_is_closed(): void {
		$html = Shell::html( 'en' );

		$this->assertMatchesRegularExpression( '#<button type="button" class="bs-v2__menu" id="bs-v2-menu" aria-expanded="false" aria-controls="bs-v2-rail" aria-label="Menu"><i></i></button>#', $html );
		$this->assertStringContainsString( '<div class="bs-v2__rail" id="bs-v2-rail">', $html );
		$this->assertStringContainsString( '<p class="bs-v2__here" id="bs-v2-menu-here"></p>', $html, 'The bar names the open area (app.js fills it in).' );
	}

	public function test_the_side_column_has_the_menu_with_a_picture_each_and_the_customers_own_lines_at_the_foot(): void {
		$html = Shell::html( 'en' );
		$nav  = substr( $html, (int) strpos( $html, '<nav class="bs-v2__nav"' ), (int) strpos( $html, '</nav>' ) - (int) strpos( $html, '<nav class="bs-v2__nav"' ) );
		$foot = substr( $html, (int) strpos( $html, '<div class="bs-v2__me">' ), (int) strpos( $html, '</aside>' ) - (int) strpos( $html, '<div class="bs-v2__me">' ) );

		$this->assertGreaterThan( 5, substr_count( $nav, 'data-route=' ) );
		$this->assertSame( substr_count( $nav, '<a ' ), substr_count( $nav, 'style="--ico:url(' ), 'Every entry has a picture (a plain one when its view names none).' );
		$this->assertStringContainsString( 'data-route="servers" style="--ico:url(&quot;data:image/svg+xml,', $nav );
		$this->assertStringNotContainsString( 'data-route="account"', $nav, 'Account details stands with the customer\'s own lines.' );
		$this->assertStringContainsString( 'data-route="account"', $foot );
		$this->assertStringContainsString( 'id="bs-v2-who" hidden></div>', $foot, 'No name or address in the shared page.' );
		$this->assertStringContainsString( 'id="bs-v2-rail-logout"', $foot );
		$this->assertMatchesRegularExpression( '#class="bs-v2__site"[^>]*>\s*[^<]+ website\s+›</a>#', $foot, 'The site link is named as in the classic dashboard.' );
		$this->assertStringNotContainsString( 'Contact support', $foot, 'The foot holds the account lines and the site link only, as the classic one.' );
	}

	public function test_a_picture_that_is_not_path_data_is_replaced_by_the_plain_one(): void {
		$view = new class() implements \BeltoftServices\Account\V2\View {
			public function route( array $segments ): ?array { return null; }
			public function allowed( int $user_id, string $name, string $arg ): bool { return false; }
			public function build( int $user_id, string $name, string $arg ): ?array { return null; }
			public function live( int $user_id, string $name, string $arg, array $static ): array { return array(); }
			public function menu(): array { return array( array( 'label' => 'Odd', 'route' => 'odd', 'order' => 5, 'icon' => "M1 1'/%3E%3Cscript" ) ); }
		};
		$add = static fn( $views ) => array_merge( (array) $views, array( $view ) );
		add_filter( 'beltoft_services_v2_views', $add );
		$html = Shell::html( 'en' );
		remove_filter( 'beltoft_services_v2_views', $add );

		$this->assertStringContainsString( 'data-route="odd"', $html );
		$this->assertStringNotContainsString( 'script', substr( $html, (int) strpos( $html, 'data-route="odd"' ), 400 ) );
		$this->assertStringContainsString( "d='M5 5h14v14H5z'", html_entity_decode( substr( $html, (int) strpos( $html, 'data-route="odd"' ), 400 ), ENT_QUOTES ) );
	}

	public function test_the_create_menu_lists_what_the_features_offer_by_order_and_is_left_out_when_empty(): void {
		$two = static fn() => array( array( 'label' => 'Create a database', 'route' => 'databases/new', 'order' => 45 ), array( 'label' => 'Create a server', 'route' => '/servers/new/', 'order' => 25 ) );
		add_filter( 'beltoft_services_v2_create', $two, 99 );
		$this->assertSame( array( 'servers/new', 'databases/new' ), array_column( Shell::create_links(), 'route' ) );
		$html = Shell::html( 'en' );
		remove_filter( 'beltoft_services_v2_create', $two, 99 );
		$this->assertStringContainsString( '<details class="bs-v2__create" id="bs-v2-create">', $html );
		$this->assertMatchesRegularExpression( '#<a href="[^"]+/my-account-v2/servers/new/" data-v2>Create a server</a>#', $html );

		$odd = static fn() => array( array( 'label' => 'No address' ), array( 'label' => 'Bad', 'route' => '../x' ), 'text', array( 'label' => 'Shop', 'url' => 'https://example.org/shop/', 'order' => 1 ) );
		add_filter( 'beltoft_services_v2_create', $odd, 99 );
		$this->assertSame( array( array( 'label' => 'Shop', 'route' => '', 'url' => 'https://example.org/shop/', 'order' => 1 ) ), Shell::create_links() );
		remove_filter( 'beltoft_services_v2_create', $odd, 99 );

		add_filter( 'beltoft_services_v2_create', '__return_empty_array', 99 );
		$this->assertStringNotContainsString( 'bs-v2__create', Shell::html( 'en' ) );
		remove_filter( 'beltoft_services_v2_create', '__return_empty_array', 99 );
	}

	public function test_log_out_stands_once_in_the_menu_and_not_in_the_bar(): void {
		$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/app.js' );

		$this->assertStringNotContainsString( "'data-logout': true", $js, 'The bar holds the name only; the menu holds Log out, as the classic menu does.' );
		$this->assertSame( 1, substr_count( Shell::html( 'en' ), 'data-logout' ) );
	}
}

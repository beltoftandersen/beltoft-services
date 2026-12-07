<?php
/**
 * The static frame of the v2 dashboard: the same page for everyone.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * /da/min-konto-v2/ and /en/my-account-v2/ (and every address below them) answer with one small HTML document that holds a menu,
 * a skeleton and the script. It holds nothing about the visitor: no name, no id, no nonce, no per-user URL. That is what lets the
 * site's page cache keep it (the path is not on the cache's list of private paths, see the plan section 2a), and what the test
 * pins by fetching it as different users. The script then asks Api::boot() who is there and for the first view.
 *
 * It is not linked from anywhere, carries noindex in a meta tag and a header, and sets no cookie.
 */
final class Shell {

	/**
	 * The style and script handles of the page, in the order they are printed (registered in html() and printed by name, so nothing else on the
	 * site can add to the page).
	 */
	private const STYLES  = array( 'beltoft-services-v2-account', 'beltoft-services-v2-tokens', 'beltoft-services-v2-components', 'beltoft-services-v2' );
	private const SCRIPT  = 'beltoft-services-v2-';

	/**
	 * The page's own scripts, loaded once by html(): a view cannot add them again (a second ui.js would empty the list of views).
	 */
	private const OWN_SCRIPTS = array( 'assets/api.js', 'assets/v2/ui.js', 'assets/v2/app.js' );

	/**
	 * The scripts of the views and tabs, in the order they are loaded (after ui.js, before app.js). The core lists none: a feature adds
	 * the file that draws its view or its tabs. The answer must be the same for every visitor: the page is shared.
	 *
	 * @return array<int, string> Paths below the plugin folder (assets/v2/<view>.js).
	 */
	public static function view_scripts(): array {
		/**
		 * Scripts of the v2 dashboard's views and tabs, in load order.
		 *
		 * @param array<int, string> $files Paths below the plugin folder (assets/....js).
		 */
		$files = (array) apply_filters( 'beltoft_services_v2_scripts', array() );
		$out   = array();

		foreach ( $files as $file ) {
			if ( is_string( $file ) && preg_match( '#^assets/[a-z0-9/_-]+\.js$#D', $file ) && ! in_array( $file, $out, true ) && ! in_array( $file, self::OWN_SCRIPTS, true ) && is_readable( BELTOFT_SERVICES_PATH . $file ) ) {
				$out[] = $file;
			}
		}

		return $out;
	}

	/**
	 * The script files of the views with the address and version each is loaded by: the files of this plugin (view_scripts()), then the
	 * files another plugin gives on the filter beltoft_services_v2_script_files, each as array( 'file' => absolute path, 'url' => address ).
	 * Such a file is taken only when it is a readable .js file inside the plugins folder and its address is a plain http(s) one; its version
	 * is its modification time and size, so a change of the file changes the build id like one of this plugin's own. The list must be the same
	 * for every visitor: the page is shared. An entry may name a 'segment' (the first part of the area's addresses): its files are then
	 * not on every page but loaded by the engine when an address of that area is opened.
	 *
	 * @return array<int, array{url: string, version: string, segment: string}> In load order.
	 */
	public static function view_script_sources(): array {
		$out = array();

		foreach ( self::view_scripts() as $file ) {
			$out[] = array( 'url' => plugins_url( $file, BELTOFT_SERVICES_FILE ), 'version' => Assets::version( $file ), 'segment' => '' );
		}

		/**
		 * Script files of the v2 dashboard's views that live in another plugin, in load order after this plugin's own.
		 *
		 * @param array<int, array{file: string, url: string, segment?: string}> $files Files (absolute path, address, and the area they are loaded for).
		 */
		$more    = (array) apply_filters( 'beltoft_services_v2_script_files', array() );
		$plugins = realpath( WP_PLUGIN_DIR );
		$seen    = array();

		foreach ( $more as $entry ) {
			$file = is_array( $entry ) && is_string( $entry['file'] ?? null ) ? realpath( $entry['file'] ) : false;
			$url  = is_array( $entry ) && is_string( $entry['url'] ?? null ) ? esc_url_raw( $entry['url'], array( 'http', 'https' ) ) : '';

			if ( false === $file || false === $plugins || '' === $url || isset( $seen[ $file ] ) || ! preg_match( '#\.js$#D', $file ) || 0 !== strpos( $file, $plugins . DIRECTORY_SEPARATOR ) || ! is_readable( $file ) ) {
				continue;
			}

			$segment       = is_string( $entry['segment'] ?? null ) && 1 === preg_match( '/^[a-z0-9-]{1,80}$/D', $entry['segment'] ) ? $entry['segment'] : '';
			$seen[ $file ] = true;
			$out[]         = array( 'url' => $url, 'version' => (string) filemtime( $file ) . '-' . (string) filesize( $file ), 'segment' => $segment );
		}

		return $out;
	}

	/**
	 * The addresses below the base that are the same page for a long time (a list, not a customer's own slug): the page cache keeps them
	 * as long as the base, and a save in Bricks purges them.
	 *
	 * @return array<int, string> Routes (one plain segment each).
	 */
	public static function long_cached(): array {
		/**
		 * Routes of the v2 dashboard the page cache may keep for a long time (one plain segment each).
		 *
		 * @param array<int, string> $routes Routes.
		 */
		$routes = (array) apply_filters( 'beltoft_services_v2_long_cached', array() );

		return array_values( array_unique( array_filter( $routes, static fn( $route ) => is_string( $route ) && 1 === preg_match( '/^[a-z0-9-]{1,80}$/D', $route ) ) ) );
	}

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		// The shell prints the Bricks palette, so a save of the variables or settings clears the shell pages (and only those).
		foreach ( array( 'bricks_global_variables', 'bricks_global_settings' ) as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'purge' ) );
			add_action( 'add_option_' . $option, array( __CLASS__, 'purge' ) );
		}
	}

	/**
	 * The addresses of the shell pages the page cache keeps for a long time (the base and the server list of each language).
	 *
	 * @return array<int, string>
	 */
	public static function shell_urls(): array {
		$urls = array();

		foreach ( array_keys( Lang::ALL ) as $code ) {
			$urls[] = Lang::base_url( $code );

			foreach ( self::long_cached() as $route ) {
				$urls[] = Lang::base_url( $code ) . $route . '/';
			}
		}

		return $urls;
	}

	/**
	 * Clears the shell pages from the page cache (not the whole cache). The deeper addresses live a minute only.
	 */
	public static function purge(): void {
		if ( ! function_exists( 'beltoft_cache_purge_url' ) ) {
			return;
		}

		foreach ( self::shell_urls() as $url ) {
			beltoft_cache_purge_url( $url );
		}
	}

	/**
	 * The links of the bar, as the site's top bar has them: the API documentation (when the setting names one) and support.
	 *
	 * @return array<int, array{url: string, label: string}>
	 */
	public static function bar_links(): array {
		$links = array();
		$docs  = esc_url_raw( (string) \BeltoftServices\Settings::get( 'api_docs_url' ) );

		if ( '' !== $docs ) {
			$links[] = array( 'url' => $docs, 'label' => __( 'Documentation', 'beltoft-services' ) );
		}

		$links[] = array( 'url' => esc_url_raw( (string) apply_filters( 'beltoft_services_support_url', home_url( '/support/' ) ) ), 'label' => __( 'Contact support', 'beltoft-services' ) );

		return $links;
	}

	/**
	 * The logo of the bar: the site's own mark when the file is there (filter beltoft_services_v2_logo), else ''.
	 */
	public static function logo_url(): string {
		$uploads = wp_upload_dir( null, false );
		$file    = trailingslashit( (string) $uploads['basedir'] ) . 'beltoft-icons/beltoft-logo-on-dark.svg';
		$default = is_readable( $file ) ? trailingslashit( (string) $uploads['baseurl'] ) . 'beltoft-icons/beltoft-logo-on-dark.svg' : '';

		return esc_url_raw( (string) apply_filters( 'beltoft_services_v2_logo', $default ) );
	}

	/**
	 * The language and the route below the base for a request path, or null when the path is not the dashboard's.
	 *
	 * @param string $path Request path (no query).
	 * @return array{lang: string, route: string}|null
	 */
	public static function match( string $path ): ?array {
		foreach ( Lang::ALL as $code => $info ) {
			if ( preg_match( '#^/' . $code . '/' . preg_quote( $info['base'], '#' ) . '(?:/(.*))?$#', $path, $m ) ) {
				$route = trim( (string) ( $m[1] ?? '' ), '/' );

				// Plain lower-case segments only, at most three: an address anyone can type must not make endless cache entries or reach other code.
				if ( '' !== $route && ! preg_match( '#^[a-z0-9-]{1,80}(?:/[a-z0-9-]{1,80}){0,2}$#D', $route ) ) {
					return null;
				}

				return array( 'lang' => $code, 'route' => $route );
			}
		}

		return null;
	}

	/**
	 * A build id: the plugin version and the files of the page. It is in the page and in the boot answer; a cached page of an older
	 * build reloads itself once.
	 */
	public static function build(): string {
		static $build = null;

		if ( null === $build ) {
			$files = '';

			foreach ( array( 'assets/api.js', 'assets/v2/app.js', 'assets/v2/ui.js', 'assets/usage-live.js', 'assets/v2/tokens.css', 'assets/v2/components.css', 'assets/v2/v2.css', 'assets/account.css' ) as $file ) {
				$files .= Assets::version( $file );
			}

			foreach ( self::view_script_sources() as $source ) {
				$files .= $source['url'] . $source['version'] . $source['segment'];
			}

			$build = substr( md5( BELTOFT_SERVICES_VERSION . $files . self::palette() . self::design() ), 0, 10 );
		}

		return $build;
	}

	/**
	 * The live values of the site's palette variables (Bricks > Variables, names fp9-*), as a :root rule, so the dashboard follows the site when a colour
	 * is changed in Bricks (the shell is cached, so the change shows when the page cache is purged). Only a colour or a length is accepted.
	 * Empty when Bricks holds none: tokens.css then uses its fallbacks.
	 */
	public static function palette(): string {
		$vars = get_option( 'bricks_global_variables', array() );
		$css  = '';

		foreach ( is_array( $vars ) ? $vars : array() as $var ) {
			$name  = is_array( $var ) ? (string) ( $var['name'] ?? '' ) : '';
			$value = is_array( $var ) ? trim( (string) ( $var['value'] ?? '' ) ) : '';

			if ( preg_match( '/^fp9-[a-z0-9-]{1,30}$/D', $name ) && preg_match( '/^(?:#[0-9a-fA-F]{3,8}|\d{1,4}px)$/D', $value ) ) {
				$css .= '--' . $name . ':' . $value . ';';
			}
		}

		return '' === $css ? '' : ':root{' . $css . '}';
	}

	/**
	 * The design values of the dashboard the owner may set in Bricks > Variables: a variable named v2-<token> gives --v2-<token> another
	 * value than assets/v2/tokens.css does. Sizes (type, space, controls, widths), weights, the three font stacks and the buttons' own colours; the other colours and
	 * the radius are the site's own fp9-* variables (palette()). The page edge and the two durations are not here: they change with the screen width and with the visitor's motion setting.
	 */
	public const DESIGN_SIZES = array(
		'text-size-small', 'text-size-body', 'text-size-title', 'weight-medium', 'weight-strong',
		'space-1', 'space-2', 'space-3', 'space-4', 'space-5', 'space-6',
		'button-height', 'button-height-small',
		'menu-width', 'content-width', 'topbar-height', 'logo-height',
		'bar-thickness', 'dot-size', 'toast-width', 'field-width',
	);
	public const DESIGN_FONTS = array( 'font-text', 'font-heading', 'font-code' );

	/**
	 * The colours the owner may set, named by what they colour: the main button, the second button, boxes, the page, text, fields, the
	 * states. A value is a colour or a reference to one of the site's palette variables (var(--fp9-<name>)), which is what each holds
	 * until he sets a colour, so everything follows the palette by default.
	 */
	public const DESIGN_COLOURS = array(
		'button-main-bg', 'button-main-bg-hover', 'button-main-text',
		'button-second-border', 'button-second-border-hover', 'button-second-text',
		'button-danger',
		'box-bg', 'box-bg-hover', 'box-border', 'divider',
		'page-bg', 'text', 'text-soft', 'text-muted', 'accent', 'accent-hover',
		'field-bg', 'field-border', 'selected-bg',
		'status-ok', 'status-working', 'status-off', 'status-failed',
	);

	/**
	 * The owner's design values as a :root rule, printed after the sheets so they win over tokens.css. A name outside the list or a value
	 * that is not a plain size, number or font list is left out. Empty when Bricks holds none.
	 */
	public static function design(): string {
		$vars = get_option( 'bricks_global_variables', array() );
		$css  = '';

		foreach ( is_array( $vars ) ? $vars : array() as $var ) {
			$name  = is_array( $var ) ? (string) ( $var['name'] ?? '' ) : '';
			$value = is_array( $var ) ? trim( (string) ( $var['value'] ?? '' ) ) : '';
			$token = 0 === strpos( $name, 'v2-' ) ? substr( $name, 3 ) : '';

			if ( in_array( $token, self::DESIGN_SIZES, true ) && preg_match( '/^\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|%)?$/D', $value ) ) {
				$css .= '--v2-' . $token . ':' . $value . ';';
			} elseif ( in_array( $token, self::DESIGN_FONTS, true ) && preg_match( '/^[A-Za-z0-9 ,"\'_-]{1,160}$/D', $value ) ) {
				$css .= '--v2-' . $token . ':' . $value . ';';
			} elseif ( in_array( $token, self::DESIGN_COLOURS, true ) && preg_match( '/^(?:#[0-9a-fA-F]{3,8}|var\((--fp9-[a-z0-9-]{1,30})\))$/D', $value, $m ) ) {
				// A reference to a palette variable Bricks does not hold would leave the button without a colour: the sheet's own value stays.
				if ( empty( $m[1] ) || false !== strpos( self::palette(), $m[1] . ':' ) ) {
					$css .= '--v2-' . $token . ':' . $value . ';';
				}
			}
		}

		return '' === $css ? '' : ':root{' . $css . '}';
	}

	/**
	 * Prints the page for a matching request and ends it.
	 */
	public static function serve(): void {
		$path  = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Matched against a fixed pattern below.
		$match = self::match( $path );

		if ( ! $match || ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		// WordPress may already have decided "not found" for this path: take its headers back.
		status_header( 200 );
		header_remove( 'Cache-Control' );
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header_remove( 'Last-Modified' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );

		// The addresses the menu leads to are kept by the page cache like any public page (12 hours). A deeper address (a server's
		// own page) holds the same bytes but is made of a customer's own slug: the page cache keeps it for a minute only, so typed
		// addresses cannot fill it.
		if ( '' !== $match['route'] && ! in_array( $match['route'], self::long_cached(), true ) ) {
			header( 'X-Accel-Expires: 60' );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes every value it prints.
		echo Lang::with( $match['lang'], static fn() => self::html( $match['lang'], $match['route'] ) );
		exit;
	}

	/**
	 * The lines the page shows until the engine has drawn the view's own frame (ui.frame in ui.js draws the same shapes): a page with
	 * a back link and tabs for a deeper address, a title and two blocks otherwise. Nothing about the visitor.
	 *
	 * @param int $depth Parts of the address below the base.
	 */
	private static function frame_html( int $depth ): string {
		$bar  = static fn( string $size ): string => '<i class="v2-bar is-' . $size . '"></i>';
		$rows = '<div class="v2-loading-rows">' . str_repeat( '<div class="v2-loading-row">' . $bar( 'long' ) . $bar( 'short' ) . $bar( 'mid' ) . '</div>', 3 ) . '</div>';
		if ( 0 === $depth ) {
			return '<div class="v2-page v2-frame" aria-hidden="true"><div class="v2-cols">' . str_repeat( '<section class="v2-section"><div class="v2-section__head">' . $bar( 'mid' ) . '</div>' . $rows . '</section>', 4 ) . '</div></div>';
		}

		$html = '<div class="v2-page v2-frame" aria-hidden="true"><header class="v2-header">';

		if ( $depth > 1 ) {
			$html .= '<p class="v2-header__back">' . $bar( 'short' ) . '</p>';
		}

		$html .= '<div class="v2-header__row"><div class="v2-header__id"><div class="v2-header__line">' . $bar( 'title' ) . '</div></div></div></header>';

		if ( $depth > 1 ) {
			$html .= '<div class="v2-tabs"><div class="v2-tabs__list">' . str_repeat( '<span class="v2-tabs__tab">' . $bar( 'short' ) . '</span>', 4 ) . '</div></div>';
		}

		return $html . str_repeat( '<section class="v2-section"><div class="v2-section__head">' . $bar( 'mid' ) . '</div>' . $rows . '</section>', $depth > 1 ? 2 : 1 ) . '</div>';
	}

	/**
	 * The document.
	 *
	 * @param string $code Language code.
	 */
	public static function html( string $code, string $route = '' ): string {
		$code    = Lang::code( $code );
		$base    = Lang::base_url( $code );
		$classic = Lang::classic_url( $code );
		$fonts   = trailingslashit( (string) wp_upload_dir( null, false )['baseurl'] ) . 'fp9/';
		$url     = static fn( string $file ): string => plugins_url( $file, BELTOFT_SERVICES_FILE );

		// Registered here and printed by name, so only these four files are on the page whatever else is enqueued.
		// A second call in one request (a test, a preview) prints the same page again.
		wp_styles()->done  = array_diff( wp_styles()->done, self::STYLES );
		$scripts = array( self::SCRIPT . 'api', self::SCRIPT . 'ui' );
		$files   = array();
		$lazy    = array();

		// The files of an area that named its segment are loaded by the engine when the area is opened; the others are on every page.
		foreach ( self::view_script_sources() as $source ) {
			if ( '' === $source['segment'] ) {
				$files[] = $source;
			} else {
				$lazy[ $source['segment'] ][] = add_query_arg( 'ver', rawurlencode( $source['version'] ), $source['url'] );
			}
		}

		foreach ( $files as $i => $file ) {
			$scripts[] = self::SCRIPT . 'view-' . $i;
		}

		$scripts[]         = self::SCRIPT . 'app';
		wp_scripts()->done = array_diff( wp_scripts()->done, $scripts );
		wp_register_style( 'beltoft-services-v2-account', $url( 'assets/account.css' ), array(), Assets::version( 'assets/account.css' ) );
		wp_register_style( 'beltoft-services-v2-tokens', $url( 'assets/v2/tokens.css' ), array( 'beltoft-services-v2-account' ), Assets::version( 'assets/v2/tokens.css' ) );
		wp_register_style( 'beltoft-services-v2-components', $url( 'assets/v2/components.css' ), array( 'beltoft-services-v2-tokens' ), Assets::version( 'assets/v2/components.css' ) );
		wp_register_style( 'beltoft-services-v2', $url( 'assets/v2/v2.css' ), array( 'beltoft-services-v2-components' ), Assets::version( 'assets/v2/v2.css' ) );
		wp_register_script( 'beltoft-services-v2-api', $url( 'assets/api.js' ), array(), Assets::version( 'assets/api.js' ), array( 'in_footer' => true ) );
		wp_register_script( 'beltoft-services-v2-ui', $url( 'assets/v2/ui.js' ), array( 'beltoft-services-v2-api' ), Assets::version( 'assets/v2/ui.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		// The scripts of the views, each after the one before it, and the engine last: a view registers itself before the engine starts.
		$before = self::SCRIPT . 'ui';

		foreach ( $files as $i => $file ) {
			wp_register_script( self::SCRIPT . 'view-' . $i, $file['url'], array( $before ), $file['version'], array( 'in_footer' => true, 'strategy' => 'defer' ) );
			$before = self::SCRIPT . 'view-' . $i;
		}

		wp_register_script( self::SCRIPT . 'app', $url( 'assets/v2/app.js' ), array( $before ), Assets::version( 'assets/v2/app.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$title   = __( 'My Account', 'beltoft-services' );
		$strings = array(
			'loading'  => __( 'Loading', 'beltoft-services' ),
			'failed'   => __( 'This page could not be loaded.', 'beltoft-services' ),
			'retry'    => __( 'Try again', 'beltoft-services' ),
			'classic'  => __( 'Open the current My Account', 'beltoft-services' ),
			'logout'   => __( 'Log out', 'beltoft-services' ),
			'menu'     => __( 'Menu', 'beltoft-services' ),
			'other_tab' => __( 'Open this tab in the current My Account', 'beltoft-services' ),
			'ok'       => __( 'OK', 'beltoft-services' ),
		);

		/**
		 * The words of the v2 dashboard's views that are not part of a view's data (headings of a list, column names): a view adds its
		 * own, under its own keys. The same for every visitor: the page is shared. The frame's own words cannot be replaced.
		 *
		 * @param array<string, string> $words Words so far.
		 */
		$strings = $strings + array_map( 'strval', array_filter( (array) apply_filters( 'beltoft_services_v2_strings', array() ), 'is_string' ) );

		ob_start();
		?>
<!doctype html>
<html lang="<?php echo esc_attr( $code ); ?>" data-build="<?php echo esc_attr( self::build() ); ?>" data-base="<?php echo esc_url( $base ); ?>" data-classic="<?php echo esc_url( $classic ); ?>" data-boot="<?php echo esc_url( admin_url( 'admin-ajax.php?action=' . Api::BOOT_ACTION ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="color-scheme" content="dark">
<title><?php echo esc_html( $title ); ?></title>
<link rel="preload" href="<?php echo esc_url( $fonts . 'Inter-400-latin.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<style>@font-face{font-family:Inter;font-style:normal;font-weight:100 900;font-display:swap;src:url("<?php echo esc_url( $fonts . 'Inter-400-latin.woff2' ); ?>") format("woff2")}@font-face{font-family:"Plus Jakarta Sans";font-style:normal;font-weight:200 800;font-display:swap;src:url("<?php echo esc_url( $fonts . 'PlusJakartaSans-500-latin.woff2' ); ?>") format("woff2")}</style>
<?php $palette = self::palette(); ?>
<?php if ( '' !== $palette ) : ?><style id="bs-v2-palette"><?php echo $palette; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from names and values that matched a strict pattern. ?></style><?php endif; ?>
<?php wp_print_styles( self::STYLES ); ?>
<?php $design = self::design(); ?>
<?php if ( '' !== $design ) : ?><style id="bs-v2-design"><?php echo $design; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from listed names and values that matched a strict pattern. ?></style><?php endif; ?>
</head>
<body class="bs-v2 woocommerce-account">
<a class="bs-v2__skip" href="#bs-v2-main"><?php esc_html_e( 'Skip to content', 'beltoft-services' ); ?></a>
<header class="bs-v2__bar">
	<a class="bs-v2__brand" href="<?php echo esc_url( home_url( '/' . $code . '/' ) ); ?>"><?php $logo = self::logo_url(); echo '' !== $logo ? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '">' : esc_html( get_bloginfo( 'name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the expression. ?></a>
	<span class="bs-v2__links"><?php foreach ( self::bar_links() as $bar_link ) : ?><a href="<?php echo esc_url( $bar_link['url'] ); ?>"><?php echo esc_html( $bar_link['label'] ); ?></a><?php endforeach; ?></span>
	<span class="bs-v2__who" id="bs-v2-who" hidden></span>
</header>
<div class="bs-v2__layout">
	<?php /* Below the breakpoint the menu is folded behind this button (the script keeps aria-expanded and the rail's data-open in step and fills in the area's name); on a wide screen the button is not shown. */ ?>
	<button type="button" class="bs-v2__menu" id="bs-v2-menu" aria-expanded="false" aria-controls="bs-v2-rail"><span class="bs-v2__menu-word"><?php echo esc_html( $strings['menu'] ); ?></span><span class="bs-v2__menu-here" id="bs-v2-menu-here"></span></button>
	<nav class="bs-v2__rail" id="bs-v2-rail" aria-label="<?php echo esc_attr( $title ); ?>">
		<?php foreach ( Router::menu() as $item ) : ?>
			<a href="<?php echo esc_url( $base . ( '' === $item['route'] ? '' : trailingslashit( $item['route'] ) ) ); ?>" data-v2 data-route="<?php echo esc_attr( $item['route'] ); ?>"<?php echo ! empty( $item['when'] ) ? ' data-when="' . esc_attr( (string) $item['when'] ) . '" hidden' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the expression. ?>><?php echo esc_html( $item['label'] ); ?></a>
		<?php endforeach; ?>
		<?php /* Log out carries a nonce of the customer: the shared page cannot hold it, so the link is empty here and the boot answer fills it in (app.js). */ ?>
		<a class="bs-v2__rail-logout" id="bs-v2-rail-logout" data-logout hidden><?php echo esc_html( $strings['logout'] ); ?></a>
		<a class="bs-v2__rail-other" href="<?php echo esc_url( $classic ); ?>"><?php echo esc_html( $strings['classic'] ); ?></a>
	</nav>
	<main class="bs-v2__main woocommerce-MyAccount-content" id="bs-v2-main" tabindex="-1" aria-live="polite" aria-busy="true">
		<h1 class="bs-v2__title" id="bs-v2-title" tabindex="-1"></h1>
		<div id="bs-v2-view">
			<?php echo self::frame_html( '' === $route ? 0 : count( explode( '/', $route ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup, no value. ?>
		</div>
		<noscript><p><?php esc_html_e( 'This page needs JavaScript.', 'beltoft-services' ); ?> <a href="<?php echo esc_url( $classic ); ?>"><?php echo esc_html( $strings['classic'] ); ?></a></p></noscript>
	</main>
</div>
<script type="application/json" id="bs-v2-lazy"><?php echo wp_json_encode( (object) $lazy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON in a script block. ?></script>
<script type="application/json" id="bs-v2-strings"><?php echo wp_json_encode( $strings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON in a script block. ?></script>
<?php wp_print_scripts( $scripts ); ?>
</body>
</html>
		<?php

		return (string) ob_get_clean();
	}
}

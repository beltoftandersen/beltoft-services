<?php
/**
 * The switch that puts the v2 dashboard on the address of the classic My Account (setting v2_takeover, default off).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * While the setting is off nothing here does anything: v2 stays on its own address and the classic My Account is untouched. While it is on:
 *
 * 1. /<lang>/<old v2 base>/... is redirected (302) to the same route at the account address.
 * 2. A logged-in navigation (GET or HEAD, no X-BS-Classic header, Sec-Fetch-Dest absent or document, only harmless query arguments) to a
 *    classic account endpoint is redirected (302) to the dashboard route the filter beltoft_services_v2_classic_route gives for the endpoint's
 *    KEY and value. An endpoint nobody answers for is left to WooCommerce.
 * 3. A visitor who is not logged in and opens a dashboard-only address under the account address is sent to the account address (the login
 *    page) with redirect_to set to what was asked for.
 * 4. Shell::serve() answers the rest of the dashboard's addresses (see serves()).
 *
 * Nothing here names a feature: which first segments are the dashboard's is asked of the views themselves (Router::views()).
 */
final class Takeover {

	/**
	 * The setting's key.
	 */
	public const SETTING = 'v2_takeover';

	/**
	 * The argument that asks for the classic page itself (a way to look at it while the dashboard is on; the dashboard links nowhere with it).
	 * It is not a harmless argument, so WooCommerce keeps such a request and the page is the classic one.
	 */
	public const STAY = 'bs_classic';

	/**
	 * The argument of a classic page the dashboard shows in a frame (the card form, the two-factor wizard): the theme prints that page
	 * without its own frame. It is not a harmless argument and the frame asks as a document inside another page (Sec-Fetch-Dest iframe), so
	 * it is never sent to the dashboard's page.
	 */
	public const EMBED = 'bs_embed';

	/**
	 * Query arguments that change nothing, so a link that carries them is still a page and not an action (tracking). A feature adds the
	 * arguments its order pages read on beltoft_services_v2_classic_query_keys. Any other argument (a nonce, an action, an order key, a
	 * return address) leaves the request to WooCommerce.
	 */
	private const HARMLESS = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'msclkid', 'lang' );

	/**
	 * Whether the dashboard is on the account address.
	 */
	public static function on(): bool {
		return 1 === (int) Settings::get( self::SETTING );
	}

	/**
	 * Hooks.
	 */
	public static function register(): void {
		// Before Shell::serve() (0): the redirects are decided first, then the shell answers what is left.
		add_action( 'template_redirect', array( __CLASS__, 'route' ), -1 );
	}

	/**
	 * Whether the request is a page navigation of a browser (not a script's fetch, not an embedded frame, not a download made by a script).
	 * A script of the dashboard that reads or posts a classic page sends X-BS-Classic, so it never depends on the browser's own headers.
	 */
	public static function navigation(): bool {
		if ( ! empty( $_SERVER['HTTP_X_BS_CLASSIC'] ) ) {
			return false;
		}

		$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? strtolower( trim( (string) $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared with fixed words.

		return '' === $dest || 'document' === $dest;
	}

	/**
	 * Whether the request is a GET or HEAD.
	 */
	public static function reading(): bool {
		return in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true );
	}

	/**
	 * The query arguments of the request.
	 *
	 * @return array<string, mixed>
	 */
	private static function query(): array {
		$args = array();

		wp_parse_str( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY ), $args ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only parsed.

		return $args;
	}

	/**
	 * Whether every argument is a harmless one (an empty query is).
	 *
	 * @param array<string, mixed> $args Arguments.
	 */
	public static function harmless( array $args ): bool {
		/**
		 * The query arguments a dashboard page may carry without being an action (the arguments the order pages read: a plan, an engine).
		 *
		 * @param array<int, string> $keys Names.
		 */
		$allowed = array_merge( self::HARMLESS, array_map( 'strval', (array) apply_filters( 'beltoft_services_v2_classic_query_keys', array() ) ) );

		foreach ( array_keys( $args ) as $key ) {
			if ( ! in_array( (string) $key, $allowed, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The language and the part of the path after the account address for a request path, or null when the path is not the account address's.
	 *
	 * @param string $path Request path.
	 * @return array{lang: string, rest: string, old: bool}|null
	 */
	public static function split( string $path ): ?array {
		foreach ( Lang::ALL as $code => $info ) {
			foreach ( array( false => $info['classic'], true => $info['base'] ) as $old => $base ) {
				if ( preg_match( '#^/' . $code . '/' . preg_quote( $base, '#' ) . '(?:/(.*))?$#', $path, $m ) ) {
					return array( 'lang' => $code, 'rest' => trim( (string) ( $m[1] ?? '' ), '/' ), 'old' => (bool) $old );
				}
			}
		}

		return null;
	}

	/**
	 * Whether a view of the dashboard takes a route (its first segment is one a view owns). The views are asked, so no list is kept here.
	 *
	 * @param string $route Route below the base.
	 */
	public static function owns( string $route ): bool {
		$segments = Router::segments( $route );

		if ( array() === $segments ) {
			return true;
		}

		foreach ( Router::views() as $view ) {
			if ( null !== $view->route( $segments ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether Shell::serve() answers this request (the dashboard on the account address): a logged-in navigation that reads, whose path is the
	 * base or a route a view owns, and whose query holds nothing but harmless arguments.
	 *
	 * @param array{lang: string, route: string} $match Result of Shell::match().
	 */
	public static function serves( array $match ): bool {
		return is_user_logged_in() && self::reading() && self::navigation() && self::harmless( self::query() ) && self::owns( $match['route'] );
	}

	/**
	 * The classic endpoint of the request: its key (the same in every language) and the value after it. array( '', '' ) when none.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function endpoint(): array {
		global $wp;

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->query || ! is_object( $wp ) ) {
			return array( '', '' );
		}

		foreach ( array_keys( WC()->query->get_query_vars() ) as $key ) {
			if ( isset( $wp->query_vars[ $key ] ) ) {
				return array( (string) $key, (string) $wp->query_vars[ $key ] );
			}
		}

		return array( '', '' );
	}

	/**
	 * Redirect decisions (see the class comment).
	 */
	public static function route(): void {
		if ( ! self::on() || ! self::reading() ) {
			return;
		}

		$path  = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Matched against fixed patterns.
		$split = self::split( $path );

		if ( ! $split ) {
			return;
		}

		$code = $split['lang'];
		$args = self::query();

		// 1. The old address of the dashboard: the same route at the account address, for everybody, whatever the query.
		if ( $split['old'] ) {
			$target = Lang::base_url( $code ) . ( '' === $split['rest'] ? '' : trailingslashit( $split['rest'] ) );

			$target .= self::query_string( $args );

			// 302: a browser keeps a 301 for good, and switching the setting off must bring the old address back.
			wp_safe_redirect( $target, 302 );
			exit;
		}

		if ( ! self::navigation() ) {
			return;
		}

		list( $key, $value ) = self::endpoint();

		if ( ! is_user_logged_in() ) {
			// 3. A dashboard-only address is not a WooCommerce page: the visitor is sent to the login page, which is the account address itself.
			if ( '' === $key && '' !== $split['rest'] && self::owns( $split['rest'] ) ) {
				$back = home_url( $path ) . ( array() === $args ? '' : '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) );

				wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $back ), Lang::base_url( $code ) ), 302 );
				exit;
			}

			return;
		}

		// 2. A classic endpoint leads to its page in the dashboard.
		if ( '' === $key || ! self::harmless( $args ) ) {
			return;
		}

		/**
		 * The dashboard's route for a classic account endpoint: each feature answers for its own endpoints (by the endpoint's KEY, which is the
		 * same in every language) and returns its route (no leading slash, as the dashboard's addresses), or '' when it does not know the
		 * endpoint or the value stands for nothing of this customer's.
		 *
		 * @param string $route The route so far ('').
		 * @param string $key   The endpoint's key.
		 * @param string $value The value after the endpoint (the address part after it).
		 * @param int    $user  The customer.
		 */
		$route = apply_filters( 'beltoft_services_v2_classic_route', '', $key, $value, get_current_user_id() );
		$route = is_string( $route ) ? trim( $route, '/' ) : '';

		if ( '' === $route || 1 !== preg_match( '#^[a-z0-9-]{1,80}(?:/[a-z0-9-]{1,80}){0,2}$#D', $route ) || ! self::owns( $route ) ) {
			return;
		}

		$target = Lang::base_url( $code ) . trailingslashit( $route );

		// Already there (the dashboard's own address of the page happens to be an endpoint too): the shell answers it.
		if ( strtolower( untrailingslashit( $path ) ) === strtolower( untrailingslashit( (string) wp_parse_url( $target, PHP_URL_PATH ) ) ) ) {
			return;
		}

		$target .= self::query_string( $args );

		wp_safe_redirect( $target, 302 );
		exit;
	}

	/**
	 * The query of a redirect: keys and values encoded (a key may hold "&" or "#"), only plain values.
	 *
	 * @param array<string,mixed> $args The request's query.
	 */
	private static function query_string( array $args ): string {
		$args = array_filter( $args, 'is_scalar' );

		return array() === $args ? '' : '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}
}

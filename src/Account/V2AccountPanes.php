<?php
/**
 * The panes of the Account details area in the v2 dashboard: the same facts the classic My Account pages print for the customer.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account;

use BeltoftServices\Account\V2\Lang;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Api\Reference;
use BeltoftServices\Api\Tokens;
use BeltoftServices\Mcp\Access;
use BeltoftServices\Mcp\Audit;
use BeltoftServices\Mcp\Endpoint;
use BeltoftServices\Oauth\Grants;
use BeltoftServices\StepUp;

defined( 'ABSPATH' ) || exit;

/**
 * build() facts hold the tab list, the addresses and words; live() facts are read on every request (the values of the form and every
 * nonce, the tokens and connected apps, which change without a write the cache sees). A secret is never here: a token is shown once, in
 * the reply to the classic post that made it, and the plugin keys stay on the classic page.
 */
final class V2AccountPanes {

	/**
	 * The tabs of the area and their classic addresses. Only what the customer has: Security with two-factor login, the Claude tab when the
	 * connector is on, Licenses and Downloads when there is something on them.
	 *
	 * @param int $user_id Customer.
	 * @return array<int, array{slug: string, title: string, classic: string, pane: bool}>
	 */
	public static function tabs( int $user_id ): array {
		$words = V2AccountWords::words();
		$edit  = self::url( 'edit-account' );
		$tabs  = array( array( 'slug' => 'details', 'title' => $words['acctDetails'], 'classic' => $edit, 'pane' => true ) );

		if ( null !== self::two_factor_url() ) {
			$tabs[] = array( 'slug' => 'security', 'title' => __( 'Security', 'beltoft-services' ), 'classic' => self::stay( (string) self::two_factor_url() ), 'pane' => true );
		}

		$tokens_url = self::post_url();
		$tabs[]     = array( 'slug' => 'api-tokens', 'title' => $words['acctTokens'], 'classic' => $tokens_url, 'pane' => true );

		if ( Access::enabled() ) {
			$tabs[] = array( 'slug' => 'claude', 'title' => $words['acctClaude'], 'classic' => $tokens_url, 'pane' => true );
		}

		if ( array() !== self::license_views( $user_id ) ) {
			$tabs[] = array( 'slug' => 'licenses', 'title' => $words['acctLicenses'], 'classic' => self::stay( self::licenses_url() ), 'pane' => true );
		}

		if ( array() !== self::downloads( $user_id ) ) {
			$tabs[] = array( 'slug' => 'downloads', 'title' => $words['acctDownloads'], 'classic' => self::url( 'downloads' ), 'pane' => true );
		}

		return $tabs;
	}

	/**
	 * The facts of the tabs that change only with a write.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function build( int $user_id ): array {
		$tabs  = self::tabs( $user_id );
		$slugs = array_column( $tabs, 'slug' );
		$user  = get_userdata( $user_id );
		$login = $user ? (string) $user->user_login : '';
		$base  = rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/' );
		$full  = __( 'Full access: also purchases, cancellations, password reveals and deletions, each confirmed in the chat first', 'beltoft-services' );
		$panes = array(
			'details'    => array(
				'url'       => self::url( 'edit-account' ),
				'languages' => array(
					array( 'code' => 'en', 'label' => 'English', 'url' => Lang::base_url( 'en' ) . 'account/' ),
					array( 'code' => 'da', 'label' => 'Dansk', 'url' => Lang::base_url( 'da' ) . 'account/' ),
				),
			),
			'api-tokens' => array(
				'url'      => self::post_url(),
				'field'    => ApiTokens::FIELD,
				'purpose'  => ApiTokens::PURPOSE,
				'max'      => Tokens::MAX,
				'scopes'   => array_merge(
					array_map( static fn( $value, $label ) => array( 'value' => (string) $value, 'label' => (string) $label ), array_keys( Tokens::scopes() ), array_values( Tokens::scopes() ) ),
					array( array( 'value' => Tokens::FULL, 'label' => $full ) )
				),
				'docs_url' => Reference::page_url(),
				'guide'    => '' === Reference::page_url() ? ApiTokens::guide( $login, $base ) : null,
			),
		);

		if ( in_array( 'security', $slugs, true ) ) {
			$panes['security'] = array( 'url' => self::stay( (string) self::two_factor_url() ) );
		}

		if ( in_array( 'claude', $slugs, true ) ) {
			$panes['claude'] = array(
				'url'     => self::post_url(),
				'field'   => ApiTokens::FIELD,
				'address' => Endpoint::url(),
				'command' => ApiTokens::command( Endpoint::url(), $login, '' ),
			);
		}

		if ( in_array( 'licenses', $slugs, true ) ) {
			$panes['licenses'] = array( 'url' => self::stay( self::licenses_url() ) );
		}

		if ( in_array( 'downloads', $slugs, true ) ) {
			$panes['downloads'] = array( 'url' => self::url( 'downloads' ) );
		}

		return array(
			'tabs'  => $tabs,
			'panes' => $panes,
			't'     => Text::common() + V2AccountWords::words(),
		);
	}

	/**
	 * What is read on every request: the form's values, the tokens, the connected apps, the nonces.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function live( int $user_id ): array {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return array();
		}

		$format = (string) get_option( 'date_format' );
		$date   = static fn( int $time ): string => $time > 0 ? wp_date( $format, $time ) : __( 'Never', 'beltoft-services' );
		$levels = Tokens::levels();
		$tokens = array();

		foreach ( Tokens::all( $user_id ) as $token ) {
			$tokens[] = array(
				'uuid'      => (string) $token['uuid'],
				'name'      => (string) $token['name'],
				'access'    => (string) ( $levels[ $token['scope'] ] ?? '' ),
				'created'   => $date( (int) $token['created'] ),
				'last_used' => $date( (int) $token['last_used'] ),
			);
		}

		$step = StepUp::ask( $user_id, ApiTokens::PURPOSE );
		$out  = array(
			'details'    => array(
				'values' => array(
					'first_name'   => (string) $user->first_name,
					'last_name'    => (string) $user->last_name,
					'display_name' => (string) $user->display_name,
					'email'        => (string) $user->user_email,
				),
				'nonce'  => wp_create_nonce( 'save_account_details' ),
			),
			'api-tokens' => array(
				'rows'       => $tokens,
				'can_create' => count( $tokens ) < Tokens::MAX,
				'nonce'      => wp_create_nonce( ApiTokens::NONCE ),
				'step'       => array( 'kind' => (string) $step['kind'], 'label' => (string) $step['label'], 'email' => (string) $step['email'] ),
			),
		);

		if ( Access::enabled() ) {
			$apps = array();

			foreach ( Grants::connections( $user_id ) as $app ) {
				$apps[] = array(
					'family'    => (string) $app['family'],
					'name'      => (string) $app['name'],
					'access'    => (string) ( $levels[ $app['scope'] ] ?? '' ),
					'stale'     => ! empty( $app['stale'] ),
					'connected' => $date( (int) $app['connected'] ),
					'last_used' => $date( (int) $app['last_used'] ),
				);
			}

			$audit = array();

			foreach ( array_slice( array_reverse( Audit::lines( $user_id ) ), 0, 20 ) as $line ) {
				$audit[] = Text::plain_text( wp_date( $format, (int) $line['at'] ) . ': ' . (string) $line['text'] );
			}

			$out['claude'] = array(
				'allowed' => Access::user_allowed( $user_id ),
				'apps'    => $apps,
				'audit'   => $audit,
				'nonce'   => $out['api-tokens']['nonce'],
			);
		}

		$rows = array();

		foreach ( self::license_views( $user_id ) as $view ) {
			$rows[] = array(
				'id'           => (int) $view['id'],
				'product'      => Text::plain_text( (string) $view['product'] ),
				'status'       => Text::plain_text( (string) $view['status_label'] ),
				'expiry'       => Text::plain_text( (string) $view['expiry'] ),
				'sites'        => $view['show_usage'] ? Text::plain_text( (string) $view['sites'] ) : '',
				'version'      => (string) $view['version'],
				'domains'      => array_map( 'strval', (array) $view['domains'] ),
				'can_download' => (bool) $view['can_download'],
				'download_url' => (string) $view['download_url'],
				'subscription' => (string) $view['subscription'],
				'nonce'        => wp_create_nonce( 'beltoft_licenses_free_site_' . (int) $view['id'] ),
			);
		}

		if ( $rows ) {
			$out['licenses'] = array( 'rows' => $rows );
		}

		$files = array();

		foreach ( self::downloads( $user_id ) as $file ) {
			$files[] = array(
				'product'   => Text::plain_text( (string) ( $file['product_name'] ?? '' ) ),
				'file'      => Text::plain_text( (string) ( $file['download_name'] ?? '' ) ),
				'remaining' => '' === (string) ( $file['downloads_remaining'] ?? '' ) ? '∞' : (string) $file['downloads_remaining'],
				'expires'   => ! empty( $file['access_expires'] ) ? wp_date( $format, (int) strtotime( (string) $file['access_expires'] ) ) : __( 'Never', 'beltoft-services' ),
				'url'       => (string) ( $file['download_url'] ?? '' ),
			);
		}

		if ( $files ) {
			$out['downloads'] = array( 'rows' => $files );
		}

		$out['notices'] = self::notices( $user_id );

		return $out;
	}

	/**
	 * The Support page: where the tickets are (the support plugin's own page) and the contact address.
	 *
	 * @return array<string, mixed>
	 */
	public static function support(): array {
		return array(
			'contact' => esc_url_raw( (string) apply_filters( 'beltoft_services_support_url', home_url( '/support/' ) ) ),
			't'       => Text::common() + V2AccountWords::words(),
		);
	}

	/**
	 * The address of the customer's tickets in the classic My Account, empty when the support plugin is not there for this customer.
	 *
	 * @param int $user_id Customer.
	 */
	public static function tickets_url( int $user_id ): string {
		$class = '\BeltoftZammadSupport\Account\Endpoint';
		$user  = get_userdata( $user_id );

		if ( ! $user || ! class_exists( $class ) || ! $class::user_may( $user ) ) {
			return '';
		}

		return $class::url();
	}

	/**
	 * The licenses that stay on the Licenses tab of beltoft-licenses (the plugin keys), as its own display values.
	 *
	 * @param int $user_id Customer.
	 * @return array<int, array<string, mixed>>
	 */
	public static function license_views( int $user_id ): array {
		if ( ! class_exists( '\BeltoftLicenses\Account\Endpoint' ) ) {
			return array();
		}

		$split = \BeltoftLicenses\Account\Endpoint::split( \BeltoftLicenses\Account\Endpoint::licenses_for_user( $user_id ) );

		return array_map( array( '\BeltoftLicenses\Account\View', 'license' ), (array) ( $split[''] ?? array() ) );
	}

	/**
	 * The downloads WooCommerce offers the customer (the classic Downloads page).
	 *
	 * @param int $user_id Customer.
	 * @return array<int, array<string, mixed>>
	 */
	public static function downloads( int $user_id ): array {
		return function_exists( 'wc_get_customer_available_downloads' ) ? array_values( (array) wc_get_customer_available_downloads( $user_id ) ) : array();
	}

	/**
	 * The notices the classic My Account prints above its content for this customer (a plugin or the theme adds them through the filter
	 * beltoft_services_v2_account_notices): plain data, text with an optional button (label and address). Read at every call.
	 *
	 * @param int $user_id Customer.
	 * @return array<int, array{text: string, label: string, url: string}>
	 */
	public static function notices( int $user_id ): array {
		$given = apply_filters( 'beltoft_services_v2_account_notices', array(), $user_id );
		$out   = array();

		foreach ( is_array( $given ) ? $given : array() as $row ) {
			$text = is_array( $row ) ? trim( wp_strip_all_tags( (string) ( $row['text'] ?? '' ) ) ) : '';

			if ( '' === $text ) {
				continue;
			}
			$url   = esc_url_raw( (string) ( $row['url'] ?? '' ) );
			$label = '' !== $url ? trim( wp_strip_all_tags( (string) ( $row['label'] ?? '' ) ) ) : '';

			$out[] = array( 'text' => $text, 'label' => $label, 'url' => '' !== $label ? $url : '' );
		}

		return $out;
	}

	/**
	 * The address of the two-factor login page of the theme (WP 2FA's own form), or null when this site has none.
	 */
	public static function two_factor_url(): ?string {
		if ( ! shortcode_exists( 'wp-2fa-setup-form' ) || ! function_exists( 'WC' ) || ! WC()->query || ! isset( WC()->query->get_query_vars()['security'] ) ) {
			return null;
		}

		return self::url( 'security' );
	}

	/**
	 * The classic address the token and connector forms are posted to: the page that prints them (the Security tab when the theme has one).
	 *
	 * @param string $fallback Endpoint to use when the Security tab does not carry the section.
	 */
	public static function post_url( string $fallback = 'edit-account' ): string {
		return ApiTokens::on_security_tab() && null !== self::two_factor_url() ? (string) self::two_factor_url() : self::url( $fallback );
	}

	/**
	 * The address of the licenses page of beltoft-licenses.
	 */
	public static function licenses_url(): string {
		return class_exists( '\BeltoftLicenses\Account\Endpoint' ) ? self::url( \BeltoftLicenses\Account\Endpoint::slug() ) : '';
	}

	/**
	 * The address of a classic page the dashboard still hands the customer to (two-factor set-up, the plugin keys): marked, so that on the
	 * account address the classic endpoint is not sent back to the dashboard's page that holds the link (Takeover leaves a marked address to WooCommerce).
	 *
	 * @param string $url Address.
	 */
	private static function stay( string $url ): string {
		return '' === $url || ! \BeltoftServices\Account\V2\Takeover::on() ? $url : add_query_arg( \BeltoftServices\Account\V2\Takeover::STAY, '1', $url );
	}

	/**
	 * A My Account endpoint's address.
	 *
	 * @param string $endpoint Endpoint.
	 */
	private static function url( string $endpoint ): string {
		return function_exists( 'wc_get_account_endpoint_url' ) ? (string) wc_get_account_endpoint_url( $endpoint ) : '';
	}
}

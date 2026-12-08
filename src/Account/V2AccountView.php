<?php
/**
 * The Account details area in the v2 dashboard: the customer's own details, security, API tokens, connected apps, plugin licenses,
 * downloads, and the way to the support tickets.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account;

use BeltoftServices\Account\V2\View;

defined( 'ABSPATH' ) || exit;

/**
 * Everything here is the logged-in customer's own: the user id is never taken from the request, and every write is the classic form post
 * (WooCommerce's account form, the token and connector forms of ApiTokens, the licenses form), which checks its own nonce and acts on the
 * logged-in user. Routes: account (all tabs in one answer, the tab is chosen in the browser) and support.
 */
final class V2AccountView implements View {

	/** The first part of the address of the area. */
	public const SEGMENT = 'account';

	/** The address of the support page. */
	public const SUPPORT = 'support';

	/**
	 * The tabs an address of the area can name (V2AccountPanes::tabs decides which of them a customer has).
	 */
	private const TABS = array( 'details', 'security', 'api-tokens', 'claude', 'licenses', 'downloads' );

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter(
			'beltoft_services_v2_views',
			static function ( $views ) {
				$views   = is_array( $views ) ? $views : array();
				$views[] = new self();

				return $views;
			},
			90
		);
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 65 );
		add_filter( 'beltoft_services_v2_strings', array( V2AccountWords::class, 'shell' ), 65 );
	}

	/**
	 * The scripts of the area: the decisions, then the view, then the other tabs. They use what the server page shares, so they come after it.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/account-logic.js', 'assets/v2/account.js', 'assets/v2/account-tabs.js' ) );
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the account endpoints: edit-account, the Security page, the plugin keys page and the
	 * downloads page. The tickets page is not answered (the support plugin keeps it).
	 *
	 * @param mixed $route Route so far.
	 * @param mixed $key   Endpoint key.
	 * @param mixed $value Value after the endpoint.
	 * @param mixed $user  Customer.
	 */
	public static function classic_route( $route, $key = '', $value = '', $user = 0 ): string {
		if ( '' !== (string) $route || '' !== trim( (string) $value, '/' ) ) {
			return (string) $route;
		}

		$key  = (string) $key;
		$tab  = '';
		$tabs = null;

		if ( 'edit-account' === $key ) {
			return self::SEGMENT;
		}

		if ( 'security' === $key ) {
			$tab = 'security';
		} elseif ( 'downloads' === $key ) {
			$tab = 'downloads';
		} elseif ( class_exists( '\BeltoftLicenses\Account\Endpoint' ) && \BeltoftLicenses\Account\Endpoint::slug() === $key ) {
			$tab = 'licenses';
		}

		if ( '' === $tab ) {
			return '';
		}

		// Only a tab the customer has (Security needs two-factor login, Licenses and Downloads need something on them).
		$tabs = array_column( V2AccountPanes::tabs( (int) $user ), 'slug' );

		// A tab the customer has not (no two-factor login, nothing to list) leads to the area's first page, never to the classic frame.
		return in_array( $tab, $tabs, true ) ? self::SEGMENT . '/' . $tab : self::SEGMENT;
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments ) {
			return null;
		}

		if ( self::SUPPORT === $segments[0] && 1 === count( $segments ) ) {
			return array( 'name' => 'account_support', 'arg' => '' );
		}

		// The area's address is account or account/<tab> and nothing deeper; the tab is one of the area's own (which of them the customer has is decided when it is drawn).
		if ( self::SEGMENT !== $segments[0] || count( $segments ) > 2 || ( 2 === count( $segments ) && ! in_array( $segments[1], self::TABS, true ) ) ) {
			return null;
		}

		return array( 'name' => 'account', 'arg' => '' );
	}

	/**
	 * The owner check, before the cache is asked: the answer is the logged-in customer's own and nobody else's.
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		return $user_id > 0 && $user_id === get_current_user_id();
	}

	/** @inheritDoc */
	public function menu(): array {
		return array(
			array( 'label' => __( 'Support', 'beltoft-services' ), 'route' => self::SUPPORT, 'order' => 880, 'icon' => 'M4 5h16v11H9l-5 4z' ),
			array( 'label' => __( 'Account details', 'beltoft-services' ), 'route' => self::SEGMENT, 'order' => 900, 'place' => 'foot' ),
		);
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		return 'account_support' === $name ? V2AccountPanes::support() : V2AccountPanes::build( $user_id );
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'account_support' === $name ) {
			return array( 'tickets' => V2AccountPanes::tickets_url( $user_id ) );
		}

		return V2AccountPanes::live( $user_id );
	}
}

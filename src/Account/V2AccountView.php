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

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments ) {
			return null;
		}

		if ( self::SUPPORT === $segments[0] && 1 === count( $segments ) ) {
			return array( 'name' => 'account_support', 'arg' => '' );
		}

		return self::SEGMENT === $segments[0] ? array( 'name' => 'account', 'arg' => '' ) : null;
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

<?php
/**
 * What the dashboard's boot call says about the customer besides who they are: the numbers beside the menu.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Account\MenuCounts;

defined( 'ABSPATH' ) || exit;

/**
 * The classic My Account shows the number of a customer's services on each menu item (MenuCounts, for the theme). The dashboard gets it from the boot call, the one call per page load that is
 * for this customer alone: the page itself is the same for everybody. A script draws each key under ui.part( 'boot.<key>' ).
 */
final class BootExtras {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_boot', array( __CLASS__, 'extras' ), 10, 2 );
	}

	/**
	 * The classic address part of every area that is a view of the dashboard, and the route it has here. Features answer the filter.
	 *
	 * @return array<string, string>
	 */
	public static function routes(): array {
		/**
		 * The areas that are views of the dashboard: the address part of the classic tab (its menu item) => the first segment of the
		 * dashboard's route. A feature that adds an area answers with its own.
		 *
		 * @param array<string, string> $routes Routes so far.
		 */
		$routes = apply_filters( 'beltoft_services_v2_service_routes', array() );

		$routes = is_array( $routes ) ? array_map( 'strval', $routes ) : array();

		// The address of a tab is translated with the page ("e-mail" for "email" in Danish): a line of the log has the translated address, so
		// the translated address part leads to the same route.
		if ( function_exists( 'wc_get_endpoint_url' ) && function_exists( 'wc_get_page_permalink' ) ) {
			$account = wc_get_page_permalink( 'myaccount' );

			foreach ( $routes as $slug => $route ) {
				$part = trim( (string) wp_parse_url( wc_get_endpoint_url( (string) $slug, '', $account ), PHP_URL_PATH ), '/' );
				$part = '' === $part ? '' : (string) substr( $part, (int) strrpos( $part, '/' ) + ( false === strrpos( $part, '/' ) ? 0 : 1 ) );

				if ( '' !== $part && ! isset( $routes[ $part ] ) ) {
					$routes[ $part ] = $route;
				}
			}
		}

		return $routes;
	}

	/**
	 * Answers beltoft_services_v2_boot: counts (dashboard route => number of services). The waiting shop notices are NOT told here: a classic page prints and clears its own (Flash::print), the v2 Billing area reads the ones of the classic page it follows, so a notice left in the session by some other request would only pop up on an unrelated page and in the wrong language.
	 *
	 * @param mixed $extras  Extras so far.
	 * @param mixed $user_id The customer.
	 * @return array<string, mixed>
	 */
	public static function extras( $extras, $user_id = 0 ): array {
		$extras = is_array( $extras ) ? $extras : array();
		$user   = (int) $user_id;

		if ( $user <= 0 || $user !== get_current_user_id() ) {
			return $extras;
		}

		$routes = self::routes();
		$counts = array();

		foreach ( MenuCounts::of( $user ) as $slug => $number ) {
			if ( isset( $routes[ $slug ] ) ) {
				$counts[ $routes[ $slug ] ] = ( $counts[ $routes[ $slug ] ] ?? 0 ) + (int) $number;
			}
		}

		$extras['counts'] = $counts;

		return $extras;
	}
}

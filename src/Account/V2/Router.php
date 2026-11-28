<?php
/**
 * Finds the view of a route and answers it: owner check, then the cache, then the live part.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

defined( 'ABSPATH' ) || exit;

/**
 * The one funnel for the REST route and the boot call, so both give the same answer and neither can skip the owner check.
 */
final class Router {

	/**
	 * The registered views, in registration order.
	 *
	 * @return array<int, View>
	 */
	public static function views(): array {
		/**
		 * Views of the v2 dashboard. A feature adds an object that implements BeltoftServices\Account\V2\View.
		 *
		 * @param array<int, View> $views Views.
		 */
		$views = apply_filters( 'beltoft_services_v2_views', array() );

		return array_values( array_filter( (array) $views, static fn( $view ) => $view instanceof View ) );
	}

	/**
	 * The route as segments: '/servers/web-01/' => array( 'servers', 'web-01' ); 'overview' and '' mean the overview.
	 *
	 * @param string $route Route text.
	 * @return array<int, string>
	 */
	public static function segments( string $route ): array {
		$route = trim( $route, '/' );

		if ( '' === $route || 'overview' === $route ) {
			return array();
		}

		$parts = array_values( array_filter( explode( '/', $route ), 'strlen' ) );

		foreach ( $parts as $i => $part ) {
			$parts[ $i ] = sanitize_title( $part );
		}

		return array_slice( $parts, 0, 4 );
	}

	/**
	 * The menu: every view's entries, by order.
	 *
	 * @return array<int, array{label: string, route: string, order: int}>
	 */
	public static function menu(): array {
		$items = array();

		foreach ( self::views() as $view ) {
			foreach ( $view->menu() as $item ) {
				$items[] = $item;
			}
		}

		usort( $items, static fn( $a, $b ) => $a['order'] <=> $b['order'] );

		return $items;
	}

	/**
	 * The answer for a customer and a route.
	 *
	 * @param int    $user_id Customer (the logged-in user; never taken from the request).
	 * @param string $route   Route text.
	 * @param string $lang    Language code from the list.
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function answer( int $user_id, string $route, string $lang ): array {
		if ( $user_id <= 0 ) {
			return array( 'status' => 401, 'body' => array( 'code' => 'beltoft_services_v2_login', 'message' => __( 'Please log in.', 'beltoft-services' ) ) );
		}

		$lang     = Lang::code( $lang );
		$segments = self::segments( $route );

		foreach ( self::views() as $view ) {
			$hit = $view->route( $segments );

			if ( null === $hit ) {
				continue;
			}

			return Lang::with(
				$lang,
				static function () use ( $view, $hit, $user_id, $lang, $segments ): array {
					// The same answer whether the service is someone else's, gone or paused (as Routes::guard).
					if ( ! $view->allowed( $user_id, $hit['name'], $hit['arg'] ) ) {
						return array( 'status' => 403, 'body' => array( 'code' => 'beltoft_services_forbidden', 'message' => __( 'This service is not available.', 'beltoft-services' ) ) );
					}

					$static = Cache::remember( $user_id, $hit['name'], $hit['arg'], $lang, static fn() => $view->build( $user_id, $hit['name'], $hit['arg'] ) );

					if ( null === $static ) {
						return array( 'status' => 404, 'body' => array( 'code' => 'beltoft_services_v2_missing', 'message' => __( 'This page is not available.', 'beltoft-services' ) ) );
					}

					return array(
						'status' => 200,
						'body'   => array(
							'route' => implode( '/', $segments ),
							'name'  => $hit['name'],
							'data'  => $static,
							'live'  => $view->live( $user_id, $hit['name'], $hit['arg'], $static ),
						),
					);
				}
			);
		}

		return array( 'status' => 404, 'body' => array( 'code' => 'beltoft_services_v2_missing', 'message' => __( 'This page is not available.', 'beltoft-services' ) ) );
	}
}

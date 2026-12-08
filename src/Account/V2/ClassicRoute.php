<?php
/**
 * Helpers a feature uses to answer beltoft_services_v2_classic_route: the dashboard's route for a classic address of a service area.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftLicenses\Licenses;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The classic address of a service is `<endpoint>/<slug or licence number>[/<tab>]`; the dashboard's is `<segment>/<its segment of the service>[/<tab>]`.
 * The helper names no feature: the feature passes its endpoint's service type, its segment and how it spells a service's segment.
 */
final class ClassicRoute {

	/**
	 * The route for the value after a service endpoint.
	 *
	 * @param string                $value      The endpoint's value ('' for the list).
	 * @param string                $type       Type of the service (Slugs: 'servers', 'email', an area's key name).
	 * @param string                $segment    First part of the area's routes.
	 * @param callable              $segment_of fn( array $license ): string, the service's own segment.
	 * @param int                   $user       The customer.
	 * @param array<string, string> $markers    Classic marker value => the route's second part (the pages that are not a service: 'new', 'add').
	 * @return string The route, or '' when the value stands for no service of this customer.
	 */
	public static function service( string $value, string $type, string $segment, callable $segment_of, int $user, array $markers = array() ): string {
		$parts = array_values( array_filter( explode( '/', trim( sanitize_text_field( $value ), '/' ) ), 'strlen' ) );

		if ( array() === $parts ) {
			return $segment;
		}

		$first = strtolower( $parts[0] );

		if ( isset( $markers[ $first ] ) ) {
			return 1 === count( $parts ) ? $segment . '/' . $markers[ $first ] : '';
		}

		$id = ctype_digit( $first ) ? (int) $first : Slugs::resolve( $first, $type );
		$id = $id > 0 ? $id : Slugs::resolve_plain( $first, $type );

		if ( $id <= 0 || $user <= 0 ) {
			return '';
		}

		$license  = Licenses::find( $id );
		$resource = Resource::for_license( $id );

		if ( ! is_array( $license ) || (int) ( $license['user_id'] ?? 0 ) !== $user || ! $resource || ! $resource->owned_by( $user ) || Slugs::type_of( $license ) !== $type ) {
			return '';
		}

		$own = (string) $segment_of( $license );
		$tab = isset( $parts[1] ) ? strtolower( (string) preg_replace( '/[^a-z0-9-]/i', '', $parts[1] ) ) : '';

		return '' === $own ? '' : $segment . '/' . $own . ( '' !== $tab ? '/' . $tab : '' );
	}
}

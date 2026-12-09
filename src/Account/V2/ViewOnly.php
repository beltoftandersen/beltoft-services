<?php
/**
 * The read only flag of a service page in the dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * A service held by the customer's verified e-mail address alone (the licence has no user) is listed and opened, as the classic list does,
 * but its page has nothing that acts: the classic page draws no buttons for it and every action route asks Resource::owned_by(). The flag is
 * part of the live answer, never of the cached one: it is a fact about this customer, read on every request.
 */
final class ViewOnly {

	/**
	 * The live key for a service page: array( 'read_only' => true ) when the customer sees the service without owning it, else nothing.
	 *
	 * @param Resource $resource Service.
	 * @param int      $user_id  Customer.
	 * @return array<string, bool>
	 */
	public static function of( Resource $resource, int $user_id ): array {
		return $resource->owned_by( $user_id ) ? array() : array( 'read_only' => true );
	}
}

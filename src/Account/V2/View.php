<?php
/**
 * One screen of the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

defined( 'ABSPATH' ) || exit;

/**
 * A view answers a route (the path below the dashboard's address, split at the slashes), builds the data that is the same for every
 * request of the customer (cached by Router, per customer) and the live part that is not (never cached). A feature registers its
 * views on the filter beltoft_services_v2_views; the core names none.
 */
interface View {

	/**
	 * The route this view answers.
	 *
	 * @param array<int, string> $segments Path segments below the dashboard base, for example array( 'servers', 'web-01' ).
	 * @return array{name: string, arg: string}|null Cache name and argument, or null when the route is not this view's.
	 */
	public function route( array $segments ): ?array;

	/**
	 * Whether the customer may see this route at all (the owner check; runs before the cache is asked).
	 *
	 * @param int    $user_id Customer.
	 * @param string $name    Name from route().
	 * @param string $arg     Argument from route().
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool;

	/**
	 * The data that is the same for every request of the customer until something is written. Plain arrays only.
	 *
	 * @param int    $user_id Customer.
	 * @param string $name    Name.
	 * @param string $arg     Argument.
	 * @return array<string, mixed>|null
	 */
	public function build( int $user_id, string $name, string $arg ): ?array;

	/**
	 * The values that change without a write (power, bars, progress, cost), read fresh on every request.
	 *
	 * @param int                  $user_id Customer.
	 * @param string               $name    Name.
	 * @param string               $arg     Argument.
	 * @param array<string, mixed> $static  What build() returned.
	 * @return array<string, mixed>
	 */
	public function live( int $user_id, string $name, string $arg, array $static ): array;

	/**
	 * Menu entries: array of label, route (path below the base, '' for the overview), order, and optionally `when`: a flag name. An entry
	 * with `when` is hidden in the shell and shown to the customers whose boot answer lists the flag (filter beltoft_services_v2_menu_flags).
	 * `icon` is the path data of the entry's picture (a 24 by 24 line drawing); `place` => 'foot' puts the entry with the customer's own
	 * lines under the menu instead of in it.
	 *
	 * @return array<int, array{label: string, route: string, order: int, when?: string, icon?: string, place?: string}>
	 */
	public function menu(): array;
}

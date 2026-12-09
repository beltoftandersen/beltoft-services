<?php
/**
 * The Servers tab of My Account: the list, and one page per server with its own tabs.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftLicenses\Licenses;
use BeltoftServices\Drivers\Registry;
use BeltoftServices\Product;
use BeltoftServices\Progress;
use BeltoftServices\Proxmox\Disk\DiskDriver;
use BeltoftServices\Proxmox\Vm\GuestDisk;
use BeltoftServices\Proxmox\Vm\Operations;
use BeltoftServices\Proxmox\Vm\OsField;
use BeltoftServices\Proxmox\Snapshot\SnapshotDriver;
use BeltoftServices\Proxmox\Vm\VmRecords;
use BeltoftServices\Resource;
use BeltoftServices\Proxmox\Vm\ProxmoxDriver;
use BeltoftServices\Account\Panel;
use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;

defined( 'ABSPATH' ) || exit;

/**
 * Beltoft Licenses prints one card per license on the Servers tab (My Account, endpoint `vps`).
 * This class takes over that one template call (WooCommerce's wc_get_template filter) and prints
 * instead:
 *
 *  - `/my-account/vps/`: one row per server (name, address, state, renewal and the CPU, memory
 *    and disk bars from the status the 15-minute power job already kept; no Proxmox call);
 *  - `/my-account/vps/<license id>/` and `/my-account/vps/<license id>/<tab>/`: the server's page.
 *    The tab is one of snapshots, backups, disks, access and reinstall; anything else is the
 *    overview. Every tab has its own address, so a link in an email or the Back button opens the
 *    right one. The page is the service panel in its page layout (see Panel::render()).
 *
 * An extra disk or a snapshot pack whose server is in the list is not printed on the list: it lives
 * on the server's Disks and Snapshots tabs, and its own address (/vps/<its license id>/) redirects
 * there (see redirect()). One without a server in the list is printed as a plain card below the rows,
 * and any other license on the tab with the default card. The id must be one of the customer's own
 * server licenses: any other value shows the list with a notice.
 */
final class Servers {



	/**
	 * The default licenses template, kept while this class prints the list.
	 *
	 * @var string
	 */
	private static $default = '';

	/**
	 * Hooks.
	 */
	/**
	 * Kept for code outside this plugin (the theme's account shell, other plugins): these moved to ServerLinks.
	 */
	public const TABS      = ServerLinks::TABS;
	public const NEW_VALUE = ServerLinks::NEW_VALUE;

	/** @see ServerLinks::tabs() */
	public static function tabs(): array {
		return ServerLinks::tabs();
	}

	/** @see ServerLinks::slug() */
	public static function slug(): string {
		return ServerLinks::slug();
	}

	/**
	 * @see ServerLinks::url()
	 *
	 * @param array<string, mixed> $license License.
	 * @param string               $tab     Tab.
	 */
	public static function url( array $license, string $tab = '' ): string {
		return ServerLinks::url( $license, $tab );
	}

	/**
	 * @see ServerLinks::url_new()
	 *
	 * @param int $plan Plan.
	 */
	public static function url_new( int $plan = 0 ): string {
		return ServerLinks::url_new( $plan );
	}

	/** @see ServerLinks::is_new() */
	public static function is_new(): bool {
		return ServerLinks::is_new();
	}

	/** @see ServerLinks::page() */
	public static function page(): ?array {
		return ServerLinks::page();
	}

	/** @see ServerLinks::requested() */
	public static function requested(): array {
		return ServerLinks::requested();
	}

	/**
	 * @see ServerLinks::renewal()
	 *
	 * @param array<string, mixed> $license License.
	 */
	public static function renewal( array $license ): string {
		return ServerLinks::renewal( $license );
	}

	public static function register(): void {
		add_filter( 'wc_get_template', array( __CLASS__, 'template' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ) );
	}

	/**
	 * The "Create a server" button: the New server page when a server product is published; none otherwise.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function buttons(): array {
		$url = '' !== ServiceArea::product_url( array( ProxmoxDriver::ID ) ) ? ServerLinks::url_new() : '';

		return '' === $url ? array() : array(
			array(
				'label' => __( 'Create a server', 'beltoft-services' ),
				'url'   => $url,
			),
		);
	}

	/**
	 * Listener of wc_get_template: the licenses template on the Servers tab becomes the list or the page.
	 *
	 * @param mixed $located  Path of the template WooCommerce found.
	 * @param mixed $name     Template name.
	 * @param mixed $args     Template arguments.
	 * @return mixed
	 */
	public static function template( $located, $name = '', $args = array() ) {
		if ( 'myaccount/licenses.php' !== $name || ! is_array( $args ) || ! isset( $args['licenses'] ) || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( ServerLinks::slug() ) ) {
			return $located;
		}

		self::$default = is_string( $located ) ? $located : '';

		return wc_locate_template( 'servers.php', 'beltoft-services/account/', BELTOFT_SERVICES_PATH . 'templates/account/' );
	}

	/**
	 * Prints the Servers tab for the licenses the customer has on it. Called by the template.
	 *
	 * @param array<int, array<string, mixed>> $views     Display values of the licenses on the tab (BeltoftLicenses View::license()).
	 * @param string                           $empty     Text for an empty tab.
	 */
	public static function render( array $views, string $empty = '' ): void {
		if ( ServerLinks::is_new() ) {
			ServerPicker::render();

			return;
		}

		$sorted    = self::sort( $views );
		$servers   = $sorted['servers'];
		$resources = $sorted['resources'];
		$others    = $sorted['others'];
		$gone      = $sorted['gone'];

		$asked = ServerLinks::requested();

		if ( $asked['id'] > 0 && isset( $servers[ $asked['id'] ] ) ) {
			self::detail( $servers[ $asked['id'] ], $asked['tab'], $resources[ $asked['id'] ] ?? null );

			return;
		}

		if ( $asked['id'] > 0 && isset( $gone[ $asked['id'] ] ) ) {
			echo '<div class="beltoft-services-server"><p class="beltoft-services-server__back"><a href="' . esc_url( self::url_list() ) . '">&lsaquo; ' . esc_html__( 'All servers', 'beltoft-services' ) . '</a></p>';
			echo '<p class="beltoft-services-notice" role="status">' . esc_html__( 'This server was deleted.', 'beltoft-services' ) . '</p></div>';

			return;
		}

		if ( $asked['id'] > 0 || Slugs::unknown( Slugs::parse( ServerLinks::slug(), 'servers' ) ) ) {
			echo '<p class="beltoft-services-notice" role="status">' . esc_html__( 'That server was not found. Here are your servers.', 'beltoft-services' ) . '</p>';
		}

		self::list( $servers, $others, $empty, $resources );
	}

	/**
	 * What the Servers tab lists for the license views: the servers that are not deleted, their resources, the other licenses
	 * (add-ons whose server is not in the list, and anything else on the tab) and the deleted servers, by license id. The one
	 * rule of the list (render()) and of the menu count (MenuCounts).
	 *
	 * @param array<int, array<string, mixed>> $views License views (each has a 'license' row and an 'id').
	 * @return array{servers: array<int, array<string, mixed>>, resources: array<int, Resource>, others: array<int, array<string, mixed>>, gone: array<int, array<string, mixed>>}
	 */
	public static function sort( array $views ): array {
		$servers   = array();
		$resources = array();
		$others    = array();
		$gone      = array();

		// One query for the live resources of the whole list (a no-op while the request memo is off).
		Resource::preload( array_map( static fn( $view ) => is_array( $view ) && isset( $view['license']['id'] ) ? (int) $view['license']['id'] : 0, $views ) );

		foreach ( $views as $view ) {
			if ( is_array( $view ) && isset( $view['license'] ) && self::is_server( $view['license'] ) ) {
				$id = (int) ( $view['id'] ?? $view['license']['id'] );

				// One lookup per server: the rows and the page take the resource from here.
				$resource = Resource::for_license( (int) $view['license']['id'] );

				if ( Resource::gone( $resource ) ) {
					// Deleted: never listed as a live server; its own address says so.
					$gone[ $id ] = $view;
					continue;
				}

				$servers[ $id ]   = $view;
				$resources[ $id ] = $resource;
			} elseif ( is_array( $view ) && isset( $view['license'] ) && ServiceArea::ended_and_gone( $view['license'], Resource::for_license( (int) $view['license']['id'] ) ) ) {
				// An ended add-on with no live service (an expired disk or snapshot pack) is history, not a row.
				continue;
			} elseif ( is_array( $view ) && isset( $view['license'] ) && self::closed_add_on( (int) $view['license']['id'] ) ) {
				// An add-on whose own service was closed (its parent was deleted) is not a server to list, whatever its licence says.
				continue;
			} else {
				$others[] = $view;
			}
		}

		// An add-on whose server is in the list is shown on that server's page, not here.
		$others = array_values(
			array_filter(
				$others,
				static function ( $view ) use ( $servers ): bool {
					$parent = self::parent_of( $view );

					if ( null === $parent ) {
						return true;
					}

					// An IPv4 address is shown on the page of its server or database, never as a row of this list.
					if ( \BeltoftServices\Proxmox\Ipv4\Ipv4Driver::ID === (string) $parent['resource']->get( 'driver' ) ) {
						return false;
					}

					// A managed service of a database is shown on the database's page (the Servers list holds servers only).
					if ( \BeltoftServices\Proxmox\Managed\ManagedDriver::ID === (string) $parent['resource']->get( 'driver' ) ) {
						$of = \BeltoftServices\Proxmox\Managed\ManagedMeta::server_of( $parent['resource'] );

						if ( $of && \BeltoftServices\Proxmox\Managed\ManagedMeta::is_database( $of ) ) {
							return false;
						}
					}

					if ( 0 === $parent['license_id'] ) {
						return true;
					}

					if ( isset( $servers[ $parent['license_id'] ] ) ) {
						return false;
					}

					return true;
				}
			)
		);

		return array(
			'servers'   => $servers,
			'resources' => $resources,
			'others'    => $others,
			'gone'      => $gone,
		);
	}

	/**
	 * Is it the licence of an add-on (disk, snapshot pack, app licence, managed, IPv4) with no live service, its last one closed?
	 *
	 * @param int $license_id Licence id.
	 */
	private static function closed_add_on( int $license_id ): bool {
		if ( $license_id < 1 || Resource::for_license( $license_id ) ) {
			return false;
		}

		$closed = Resource::latest_closed( array( $license_id ) )[ $license_id ] ?? null;

		return null !== $closed && in_array( (string) $closed->get( 'driver' ), \BeltoftServices\Proxmox\Addon\Addon::driver_ids(), true );
	}

	/**
	 * What an extra disk or a snapshot pack is, from its view (see parent_of_license()); null for any other license.
	 *
	 * @param mixed $view License view.
	 * @return array{license_id: int, tab: string, resource: Resource}|null
	 */
	private static function parent_of( $view ): ?array {
		if ( ! is_array( $view ) || empty( $view['license']['id'] ) ) {
			return null;
		}

		return self::parent_of_license( (int) $view['license']['id'] );
	}

	/**
	 * What an extra disk or a snapshot pack license is: the license id of its server (0 when none is linked), the tab it
	 * lives on, and its resource. Null for any other license.
	 *
	 * @param int $license_id Add-on license id.
	 * @return array{license_id: int, tab: string, resource: Resource}|null
	 */
	public static function parent_of_license( int $license_id ): ?array {
		$resource = Resource::for_license( $license_id );

		if ( ! $resource ) {
			return null;
		}

		$driver = (string) $resource->get( 'driver' );

		if ( DiskDriver::ID !== $driver && SnapshotDriver::ID !== $driver && \BeltoftServices\Apps\AppLicenceDriver::ID !== $driver && \BeltoftServices\Proxmox\Managed\ManagedDriver::ID !== $driver && \BeltoftServices\Proxmox\Ipv4\Ipv4Driver::ID !== $driver ) {
			return null;
		}

		return array(
			'license_id' => max( 0, (int) $resource->get( 'server_license' ) ),
			'tab'        => DiskDriver::ID === $driver ? 'disks' : ( SnapshotDriver::ID === $driver ? 'snapshots' : ( \BeltoftServices\Proxmox\Managed\ManagedDriver::ID === $driver || \BeltoftServices\Proxmox\Ipv4\Ipv4Driver::ID === $driver ? '' : \BeltoftServices\Apps\AppTab::SLUG ) ),
			'resource'   => $resource,
		);
	}

	/**
	 * Early on a My Account address: the page of an extra disk or a snapshot pack (its own license id) goes to the
	 * server's Disks or Snapshots tab.
	 */
	public static function redirect(): void {
		$target = self::redirect_target();

		if ( '' !== $target ) {
			wp_safe_redirect( $target );
			exit;
		}

		// A server's page by license id goes to its slug address.
		$target = Slugs::redirect_target( ServerLinks::slug(), 'servers', array( ServerLinks::class, 'url' ) );

		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/**
	 * Where the requested address should go instead, or '' when it stays. Only for the customer's own add-on and the
	 * server it is on.
	 */
	public static function redirect_target(): string {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( ServerLinks::slug() ) || ! is_user_logged_in() ) {
			return '';
		}

		$asked = ServerLinks::requested();

		if ( $asked['id'] < 1 ) {
			return '';
		}

		$addon = Licenses::find( $asked['id'] );

		if ( ! $addon || (int) ( $addon['user_id'] ?? 0 ) !== get_current_user_id() ) {
			return '';
		}

		$parent = self::parent_of_license( $asked['id'] );
		$server = $parent && $parent['license_id'] > 0 ? Licenses::find( $parent['license_id'] ) : null;

		if ( ! $parent || ! $server || (int) ( $server['user_id'] ?? 0 ) !== get_current_user_id() || ! self::is_server( $server ) ) {
			return '';
		}

		$anchor = 'disks' === $parent['tab'] ? '#' . \BeltoftServices\Proxmox\Disk\DiskGuide::anchor( $parent['resource']->id() ) : '';

		return ServerLinks::url( $server, $parent['tab'] ) . $anchor;
	}

	/**
	 * Is the license a server (a virtual machine), not an extra disk or a snapshot pack?
	 *
	 * @param mixed $license License row.
	 */
	public static function is_server( $license ): bool {
		if ( ! is_array( $license ) || empty( $license['id'] ) ) {
			return false;
		}

		$driver = Product::driver_for( (int) ( $license['product_id'] ?? 0 ) );

		return $driver && 'vm' === $driver->kind();
	}

	/**
	 * The list: rows, then the cards of anything else on the tab.
	 *
	 * @param array<int, array<string, mixed>> $servers Views of the server licenses.
	 * @param array<int, array<string, mixed>> $others  Views of the other licenses on the tab.
	 * @param string                           $empty   Text for an empty tab.
	 * @param array<int, Resource>             $resources Resources of the servers, by license view id.
	 */
	private static function list( array $servers, array $others, string $empty, array $resources = array() ): void {
		$rows    = self::rows( $servers, $resources );
		$buttons = self::buttons();

		if ( $rows ) {
			ServiceArea::actions( $buttons, false );
			\BeltoftServices\Monitoring\LiveUsage::enqueue();
			include self::file( 'servers-list.php' );
		}

		$addons = array();
		$rest   = array();

		foreach ( $others as $other ) {
			// An add-on whose server is gone (an ended disk or snapshot pack) is a compact row like the others, not a
			// full license box: its state, and the subscription link.
			$card = self::addon_card( $other ) ?? self::ended_card( $other );

			if ( $card ) {
				$addons[] = $card;
			} else {
				$rest[] = $other;
			}
		}

		if ( $addons ) {
			$joined = (bool) $rows;

			include self::file( 'addons.php' );
		}

		$others = $rest;

		if ( $others && '' !== self::$default && is_readable( self::$default ) ) {
			$licenses    = $others;
			$account_url = wc_get_account_endpoint_url( ServerLinks::slug() );
			$empty       = '';
			include self::$default;
		} elseif ( ! $rows && ! $others && ! $addons ) {
			echo '<p class="beltoft-licenses__empty">' . esc_html( '' !== $empty ? $empty : __( 'You have no servers yet.', 'beltoft-services' ) ) . '</p>';
			ServiceArea::actions( $buttons, true );
		}
	}

	/**
	 * One server's page.
	 *
	 * @param array<string, mixed> $view License view.
	 * @param string               $tab  Requested tab.
	 * @param Resource|null        $resource The server's resource, when already loaded.
	 */
	private static function detail( array $view, string $tab, ?Resource $resource = null ): void {
		ServerLinks::set_page( array(
			'license'  => $view['license'],
			'tab'      => $tab,
			'resource' => $resource,
		) );

		try {
			$list = self::url_list();
			include self::file( 'server.php' );
		} finally {
			ServerLinks::set_page( null );
		}
	}

	/**
	 * The address of the list.
	 */
	public static function url_list(): string {
		return function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( ServerLinks::slug() ) : '';
	}

	/**
	 * A template of this plugin, or the theme's copy of it.
	 *
	 * @param string $name File name in templates/account.
	 */
	private static function file( string $name ): string {
		return wc_locate_template( $name, 'beltoft-services/account/', BELTOFT_SERVICES_PATH . 'templates/account/' );
	}

	/**
	 * The rows of the list: plain values, ready to print. Reads only what the site already holds
	 * (resource meta, the cached status, the guest disk reading, the subscription): no Proxmox call.
	 *
	 * @param array<int, array<string, mixed>> $views     License views of servers.
	 * @param array<int, Resource>             $resources Resources already loaded, by license view id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $views, array $resources = array() ): array {
		$rows = array();

		foreach ( $views as $view ) {
			$license  = $view['license'];
			$resource = $resources[ (int) ( $view['id'] ?? 0 ) ] ?? Resource::for_license( (int) $license['id'] );

			if ( Resource::gone( $resource ) ) {
				continue;
			}

			$rows[] = self::row( $view, $license, $resource );
		}

		return $rows;
	}

	/**
	 * The values of a row that change without a write to the resource: the state word and its tone (the power the job cached, a
	 * running operation, an app that is not done), the CPU, memory and disk bars and the quarantine note. Reads only what the site
	 * already holds, no Proxmox call. The v2 dashboard keeps these out of its cache and asks for them on every request.
	 *
	 * @param Resource $resource Resource.
	 * @return array{state: string, tone: string, note: string, bars: array<int, array<string, mixed>>}
	 */
	public static function live( Resource $resource ): array {
		$state  = (string) $resource->get( 'state' );
		$group  = Panel::group( $state, $resource );
		$status = Operations::cached_status( $resource->id() );
		$power  = null === $status ? '' : (string) $status['power'];
		$busy   = (bool) Progress::build( $resource )['active'];

		$app   = $resource->on_hold() ? '' : \BeltoftServices\Apps\AppProgress::line( $resource );
		$short = '';

		if ( '' !== $app ) {
			// The server is up but its app is not done: the row says so, never "Running" or "Ready".
			$text  = $app;
			$short = \BeltoftServices\Apps\AppProgress::short( $resource );
			$tone  = 'failed' === \BeltoftServices\Apps\AppProgress::state( $resource ) ? 'bad' : 'busy';
		} elseif ( $busy ) {
			$text = __( 'Working', 'beltoft-services' );
			$tone = 'busy';
		} elseif ( 'ready' === $group && ! $resource->on_hold() && 'running' === $power ) {
			$text = __( 'Running', 'beltoft-services' );
			$tone = 'ok';
		} elseif ( 'ready' === $group && ! $resource->on_hold() && 'stopped' === $power ) {
			$text = __( 'Stopped', 'beltoft-services' );
			$tone = 'off';
		} else {
			$text = Panel::label( $state, $resource );
			$tone = $resource->on_hold() || 'failed' === $group ? 'bad' : ( 'ready' === $group ? 'ok' : ( 'getting-ready' === $group ? 'busy' : 'off' ) );
		}

		$bars = array();

		if ( 'ready' === $group && ! $busy && null !== $status && 'running' === $power ) {
			$bars[] = array(
				'key'     => 'cpu',
				'label'   => __( 'CPU', 'beltoft-services' ),
				'percent' => max( 0, min( 100, (int) round( (float) $status['cpu'] * 100 ) ) ),
			);

			// Only the guest's own figure (MemAvailable); PVE counts page cache as used, so there is no fallback. The bar is always
			// there for a running server: the newest reading, "…" while the first one is on its way, "–" and a hint without the agent.
			$memory = \BeltoftServices\Monitoring\GuestMemory::view( $resource->id() );

			$bars[] = array(
				'key'     => 'mem',
				'label'   => __( 'Memory', 'beltoft-services' ),
				'percent' => (int) $memory['percent'],
				'state'   => $memory['state'],
				'text'    => 'ok' === $memory['state'] ? '' : ( 'no_agent' === $memory['state'] ? "\u{2013}" : "\u{2026}" ),
				// The list shows the percent only (owner 2026-11-15); GB figures are in the server's monitoring. The hint stays.
				'sub'     => 'no_agent' === $memory['state'] ? \BeltoftServices\Monitoring\GuestMemory::agent_hint() : '',
			);

			$disk = GuestDisk::cached( $resource );

			$bars[] = array(
				'key'     => 'disk',
				'label'   => __( 'Disk', 'beltoft-services' ),
				'percent' => null !== $disk ? max( 0, min( 100, (int) round( $disk['used'] / $disk['total'] * 100 ) ) ) : null,
			);
		}

		return array(
			'state' => $text,
			'short' => $short,
			'tone'  => $tone,
			'note'  => \BeltoftServices\Proxmox\Network\Quarantine::active( $resource ) ? __( 'Outgoing internet traffic is blocked', 'beltoft-services' ) : '',
			'bars'  => $bars,
		);
	}

	/**
	 * One row.
	 *
	 * @param array<string, mixed> $view     License view.
	 * @param array<string, mixed> $license  License row.
	 * @param Resource             $resource Resource.
	 * @return array<string, mixed>
	 */
	private static function row( array $view, array $license, Resource $resource ): array {
		$live  = self::live( $resource );
		$ip    = (string) $resource->get( 'ip' );
		$title = (string) ( $view['product'] ?? '' );
		$kind  = \BeltoftLicenses\Account\View::product_name( $license );

		$parts = array();

		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts[] = $ip;
		} elseif ( '' !== \BeltoftServices\Proxmox\Vm\Panels::ip6( $resource ) ) {
			// A server with IPv6 only is known by its IPv6 address.
			$parts[] = \BeltoftServices\Proxmox\Vm\Panels::ip6( $resource );
		}

		if ( '' !== $kind && $kind !== $title ) {
			$parts[] = $kind;
		}

		$os = self::os_label( $resource );

		if ( '' !== $os ) {
			$parts[] = $os;
		}

		return array(
			'id'      => $resource->id(),
			'url'     => ServerLinks::url( $license ),
			'name'    => $title,
			'details' => implode( ', ', $parts ),
			'state'   => $live['state'],
			'tone'    => $live['tone'],
			'renews'  => ServerLinks::renewal( $license ),
			'note'    => $live['note'],
			'bars'    => $live['bars'],
		);
	}

	/**
	 * A plain card for an extra disk or a snapshot pack whose server is not in the list: its name, a status in plain
	 * text and what its driver prints. Null for anything else.
	 *
	 * @param mixed $view License view.
	 * @return array{name: string, state: string, body: string}|null
	 */
	private static function addon_card( $view ): ?array {
		$parent = self::parent_of( $view );

		if ( ! $parent ) {
			return null;
		}

		$resource = $parent['resource'];
		$license  = $view['license'];
		$driver   = Registry::get( (string) $resource->get( 'driver' ) );
		$owner    = ! empty( $license['user_id'] ) && (int) $license['user_id'] === get_current_user_id();
		$body     = '';

		if ( $driver && $owner ) {
			ob_start();
			$driver->render_account( $resource );
			$body = (string) ob_get_clean();
		}

		return array(
			'name'  => (string) ( $view['product'] ?? '' ),
			// A kept app licence has no server: it says so, not "Ready" (its text says until when).
			'state' => \BeltoftServices\Apps\AppLicenceKeep::kept( $resource ) ? __( 'Kept', 'beltoft-services' ) : Panel::label( (string) $resource->get( 'state' ), $resource ),
			'body'  => $body,
		);
	}

	/**
	 * What the v2 list says about a license on the tab that is no server (the same ones the classic list prints as cards and the menu
	 * counts): its name, its state, a line of text (a kept app license: paid until, and that it can be used on a new server) and whether
	 * the New server button belongs with it. Plain text, no HTML.
	 *
	 * @param mixed $view License view.
	 * @return array{name: string, state: string, text: string, reusable: bool}|null
	 */
	public static function other_note( $view ): ?array {
		$parent = self::parent_of( $view );

		if ( $parent ) {
			$resource = $parent['resource'];
			$kept     = \BeltoftServices\Apps\AppLicenceKeep::kept( $resource );

			return array(
				'name'     => (string) ( $view['product'] ?? '' ),
				'state'    => $kept ? __( 'Kept', 'beltoft-services' ) : Panel::label( (string) $resource->get( 'state' ), $resource ),
				'text'     => $kept ? \BeltoftServices\Apps\AppLicenceKeep::kept_text( $resource ) : '',
				'reusable' => $kept && \BeltoftServices\Apps\AppLicenceKeep::reusable( $resource ),
			);
		}

		$card = self::ended_card( $view );

		return $card ? array( 'name' => $card['name'], 'state' => $card['state'], 'text' => '', 'reusable' => false ) : null;
	}

	/**
	 * A compact row for a license on this tab that has no server to sit under (an ended add-on): its name, its
	 * state (with the date when the license gives one) and the subscription link.
	 *
	 * @param mixed $view License view.
	 * @return array{name: string, state: string, body: string}|null
	 */
	private static function ended_card( $view ): ?array {
		if ( ! is_array( $view ) || '' === (string) ( $view['product'] ?? '' ) ) {
			return null;
		}

		$label  = (string) ( $view['status_label'] ?? '' );
		$expiry = trim( (string) ( $view['expiry'] ?? '' ) );
		$state  = '' !== $label && 0 === strpos( $expiry, $label ) ? $expiry : $label;
		$url    = (string) ( $view['subscription'] ?? '' );

		return array(
			'name'  => (string) $view['product'],
			'state' => $state,
			'body'  => '' !== $url ? '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Manage subscription', 'beltoft-services' ) . '</a></p>' : '',
		);
	}

	/**
	 * The operating system's label: the customer's choice, else the plan's template.
	 *
	 * @param Resource $r Resource.
	 */
	public static function os_label( Resource $r ): string {
		$record = VmRecords::for_resource( $r->id() );

		if ( null === $record ) {
			return '';
		}

		$plan   = (array) $r->get( 'plan' );
		$chosen = (int) $r->get( OsField::META );
		$chosen = $chosen > 0 ? $chosen : (int) ( $plan['template'] ?? 0 );
		$list   = OsField::options_for( (string) $record['cluster'] );

		return (string) ( $list[ $chosen ] ?? '' );
	}
}

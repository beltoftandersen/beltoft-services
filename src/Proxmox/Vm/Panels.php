<?php
/**
 * The VM panels: what the customer and the admin see.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftServices\Alerts;
use BeltoftServices\Product;
use BeltoftServices\Apps\AppProgress;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Disk\DiskPanels;
use BeltoftServices\Proxmox\Network\Firewall;
use BeltoftServices\Proxmox\Network\FirewallRules;
use BeltoftServices\Proxmox\Network\Ipv6;
use BeltoftServices\Proxmox\Network\Monitor;
use BeltoftServices\Proxmox\Pve\Clusters;
use BeltoftServices\Proxmox\Pve\Ownership;
use BeltoftServices\Proxmox\Snapshot\PanelData;
use BeltoftServices\Proxmox\Snapshot\Policy;
use BeltoftServices\Proxmox\Snapshot\SnapshotCart;
use BeltoftServices\Proxmox\Snapshot\SnapshotExpiry;
use BeltoftServices\Proxmox\Snapshot\SnapshotMeta;
use BeltoftServices\Proxmox\Snapshot\Snapshots;
use BeltoftServices\Resource;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders ProxmoxDriver::render_account() and render_admin(). Neither makes a Proxmox call: the
 * power state is the one kept by the last status refresh, everything else is resource meta and
 * this plugin's tables. The customer panel never holds the password.
 */
final class Panels {

	/**
	 * Script handle of the panel's VM script.
	 */
	public const HANDLE = 'beltoft-services-vm';

	/**
	 * Hooks the script.
	 */
	public static function register(): void {
		add_action( 'beltoft_services_account_assets', array( __CLASS__, 'assets' ), 10, 2 );
		add_filter( 'beltoft_services_account_page_head', array( __CLASS__, 'page_head' ), 10, 5 );
	}

	/**
	 * Listener of beltoft_services_account_page_head: the head of a server's page. The server's name as
	 * the title, its state and plan (no renewal: it is on Billing), and the buttons for copying the ssh command, rebooting,
	 * shutting down and starting. Nothing here calls Proxmox: the power is the one the last status kept.
	 *
	 * @param mixed $handled  Whether another listener printed the head.
	 * @param mixed $resource Resource.
	 * @param mixed $license  License row.
	 * @param mixed $view     Display values of the license.
	 * @param mixed $page     The page being printed.
	 * @return mixed
	 */
	public static function page_head( $handled, $resource, $license = array(), $view = array(), $page = array() ) {
		unset( $page );

		if ( $handled || ! $resource instanceof Resource || ProxmoxDriver::ID !== $resource->get( 'driver' ) || ! is_array( $license ) ) {
			return $handled;
		}

		$state   = (string) $resource->get( 'state' );
		$group   = \BeltoftServices\Account\Panel::group( $state, $resource );
		$app     = '' !== AppProgress::state( $resource ) && ! $resource->on_hold();
		$status  = Operations::cached_status( $resource->id() );
		$power   = null === $status ? '' : (string) $status['power'];
		$busy    = (bool) \BeltoftServices\Progress::build( $resource )['active'];
		$ip      = (string) $resource->get( 'ip' );
		$ip      = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? $ip : self::ip6( $resource );
		$title   = is_array( $view ) && isset( $view['product'] ) ? (string) $view['product'] : \BeltoftLicenses\Account\View::product_name( $license );
		$product = \BeltoftLicenses\Account\View::product_name( $license );
		$offered = $resource->accepts_actions() && 'ready' === $state ? Actions::offered( $resource ) : array();

		$vars = array(
			'title'      => $title,
			'group'      => $group,
			'badge'      => \BeltoftServices\Account\Panel::label( $state, $resource ),
			'message'    => \BeltoftServices\Account\Panel::message( $state, $resource ),
			// The app's words replace the power while the app is not done: the server is not simply "Running" yet.
			'show_power' => ! $app && 'ready' === $group && ! $resource->on_hold() && ( $busy || isset( array( 'running' => 1, 'stopped' => 1 )[ $power ] ) ),
			'busy'       => $busy,
			'show_message' => 'ready' !== $group || $app,
			'power'      => $power,
			'plan'       => $product !== $title ? $product : '',
			'resource_id' => $resource->id(),
			'can_rename' => $resource->accepts_actions() && true !== $resource->get( 'linked' ),
			'server_name' => ServerName::of( $resource ),
			'ip'         => $ip,
			'ssh_user'   => Provision::LOGIN_USER,
			'actions'    => array_intersect_key( $offered, array_flip( array( 'start', 'reboot', 'shutdown' ) ) ),
			'billing_note' => 'server' === \BeltoftServices\Usage\CustomerDelete::kind( $resource ) ? \BeltoftServices\Usage\CustomerDelete::billing_note( 'server' ) : '',
		);

		( static function ( array $vars ): void {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables, a fixed list built above.
			extract( $vars, EXTR_SKIP );
			include BELTOFT_SERVICES_PATH . 'templates/account/vm-head.php';
		} )( $vars );

		return true;
	}

	/**
	 * Enqueues the VM script after the generic panel script.
	 *
	 * @param mixed $parent   Handle of the generic panel script.
	 * @param mixed $endpoint The My Account endpoint being shown; the scripts load on the Servers endpoint only.
	 */
	public static function assets( $parent, $endpoint = null ): void {
		if ( is_string( $endpoint ) && \BeltoftServices\Account\ServerLinks::slug() !== $endpoint ) {
			return;
		}

		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/vm.js', BELTOFT_SERVICES_FILE ), array( is_string( $parent ) ? $parent : '', 'beltoft-services-status', \BeltoftServices\Status::API_HANDLE ), \BeltoftServices\Assets::version( 'assets/vm.js' ), true );
		\BeltoftServices\Monitoring\Charts::enqueue( is_string( $parent ) ? $parent : '' );
		wp_localize_script(
			self::HANDLE,
			'beltoftServicesVm',
			array(
				'strings' => array(
					'queued'    => __( 'Your request is on its way. This can take a minute.', 'beltoft-services' ),
					'failed'    => __( 'Something went wrong. Please try again.', 'beltoft-services' ),
					'expired'   => __( 'Your session has expired. Please reload the page.', 'beltoft-services' ),
					'tooMany'   => __( 'Too many requests. Please wait a while and try again.', 'beltoft-services' ),
					'working'   => __( 'Working…', 'beltoft-services' ),
					'gone'      => __( 'The password has already been shown or is no longer available.', 'beltoft-services' ),
					'snapshotDelete' => __( 'Deleting a snapshot cannot be undone.', 'beltoft-services' ),
					'deleteTitle'    => __( 'Delete this snapshot?', 'beltoft-services' ),
					'deleteYes'      => __( 'Delete the snapshot', 'beltoft-services' ),
					'backupDeleteTitle' => __( 'Delete this backup?', 'beltoft-services' ),
					/* translators: %s: date and time of the backup */
					'backupDeleteText'  => __( 'The backup from %s will be deleted. It cannot be undone and you cannot restore from it afterwards.', 'beltoft-services' ),
					'backupDeleteOnly'  => __( 'This is your only backup. You will have no backup until the next one is made tonight.', 'beltoft-services' ),
					'backupDeleteYes'   => __( 'Delete backup', 'beltoft-services' ),
					'backupDeleteStart' => __( 'Deleting the backup.', 'beltoft-services' ),
					'backupDeleteDone'  => __( 'The backup is deleted.', 'beltoft-services' ),
					/* translators: %s: name of the snapshot */
					'deleteStart'    => __( 'Deleting snapshot %s.', 'beltoft-services' ),
					/* translators: %s: name of the snapshot */
					'deleteDone'     => __( 'Snapshot %s is deleted.', 'beltoft-services' ),
					/* translators: %s: name of the snapshot */
					'rollbackStart'  => __( 'Going back to snapshot %s. The server is off for a moment.', 'beltoft-services' ),
					/* translators: %s: name of the snapshot */
					'rollbackDone'   => __( 'Back on snapshot %s.', 'beltoft-services' ),
					'restoreStart'   => __( 'Restoring your server from the backup. The server is off while it is restored.', 'beltoft-services' ),
					'restoreDone'    => __( 'Your server is restored from the backup.', 'beltoft-services' ),
					'reinstallStart' => __( 'Reinstalling your server. The old system is erased first.', 'beltoft-services' ),
					'reinstallDone'  => __( 'Your server is reinstalled.', 'beltoft-services' ),
					'domainStart'    => __( 'Starting the change of the domain.', 'beltoft-services' ),
					'domainCancelStart' => __( 'Cancelling the change of the domain.', 'beltoft-services' ),
					'domainCancelDone'  => __( 'The change of the domain is cancelled. The app still answers on the current address.', 'beltoft-services' ),
					'domainDone'     => __( 'The change is started. The app keeps answering on the current address until the new one works.', 'beltoft-services' ),
					'rollbackDoneAnon' => __( 'Your server went back to the snapshot.', 'beltoft-services' ),
					'deleteDoneAnon' => __( 'The snapshot is deleted.', 'beltoft-services' ),
					'rebootTitle'    => __( 'Reboot your server?', 'beltoft-services' ),
					'rebootYes'      => __( 'Reboot now', 'beltoft-services' ),
					'rebootText'     => __( 'The server restarts and is unavailable for a short while. Anything running on it stops.', 'beltoft-services' ),
					'rebootStart'    => __( 'Rebooting your server.', 'beltoft-services' ),
					'rebootDone'     => __( 'Your server has restarted.', 'beltoft-services' ),
					'shutdownTitle'  => __( 'Shut down your server?', 'beltoft-services' ),
					'shutdownYes'    => __( 'Shut down now', 'beltoft-services' ),
					'shutdownText'   => __( 'The server stops and stays off until you start it again. Anything running on it stops.', 'beltoft-services' ),
					'shutdownStart'  => __( 'Shutting down your server.', 'beltoft-services' ),
					'shutdownDone'   => __( 'Your server is shut down.', 'beltoft-services' ),
					'startStart'     => __( 'Starting your server.', 'beltoft-services' ),
					'shutdownStill'  => __( 'The server is still running. The shutdown has not finished yet.', 'beltoft-services' ),
					'busy'           => __( 'Busy', 'beltoft-services' ),
					'running'        => __( 'The server is running.', 'beltoft-services' ),
					'renameStart'    => __( 'Saving the name.', 'beltoft-services' ),
					'renameDone'     => __( 'The name is saved.', 'beltoft-services' ),
					'keyStart'       => __( 'Saving the SSH key.', 'beltoft-services' ),
					'keyDone'        => __( 'The SSH key is saved.', 'beltoft-services' ),
					'resetTitle'     => __( 'Reset the password?', 'beltoft-services' ),
					'resetYes'       => __( 'Reset password', 'beltoft-services' ),
					'resetText'      => __( 'A new password is set on the server. Anything that uses the old password stops working.', 'beltoft-services' ),
					'resetStart'     => __( 'Resetting the password.', 'beltoft-services' ),
					'resetDone'      => __( 'The password is reset.', 'beltoft-services' ),
					'revealStart'    => __( 'Showing the password…', 'beltoft-services' ),
					'revealDone'     => __( 'The password is shown below, one time only. Copy it now.', 'beltoft-services' ),
					'newPassword'    => __( 'Use "Show password once" for your new password.', 'beltoft-services' ),
				),
			)
		);
	}

	/**
	 * The boot disk size to show, in GB: the larger of the size recorded after the last build or
	 * resize and the plan's. A disk is never shrunk and a plan never asks for less than the VM
	 * has (servers cannot be downgraded), so the larger one is the disk the VM has now, and a
	 * stale record can never hide an upgrade.
	 *
	 * @param Resource $r Resource.
	 */
	public static function disk_gb( Resource $r ): int {
		return max( (int) $r->get( 'disk_gb' ), (int) ( ( (array) $r->get( 'plan' ) )['disk_gb'] ?? 0 ) );
	}

	/**
	 * Plain lines for what the usage emails told the customer and is still the case: disk, CPU and memory. Cleared when
	 * the alert re-arms.
	 *
	 * @param Resource $r Resource.
	 * @return string[]
	 */
	public static function usage_states( Resource $r ): array {
		$lines = array();
		$date  = (string) get_option( 'date_format' );
		$total = (int) $r->get( 'disk_total' );

		if ( $r->get( 'monitor_disk_notified' ) && $total > 0 ) {
			/* translators: 1: percent of the disk in use, 2: date. */
			$lines[] = sprintf( __( 'Disk %1$d percent full since %2$s', 'beltoft-services' ), (int) floor( 100 * (int) $r->get( 'disk_used' ) / $total ), wp_date( $date, (int) $r->get( 'monitor_disk_notified' ) ) );
		}

		return array_merge( $lines, \BeltoftServices\Monitoring\UsageRules::states( $r ) );
	}

	/**
	 * A network speed for the customer: "500 Mbit/s", "1 Gbit/s".
	 *
	 * @param float $mbit Speed in Mbit/s.
	 */
	public static function speed_label( float $mbit ): string {
		if ( $mbit >= 1000 ) {
			/* translators: %s: speed in Gbit/s, for example 1 or 2.5. */
			return sprintf( __( '%s Gbit/s', 'beltoft-services' ), number_format_i18n( $mbit / 1000, fmod( $mbit, 1000 ) > 0 ? 1 : 0 ) );
		}

		/* translators: %s: speed in Mbit/s. */
		return sprintf( __( '%s Mbit/s', 'beltoft-services' ), number_format_i18n( $mbit, fmod( $mbit, 1 ) > 0 ? 1 : 0 ) );
	}

	/**
	 * The server's IPv6 address (meta ip6, written when the address is in its configuration), or ''.
	 *
	 * @param Resource $r Resource.
	 */
	public static function ip6( Resource $r ): string {
		return Ipv6::normalise( (string) $r->get( 'ip6' ) ) ?? '';
	}

	/**
	 * The block "IPv4 addresses" of a server: the filter `beltoft_services_server_ipv4` answers it (the IPv4 add-on, Ipv4Panels).
	 * Null: no block (an adopted server, or nothing to sell and nothing bought). The array is passed on as the add-on gave it.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>|null
	 */
	public static function ipv4_panel( Resource $r ): ?array {
		if ( true === $r->get( 'linked' ) ) {
			return null;
		}

		/**
		 * Filters the "IPv4 addresses" block of a server.
		 *
		 * @param array|null $panel Null (none) or the block, see Ipv4\Ipv4Panels::view().
		 * @param Resource   $r     The server.
		 */
		$panel = apply_filters( 'beltoft_services_server_ipv4', null, $r );

		return is_array( $panel ) ? $panel : null;
	}

	/**
	 * What the Managed server block shows: whether the server is managed, or the link that adds the service (and its price).
	 * Null when the site sells none and the server has none (an adopted server gets no block).
	 *
	 * @param Resource $r Resource.
	 * @return array{active: bool, add_url: string, add_price: string}|null
	 */
	public static function managed_panel( Resource $r ): ?array {
		if ( true === $r->get( 'linked' ) ) {
			return null;
		}

		if ( \BeltoftServices\Proxmox\Managed\ManagedMeta::is_managed( $r ) ) {
			return array( 'active' => true, 'add_url' => '', 'add_price' => '' );
		}

		$url = \BeltoftServices\Proxmox\Managed\ManagedCart::add_url( $r );

		if ( '' === $url ) {
			return null;
		}

		$product = \BeltoftServices\Proxmox\Managed\ManagedCart::product();
		// The price the way the site writes it ("299 kr. per month"): the picker's one helper.
		$period = function_exists( 'wcs_get_subscription_period_strings' ) ? (string) wcs_get_subscription_period_strings( 1, 'month' ) : 'month';
		$price  = null === $product ? '' : (string) \BeltoftServices\Currency::with_resource( $r, static fn() => ServerPicker::price_text( (float) wc_get_price_excluding_tax( $product ), $period, $product ), '' );

		return array( 'active' => false, 'add_url' => $url, 'add_price' => $price );
	}

	/**
	 * The account panel.
	 *
	 * @param Resource $r Resource.
	 */
	public static function account( Resource $r ): void {
		$state = self::state( $r );
		$page  = \BeltoftServices\Account\ServerLinks::page();
		$page  = $page && (int) $page['license']['id'] === (int) ( $r->license()['id'] ?? 0 ) ? $page : null;

		$state['page']      = $page;
		$state['can_reset'] = null !== $page && $state['can_reset'];

		( static function ( array $vars ): void {
			// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables, a fixed list built above.
			extract( $vars, EXTR_SKIP );
			include BELTOFT_SERVICES_PATH . 'templates/account/vm.php';
		} )( $state );
	}

	/**
	 * The values of the account panel (what the template reads, except the page being printed): the one source of the classic page and of
	 * the v2 dashboard, so both state the same facts.
	 *
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	public static function state( Resource $r ): array {
		$plan   = (array) $r->get( 'plan' );
		$record = VmRecords::for_resource( $r->id() );
		$ip     = (string) $r->get( 'ip' );
		$status = Operations::cached_status( $r->id() );
		$list   = null === $record ? array() : OsField::options_for( $record['cluster'] );
		$chosen = (int) $r->get( OsField::META );
		$disk = GuestDisk::cached( $r );
		$chosen = $chosen > 0 ? $chosen : (int) ( $plan['template'] ?? 0 );
		// A template that is no longer listed cannot be preselected: the cluster's default is.
		$select = isset( $list[ $chosen ] ) || null === $record ? $chosen : Clusters::default_template( $record['cluster'] );
		$state  = array(
			'can_reset'  => $r->accepts_actions() && array_key_exists( 'reset_password', Actions::offered( $r ) ),
			'ip'         => false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? $ip : '',
			'ip6'        => self::ip6( $r ),
			'ipv4'       => self::ipv4_panel( $r ),
			'managed'    => self::managed_panel( $r ),
			'plan'       => array(
				'cores'     => (int) ( $plan['cores'] ?? 0 ),
				'memory_mb' => (int) ( $plan['memory_mb'] ?? 0 ),
				'disk_gb'   => self::disk_gb( $r ),
				'net_mbit'  => max( 0, (float) ( $plan['net_mbit'] ?? 0 ) ),
			),
			'busy'       => (bool) \BeltoftServices\Progress::build( $r )['active'],
			'power'      => null === $status ? '' : (string) $status['power'],
			'os_label'   => (string) ( $list[ $chosen ] ?? '' ),
			'os_cluster' => null === $record ? '' : (string) $record['cluster'],
			'os_options' => $list,
			'os_current' => $select,
			'has_key'    => Actions::has_key( $r ),
			'can_reveal' => Access::revealable( $r ),
			'forms'      => $r->accepts_actions(),
			'ssh_user'   => Provision::LOGIN_USER,
			'backups'    => Backups::panel( $r ),
			'metrics'    => 'ready' === $r->get( 'state' ) && $r->shows_status(),
			'usage_alerts_shown' => 'on' === \BeltoftServices\Settings::get( 'monitor_alerts' ) && true !== $r->get( 'linked' ),
			'usage_alerts_on'    => Monitor::usage_wanted( $r ),
			'usage_states'       => self::usage_states( $r ),
			'disk_used'  => $disk['used'] ?? null,
			'disk_total' => $disk['total'] ?? null,
			'extra_disks' => DiskPanels::server( $r ),
			'snapshots'  => self::snapshots( $r, $r->accepts_actions() ),
			'resource_id' => $r->id(),
			'cost'        => \BeltoftServices\Usage\Estimate::cost_line( $r->id() ),
			'cost_net'    => \BeltoftServices\Usage\Estimate::cost_line_net( $r->id() ),
			'server_name' => ServerName::of( $r ),
			'can_rename'  => $r->accepts_actions() && true !== $r->get( 'linked' ),
			'hostname_pending' => is_string( $r->get( ServerName::PENDING ) ) ? (string) $r->get( ServerName::PENDING ) : '',
			'snapshot_warnings' => array(
				'reinstall' => Policy::reinstall_warning( $r ),
				'restore'   => Policy::restore_warning( $r ),
			),
		);

		return $state;
	}

	/**
	 * What the card's Snapshots block shows, or null when the block is absent (no snapshots and none can be taken). Dates are formatted here; the template only prints.
	 *
	 * @param Resource $r     Resource.
	 * @param bool     $forms Whether the card accepts actions now.
	 * @return array<string, mixed>|null
	 */
	public static function snapshots( Resource $r, bool $forms = true ): ?array {
		$panel = PanelData::panel( $r );

		// Absent only when there are no snapshots and none can be taken.
		if ( null === $panel ) {
			return null;
		}

		// full: every action. working: the server is busy or not accepting actions, the list only.
		// delete: not available any more, the customer may still remove what exists. readonly: an adopted machine, the list only.
		$working = ! $forms || ! Policy::idle( $r ) || $panel['rolling'] || array() !== (array) $r->get( Snapshots::OP );

		// Paused or on hold with no job running: nothing is in flight, the actions just are not offered.
		$inactive = ! $panel['rolling'] && array() === (array) $r->get( Snapshots::OP ) && ! $r->get( 'plan_dirty' ) && ! is_array( $r->get( 'restore' ) ) && ! $r->get( 'wipe' )
			&& ( $r->on_hold() || ( 'paused' === $r->get( 'state' ) && 'paused' === $r->get( 'desired' ) ) );

		if ( true === $r->get( 'linked' ) ) {
			$panel['mode'] = 'readonly';
		} elseif ( $inactive ) {
			$panel['mode'] = 'inactive';
		} else {
			$panel['mode'] = $working ? 'working' : ( $panel['enabled'] ? 'full' : 'delete' );
		}

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		foreach ( $panel['entries'] as $i => $entry ) {
			$panel['entries'][ $i ]['taken']  = $entry['taken_at'] > 0 ? wp_date( $format, $entry['taken_at'] ) : '';
			$panel['entries'][ $i ]['keeps']  = $entry['expires_at'] > 0 ? wp_date( $format, $entry['expires_at'] ) : '';
		}

		$panel['full']      = $panel['used'] >= $panel['slots'];
		$panel['max_label'] = Snapshots::MAX_LABEL;
		$panel['included']  = min( $panel['slots'], max( 0, (int) Settings::get( 'snapshot_free_slots' ) ) );
		$panel['added']     = $panel['slots'] - $panel['included'];
		$panel['free_days'] = max( 1, (int) Settings::get( 'snapshot_free_days' ) );
		$panel['paid_days'] = max( 1, (int) Settings::get( 'snapshot_paid_days' ) );
		$panel['buy']       = 'full' === $panel['mode'] ? self::snapshot_packs( $r ) : array();
		$panel['packs']     = array_map(
			static fn( Resource $pack ): array => array(
				'slots'  => SnapshotMeta::slots_of( $pack ),
				'days'   => SnapshotMeta::days_of( $pack ),
				'paused' => 'paused' === $pack->get( 'state' ),
			),
			SnapshotMeta::reserved_for( $r )
		);

		if ( $panel['added'] > 0 ) {
			$panel['paid_days'] = Policy::days_for( $r );
		}

		return $panel;
	}

	/**
	 * The packs of snapshot slots the server could add now, from the published snapshot product: slots, price and
	 * the link to the cart. Empty when the site has no such product or the server cannot take one.
	 *
	 * @param Resource $r Server resource.
	 * @return array<int, array{slots: int, url: string, price: string, days: int}>
	 */
	private static function snapshot_packs( Resource $r ): array {
		// Priced and shown in the currency of the server's subscription.
		return \BeltoftServices\Currency::with_resource( $r, static fn() => self::snapshot_packs_now( $r ), array() );
	}

	/**
	 * The packs, in the currency now in force.
	 *
	 * @param Resource $r Server resource.
	 * @return array<int, array{slots: int, url: string, price: string, days: int}>
	 */
	private static function snapshot_packs_now( Resource $r ): array {
		$out = array();

		foreach ( SnapshotCart::packs() as $variation ) {
			$url = SnapshotCart::add_url( $r, $variation );

			if ( '' === $url ) {
				continue;
			}

			$days  = (int) ( Product::plan( $variation->get_parent_id(), $variation->get_id() )['snapshot_days'] ?? 0 );
			$out[] = array(
				'slots' => SnapshotCart::slots_of( $variation ),
				'url'   => $url,
				'vat'   => \BeltoftServices\Billing\TaxNote::vat_mode( $variation ),
				'price' => self::price_text( $variation ),
				'days'  => $days > 0 ? $days : max( 1, (int) Settings::get( 'snapshot_paid_days' ) ),
			);
		}

		return $out;
	}

	/**
	 * A fixed price as plain text in the shop's tax display, with its period: "€5.00 / month".
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 */
	public static function price_text( \WC_Product_Variation $variation ): string {
		return \BeltoftServices\Billing\TaxNote::text( (float) wc_get_price_excluding_tax( $variation ), null, $variation, '', false ) . self::per( $variation );
	}

	/**
	 * " per month" for a subscription billed every month, and likewise for the other periods; '' for other intervals. The words are the
	 * site's ("per month", "pr. måned"): the picker writes the period the same way.
	 *
	 * @param \WC_Product $product Subscription product.
	 */
	public static function per( \WC_Product $product ): string {
		if ( ! class_exists( '\\WC_Subscriptions_Product' ) || ! function_exists( 'wcs_get_subscription_period_strings' ) || 1 !== (int) \WC_Subscriptions_Product::get_interval( $product ) ) {
			return '';
		}

		$period = wcs_get_subscription_period_strings( 1, (string) \WC_Subscriptions_Product::get_period( $product ) );

		/* translators: %s: period such as month */
		return ! is_string( $period ) || '' === $period ? '' : ' ' . sprintf( __( 'per %s', 'beltoft-services' ), $period );
	}

	/**
	 * One line for the admin: whether backups are on, the last good one, how many are kept, the last error.
	 *
	 * @param Resource $r Resource.
	 */
	private static function backups_line( Resource $r ): string {
		$enabled = Backups::enabled( $r );

		if ( ! $enabled && ! $r->get( 'backup_ok_at' ) && ! $r->get( 'backup_error' ) ) {
			return '';
		}

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$ok     = (int) $r->get( 'backup_ok_at' );
		$kept   = $r->get( 'backup_list' );
		$parts  = array(
			$enabled
				/* translators: %d: days of backups kept */
				? sprintf( _n( 'daily, kept %d day', 'daily, kept %d days', Backups::days( $r ), 'beltoft-services' ), Backups::days( $r ) )
				: __( 'off', 'beltoft-services' ),
			$ok > 0
				/* translators: %s: date and time */
				? sprintf( __( 'last OK %s', 'beltoft-services' ), wp_date( $format, $ok ) )
				: __( 'no backup yet', 'beltoft-services' ),
		);

		if ( is_array( $kept ) ) {
			/* translators: %d: number of backups kept */
			$parts[] = sprintf( __( '%d kept', 'beltoft-services' ), count( $kept ) );
		}

		if ( '' !== (string) $r->get( 'backup_error' ) ) {
			/* translators: %s: error text */
			$parts[] = sprintf( __( 'last error: %s', 'beltoft-services' ), (string) $r->get( 'backup_error' ) );
		}

		return implode( ', ', $parts );
	}

	/**
	 * The rows with the snapshot rows after the backups row: count and slots, the oldest, the next expiry, the last
	 * problem and the operation in flight. None when the server has no snapshots and the customer switch is off.
	 *
	 * @param array<string, string|null> $rows Rows so far.
	 * @param Resource                   $r    Resource.
	 * @return array<string, string|null>
	 */
	private static function with_snapshots( array $rows, Resource $r ): array {
		if ( ! Policy::tracked( $r ) && ! Policy::switched_on() ) {
			return $rows;
		}

		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$entries = Policy::entries( $r );
		$taken   = array_filter( array_map( static fn( $e ) => (int) ( $e['taken_at'] ?? 0 ), $entries ) );
		$next    = SnapshotExpiry::next( $r );
		$op      = (array) $r->get( Snapshots::OP );
		$roll    = $r->get( Snapshots::ROLLBACK );
		$running = array();

		if ( array() !== $op ) {
			$running[] = (string) ( $op['op'] ?? '' ) . ' ' . (string) ( $op['phase'] ?? '' );
		}

		if ( is_array( $roll ) ) {
			$running[] = 'rollback ' . (string) ( $roll['phase'] ?? '' );
		}

		$new = array(
			__( 'Snapshots', 'beltoft-services' )        => sprintf(
				/* translators: 1: snapshots in use, 2: slots, 3: on or off */
				__( '%1$d of %2$d slots, %3$s', 'beltoft-services' ),
				count( $entries ),
				Policy::slots( $r ),
				Policy::enabled( $r ) ? __( 'on', 'beltoft-services' ) : __( 'off', 'beltoft-services' )
			),
			__( 'Oldest snapshot', 'beltoft-services' )  => $taken ? wp_date( $format, min( $taken ) ) : '',
			__( 'Next snapshot expiry', 'beltoft-services' ) => $next > 0 ? wp_date( $format, $next ) : '',
			__( 'Snapshot error', 'beltoft-services' )   => (string) $r->get( Snapshots::ERROR ),
			__( 'Snapshot running', 'beltoft-services' ) => trim( implode( ', ', $running ) ),
		);

		$out = array();

		foreach ( $rows as $label => $value ) {
			$out[ $label ] = $value;

			if ( __( 'Backups', 'beltoft-services' ) === $label ) {
				$out = array_merge( $out, $new );
			}
		}

		return $out;
	}

	/**
	 * The firewall of the server for the admin: who manages it, on or off, how many rules, whether the last change was
	 * confirmed, and the last change from the customer. Empty for a server nobody took over.
	 *
	 * @param Resource $r Resource.
	 */
	private static function firewall_line( Resource $r ): string {
		if ( true === $r->get( Firewall::LOCKED ) ) {
			return __( 'Managed with the databases (the customer cannot edit it)', 'beltoft-services' );
		}

		if ( ! FirewallRules::managed( $r ) ) {
			return '';
		}

		$history = is_array( $r->get( Firewall::HISTORY ) ) ? $r->get( Firewall::HISTORY ) : array();
		$last    = $history ? end( $history ) : array();
		$text    = sprintf(
			/* translators: 1: on or off, 2: number of rules, 3: state (idle, applying, failed), 4: revision applied, 5: revision asked for */
			__( '%1$s, %2$d rules, %3$s (applied %4$d of %5$d)', 'beltoft-services' ),
			false === $r->get( Firewall::ON ) ? __( 'off', 'beltoft-services' ) : __( 'on', 'beltoft-services' ),
			count( FirewallRules::rules_of( $r ) ),
			'' === (string) $r->get( Firewall::STATE ) ? 'idle' : (string) $r->get( Firewall::STATE ),
			(int) $r->get( Firewall::APPLIED ),
			(int) $r->get( Firewall::REV )
		);

		if ( is_array( $last ) && ! empty( $last['at'] ) ) {
			/* translators: 1: date and time, 2: user id */
			$text .= ' ' . sprintf( __( 'Last change %1$s by user %2$d', 'beltoft-services' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['at'] ), (int) ( $last['user'] ?? 0 ) );
		}

		return $text;
	}

	/**
	 * The admin's part: where the VM is and what it is doing. No password, no Proxmox call.
	 *
	 * @param Resource $r Resource.
	 */
	public static function admin( Resource $r ): void {
		$record   = VmRecords::for_resource( $r->id() );
		$status   = Operations::cached_status( $r->id() );
		$problems = Alerts::problems();
		$rows     = array(
			__( 'Cluster', 'beltoft-services' )       => null === $record ? '' : $record['cluster'],
			__( 'Node', 'beltoft-services' )          => null === $record ? '' : $record['node'],
			__( 'VMID', 'beltoft-services' )          => null === $record ? '' : (string) $record['vmid'],
			__( 'IP address', 'beltoft-services' )    => (string) $r->get( 'ip' ),
			__( 'IPv6 address', 'beltoft-services' )  => self::ip6( $r ),
			__( 'Ownership tag', 'beltoft-services' ) => Ownership::tag( $r ),
			__( 'Power', 'beltoft-services' )         => null === $status ? '' : (string) $status['power'],
			__( 'Size', 'beltoft-services' )          => ServerPicker::plan_line(
				(int) ( ( (array) $r->get( 'plan' ) )['cores'] ?? 0 ),
				(int) ( ( (array) $r->get( 'plan' ) )['memory_mb'] ?? 0 ),
				self::disk_gb( $r )
			),
			__( 'Template', 'beltoft-services' )      => (string) ( (int) $r->get( OsField::META ) > 0 ? $r->get( OsField::META ) : ( (array) $r->get( 'plan' ) )['template'] ?? '' ),
			__( 'Backups', 'beltoft-services' )       => self::backups_line( $r ),
			__( 'Firewall', 'beltoft-services' )      => self::firewall_line( $r ),
			__( 'Firewall error', 'beltoft-services' ) => (string) $r->get( Firewall::ERROR ),
			__( 'Disk reading', 'beltoft-services' ) => $r->get( 'disk_read_at' ) ? sprintf( '%s / %s bytes at %s', (string) $r->get( 'disk_used' ), (string) $r->get( 'disk_total' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r->get( 'disk_read_at' ) ) ) : '',
			__( 'Down since', 'beltoft-services' ) => $r->get( 'monitor_down_since' ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r->get( 'monitor_down_since' ) ) : '',
			__( 'Down alert sent', 'beltoft-services' ) => $r->get( 'monitor_down_notified' ) ? __( 'Yes', 'beltoft-services' ) : __( 'No', 'beltoft-services' ),
			__( 'Disk alert sent', 'beltoft-services' ) => $r->get( 'monitor_disk_notified' ) ? __( 'Yes', 'beltoft-services' ) : __( 'No', 'beltoft-services' ),
			__( 'Urgent disk alert sent', 'beltoft-services' ) => $r->get( 'monitor_disk_urgent_notified' ) ? __( 'Yes', 'beltoft-services' ) : __( 'No', 'beltoft-services' ),
			__( 'CPU alert', 'beltoft-services' ) => $r->get( 'monitor_cpu_notified' ) ? sprintf( /* translators: %s: date and time. */ __( 'Sent, high since %s', 'beltoft-services' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r->get( 'monitor_cpu_since' ) ) ) : __( 'No', 'beltoft-services' ),
			__( 'Memory alert', 'beltoft-services' ) => $r->get( 'monitor_mem_notified' ) ? sprintf( /* translators: %s: date and time. */ __( 'Sent, high since %s', 'beltoft-services' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r->get( 'monitor_mem_since' ) ) ) : __( 'No', 'beltoft-services' ),
			__( 'Usage emails', 'beltoft-services' ) => Monitor::usage_wanted( $r ) ? __( 'On', 'beltoft-services' ) : __( 'Turned off by the customer', 'beltoft-services' ),
			__( 'Waiting', 'beltoft-services' )       => '' !== (string) $r->get( 'waiting' ) ? sprintf( /* translators: %s: what the server waits for. */ __( 'Waiting: %s', 'beltoft-services' ), (string) $r->get( 'waiting' ) ) : '',
			__( 'Last error', 'beltoft-services' )    => (string) ( $problems[ $r->id() ]['message'] ?? $r->get( 'last_error' ) ),
		);

		$rows = self::with_snapshots( $rows, $r );

		echo '<h3>' . esc_html__( 'Virtual machine', 'beltoft-services' ) . '</h3><table class="widefat striped"><tbody>';

		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( '' === $value ? '—' : $value ) . '</td></tr>';
		}

		echo '</tbody></table>';
	}
}

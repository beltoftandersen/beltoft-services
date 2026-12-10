<?php
/**
 * The tabs of one server in the v2 dashboard that belong to the virtual machine itself: overview, snapshots, backups, disks, access, reinstall and
 * delete.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Phrases;
use BeltoftServices\Resource;
use BeltoftServices\Usage\CustomerDelete;

defined( 'ABSPATH' ) || exit;

/**
 * One pane per classic tab, each a plain array built from the same builders the classic template reads (Panels::state(),
 * Panels::snapshots(), Backups::panel(), DiskPanels::server()), so the two screens cannot state different facts. Panes are part of the cached
 * view of a server: nothing here is live (power, bars and the actions offered now are read by V2Views::live()) and nothing is a secret
 * (the password and the SSH key are never part of a pane: the reveal route and the key form deal with them).
 *
 * Features add their own panes on beltoft_services_v2_server_panes (firewall, network, console, app); the tab list is the one of the classic page
 * (beltoft_services_server_tabs).
 */
final class V2Panes {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_server_panes', array( __CLASS__, 'panes' ), 10, 2 );
	}

	/**
	 * Answers beltoft_services_v2_server_panes: the panes of the machine's own tabs.
	 *
	 * @param mixed $panes Panes so far, by tab slug.
	 * @param mixed $r     The server.
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( $panes, $r = null ): array {
		$panes = is_array( $panes ) ? $panes : array();

		if ( ! $r instanceof Resource ) {
			return $panes;
		}

		$state = Panels::state( $r );

		return $panes + array(
			'overview'  => self::overview( $r, $state ),
			'snapshots' => \BeltoftServices\Proxmox\Snapshot\V2Pane::pane( $r, $state ),
			'backups'   => \BeltoftServices\Proxmox\Backup\V2Pane::pane( $r, $state ),
			'disks'     => \BeltoftServices\Proxmox\Disk\V2Pane::pane( $r, $state ),
			'access'    => self::access( $r, $state ),
			'reinstall' => self::reinstall( $r, $state ),
			'delete'    => self::delete( $r ),
		);
	}

	/**
	 * The overview's extra blocks: managed, IPv4, the cost line, monitoring, and the glance row.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>
	 */
	private static function overview( Resource $r, array $state ): array {
		$managed = $state['managed'];

		$ipv4    = $state['ipv4'];
		$disk    = null;

		if ( $state['metrics'] ) {
			$total = $state['disk_total'];
			$used  = $state['disk_used'];
			$pct   = is_numeric( $used ) && is_numeric( $total ) && (int) $total > 0 ? max( 0, min( 100, (int) round( (int) $used / (int) $total * 100 ) ) ) : null;
			$disk  = array(
				'pct'  => $pct,
				'line' => null !== $pct
					/* translators: 1: used disk space in GB, 2: total disk space in GB. */
					? sprintf( __( 'Disk used: %1$s of %2$s GB', 'beltoft-services' ), number_format_i18n( (int) $used / 1073741824, 1 ), number_format_i18n( (int) $total / 1073741824, 1 ) )
					/* translators: %d: the plan's disk size in GB (the card's label already says Disk). */
					: sprintf( __( '%d GB', 'beltoft-services' ), (int) $state['plan']['disk_gb'] ),
				'note' => __( 'Read every 6 hours', 'beltoft-services' ),
			);
		}

		return array(
			'managed' => is_array( $managed ) && $state['forms'] ? array( 'add_price' => Text::plain_text( (string) $managed['add_price'] ) ) + $managed + array( 'text' => $managed['active']
				? __( 'This server is managed: we keep it up to date, answer its alerts and check its backups. Help with your own software is billed per started 15 minutes.', 'beltoft-services' )
				: __( 'We keep the server up to date, answer its alerts and check its backups. Help with your own software is billed per started 15 minutes.', 'beltoft-services' ) ) : null,
			'ipv4'    => is_array( $ipv4 ) && $state['forms'] ? self::ipv4( $ipv4 ) : null,
			'metrics' => $state['metrics'] ? array(
				'states'       => array_map( 'strval', (array) $state['usage_states'] ),
				'alerts_shown' => (bool) $state['usage_alerts_shown'],
				'alerts_on'    => (bool) $state['usage_alerts_on'],
				'disk'         => $disk,
				// The words of the classic charts (assets/metrics.js) and the note under its memory chart.
				'chart'        => \BeltoftServices\Monitoring\Charts::strings() + array( 'cacheNote' => __( 'Linux uses free memory as a file cache and gives it back when programs need it; that part is not counted.', 'beltoft-services' ) ),
			) : null,
			'hostname_pending' => (string) $state['hostname_pending'],
			'can_rename'       => (bool) $state['can_rename'],
			'server_name'      => (string) $state['server_name'],
		);
	}

	/**
	 * The IPv4 block: the addresses and what can be done with them.
	 *
	 * @param array<string, mixed> $ipv4 Ipv4Panels::view().
	 * @return array<string, mixed>
	 */
	private static function ipv4( array $ipv4 ): array {
		$rows = array();

		foreach ( (array) $ipv4['addresses'] as $row ) {
			$rows[] = array(
				'address'   => (string) $row['address'],
				'role'      => (string) $row['role'],
				'live'      => (bool) $row['live'],
				'ending'    => (string) $row['ending'],
				'guest'     => (string) $row['guest'],
				'remove_url' => (string) $row['remove_url'],
				'undo_url'  => (string) $row['undo_url'],
				'delete_id' => (int) $row['delete_id'],
				'delete'    => self::ipv4_delete( (int) $row['delete_id'] ),
			);
		}

		$guest = (array) ( $ipv4['guest'] ?? array() );

		return array(
			'addresses'      => $rows,
			'add_url'        => (string) $ipv4['add_url'],
			'add_price'      => Text::plain_text( (string) $ipv4['add_price'] ),
			'sold_out'       => ! empty( $ipv4['sold_out'] ),
			'busy'           => ! empty( $ipv4['busy'] ),
			'first_restarts' => ! empty( $ipv4['first_restarts'] ),
			'setup'          => array_map( 'strval', (array) $ipv4['setup'] ),
			'guest'          => array() === $guest ? null : array(
				'resource_id' => (int) $guest['resource_id'],
				'busy'        => ! empty( $guest['busy'] ),
				'state'       => (string) $guest['state'],
				'persisted'   => ! empty( $guest['persisted'] ),
				'can_apply'   => ! empty( $guest['can_apply'] ),
				'action'      => \BeltoftServices\Proxmox\Ipv4\Ipv4Guest::ACTION,
			),
		);
	}

	/**
	 * The Access tab: the password, the reset and the SSH key. The password itself is never here.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	private static function access( Resource $r, array $state ): ?array {
		if ( ! $state['forms'] ) {
			return null;
		}

		$ipv4 = $state['ipv4'];

		return array(
			'has_key'      => (bool) $state['has_key'],
			'can_reset'    => (bool) $state['can_reset'],
			'ssh_user'     => (string) $state['ssh_user'],
			// The step-up purpose the action needs (the same filter the action route asks), so the page asks for the code the route will want.
			'reset_step'   => (string) apply_filters( 'beltoft_services_action_step_up', '', $r, 'reset_password' ),
			'ipv6_only'    => is_array( $ipv4 ) && array() === $ipv4['addresses'] ? array(
				'add_url'   => (string) $ipv4['add_url'],
				'add_price' => Text::plain_text( (string) $ipv4['add_price'] ),
				'sold_out'  => ! empty( $ipv4['sold_out'] ),
				'busy'      => ! empty( $ipv4['busy'] ),
				'test'      => '' === \BeltoftServices\Proxmox\Ipv4\Ipv6Test::url() ? null : array(
					'url'      => \BeltoftServices\Proxmox\Ipv4\Ipv6Test::url(),
					'timeout'  => 5000,
					'label'    => __( 'Check my connection', 'beltoft-services' ),
					'checking' => __( 'Checking your connection', 'beltoft-services' ),
					'yes'      => __( 'Your connection has IPv6. You can connect to this server.', 'beltoft-services' ),
					'no'       => __( 'Your connection has no IPv6. Buy an IPv4 address, or use the browser console.', 'beltoft-services' ),
					'unknown'  => __( 'We could not check. Your browser says it has no network.', 'beltoft-services' ),
				),
			) : null,
		);
	}

	/**
	 * The typed question that removes a pay-as-you-go IPv4 address (the classic row prints templates/account/delete.php for it).
	 *
	 * @param int $id The address's own resource id; 0 when the row is not removed this way.
	 * @return array<string, mixed>|null
	 */
	private static function ipv4_delete( int $id ): ?array {
		$r = $id > 0 ? Resource::find( $id ) : null;

		if ( null === $r || 'ipv4' !== CustomerDelete::kind( $r ) ) {
			return null;
		}

		$word = CustomerDelete::word( $r );

		return array(
			'id'      => $id,
			'title'   => __( 'Remove IPv4 address', 'beltoft-services' ),
			'ask'     => __( 'Remove this IPv4 address? Anything that connects through it stops working. Billing stops in the hour it is removed.', 'beltoft-services' ),
			'blocker' => CustomerDelete::blocker( $r ),
			'word'    => array( 'send' => $word, 'shown' => CustomerDelete::CONFIRM === $word ? Phrases::shown( $word ) : $word ),
		);
	}

	/**
	 * The Reinstall tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	private static function reinstall( Resource $r, array $state ): ?array {
		if ( ! $state['forms'] ) {
			return null;
		}

		$system  = self::system_choices( (string) $state['os_cluster'], (array) $state['os_options'], (int) $state['os_current'] );
		$options = $system['options'];
		$groups  = $system['groups'];

		/**
		 * Extra fields of the Reinstall tab of the v2 dashboard (the app choice), as plain data.
		 *
		 * @param array<string, mixed> $extra Fields so far.
		 * @param Resource             $r     The server.
		 */
		$extra = (array) apply_filters( 'beltoft_services_v2_reinstall_pane', array(), $r );

		$snapshots = is_array( $state['snapshots'] ) ? (int) $state['snapshots']['used'] : 0;

		return array(
			'options'    => $options,
			'groups'     => $groups,
			'current'    => (int) $state['os_current'],
			'extra_disks' => (bool) $state['extra_disks']['items'],
			'warning'    => (string) $state['snapshot_warnings']['reinstall'],
			'snapshots'  => $snapshots,
			'has_key'    => (bool) $state['has_key'],
			'extra'      => $extra,
			'phrase'     => Text::phrase( 'REINSTALL' ),
		);
	}

	/**
	 * The systems of a cluster as plain data, from the builder of the classic tiles (Tiles::os_items()): every system with its family,
	 * and one tile per family with the versions of that family inside. The Reinstall tab and the New server page draw these.
	 *
	 * @param string             $cluster Cluster id, '' for none.
	 * @param array<int, string> $options VMID => label.
	 * @param int                $current VMID chosen first.
	 * @return array{options: array<int, array{id: int, label: string, family: string}>, groups: array<int, array<string, mixed>>}
	 */
	public static function system_choices( string $cluster, array $options, int $current ): array {
		$list = array();

		// The family of each system (such as ubuntu-24.04): an app lists the families it runs on.
		$families = '' === $cluster ? array() : (array) ( \BeltoftServices\Proxmox\Pve\Clusters::get( $cluster )['template_families'] ?? array() );

		foreach ( $options as $id => $label ) {
			$list[] = array( 'id' => (int) $id, 'label' => (string) $label, 'family' => (string) ( $families[ (int) $id ] ?? '' ) );
		}

		// One tile per system with its versions inside, as the classic form groups them (Tiles::os_items()).
		$groups = array();

		foreach ( Tiles::os_items( $cluster, $options, $current ) as $item ) {
			$versions = json_decode( (string) ( $item['attrs']['data-versions'] ?? '' ), true );
			$short    = array();

			foreach ( is_array( $versions ) ? $versions : array() as $v ) {
				$short[] = array( 'value' => (int) $v['value'], 'label' => (string) $v['short'] );
			}

			$label    = (string) ( $options[ (int) $item['value'] ] ?? $item['name'] );
			$groups[] = array(
				'value'    => (int) $item['value'],
				'name'     => $short ? (string) $item['name'] : $label,
				'logo'     => Tiles::os_logo_file( (int) $item['value'], $label, (string) ( $families[ (int) $item['value'] ] ?? '' ) ),
				'versions' => $short,
			);
		}

		return array( 'options' => $list, 'groups' => $groups );
	}

	/**
	 * The address of a server tab in the classic My Account, for a link that has no v2 view.
	 *
	 * @param array<string, mixed> $license License row.
	 * @param string               $tab     Tab slug.
	 */
	public static function classic_tab( array $license, string $tab ): string {
		return ServerLinks::url( $license, 'overview' === $tab ? '' : $tab );
	}

	/**
	 * The Delete tab, the last one: the block the Overview used to end with. Null (no tab) where a delete is not offered.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>|null
	 */
	private static function delete( Resource $r ): ?array {
		$kind = CustomerDelete::kind( $r );

		if ( '' === $kind || 'ipv4' === $kind ) {
			return null;
		}

		$word  = CustomerDelete::word( $r );
		$fixed = CustomerDelete::CONFIRM === $word;

		return array(
			'tab'     => array( 'title' => __( 'Delete', 'beltoft-services' ) ),
			'kind'    => $kind,
			'title'   => __( 'Delete server', 'beltoft-services' ),
			'text'    => CustomerDelete::text( $kind ),
			'licence' => CustomerDelete::licence_note( $r ),
			'blocker' => CustomerDelete::blocker( $r ),
			'word'    => array( 'send' => $word, 'shown' => $fixed ? Phrases::shown( $word ) : $word ),
			'ask'     => 'dedicated' === $kind
				? __( 'Delete this server? All its data is deleted at once and cannot be brought back. This cannot be undone. Billing stops in the hour you delete it.', 'beltoft-services' )
				: __( 'Delete this server and all its data, including snapshots and backups? This cannot be undone. Billing stops in the hour it is deleted.', 'beltoft-services' ),
			'billing' => CustomerDelete::billing_note( $kind ),
		);
	}

}

<?php
/**
 * The tabs of one server in the v2 dashboard that belong to the virtual machine itself: overview, snapshots, backups, disks, access and
 * reinstall.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Billing\TaxNote;
use BeltoftServices\Phrases;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Disk\DiskPanels;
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
			'snapshots' => self::snapshots( $r, $state ),
			'backups'   => self::backups( $r, $state ),
			'disks'     => self::disks( $r, $state ),
			'access'    => self::access( $r, $state ),
			'reinstall' => self::reinstall( $r, $state ),
		);
	}

	/**
	 * A confirm word as the page types it: the English word the route wants and the word in the page language.
	 *
	 * @param string $english English word.
	 * @return array{send: string, shown: string}
	 */
	private static function phrase( string $english ): array {
		return array( 'send' => $english, 'shown' => Phrases::shown( $english ) );
	}

	/**
	 * Text for the page: no tags and no entities (a price from wc_price() holds a non-breaking space as an entity; the page puts text in as text).
	 *
	 * @param string $text Text.
	 */
	public static function plain_text( string $text ): string {
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A price line with the tax note the shop is set to.
	 *
	 * @param string $vat   Tax mode of the offer.
	 * @param string $price Price text.
	 */
	private static function priced( string $vat, string $price ): string {
		$price = self::plain_text( $price );
		/* translators: %s: price */
		return sprintf( TaxNote::pick_mode( '' === $vat ? 'excl' : $vat, __( '%s excluding VAT', 'beltoft-services' ), __( '%s including VAT', 'beltoft-services' ), '%s' ), $price );
	}

	/**
	 * The overview's extra blocks: managed, IPv4, the cost line, monitoring, the glance row and the delete block.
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

		$delete = null;
		$kind   = CustomerDelete::kind( $r );

		if ( '' !== $kind && 'ipv4' !== $kind ) {
			$word   = CustomerDelete::word( $r );
			$fixed  = CustomerDelete::CONFIRM === $word;
			$delete = array(
				'kind'    => $kind,
				'title'   => 'dedicated' === $kind ? __( 'Cancel server', 'beltoft-services' ) : __( 'Delete server', 'beltoft-services' ),
				'text'    => CustomerDelete::text( $kind ),
				'licence' => CustomerDelete::licence_note( $r ),
				'blocker' => CustomerDelete::blocker( $r ),
				'word'    => array( 'send' => $word, 'shown' => $fixed ? Phrases::shown( $word ) : $word ),
				'ask'     => 'dedicated' === $kind
					? __( 'Cancel this server? All its data is deleted at once and cannot be brought back. This cannot be undone. Billing stops in the hour you cancel.', 'beltoft-services' )
					: __( 'Delete this server and all its data, including snapshots and backups? This cannot be undone. Billing stops in the hour it is deleted.', 'beltoft-services' ),
				'billing' => CustomerDelete::billing_note( $kind ),
			);
		}

		return array(
			'managed' => is_array( $managed ) && $state['forms'] ? array( 'add_price' => self::plain_text( (string) $managed['add_price'] ) ) + $managed + array( 'text' => $managed['active']
				? __( 'This server is managed: we keep it up to date, answer its alerts and check its backups. Help with your own software is billed per started 15 minutes.', 'beltoft-services' )
				: __( 'We keep the server up to date, answer its alerts and check its backups. Help with your own software is billed per started 15 minutes.', 'beltoft-services' ) ) : null,
			'ipv4'    => is_array( $ipv4 ) && $state['forms'] ? self::ipv4( $ipv4 ) : null,
			'cost'    => self::plain_text( (string) $state['cost'] ),
			'metrics' => $state['metrics'] ? array(
				'states'       => array_map( 'strval', (array) $state['usage_states'] ),
				'alerts_shown' => (bool) $state['usage_alerts_shown'],
				'alerts_on'    => (bool) $state['usage_alerts_on'],
				'disk'         => $disk,
				// The words of the classic charts (assets/metrics.js) and the note under its memory chart.
				'chart'        => \BeltoftServices\Monitoring\Charts::strings() + array( 'cacheNote' => __( 'Linux uses free memory as a file cache and gives it back when programs need it; that part is not counted.', 'beltoft-services' ) ),
			) : null,
			'delete'  => $delete,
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
			'add_price'      => self::plain_text( (string) $ipv4['add_price'] ),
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
	 * The Snapshots tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	private static function snapshots( Resource $r, array $state ): ?array {
		$s = $state['snapshots'];

		if ( ! is_array( $s ) ) {
			return null;
		}

		$buy = array();

		foreach ( (array) $s['buy'] as $pack ) {
			$buy[] = array(
				'slots' => (int) $pack['slots'],
				/* translators: %d: snapshot slots in the pack */
				'label' => sprintf( _n( '+%d snapshot', '+%d snapshots', (int) $pack['slots'], 'beltoft-services' ), (int) $pack['slots'] ),
				'url'   => (string) $pack['url'],
				'price' => self::priced( (string) ( $pack['vat'] ?? 'excl' ), (string) $pack['price'] ),
			);
		}

		$help = '';

		if ( 'full' === $s['mode'] ) {
			$help = sprintf(
				/* translators: %d: days a free snapshot is kept */
				_n(
					'Includes every disk. The server is off for a moment while it goes back. The password and SSH key go back to the ones saved. Free snapshots are kept %d day.',
					'Includes every disk. The server is off for a moment while it goes back. The password and SSH key go back to the ones saved. Free snapshots are kept %d days.',
					(int) $s['free_days'],
					'beltoft-services'
				),
				(int) $s['free_days']
			);

			if ( $s['buy'] || $s['added'] > 0 ) {
				$help .= ' ' . sprintf(
					/* translators: %d: days a snapshot is kept while the server has added slots */
					_n( 'With added slots, snapshots are kept %d day.', 'With added slots, snapshots are kept %d days.', (int) $s['paid_days'], 'beltoft-services' ),
					(int) $s['paid_days']
				);
			}
		}

		$how = static function ( array $e ): string {
			if ( 'creating' === $e['state'] ) {
				$text = __( 'being taken', 'beltoft-services' );
			} elseif ( 'deleting' === $e['state'] ) {
				$text = __( 'being deleted', 'beltoft-services' );
			} elseif ( $e['consistent'] ) {
				$text = __( 'consistent', 'beltoft-services' );
			} else {
				$text = __( 'taken without the guest agent', 'beltoft-services' );
			}

			return $e['taken'] . ', ' . $text;
		};

		return array(
			'mode'      => (string) $s['mode'],
			'slots'     => (int) $s['slots'],
			'used'      => (int) $s['used'],
			'included'  => (int) $s['included'],
			'added'     => (int) $s['added'],
			'full'      => (bool) $s['full'],
			'max_label' => (int) $s['max_label'],
			'free_days' => (int) $s['free_days'],
			'paid_days' => (int) $s['paid_days'],
			'text'      => array(
				/* translators: 1: snapshots in use, 2: snapshots allowed */
				'used'  => sprintf( __( '%1$d of %2$d used', 'beltoft-services' ), (int) $s['used'], (int) $s['slots'] ),
				/* translators: 1: free snapshot slots, 2: snapshot slots added by a subscription */
				'split' => $s['added'] > 0 ? sprintf( __( '(%1$d included, %2$d added)', 'beltoft-services' ), (int) $s['included'], (int) $s['added'] ) : '',
				'help'  => $help,
			),
			'packs'     => array_map(
				static fn( $pack ): array => array(
					/* translators: %d: snapshot slots added to the server. */
					'text' => sprintf( __( 'Snapshot slots: +%d', 'beltoft-services' ), (int) $pack['slots'] ),
					'note' => ! empty( $pack['paused'] )
						? __( 'These slots are off because their subscription is not active. Snapshots beyond your free slots are deleted after a few days.', 'beltoft-services' )
						: __( 'Added to your server.', 'beltoft-services' ),
				),
				array_values( (array) $s['packs'] )
			),
			'buy'       => $buy,
			'entries'   => array_map(
				static fn( $e ): array => array(
					'how'        => $how( $e ),
					'id'         => (string) $e['id'],
					'label'      => (string) $e['label'],
					'taken'      => (string) $e['taken'],
					'keeps'      => (string) $e['keeps'],
					'consistent' => (bool) $e['consistent'],
					'state'      => (string) $e['state'],
				),
				array_values( (array) $s['entries'] )
			),
			'phrase'    => self::phrase( 'ROLLBACK' ),
		);
	}

	/**
	 * The Backups tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	private static function backups( Resource $r, array $state ): ?array {
		$b = $state['backups'];

		if ( ! $state['forms'] || ! is_array( $b ) ) {
			return null;
		}

		return array(
			'text'        => array(
				'days' => sprintf(
					/* translators: %d: number of days */
					_n( 'A backup is taken every night and kept for %d day.', 'A backup is taken every night and kept for %d days.', (int) $b['days'], 'beltoft-services' ),
					(int) $b['days']
				),
			),
			'enabled'     => (bool) $b['enabled'],
			// The line of the Overview's summary card, the classic page's words.
			'glance'      => $b['enabled']
				/* translators: %d: number of days */
				? sprintf( _n( 'Every night, kept %d day', 'Every night, kept %d days', (int) $b['days'], 'beltoft-services' ), (int) $b['days'] )
				: __( 'Not added', 'beltoft-services' ),
			'days'        => (int) $b['days'],
			'list'        => array_values( (array) $b['list'] ),
			'last_ok'     => (string) $b['last_ok'],
			'add_url'     => (string) $b['add_url'],
			'add_price'   => self::plain_text( (string) $b['add_price'] ),
			'remove_url'  => (string) $b['remove_url'],
			'can_restore' => (bool) $b['can_restore'],
			'can_delete'  => (bool) $b['can_delete'],
			'restore_warning' => (string) $state['snapshot_warnings']['restore'],
			'extra_disks' => (bool) $state['extra_disks']['items'],
			'phrase'      => self::phrase( 'RESTORE' ),
		);
	}

	/**
	 * The Disks tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	private static function disks( Resource $r, array $state ): ?array {
		$d = $state['extra_disks'];

		if ( ! $d['items'] && ! $d['add'] ) {
			return null;
		}

		$items = array();

		foreach ( (array) $d['items'] as $disk ) {
			$ending  = is_array( $disk['ending'] ) ? $disk['ending'] : null;
			$items[] = array(
				'id'               => (int) $disk['id'],
				'name'             => (string) $disk['name'],
				'size'             => (int) $disk['size'],
				'state'            => (string) $disk['state'],
				'paused'           => ! empty( $disk['paused'] ),
				'needs_reboot'     => ! empty( $disk['needs_reboot'] ),
				'grow_url'         => (string) $disk['grow_url'],
				'grow_price'       => self::plain_text( (string) $disk['grow_price'] ),
				'grow_next'        => is_array( $disk['grow_next'] ) ? array( 'size' => (int) $disk['grow_next']['size'], 'price' => self::plain_text( (string) $disk['grow_next']['price'] ) ) : null,
				'usage'            => ! empty( $disk['usage'] ),
				'usage_terms'      => self::plain_text( (string) $disk['usage_terms'] ),
				'delete'           => ! empty( $disk['delete'] ),
				'remove_url'       => (string) $disk['remove_url'],
				'undo_url'         => $ending ? (string) $ending['undo_url'] : '',
				'ending'           => (bool) $ending,
				'paid_until'       => (string) $disk['paid_until'],
				'retention_days'   => (int) $disk['retention_days'],
				'snapshot_labels'  => array_map( 'strval', (array) $disk['snapshot_labels'] ),
				'manage_url'       => (string) $disk['manage_url'],
				'guide'            => self::guide( $disk ),
				'msg'              => self::disk_texts( $disk, $d, $ending ),
			);
		}

		$add = array();

		foreach ( (array) $d['add'] as $size ) {
			$add[] = array( 'size' => (int) $size['size'], 'url' => (string) $size['url'], 'price' => self::priced( (string) ( $size['vat'] ?? 'excl' ), (string) $size['price'] ) );
		}

		$retention = (int) ( $d['items'][0]['retention_days'] ?? 0 );

		if ( 'on' === $d['mode'] ) {
			$policy = $retention > 0
				/* translators: %d: days after the disk subscription's paid period ends. */
				? sprintf( _n( 'When a disk subscription ends, the disk is detached from your server and its data is kept, then removed %d day after the paid period ends.', 'When a disk subscription ends, the disk is detached from your server and its data is kept, then removed %d days after the paid period ends.', $retention, 'beltoft-services' ), $retention )
				: __( 'When a disk subscription ends, the disk is detached from your server and its data is kept until we remove the disk.', 'beltoft-services' );
		} else {
			$policy = __( 'When a disk subscription ends, billing stops. The disk is detached from your server and its data is kept until we remove the disk.', 'beltoft-services' );
		}

		return array(
			'policy'  => $items ? $policy : '',
			'boot_gb' => (int) $state['plan']['disk_gb'],
			'glance'  => $d['items']
				/* translators: %d: number of extra disks */
				? sprintf( _n( '%d extra disk', '%d extra disks', count( (array) $d['items'] ), 'beltoft-services' ), count( (array) $d['items'] ) )
				: __( 'No extra disks', 'beltoft-services' ),
			'mode'    => (string) $d['mode'],
			'items'   => $items,
			'add'     => $add,
		);
	}

	/**
	 * The sentences of one extra disk's questions and notes, ready to print (they hold dates, sizes and prices).
	 *
	 * @param array<string, mixed> $disk   One disk of DiskPanels::server().
	 * @param array<string, mixed> $disks  DiskPanels::server().
	 * @param array<string, mixed>|null $ending The ending block of the disk, or null.
	 * @return array<string, mixed>
	 */
	private static function disk_texts( array $disk, array $disks, ?array $ending ): array {
		$labels  = array_map( 'strval', (array) $disk['snapshot_labels'] );
		$covered = (int) $disk['snapshots_covering'];
		$out     = array(
			'paused'    => ! empty( $disk['paused'] ) ? __( 'This disk is detached from your server because its subscription is not active. Your data is kept until the disk is deleted.', 'beltoft-services' ) : '',
			'ending'    => '',
			'covering'  => '',
			'grow'      => array(),
			'delete'    => array(),
			'remove'    => array(),
			'with_snaps' => $labels ? __( 'The snapshots that include this disk are deleted with it:', 'beltoft-services' ) : '',
		);

		if ( $ending ) {
			$out['ending'] = '' === $ending['date']
				? __( 'The extra disk will be removed when its paid period ends.', 'beltoft-services' )
				/* translators: %s: date the extra disk is removed */
				: sprintf( __( 'The extra disk will be removed on %s.', 'beltoft-services' ), $ending['date'] );
		}

		if ( $disk['remove_url'] && $covered > 0 ) {
			$out['covering'] = sprintf(
				/* translators: %d: number of snapshots that include the disk */
				_n( 'Removing this disk also deletes the %d snapshot that includes it.', 'Removing this disk also deletes the %d snapshots that include it.', $covered, 'beltoft-services' ),
				$covered
			);
		}

		if ( is_array( $disk['grow_next'] ) ) {
			$out['grow'] = array(
				/* translators: 1: new size in GB, 2: what it adds at most in a month, such as +€4.40 per month */
				sprintf( __( 'The disk becomes %1$d GB. It adds %2$s at most, billed by the hour from now. A disk can only be made larger, never smaller.', 'beltoft-services' ), (int) $disk['grow_next']['size'], self::plain_text( (string) $disk['grow_next']['price'] ) ),
			);
		}

		if ( ! empty( $disk['delete'] ) ) {
			$out['delete'] = array( __( 'The disk and all its data are deleted at once. It cannot be undone. Billing stops in the hour it is removed. Your server and your usage account are not touched.', 'beltoft-services' ) );
		}

		if ( $disk['remove_url'] ) {
			$days   = (int) $disk['retention_days'];
			$until  = (string) $disk['paid_until'];
			$remove = array(
				'' === $until
					? __( 'The disk stays on your server until its paid period ends.', 'beltoft-services' )
					/* translators: %s: date the paid period ends */
					: sprintf( __( 'The disk stays on your server until its paid period ends on %s.', 'beltoft-services' ), $until ),
			);

			if ( 'on' === $disks['mode'] && $days > 0 ) {
				/* translators: %d: days after the paid period ends */
				$remove[] = sprintf( _n( 'After that the disk is detached from your server. The disk and its data are deleted %d day later.', 'After that the disk is detached from your server. The disk and its data are deleted %d days later.', $days, 'beltoft-services' ), $days );
			} elseif ( 'on' === $disks['mode'] ) {
				$remove[] = __( 'After that the disk is detached from your server, and the disk and its data are deleted.', 'beltoft-services' );
			} else {
				$remove[] = __( 'After that the disk is detached from your server. Its data is kept until we remove the disk.', 'beltoft-services' );
			}

			$remove[] = '' === $until
				? __( 'You can undo this until then.', 'beltoft-services' )
				/* translators: %s: date the paid period ends */
				: sprintf( __( 'You can undo this until %s.', 'beltoft-services' ), $until );
			$out['remove'] = $remove;
		}

		return $out;
	}

	/**
	 * The setup guide of a data disk (how to format and mount it) as plain text steps, or null.
	 *
	 * @param array<string, mixed> $disk One disk of DiskPanels::server().
	 * @return array<string, mixed>|null
	 */
	private static function guide( array $disk ): ?array {
		$guide = $disk['guide'] ?? null;

		if ( ! is_array( $guide ) || ! empty( $disk['paused'] ) ) {
			return null;
		}

		return array( 'id' => (string) $disk['guide_id'], 'data' => self::plain( $guide ) );
	}

	/**
	 * A nested value as strings only (a guide holds text and commands): scalars become strings, everything else is kept as nested arrays.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function plain( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'plain' ), $value );
		}

		return is_scalar( $value ) ? (string) $value : '';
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
				'add_price' => self::plain_text( (string) $ipv4['add_price'] ),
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

		$options = array();

		// The family of each system (such as ubuntu-24.04): an app lists the families it runs on.
		$families = '' === (string) $state['os_cluster'] ? array() : (array) ( \BeltoftServices\Proxmox\Pve\Clusters::get( (string) $state['os_cluster'] )['template_families'] ?? array() );

		foreach ( (array) $state['os_options'] as $id => $label ) {
			$options[] = array( 'id' => (int) $id, 'label' => (string) $label, 'family' => (string) ( $families[ (int) $id ] ?? '' ) );
		}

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
			'current'    => (int) $state['os_current'],
			'extra_disks' => (bool) $state['extra_disks']['items'],
			'warning'    => (string) $state['snapshot_warnings']['reinstall'],
			'snapshots'  => $snapshots,
			'has_key'    => (bool) $state['has_key'],
			'extra'      => $extra,
			'phrase'     => self::phrase( 'REINSTALL' ),
		);
	}

	/**
	 * The words every pane of a server uses, built once per server view (in the page language, from the plugin's own strings).
	 *
	 * @return array<string, string>
	 */
	public static function strings(): array {
		return array(
			'ok'            => __( 'OK', 'beltoft-services' ),
			'done'          => __( 'Done.', 'beltoft-services' ),
			'cancel'        => __( 'Cancel', 'beltoft-services' ),
			'save'          => __( 'Save', 'beltoft-services' ),
			'delete'        => __( 'Delete', 'beltoft-services' ),
			'remove'        => __( 'Remove', 'beltoft-services' ),
			'copy'          => __( 'Copy', 'beltoft-services' ),
			'copied'        => __( 'Copied', 'beltoft-services' ),
			'queued'        => __( 'Your request is on its way. This can take a minute.', 'beltoft-services' ),
			'failed'        => __( 'Something went wrong. Please try again.', 'beltoft-services' ),
			'expired'       => __( 'Your session has expired. Please reload the page.', 'beltoft-services' ),
			'tooMany'       => __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ),
			'working'       => __( 'Working…', 'beltoft-services' ),
			'busy'          => __( 'Busy', 'beltoft-services' ),
			'running'       => __( 'Running', 'beltoft-services' ),
			'stopped'       => __( 'Stopped', 'beltoft-services' ),
			'start'         => __( 'Start', 'beltoft-services' ),
			'reboot'        => __( 'Reboot', 'beltoft-services' ),
			'shutdown'      => __( 'Shut down', 'beltoft-services' ),
			'rename'        => __( 'Rename', 'beltoft-services' ),
			'serverName'    => __( 'Server name', 'beltoft-services' ),
			'nameHelp'      => __( "Used as the server's hostname, for example web-01. Lowercase letters, digits and hyphens. The change shows on the server after the next reboot.", 'beltoft-services' ),
			'hostnameNote'  => __( "The new name is used as the hostname after the next reboot. Your SSH client may warn that the server's host key changed.", 'beltoft-services' ),
			'rebootTitle'   => __( 'Reboot your server?', 'beltoft-services' ),
			'rebootYes'     => __( 'Reboot now', 'beltoft-services' ),
			'rebootText'    => __( 'The server restarts and is unavailable for a short while. Anything running on it stops.', 'beltoft-services' ),
			'rebootStart'   => __( 'Rebooting your server.', 'beltoft-services' ),
			'rebootDone'    => __( 'Your server has restarted.', 'beltoft-services' ),
			'shutdownTitle' => __( 'Shut down your server?', 'beltoft-services' ),
			'shutdownYes'   => __( 'Shut down now', 'beltoft-services' ),
			'shutdownText'  => __( 'The server stops and stays off until you start it again. Anything running on it stops.', 'beltoft-services' ),
			'shutdownStart' => __( 'Shutting down your server.', 'beltoft-services' ),
			'shutdownDone'  => __( 'Your server is shut down.', 'beltoft-services' ),
			'startStart'    => __( 'Starting your server.', 'beltoft-services' ),
			'renameStart'   => __( 'Saving the name.', 'beltoft-services' ),
			'renameDone'    => __( 'The name is saved.', 'beltoft-services' ),
			'keyStart'      => __( 'Saving the SSH key.', 'beltoft-services' ),
			'keyDone'       => __( 'The SSH key is saved.', 'beltoft-services' ),
			'resetTitle'    => __( 'Reset the password?', 'beltoft-services' ),
			'resetYes'      => __( 'Reset password', 'beltoft-services' ),
			'resetText'     => __( 'A new password is set on the server. Anything that uses the old password stops working.', 'beltoft-services' ),
			'resetStart'    => __( 'Resetting the password.', 'beltoft-services' ),
			'resetDone'     => __( 'The password is reset.', 'beltoft-services' ),
			'newPassword'   => __( 'Use "Show password once" for your new password.', 'beltoft-services' ),
			'refused'       => __( 'This is not available right now.', 'beltoft-services' ),
			'revealStart'   => __( 'Showing the password…', 'beltoft-services' ),
			'revealDone'    => __( 'The password is shown below, one time only. Copy it now.', 'beltoft-services' ),
			'gone'          => __( 'The password has already been shown or is no longer available.', 'beltoft-services' ),
			/* translators: %s: the word to type */
			'typeConfirm'   => __( 'Type %s to confirm', 'beltoft-services' ),
			'stepTitle'     => __( 'Enter the code we emailed you', 'beltoft-services' ),
			/* translators: %s: the account email address with most of the name hidden. */
			'stepText'      => __( 'We sent a code to %s. It works once for 10 minutes.', 'beltoft-services' ),
			'stepSent'      => __( 'Check your email.', 'beltoft-services' ),
			'stepCode'      => __( 'Code from the email', 'beltoft-services' ),
			'stepResend'    => __( 'Send a new code', 'beltoft-services' ),
			'stepGo'        => __( 'Continue', 'beltoft-services' ),

			// Overview, IPv4, monitoring and the delete block.
			'sections'      => __( 'Server sections', 'beltoft-services' ),
			'noPane'        => __( 'This tab is in the current My Account.', 'beltoft-services' ),
			'actions'       => __( 'Actions', 'beltoft-services' ),
			'status'        => __( 'Status', 'beltoft-services' ),
			'address'       => __( 'Address', 'beltoft-services' ),
			'size'          => __( 'Size', 'beltoft-services' ),
			'server'        => __( 'Server', 'beltoft-services' ),
			'usage'         => __( 'Usage', 'beltoft-services' ),
			'on'            => __( 'On', 'beltoft-services' ),
			'off'           => __( 'Off', 'beltoft-services' ),
			/* translators: %s: the server's name */
			'renameLabel'   => __( 'Rename %s', 'beltoft-services' ),
			/* translators: %s: price such as 19 kr. / month */
			'price'         => __( 'Price: %s.', 'beltoft-services' ),
			'managed'       => __( 'Managed', 'beltoft-services' ),
			'buyManaged'    => __( 'Buy Managed', 'beltoft-services' ),
			'ipv4'          => __( 'IPv4 addresses', 'beltoft-services' ),
			'ipv6only'      => __( 'This server has an IPv6 address and no IPv4 address. Add an IPv4 address if visitors or services must reach the server over IPv4. Some services, for example GitHub, cannot be reached from a server with IPv6 only.', 'beltoft-services' ),
			'mainAddress'   => __( 'Main address', 'beltoft-services' ),
			'extraAddress'  => __( 'Extra address', 'beltoft-services' ),
			/* translators: %s: date the address ends */
			'ends'          => __( 'ends %s', 'beltoft-services' ),
			'beingAdded'    => __( 'being added', 'beltoft-services' ),
			'setUp'         => __( 'Set up in the server', 'beltoft-services' ),
			'notSetUp'      => __( 'Not set up', 'beltoft-services' ),
			'keepIt'        => __( 'Keep it', 'beltoft-services' ),
			'applyAgain'    => __( 'Apply again', 'beltoft-services' ),
			'buyIpv4'       => __( 'Buy an IPv4 address', 'beltoft-services' ),
			'ipv4RemoveAsk' => __( 'Remove this IPv4 address? Anything that connects through it stops working. Billing stops in the hour it is removed.', 'beltoft-services' ),
			'ipv4NotKept'   => __( 'The extra addresses work now but are not kept after a restart. Use the lines below to keep them.', 'beltoft-services' ),
			'ipv4NotApplied' => __( 'We could not set the extra addresses up in your server. Press Apply again once the server runs and its guest agent is on, or use the lines below.', 'beltoft-services' ),
			'ipv4Setup'     => __( 'Set up the extra addresses in your server', 'beltoft-services' ),
			'ipv4SetupText' => __( 'The firewall allows the extra addresses already. Put them in the network settings of your server with the tool it uses. No restart is needed.', 'beltoft-services' ),
			'ipv4Busy'      => __( 'An IPv4 address is being changed.', 'beltoft-services' ),
			'ipv4SoldOut'   => __( 'No IPv4 address is free right now.', 'beltoft-services' ),
			'ipv4FirstRestarts' => __( 'The first IPv4 address becomes the main address of the server. The server restarts once, which takes about a minute, and its SSH host keys are made again.', 'beltoft-services' ),
			'monitoring'    => __( 'Monitoring', 'beltoft-services' ),
			'timeRange'     => __( 'Time range', 'beltoft-services' ),
			'range1h'       => __( '1 hour', 'beltoft-services' ),
			'range1d'       => __( '1 day', 'beltoft-services' ),
			'range30d'      => __( '30 days', 'beltoft-services' ),
			'loadingUsage'  => __( 'Loading usage…', 'beltoft-services' ),
			'noData'        => __( 'No data yet.', 'beltoft-services' ),
			'usageUnavailable' => __( 'Usage is unavailable. Please try again later.', 'beltoft-services' ),
			'cpu'           => __( 'CPU', 'beltoft-services' ),
			'memory'        => __( 'Memory', 'beltoft-services' ),
			'network'       => __( 'Network', 'beltoft-services' ),
			'diskActivity'  => __( 'Disk activity', 'beltoft-services' ),
			/* translators: %s: the highest value in the period, such as 31% */
			'peak'          => __( 'peak %s', 'beltoft-services' ),
			'alertsLabel'   => __( 'Email me when this server is short of disk, CPU or memory', 'beltoft-services' ),
			'alertsOn'      => __( 'Usage emails are on for this server.', 'beltoft-services' ),
			'alertsOff'     => __( 'Usage emails are off for this server.', 'beltoft-services' ),
			'alertsSaving'  => __( 'Saving the usage email setting…', 'beltoft-services' ),
			'alertsFailed'  => __( 'Could not save. Please try again.', 'beltoft-services' ),

			// Snapshots.
			'snapshots'     => __( 'Snapshots', 'beltoft-services' ),
			'snapshot'      => __( 'Snapshot', 'beltoft-services' ),
			'taken'         => __( 'Taken', 'beltoft-services' ),
			'keptUntil'     => __( 'Kept until', 'beltoft-services' ),
			'needMoreSnapshots' => __( 'Need more snapshots?', 'beltoft-services' ),
			'noSnapshots'   => __( 'You have no snapshots yet.', 'beltoft-services' ),
			'goBack'        => __( 'Go back to this snapshot', 'beltoft-services' ),
			'goBackNow'     => __( 'Go back now', 'beltoft-services' ),
			'rollbackText'  => __( 'Going back replaces everything on the server with the snapshot, extra disks included. The server is off for a moment while it goes back. The password and the SSH key go back to the ones saved. Anything changed since is lost.', 'beltoft-services' ),
			/* translators: %s: name of the snapshot */
			'rollbackStart' => __( 'Going back to snapshot %s. The server is off for a moment.', 'beltoft-services' ),
			/* translators: %s: name of the snapshot */
			'rollbackDone'  => __( 'Back on snapshot %s.', 'beltoft-services' ),
			'snapshotDelete' => __( 'Deleting a snapshot cannot be undone.', 'beltoft-services' ),
			'deleteSnapshot' => __( 'Delete the snapshot', 'beltoft-services' ),
			/* translators: %s: name of the snapshot */
			'deleteStart'   => __( 'Deleting snapshot %s.', 'beltoft-services' ),
			/* translators: %s: name of the snapshot */
			'deleteDone'    => __( 'Snapshot %s is deleted.', 'beltoft-services' ),
			'snapshotWorking' => __( 'Working on your server, snapshot actions are back when it is done.', 'beltoft-services' ),
			'snapshotInactive' => __( 'Snapshot actions are available again when the server is active.', 'beltoft-services' ),
			'snapshotFull'  => __( 'All your snapshot slots are in use. Delete a snapshot first.', 'beltoft-services' ),
			'takeSnapshot'  => __( 'Take a snapshot', 'beltoft-services' ),
			'nameOptional'  => __( 'Name (optional)', 'beltoft-services' ),

			// Backups.
			'backups'       => __( 'Backups', 'beltoft-services' ),
			'backup'        => __( 'Backup', 'beltoft-services' ),
			'buyBackups'    => __( 'Buy daily backups', 'beltoft-services' ),
			'backupNightly' => __( 'A backup of the whole server is taken every night.', 'beltoft-services' ),
			'firstBackup'   => __( "The first backup will appear here after tonight's run.", 'beltoft-services' ),
			/* translators: %s: date and time of the backup */
			'backupDeleteText' => __( 'The backup from %s will be deleted. It cannot be undone and you cannot restore from it afterwards.', 'beltoft-services' ),
			'backupDeleteOnly' => __( 'This is your only backup. You will have no backup until the next one is made tonight.', 'beltoft-services' ),
			'backupDeleteYes'  => __( 'Delete backup', 'beltoft-services' ),
			'backupDeleteStart' => __( 'Deleting the backup.', 'beltoft-services' ),
			'backupDeleteDone'  => __( 'The backup is deleted.', 'beltoft-services' ),
			'restoreFromBackup' => __( 'Restore from a backup', 'beltoft-services' ),
			'restoreText'   => __( 'Restoring replaces everything on the server with the backup. The server is switched off while it is restored. The password and the SSH key go back to the ones the backup had. The IP address stays.', 'beltoft-services' ),
			'restoreDisks'  => __( 'Extra disks are not part of the backup: they keep their current data and are attached again after the restore.', 'beltoft-services' ),
			'restoreNow'    => __( 'Restore now', 'beltoft-services' ),
			'restoreAsk'    => __( 'Everything on the server is replaced with the backup. The server is off while it is restored.', 'beltoft-services' ),
			'restoreAsk2'   => __( 'The password and the SSH key go back to the ones the backup had. The IP address stays.', 'beltoft-services' ),
			'restoreSnaps'  => __( 'The snapshots of this server are deleted.', 'beltoft-services' ),
			'restoreDisksAsk' => __( 'Extra disks are not part of the backup. They keep their current data and are attached again after the restore.', 'beltoft-services' ),
			'restoreStart'  => __( 'Restoring your server from the backup. The server is off while it is restored.', 'beltoft-services' ),
			'restoreDone'   => __( 'Your server is restored from the backup.', 'beltoft-services' ),
			'removeBackups' => __( 'Remove backups', 'beltoft-services' ),
			'removeBackupsText' => __( 'If you remove backups, all backups of this server are deleted.', 'beltoft-services' ),

			// Disks.
			'disks'         => __( 'Disks', 'beltoft-services' ),
			'bootDisk'      => __( 'Boot disk', 'beltoft-services' ),
			'addDisk'       => __( 'Add a disk', 'beltoft-services' ),
			'setUpDisk'     => __( 'Set up this disk', 'beltoft-services' ),
			'diskRestart'   => __( 'Restart the server if the disk does not appear yet.', 'beltoft-services' ),
			'diskEmpty'     => __( 'This disk is empty. Format it once, inside your server.', 'beltoft-services' ),
			'disksNotBackedUp' => __( 'Extra disks are not included in the nightly backups.', 'beltoft-services' ),
			'makeLarger'    => __( 'Make larger', 'beltoft-services' ),
			'makeDiskLarger' => __( 'Make the disk larger', 'beltoft-services' ),
			'removeDisk'    => __( 'Remove the disk', 'beltoft-services' ),
			'disk'          => __( 'Disk', 'beltoft-services' ),
			'undo'          => __( 'Undo', 'beltoft-services' ),

			// Access and reinstall.
			'passwordTitle' => __( 'Password', 'beltoft-services' ),
			'showPasswordOnce' => __( 'Show password once', 'beltoft-services' ),
			'passwordOnce'  => __( 'The password is shown one time only. Copy it now and keep it safe.', 'beltoft-services' ),
			'resetNote'     => __( 'Sets a new password on the server. Use Show password once to see it.', 'beltoft-services' ),
			'replaceKey'    => __( 'Replace SSH key', 'beltoft-services' ),
			'addKey'        => __( 'Add SSH key', 'beltoft-services' ),
			'sshPublicKey'  => __( 'SSH public key', 'beltoft-services' ),
			'keyHelp'       => __( 'Paste the single line from your .pub file. It replaces the key now on the server.', 'beltoft-services' ),
			'keyHint'       => __( 'Paste the single line from your .pub file. It replaces the key now on the server.', 'beltoft-services' ),
			/* translators: %s: a link to test-ipv6.com */
			'ipv6OnlyText'  => __( 'This server has an IPv6 address only. To connect over SSH your own connection needs IPv6. Test it at %s. The browser console under Console always works.', 'beltoft-services' ),
			'reinstall'     => __( 'Reinstall', 'beltoft-services' ),
			'operatingSystem' => __( 'Operating system', 'beltoft-services' ),
			'reinstallText' => __( 'Reinstalling erases everything on the server and installs the system again. The IP address stays. You get a new password.', 'beltoft-services' ),
			'reinstallTextDisks' => __( "Reinstalling erases the server's main disk and installs the system again. Extra disks are kept with their data and stay attached. The IP address stays. You get a new password.", 'beltoft-services' ),
			'reinstallAsk'  => __( 'Everything on the server is erased and the system is installed again. All data on it is lost.', 'beltoft-services' ),
			'reinstallAskDisks' => __( 'The main disk of the server is erased and the system is installed again. Everything on it is lost. Extra disks keep their data and stay attached.', 'beltoft-services' ),
			'snapshotGoneOne' => __( 'Your snapshot is deleted first.', 'beltoft-services' ),
			/* translators: %d: number of snapshots */
			'snapshotGoneMany' => __( 'Your %d snapshots are deleted first.', 'beltoft-services' ),
			'reinstallPassword' => __( 'You get a new password.', 'beltoft-services' ),
			'reinstallPasswordKey' => __( 'You get a new password. Your SSH key stays on the server.', 'beltoft-services' ),
			'ipStays'       => __( 'The IP address stays.', 'beltoft-services' ),
			'reinstallNow'  => __( 'Reinstall now', 'beltoft-services' ),
			'reinstallStart' => __( 'Reinstalling your server. The old system is erased first.', 'beltoft-services' ),
			'reinstallDone' => __( 'Your server is reinstalled.', 'beltoft-services' ),

			// Firewall, network, IPv6, console and app.
			'firewall'      => __( 'Firewall', 'beltoft-services' ),
			'firewallText'  => __( 'Choose which ports can be reached on your server. Changes take effect within a minute and need no SSH.', 'beltoft-services' ),
			'openPorts'     => __( 'Open ports', 'beltoft-services' ),
			'what'          => __( 'What', 'beltoft-services' ),
			'port'          => __( 'Port', 'beltoft-services' ),
			'whoCanConnect' => __( 'Who can connect', 'beltoft-services' ),
			'addRule'       => __( 'Add a rule', 'beltoft-services' ),
			'addToList'     => __( 'Add to the list', 'beltoft-services' ),
			'protocol'      => __( 'Protocol', 'beltoft-services' ),
			'portOrRange'   => __( 'Port or range', 'beltoft-services' ),
			/* translators: an example port and an example port range */
			'portExample'   => __( '8080 or 8000-8100', 'beltoft-services' ),
			'onlyThese'     => __( 'Only these addresses', 'beltoft-services' ),
			'addressesUpTo' => __( 'Addresses (up to 5, separated by commas)', 'beltoft-services' ),
			'presetWeb'     => __( 'Web', 'beltoft-services' ),
			'presetPing'    => __( 'Ping', 'beltoft-services' ),
			'alwaysInPlace' => __( 'Always in place', 'beltoft-services' ),
			'portNotAnswering' => __( 'If a port you opened does not answer', 'beltoft-services' ),
			'fwApp'         => __( 'A server with a one-click app also has a firewall inside it (ufw). Open the port there as well, for example: sudo ufw allow 8080/tcp', 'beltoft-services' ),
			'fwNoApp'       => __( 'Check whether a firewall is turned on inside the server. The port must be open there as well.', 'beltoft-services' ),
			'privateNetwork' => __( 'Private network', 'beltoft-services' ),
			'netText'       => \BeltoftServices\Monitoring\GuestMemory::keep_term( __( 'A network that only your own servers share. Traffic on it never goes over the internet. It needs the guest agent (qemu-guest-agent) running in your server.', 'beltoft-services' ) ),
			'netTextDb'     => __( 'A network that only your own servers share. Traffic on it never goes over the internet. The database is always on one private network: your servers on it reach the database on its private address.', 'beltoft-services' ),
			'notAttached'   => __( 'Not attached', 'beltoft-services' ),
			'attaching'     => __( 'Attaching', 'beltoft-services' ),
			'attached'      => __( 'Attached', 'beltoft-services' ),
			'detaching'     => __( 'Detaching', 'beltoft-services' ),
			'needsAttention' => __( 'Needs attention', 'beltoft-services' ),
			'privateAddress' => __( 'Private address', 'beltoft-services' ),
			'addressRange'  => __( 'Address range', 'beltoft-services' ),
			'otherServers'  => __( 'Other servers on this network', 'beltoft-services' ),
			'newNetwork'    => __( 'New network', 'beltoft-services' ),
			'newNetworkName' => __( 'Name of the new network', 'beltoft-services' ),
			'attach'        => __( 'Attach', 'beltoft-services' ),
			'detach'        => __( 'Detach', 'beltoft-services' ),
			'moveHere'      => __( 'Move to this network', 'beltoft-services' ),
			'finishMove'    => __( 'Finish the move', 'beltoft-services' ),
			'moveUnfinished' => __( 'The move to the other network did not finish. The database may not answer on its private address until it does.', 'beltoft-services' ),
			'netCheck'      => __( 'To check inside the server, run this and look for the private address:', 'beltoft-services' ),
			'ipv6'          => __( 'IPv6', 'beltoft-services' ),
			'ipv6Text'      => __( 'An IPv6 address next to your IPv4 address. Your server keeps its IPv4 address.', 'beltoft-services' ),
			'ipv6Locked'    => __( 'IPv6 cannot be removed from this server, because it has no IPv4 address.', 'beltoft-services' ),
			'changing'      => __( 'Changing', 'beltoft-services' ),
			'addIpv6'       => __( 'Add IPv6', 'beltoft-services' ),
			'removeIpv6'    => __( 'Remove IPv6', 'beltoft-services' ),
			'console'       => __( 'Console', 'beltoft-services' ),
			'consolePending' => __( 'The console shows the server screen after the next restart.', 'beltoft-services' ),
			'consoleType'   => __( 'Type or paste text here, then press Enter', 'beltoft-services' ),
			'keyboardInput' => __( 'Keyboard input', 'beltoft-services' ),
			'paste'         => __( 'Paste', 'beltoft-services' ),
			'appClassic'    => __( 'The login, the change of domain and the licence tier of the app are in the current My Account.', 'beltoft-services' ),
		);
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
}

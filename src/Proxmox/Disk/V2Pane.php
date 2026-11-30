<?php
/**
 * The Disks tab of a server in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Disk;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Built from DiskPanels::server(), the builder of the classic tab; the composition of a server's panes is Proxmox\Vm\V2Panes.
 */
final class V2Pane {

	/**
	 * The Disks tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	public static function pane( Resource $r, array $state ): ?array {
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
				'grow_price'       => Text::plain_text( (string) $disk['grow_price'] ),
				'grow_next'        => is_array( $disk['grow_next'] ) ? array( 'size' => (int) $disk['grow_next']['size'], 'price' => Text::plain_text( (string) $disk['grow_next']['price'] ) ) : null,
				'usage'            => ! empty( $disk['usage'] ),
				'usage_terms'      => Text::plain_text( (string) $disk['usage_terms'] ),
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
			$add[] = array( 'size' => (int) $size['size'], 'url' => (string) $size['url'], 'price' => Text::priced( (string) ( $size['vat'] ?? 'excl' ), (string) $size['price'] ) );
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
				sprintf( __( 'The disk becomes %1$d GB. It adds %2$s at most, billed by the hour from now. A disk can only be made larger, never smaller.', 'beltoft-services' ), (int) $disk['grow_next']['size'], Text::plain_text( (string) $disk['grow_next']['price'] ) ),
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

		return array( 'id' => (string) $disk['guide_id'], 'data' => Text::plain( $guide ) );
	}
}

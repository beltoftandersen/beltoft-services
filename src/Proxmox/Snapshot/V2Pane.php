<?php
/**
 * The Snapshots tab of a server in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Snapshot;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Built from the snapshot panel the classic tab prints (Panels::state()['snapshots']); the composition of a server's panes is Proxmox\Vm\V2Panes.
 */
final class V2Pane {

	/**
	 * The Snapshots tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	public static function pane( Resource $r, array $state ): ?array {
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
				'price' => Text::priced( (string) ( $pack['vat'] ?? 'excl' ), (string) $pack['price'] ),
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
				'used'  => sprintf( __( 'Snapshot slots used: %1$d of %2$d', 'beltoft-services' ), (int) $s['used'], (int) $s['slots'] ),
				/* translators: 1: free snapshot slots, 2: snapshot slots added by a subscription */
				'split' => $s['added'] > 0 ? sprintf( __( '(%1$d included, %2$d added)', 'beltoft-services' ), (int) $s['included'], (int) $s['added'] ) : '',
				'help'  => $help,
			),
			'packs'     => array_map(
				static fn( $pack ): array => array(
					/* translators: %d: snapshot slots added to the server. */
					'text' => sprintf( __( 'Snapshot slots: +%d', 'beltoft-services' ), (int) $pack['slots'] ),
					'note' => ! empty( $pack['paused'] )
						? sprintf(
							/* translators: 1: days a free snapshot is kept, 2: days of grace after the slots end */
							_n(
								'These slots are off because their subscription is not active. Snapshots beyond your free slots are deleted when they are %1$d day old, but not sooner than %2$d days after the slots ended.',
								'These slots are off because their subscription is not active. Snapshots beyond your free slots are deleted when they are %1$d days old, but not sooner than %2$d days after the slots ended.',
								(int) $s['free_days'],
								'beltoft-services'
							),
							(int) $s['free_days'],
							SnapshotExpiry::GRACE_DAYS
						)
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
			'phrase'    => Text::phrase( 'ROLLBACK' ),
		);
	}
}

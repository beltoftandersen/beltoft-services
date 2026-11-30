<?php
/**
 * The Backups tab of a server in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Backup;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Built from the backup panel the classic tab prints (Panels::state()['backups']); the composition of a server's panes is Proxmox\Vm\V2Panes.
 */
final class V2Pane {

	/**
	 * The Backups tab.
	 *
	 * @param Resource             $r     Server.
	 * @param array<string, mixed> $state Panels::state().
	 * @return array<string, mixed>|null
	 */
	public static function pane( Resource $r, array $state ): ?array {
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
			'add_price'   => Text::plain_text( (string) $b['add_price'] ),
			'remove_url'  => (string) $b['remove_url'],
			'can_restore' => (bool) $b['can_restore'],
			'can_delete'  => (bool) $b['can_delete'],
			'restore_warning' => (string) $state['snapshot_warnings']['restore'],
			'extra_disks' => (bool) $state['extra_disks']['items'],
			'phrase'      => Text::phrase( 'RESTORE' ),
		);
	}
}

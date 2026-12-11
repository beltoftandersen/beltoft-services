<?php
/**
 * The tabs of one dedicated server in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\ManualServer;

use BeltoftServices\Account\V2\Head;
use BeltoftServices\Phrases;
use BeltoftServices\Proxmox\Vm\Tiles;
use BeltoftServices\Resource;
use BeltoftServices\Usage\CustomerDelete;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page (ManualServerPanel::account() and the sections ControlsPanel prints) has one page of sections; the dashboard groups them in
 * tabs, each built from the same builders: ManualServerPanel::parts(), CustomerDelete, ImageCatalog and ServerControls::reinstall_state().
 * The controls themselves (power, rescue, reverse DNS, firewall) are read by the page from the classic route resources/<id>/dedicated, as the
 * classic page does, so no call to the supplier is part of any answer here. No password is ever part of an answer.
 */
final class V2Panes {

	/**
	 * The tabs: slug => title (the sections of the classic page, grouped).
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		return array(
			'overview'  => __( 'Overview', 'beltoft-services' ),
			'power'     => __( 'Restart and power', 'beltoft-services' ),
			'rescue'    => __( 'Rescue system', 'beltoft-services' ),
			'network'   => __( 'Network', 'beltoft-services' ),
			'reinstall' => __( 'Reinstall', 'beltoft-services' ),
		);
	}

	/**
	 * The panes, by tab slug. Read from what the site stores.
	 *
	 * @param Resource $r Server.
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( Resource $r ): array {
		$parts  = ManualServerPanel::parts( $r );
		$delete = null;
		$kind   = CustomerDelete::kind( $r );

		if ( 'dedicated' === $kind ) {
			$word   = CustomerDelete::word( $r );
			$fixed  = CustomerDelete::CONFIRM === $word;
			$delete = array(
				'title'   => __( 'Delete server', 'beltoft-services' ),
				'text'    => CustomerDelete::text( $kind ),
				'licence' => CustomerDelete::licence_note( $r ),
				'ask'     => __( 'Delete this server? All its data is deleted at once and cannot be brought back. This cannot be undone. Billing stops in the hour you delete it.', 'beltoft-services' ),
				'word'    => array( 'send' => $word, 'shown' => $fixed ? Phrases::shown( $word ) : $word ),
			);
		}

		$name = (string) $r->get( 'server_name' );

		$panes = array(
			'overview'  => array(
				'delivered' => (int) $r->get( ManualServerDelivery::READY_AT ) > 0,
				'minutes'   => ManualServerDelivery::promise_minutes(),
				'specs'     => array(
					'server'   => $parts['server'],
					'cpu'      => $parts['cpu'],
					'memory'   => $parts['memory'],
					'storage'  => $parts['storage'],
					'location' => $parts['location'],
				),
				'ips'       => $parts['ips'],
				'ipv6'      => $parts['ipv6'],
				'login'     => $parts['login'],
				'billing'   => CustomerDelete::billing_note( 'dedicated' ),
			),
			'power'     => array(),
			'rescue'    => array(),
			'network'   => array(),
			'reinstall' => array(
				'phrase' => '' === $name ? null : array( 'send' => $name, 'shown' => $name ),
			),
		);

		// The Delete tab, the last one: only where a delete is offered. Its blocker is live and comes with the page's live part.
		if ( null !== $delete ) {
			$panes['delete'] = $delete;
		}

		return $panes;
	}

	/**
	 * What the page reads on every request: the head, whether the controls and the root password are there, the reinstall and what stops a cancel.
	 * Everything is read from what the site stores; the supplier is asked by the page, through the classic route.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>
	 */
	public static function live( Resource $r ): array {
		$delivered = (int) $r->get( ManualServerDelivery::READY_AT ) > 0;
		$kind      = CustomerDelete::kind( $r );

		return array(
			'head'       => Head::of( $r ),
			'paused'     => 'paused' === (string) $r->get( 'state' ),
			'controls'   => ServerControls::number( $r ) > 0,
			'can_reveal' => $delivered && ManualServerDelivery::has_root_password( $r ),
			'reinstall'  => array(
				'state'  => ServerControls::reinstall_state( $r ),
				'images' => self::images(),
			),
			'blocker'    => 'dedicated' === $kind ? CustomerDelete::blocker( $r ) : null,
		);
	}

	/**
	 * The systems the reinstall offers: one tile per family with its versions, as the classic form groups them (Tiles::family_items()).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function images(): array {
		$groups = array();

		foreach ( Tiles::family_items( ImageCatalog::entries( DedicatedReinstall::images() ), '' ) as $item ) {
			$versions = json_decode( (string) ( $item['attrs']['data-versions'] ?? '' ), true );
			$list     = array();

			foreach ( is_array( $versions ) ? $versions : array() as $v ) {
				$list[] = array( 'value' => (string) $v['value'], 'label' => (string) $v['short'] );
			}

			$groups[] = array(
				'value'    => (string) $item['value'],
				'name'     => (string) $item['name'],
				'line'     => (string) $item['line'],
				'logo'     => Tiles::os_logo_file( 0, (string) $item['name'], '' ),
				'versions' => $list,
			);
		}

		return $groups;
	}
}

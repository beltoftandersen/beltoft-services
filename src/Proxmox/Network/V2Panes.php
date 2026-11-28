<?php
/**
 * The Firewall, Network and IPv6 tabs of a server in the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Network;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Panes for beltoft_services_v2_server_panes, from the builders the classic tabs print (FirewallRules::view(), PrivateAttach::view(),
 * Ipv6Switch::view()). The firewall's rules and state are not here: the page reads them live from the firewall route and changes them with
 * its PUT, exactly as the classic script does. Nothing here is a secret (no fw_error, no MAC).
 */
final class V2Panes {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_server_panes', array( __CLASS__, 'panes' ), 20, 2 );
	}

	/**
	 * Answers beltoft_services_v2_server_panes.
	 *
	 * @param mixed $panes Panes so far.
	 * @param mixed $r     The server.
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( $panes, $r = null ): array {
		$panes = is_array( $panes ) ? $panes : array();

		if ( ! $r instanceof Resource ) {
			return $panes;
		}

		if ( FirewallRules::editable( $r ) ) {
			$view                    = FirewallRules::view( $r );
			$panes[ FirewallTab::SLUG ] = array(
				'fixed'   => array_map( 'strval', (array) $view['fixed'] ),
				'max'     => (int) $view['max'],
				'app'     => ! empty( $view['app'] ),
				'strings' => FirewallTab::strings(),
			);
		}

		if ( PrivateAttach::eligible( $r ) ) {
			$view = PrivateAttach::view( $r );
			unset( $view['mac'] );
			$panes[ NetworkTab::SLUG ] = array( 'view' => $view, 'strings' => NetworkTab::strings() );
		}

		if ( Ipv6Switch::applies( $r ) ) {
			$view                    = Ipv6Switch::view( $r );
			$panes[ Ipv6Tab::SLUG ] = array(
				'view'    => $view,
				'add'     => Ipv6Switch::words( Ipv6Switch::ADD ),
				'remove'  => Ipv6Switch::words( Ipv6Switch::REMOVE ),
				'strings' => Ipv6Tab::strings(),
			);
		}

		return $panes;
	}
}

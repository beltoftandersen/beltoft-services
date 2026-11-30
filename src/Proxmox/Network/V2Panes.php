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
		add_filter( 'beltoft_services_v2_scripts', static fn( $files ) => array_merge( (array) $files, array( 'assets/fw-match.js', 'assets/v2/network-tabs.js' ) ), 20 );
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
				't'       => self::words(),
			);
		}

		if ( PrivateAttach::eligible( $r ) ) {
			$view = PrivateAttach::view( $r );
			unset( $view['mac'] );
			$panes[ NetworkTab::SLUG ] = array( 'view' => $view, 'strings' => NetworkTab::strings(), 't' => self::words() );
		}

		if ( Ipv6Switch::applies( $r ) ) {
			$view                    = Ipv6Switch::view( $r );
			$panes[ Ipv6Tab::SLUG ] = array(
				'view'    => $view,
				'add'     => Ipv6Switch::words( Ipv6Switch::ADD ),
				'remove'  => Ipv6Switch::words( Ipv6Switch::REMOVE ),
				'strings' => Ipv6Tab::strings(),
				't'       => self::words(),
			);
		}

		return $panes;
	}

	/**
	 * The words of these tabs that are not part of the classic tab's own strings (pane.t; the page reads them over the shared words).
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'addIpv6' => __( 'Add IPv6', 'beltoft-services' ),
			'addRule' => __( 'Add a rule', 'beltoft-services' ),
			'addToList' => __( 'Add to the list', 'beltoft-services' ),
			'addressRange' => __( 'Address range', 'beltoft-services' ),
			'addressesUpTo' => __( 'Addresses (up to 5, separated by commas)', 'beltoft-services' ),
			'alwaysInPlace' => __( 'Always in place', 'beltoft-services' ),
			'attach' => __( 'Attach', 'beltoft-services' ),
			'attached' => __( 'Attached', 'beltoft-services' ),
			'attaching' => __( 'Attaching', 'beltoft-services' ),
			'changing' => __( 'Changing', 'beltoft-services' ),
			'detach' => __( 'Detach', 'beltoft-services' ),
			'detaching' => __( 'Detaching', 'beltoft-services' ),
			'finishMove' => __( 'Finish the move', 'beltoft-services' ),
			'firewall' => __( 'Firewall', 'beltoft-services' ),
			'firewallText' => __( 'Choose which ports can be reached on your server. Changes take effect within a minute and need no SSH.', 'beltoft-services' ),
			'fwApp' => __( 'A server with a one-click app also has a firewall inside it (ufw). Open the port there as well, for example: sudo ufw allow 8080/tcp', 'beltoft-services' ),
			'fwNoApp' => __( 'Check whether a firewall is turned on inside the server. The port must be open there as well.', 'beltoft-services' ),
			'ipv6' => __( 'IPv6', 'beltoft-services' ),
			'ipv6Locked' => __( 'IPv6 cannot be removed from this server, because it has no IPv4 address.', 'beltoft-services' ),
			'ipv6Text' => __( 'An IPv6 address next to your IPv4 address. Your server keeps its IPv4 address.', 'beltoft-services' ),
			'moveHere' => __( 'Move to this network', 'beltoft-services' ),
			'moveUnfinished' => __( 'The move to the other network did not finish. The database may not answer on its private address until it does.', 'beltoft-services' ),
			'needsAttention' => __( 'Needs attention', 'beltoft-services' ),
			'netCheck' => __( 'To check inside the server, run this and look for the private address:', 'beltoft-services' ),
			'netText' => \BeltoftServices\Monitoring\GuestMemory::keep_term( __( 'A network that only your own servers share. Traffic on it never goes over the internet. It needs the guest agent (qemu-guest-agent) running in your server.', 'beltoft-services' ) ),
			'netTextDb' => __( 'A network that only your own servers share. Traffic on it never goes over the internet. The database is always on one private network: your servers on it reach the database on its private address.', 'beltoft-services' ),
			'newNetwork' => __( 'New network', 'beltoft-services' ),
			'newNetworkName' => __( 'Name of the new network', 'beltoft-services' ),
			'notAttached' => __( 'Not attached', 'beltoft-services' ),
			'off' => __( 'Off', 'beltoft-services' ),
			'on' => __( 'On', 'beltoft-services' ),
			'onlyThese' => __( 'Only these addresses', 'beltoft-services' ),
			'openPorts' => __( 'Open ports', 'beltoft-services' ),
			'otherServers' => __( 'Other servers on this network', 'beltoft-services' ),
			'port' => __( 'Port', 'beltoft-services' ),
			/* translators: an example port and an example port range */
			'portExample' => __( '8080 or 8000-8100', 'beltoft-services' ),
			'portNotAnswering' => __( 'If a port you opened does not answer', 'beltoft-services' ),
			'portOrRange' => __( 'Port or range', 'beltoft-services' ),
			'presetPing' => __( 'Ping', 'beltoft-services' ),
			'presetWeb' => __( 'Web', 'beltoft-services' ),
			'privateAddress' => __( 'Private address', 'beltoft-services' ),
			'privateNetwork' => __( 'Private network', 'beltoft-services' ),
			'protocol' => __( 'Protocol', 'beltoft-services' ),
			'removeIpv6' => __( 'Remove IPv6', 'beltoft-services' ),
			'server' => __( 'Server', 'beltoft-services' ),
			'what' => __( 'What', 'beltoft-services' ),
			'whoCanConnect' => __( 'Who can connect', 'beltoft-services' ),
		);
	}
}

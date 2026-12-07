<?php
/**
 * The words of the dedicated servers area of the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\ManualServer;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences (ManualServerPanel, ControlsPanel, ControlRoutes, ServerControls), in the page language: the scripts read
 * them as t.<key>. Every text is a text the classic page already has, so its Danish exists.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'dedSections'      => __( 'Dedicated servers', 'beltoft-services' ),
			'dedServer'        => __( 'Server', 'beltoft-services' ),
			'dedProcessor'     => __( 'Processor', 'beltoft-services' ),
			'dedMemory'        => __( 'Memory', 'beltoft-services' ),
			'dedStorage'       => __( 'Storage', 'beltoft-services' ),
			'dedLocation'      => __( 'Location', 'beltoft-services' ),
			'dedIp'            => __( 'IP address', 'beltoft-services' ),
			'dedIpv6'          => __( 'IPv6 network', 'beltoft-services' ),
			'dedLogin'         => __( 'Login', 'beltoft-services' ),
			'dedHost'          => __( 'Host name', 'beltoft-services' ),
			'dedSettingUp'     => /* translators: %d: minutes. */
			__( 'Your server is being set up. It is ready in up to %d minutes after your payment. We email you when it is ready, and the address appears here.', 'beltoft-services' ),
			'dedPaused'        => __( 'Your server is switched off because the usage account has an unpaid invoice. Pay it to switch the server on again.', 'beltoft-services' ),
			'dedRootPassword'  => __( 'Root password', 'beltoft-services' ),
			'dedShowRoot'      => __( 'Show root password', 'beltoft-services' ),
			'dedRootCode'      => __( 'We email you a code before the password is shown.', 'beltoft-services' ),
			'dedRootNote'      => __( 'This is your root password. Keep it safe, and change it after you log in.', 'beltoft-services' ),
			'dedUnavailable'   => __( 'These controls are available once your server is delivered. If it was set up by hand, we do these for you: write to support.', 'beltoft-services' ),
			'dedNotAvailable'  => __( 'Not available for this server.', 'beltoft-services' ),
			'dedLoading'       => __( 'Loading the controls...', 'beltoft-services' ),
			'dedPower'         => __( 'Restart and power', 'beltoft-services' ),
			'dedPowerNote'     => __( 'A restart is a software restart. The hardware reset and the power button need a code we email to you. Switch on sends the signal that starts a server that is off.', 'beltoft-services' ),
			'dedConfirmReset'  => __( 'Do this now? Anything not saved on the server is lost.', 'beltoft-services' ),
			'dedSwitchOn'      => __( 'Switch on', 'beltoft-services' ),
			'dedRescue'        => __( 'Rescue system', 'beltoft-services' ),
			'dedRescueNote'    => __( 'A small system that starts from the network instead of your disks, to repair or copy data. With your SSH key you log in as root with the key; without one we show you a password after a code we email to you.', 'beltoft-services' ),
			'dedRescueBoot'    => __( 'Start the rescue system and restart', 'beltoft-services' ),
			'dedRescueOn'      => __( 'Switch on for the next start', 'beltoft-services' ),
			'dedRescueOff'     => __( 'Switch off', 'beltoft-services' ),
			'dedRescueIs'      => __( 'The rescue system is on. It starts the next time the server starts.', 'beltoft-services' ),
			'dedRescueIsNot'   => __( 'The rescue system is off.', 'beltoft-services' ),
			'dedShowRescue'    => __( 'Show rescue password', 'beltoft-services' ),
			'dedRescueNotePw'  => __( 'This is the root password of the rescue system. It works until the rescue system is switched off.', 'beltoft-services' ),
			'dedNetwork'       => __( 'Network', 'beltoft-services' ),
			'dedRdns'          => __( 'Reverse DNS', 'beltoft-services' ),
			'dedRdnsNote'      => __( 'The host name that an address resolves to. You can set it for the IPv4 address and for addresses inside the IPv6 network of the server. The name should point back to the address.', 'beltoft-services' ),
			'dedAddress'       => __( 'Address', 'beltoft-services' ),
			'dedIpv6Hint'      => __( 'An address inside', 'beltoft-services' ),
			'dedFirewall'      => __( 'Firewall', 'beltoft-services' ),
			'dedFirewallNote'  => __( 'Rules for incoming traffic. A rule set that does not accept SSH (TCP port 22) from anywhere can lock you out: you then need a code we email to you.', 'beltoft-services' ),
			'dedFwActive'      => __( 'Active', 'beltoft-services' ),
			'dedFwOff'         => __( 'Off', 'beltoft-services' ),
			'dedFwAdd'         => __( 'Add a rule', 'beltoft-services' ),
			'dedFwSave'        => __( 'Apply the firewall', 'beltoft-services' ),
			'dedFwName'        => __( 'Name', 'beltoft-services' ),
			'dedFwVersion'     => __( 'IP version', 'beltoft-services' ),
			'dedFwSource'      => __( 'From address', 'beltoft-services' ),
			'dedFwPort'        => __( 'To port', 'beltoft-services' ),
			'dedFwProto'       => __( 'Protocol', 'beltoft-services' ),
			'dedFwAction'      => __( 'Action', 'beltoft-services' ),
			'dedAccept'        => __( 'Accept', 'beltoft-services' ),
			'dedDiscard'       => __( 'Discard', 'beltoft-services' ),
			'dedAny'           => __( 'Any', 'beltoft-services' ),
			'dedReinstall'     => __( 'Reinstall', 'beltoft-services' ),
			'dedReinstallRun'  => __( 'A reinstall is running. It takes about 15 minutes.', 'beltoft-services' ),
			'dedReinstallFail' => __( 'The last reinstall did not finish. We have been told. You can try again.', 'beltoft-services' ),
			'dedReinstallNone' => __( 'A reinstall is not available for this server right now.', 'beltoft-services' ),
			'dedReinstallWarn' => __( 'This erases all disks of the server and installs the system you choose. It cannot be undone. Take a copy of your data first.', 'beltoft-services' ),
			'dedReinstallKeys' => __( 'When it is done you log in as root. If you gave us an SSH key at checkout, the key is installed and there is no password. Otherwise a new root password is shown here after a code we email to you.', 'beltoft-services' ),
			'dedSystem'        => __( 'System', 'beltoft-services' ),
			'dedChoose'        => __( 'Choose a system.', 'beltoft-services' ),
			'dedErase'         => __( 'Erase and reinstall', 'beltoft-services' ),
			'dedReinstallDone' => __( 'The reinstall has started. It takes about 15 minutes.', 'beltoft-services' ),
		);
	}
}

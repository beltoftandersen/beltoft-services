<?php
/**
 * The shared words of the server page in the v2 dashboard (data.t).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;


defined( 'ABSPATH' ) || exit;

/**
 * The words the scripts of the server page read as t.<key>: the classic page's strings where one exists. A feature whose tab has words
 * of its own sends them with its pane (pane.t; Proxmox\Network\V2Panes::words(), Proxmox\Console\V2Pane::words()).
 */
final class V2Words {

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
			'usage'         => __( 'Usage', 'beltoft-services' ),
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
			'appClassic'    => __( 'The login, the change of domain and the licence tier of the app are in the current My Account.', 'beltoft-services' ),
		);
	}
}

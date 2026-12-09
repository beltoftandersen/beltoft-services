<?php
/**
 * The words of the backup storage area of the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. Every text is a text the classic page
 * (StoragePanel, StorageActions, StorageRoutes) already has, so its Danish exists.
 */
final class V2Words {

	/**
	 * The words with the days a lapsed box is kept (the product's own retention), when there is a number.
	 *
	 * @param array<string, string> $words      Words.
	 * @param int                   $product_id Product of the box's license.
	 * @return array<string, string>
	 */
	public static function with_hold( array $words, int $product_id ): array {
		$days = \BeltoftServices\Product::retention_days( $product_id );

		if ( $days > 0 ) {
			/* translators: %d: days the files of a lapsed box are kept */
			$words['storageHold'] = sprintf( _n( 'Access is off while your subscription is on hold. Your files are kept for %d day. Renew the subscription to turn access on again.', 'Access is off while your subscription is on hold. Your files are kept for %d days. Renew the subscription to turn access on again.', $days, 'beltoft-services' ), $days );
		}

		return $words;
	}

	/**
	 * The words of the storage pages.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'storageSections'     => __( 'Online backup', 'beltoft-services' ),
			'storageLocation'     => __( 'Location', 'beltoft-services' ),
			'storageSpace'        => __( 'Space used', 'beltoft-services' ),
			'storageSpaceNote'    => __( 'Snapshots use space from your storage.', 'beltoft-services' ),
			'storageConnection'   => __( 'Connection', 'beltoft-services' ),
			'storageHost'         => __( 'Host', 'beltoft-services' ),
			'storageUser'         => __( 'User', 'beltoft-services' ),
			'storagePort'         => __( 'Port', 'beltoft-services' ),
			'storageSftp'         => __( 'SFTP and SCP', 'beltoft-services' ),
			'storageSsh'          => __( 'rsync, borg and SFTP over SSH', 'beltoft-services' ),
			'storageOff'          => __( 'Off', 'beltoft-services' ),
			'storageTlsHost'      => __( 'Host for SMB and WebDAV', 'beltoft-services' ),
			'storagePassword'     => __( 'Password', 'beltoft-services' ),
			'storageShow'         => __( 'Show password', 'beltoft-services' ),
			'storageChange'       => __( 'Change password', 'beltoft-services' ),
			'storageCodeNote'     => __( 'We email you a code before the password is shown or changed. You can also log in with an SSH key: log in once with the password and add your public key to the file .ssh/authorized_keys on the storage.', 'beltoft-services' ),
			'storagePasswordNote' => __( 'This is your password. Keep it safe.', 'beltoft-services' ),
			'storageResetAsk'     => __( 'Change the password? The old password stops working.', 'beltoft-services' ),
			'storageSettingUp'    => __( 'Your backup storage is being set up. The connection details appear here as soon as it is ready.', 'beltoft-services' ),
			'storageHold'         => __( 'Access is off while your subscription is on hold. Your files are kept for a limited time. Renew the subscription to turn access on again.', 'beltoft-services' ),
			'storageAccess'       => __( 'Access', 'beltoft-services' ),
			'storageAlwaysOn'     => __( 'SFTP and SCP are always on and cannot be switched off.', 'beltoft-services' ),
			'storageSshPort'      => __( 'rsync, borg and SFTP over SSH (port 23)', 'beltoft-services' ),
			'storageSmb'          => __( 'SMB', 'beltoft-services' ),
			'storageWebdav'       => __( 'WebDAV', 'beltoft-services' ),
			'storageSaveAccess'   => __( 'Save access', 'beltoft-services' ),
			'storageSnapshots'    => __( 'Snapshots', 'beltoft-services' ),
			'storageSnapNote'     => __( 'A snapshot is a copy of the storage as it is now. Restoring one puts everything back as it was and removes newer snapshots.', 'beltoft-services' ),
			'storageSnapNone'     => __( 'There are no snapshots yet.', 'beltoft-services' ),
			'storageAutomatic'    => __( 'automatic', 'beltoft-services' ),
			'storageRestore'      => __( 'Restore', 'beltoft-services' ),
			'storageRestoreAsk'   => __( 'Restore this snapshot? Files changed since then are lost, and newer snapshots are removed.', 'beltoft-services' ),
			'storageDropAsk'      => __( 'Delete this snapshot?', 'beltoft-services' ),
			'storageTake'         => __( 'Take a snapshot', 'beltoft-services' ),
			'storagePlan'         => __( 'Automatic snapshots', 'beltoft-services' ),
			'storagePlanOff'      => __( 'Off', 'beltoft-services' ),
			'storageDay'          => __( 'Every day', 'beltoft-services' ),
			'storageWeek'         => __( 'Every week', 'beltoft-services' ),
			'storageMonth'        => __( 'Every month', 'beltoft-services' ),
			'storageHour'         => __( 'at hour (UTC)', 'beltoft-services' ),
			'storageCommands'     => __( 'Commands', 'beltoft-services' ),
			'storageCommandsNote' => __( 'Replace /path/to/data with the folder you want to back up. The tools ask for the password, or use your SSH key.', 'beltoft-services' ),
			'storageCommand'      => __( 'Command', 'beltoft-services' ),
			'storageEncrypt'      => __( 'Encrypt your backups', 'beltoft-services' ),
			'storageEncryptText'  => __( 'Encrypt your backups before they leave your server. borg with repokey-blake2 and restic encrypt by default. We cannot read your files and we do not hold your key. If you lose the key, the backup cannot be opened.', 'beltoft-services' ),
		);
	}
}

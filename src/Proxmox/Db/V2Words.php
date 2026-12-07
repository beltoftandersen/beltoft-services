<?php
/**
 * The words of the Databases area of the v2 dashboard (data.t), apart from the ones every server page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. The names start with db where the classic
 * page's wording is database-specific; the rest are the shared words with the database's own sentence.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'port'                 => __( 'Port', 'beltoft-services' ),
			'stopped'              => __( 'Stopped', 'beltoft-services' ),
			'downloadCa'           => __( 'Download CA certificate', 'beltoft-services' ),
			'passwordAlso'         => __( 'It is also filled in to the connection lines above.', 'beltoft-services' ),
			'privateReach'         => __( 'Reachable from your servers on the private network.', 'beltoft-services' ),
			'publicReach'          => __( 'From anywhere on the internet, for the addresses on your access list (see the Access tab):', 'beltoft-services' ),
			'startFirst'           => __( 'Start the database first.', 'beltoft-services' ),
			'statusReady'          => __( 'Ready', 'beltoft-services' ),
			'statusBuilding'       => __( 'Being set up', 'beltoft-services' ),
			'statusPaused'         => __( 'Paused', 'beltoft-services' ),
			'statusRestoring'      => __( 'Being restored', 'beltoft-services' ),
			'statusFailed'         => __( 'Not available', 'beltoft-services' ),
			'storageGrowing'       => __( 'Your storage is being made larger. The new size appears here when it is ready. Your database stays available. You can leave this page.', 'beltoft-services' ),
			'storageMore'          => __( 'You can make the storage larger. It cannot be made smaller again, and the extra storage is part of your database plan until the database is deleted. Your database stays available.', 'beltoft-services' ),
			'storageFull'          => __( 'No more storage available right now.', 'beltoft-services' ),
			'dbSections'           => __( 'Database sections', 'beltoft-services' ),
			'dbAddAddress'         => __( 'Add address', 'beltoft-services' ),
			'dbAdded'              => __( 'Added', 'beltoft-services' ),
			'dbAddressOrRange'     => __( 'Address or range', 'beltoft-services' ),
			'dbAllowMine'          => __( 'Allow my address', 'beltoft-services' ),
			'dbApplied'            => __( 'The change is applied.', 'beltoft-services' ),
			'dbApplying'           => __( 'Applying the change. This can take a minute.', 'beltoft-services' ),
			'dbNotApplied'         => __( 'The change could not be applied. We have been told. Please try again later.', 'beltoft-services' ),
			'dbBackupNightly'      => __( 'A backup of the whole database server is taken every night.', 'beltoft-services' ),
			'dbBackupsNone'        => __( 'Backups are not available for this database.', 'beltoft-services' ),
			'dbBothAddresses'      => __( 'The database has an IPv6 and an IPv4 address. Use the one your connection has.', 'beltoft-services' ),
			'dbCaFile'             => __( 'The command expects the certificate file ca.crt in the folder you run it from.', 'beltoft-services' ),
			'dbCertificate'        => __( 'Certificate', 'beltoft-services' ),
			'dbChangeApplying'     => __( 'A change is being applied. This can take a minute.', 'beltoft-services' ),
			'dbCommand'            => __( 'Command', 'beltoft-services' ),
			'dbConfirmRemove'      => __( 'Remove this address from the list?', 'beltoft-services' ),
			'dbConnectLead'        => __( 'Four things decide whether you can connect from your own computer or server.', 'beltoft-services' ),
			'dbConnectTitle'       => __( 'Connect to your database', 'beltoft-services' ),
			'dbConnection'         => __( 'Connection', 'beltoft-services' ),
			'dbCurrent'            => /* translators: %s: value */
			__( 'Current setting: %s', 'beltoft-services' ),
			'dbEncrypted'          => __( 'All connections are encrypted. Replace PASSWORD with the password of the database.', 'beltoft-services' ),
			'dbEngine'             => __( 'Engine', 'beltoft-services' ),
			'dbFingerprint'        => __( 'SHA-256 fingerprint:', 'beltoft-services' ),
			'dbGetNewPassword'     => __( 'Get a new password', 'beltoft-services' ),
			'dbHintAddBelow'       => __( 'Add it under Who may connect, on the Access tab.', 'beltoft-services' ),
			'dbHintAllowed'        => /* translators: %s: value */
			__( 'Your current address %s is on the list.', 'beltoft-services' ),
			'dbHintMissing'        => /* translators: %s: value */
			__( 'Your current address is %s. It is not on the list yet.', 'beltoft-services' ),
			'dbHintOpen'           => __( 'The database is open to everyone, so every address may connect.', 'beltoft-services' ),
			'dbHintUnknown'        => __( 'We could not read your current address. Add the address you connect from under Who may connect, on the Access tab.', 'beltoft-services' ),
			'dbHintUnreachable'    => /* translators: %s: value */
			__( 'You are visiting from %s. The database has no address of that kind, so it cannot be reached from there. Use a connection that has the kind of address the database has.', 'beltoft-services' ),
			'dbHost'               => __( 'Host', 'beltoft-services' ),
			'dbIpv4Address'        => __( 'IPv4 address', 'beltoft-services' ),
			'dbIpv6Address'        => __( 'IPv6 address', 'beltoft-services' ),
			/* translators: %s: address of a test page. */
			'dbIpv6OnlyText'       => __( 'This database has an IPv6 address only. To connect from outside, your own connection needs IPv6. Test it at %s. Applications on your private network are not affected.', 'beltoft-services' ),
			'dbLabel'              => __( 'Label', 'beltoft-services' ),
			'dbLabelOptional'      => __( 'Label (optional)', 'beltoft-services' ),
			'dbLastBackup'         => __( 'Last backup', 'beltoft-services' ),
			'dbLastDump'           => /* translators: %s: value */
			__( 'Last nightly dump: %s', 'beltoft-services' ),
			'dbLimitAccess'        => __( 'Limit access to the list', 'beltoft-services' ),
			'dbListWhileRunning'   => __( 'The list can be changed while the database runs.', 'beltoft-services' ),
			'dbMemoryFull'         => __( 'When memory is full', 'beltoft-services' ),
			'dbMemoryText'         => __( 'The database keeps its data in memory. This decides what it does when the memory limit is reached. The change applies at once and stays after a restart.', 'beltoft-services' ),
			'dbMyAddress'          => __( 'My address', 'beltoft-services' ),
			'dbName'               => __( 'Database', 'beltoft-services' ),
			'dbNeedsV6'            => __( 'Your own connection needs IPv6, unless you add an IPv4 address.', 'beltoft-services' ),
			'dbNewPassword'        => __( 'New password', 'beltoft-services' ),
			'dbNoAddress'          => __( 'No address is allowed yet.', 'beltoft-services' ),
			'dbNoPublic'           => __( 'This database has no public IP address. It is reachable from your servers on the private network.', 'beltoft-services' ),
			'dbNoneYet'            => __( 'None yet', 'beltoft-services' ),
			'dbOnlyThese'          => __( 'Only these addresses can reach the database over its public addresses. Everything else is refused.', 'beltoft-services' ),
			'dbOpenEveryone'       => __( 'Open to everyone', 'beltoft-services' ),
			'dbOpenNetwork'        => __( 'Open the Network tab', 'beltoft-services' ),
			'dbOpenText'           => __( 'Use this only when your application has no fixed address. Anyone on the internet can then try to log in to your database. The password and the encrypted connection still protect it. We email you when it is turned on.', 'beltoft-services' ),
			'dbPillBad'            => __( 'Your address is not allowed', 'beltoft-services' ),
			'dbPillOk'             => __( 'Your address is allowed', 'beltoft-services' ),
			'dbPolicyStart'        => __( 'Applying the setting. This can take a minute.', 'beltoft-services' ),
			'dbPower'              => __( 'Power', 'beltoft-services' ),
			'dbPrivateAddress'     => __( 'Private address', 'beltoft-services' ),
			'dbPutOnNetwork'       => __( 'Put your server on the same private network as the database. The Network tab shows how.', 'beltoft-services' ),
			'dbRemoveBackupsText'  => __( 'If you remove backups, all backups of this database are deleted.', 'beltoft-services' ),
			'dbRemoveV4'           => __( 'Remove the IPv4 address', 'beltoft-services' ),
			'dbRemoveV4Text'       => __( 'Applications that connect through this address will stop working when it is removed. Your database restarts once, which takes about a minute.', 'beltoft-services' ),
			'dbReplacePassword'    => __( 'Replace the password', 'beltoft-services' ),
			'dbReplaceText'        => __( 'We make a new random password and show it to you once. You do not choose it. The old password stops working at once, so applications that use it must be changed.', 'beltoft-services' ),
			'dbResetStart'         => __( 'Making a new password. This can take a minute.', 'beltoft-services' ),
			'dbResetting'          => __( 'A new password is being made. This can take a minute.', 'beltoft-services' ),
			'dbRestoreRunning'     => __( 'A restore is running. It can take several minutes.', 'beltoft-services' ),
			'dbRestoreStart'       => __( 'Restoring the database. This can take several minutes.', 'beltoft-services' ),
			'dbRestoreText'        => __( 'Restoring puts the whole database server back to the backup. Everything after this backup is lost. The database is not available while it is restored. The password goes back to the one the backup had. The address stays.', 'beltoft-services' ),
			'dbSetting'            => __( 'Setting', 'beltoft-services' ),
			'dbShutdownStart'      => __( 'Shutting down the database. This can take a minute.', 'beltoft-services' ),
			'dbShutdownText'       => __( 'Shut down the database? It stays off until you start it, and applications cannot reach it while it is off.', 'beltoft-services' ),
			'dbStartStart'         => __( 'Starting the database. This can take a minute.', 'beltoft-services' ),
			'dbStep1'              => __( 'Your address must be on the allowed list.', 'beltoft-services' ),
			'dbStep3'              => __( 'Use these details:', 'beltoft-services' ),
			'dbStep4'              => __( 'Or connect from your own server over the private network. No list and no IPv4 address are needed then.', 'beltoft-services' ),
			'dbStoppedNotice'      => __( 'The database is stopped. It cannot be reached until you start it.', 'beltoft-services' ),
			'dbStorage'            => __( 'Storage', 'beltoft-services' ),
			'dbUseMine'            => __( 'Use my current IP', 'beltoft-services' ),
			'dbUser'               => __( 'User', 'beltoft-services' ),
			'dbV4Adding'           => __( 'An IPv4 address is being added. It appears here when it is ready.', 'beltoft-services' ),
			'dbV4AddingLong'       => __( 'Your public IP address is being added. Your database restarts once, which takes about a minute. The address appears here when it is ready. You can leave this page.', 'beltoft-services' ),
			'dbV4Makes'            => __( 'An IPv4 address makes your database reachable over IPv4 too, for the addresses you allow. Some networks and applications still have no IPv6.', 'beltoft-services' ),
			'dbV4MakesPrivate'     => __( 'Your database is reachable from your servers on the private network. A public IP address makes it reachable from elsewhere too, for the addresses you allow.', 'beltoft-services' ),
			'dbV4PriceRestart'     => /* translators: %s: value */
			__( 'Price: %s. Your database restarts once, which takes about a minute.', 'beltoft-services' ),
			'dbV4Restart'          => __( 'Your database restarts once, which takes about a minute.', 'beltoft-services' ),
			'dbV4Only'             => __( 'The database has an IPv4 address. Your own connection needs IPv4.', 'beltoft-services' ),
			'dbV4Removing'         => __( 'The public IP address is being removed. Your database restarts once.', 'beltoft-services' ),
			'dbWho'                => __( 'Who may connect', 'beltoft-services' ),
			'dbWorldNotice'        => __( 'The database is open to everyone. Anyone on the internet can try to log in. The list below is not used while this is on.', 'beltoft-services' ),
		);
	}
}

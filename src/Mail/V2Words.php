<?php
/**
 * The words of the Email area of the v2 dashboard (data.t), apart from the ones every server page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. Every name starts with mail. A word that the
 * server pages share (copy, delete, working, the password reveal) is not repeated here: the page uses the shared one.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'mailSections'       => __( 'Email sections', 'beltoft-services' ),
			'mailPlan'           => __( 'Plan', 'beltoft-services' ),
			'mailMailboxes'      => __( 'Mailboxes', 'beltoft-services' ),
			'mailOnDomain'       => __( 'On this domain', 'beltoft-services' ),
			'mailSizeEach'       => __( 'Size of each', 'beltoft-services' ),
			'mailAliasesAllowed' => __( 'Aliases allowed', 'beltoft-services' ),
			'mailAliases'        => __( 'Aliases', 'beltoft-services' ),
			'mailMailbox'        => __( 'Mailbox', 'beltoft-services' ),
			'mailStorage'        => __( 'Storage', 'beltoft-services' ),
			'mailNoBoxes'        => __( 'You have no mailboxes yet. Make the first one below.', 'beltoft-services' ),
			'mailPaused'         => __( 'Paused', 'beltoft-services' ),
			'mailHeld'           => __( 'Sending on hold', 'beltoft-services' ),
			'mailActive'         => __( 'Active', 'beltoft-services' ),
			'mailSenderName'     => __( 'The name recipients see when you send is set where you write your mail: in webmail under Settings, Identities, or in the settings of your mail program.', 'beltoft-services' ),
			'mailShowDns'        => __( 'Show the DNS records', 'beltoft-services' ),
			'mailNewPassword'    => __( 'New password', 'beltoft-services' ),
			'mailNewPasswordText' => __( 'The old password stops working at once. We email you a code to confirm.', 'beltoft-services' ),
			'mailRepeat'         => __( 'Repeat the password', 'beltoft-services' ),
			'mailPassword'       => __( 'Password', 'beltoft-services' ),
			'mailSetPassword'    => __( 'Set new password', 'beltoft-services' ),
			'mailResetStart'     => __( 'Setting the new password…', 'beltoft-services' ),
			/* translators: %s: email address. */
			'mailPasswordSet'    => __( 'The new password of %s is set. The old one no longer works.', 'beltoft-services' ),
			'mailPasswordFor'    => /* translators: %s: mailbox address. */ __( 'New password for %s.', 'beltoft-services' ),
			'mailBoxReady'       => /* translators: %s: the mailbox address. */ __( 'The mailbox %s is ready. Sign in with the password you chose.', 'beltoft-services' ),
			'mailDeleteText'     => __( 'Every message in the mailbox is deleted for good. This cannot be undone.', 'beltoft-services' ),
			'mailDeleteMailbox'  => __( 'Delete mailbox', 'beltoft-services' ),
			'mailDeleting'       => __( 'Deleting…', 'beltoft-services' ),
			'mailNewMailbox'     => __( 'New mailbox', 'beltoft-services' ),
			'mailNoRoom'         => __( 'Your plan has no room for more mailboxes. Delete a mailbox or change to a larger plan.', 'beltoft-services' ),
			'mailChangePlan'     => __( 'Change plan', 'beltoft-services' ),
			'mailEachHas'        => /* translators: %s: size of a mailbox, such as 5 GB */ __( 'Each mailbox has %s of storage. You choose its password below.', 'beltoft-services' ),
			'mailLocal'          => __( 'Name before the @', 'beltoft-services' ),
			'mailNameShown'      => __( 'Name shown (optional)', 'beltoft-services' ),
			'mailSizeGb'         => /* translators: %s: the plan's size of a mailbox, such as 5 GB */ __( 'Size in GB (up to %s, empty for the full size)', 'beltoft-services' ),
			'mailCreate'         => __( 'Create mailbox', 'beltoft-services' ),
			'mailCreating'       => __( 'Making the mailbox…', 'beltoft-services' ),
			'mailPwLength'       => /* translators: 1: shortest length, 2: longest length. */ __( 'The password must be %1$d to %2$d characters long.', 'beltoft-services' ),
			'mailPwControl'      => __( 'The password cannot contain control characters.', 'beltoft-services' ),
			'mailPwSpace'        => __( 'The password cannot start or end with a space.', 'beltoft-services' ),
			'mailPwMix'          => __( 'The password needs at least one letter and one digit.', 'beltoft-services' ),
			'mailPwAddress'      => __( 'The password cannot contain the mailbox address.', 'beltoft-services' ),
			'mailPwLocal'        => __( 'The password cannot contain the name before the @ of the mailbox.', 'beltoft-services' ),
			'mailPwSame'         => __( 'The two passwords are not the same.', 'beltoft-services' ),
			'mailDomainsTitle'   => __( 'Domains in this plan', 'beltoft-services' ),
			'mailPartOf'         => /* translators: 1: the name of the plan, such as Team, 2: the first domain of the plan, as a link */ __( 'Part of the %1$s plan of %2$s', 'beltoft-services' ),
			'mailRemoveDomain'   => __( 'Remove this domain', 'beltoft-services' ),
			'mailRemoveLater'    => __( 'You can remove a domain when the plan is active again.', 'beltoft-services' ),
			'mailRemoveFirst'    => __( 'Delete the mailboxes on this domain first.', 'beltoft-services' ),
			'mailRemoving'       => __( 'Removing the domain…', 'beltoft-services' ),
			'mailPlanFull'       => __( 'Your plan has no room for another domain.', 'beltoft-services' ),
			'mailOurs'           => __( 'One of your domains with us', 'beltoft-services' ),
			'mailOwn'            => __( 'A domain at another provider', 'beltoft-services' ),
			'mailOwnHelp'        => __( 'You add a few DNS records at your provider. We show you which ones, starting with one that proves the domain is yours.', 'beltoft-services' ),
			'mailAddDomain'      => __( 'Add domain', 'beltoft-services' ),
			'mailAdding'         => __( 'Adding the domain…', 'beltoft-services' ),
			'mailRegister'       => __( 'Register a new domain', 'beltoft-services' ),
			'mailTransfer'       => __( 'Transfer a domain to us', 'beltoft-services' ),
			'mailNoAliases'      => __( 'You have no aliases yet.', 'beltoft-services' ),
			'mailAliasGoes'      => /* translators: %s: the addresses an alias passes mail on to */ __( 'Mail goes on to %s', 'beltoft-services' ),
			'mailAliasAsk'       => __( 'Delete this alias?', 'beltoft-services' ),
			'mailNewAlias'       => __( 'New alias', 'beltoft-services' ),
			'mailAliasesWhenReady' => __( 'You can make aliases when your email domain is ready.', 'beltoft-services' ),
			'mailAliasNoRoom'    => __( 'Your plan has no room for more aliases.', 'beltoft-services' ),
			'mailAliasExample'   => _x( 'sales', 'example alias name', 'beltoft-services' ),
			'mailPassOn'         => __( 'Pass mail on to', 'beltoft-services' ),
			'mailMakeBoxFirst'   => __( 'Make a mailbox first. An alias passes mail on to mailboxes in this domain.', 'beltoft-services' ),
			'mailOtherAddresses' => __( 'Other addresses', 'beltoft-services' ),
			'mailAddresses'      => __( 'Addresses', 'beltoft-services' ),
			'mailOnePerLine'     => __( 'One address per line, also outside this domain. Up to ten addresses in all.', 'beltoft-services' ),
			'mailChooseBoxes'    => __( 'Choose one or more mailboxes. Up to ten.', 'beltoft-services' ),
			'mailCreateAlias'    => __( 'Create alias', 'beltoft-services' ),
			'mailAliasing'       => __( 'Making the alias…', 'beltoft-services' ),
			'mailDnsTitle'       => __( 'DNS records', 'beltoft-services' ),
			'mailDnsWhenReady'   => __( 'The records appear here when your email domain is ready.', 'beltoft-services' ),
			'mailNeeded'         => __( 'Needed', 'beltoft-services' ),
			'mailRecommended'    => __( 'Recommended', 'beltoft-services' ),
			'mailDnsName'        => __( 'Name', 'beltoft-services' ),
			'mailDnsValue'       => __( 'Value', 'beltoft-services' ),
			'mailDnsPriority'    => __( 'Priority', 'beltoft-services' ),
			'mailDnsMerged'      => __( 'Use this instead', 'beltoft-services' ),
			'mailDnsCount'       => /* translators: 1: records found, 2: records in all. */ __( '%1$d of %2$d records found', 'beltoft-services' ),
			'mailCheckNow'       => __( 'Check now', 'beltoft-services' ),
			'mailTryAgain'       => __( 'Try again', 'beltoft-services' ),
			'mailChecking'       => __( 'Looking at your DNS. This can take a few seconds.', 'beltoft-services' ),
			'mailChecked'        => __( 'Checked.', 'beltoft-services' ),
			'mailProofNot'       => __( 'Checked. The proof record is not found yet. Add it on the DNS tab, then check again.', 'beltoft-services' ),
			'mailRetrying'       => __( 'We are setting up your email domain again. This can take a minute.', 'beltoft-services' ),
			'mailConnectTitle'   => __( 'Mail program settings', 'beltoft-services' ),
			'mailConnectNone'    => __( 'The settings appear here when email is set up.', 'beltoft-services' ),
			'mailConnectText'    => __( 'User name: the whole address, for example info@your-domain. Password: the password of the mailbox. Use an encrypted connection.', 'beltoft-services' ),
			'mailImap'           => __( 'Incoming, IMAP', 'beltoft-services' ),
			'mailPop'            => __( 'Incoming, POP3', 'beltoft-services' ),
			'mailSmtp'           => __( 'Outgoing, SMTP', 'beltoft-services' ),
			'mailSmtpPort'       => /* translators: %s: port number */ __( 'Outgoing, SMTP (port %s)', 'beltoft-services' ),
			'mailServer'         => __( 'Server', 'beltoft-services' ),
			'mailPort'           => __( 'Port', 'beltoft-services' ),
			'mailSecurity'       => __( 'Security', 'beltoft-services' ),
			'mailSsl'            => __( 'SSL/TLS', 'beltoft-services' ),
			'mailStarttls'       => __( 'STARTTLS', 'beltoft-services' ),
			'mailDav'            => /* translators: %s: calendar and contacts address */ __( 'Calendar and contacts (CalDAV and CardDAV): %s, with your full email address and the mailbox password.', 'beltoft-services' ),
			'mailGuide'          => __( 'Setup guide for your mail app', 'beltoft-services' ),
			'mailWebmail'        => __( 'Open webmail', 'beltoft-services' ),
			'mailYourPlan'       => __( 'Your plan', 'beltoft-services' ),
			'mailSendLimits'     => __( 'Sending limits', 'beltoft-services' ),
			'mailSendNote'       => __( 'When a limit is reached, sending is held back until the limit resets. Receiving is not affected.', 'beltoft-services' ),
		);
	}
}

<?php
/**
 * The words of the Account details area in the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences where one exists, in the page language: the scripts read them as t.<key>. Every name starts with acct.
 */
final class V2AccountWords {

	/**
	 * The words of the menu entries and of the list-less pages that are not in the data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function shell( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'account'         => __( 'Account details', 'beltoft-services' ),
			'account_support' => __( 'Support', 'beltoft-services' ),
		);
	}

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'acctSections'     => __( 'Account sections', 'beltoft-services' ),
			'acctDetails'      => __( 'Account details', 'beltoft-services' ),
			'acctFirst'        => __( 'First name', 'beltoft-services' ),
			'acctLast'         => __( 'Last name', 'beltoft-services' ),
			'acctDisplay'      => __( 'Display name', 'beltoft-services' ),
			'acctEmail'        => __( 'Email address', 'beltoft-services' ),
			'acctEdit'         => __( 'Edit details', 'beltoft-services' ),
			'acctSave'         => __( 'Save changes', 'beltoft-services' ),
			'acctPassword'     => __( 'Password change', 'beltoft-services' ),
			'acctChangePw'     => __( 'Change password', 'beltoft-services' ),
			'acctCurrentPw'    => __( 'Current password', 'beltoft-services' ),
			'acctNewPw'        => __( 'New password', 'beltoft-services' ),
			'acctConfirmPw'    => __( 'Confirm new password', 'beltoft-services' ),
			'acctPwText'       => __( 'The apps you connected to your account are disconnected when the password changes.', 'beltoft-services' ),
			'acctExpired'      => __( 'This page expired. Reload it and try again.', 'beltoft-services' ),
			'acctLanguage'     => __( 'Language', 'beltoft-services' ),
			'acctTwoFactor'    => __( 'Two-factor login', 'beltoft-services' ),
			'acctTwoFactorText' => __( 'Two-factor login is set up on the current My Account page.', 'beltoft-services' ),
			'acctTwoFactorOpen' => __( 'Open two-factor login settings', 'beltoft-services' ),
			'acctTokens'       => __( 'API tokens', 'beltoft-services' ),
			'acctTokensText'   => __( 'A token lets a script or a tool use your account over the API without your password. Anyone with a token can do what its access allows, so keep it private. It is shown once, and you can revoke it at any time.', 'beltoft-services' ),
			'acctName'         => __( 'Name', 'beltoft-services' ),
			'acctAccess'       => __( 'Access', 'beltoft-services' ),
			'acctCreated'      => __( 'Created', 'beltoft-services' ),
			'acctLastUsed'     => __( 'Last used', 'beltoft-services' ),
			'acctRevoke'       => __( 'Revoke', 'beltoft-services' ),
			'acctRevokeAsk'    => __( 'Revoke this token? Anything that uses it stops working.', 'beltoft-services' ),
			'acctNoTokens'     => __( 'You have no tokens.', 'beltoft-services' ),
			'acctCreate'       => __( 'Create token', 'beltoft-services' ),
			'acctNameNeeded'   => __( 'Enter a name for the token.', 'beltoft-services' ),
			'acctCreating'     => __( 'Creating the token…', 'beltoft-services' ),
			'acctReady'        => __( 'Your token is ready. Copy it now: it is not shown again.', 'beltoft-services' ),
			'acctFullHint'     => /* translators: %s: the account email with part of the name hidden. */ __( 'For Full access we email a code to %s.', 'beltoft-services' ),
			'acctDone'         => __( 'Done', 'beltoft-services' ),
			'acctNever'        => __( 'Never', 'beltoft-services' ),
			'acctDocsHow'      => __( 'Send your username and the token as HTTP Basic authentication over HTTPS. All replies are JSON.', 'beltoft-services' ),
			'acctDocsRef'      => __( 'Every request, parameter and reply is described in the API documentation.', 'beltoft-services' ),
			'acctDocsRead'     => __( 'Read the API documentation', 'beltoft-services' ),
			'acctGuide'        => __( 'How to use the API', 'beltoft-services' ),
			'acctGuideText'    => __( 'Send your username and token as HTTP Basic authentication over HTTPS. All replies are JSON. The examples use 123 for the id of a service; the ids are in the address of each service page.', 'beltoft-services' ),
			'acctGuideRequest' => __( 'Request', 'beltoft-services' ),
			'acctGuideWhat'    => __( 'What it does', 'beltoft-services' ),
			'acctGuideEnd'     => __( 'Every change made with a token is written to the history of the service. Passwords, console access and actions that destroy something, such as reinstall, restore and delete, are only available in your dashboard. Requests are limited per token; a reply of 429 means wait a minute.', 'beltoft-services' ),
			'acctClaude'       => __( 'Use with Claude (MCP)', 'beltoft-services' ),
			'acctClaudeText'   => __( 'Connect Claude to your account to ask about your servers, databases, domains and DNS in a chat. You choose what Claude may do when you connect, and you can disconnect it here at any time.', 'beltoft-services' ),
			'acctSwitchOn'     => __( 'Allow Claude (MCP) access: on.', 'beltoft-services' ),
			'acctSwitchOff'    => __( 'Allow Claude (MCP) access: off.', 'beltoft-services' ),
			'acctTurnOn'       => __( 'Turn on', 'beltoft-services' ),
			'acctTurnOff'      => __( 'Turn off', 'beltoft-services' ),
			'acctApp'          => __( 'Connected app', 'beltoft-services' ),
			'acctConnected'    => __( 'Connected', 'beltoft-services' ),
			'acctDisconnect'   => __( 'Disconnect', 'beltoft-services' ),
			'acctStale'        => __( '(works as Read and actions: reconnect to use full access)', 'beltoft-services' ),
			'acctReconnect'    => __( 'To change what an app may do, disconnect it and connect it again.', 'beltoft-services' ),
			'acctNoApps'       => __( 'No app is connected.', 'beltoft-services' ),
			'acctAudit'        => __( 'Recent actions by connected apps', 'beltoft-services' ),
			'acctCode'         => __( 'Claude Code (terminal)', 'beltoft-services' ),
			'acctNeedSwitch'   => __( 'Claude can only connect after you switch on "Allow Claude (MCP) access" above.', 'beltoft-services' ),
			'acctStep1'        => __( 'Create a token above and copy it. Give it the access you want Claude to have. Ordering a server, cancelling, deleting and showing passwords need a Full access token, which you create with a code we email you.', 'beltoft-services' ),
			'acctStep2'        => __( 'Copy the command below and run it in your terminal. Right after you create a token, the command already holds it; otherwise replace YOUR_TOKEN with your token.', 'beltoft-services' ),
			'acctCommand'      => __( 'Command', 'beltoft-services' ),
			'acctFresh'        => __( 'This command holds your new token and is shown once. Copy it now.', 'beltoft-services' ),
			'acctLinuxMac'     => __( 'The command works on Linux and macOS.', 'beltoft-services' ),
			'acctCheckText'    => __( 'To check it, run this and look for beltoft:', 'beltoft-services' ),
			'acctCheck'        => __( 'Check', 'beltoft-services' ),
			'acctThenAsk'      => __( 'Then start Claude Code and ask, for example: "List my servers on beltoft.net".', 'beltoft-services' ),
			'acctDesktop'      => __( 'Claude.ai and Claude Desktop', 'beltoft-services' ),
			'acctDesktopText'  => __( 'In Claude, open Settings, then Connectors, then Add custom connector. Paste this address, then sign in here and choose what Claude may do. No token is needed.', 'beltoft-services' ),
			'acctConnector'    => __( 'Connector address', 'beltoft-services' ),
			'acctCanDo'        => __( 'What Claude can do', 'beltoft-services' ),
			'acctCanDoText'    => __( 'Claude can read your servers, databases, domains and DNS, and with actions allowed restart or stop a server, take a snapshot and change DNS records. Only with Full access can it also order a pay as you go server (nothing is charged when you already have a usage account, otherwise it gives you a link to finish once in the browser), restore, roll back, reinstall, delete or cancel, or show a password once, and then only after it has shown you what it is about to do and you have said yes in the chat. Domain transfers stay in your dashboard. Every request Claude makes is written to the history of the service.', 'beltoft-services' ),
			'acctLicenses'     => __( 'Licenses', 'beltoft-services' ),
			'acctNoLicenses'   => __( 'You have no licenses yet.', 'beltoft-services' ),
			'acctLicProduct'   => __( 'Product', 'beltoft-services' ),
			'acctLicStatus'    => __( 'Status', 'beltoft-services' ),
			'acctLicValid'     => __( 'Valid', 'beltoft-services' ),
			'acctLicSites'     => __( 'Sites', 'beltoft-services' ),
			'acctLicVersion'   => __( 'Latest version', 'beltoft-services' ),
			'acctLicDownload'  => /* translators: %s: version. */ __( 'Download %s', 'beltoft-services' ),
			'acctLicFree'      => __( 'Free this site', 'beltoft-services' ),
			'acctLicManage'    => __( 'Manage subscription', 'beltoft-services' ),
			'acctLicKey'       => __( 'Show license key', 'beltoft-services' ),
			'acctLicKeyText'   => __( 'The license key is shown on the current My Account page.', 'beltoft-services' ),
			'acctDownloads'    => __( 'Downloads', 'beltoft-services' ),
			'acctDlProduct'    => __( 'Product', 'beltoft-services' ),
			'acctDlRemaining'  => __( 'Remaining', 'beltoft-services' ),
			'acctDlExpires'    => __( 'Expires', 'beltoft-services' ),
			'acctDlGet'        => __( 'Download', 'beltoft-services' ),
			'acctSupportText'  => __( 'Your support tickets are on the current My Account page.', 'beltoft-services' ),
			'acctTickets'      => __( 'Open my support tickets', 'beltoft-services' ),
			'acctContact'      => __( 'Contact support', 'beltoft-services' ),
			'acctOther'        => __( 'This tab is in the current My Account.', 'beltoft-services' ),
		);
	}
}

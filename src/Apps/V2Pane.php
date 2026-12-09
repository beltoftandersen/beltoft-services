<?php
/**
 * The App tab of a server in the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Apps;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * What the App tab states: the app, its version and status, the address, the domain, the licence line and the way to try again. The flows
 * with their own routes and checks (one-time login, domain change, own-domain DNS check) are drawn by the page from this data and use the
 * routes of the classic App tab; a tier change is a link to the shop. No login, no code and no driver detail is part of it.
 */
final class V2Pane {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_server_panes', array( __CLASS__, 'panes' ), 40, 2 );
		add_filter( 'beltoft_services_v2_scripts', static fn( $files ) => array_merge( (array) $files, array( 'assets/v2/app-logic.js', 'assets/v2/app-tab.js' ) ), 40 );
		add_filter( 'beltoft_services_v2_reinstall_pane', array( __CLASS__, 'reinstall' ), 10, 2 );
	}

	/**
	 * Answers beltoft_services_v2_reinstall_pane: the app choice of the Reinstall tab.
	 *
	 * @param mixed $extra Fields so far.
	 * @param mixed $r     The server.
	 * @return array<string, mixed>
	 */
	public static function reinstall( $extra, $r = null ): array {
		$extra = is_array( $extra ) ? $extra : array();
		$view  = $r instanceof Resource ? AppReinstall::v2_view( $r ) : null;

		if ( null === $view ) {
			return $extra;
		}

		return $extra + array(
			'app' => $view + array(
				'strings' => array(
					'legend'      => __( 'App', 'beltoft-services' ),
					'version'     => __( 'Version', 'beltoft-services' ),
					'domain'      => __( 'Domain', 'beltoft-services' ),
					/* translators: %s: existing app domain. */
					'keepDomain'  => __( 'Keep %s', 'beltoft-services' ),
					'keepRecord'  => __( 'The record stays as it is.', 'beltoft-services' ),
					'useAnother'  => __( 'Use another domain', 'beltoft-services' ),
					'useAnotherText' => __( 'Adds an A record to one of your domains on our name servers, and the site is served with HTTPS. Your other records are not changed. On the domain itself, www is added too when it has no record yet, and redirects to the domain.', 'beltoft-services' ),
					'subdomain'   => __( 'Subdomain', 'beltoft-services' ),
					'subdomainHint' => __( 'Leave empty to use the domain itself; www is then added too when it has no record yet.', 'beltoft-services' ),
					'useOwn'      => __( 'Use my own domain', 'beltoft-services' ),
					'useOwnText'  => __( 'For a domain registered or hosted elsewhere. We change no DNS records. After the server starts you point an A record at its address, and the app is installed with HTTPS when the name resolves to the server. For a bare domain such as example.com, point A records for both example.com and www.example.com at the address; www redirects to example.com.', 'beltoft-services' ),
					'yourDomain'  => __( 'Your domain name', 'beltoft-services' ),
					'yourDomainExample' => __( 'shop.example.com', 'beltoft-services' ),
					'noDomain'    => __( 'No domain', 'beltoft-services' ),
					'noDomainText' => __( 'The app uses the server address.', 'beltoft-services' ),
					/* translators: %s: the old app domain. */
					'removal'     => __( 'We remove the A record we made for %s when the reinstall starts. If you changed that record, or DNS hosting for the domain has stopped, we leave it.', 'beltoft-services' ),
					'retired'     => __( 'The version on this server can no longer be installed. The current version is selected instead.', 'beltoft-services' ),
					'none'        => __( 'No app', 'beltoft-services' ),
					/* translators: %s: app and version, such as WordPress 7.1.4 */
					'installed'   => __( '%s is installed.', 'beltoft-services' ),
					'noneInstalled' => __( 'No app is installed, only the operating system.', 'beltoft-services' ),
				),
			),
		);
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
		$view  = $r instanceof Resource ? AppTab::view( $r ) : null;
		$r     = $r instanceof Resource ? $r : null;

		if ( null === $view ) {
			return $panes;
		}

		$licence = is_array( $view['licence'] ) ? $view['licence'] : array();
		$kind    = (string) $view['kind'];
		$chg     = (array) $view['change'];
		$domain  = null;
		$dns     = null;

		// The box that tells the customer which records to make: while the install waits for the name, and when a name that worked is lost.
		if ( 'dns' === $kind || ( 'ready' === $kind && 'lost' === $view['own']['state'] ) ) {
			$box = AppProgress::dns_view( $r );
			$dns = array(
				'app'       => (string) $box['app'],
				'name'      => (string) $box['name'],
				'label'     => self::dns_label( (string) $box['name'] ),
				'ip'        => (string) $box['ip'],
				'www'       => (string) $box['www'],
				'www_label' => (string) $box['www_label'],
				'found'     => (bool) $box['found'],
				'lost'      => (bool) $box['lost'],
				'aaaa'      => (bool) $box['aaaa'],
				'now'       => (string) $box['now'],
				'checked'   => (string) $box['checked'],
				'minutes'   => (int) $box['minutes'],
				'deadline'  => (string) $box['deadline'],
				'next'      => (int) $box['next'],
				'next_text' => (string) $box['next_text'],
			);
		}

		if ( 'ready' === $kind && $view['domain_support'] ) {
			$state  = (string) $chg['state'];
			$status = V2Notes::change( $chg );
			$domain = array(
				'current'    => (string) $chg['current'],
				'state'      => $state,
				'tone'       => $status['tone'],
				'status'     => $status['status'],
				'hints'      => array_values( array_filter( $status['hints'] ) ),
				'can_open'   => ! empty( $chg['supported'] ) && ( '' === $state || 'failed' === $state ),
				'can_cancel' => 'waiting' === $state,
				'zones'      => array_values( array_map( 'strval', (array) $chg['zones'] ) ),
				'confirm'    => V2Notes::confirm( $chg ),
			);
		}

		$tiers = array();

		if ( ! empty( $licence['tiers'] ) && ! in_array( (string) ( $licence['state'] ?? '' ), array( 'none', 'ended', 'paused' ), true ) ) {
			foreach ( (array) $licence['tiers'] as $tier ) {
				$tiers[] = array( 'url' => (string) $tier['url'], 'label' => (string) $tier['label'], 'price' => (string) $tier['price'] );
			}
		}

		$panes[ AppTab::SLUG ] = array(
			'name'            => (string) $view['name'],
			'version'         => (string) $view['version'],
			'kind'            => $kind,
			'installed'       => (string) $view['installed'],
			'url'             => (string) $view['url'],
			'domain'          => (string) $view['domain'],
			'step_label'      => (string) $view['step_label'],
			'position'        => (int) $view['position'],
			'total'           => (int) $view['total'],
			'steps'           => array_map( static fn( $x ): array => array( 'label' => (string) $x['label'], 'status' => (string) $x['status'] ), (array) $view['steps'] ),
			'can_retry'       => (bool) $view['can_retry'],
			'can_reveal'      => (bool) $view['can_reveal'],
			'labels'          => AppTab::credential_labels(),
			'getting_started' => (string) $view['getting_started'],
			'docs_url'        => (string) $view['docs_url'],
			'support_url'     => (string) $view['support_url'],
			'retry_action'    => AppInstall::RETRY,
			'notes'           => V2Notes::notes( $view, $kind ),
			'dns'             => $dns,
			'domain_block'    => $domain,
			'tiers'           => $tiers,
			'licence'         => array() === $licence ? null : array(
				'state' => (string) ( $licence['state'] ?? '' ),
				'tier'  => (string) ( $licence['tier'] ?? '' ),
				'usage' => (string) ( $licence['usage'] ?? '' ),
				'price' => (string) ( $licence['price'] ?? '' ),
				'next'  => (string) ( $licence['next'] ?? '' ),
			),
			'strings'         => array(
				'app'        => __( 'App', 'beltoft-services' ),
				'version'    => __( 'Version', 'beltoft-services' ),
				'status'     => __( 'Status', 'beltoft-services' ),
				'installed'  => __( 'Installed', 'beltoft-services' ),
				'address'    => __( 'Address', 'beltoft-services' ),
				'domain'     => __( 'Domain', 'beltoft-services' ),
				'licence'    => __( 'License', 'beltoft-services' ),
				'waiting'    => __( 'Waiting for the server', 'beltoft-services' ),
				'installing' => __( 'Installing', 'beltoft-services' ),
				'slow'       => __( 'Taking longer than usual', 'beltoft-services' ),
				'dns'        => __( 'Waiting for your DNS record', 'beltoft-services' ),
				'ready'      => __( 'Ready', 'beltoft-services' ),
				'failed'     => __( 'Not installed', 'beltoft-services' ),
				'leave'      => __( 'You can leave this page. The login appears here when the app is ready.', 'beltoft-services' ),
				'slowText'   => __( 'The install has not reported back yet. Your server is running. After an hour you can try again, or contact support.', 'beltoft-services' ),
				'failedText' => __( 'Your server is running and you can log in over SSH. We have been told about the problem. Contact support and we will help you.', 'beltoft-services' ),
				'retry'      => __( 'Try again', 'beltoft-services' ),
				'support'    => __( 'Contact support', 'beltoft-services' ),
				'noLicence'  => __( 'This server has no license for the app. Contact support.', 'beltoft-services' ),
				/* translators: %s: tier name */
				'tier'       => __( 'Tier: %s', 'beltoft-services' ),
				/* translators: %s: price such as 14.29 / month excl. VAT */
				'price'      => __( 'License price: %s.', 'beltoft-services' ),
				/* translators: %s: date */
				'next'       => __( 'Next payment: %s. A whole month is charged in advance.', 'beltoft-services' ),
				'ended'      => __( 'The license for this app has ended. Your server keeps running and the app stays installed, but it may stop working without a license. Nothing is removed from your server.', 'beltoft-services' ),
				'paused'     => __( 'The license for this app is on hold because its subscription is not active. Your server keeps running.', 'beltoft-services' ),

				/* translators: %s: price such as 0.0226 per hour, max 16.50 per month excluding VAT */
				'usageBilled' => __( 'Billed by the hour with your server: %s.', 'beltoft-services' ),
				'stepsWaiting' => __( 'The app installs when the server is ready', 'beltoft-services' ),
				/* translators: 1: step number, 2: number of steps, 3: what is being done */
				'stepOf'     => __( 'Step %1$d of %2$d: %3$s', 'beltoft-services' ),
				'failedTitle' => __( 'The app could not be installed', 'beltoft-services' ),
				'slowTitle'  => __( 'Taking longer than usual', 'beltoft-services' ),
				'domainTitle' => __( 'Domain', 'beltoft-services' ),
				'noDomain'   => __( 'The app uses the server address.', 'beltoft-services' ),
				'changeDomain' => __( 'Change domain', 'beltoft-services' ),
				'addDomain'  => __( 'Add a domain', 'beltoft-services' ),
				'cancelChange' => __( 'Cancel the change', 'beltoft-services' ),
				'cont'       => __( 'Continue', 'beltoft-services' ),
				'useAnother' => __( 'Use another domain', 'beltoft-services' ),
				'useAnotherText' => __( 'Adds an A record to one of your domains on our name servers, and the site is served with HTTPS. Your other records are not changed. On the domain itself, www is added too when it has no record yet, and redirects to the domain.', 'beltoft-services' ),
				'useOwn'     => __( 'Use my own domain', 'beltoft-services' ),
				'useOwnText' => __( 'For a domain at another DNS host. We change no DNS records. You add an A record that points the name to this server, and we switch when it does.', 'beltoft-services' ),
				'subdomain'  => __( 'Subdomain', 'beltoft-services' ),
				'subdomainHint' => __( 'Leave empty to use the domain itself; www is then added too when it has no record yet.', 'beltoft-services' ),
				'yourDomain' => __( 'Your domain name', 'beltoft-services' ),
				'yourDomainExample' => __( 'shop.example.com', 'beltoft-services' ),
				'loginTitle' => __( 'Login', 'beltoft-services' ),
				'showLogin'  => __( 'Show login once', 'beltoft-services' ),
				/* translators: %s: app name */
				'readyTitle' => __( '%s is ready', 'beltoft-services' ),
				/* translators: %s: app name */
				'openApp'    => __( 'Open %s', 'beltoft-services' ),
				'toLogin'    => __( 'Show login', 'beltoft-services' ),
				'loginOnce'  => __( 'The login is shown one time only. Copy it now and keep it safe.', 'beltoft-services' ),
				'revealing'  => __( 'Showing the login…', 'beltoft-services' ),
				'revealed'   => __( 'The login is shown below, one time only. Copy it now.', 'beltoft-services' ),
				'gone'       => __( 'The login has already been shown or is no longer available.', 'beltoft-services' ),
				'pass'       => __( 'Password', 'beltoft-services' ),
				'limit'      => __( 'You can try again three times an hour. Please wait and try again later.', 'beltoft-services' ),
				'tierChange' => __( 'Change tier. The change is billed through your subscription.', 'beltoft-services' ),
				'gettingStarted' => __( 'Getting started', 'beltoft-services' ),
				'documentation' => __( 'Documentation', 'beltoft-services' ),
				'keepUpToDate' => __( 'You keep the app up to date yourself. Security updates for the operating system are installed automatically.', 'beltoft-services' ),
				'removeInDns' => __( 'You can remove it in DNS records.', 'beltoft-services' ),
				/* translators: %s: domain name */
				'dnsPoint'   => __( 'Point %s to your server', 'beltoft-services' ),
				'found'      => __( 'Found', 'beltoft-services' ),
				'missing'    => __( 'Missing', 'beltoft-services' ),
				/* translators: %s: app name such as Odoo */
				'dnsLeadLost' => __( '%s keeps running, but your domain no longer points to the server only. Visitors may not reach it at this name.', 'beltoft-services' ),
				/* translators: %s: app name such as Odoo */
				'dnsLead'    => __( '%s is installed as soon as your domain points to the server.', 'beltoft-services' ),
				'yourApp'    => __( 'Your app', 'beltoft-services' ),
				/* translators: %s: domain name */
				'dnsStep1'   => __( 'Log in to your DNS provider (where %s is set up).', 'beltoft-services' ),
				'dnsStep2'   => __( 'Change or create these records:', 'beltoft-services' ),
				'dnsStep3'   => __( 'Delete any other A records for these names.', 'beltoft-services' ),
				'dnsAaaa'    => __( 'Delete the AAAA record.', 'beltoft-services' ),
				'dnsCloudflare' => __( 'Using Cloudflare? Turn the proxy off (grey cloud, "DNS only").', 'beltoft-services' ),
				'dnsNoIp'    => __( 'The address of your server is shown here as soon as it is known.', 'beltoft-services' ),
				'name'       => __( 'Name', 'beltoft-services' ),
				'value'      => __( 'Value', 'beltoft-services' ),
				/* translators: %s: domain name; @ is how DNS panels write the name itself */
				/* translators: %s: domain name such as shop.example.org */
				'dnsPurpose' => __( 'Sends visitors of %s to your server.', 'beltoft-services' ),
				'checkNow'   => __( 'Check now', 'beltoft-services' ),
				'dnsKeep'    => __( 'We keep checking. Nothing on your server is stopped, changed or removed.', 'beltoft-services' ),
				/* translators: %d: minutes between two looks */
				'dnsEvery'   => __( 'We check every %d minutes and start the installation ourselves.', 'beltoft-services' ),
				/* translators: 1: date, 2: app name such as Odoo */
				'dnsDeadline' => __( 'If this has not happened by %1$s, %2$s is installed on the server address instead.', 'beltoft-services' ),
				'checkFailed' => __( 'This did not finish. We have been told and will look into it.', 'beltoft-services' ),
			),
		);

		return $panes;
	}

	/**
	 * The name of the record as the DNS panel of a provider asks for it: "@" for a domain itself, the part before the domain for
	 * a name under it ("shop" for shop.example.org). A name whose domain is not known is given whole.
	 *
	 * @param string $name Host name of the app.
	 */
	private static function dns_label( string $name ): string {
		$reg = \BeltoftServices\Domains\PublicSuffix::registrable( $name );

		if ( null === $reg ) {
			return $name;
		}

		return $reg === $name ? '@' : ( str_ends_with( $name, '.' . $reg ) ? substr( $name, 0, -strlen( $reg ) - 1 ) : $name );
	}
}

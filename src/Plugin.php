<?php
/**
 * Wiring.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks every part of the plugin into WordPress, once its dependencies are present.
 */
final class Plugin {

	/**
	 * The REST namespace of this plugin's routes (the core pages that name a route use it; Api\Routes::NAMESPACE is the same value).
	 */
	public const REST_NAMESPACE = 'beltoft-services/v1';

	/**
	 * The oldest Beltoft Licenses this release is tested with (0.8.6 closed a license leak, 0.8.8 hides child licenses from the account tabs).
	 */
	public const MIN_LICENSES = '0.8.8';

	/**
	 * The oldest WooCommerce this release is tested with (the header's WC requires at least).
	 */
	public const MIN_WOOCOMMERCE = '9.0';

	/**
	 * Whether the last boot registered the plugin's parts.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Runs on plugins_loaded, priority 20.
	 */
	public static function boot(): void {
		self::$booted = false;

		if ( ! self::requirements_met() ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_missing' ) );
			return;
		}

		remove_action( 'admin_notices', array( __CLASS__, 'notice_missing' ) );

		// Ordering: schemas first (later registrations may read their tables), then Settings (the option and
		// settings API the feature settings screens extend), then Product and Jobs (core), then the drivers'
		// settings and connections, then the feature parts. Features add to core filters and actions; core
		// never names a feature.
		Proxmox\Vm\Schema::maybe_upgrade();
		do_action( 'beltoft_services_boot', 'schema' );
		Domains\DnsSchema::maybe_upgrade();
		Oauth\Schema::maybe_upgrade();

		Settings::register();

		Product::register();
		LineNames::register();

		Jobs::register();
		Background::register();

		// Driver settings screens add their tabs to Settings::register()'s filters, so they come after it.
		Http\Connections::register();
		Http\ConnectionsScreen::register();
		Proxmox\Pve\ProxmoxSettings::register();
		Proxmox\Pve\ResetStepUp::register();
		do_action( 'beltoft_services_boot', 'features' );
		Children::register();
		Domains\DomainSettings::register();
		Ssl\SslSettings::register();
		Ssl\Keys::register();
		Ssl\Panels::register();
		Ssl\SslField::register();
		Ssl\SslRenewals::register();
		Ssl\SslRoutes::register();
		Ssl\SslJobs::register();
		Ssl\SslDnsWatch::register();
		Storage\StorageSwitch::register();
		Storage\StorageRoutes::register();
		Storage\StoragePanel::register();
		Licences\KeyCatalog::register();
		Licences\KeyOrder::register();
		Licences\KeyField::register();
		Licences\KeyMove::register();
		Mail\MailSettings::register();
		Mail\MailPacks::register();
		Mail\MailSetup::register();
		Mail\BricksElements::register();
		Mail\MailDns::register();
		Mail\MailHold::register();
		Mail\MailDnsState::register();
		Mail\MailRecordNotes::register();
		Mail\EmailValues::register();
		do_action( 'beltoft_services_boot', 'email_values' );
		Ssl\EmailValues::register();
		Mail\MailJobs::register();
		Mail\MailRoutes::register();
		do_action( 'beltoft_services_boot', 'routes' );
		Mail\MailField::register();
		Mail\MailSwitch::register();
		Mail\MailAccess::register();
		Mail\Mailboxes::register();
		Mail\MailDomains::register();
		Mail\MailWake::register();
		add_action( 'beltoft_services_account_assets', array( Mail\MailCard::class, 'early' ), 20, 2 );
		do_action( 'beltoft_services_boot', 'account_assets' );
		Domains\Search::register();
		Bricks\Integration::register();
		Domains\BricksElements::register();
		Domains\Cart::register();
		Domains\FreshNonces::register();
		Domains\PendingLines::register();
		Domains\TldRules::register();
		Domains\DkAgreement::register();
		Domains\OrderDomain::register();
		Domains\OrderWhois::register();
		Domains\Meta::register();
		Domains\Renewals::register();
		Domains\Actions::register();
		Domains\AuthCodeRoute::register();
		Domains\TransferDns::register();
		Domains\TransferFix::register();
		Domains\DnsAdopt::register();
		StepUp::register();
		Domains\DnsClaimJobs::register();
		Domains\DnsReleaseJob::register();
		Domains\DnsCancel::register();
		ThankYou::register();
		OrderHandoff::register();
		Domains\DnsClaimRoutes::register();
		Domains\DnsClaimPanel::register();
		Domains\Panels::register();
		Domains\RecordRoutes::register();
		Domains\Sync::register();
		Domains\Unpaid::register();
		Domains\Security::register();
		Domains\EmailDetails::register();
		Proxmox\Pve\ClustersScreen::register();
		Proxmox\Vm\ServerProgress::register();
		Apps\AppProgress::register();
		Licences\KeyPanel::register();
		Domains\HostName::register();
		do_action( 'beltoft_services_boot', 'activity' );
		Status::register();
		Checkout::register();
		Checkout\TermsText::register();
		IntroCoupon::register();
		RenewalReminder::register();
		Billing\ExistingFlow::register();
		Billing\SubscriptionNames::register();
		Billing\LineOptions::register();
		Billing\SwitchCurrency::register();
		Billing\CostGuardCart::register();
		BillingRequirements::register();
		Account\Tabs::register();
		Account\Slugs::register();
		Proxmox\Vm\Servers::register();
		Account\ServiceArea::register();
		Domains\Domains::register();
		Proxmox\Db\Databases::register();
		do_action( 'beltoft_services_boot', 'areas' );
		Http\AccountApps::register();
		Mail\Email::register();
		Ssl\Ssl::register();
		Licences\Licences::register();
		Storage\Storage::register();
		ManualServer\Dedicated::register();
		Domains\DomainDanger::register();
		Proxmox\Vm\ServerPicker::register();
		Proxmox\Db\DbPicker::register();
		Account\Overview::register();
		Account\OrderTarget::register();
		do_action( 'beltoft_services_boot', 'order_target' );
		Proxmox\Addon\OrderTarget::register();
		Account\OverviewOrder::register();
		Account\Billing::register();
		Account\PageHead::register();
		Account\UsageView::register();
		Account\SubscriptionPages::register();

		Lifecycle::register();
		Retention::register();
		Cli\Commands::register();
		Domains\DnsClaimsCommand::register();
		Proxmox\Network\PrivateNetCommand::register();
		Mail\MailProductsCommand::register();
		Apps\PleskProductCommand::register();
		Ssl\SslCommand::register();
		Licences\LicenceProductCommand::register();
		do_action( 'beltoft_services_boot', 'cli' );
		ManualServer\DedicatedCommand::register();
		Domains\ParkingCommand::register();
		Usage\PaygCommand::register();
		Proxmox\Addon\AddonsCommand::register();
		Http\HttpCommand::register();
		Domains\DomainsCommand::register();
		Proxmox\Pve\PveCommand::register();
		Proxmox\Network\NetworkCommand::register();

		Account\Panel::register();
		Api\Routes::register();
		// The v2 dashboard (prototype): hidden address, cached shell, JSON per view, per-customer cache. Plan: .internal/plans/2026-11-27-dashboard-v2-shell.md.
		Account\V2\Invalidation::register();
		Account\V2\Shell::register();
		Account\V2\Takeover::register();
		Account\V2\Api::register();
		Account\V2\PayStep::register();
		Account\V2\OverviewView::register();
		Account\V2\BootExtras::register();
		Account\V2\Who::register();
		Proxmox\Vm\V2Views::register();
		Proxmox\Vm\V2OrderRoute::register();
		Proxmox\Vm\V2Panes::register();
		Proxmox\Db\V2Views::register();
		Proxmox\Db\V2OrderRoute::register();
		Domains\V2Views::register();
		Mail\V2Views::register();
		Account\V2AccountView::register();
		Account\V2LicenceKey::register();
		Account\BillingV2\Views::register();
		Storage\V2Views::register();
		ManualServer\V2Views::register();
		Ssl\V2Views::register();
		Licences\V2Views::register();
		Http\V2Views::register();
		Proxmox\Network\V2Panes::register();
		Proxmox\Console\V2Pane::register();
		Apps\V2Pane::register();
		Api\Services::register();
		Api\Activity::register();
		Api\OpenApi::register();
		Api\Reference::register();
		Api\Tokens::register();
		Proxmox\Network\ApiDocs::register();
		Proxmox\Db\ApiDocs::register();
		Domains\ApiDocs::register();
		Mail\ApiDocs::register();
		Ssl\ApiDocs::register();
		Ssl\McpTools::register();
		Storage\ApiDocs::register();
		Oauth\Server::register();
		Mcp\Access::register();
		Apps\McpTools::register();
		Proxmox\Db\McpTools::register();
		Proxmox\Network\McpTools::register();
		Proxmox\Vm\McpTools::register();
		Domains\McpTools::register();
		do_action( 'beltoft_services_boot', 'mcp' );
		Mail\McpTools::register();
		ManualServer\McpTools::register();
		Mcp\Endpoint::register();
		Account\ApiTokens::register();
		Account\Flash::register();
		// Feature hooks into the core's extension points (retention, state_changed, parking, failure mail).
		Proxmox\Vm\CoreHooks::register();
		Proxmox\Vm\RevealRoute::register();
		Proxmox\Console\ConsoleRoute::register();
		Proxmox\Console\ConsoleAuth::register();
		Proxmox\Console\ConsoleTab::register();
		Apps\AppReveal::register();
		Apps\AppInstall::register();
		Apps\AppDomainRelease::register();
		Apps\AppOwnDomain::register();
		Apps\AppDnsCheck::register();
		Apps\AppWww::register();
		Apps\AppDomainChange::register();
		Apps\AppStatus::register();
		Monitoring\MetricsRoute::register();
		Proxmox\Network\VmGuest::register();
		Proxmox\Network\Flows::register();
		Monitoring\LiveUsage::register();
		Proxmox\Network\FirewallRoute::register();
		Proxmox\Network\FirewallTab::register();
		Proxmox\Network\NetworkTab::register();
		Proxmox\Network\Ipv6Tab::register();
		Proxmox\Vm\Switches::register();
		Proxmox\Vm\Upgrades::register();
		Proxmox\Vm\Credentials::register();
		Proxmox\Vm\ServerName::register();
		Proxmox\Vm\SshKeyField::register();
		Proxmox\Vm\OsField::register();
		Proxmox\Vm\Picked::register();
		Proxmox\Db\DbTermsField::register();
		Proxmox\Vm\Tiles::register();
		Apps\AppField::register();
		Apps\AppLicence::register();
		Apps\AppLicenceCart::register();
		Apps\PleskLicence::register();
		Apps\AppReinstallPaid::register();
		Apps\AppReinstall::register();
		Apps\AppTab::register();
		Proxmox\Backup\BackupField::register();
		Proxmox\Db\DbDiskField::register();
		Proxmox\Disk\DiskMeta::register();
		// The cascade runs after the server's own clean-up (CoreHooks, Credentials), as the three old cascades did.
		Proxmox\Addon\AddonCascade::register();
		Proxmox\Addon\AddonCompanion::register();
		Domains\CartPair::register();
		Proxmox\Disk\DiskCascade::register();
		add_action( Jobs::SWEEP, array( Proxmox\Pve\DiskCapacity::class, 'sweep' ) );
		Proxmox\Disk\DiskCart::register();
		Proxmox\Snapshot\SnapshotMeta::register();
		Proxmox\Snapshot\SnapshotCart::register();
		Proxmox\Managed\ManagedMeta::register();
		Proxmox\Managed\ManagedCart::register();
		Proxmox\Ipv4\Ipv4Meta::register();
		Proxmox\Ipv4\Ipv4Cart::register();
		Proxmox\Ipv4\Ipv4Panels::register();
		Proxmox\Ipv4\Ipv4Field::register();
		Proxmox\Managed\ManagedField::register();
		Support\Priority::register();
		Support\PriorityField::register();
		Proxmox\Disk\DiskField::register();
		Proxmox\Vm\Actions::register();
		Proxmox\Db\DbActions::register();
		Proxmox\Db\DbRoutes::register();
		Proxmox\Db\DbAccessRoute::register();
		Proxmox\Db\DbNeedsServer::register();
		Proxmox\Db\DbNetGuard::register();
		Proxmox\Db\DbIp::register();
		Proxmox\Vm\Panels::register();
		Proxmox\Vm\EmailDetails::register();
		Proxmox\Vm\ProxmoxJobs::register();
		Proxmox\Vm\Stock::register();
		Proxmox\Network\IpPoolScreen::register();
		Admin\Panel::register();
		Admin\Screen::register();
		Admin\LicenceServiceColumn::register();
		// After every feature has put its object into beltoft_services_dns_watches (email above, hosting in its boot stage).
		Domains\DnsWatch::register();
		Emails\Emails::register();
		Proxmox\Disk\UsageDisk::register();
		Proxmox\Network\PowerWatch::register();
		Usage\CoreHooks::register();
		// After CoreHooks: the editor block replaces its premium field.
		Usage\Admin\PaygPanel::register();
		Usage\Meter::register();
		Usage\Counted\Views::register();
		Usage\Threshold::register();
		Usage\Account::register();
		Usage\Cart::register();
		Usage\Trusted::register();
		Usage\Summary::register();
		Usage\Breakdown::register();
		Usage\Catalog::register();
		Domains\PriceTags::register();
		Usage\Renewal::register();
		Usage\Emails::register();
		Usage\Minimum::register();
		Usage\InvoiceView::register();
		Card\Card::register();
		Card\ExpiryWarning::register();
		Card\DeleteGuard::register();
		GiftCredit\GiftCredit::register();
		Storage\StorageSettings::register();
		ManualServer\ManualServerSettings::register();

		// Later tasks register their parts here.
		self::$booted = true;
		do_action( 'beltoft_services_boot', 'booted' );
	}

	/**
	 * Whether the plugin's parts were registered by the last boot.
	 */
	public static function booted(): bool {
		return self::$booted;
	}

	/**
	 * Loads the plugin's translations (init, so the front end and the admin both have them).
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'beltoft-services', false, dirname( plugin_basename( BELTOFT_SERVICES_FILE ) ) . '/languages' );
	}

	/**
	 * Whether every dependency is present.
	 */
	public static function requirements_met(): bool {
		return array() === self::missing();
	}

	/**
	 * Human names of the missing dependencies, including a database server that is too old.
	 *
	 * @return string[]
	 */
	public static function missing(): array {
		$missing = array();

		if ( ! class_exists( 'WooCommerce' ) ) {
			$missing[] = 'WooCommerce';
		} elseif ( defined( 'WC_VERSION' ) && version_compare( (string) WC_VERSION, self::MIN_WOOCOMMERCE, '<' ) ) {
			$missing[] = 'WooCommerce ' . self::MIN_WOOCOMMERCE . ' or newer';
		}

		if ( ! class_exists( 'WC_Subscriptions' ) && ! function_exists( 'wcs_get_subscription' ) ) {
			$missing[] = 'WooCommerce Subscriptions';
		}

		if ( ! class_exists( \BeltoftLicenses\Licenses::class ) || ! method_exists( \BeltoftLicenses\Licenses::class, 'add_resource' ) || ! defined( 'BELTOFT_LICENSES_VERSION' ) || version_compare( (string) BELTOFT_LICENSES_VERSION, self::MIN_LICENSES, '<' ) ) {
			$missing[] = 'Beltoft Licenses ' . self::MIN_LICENSES . ' or newer';
		}

		global $wpdb;

		/**
		 * Filters the database server version string the requirement check reads
		 * (wpdb::db_server_info(), e.g. "8.0.36" or "5.5.5-10.11.14-MariaDB").
		 *
		 * @param string $info Server version string.
		 */
		$database = self::unsupported_database( (string) apply_filters( 'beltoft_services_database_server_info', (string) $wpdb->db_server_info() ) );

		if ( null !== $database ) {
			$missing[] = $database;
		}

		/**
		 * Filters the list of missing dependencies.
		 *
		 * @param string[] $missing Human names of missing dependencies.
		 */
		$missing = apply_filters( 'beltoft_services_dependencies', $missing );

		return array_values( is_array( $missing ) ? $missing : array() );
	}

	/**
	 * Why the database server cannot run the plugin, or null when it can. The resource lock
	 * is taken again inside a job that holds it, which needs re-entrant GET_LOCK: MySQL 5.7.5
	 * or MariaDB 10.0.2 and newer. An unreadable version string is not refused.
	 *
	 * @param string $info Server version string (wpdb::db_server_info()).
	 */
	public static function unsupported_database( string $info ): ?string {
		$mariadb = false !== stripos( $info, 'mariadb' );

		// MariaDB may report itself behind a "5.5.5-" prefix for old MySQL clients.
		if ( $mariadb ) {
			$info = (string) preg_replace( '/^5\.5\.5-/', '', $info );
		}

		if ( ! preg_match( '/^(\d+\.\d+(?:\.\d+)?)/', $info, $match ) ) {
			return null;
		}

		$version = $match[1];
		$minimum = $mariadb ? '10.0.2' : '5.7.5';

		if ( version_compare( $version, $minimum, '>=' ) ) {
			return null;
		}

		return sprintf( 'MySQL 5.7.5 or MariaDB 10.0.2 or newer, for re-entrant named locks (this server runs %s %s)', $mariadb ? 'MariaDB' : 'MySQL', $version );
	}

	/**
	 * Tells admins what is missing.
	 */
	public static function notice_missing(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: comma separated plugin names. */
					__( 'Beltoft Services is inactive until these are active: %s.', 'beltoft-services' ),
					implode( ', ', self::missing() )
				)
			)
		);
	}
}

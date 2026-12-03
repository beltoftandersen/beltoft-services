<?php
/** The app choice when a server is reinstalled. @package BeltoftServices */

namespace BeltoftServices\Apps;

use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Domains\ZoneAccess;
use BeltoftServices\Proxmox\Ipv4\Ipv4Meta;
use BeltoftServices\Proxmox\Pve\Clusters;
use BeltoftServices\Proxmox\Vm\OsField;
use BeltoftServices\Proxmox\Vm\Panels;
use BeltoftServices\Proxmox\Vm\Tiles;
use BeltoftServices\Proxmox\Vm\VmRecords;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * A server with an app is reinstalled with the same app and version (the default), another version
 * that can still be ordered, another app that checkout would offer on its cluster and plan, or no app.
 * A server without an app is offered the apps that checkout would offer (default: no app, as it is).
 * An app picked from the offered list is posted as `app/version`, is a fresh install, sets Ubuntu 24.04
 * as at checkout, and may choose a domain for supported apps (an old domain is kept, changed or released
 * as with the same app).
 * A paid app is offered with its tiers (field `app_tier`). The reinstall does not run at once: the customer is sent
 * to checkout with the licence line for this server and the reinstall is queued when it is paid (AppReinstallPaid).
 * A version that has been retired is never offered; if the server
 * has one, the current version is preselected and the form says why. The field is posted as
 * `app_version`: `keep`, a version id, or `none`.
 */
final class AppReinstall {

	public const NONE = 'none';
	public const KEEP = 'keep';
	public const HANDLE = 'beltoft-services-app-reinstall';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'beltoft_services_reinstall_fields', array( __CLASS__, 'fields' ) );
		add_action( 'beltoft_services_reinstall_confirm', array( __CLASS__, 'confirm' ) );
		add_filter( 'beltoft_services_reinstall_check', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'beltoft_services_reinstall_meta', array( __CLASS__, 'meta' ), 10, 3 );
		add_action( 'beltoft_services_account_assets', array( __CLASS__, 'assets' ), 25, 2 );
	}

	/** Load the reinstall domain controls only on a server page. */
	public static function assets( $parent, $endpoint = null ): void {
		if ( ! is_string( $parent ) || ( is_string( $endpoint ) && ServerLinks::slug() !== $endpoint ) ) {
			return;
		}
		$asked = ServerLinks::requested();
		$r = $asked['id'] > 0 ? Resource::for_license( (int) $asked['id'] ) : null;
		if ( ! $r || (int) ( $r->license()['user_id'] ?? 0 ) !== get_current_user_id() || null === self::options( $r ) ) {
			return;
		}
		wp_enqueue_style( AppTab::HANDLE, plugins_url( 'assets/app-tab.css', BELTOFT_SERVICES_FILE ), array(), \BeltoftServices\Assets::version( 'assets/app-tab.css' ) );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/app-reinstall.js', BELTOFT_SERVICES_FILE ), array( Tiles::HANDLE ), \BeltoftServices\Assets::version( 'assets/app-reinstall.js' ), true );
	}

	/**
	 * What the form offers for a server: the choices, the preselected one and whether the server's own version is retired.
	 *
	 * @return array{app: array<string, mixed>, choices: array<string, string>, selected: string, retired: bool}|null Null when the server has no app.
	 */
	public static function options( Resource $r ): ?array {
		$id = (string) $r->get( 'app_id' );
		$def = '' === $id ? null : Apps::definition( $id );

		if ( '' === $id ) {
			return self::plain_options( $r );
		}

		if ( null === $def ) {
			return null;
		}

		$own     = (string) $r->get( 'app_version' );
		$current = Apps::current( $id );
		$retired = null === Apps::version( $id, $own );
		$choices = array();
		$record  = VmRecords::for_resource( $r->id() );
		$cluster = $record ? (array) Clusters::get( $record['cluster'] ) : array();

		if ( ! $retired ) {
			$mine = Apps::version( $id, $own );
			/* translators: %s: app version the server has, such as Odoo 20, Danish accounting */
			$choices[ self::KEEP ] = null === $mine ? __( 'Same app and version', 'beltoft-services' ) : sprintf( __( 'Same app and version: %s', 'beltoft-services' ), Apps::version_label( $mine ) );
		}

		// The versions in the order checkout lists them: the edition made for the page language first.
		foreach ( Apps::language_first( array_column( array_filter( (array) $def['versions'], 'is_array' ), null, 'id' ) ) as $version ) {
			$vid  = is_array( $version ) ? (string) ( $version['id'] ?? '' ) : '';
			$full = '' === $vid || $vid === $own ? null : Apps::version( $id, $vid );

			// A version whose system this cluster has no template for cannot be installed here.
			if ( null !== $full && ( array() === $cluster || Apps::version_template( $cluster, $full ) > 0 ) ) {
				$choices[ $vid ] = ( $current && $current['version_id'] === $vid ? __( 'Current: ', 'beltoft-services' ) : '' ) . Apps::version_label( $full );
			}
		}

		$choices[ self::NONE ] = __( 'No app, just the operating system', 'beltoft-services' );
		$others                = self::offers( $r, $id );

		return array(
			'plain'    => false,
			'app'      => $def,
			'choices'  => $choices,
			'selected' => $retired ? ( $current ? $current['version_id'] : self::NONE ) : self::KEEP,
			'retired'  => $retired,
			'apps'     => null === $others ? array() : $others['apps'],
		);
	}

	/**
	 * The apps a server without one can be reinstalled with: what checkout offers on its cluster, with retired
	 * versions left out. A version the plan is too small for is listed but disabled, with the plan it needs.
	 *
	 * @return array{plain: bool, app: array<string, mixed>, choices: array<string, string>, selected: string, retired: bool, groups: array<string, array<string, array{label: string, disabled: bool}>>, cluster: array<string, mixed>, plan: array<string, mixed>}|null
	 */
	private static function plain_options( Resource $r ): ?array {
		return self::offers( $r, '' );
	}

	/**
	 * The apps checkout would offer for this server, without the app `$skip` (the server's own, which has its own tile).
	 *
	 * @return array<string, mixed>|null Null when none is offered.
	 */
	private static function offers( Resource $r, string $skip ): ?array {
		$record  = VmRecords::for_resource( $r->id() );
		$cluster = $record ? Clusters::get( $record['cluster'] ) : null;

		if ( null === $cluster || ! $r->accepts_actions() ) {
			return null;
		}

		$offered = Apps::offered( $cluster );
		unset( $offered[ $skip ] );

		// A paid app is offered only when a tier of it exists; its licence is bought on the way (AppReinstallPaid).
		foreach ( array_keys( $offered ) as $id ) {
			if ( AppLicence::paid( (string) $id ) && array() === AppLicence::tiers( (string) $id, false ) ) {
				unset( $offered[ $id ] );
			}
		}

		if ( array() === $offered ) {
			return null;
		}

		$plan            = (array) $r->get( 'plan' );
		$plan['disk_gb'] = Panels::disk_gb( $r );
		$choices         = array( self::NONE => __( 'No app, keep as it is', 'beltoft-services' ) );
		$groups          = array();
		$apps            = array();

		foreach ( $offered as $id => $app ) {
			foreach ( Apps::language_first( (array) $app['choices'] ) as $vid => $version ) {
				$why      = Apps::plan_refusal( $version, $plan );
				$name     = Apps::plan_name( $version );
				$label    = Apps::version_label( $version );
				$disabled = null !== $why;

				if ( $disabled && '' !== $name ) {
					/* translators: 1: app version, 2: plan name such as Performance */
					$label = sprintf( __( '%1$s (needs the %2$s plan or larger)', 'beltoft-services' ), $label, $name );
				} elseif ( $disabled ) {
					$label = sprintf( /* translators: %s: app version */ __( '%s (needs a larger plan)', 'beltoft-services' ), $label );
				}

				$apps[ $id ]['def']                                  = $app;
				$apps[ $id ]['versions'][ $id . '/' . $vid ]         = array( 'label' => $label, 'disabled' => $disabled, 'version' => $version );
				$choices[ $id . '/' . $vid ]                       = $label;
				$groups[ (string) ( $app['name'] ?? $id ) ][ $id . '/' . $vid ] = array( 'label' => $label, 'disabled' => $disabled );
			}
		}

		return array(
			'plain'    => true,
			'app'      => array( 'name' => __( 'App', 'beltoft-services' ) ),
			'choices'  => $choices,
			'selected' => self::NONE,
			'retired'  => false,
			'groups'   => $groups,
			'apps'     => $apps,
			'cluster'  => $cluster,
			'plan'     => $plan,
		);
	}

	/**
	 * The app a server without one is to get: [ app id, version id ], null for no app, or false when the choice is not valid.
	 *
	 * @param mixed $raw Posted value.
	 * @return array{0: string, 1: string}|false|null
	 */
	private static function plain_pick( Resource $r, $raw ) {
		if ( ! is_string( $raw ) ) {
			return false;
		}

		if ( in_array( $raw, array( '', self::NONE, self::KEEP ), true ) ) {
			return null;
		}

		$options = self::offers( $r, (string) $r->get( 'app_id' ) );

		if ( null === $options || ! isset( $options['choices'][ $raw ] ) || 1 !== preg_match( '#^([a-z0-9-]+)/([a-zA-Z0-9.-]+)$#D', $raw, $m ) ) {
			return false;
		}

		return array( $m[1], $m[2] );
	}

	/** Is another app picked on a server that has one? Such a pick is posted as `app/version`. */
	private static function is_switch( Resource $r, array $args ): bool {
		$raw = $args['app_version'] ?? '';

		return '' !== (string) $r->get( 'app_id' ) && is_string( $raw ) && false !== strpos( $raw, '/' );
	}

	/** What a fresh install of an app starts from: a new request, no old status, no old login. */
	private static function fresh(): array {
		return array(
			'app_state'          => null,
			'app_step'           => null,
			'app_request'        => null,
			'app_checked_at'     => null,
			'app_started_at'     => null,
			'app_ready_since'    => null,
			'app_domain_tries'   => null,
			'app_domain_error'   => null,
			'app_domain_alerted' => null,
			'app_www'            => null,
			'app_www_reason'     => null,
			'app_www_checked'    => null,
			'app_www_at'         => null,
			'app_installed_at'   => null,
			'app_queue_until'    => null,
			'app_recipe'         => null,
			'app_tier'           => null,
			AppLicenceKeep::USE  => null,
			'app_upstream'       => null,
			'app_reveal'         => '',
			'app_reveal_until'   => 0,
		);
	}

	/**
	 * Prints the select inside the reinstall form.
	 *
	 * @param int $resource_id Resource id.
	 */
	public static function fields( int $resource_id ): void {
		$r       = Resource::find( $resource_id );
		$options = $r ? self::options( $r ) : null;

		if ( null === $options ) {
			return;
		}

		$record  = VmRecords::for_resource( $resource_id );
		$cluster = $record ? (array) Clusters::get( $record['cluster'] ) : array();
		$os      = $record ? Apps::os_template( $cluster ) : 0;

		$usage = AppLicence::usage_billed( $r );
		$items = self::choice_items( $r, $options, $cluster, $usage );

		// The version select under the tiles has no name: the script writes its choice into the checked tile's value, which is what is posted.
		echo '<div class="beltoft-services-app-reinstall" data-app-reinstall data-tiles-merge>';

		Tiles::print_group(
			array(
				'kind'   => 'app',
				'id'     => 'beltoft-vm-app-' . $resource_id,
				'name'   => 'app_version',
				'legend' => __( 'App', 'beltoft-services' ),
				'items'  => $items,
				'attrs'  => array(
					'data-os' => (string) $os,
				),
			)
		);

		echo '<p class="form-row" data-tiles-version-row hidden><label for="beltoft-vm-app-version-' . (int) $resource_id . '">' . esc_html__( 'Version', 'beltoft-services' ) . '</label>';
		echo '<select id="beltoft-vm-app-version-' . (int) $resource_id . '" data-tiles-version></select></p>';
		self::tier_fields( (array) $options['apps'], $usage );
		self::domain_fields( $r, $options );
		echo '</div>';

		if ( $options['retired'] ) {
			echo '<p class="description">' . esc_html__( 'The version on this server can no longer be installed. The current version is selected instead.', 'beltoft-services' ) . '</p>';
		}

	}

	/**
	 * The app choice of a reinstall as plain data, for the v2 dashboard (the classic form prints the same choices as fields): the tiles with
	 * their versions, the tiers of a paid app and the kept licences, and the domain choices. Null when the server cannot take the choice.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>|null
	 */
	public static function v2_view( Resource $r ): ?array {
		$options = self::options( $r );

		if ( null === $options ) {
			return null;
		}

		$record  = VmRecords::for_resource( $r->id() );
		$cluster = $record ? (array) Clusters::get( $record['cluster'] ) : array();
		$usage   = AppLicence::usage_billed( $r );
		$items   = array();

		foreach ( self::choice_items( $r, $options, $cluster, $usage ) as $item ) {
			$attrs   = (array) ( $item['attrs'] ?? array() );
			$app     = (string) ( $item['app'] ?? ( ! empty( $attrs['data-none'] ) ? '' : (string) $r->get( 'app_id' ) ) );
			$items[] = array(
				'value'    => (string) $item['value'],
				'app'      => $app,
				'name'     => (string) $item['name'],
				'logo'     => (array) ( $item['file'] ?? Tiles::app_logo_file( array() ) ),
				'line'     => (string) ( $item['line'] ?? '' ),
				'runs'     => (string) ( $item['runs'] ?? '' ),
				'disabled' => ! empty( $item['disabled'] ),
				'why'      => (string) ( $item['why'] ?? '' ),
				'checked'  => ! empty( $item['checked'] ),
				'none'     => ! empty( $attrs['data-none'] ),
				'domain'   => ! empty( $attrs['data-domain'] ),
				'paid'     => ! empty( $attrs['data-paid'] ),
				// The system families the app runs on (none listed: every system) and the words for a system it does not run on.
				'families' => array_values( array_filter( explode( ',', (string) ( $attrs['data-families'] ?? '' ) ) ) ),
				'dropped'  => (string) ( $attrs['data-dropped'] ?? '' ),
				'versions' => is_string( $attrs['data-versions'] ?? null ) ? array_values( (array) json_decode( $attrs['data-versions'], true ) ) : array(),
			);
		}

		$tiers = array();

		foreach ( (array) ( $options['apps'] ?? array() ) as $app_id => $entry ) {
			if ( ! AppLicence::paid( (string) $app_id ) ) {
				continue;
			}

			$list = array();

			foreach ( AppLicenceKeep::usable( get_current_user_id(), (string) $app_id ) as $licence ) {
				$list[] = array( 'value' => AppLicenceKeep::value_of( $licence ), 'label' => AppLicenceKeep::choice_label( $licence ), 'price' => '' );
			}

			foreach ( self::tiers( (string) $app_id, $usage ) as $key => $tier ) {
				$list[] = array( 'value' => (string) $key, 'label' => (string) $tier['label'], 'price' => (string) $tier['price'] );
			}

			if ( array() !== $list ) {
				$tiers[ (string) $app_id ] = array( 'title' => sprintf( /* translators: %s: app name */ __( '%s tier', 'beltoft-services' ), (string) ( $entry['def']['name'] ?? $app_id ) ), 'options' => $list );
			}
		}

		$user     = (int) ( $r->license()['user_id'] ?? 0 );
		$current  = self::current_domain( $r );
		$supports = ! empty( $options['app']['domain'] );

		foreach ( (array) ( $options['apps'] ?? array() ) as $entry ) {
			$supports = $supports || ! empty( $entry['def']['domain'] );
		}

		return array(
			'items'    => $items,
			'selected' => (string) $options['selected'],
			'retired'  => ! empty( $options['retired'] ),
			'tiers'    => $tiers,
			'usage'    => $usage,
			'domain'   => ! $supports ? null : array(
				'zones'   => array_values( ZoneAccess::zones( $user ) ),
				'current' => $current,
				'made'    => '' !== (string) $r->get( 'app_domain' ) && true === $r->get( 'app_domain_made' ),
			),
			'paid_note' => $usage
				? __( 'This app has a monthly licence. A whole month is charged in advance at checkout and again each month you keep it, while your server stays billed by the hour. A month that has started is not refunded. The server is reinstalled when the licence is paid. If you reinstall without this app, the licence stays on your account until the end of the month you paid for and can be used on another server. It is not renewed unless it is used.', 'beltoft-services' )
				: __( 'This app has a monthly licence. You pay for it at checkout first, and the server is reinstalled when the licence is paid. If you reinstall without this app, the licence stays on your account until the end of the month you paid for and can be used on another server. It is not renewed unless it is used.', 'beltoft-services' ),
		);
	}

	/**
	 * The tiles of the app choice (the same list the classic form prints and the v2 dashboard draws).
	 *
	 * @param Resource             $r       Server.
	 * @param array<string, mixed> $options From options().
	 * @param array<string, mixed> $cluster Cluster.
	 * @param bool                 $usage   Whether the server is billed pay as you go.
	 * @return array<int, array<string, mixed>>
	 */
	private static function choice_items( Resource $r, array $options, array $cluster, bool $usage ): array {
		$items = array();

		if ( $options['plain'] ) {
			$items[] = array(
				'value'   => self::NONE,
				'name'    => __( 'No app', 'beltoft-services' ),
				'line'    => __( 'Keep the server as it is', 'beltoft-services' ),
				'logo'    => Tiles::app_logo( array() ),
				'file'    => Tiles::app_logo_file( array() ),
				'checked' => true,
				'attrs'   => array( 'data-none' => '1' ),
			);

			$items = array_merge( $items, self::app_items( (array) $options['apps'], $cluster, $usage ) );
		} else {
			$versions = array();
			$value    = '';
			$fulls    = array();

			foreach ( $options['choices'] as $choice => $label ) {
				if ( self::NONE === (string) $choice ) {
					continue;
				}

				$full       = self::KEEP === (string) $choice ? Apps::version( (string) $r->get( 'app_id' ), (string) $r->get( 'app_version' ) ) : Apps::version( (string) $r->get( 'app_id' ), (string) $choice );
				$versions[] = array( 'value' => (string) $choice, 'label' => (string) $label, 'families' => array_values( (array) ( $full['os'] ?? array() ) ) );
				$fulls[]    = $full;
				$value      = '' === $value || (string) $choice === $options['selected'] ? (string) $choice : $value;
			}

			if ( array() !== $versions ) {
				$families = Apps::families( $fulls );
				$items[]  = array(
					'value'   => $value,
					'name'    => (string) $options['app']['name'],
					'line'    => (string) ( $options['app']['summary'] ?? '' ),
					'runs'    => Apps::runs_on( $cluster, $families ),
					'logo'    => Tiles::app_logo( (array) $options['app'] ),
					'file'    => Tiles::app_logo_file( (array) $options['app'] ),
					'checked' => self::NONE !== $options['selected'],
					'attrs'   => array(
						'data-versions' => (string) wp_json_encode( $versions ),
						'data-families' => implode( ',', $families ),
						'data-dropped'  => Apps::dropped_text( $cluster, $families, (string) $options['app']['name'] ),
					) + ( ! empty( $options['app']['domain'] ) ? array( 'data-domain' => '1' ) : array() ),
				);
			}

			$items = array_merge( $items, self::app_items( (array) $options['apps'], $cluster, $usage ) );

			$items[] = array(
				'value'   => self::NONE,
				'name'    => __( 'No app', 'beltoft-services' ),
				'line'    => __( 'Just the operating system', 'beltoft-services' ),
				'logo'    => Tiles::app_logo( array() ),
				'file'    => Tiles::app_logo_file( array() ),
				'checked' => self::NONE === $options['selected'],
				'attrs'   => array( 'data-none' => '1' ),
			);
		}

		return $items;
	}

	/**
	 * The tiles of offered apps: one per app, its versions in the select under the tiles.
	 *
	 * @param array<string, mixed> $apps    From offers().
	 * @param array<string, mixed> $cluster Cluster.
	 * @return array<int, array<string, mixed>>
	 */
	private static function app_items( array $apps, array $cluster, bool $usage = false ): array {
		$items = array();

		foreach ( $apps as $app_id => $entry ) {
			// A paid app with no tier that can be bought now is not offered.
			if ( AppLicence::paid( (string) $app_id ) && array() === self::tiers( (string) $app_id, $usage ) && array() === AppLicenceKeep::usable( get_current_user_id(), (string) $app_id ) ) {
				continue;
			}

			$versions = array();
			$first    = '';

			foreach ( $entry['versions'] as $value => $version ) {
				$versions[] = array( 'value' => (string) $value, 'label' => $version['label'], 'disabled' => $version['disabled'], 'families' => array_values( (array) ( $version['version']['os'] ?? array() ) ) );
				$first      = '' === $first && ! $version['disabled'] ? (string) $value : $first;
			}

			$usable   = '' !== $first;
			$current  = reset( $entry['versions'] );
			$families = Apps::families( array_column( $entry['versions'], 'version' ) );
			$items[]  = array(
				'app'      => (string) $app_id,
				'value'    => $usable ? $first : (string) array_key_first( $entry['versions'] ),
				'name'     => (string) ( $entry['def']['name'] ?? $app_id ),
				'line'     => (string) ( $entry['def']['summary'] ?? '' ),
				'runs'     => Apps::runs_on( $cluster, $families ),
				'logo'     => Tiles::app_logo( (array) $entry['def'] ),
				'file'     => Tiles::app_logo_file( (array) $entry['def'] ),
				'disabled' => ! $usable,
				'why'      => $usable ? '' : AppField::needs( (array) $current['version'] ),
				'attrs'    => array(
					'data-versions' => (string) wp_json_encode( $versions ),
					'data-families' => implode( ',', $families ),
					'data-dropped'  => Apps::dropped_text( $cluster, $families, (string) ( $entry['def']['name'] ?? $app_id ) ),
				) + ( ! empty( $entry['def']['domain'] ) ? array( 'data-domain' => '1' ) : array() ) + ( AppLicence::paid( (string) $app_id ) ? array( 'data-paid' => '1' ) : array() ),
			);
		}

		return $items;
	}

	/**
	 * The tiers of a paid app a server can be offered now: those that can be bought, each with the price the customer reads.
	 *
	 * @param string $app_id App id.
	 * @param bool   $usage  Whether the server is billed pay as you go.
	 * @return array<string, array{label: string, price: string}>
	 */
	private static function tiers( string $app_id, bool $usage ): array {
		$out = array();

		foreach ( AppLicence::tiers( $app_id ) as $key => $tier ) {
			$price = AppLicence::price_text( $tier, $usage );

			if ( null !== AppLicence::line_variation( $tier, $usage ) && '' !== $price ) {
				$out[ $key ] = array( 'label' => $tier['label'], 'price' => $price );
			}
		}

		return $out;
	}

	/**
	 * The tier choice of every paid app on the form, shown by the script when that app's tile is checked, and the note
	 * that the licence is paid first.
	 *
	 * @param array<string, mixed> $apps  From offers().
	 * @param bool                 $usage Whether the server is billed pay as you go.
	 */
	private static function tier_fields( array $apps, bool $usage ): void {
		$any = false;

		foreach ( $apps as $app_id => $entry ) {
			$tiers = AppLicence::paid( (string) $app_id ) ? self::tiers( (string) $app_id, $usage ) : array();
			$kept  = AppLicence::paid( (string) $app_id ) ? AppLicenceKeep::usable( get_current_user_id(), (string) $app_id ) : array();

			if ( array() === $tiers && array() === $kept ) {
				continue;
			}

			$any = true;
			echo '<fieldset class="beltoft-services-app__domain beltoft-services-app__tiers" data-reinstall-tiers="' . esc_attr( (string) $app_id ) . '" hidden>';
			/* translators: %s: app name */
			echo '<legend>' . esc_html( sprintf( __( '%s tier', 'beltoft-services' ), (string) ( $entry['def']['name'] ?? $app_id ) ) ) . '</legend>';

			// A kept licence of the customer's own, first: no checkout, the server is reinstalled at once (see AppLicenceKeep).
			foreach ( $kept as $licence ) {
				echo '<label class="beltoft-services-app__domain-choice"><input type="radio" class="input-radio" name="app_tier" value="' . esc_attr( AppLicenceKeep::value_of( $licence ) ) . '" data-app-kept disabled> <span>' . esc_html( AppLicenceKeep::choice_label( $licence ) ) . '</span></label>';
			}

			foreach ( $tiers as $key => $tier ) {
				echo '<label class="beltoft-services-app__domain-choice"><input type="radio" class="input-radio" name="app_tier" value="' . esc_attr( (string) $key ) . '" disabled> <span>' . esc_html( $tier['label'] ) . '</span> <span class="description">' . esc_html( $tier['price'] ) . '</span></label>';
			}

			echo '</fieldset>';
		}

		if ( $any ) {
			echo '<p class="description" data-reinstall-paid-note hidden>' . esc_html( $usage
				? __( 'This app has a monthly licence. A whole month is charged in advance at checkout and again each month you keep it, while your server stays billed by the hour. A month that has started is not refunded. The server is reinstalled when the licence is paid. If you reinstall without this app, the licence stays on your account until the end of the month you paid for and can be used on another server. It is not renewed unless it is used.', 'beltoft-services' )
				: __( 'This app has a monthly licence. You pay for it at checkout first, and the server is reinstalled when the licence is paid. If you reinstall without this app, the licence stays on your account until the end of the month you paid for and can be used on another server. It is not renewed unless it is used.', 'beltoft-services' )
			) . '</p>';
		}
	}

	/** Domain controls shared by same-app and plain-server reinstall choices. */
	private static function domain_fields( Resource $r, array $options ): void {
		$user = (int) ( $r->license()['user_id'] ?? 0 );
		$zones = ZoneAccess::zones( $user );
		$supports = ! empty( $options['app']['domain'] );
		foreach ( (array) ( $options['apps'] ?? array() ) as $entry ) {
			$supports = $supports || ! empty( $entry['def']['domain'] );
		}
		if ( ! $supports ) {
			return;
		}

		$current = self::current_domain( $r );
		$default = '' === $current ? 'none' : 'keep';
		$id = 'beltoft-app-domain-' . $r->id();
		$made = '' !== (string) $r->get( 'app_domain' ) && true === $r->get( 'app_domain_made' );
		echo '<fieldset class="beltoft-services-app-reinstall__domain" data-app-domain data-current-domain="' . esc_attr( $current ) . '"' . ( $made ? ' data-domain-made="1"' : '' ) . ( $options['plain'] || self::NONE === $options['selected'] || empty( $options['app']['domain'] ) ? ' hidden' : '' ) . '><legend>' . esc_html__( 'Domain', 'beltoft-services' ) . '</legend>';
		if ( '' !== $current ) {
			echo '<label class="beltoft-services-app-reinstall__choice"><input type="radio" name="app_domain_mode" value="keep" checked> ';
			/* translators: %s: existing app domain. */
			echo esc_html( sprintf( __( 'Keep %s', 'beltoft-services' ), $current ) );
			echo '<span class="description">' . esc_html__( 'The record stays as it is.', 'beltoft-services' ) . '</span></label>';
		}
		if ( $zones ) {
			echo '<label class="beltoft-services-app-reinstall__choice"><input type="radio" name="app_domain_mode" value="change"> ' . esc_html__( 'Use another domain', 'beltoft-services' );
			echo '<span class="description">' . esc_html__( 'Adds an A record to one of your domains on our name servers, and the site is served with HTTPS. Your other records are not changed. On the domain itself, www is added too when it has no record yet, and redirects to the domain.', 'beltoft-services' ) . '</span></label>';
			echo '<div class="beltoft-services-app-reinstall__domain-fields" data-app-domain-fields hidden>';
			echo '<label for="' . esc_attr( $id . '-zone' ) . '">' . esc_html__( 'Domain', 'beltoft-services' ) . '</label><select id="' . esc_attr( $id . '-zone' ) . '" name="app_zone">';
			foreach ( $zones as $zone ) {
				echo '<option value="' . esc_attr( $zone ) . '">' . esc_html( $zone ) . '</option>';
			}
			echo '</select><label for="' . esc_attr( $id . '-sub' ) . '">' . esc_html__( 'Subdomain', 'beltoft-services' ) . '</label>';
			echo '<input type="text" id="' . esc_attr( $id . '-sub' ) . '" name="app_sub" maxlength="120" placeholder="www" autocomplete="off">';
			echo '<span class="description">' . esc_html__( 'Leave empty to use the domain itself; www is then added too when it has no record yet.', 'beltoft-services' ) . '</span></div>';
		}
		echo '<label class="beltoft-services-app-reinstall__choice"><input type="radio" name="app_domain_mode" value="own"> ' . esc_html__( 'Use my own domain', 'beltoft-services' );
		echo '<span class="description">' . esc_html__( 'For a domain registered or hosted elsewhere. We change no DNS records. After the server starts you point an A record at its address, and the app is installed with HTTPS when the name resolves to the server. For a bare domain such as example.com, point A records for both example.com and www.example.com at the address; www redirects to example.com.', 'beltoft-services' ) . '</span></label>';
		echo '<div class="beltoft-services-app-reinstall__domain-fields" data-app-domain-own-fields hidden>';
		echo '<label for="' . esc_attr( $id . '-own' ) . '">' . esc_html__( 'Your domain name', 'beltoft-services' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $id . '-own' ) . '" name="app_own" maxlength="253" placeholder="' . esc_attr( /* translators: example shop address shown in an empty field. */ __( 'shop.example.com', 'beltoft-services' ) ) . '" autocomplete="off" spellcheck="false"></div>';
		echo '<label class="beltoft-services-app-reinstall__choice"><input type="radio" name="app_domain_mode" value="none"' . checked( $default, 'none', false ) . '> ' . esc_html__( 'No domain', 'beltoft-services' );
		echo '<span class="description">' . esc_html__( 'The app uses the server address.', 'beltoft-services' ) . '</span></label>';
		echo '</fieldset>';
		if ( $made ) {
			/* translators: %s: the old app domain. */
			echo '<p class="description beltoft-services-app-reinstall__removal" data-app-domain-removal hidden>' . esc_html( sprintf( __( 'We remove the A record we made for %s when the reinstall starts. If you changed that record, or DNS hosting for the domain has stopped, we leave it.', 'beltoft-services' ), $current ) ) . '</p>';
		}
	}

	/**
	 * Adds to the reinstall confirmation dialog which app is installed (the script keeps it in step with the choice)
	 * and the old-record consequence.
	 */
	public static function confirm( int $resource_id ): void {
		$r = $resource_id > 0 ? Resource::find( $resource_id ) : null;
		if ( ! $r || (int) ( $r->license()['user_id'] ?? 0 ) !== get_current_user_id() ) {
			return;
		}
		$options = self::options( $r );
		if ( null !== $options ) {
			$none   = __( 'No app is installed, only the operating system.', 'beltoft-services' );
			$full   = '' === (string) $r->get( 'app_id' ) || self::NONE === $options['selected'] ? null : Apps::version( (string) $r->get( 'app_id' ), self::KEEP === $options['selected'] ? (string) $r->get( 'app_version' ) : $options['selected'] );
			/* translators: %s: app and version, such as WordPress 7.1.4 */
			$format = __( '%s is installed.', 'beltoft-services' );
			echo '<p data-app-reinstall-summary data-current="' . esc_attr( __( 'Current: ', 'beltoft-services' ) ) . '" data-text-none="' . esc_attr( $none ) . '" data-text-app="' . esc_attr( $format ) . '">' . esc_html( null === $full ? $none : sprintf( $format, Apps::version_label( $full ) ) ) . '</p>';
		}
		if ( true !== $r->get( 'app_domain_made' ) || '' === (string) $r->get( 'app_domain' ) ) {
			return;
		}
		/* translators: %s: the old app domain. */
		echo '<p data-app-domain-confirm hidden>' . esc_html( sprintf( __( 'We remove the A record we made for %s. If you changed that record, or DNS hosting for the domain has stopped, we leave it.', 'beltoft-services' ), (string) $r->get( 'app_domain' ) ) ) . '</p>';
	}

	/** A published name takes precedence over a requested name. */
	private static function current_domain( Resource $r ): string {
		return AppDomainChoice::current( $r );
	}

	/**
	 * The version a reinstall would install, or '' for no app; null when the choice is not valid.
	 *
	 * @param array<string, mixed> $options From options().
	 * @param mixed                $raw     Posted value.
	 */
	private static function wanted( Resource $r, array $options, $raw ): ?string {
		$raw = is_string( $raw ) && '' !== $raw ? $raw : self::KEEP;

		if ( self::NONE === $raw ) {
			return '';
		}

		if ( ! isset( $options['choices'][ $raw ] ) ) {
			return null;
		}

		return self::KEEP === $raw ? (string) $r->get( 'app_version' ) : $raw;
	}

	/** The effective domain choice, including a same-name change that is really a keep (AppDomainChoice). */
	private static function domain_choice( Resource $r, array $args, array $app, bool $check_dns = true ) {
		return AppDomainChoice::resolve( $r, $args, $app, $check_dns );
	}

	/** Refuse a removal that cannot safely remember the old record. */
	private static function domain_release_refusal( Resource $r, array $choice ): ?string {
		return AppDomainChoice::release_refusal( $r, $choice );
	}

	/**
	 * Refuses a choice that is not listed, a plan below the minimum, or an operating system the app cannot run on.
	 *
	 * @param mixed                $why  Refusal so far.
	 * @param mixed                $r    Resource.
	 * @param array<string, mixed> $args Arguments.
	 * @return mixed
	 */
	public static function check( $why, $r, $args ) {
		// The guest is changing the app's address: a reinstall now would wipe the server under it. A change that only waits for DNS does not stop one,
		// and neither does one that is slow (the guest does not answer after the limit): the reinstall is the way out of a guest that never ends.
		if ( null === $why && $r instanceof Resource && 'applying' === (string) $r->get( 'app_chg_state' ) && 'slow' !== (string) $r->get( 'app_chg_reason' ) ) {
			return __( 'The domain of the app is being changed. Try again in a few minutes.', 'beltoft-services' );
		}
		if ( $r instanceof Resource && ( '' === (string) $r->get( 'app_id' ) || self::is_switch( $r, (array) $args ) ) ) {
			$why = self::plain_check( $why, $r, $args );
			if ( null !== $why ) {
				return $why;
			}
			$pick = self::plain_pick( $r, $args['app_version'] ?? '' );
			if ( is_array( $pick ) && ! Ipv4Meta::has_main( $r ) ) {
				return self::needs_ipv4_text();
			}
			$choice = self::domain_choice( $r, $args, is_array( $pick ) ? (array) Apps::definition( $pick[0] ) : array() );
			return is_string( $choice ) ? $choice : self::domain_release_refusal( $r, $choice );
		}

		$options = $r instanceof Resource ? self::options( $r ) : null;

		if ( null !== $why || null === $options ) {
			return $why;
		}

		$version = self::wanted( $r, $options, $args['app_version'] ?? '' );

		if ( null === $version ) {
			return __( 'Choose one of the listed app versions.', 'beltoft-services' );
		}

		if ( '' === $version ) {
			return self::domain_release_refusal( $r, array( 'mode' => 'none' ) );
		}

		// A one-click app needs an IPv4 address: a server of an IPv6-only plan has none until the add-on gives it one.
		if ( ! Ipv4Meta::has_main( $r ) ) {
			return self::needs_ipv4_text();
		}

		$full    = Apps::version( (string) $r->get( 'app_id' ), $version );
		$record  = VmRecords::for_resource( $r->id() );
		$cluster = $record ? Clusters::get( $record['cluster'] ) : null;
		$plan    = (array) $r->get( 'plan' );
		$plan['disk_gb'] = Panels::disk_gb( $r );
		$refusal = null === $full ? null : Apps::plan_refusal( $full, $plan );

		if ( null !== $refusal ) {
			return $refusal;
		}

		$os = isset( $args['os'] ) && '' !== $args['os'] ? (int) $args['os'] : (int) $r->get( OsField::META );

		if ( null === $cluster || null === $full ) {
			return __( 'This app cannot be installed on this server.', 'beltoft-services' );
		}

		$template = $os > 0 ? $os : Apps::version_template( $cluster, $full );

		if ( ! in_array( Apps::family_of( $cluster, $template ), (array) $full['os'], true ) ) {
			return Apps::needs_system_text( $cluster, $full );
		}

		$why = Apps::check( $cluster, array_merge( $plan, array( 'template' => $template ) ), (string) $r->get( 'app_id' ), $version );

		if ( null !== $why ) {
			return $why . '.';
		}

		$choice = self::domain_choice( $r, $args, (array) $options['app'] );
		return is_string( $choice ) ? $choice : self::domain_release_refusal( $r, $choice );
	}

	/**
	 * The refusal of an app on a server that has no IPv4 address.
	 */
	public static function needs_ipv4_text(): string {
		return __( 'This app needs an IPv4 address. Add one to the server.', 'beltoft-services' );
	}

	/**
	 * The check for a server without an app: no choice, or an app that checkout would also accept here.
	 *
	 * @param mixed                $why  Refusal so far.
	 * @param array<string, mixed> $args Arguments.
	 * @return mixed
	 */
	private static function plain_check( $why, Resource $r, array $args ) {
		if ( null !== $why ) {
			return $why;
		}

		$pick = self::plain_pick( $r, $args['app_version'] ?? '' );

		if ( null === $pick ) {
			return null;
		}

		if ( false === $pick ) {
			return __( 'Choose one of the listed app versions.', 'beltoft-services' );
		}

		$options = self::offers( $r, (string) $r->get( 'app_id' ) );
		$full    = Apps::version( $pick[0], $pick[1] );
		$cluster = $options['cluster'];
		$plan    = $options['plan'];

		if ( null === $full ) {
			return __( 'Choose one of the listed app versions.', 'beltoft-services' );
		}

		$refusal = Apps::plan_refusal( $full, $plan );

		if ( null !== $refusal ) {
			return $refusal;
		}

		$os = isset( $args['os'] ) && '' !== $args['os'] ? (int) $args['os'] : 0;

		if ( $os > 0 && ! in_array( Apps::family_of( $cluster, $os ), (array) $full['os'], true ) ) {
			return Apps::needs_system_text( $cluster, $full );
		}

		$why = Apps::check( $cluster, array_merge( $plan, array( 'template' => Apps::version_template( $cluster, $full, $os ) ) ), $pick[0], $pick[1] );

		if ( null !== $why ) {
			return $why . '.';
		}

		return AppLicence::paid( $pick[0] ) ? self::paid_check( $r, $pick[0], (string) ( $args['app_tier'] ?? '' ) ) : null;
	}

	/**
	 * The licence of a paid app: a tier is chosen, and (when the reinstall runs, not when checkout is asked for) the
	 * server holds an active licence of the app, so nothing is reinstalled before it is paid.
	 *
	 * @param string $app_id App id.
	 * @param string $tier   Tier key posted.
	 */
	private static function paid_check( Resource $r, string $app_id, string $tier ): ?string {
		$def  = (array) Apps::definition( $app_id );
		$tier = sanitize_key( $tier );

		if ( '' === $tier ) {
			/* translators: %s: app name */
			return sprintf( __( '%s has a licence. Choose a tier, or no app.', 'beltoft-services' ), (string) ( $def['name'] ?? $app_id ) );
		}

		// A kept licence of the customer's own is used, not bought: nothing is quoted or paid, and the licence is linked when the install starts.
		$use = AppLicenceKeep::use_choice( $tier );

		if ( null !== $use ) {
			// The server's own licence of this app is used when it has one; the kept licence then stays kept.
			if ( ! AppReinstallPaid::quoting() && AppReinstallPaid::licensed( $r, $app_id ) ) {
				return null;
			}

			return null !== AppLicenceKeep::offered( $app_id, $use, (int) ( $r->license()['user_id'] ?? 0 ) ) ? null : __( 'The licence you chose can no longer be used. Choose a tier, or no app.', 'beltoft-services' );
		}

		$found = AppLicence::tier( $app_id, $tier, false );

		if ( null === $found ) {
			return __( 'Choose one of the listed tiers.', 'beltoft-services' );
		}

		if ( AppReinstallPaid::quoting() ) {
			return null === AppLicence::tier( $app_id, $tier ) || null === AppLicence::line_variation( $found, AppLicence::usage_billed( $r ) )
				? __( 'This tier cannot be bought for this server now. Choose another tier or no app.', 'beltoft-services' )
				: null;
		}

		return AppReinstallPaid::licensed( $r, $app_id ) ? null : __( 'This app needs its licence to be paid first. Choose the app on the Reinstall tab again.', 'beltoft-services' );
	}

	/** Domain target and an exact old A-record deletion request, stored without doing DNS work. */
	private static function domain_meta( Resource $r, array $args, array $app ): array {
		$choice = self::domain_choice( $r, $args, $app, false );
		if ( is_string( $choice ) || null !== self::domain_release_refusal( $r, $choice ) ) {
			return array();
		}

		$meta = array( 'app_domain_error' => null, 'app_domain_tries' => null );
		$published = (string) $r->get( 'app_domain' );
		$own       = (string) $r->get( 'app_domain_own' );
		if ( 'keep' === $choice['mode'] ) {
			if ( AppOwnDomain::lost( $r ) ) {
				// The name was live and no longer points to the server: nothing is reset. The reinstall keeps the name, and the watch keeps
				// its loss, its reminders and the warning on the page (a restart of the wait would hide the loss and mail nobody). The
				// customer can change the name, or fix the record; the daily look finds it again.
				return $meta;
			}
			if ( '' !== $own && 'live' !== (string) $r->get( 'app_domain_dns' ) ) {
				// The name was never confirmed, or the wait ran out: the wait starts again with the new install.
				return array_merge( $meta, AppOwnDomain::fresh_wait( $own ) );
			}
			if ( '' !== (string) $r->get( 'app_domain_error' ) ) {
				$meta['app_domain'] = null;
				$meta['app_domain_want'] = $choice['fqdn'];
			}
			return $meta;
		}

		$meta['app_domain'] = null;
		$meta['app_domain_made'] = null;
		$meta['app_domain_want'] = 'change' === $choice['mode'] ? $choice['fqdn'] : null;
		$meta['app_zone'] = 'change' === $choice['mode'] ? $choice['zone'] : null;
		$meta = array_merge( $meta, 'own' === $choice['mode'] ? AppOwnDomain::fresh_wait( $choice['fqdn'] ) : AppOwnDomain::cleared() );

		// The old name's records we wrote go to the removal queue; a name that was ours to leave is noted (AppDomainRelease::queue_old).
		$meta = array_merge( $meta, AppDomainRelease::queue_old( $r ) );
		return $meta;
	}

	/**
	 * The meta of a reinstall that follows the choice: a fresh install state for the app, or no app.
	 *
	 * @param mixed                $meta Meta so far.
	 * @param mixed                $r    Resource.
	 * @param array<string, mixed> $args Arguments.
	 * @return mixed
	 */
	public static function meta( $meta, $r, $args ) {
		$out = self::meta_for( $meta, $r, $args );
		// A change of domain that still waits belonged to the app that is wiped now; records it wrote for a name go to the removal queue first.
		return is_array( $out ) && $r instanceof Resource && '' !== (string) $r->get( 'app_chg_state' ) ? AppDomainChange::forget( $r, $out ) : $out;
	}

	/**
	 * The meta of the choice itself.
	 *
	 * @param mixed                $meta Meta so far.
	 * @param mixed                $r    Resource.
	 * @param array<string, mixed> $args Arguments.
	 * @return mixed
	 */
	private static function meta_for( $meta, $r, $args ) {
		if ( is_array( $meta ) && $r instanceof Resource && ( '' === (string) $r->get( 'app_id' ) || self::is_switch( $r, (array) $args ) ) ) {
			$pick   = self::plain_pick( $r, $args['app_version'] ?? '' );
			$record = VmRecords::for_resource( $r->id() );
			$full   = is_array( $pick ) ? Apps::version( $pick[0], $pick[1] ) : null;
			$os     = $record && null !== $full ? Apps::version_template( (array) Clusters::get( $record['cluster'] ), $full, isset( $args['os'] ) && '' !== $args['os'] ? (int) $args['os'] : 0 ) : 0;

			if ( ! is_array( $pick ) ) {
				return null === $pick && ( '' !== self::current_domain( $r ) || $r->get( 'app_domain_old' ) ) ? array_merge( $meta, self::domain_meta( $r, $args, array() ) ) : $meta;
			}
			if ( $os <= 0 || null === $full ) {
				return $meta;
			}

			// The app runs on its own system, as at checkout: the posted one when the version runs on it, else the version's.
			$paid = AppLicence::paid( $pick[0] ) ? array( 'app_tier' => sanitize_key( (string) ( $args['app_tier'] ?? '' ) ), AppLicenceKeep::USE => null ) : array();
			$use  = AppLicence::paid( $pick[0] ) ? AppLicenceKeep::use_choice( sanitize_key( (string) ( $args['app_tier'] ?? '' ) ) ) : null;
			// A server that holds a licence of this app already keeps using it: a kept one chosen beside it stays kept.
			$kept = null === $use || AppReinstallPaid::licensed( $r, $pick[0] ) ? null : AppLicenceKeep::offered( $pick[0], $use, (int) ( $r->license()['user_id'] ?? 0 ), false );

			if ( null !== $use && null === $kept ) {
				$current = AppLicence::current( $r );
				$paid    = array( 'app_tier' => $current ? (string) ( ( (array) $current->get( 'plan' ) )['tier'] ?? '' ) : '', AppLicenceKeep::USE => null );
			}

			if ( null !== $kept ) {
				// The licence's own tier, and the licence to link when the install starts (AppLicenceKeep::claim_chosen).
				$paid = array( 'app_tier' => (string) ( ( (array) $kept->get( 'plan' ) )['tier'] ?? '' ), AppLicenceKeep::USE => $use );
			}

			return array_merge( $meta, self::fresh(), self::domain_meta( $r, $args, (array) Apps::definition( $pick[0] ) ), array( 'app_id' => $pick[0], 'app_version' => $pick[1], OsField::META => $os ), $paid );
		}

		$options = is_array( $meta ) && $r instanceof Resource ? self::options( $r ) : null;

		if ( null === $options ) {
			return $meta;
		}

		$version = self::wanted( $r, $options, $args['app_version'] ?? '' );

		if ( null === $version ) {
			return $meta;
		}

		// The install starts again from nothing: a new request, no old status, no old login.
		$meta = array_merge( $meta, self::fresh() );

		if ( '' === $version ) {
			return array_merge(
				$meta,
				self::domain_meta( $r, $args, array() ),
				array(
					'app_id'          => '',
					'app_version'     => '',
				)
			);
		}

		$meta['app_version'] = $version;

		return array_merge( $meta, self::domain_meta( $r, $args, (array) $options['app'] ) );
	}
}

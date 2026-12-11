<?php
/**
 * The Dedicated servers area in the v2 dashboard: the list and one server with the tabs of its page.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\ManualServer;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\MenuCounts;
use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses: Dedicated::row() for the list, ManualServerPanel::parts() (through V2Panes) for
 * the server. build() holds what only a write or a setting changes; live() holds the state, the running task, whether the controls and the
 * root password are there and the reinstall, read on every request from what the site stores. The supplier is never asked here: the page
 * reads the controls from the classic route resources/<id>/dedicated, as the classic page does. No password is part of any answer.
 */
final class V2Views implements View {

	/** The first part of every address of the area. */
	public const SEGMENT = 'dedicated';

	/** The flag of the menu entry (it shows only for a customer who has a dedicated server). */
	public const FLAG = 'dedicated';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter(
			'beltoft_services_v2_views',
			static function ( $views ) {
				$views   = is_array( $views ) ? $views : array();
				$views[] = new self();

				return $views;
			},
			10
		);
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 60 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 30 );
		add_filter( 'beltoft_services_v2_long_cached', array( __CLASS__, 'long_cached' ), 30 );
		add_filter( 'beltoft_services_v2_menu_flags', array( __CLASS__, 'menu_flags' ), 10, 2 );
		add_filter( 'beltoft_services_v2_service_routes', array( __CLASS__, 'service_routes' ), 30 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
	}

	/**
	 * Answers beltoft_services_v2_service_routes: the classic address part of the area's tab and the dashboard's route for it.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<string, string>
	 */
	public static function service_routes( $routes ): array {
		return ( is_array( $routes ) ? $routes : array() ) + array( self::area()->slug() => self::SEGMENT );
	}

	/**
	 * The scripts of the area. They use what the server page shares (its actions), so they come after those scripts.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/ded-logic.js', 'assets/v2/dedicated.js', 'assets/v2/ded-tabs.js' ) );
	}

	/**
	 * The words of the list that are not in its data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		$area = self::area();

		return ( is_array( $words ) ? $words : array() ) + array(
			'dedicated'        => $area->label(),
			'dedicated_none'   => __( 'You have no dedicated server yet.', 'beltoft-services' ),
			'dedicated_server' => __( 'Server', 'beltoft-services' ),
		);
	}

	/**
	 * The list is the same page for every customer: the page cache may keep it as long as the base.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<int, string>
	 */
	public static function long_cached( $routes ): array {
		$routes   = is_array( $routes ) ? $routes : array();
		$routes[] = self::SEGMENT;

		return $routes;
	}

	/**
	 * The classic menu shows the area only to a customer who has a dedicated server (MenuCounts, the rule of the classic menu count).
	 *
	 * @param mixed $flags   Flags so far.
	 * @param mixed $user_id Customer.
	 * @return array<int, string>
	 */
	public static function menu_flags( $flags, $user_id = 0 ): array {
		$flags = is_array( $flags ) ? $flags : array();

		if ( (int) ( MenuCounts::of( (int) $user_id )[ self::area()->slug() ] ?? 0 ) > 0 ) {
			$flags[] = self::FLAG;
		}

		return $flags;
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the dedicated servers endpoint: the classic address `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
	 *
	 * @param mixed $route Route so far.
	 * @param mixed $key   Endpoint key.
	 * @param mixed $value Value after the endpoint.
	 * @param mixed $user  Customer.
	 */
	public static function classic_route( $route, $key = '', $value = '', $user = 0 ): string {
		if ( '' !== (string) $route || self::area()->slug() !== (string) $key ) {
			return (string) $route;
		}

		return \BeltoftServices\Account\V2\ClassicRoute::service( (string) $value, self::area()->key_name(), self::SEGMENT, static fn( array $license ): string => Slugs::value( $license ), (int) $user, array() );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || self::SEGMENT !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'dedicated', 'arg' => '' );
		}

		// dedicated/<slug>/<tab> is the same view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'dedicated_server', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a server must resolve among the customer's own services and
	 * its licence must belong to the customer.
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		return 'dedicated' === $name || null !== $this->owned_server( $user_id, $arg );
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => self::area()->label(), 'route' => self::SEGMENT, 'order' => 100, 'when' => self::FLAG, 'icon' => 'M3 4h18v6H3zM3 14h18v6H3zM7 7h.01M7 17h.01' ) );
	}

	/**
	 * The classic area.
	 */
	private static function area(): ServiceArea {
		return ServiceArea::get( Dedicated::class );
	}

	/**
	 * The customer's server for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	private function owned_server( int $user_id, string $slug ): ?Resource {
		$area       = self::area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || ManualServerDriver::ID !== $resource->get( 'driver' ) ) {
			return null;
		}

		$license = $resource->license();

		return is_array( $license ) && $area->is_member( $license ) && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'dedicated' === $name ) {
			return $this->build_list( $user_id );
		}

		$resource = $this->owned_server( $user_id, $arg );

		return $resource ? $this->build_server( $resource ) : null;
	}

	/**
	 * The list: the rows of the classic area, without their state.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	private function build_list( int $user_id ): array {
		$area     = self::area();
		$licenses = Endpoint::licenses_for_user( $user_id );
		Resource::preload( array_map( static fn( $license ) => (int) ( $license['id'] ?? 0 ), $licenses ) );
		$groups = Endpoint::split( $licenses );
		$views  = array();

		foreach ( array_slice( (array) ( $groups[ $area->slug() ] ?? array() ), 0, 100 ) as $license ) {
			$view                       = LicenseView::license( $license );
			$views[ (int) $view['id'] ] = $view;
		}

		$sorted = $area->sort( array_values( $views ) );
		$rows   = array();

		foreach ( $area->rows( $sorted['members'], $sorted['resources'] ) as $row ) {
			$resource = Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : null;
			$rows[]   = array(
				'id'    => (int) $row['id'],
				'route' => $license ? self::SEGMENT . '/' . ( empty( $license['user_id'] ) ? (string) (int) $license['id'] : Slugs::value( $license ) ) : '',
				'url'   => (string) $row['url'],
				'name'  => (string) $row['name'],
			);
		}

		return array( 'rows' => $rows, 'buttons' => $area->buttons() );
	}

	/**
	 * The live values of the rows, by resource id: the state word and its tone and the specs, as the classic row prints them.
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<int, array<string, string>>
	 */
	private static function rows_live( array $rows ): array {
		$live = array();
		$area = self::area();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );
			$license  = $resource ? $resource->license() : null;

			if ( $resource && is_array( $license ) && ! Resource::gone( $resource ) && $resource->visible_to( get_current_user_id() ) ) {
				$classic                  = $area->row( LicenseView::license( $license ), $resource );
				$live[ (int) $row['id'] ] = array( 'state' => (string) $classic['state'], 'tone' => (string) $classic['tone'], 'details' => (string) $classic['details'] );
			}
		}

		return $live;
	}

	/**
	 * One server: the tabs of the page and the pane of each.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>
	 */
	private function build_server( Resource $r ): array {
		$area    = self::area();
		$license = $r->license();
		$view    = LicenseView::license( $license );
		$panes   = V2Panes::panes( $r );
		$tabs    = array();

		foreach ( V2Panes::tabs() as $slug => $title ) {
			$tabs[] = array(
				'slug'    => $slug,
				'title'   => $title,
				'classic' => $area->url( $license ),
				'pane'    => isset( $panes[ $slug ] ),
			);
		}

		// The Delete tab is the v2 dashboard's own and the last: the classic page keeps its block in the overview, so its link is the overview's.
		if ( is_array( $panes['delete'] ?? null ) ) {
			$tabs[] = array(
				'slug'    => 'delete',
				'title'   => __( 'Delete', 'beltoft-services' ),
				'classic' => $area->url( $license ),
				'pane'    => true,
			);
		}

		return array(
			'id'      => $r->id(),
			'name'    => $area->title_of( $r, $view ),
			'kind'    => $area->label_of( $r ),
			'renews'  => ServerLinks::renewal( $license ),
			'classic' => $area->url( $license ),
			'tabs'    => $tabs,
			'panes'   => $panes,
			't'       => \BeltoftServices\Proxmox\Vm\V2Words::strings() + V2Words::words(),
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'dedicated' === $name ) {
			return array( 'rows' => self::rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		$resource = $this->owned_server( $user_id, $arg );

		return $resource ? V2Panes::live( $resource ) + \BeltoftServices\Account\V2\ViewOnly::of( $resource, $user_id ) : array();
	}
}

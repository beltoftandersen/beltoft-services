<?php
/**
 * The backup storage area in the v2 dashboard: the list and one box with the tabs of its page.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Storage;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\MenuCounts;
use BeltoftServices\Account\Panel;
use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Progress;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses: Storage::row() for the list, Boxes::connection() (through V2Panes) and
 * StoragePanel::status_text() for the box. build() holds what only a write or a setting changes and asks the storage provider for
 * nothing; live() reads the box (Boxes::refresh(), the same call the classic page makes) and holds the state, the usage, the access
 * switches, the snapshots and the running task on every request. The password is never part of any answer: a reveal is a call.
 */
final class V2Views implements View {

	/** The first part of every address of the area. */
	public const SEGMENT = 'storage';

	/** The flag of the menu entry (it shows only for a customer who has a box). */
	public const FLAG = 'storage';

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
	}

	/**
	 * The scripts of the area. They use what the server page shares (its actions), so they come after those scripts.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/storage-logic.js', 'assets/v2/storage.js', 'assets/v2/storage-tabs.js' ) );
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
			'storage'      => $area->label(),
			'storage_back' => $area->all_label(),
			'storage_none' => __( 'You have no online backup yet.', 'beltoft-services' ),
			'storage_box'  => __( 'Online backup', 'beltoft-services' ),
			'storage_size' => __( 'Size', 'beltoft-services' ),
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
	 * The classic menu shows the area only to a customer who has a box (MenuCounts, the rule of the classic menu count).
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

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || self::SEGMENT !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'storage', 'arg' => '' );
		}

		// storage/<slug>/<tab> is the same view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'storage_box', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a box must resolve among the customer's own services and
	 * its licence must belong to the customer.
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		return 'storage' === $name || null !== $this->owned_box( $user_id, $arg );
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => self::area()->label(), 'route' => self::SEGMENT, 'order' => 80, 'when' => self::FLAG ) );
	}

	/**
	 * The classic area.
	 */
	private static function area(): ServiceArea {
		return ServiceArea::get( Storage::class );
	}

	/**
	 * The customer's box for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	private function owned_box( int $user_id, string $slug ): ?Resource {
		$area       = self::area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->owned_by( $user_id ) || Resource::gone( $resource ) || StorageDriver::ID !== $resource->get( 'driver' ) ) {
			return null;
		}

		$license = $resource->license();

		return is_array( $license ) && $area->is_member( $license ) && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'storage' === $name ) {
			return $this->build_list( $user_id );
		}

		$resource = $this->owned_box( $user_id, $arg );

		return $resource ? $this->build_box( $resource ) : null;
	}

	/**
	 * The list: the rows of the classic area, without their state and size.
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
				'route' => $license ? self::SEGMENT . '/' . Slugs::value( $license ) : '',
				'url'   => (string) $row['url'],
				'name'  => (string) $row['name'],
			);
		}

		return array( 'rows' => $rows, 'buttons' => $area->buttons() );
	}

	/**
	 * The live values of the rows, by resource id: the state word and its tone, the size and the country, as the classic row prints them.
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

			if ( $resource && is_array( $license ) && ! Resource::gone( $resource ) ) {
				$classic                  = $area->row( LicenseView::license( $license ), $resource );
				$live[ (int) $row['id'] ] = array( 'state' => (string) $classic['state'], 'tone' => (string) $classic['tone'], 'details' => (string) $classic['details'] );
			}
		}

		return $live;
	}

	/**
	 * One box: the tabs of the page and the pane of each.
	 *
	 * @param Resource $r Box.
	 * @return array<string, mixed>
	 */
	private function build_box( Resource $r ): array {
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

		return array(
			'id'      => $r->id(),
			'name'    => (string) ( $view['product'] ?? '' ),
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
		if ( 'storage' === $name ) {
			return array( 'rows' => self::rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		$resource = $this->owned_box( $user_id, $arg );

		return $resource ? V2Panes::live( $resource ) : array();
	}

	/**
	 * The head of a page as the classic head reads it, for the live part.
	 *
	 * @param Resource $r Box.
	 * @return array<string, mixed>
	 */
	public static function head( Resource $r ): array {
		$state                = (string) $r->get( 'state' );
		$group                = Panel::group( $state, $r );
		$build                = Progress::build( $r );
		$steps                = array();
		list( $badge, $tone ) = ServiceArea::state( $r );

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		// The classic page names the state of a ready or paused box in its own words (Active, Access off).
		if ( in_array( $state, array( 'ready', 'paused' ), true ) && empty( $build['active'] ) ) {
			$badge = StoragePanel::status_text( $r );
		}

		return array(
			'group'    => $group,
			'badge'    => $badge,
			'tone'     => $tone,
			'message'  => ! empty( $build['active'] ) ? '' : Panel::message( $state, $r ),
			'busy'     => (bool) $build['active'],
			'progress' => ! empty( $build['active'] ) || 'idle' !== (string) ( $build['phase'] ?? 'idle' ) ? array(
				'phase' => (string) ( $build['phase'] ?? '' ),
				'text'  => (string) ( $build['text'] ?? '' ),
				'steps' => $steps,
				'note'  => (string) ( $build['note'] ?? '' ),
				'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
				'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
				'leave' => (string) ( $build['leave'] ?? '' ),
			) : null,
		);
	}
}

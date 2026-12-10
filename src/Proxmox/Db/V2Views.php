<?php
/**
 * The Databases area in the v2 dashboard: the list and one database with every tab of the classic page.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Progress;
use BeltoftServices\Resource;
use BeltoftServices\Usage\CustomerDelete;
use BeltoftServices\Usage\Estimate;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses: ServiceArea::sort() and Databases::row() for the list, DbCard::view() for the
 * database (the array the classic template prints, through V2Panes), ServiceArea::state() for the state word. build() holds what only a
 * write changes; live() holds the state, the power, the buttons, the progress, the cost and what follows them (the visitor's address,
 * what the power allows), read on every request from what the site already stores (no Proxmox call).
 */
final class V2Views implements View {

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
		add_filter( 'beltoft_services_v2_overview_blocks', array( __CLASS__, 'overview_blocks' ), 20, 3 );
		add_filter( 'beltoft_services_v2_create', array( __CLASS__, 'create' ) );
		add_filter( 'beltoft_services_v2_overview_live', array( __CLASS__, 'overview_live' ), 20, 2 );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 50 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 20 );
		add_filter( 'beltoft_services_v2_long_cached', array( __CLASS__, 'long_cached' ), 20 );
		add_filter( 'beltoft_services_v2_service_routes', array( __CLASS__, 'service_routes' ), 20 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
		add_filter( 'beltoft_services_v2_classic_query_keys', array( __CLASS__, 'classic_query_keys' ) );
	}

	/**
	 * Answers beltoft_services_v2_service_routes: the classic address part of the databases' tab and the dashboard's route for it.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<string, string>
	 */
	public static function service_routes( $routes ): array {
		return ( is_array( $routes ) ? $routes : array() ) + array( self::area()->slug() => 'databases' );
	}

	/**
	 * The scripts of the area: the decisions, the list and the page with its Overview tab, then the other tabs. They use what the server
	 * page shares (its actions, its network tab), so they come after those scripts.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/db-logic.js', 'assets/v2/databases.js', 'assets/v2/db-tabs.js', 'assets/v2/order-logic.js', 'assets/v2/database-new.js' ) );
	}

	/**
	 * The words of the list that are not in its data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'databases'      => __( 'Databases', 'beltoft-services' ),
			'databases_back' => __( 'All databases', 'beltoft-services' ),
			'databases_none' => __( 'You have no databases yet.', 'beltoft-services' ),
			'database'       => __( 'Database', 'beltoft-services' ),
			'db_engine'      => __( 'Engine', 'beltoft-services' ),
			'db_address'     => __( 'Host', 'beltoft-services' ),
			'db_running'     => __( 'Running', 'beltoft-services' ),
			'db_stopped'     => __( 'Stopped', 'beltoft-services' ),
			'db_busy'        => __( 'Busy', 'beltoft-services' ),
			'new_database'   => __( 'New database', 'beltoft-services' ),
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
		$routes[] = 'databases';

		return $routes;
	}

	/**
	 * Answers beltoft_services_v2_classic_query_keys: the arguments the database order page reads (a link with them is still a page, not an action).
	 *
	 * @param mixed $keys Names so far.
	 * @return array<int, string>
	 */
	public static function classic_query_keys( $keys ): array {
		return array_merge( is_array( $keys ) ? $keys : array(), array( 'plan', 'engine' ) );
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the databases endpoint: the classic address `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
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

		return \BeltoftServices\Account\V2\ClassicRoute::service( (string) $value, self::area()->key_name(), 'databases', static fn( array $license ): string => Slugs::value( $license ), (int) $user, array( 'new' => 'new' ) );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || 'databases' !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'databases', 'arg' => '' );
		}

		// databases/new is the page that orders a database (the classic New database page); a database's own slug is never "new".
		if ( 'new' === $segments[1] && 2 === count( $segments ) ) {
			return array( 'name' => 'database_new', 'arg' => '' );
		}

		// databases/<slug>/<tab> is the same view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'database', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a database must resolve among the customer's own
	 * services and its licence must belong to the customer (user_id).
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		// The New database page holds only what the shop offers and the customer's own state.
		return 'databases' === $name || 'database_new' === $name || null !== $this->owned_database( $user_id, $arg );
	}

	/**
	 * Listener of beltoft_services_v2_create: the area's order buttons as entries of the Create menu of the bar.
	 *
	 * @param mixed $entries Entries so far.
	 * @return array<int, mixed>
	 */
	public static function create( $entries ): array {
		$entries = is_array( $entries ) ? $entries : array();

		foreach ( array_map( static fn( array $b ): array => $b + array( 'route' => self::area()->url_new() === (string) $b['url'] ? 'databases/new' : '' ), self::area()->buttons() ) as $i => $button ) {
			$entries[] = array( 'label' => (string) $button['label'], 'url' => (string) $button['url'], 'route' => (string) $button['route'], 'order' => 45 - $i );
		}

		return $entries;
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => self::area()->label(), 'route' => 'databases', 'order' => 40, 'icon' => 'M5 6a7 3 0 1 0 14 0a7 3 0 1 0-14 0M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3' ) );
	}

	/**
	 * The classic area.
	 */
	private static function area(): ServiceArea {
		return ServiceArea::get( Databases::class );
	}

	/**
	 * The customer's database for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	private function owned_database( int $user_id, string $slug ): ?Resource {
		$area       = self::area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || ! DbAccess::is_db( $resource ) ) {
			return null;
		}

		$license = $resource->license();

		return is_array( $license ) && $area->is_member( $license ) && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'databases' === $name ) {
			return $this->build_list( $user_id );
		}

		if ( 'database_new' === $name ) {
			return V2NewDatabase::data( $user_id );
		}

		$resource = $this->owned_database( $user_id, $arg );

		return $resource ? $this->build_database( $resource ) : null;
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
			$view                         = LicenseView::license( $license );
			$views[ (int) $view['id'] ] = $view;
		}

		$sorted = $area->sort( array_values( $views ) );

		// The button that opens the New database page carries the dashboard's own route; the classic page keeps its own address.
		$new = $area->url_new();

		return array(
			'rows'    => self::static_rows( $area->rows( $sorted['members'], $sorted['resources'] ) ),
			'buttons' => array_map( static fn( array $b ): array => $b + array( 'route' => $new === (string) $b['url'] ? 'databases/new' : '' ), $area->buttons() ),
		);
	}

	/**
	 * The static part of rows: what only a write changes, with the route of the database's v2 page.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of Databases::row().
	 * @return array<int, array<string, mixed>>
	 */
	private static function static_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : array();
			$out[]    = array(
				'id'      => (int) $row['id'],
				'route'   => $license ? 'databases/' . ( empty( $license['user_id'] ) ? (string) (int) $license['id'] : Slugs::value( $license ) ) : '',
				'url'     => (string) $row['url'],
				'name'    => (string) $row['name'],
				'details' => (string) $row['details'],
				'extra'   => (string) $row['extra'],
			);
		}

		return $out;
	}

	/**
	 * The live values of rows, by resource id: the state word and its tone, as the classic row prints them.
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<int, array<string, string>>
	 */
	private static function rows_live( array $rows ): array {
		$live = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );

			// The ids come from the cached list: a service that has changed hands since is left out.
			if ( $resource && ! Resource::gone( $resource ) && $resource->visible_to( get_current_user_id() ) ) {
				list( $state, $tone ) = ServiceArea::state( $resource );
				$entry                    = array( 'state' => $state, 'tone' => $tone );

				// A ready database says what its head says: Busy while a job runs on it, Stopped, else Running (the flags the head carries).
				if ( 'ready' === \BeltoftServices\Account\Panel::group( (string) $resource->get( 'state' ), $resource ) ) {
					$card  = DbCard::view( $resource );
					$power = (string) $card['power']['state'];

					$entry['show_power'] = 'ready' === $card['kind'] && ( $card['power']['busy'] || in_array( $power, array( 'running', 'stopped' ), true ) );
					$entry['power']      = $power;
					$entry['power_busy'] = (bool) $card['power']['busy'];
				}

				$live[ (int) $row['id'] ] = $entry;
			}
		}

		return $live;
	}

	/**
	 * Answers beltoft_services_v2_overview_blocks: the database rows of the overview, without their state. The block takes the place of the
	 * classic section of the same key.
	 *
	 * @param mixed $blocks Blocks so far.
	 * @param mixed $data   OverviewData::data().
	 * @param mixed $limit  Rows per block.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_blocks( $blocks, $data = array(), $limit = 0 ): array {
		$blocks = is_array( $blocks ) ? $blocks : array();
		$area   = ServiceArea::find( 'databases' );
		$rows   = array();

		foreach ( is_array( $data ) && is_array( $data['databases'] ?? null ) ? $data['databases'] : array() as $row ) {
			$rows[] = array(
				'id'      => (int) ( $row['service'] ?? 0 ),
				'url'     => (string) ( $row['url'] ?? '' ),
				'name'    => (string) ( $row['name'] ?? '' ),
				'details' => (string) ( $row['sub'] ?? '' ),
				'extra'   => '',
			);
		}

		if ( ! $area ) {
			return $blocks;
		}

		$count    = count( $rows );
		$rows     = (int) $limit > 0 ? array_slice( $rows, 0, (int) $limit ) : $rows;
		$blocks[] = array(
			'key'      => 'databases',
			'replaces' => 'databases',
			'heading'  => $area->label(),
			'empty'    => $area->empty_line(),
			'route'    => 'databases',
			'more'     => $area->all_label(),
			'rows'     => self::static_rows( $rows ),
			'count'    => $count,
		);

		return $blocks;
	}

	/**
	 * Answers beltoft_services_v2_overview_live: the state of the database rows shown, under the block's key.
	 *
	 * @param mixed $live   Live values so far, by block key.
	 * @param mixed $blocks The blocks of the overview.
	 * @return array<string, mixed>
	 */
	public static function overview_live( $live, $blocks = array() ): array {
		$live = is_array( $live ) ? $live : array();

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( is_array( $block ) && 'databases' === ( $block['key'] ?? '' ) ) {
				$live['databases'] = self::rows_live( (array) ( $block['rows'] ?? array() ) );
			}
		}

		return $live;
	}

	/**
	 * One database: the tab list of the classic page and one pane per tab.
	 *
	 * @param Resource $r Database.
	 * @return array<string, mixed>
	 */
	private function build_database( Resource $r ): array {
		$area    = self::area();
		$license = $r->license();
		$view    = LicenseView::license( $license );
		$card    = DbCard::view( $r );
		$panes   = V2Panes::panes( $r, $card );
		$tabs    = array();

		foreach ( $area->nav() as $slug => $title ) {
			$tabs[] = array(
				'slug'    => (string) $slug,
				'title'   => (string) $title,
				'classic' => $area->url( $license, 'overview' === $slug ? '' : (string) $slug ),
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
			'name'    => (string) ( $view['product'] ?? '' ),
			'classic' => $area->url( $license ),
			'engine'  => (string) $card['engine'],
			'tabs'    => $tabs,
			'panes'   => array_intersect_key( $panes, array_flip( array_column( $tabs, 'slug' ) ) ),
			't'       => \BeltoftServices\Proxmox\Vm\V2Words::strings() + V2Words::words(),
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'database_new' === $name ) {
			return V2NewDatabase::live( $user_id );
		}

		if ( 'databases' === $name ) {
			return array( 'rows' => self::rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		$resource = $this->owned_database( $user_id, $arg );

		if ( ! $resource ) {
			return array();
		}

		$state = (string) $resource->get( 'state' );
		$group = \BeltoftServices\Account\Panel::group( $state, $resource );
		$card  = DbCard::view( $resource );
		$build = Progress::build( $resource );
		$busy  = (bool) $build['active'];
		$steps = array();

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		list( $badge, $tone ) = ServiceArea::state( $resource );

		$power      = (string) $card['power']['state'];
		$show_power = 'ready' === $card['kind'] && ( $card['power']['busy'] || in_array( $power, array( 'running', 'stopped' ), true ) );
		$actions    = array_keys( (array) $card['power']['actions'] );

		return \BeltoftServices\Account\V2\ViewOnly::of( $resource, $user_id ) + array(
			'cost'    => Text::plain_text( (string) Estimate::cost_line( $resource->id() ) ),
			'head'    => array(
				'group'      => $group,
				'badge'      => $badge,
				'tone'       => $tone,
				'message'    => ! empty( $build['active'] ) ? '' : \BeltoftServices\Account\Panel::message( $state, $resource ),
				'power'      => $power,
				'busy'       => $busy,
				'power_busy' => (bool) $card['power']['busy'],
				'show_power' => $show_power,
				'progress'   => $busy || 'idle' !== (string) ( $build['phase'] ?? 'idle' ) ? array(
					'phase' => (string) ( $build['phase'] ?? '' ),
					'text'  => (string) ( $build['text'] ?? '' ),
					'steps' => $steps,
					'note'  => (string) ( $build['note'] ?? '' ),
					'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
					'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
					'leave' => (string) ( $build['leave'] ?? '' ),
				) : null,
				// What the customer may do now: the power buttons, as the classic head draws them, and the line about billing of a stopped database.
				'actions'    => $actions,
				'billing'    => $show_power && 'stopped' === $power && ! $card['power']['busy'] && array() !== $actions ? (string) $card['power']['note'] : '',
			),
			'flags'   => V2Panes::flags( $card ),
			// The box that tells the visitor whether their own address may connect: it depends on the address of this request.
			'connect' => is_array( $card['connect'] ) ? $this->connect( $card['connect'] ) : null,
			'blocker' => 'database' === CustomerDelete::kind( $resource ) ? CustomerDelete::blocker( $resource ) : null,
		);
	}

	/**
	 * The connect box, as DbConnect::build() gives it, without the private strings the page holds already.
	 *
	 * @param array<string, mixed> $connect DbConnect::build().
	 * @return array<string, mixed>
	 */
	private function connect( array $connect ): array {
		return array(
			'state'          => (string) $connect['state'],
			'my_ip'          => (string) $connect['my_ip'],
			'my_family'      => (int) $connect['my_family'],
			'can_allow'      => (bool) $connect['can_allow'],
			'hosts'          => array_values( array_map(
				static fn( $host ) => array( 'label' => (string) $host['label'], 'value' => (string) $host['value'] ),
				(array) $connect['hosts']
			) ),
			'host'           => (string) $connect['host'],
			'port'           => (int) $connect['port'],
			'user'           => (string) $connect['user'],
			'database'       => (string) $connect['database'],
			'command'        => (string) $connect['command'],
			'ca_hint'        => (string) $connect['ca_hint'],
			'ipv6_only'      => (bool) $connect['ipv6_only'],
			'add_url'        => (string) $connect['add_url'],
			'add_price'      => Text::plain_text( (string) $connect['add_price'] ),
			'adding'         => (bool) $connect['adding'],
			'sold_out'       => (bool) $connect['sold_out'],
			'private_host'   => (string) $connect['private_host'],
			'private_string' => (string) $connect['private_string'],
		);
	}
}

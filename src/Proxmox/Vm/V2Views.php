<?php
/**
 * The servers in the v2 dashboard: the list and one server's overview.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\ServerLinks;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Disk\DiskPanels;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The values come from the builders the classic pages use (Servers::rows(), Servers::live(), the Panels helpers, the tab filter of
 * the server template), so there is no second source. build() holds what only a write changes; live() holds the power, the bars,
 * the progress word and the cost line, read on every request from what the site already stores (no Proxmox call). The prototype
 * shows the Overview tab; every other tab and every action is a link to the classic page.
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
		add_filter( 'beltoft_services_v2_overview_blocks', array( __CLASS__, 'overview_blocks' ), 10, 3 );
		add_filter( 'beltoft_services_v2_create', array( __CLASS__, 'create' ) );
		add_filter( 'beltoft_services_v2_overview_live', array( __CLASS__, 'overview_live' ), 10, 2 );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 10 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 10 );
		add_filter( 'beltoft_services_v2_common_words', array( __CLASS__, 'common_words' ), 10 );
		add_filter( 'beltoft_services_v2_long_cached', array( __CLASS__, 'long_cached' ), 10 );
		add_filter( 'beltoft_services_v2_service_routes', array( __CLASS__, 'service_routes' ), 10 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
		add_filter( 'beltoft_services_v2_classic_query_keys', array( __CLASS__, 'classic_query_keys' ) );
	}

	/**
	 * Answers beltoft_services_v2_service_routes: the classic address part of the servers' tab and the dashboard's route for it.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<string, string>
	 */
	public static function service_routes( $routes ): array {
		return ( is_array( $routes ) ? $routes : array() ) + array( ServerLinks::slug() => 'servers' );
	}

	/**
	 * The scripts of the server section: the list, one server and its Overview tab, then the machine's own tabs. The tabs of other
	 * features add their script themselves, after these.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/server-logic.js', 'assets/v2/servers.js', 'assets/v2/server-tabs.js', 'assets/v2/order-logic.js', 'assets/v2/server-new.js' ) );
	}

	/**
	 * Answers beltoft_services_v2_common_words: the words every page of the dashboard shares are the server page's.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function common_words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + V2Words::strings();
	}

	/**
	 * The words of the server list that are not in its data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'back'    => __( 'All servers', 'beltoft-services' ),
			'empty'   => __( 'You have no servers yet.', 'beltoft-services' ),
			'servers' => __( 'Servers', 'beltoft-services' ),
			'server'  => __( 'Server', 'beltoft-services' ),
			'state'   => __( 'Status', 'beltoft-services' ),
			'usage'   => __( 'Usage', 'beltoft-services' ),
			'renews'  => __( 'Renews', 'beltoft-services' ),
			'new_server' => __( 'New server', 'beltoft-services' ),
		);
	}

	/**
	 * The server list is the same page for every customer: the page cache may keep it as long as the base.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<int, string>
	 */
	public static function long_cached( $routes ): array {
		$routes   = is_array( $routes ) ? $routes : array();
		$routes[] = 'servers';

		return $routes;
	}

	/**
	 * Answers beltoft_services_v2_classic_query_keys: the arguments the server order page reads (a link with them is still a page, not an action).
	 *
	 * @param mixed $keys Names so far.
	 * @return array<int, string>
	 */
	public static function classic_query_keys( $keys ): array {
		return array_merge( is_array( $keys ) ? $keys : array(), array_merge( array( 'plan' ), array_values( ServerPicker::prefill_fields() ) ) );
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the servers endpoint: the classic address `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
	 *
	 * @param mixed $route Route so far.
	 * @param mixed $key   Endpoint key.
	 * @param mixed $value Value after the endpoint.
	 * @param mixed $user  Customer.
	 */
	public static function classic_route( $route, $key = '', $value = '', $user = 0 ): string {
		if ( '' !== (string) $route || ServerLinks::slug() !== (string) $key ) {
			return (string) $route;
		}

		return \BeltoftServices\Account\V2\ClassicRoute::service( (string) $value, 'servers', 'servers', static fn( array $license ): string => Slugs::value( $license ), (int) $user, array( 'new' => 'new' ) );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || 'servers' !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'servers', 'arg' => '' );
		}

		// servers/new is the page that orders a server (the classic New server page); a server's own slug is never "new".
		if ( 'new' === $segments[1] && 2 === count( $segments ) ) {
			return array( 'name' => 'server_new', 'arg' => '' );
		}

		// servers/<slug>/<tab> is the same server view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'server', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a server must resolve among the customer's own
	 * services and its licence must belong to the customer (user_id, an e-mail match on a guest licence is not enough).
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		// The New server page holds only what the shop offers and the customer's own kept licences and domains.
		return 'servers' === $name || 'server_new' === $name || null !== $this->owned_server( $user_id, $arg );
	}

	/**
	 * Listener of beltoft_services_v2_create: the area's order buttons as entries of the Create menu of the bar.
	 *
	 * @param mixed $entries Entries so far.
	 * @return array<int, mixed>
	 */
	public static function create( $entries ): array {
		$entries = is_array( $entries ) ? $entries : array();

		foreach ( array_map( static fn( array $b ): array => $b + array( 'route' => ServerLinks::url_new() === (string) $b['url'] ? 'servers/new' : '' ), Servers::buttons() ) as $i => $button ) {
			$entries[] = array( 'label' => (string) $button['label'], 'url' => (string) $button['url'], 'route' => (string) $button['route'], 'order' => 25 - $i );
		}

		return $entries;
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => __( 'Servers', 'beltoft-services' ), 'route' => 'servers', 'order' => 20, 'icon' => 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01' ) );
	}

	/**
	 * The customer's server for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	private function owned_server( int $user_id, string $slug ): ?Resource {
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve( $slug, 'servers' );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || ! Servers::is_server( $resource->license() ) ) {
			return null;
		}

		return $resource;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'servers' === $name ) {
			return $this->build_list( $user_id );
		}

		if ( 'server_new' === $name ) {
			return V2NewServer::data( $user_id );
		}

		$resource = $this->owned_server( $user_id, $arg );

		return $resource ? $this->build_server( $resource ) : null;
	}

	/**
	 * The list.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	private function build_list( int $user_id ): array {
		$licenses = Endpoint::licenses_for_user( $user_id );
		Resource::preload( array_map( static fn( $license ) => (int) ( $license['id'] ?? 0 ), $licenses ) );
		$groups = Endpoint::split( $licenses );
		$views  = array();

		foreach ( array_slice( (array) ( $groups[ ServerLinks::slug() ] ?? array() ), 0, 100 ) as $license ) {
			$view                         = LicenseView::license( $license );
			$views[ (int) $view['id'] ] = $view;
		}

		// The same sort as the classic list and the menu count: the servers, and the other licenses of the tab (a kept app license) that
		// the menu counts too, so the number beside the menu and the list agree.
		$sorted = Servers::sort( array_values( $views ) );
		$others = array();

		foreach ( $sorted['others'] as $other ) {
			$note = Servers::other_note( $other );

			if ( $note ) {
				$others[] = $note;
			}
		}

		// The button that opens the New server page carries the dashboard's own route; the classic page keeps its own address.
		$new = ServerLinks::url_new();

		return array(
			'rows'    => self::static_rows( Servers::rows( array_values( $sorted['servers'] ), $sorted['resources'] ) ),
			'others'  => $others,
			'buttons' => array_map( static fn( array $b ): array => $b + array( 'route' => $new === (string) $b['url'] ? 'servers/new' : '' ), Servers::buttons() ),
		);
	}

	/**
	 * The static part of rows: what only a write changes, with the route of the server's v2 page.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of Servers::rows().
	 * @return array<int, array<string, mixed>>
	 */
	private static function static_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : array();
			$out[]    = array(
				'id'      => (int) $row['id'],
				'route'   => $license ? 'servers/' . ( empty( $license['user_id'] ) ? (string) (int) $license['id'] : Slugs::value( $license ) ) : '',
				'url'     => (string) $row['url'],
				'name'    => (string) $row['name'],
				'details' => (string) $row['details'],
				'renews'  => (string) $row['renews'],
			);
		}

		return $out;
	}

	/**
	 * Answers beltoft_services_v2_overview_blocks: the server rows of the overview, without their live values.
	 *
	 * @param mixed $blocks Blocks so far.
	 * @param mixed $data   OverviewData::data().
	 * @param mixed $limit  Rows per block.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_blocks( $blocks, $data = array(), $limit = 0 ): array {
		$blocks = is_array( $blocks ) ? $blocks : array();
		$rows   = is_array( $data ) && is_array( $data['servers'] ?? null ) ? $data['servers'] : array();

		$blocks[] = array(
			'key'     => 'servers',
			'heading' => __( 'Servers', 'beltoft-services' ),
			'empty'   => __( 'You have no servers yet.', 'beltoft-services' ),
			'route'   => 'servers',
			'more'    => __( 'All servers', 'beltoft-services' ),
			'rows'    => self::static_rows( (int) $limit > 0 ? array_slice( $rows, 0, (int) $limit ) : $rows ),
			'count'   => count( $rows ),
		);

		return $blocks;
	}

	/**
	 * Answers beltoft_services_v2_overview_live: the live values of the server rows shown, under the block's key.
	 *
	 * @param mixed $live   Live values so far, by block key.
	 * @param mixed $blocks The blocks of the overview.
	 * @return array<string, mixed>
	 */
	public static function overview_live( $live, $blocks = array() ): array {
		$live = is_array( $live ) ? $live : array();

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( is_array( $block ) && 'servers' === ( $block['key'] ?? '' ) ) {
				$live['servers'] = self::rows_live( (array) ( $block['rows'] ?? array() ) );
			}
		}

		return $live;
	}

	/**
	 * The live values of server rows, by resource id.
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows_live( array $rows ): array {
		$live = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );

			// The ids come from the cached list: a service that has changed hands since is left out.
			if ( $resource && ! Resource::gone( $resource ) && $resource->visible_to( get_current_user_id() ) ) {
				$live[ (int) $row['id'] ] = Servers::live( $resource );
			}
		}

		return $live;
	}

	/**
	 * One server: the facts of its Overview tab, the tab list of the classic page and one pane per tab that has a v2 view.
	 *
	 * @param Resource $r Server.
	 * @return array<string, mixed>
	 */
	private function build_server( Resource $r ): array {
		$license = $r->license();
		$view    = LicenseView::license( $license );
		$plan    = (array) $r->get( 'plan' );
		$ip      = (string) $r->get( 'ip' );
		$forms   = $r->accepts_actions();
		$tabs    = array( 'overview' => __( 'Overview', 'beltoft-services' ) );

		if ( is_array( Panels::snapshots( $r, $forms ) ) ) {
			$tabs['snapshots'] = __( 'Snapshots', 'beltoft-services' );
		}

		if ( $forms && is_array( Backups::panel( $r ) ) ) {
			$tabs['backups'] = __( 'Backups', 'beltoft-services' );
		}

		$disks = DiskPanels::server( $r );

		if ( $disks['items'] || $disks['add'] ) {
			$tabs['disks'] = __( 'Disks', 'beltoft-services' );
		}

		if ( $forms ) {
			$tabs['access']    = __( 'Access', 'beltoft-services' );
			$tabs['reinstall'] = __( 'Reinstall', 'beltoft-services' );
		}

		/** This filter is documented in templates/account/vm.php. */
		$tabs = (array) apply_filters( 'beltoft_services_server_tabs', $tabs, $r->id() );

		/**
		 * The panes of the server's tabs in the v2 dashboard, by tab slug: plain arrays, nothing live and no secret. A tab without a pane is
		 * shown as a link to the classic page.
		 *
		 * @param array<string, array<string, mixed>> $panes Panes so far.
		 * @param Resource                            $r     The server.
		 */
		$panes = (array) apply_filters( 'beltoft_services_v2_server_panes', array(), $r );
		$out   = array();

		// A pane may bring its own tab: one the classic list leaves out for a reason that is live (a console while the server is stopped).
		foreach ( $panes as $slug => $pane ) {
			if ( ! is_array( $pane ) || empty( $pane['tab']['title'] ) || isset( $tabs[ $slug ] ) ) {
				continue;
			}

			$after = (string) ( $pane['tab']['after'] ?? '' );
			$next  = array();

			foreach ( $tabs as $key => $title ) {
				$next[ $key ] = $title;

				if ( $key === $after ) {
					$next[ $slug ] = (string) $pane['tab']['title'];
				}
			}

			$tabs = $next + array( $slug => (string) $pane['tab']['title'] );
		}

		foreach ( $tabs as $slug => $title ) {
			$slug  = (string) $slug;
			$out[] = array(
				'slug'    => $slug,
				'title'   => (string) $title,
				'classic' => ServerLinks::url( $license, 'overview' === $slug ? '' : $slug ),
				'pane'    => isset( $panes[ $slug ] ) && is_array( $panes[ $slug ] ),
			);
		}

		$net = max( 0, (float) ( $plan['net_mbit'] ?? 0 ) );

		return array(
			'id'        => $r->id(),
			'name'      => (string) ( $view['product'] ?? '' ),
			'classic'   => ServerLinks::url( $license ),
			'renews'    => ServerLinks::renewal( $license ),
			'ip'        => false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? $ip : '',
			'ip6'       => Panels::ip6( $r ),
			'ssh_user'  => Provision::LOGIN_USER,
			'plan'      => ServerPicker::plan_line( (int) ( $plan['cores'] ?? 0 ), (int) ( $plan['memory_mb'] ?? 0 ), Panels::disk_gb( $r ) ),
			'plan_name' => (string) ( \BeltoftLicenses\Account\View::product_name( $license ) ),
			'network'   => $net > 0 ? Panels::speed_label( $net ) : '',
			'system'    => Servers::os_label( $r ),
			'tabs'      => $out,
			'panes'     => array_intersect_key( $panes, $tabs ),
			'labels'    => array(
				'ip'      => __( 'IP address', 'beltoft-services' ),
				'ip6'     => __( 'IPv6 address', 'beltoft-services' ),
				'login'   => __( 'Log in', 'beltoft-services' ),
				'plan'    => __( 'Plan', 'beltoft-services' ),
				'network' => __( 'Network', 'beltoft-services' ),
				'system'  => __( 'System', 'beltoft-services' ),
				'copy'    => __( 'Copy', 'beltoft-services' ),
				'copied'  => __( 'Copied', 'beltoft-services' ),
			),
			't'         => V2Words::strings(),
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'server_new' === $name ) {
			return array();
		}

		if ( 'servers' === $name ) {
			$rows = array();

			foreach ( (array) ( $static['rows'] ?? array() ) as $row ) {
				$rows[] = $row;
			}

			return array( 'rows' => self::rows_live( $rows ) );
		}

		$resource = $this->owned_server( $user_id, $arg );

		if ( ! $resource ) {
			return array();
		}

		$state   = (string) $resource->get( 'state' );
		$group   = \BeltoftServices\Account\Panel::group( $state, $resource );
		$status  = Operations::cached_status( $resource->id() );
		$power   = null === $status ? '' : (string) $status['power'];
		$build   = \BeltoftServices\Progress::build( $resource );
		$busy    = (bool) $build['active'];
		$steps   = array();

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		$offered = $resource->accepts_actions() && 'ready' === $state ? Actions::offered( $resource ) : array();
		$delete  = \BeltoftServices\Usage\CustomerDelete::kind( $resource );

		/**
		 * The live part of one server in the v2 dashboard: what a feature must say on every read (never cached).
		 *
		 * @param array<string, mixed> $live     Live part so far.
		 * @param Resource             $resource The server.
		 */
		return \BeltoftServices\Account\V2\ViewOnly::of( $resource, $user_id ) + (array) apply_filters( 'beltoft_services_v2_server_live', array(
			'server' => Servers::live( $resource ),
			'cost'   => \BeltoftServices\Account\V2\Text::plain_text( (string) \BeltoftServices\Usage\Estimate::cost_line( $resource->id() ) ),
			'head'   => array(
				'group'      => $group,
				'badge'      => \BeltoftServices\Account\Panel::label( $state, $resource ),
				'message'    => \BeltoftServices\Account\Panel::message( $state, $resource ),
				'power'      => $power,
				'busy'       => $busy,
				// The progress block of the classic page (Progress::render): what is being done, its steps and the note under them.
				'progress'   => $busy || 'idle' !== (string) ( $build['phase'] ?? 'idle' ) ? array(
					'phase' => (string) ( $build['phase'] ?? '' ),
					'text'  => (string) ( $build['text'] ?? '' ),
					'steps' => $steps,
					'note'  => (string) ( $build['note'] ?? '' ),
					'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
					'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
					'leave' => (string) ( $build['leave'] ?? '' ),
				) : null,
				'billing'    => 'server' === $delete && 'stopped' === $power && ! $busy ? \BeltoftServices\Usage\CustomerDelete::billing_note( 'server' ) : '',
				// What the customer may do now: the three power buttons, as the classic head draws them.
				'actions'    => array_keys( array_intersect_key( $offered, array_flip( array( 'start', 'reboot', 'shutdown' ) ) ) ),
				'can_reveal' => Access::revealable( $resource ),
				'can_reset'  => array_key_exists( 'reset_password', $offered ),
			),
		), $resource );
	}
}

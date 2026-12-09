<?php
/**
 * The Domains area in the v2 dashboard: the list and one domain with every tab of the classic page.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Domains;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\Panel;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Progress;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses: ServiceArea::sort() and Domains::rows() for the list, DomainPage::build() for a
 * domain (the array the classic template prints, through V2Panes), ServiceArea::state() for the state word. build() holds what only a write
 * changes; live() holds the state, the renewal stage (it follows the clock), the auto-renew switch of the subscription, the progress and the
 * nonces of the two form posts (restore, danger zone), read on every request from what the site already stores (no registrar call, no DNS call).
 */
final class V2Views implements View {
	/** Seconds a paused zone's records are kept between two live reads. */
	private const PAUSED_KEPT = 10;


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
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 60 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 30 );
		add_filter( 'beltoft_services_v2_long_cached', array( __CLASS__, 'long_cached' ), 30 );
		add_filter( 'beltoft_services_v2_service_routes', array( __CLASS__, 'service_routes' ), 30 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
	}

	/**
	 * Answers beltoft_services_v2_service_routes: the classic address part of the domains' tab and the dashboard's route for it.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<string, string>
	 */
	public static function service_routes( $routes ): array {
		return ( is_array( $routes ) ? $routes : array() ) + array( self::area()->slug() => 'domains' );
	}

	/**
	 * The scripts of the area: the decisions, then the list and the page. They use what the server page shares (its actions), so they come after.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/poll-logic.js', 'assets/v2/dom-logic.js', 'assets/v2/domains.js', 'assets/v2/dom-tabs.js', 'assets/v2/dom-claim.js' ) );
	}

	/**
	 * The words of the list that are not in its data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'domains'       => self::area()->label(),
			'domains_back'  => self::area()->all_label(),
			'domains_none'  => self::area()->empty_line(),
			'domain'        => __( 'Domain', 'beltoft-services' ),
			'dom_expires'   => __( 'Registered until', 'beltoft-services' ),
			'dom_renew'     => __( 'Auto-renew', 'beltoft-services' ),
			'dom_renew_on'  => __( 'On', 'beltoft-services' ),
			'dom_renew_off' => __( 'Off', 'beltoft-services' ),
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
		$routes[] = 'domains';

		return $routes;
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the domains endpoint: the classic address `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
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

		return \BeltoftServices\Account\V2\ClassicRoute::service( (string) $value, self::area()->key_name(), 'domains', static fn( array $license ): string => (string) (int) $license['id'], (int) $user, array( 'add' => 'add' ) );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || 'domains' !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'domains', 'arg' => '' );
		}

		// domains/add is the page that adds a domain for DNS hosting (the classic add page); the other addresses hold a licence number.
		if ( 'add' === $segments[1] ) {
			return array( 'name' => 'domain_add', 'arg' => '' );
		}

		// domains/<slug>/<tab> is the same view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'domain', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a domain must resolve among the customer's own services and
	 * its licence must belong to the customer (user_id).
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		if ( 'domain_add' === $name ) {
			return DnsClaimsFeature::enabled();
		}

		return 'domains' === $name || null !== $this->owned_domain( $user_id, $arg );
	}

	/**
	 * Listener of beltoft_services_v2_create: the area's order buttons as entries of the Create menu of the bar.
	 *
	 * @param mixed $entries Entries so far.
	 * @return array<int, mixed>
	 */
	public static function create( $entries ): array {
		$entries = is_array( $entries ) ? $entries : array();

		foreach ( self::buttons( self::area() ) as $i => $button ) {
			$entries[] = array( 'label' => (string) $button['label'], 'url' => (string) $button['url'], 'route' => (string) $button['route'], 'order' => 55 - $i );
		}

		return $entries;
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => self::area()->label(), 'route' => 'domains', 'order' => 50, 'icon' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18' ) );
	}

	/**
	 * The classic area.
	 */
	private static function area(): ServiceArea {
		return ServiceArea::get( Domains::class );
	}

	/**
	 * The customer's domain (or DNS hosting) for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Licence number from the route (a slug is accepted too, when it has no dots).
	 */
	private function owned_domain( int $user_id, string $slug ): ?Resource {
		$area       = self::area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || ! in_array( (string) $resource->get( 'driver' ), array( 'domain', 'dns' ), true ) ) {
			return null;
		}

		$license = $resource->license();

		// The classic list hides a service folded into a registration and an ended licence whose service is deleted.
		return is_array( $license ) && $area->is_member( $license ) && 0 === $resource->folded_into() && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'domains' === $name ) {
			return $this->build_list( $user_id );
		}

		if ( 'domain_add' === $name ) {
			return array(
				'back'     => self::area()->all_label(),
				'claims'   => esc_url_raw( rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/domains/dns-claims' ) ),
				'interval' => 3000,
				'attempts' => 40,
				'max_zone' => 100 * 1024,
				't'        => V2Words::words() + V2Words::claim(),
			);
		}

		$resource = $this->owned_domain( $user_id, $arg );

		return $resource ? $this->build_domain( $resource ) : null;
	}

	/**
	 * The list: the rows of the classic area (open DNS claims first), without their state.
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

		return array(
			'rows'    => self::static_rows( $area->rows( $sorted['members'], $sorted['resources'] ) ),
			'buttons' => self::buttons( $area ),
		);
	}

	/**
	 * The header buttons of the classic list. The one that opens the add page for DNS hosting carries the dashboard's own route; the one that
	 * opens the domain search (the shop: the cart is the payment flow) stays the shop's address.
	 *
	 * @param ServiceArea $area The area.
	 * @return array<int, array<string, string>>
	 */
	private static function buttons( ServiceArea $area ): array {
		$add = method_exists( $area, 'url_add' ) ? $area->url_add() : '';

		return array_map(
			static fn( array $b ): array => $b + array( 'route' => '' !== $add && $add === (string) $b['url'] ? 'domains/add' : '' ),
			$area->buttons()
		);
	}

	/**
	 * The static part of rows: what only a write changes, with the route of the domain's v2 page. A claim row has no page of its own (the
	 * classic add page holds the claim) and carries its fixed state.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of Domains::rows().
	 * @return array<int, array<string, mixed>>
	 */
	private static function static_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$claim    = 0 === strpos( (string) $row['id'], 'claim-' );
			$resource = $claim ? null : Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : array();
			$expires  = $resource ? (string) $resource->get( 'expires_at' ) : '';
			$time     = '' !== $expires ? strtotime( $expires . ' UTC' ) : false;
			$out[]    = array(
				'id'      => (string) $row['id'],
				// The licence number, not the slug: a domain's slug has dots, which an address of the dashboard cannot hold.
				'route'   => $license ? 'domains/' . (int) $license['id'] : ( $claim ? 'domains/add' : '' ),
				'url'     => (string) $row['url'],
				'name'    => (string) $row['name'],
				'details' => (string) $row['sub'],
				'expires' => $resource && 'dns' !== $resource->get( 'driver' ) && $time ? wp_date( (string) get_option( 'date_format' ), $time ) : '',
				'claim'   => $claim ? array( 'state' => (string) $row['state'], 'tone' => (string) $row['tone'] ) : null,
			);
		}

		return $out;
	}

	/**
	 * The live values of rows, by id: the state word and its tone, the renewal line and the auto-renew switch, as the classic row prints them.
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<string, array<string, string>>
	 */
	private static function rows_live( array $rows ): array {
		$live = array();

		foreach ( $rows as $row ) {
			if ( ! empty( $row['claim'] ) ) {
				continue;
			}

			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );

			if ( ! $resource || Resource::gone( $resource ) || ! $resource->visible_to( get_current_user_id() ) ) {
				continue;
			}

			list( $state, $tone ) = ServiceArea::state( $resource );
			$offer                = DomainDanger::offer( $resource, get_current_user_id() );
			$live[ (string) $row['id'] ] = array(
				'state'   => $state,
				'tone'    => $tone,
				'renews'  => DomainRows::renewal( $resource ),
				// An expired domain says "Expired <date>" in the column, not the date it was registered until.
				'expired' => Stage::EXPIRED === Stage::of( $resource )['stage'],
				'renew'   => null !== $offer && 'renew' === $offer['kind'] ? ( $offer['manual'] ? 'off' : 'on' ) : '',
			);
		}

		return $live;
	}

	/**
	 * Answers beltoft_services_v2_overview_blocks: the domain rows of the overview, without their state. The block takes the place of the
	 * classic section of the domains.
	 *
	 * @param mixed $blocks Blocks so far.
	 * @param mixed $data   OverviewData::data().
	 * @param mixed $limit  Rows per block.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_blocks( $blocks, $data = array(), $limit = 0 ): array {
		$blocks = is_array( $blocks ) ? $blocks : array();
		$area   = ServiceArea::find( 'domains' );

		if ( ! $area ) {
			return $blocks;
		}

		$rows = array();

		foreach ( is_array( $data ) && is_array( $data['domains'] ?? null ) ? $data['domains'] : array() as $row ) {
			$rows[] = array(
				'id'    => (string) ( $row['id'] ?? '' ),
				'url'   => (string) ( $row['url'] ?? '' ),
				'name'  => (string) ( $row['name'] ?? '' ),
				'sub'   => (string) ( $row['sub'] ?? '' ),
				'state' => (string) ( $row['state'] ?? '' ),
				'tone'  => (string) ( $row['tone'] ?? '' ),
			);
		}

		$count    = count( $rows );
		$rows     = (int) $limit > 0 ? array_slice( $rows, 0, (int) $limit ) : $rows;
		$blocks[] = array(
			'key'      => 'domains',
			'replaces' => 'domains',
			'heading'  => $area->label(),
			'empty'    => $area->empty_line(),
			'route'    => 'domains',
			'more'     => $area->all_label(),
			'rows'     => self::static_rows( $rows ),
			'count'    => $count,
		);

		return $blocks;
	}

	/**
	 * Answers beltoft_services_v2_overview_live: the state of the domain rows shown, under the block's key.
	 *
	 * @param mixed $live   Live values so far, by block key.
	 * @param mixed $blocks The blocks of the overview.
	 * @return array<string, mixed>
	 */
	public static function overview_live( $live, $blocks = array() ): array {
		$live = is_array( $live ) ? $live : array();

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( is_array( $block ) && 'domains' === ( $block['key'] ?? '' ) ) {
				$live['domains'] = self::rows_live( (array) ( $block['rows'] ?? array() ) );
			}
		}

		return $live;
	}

	/**
	 * One domain: the tab list of the classic page and one pane per tab.
	 *
	 * @param Resource $r Domain.
	 * @return array<string, mixed>
	 */
	private function build_domain( Resource $r ): array {
		$area    = self::area();
		$license = $r->license();
		// The tab is not the records tab, so the page does not read the zone: the records are read by the browser from the records route.
		$d     = DomainPage::build( $r, array( 'license' => $license, 'tab' => 'overview' ) );
		$panes = V2Panes::panes( $r, $d );
		$tabs  = array();

		foreach ( (array) $d['tabs'] as $slug => $title ) {
			$tabs[] = array(
				'slug'    => (string) $slug,
				'title'   => (string) $title,
				'classic' => $area->url( $license, 'overview' === $slug ? '' : (string) $slug ),
				'pane'    => isset( $panes[ $slug ] ),
			);
		}

		return array(
			'id'       => $r->id(),
			'name'     => HostName::display( (string) $d['domain'] ),
			'kind'     => (string) $d['kind'],
			'classic'  => $area->url( $license ),
			'dns_only' => (bool) $d['dns_only'],
			'tabs'     => $tabs,
			'panes'    => array_intersect_key( $panes, array_flip( array_column( $tabs, 'slug' ) ) ),
			't'        => V2Words::words(),
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'domains' === $name ) {
			return array( 'rows' => self::rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		if ( 'domain_add' === $name ) {
			return array();
		}

		$r = $this->owned_domain( $user_id, $arg );

		if ( ! $r ) {
			return array();
		}

		$state = (string) $r->get( 'state' );
		$build = Progress::build( $r );
		$busy  = (bool) $build['active'];
		$steps = array();

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		list( $badge, $tone ) = ServiceArea::state( $r );

		return \BeltoftServices\Account\V2\ViewOnly::of( $r, $user_id ) + array(
			'head'    => array(
				'group'    => Panel::group( $state, $r ),
				'badge'    => $badge,
				'tone'     => $tone,
				'message'  => $busy ? '' : Panel::message( $state, $r ),
				'busy'     => $busy,
				'progress' => $busy || 'idle' !== (string) ( $build['phase'] ?? 'idle' ) ? array(
					'phase' => (string) ( $build['phase'] ?? '' ),
					'text'  => (string) ( $build['text'] ?? '' ),
					'steps' => $steps,
					'note'  => (string) ( $build['note'] ?? '' ),
					'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
					'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
					'leave' => (string) ( $build['leave'] ?? '' ),
				) : null,
			),
			// What the customer may do now (the classic page's own test: the service is ready, no job runs, no desire is pending).
			'can'     => $r->accepts_actions(),
			'renewal' => $this->renewal( $r ),
			'danger'  => $this->danger( $r, $user_id ),
			// The cart route of the transfer form checks this nonce (the shop's store nonce), as the classic form's does.
			'store_nonce' => wp_create_nonce( 'wc_store_api' ),
			// A paused zone shows its records without a way to change them: the zone is read from the DNS server, at most once in ten seconds.
			'paused'  => $this->paused_rows( $r ),
		);
	}

	/**
	 * The records of a zone whose DNS hosting is paused, read with the page timeout (the records route refuses while it is paused).
	 *
	 * @param Resource $r Domain.
	 * @return array<string, mixed>|null
	 */
	private function paused_rows( Resource $r ): ?array {
		if ( 'dns' !== $r->get( 'driver' ) || ! $r->get( 'records_off' ) ) {
			return null;
		}

		$domain = (string) $r->get( 'domain' );
		$key    = 'bs_v2_paused_' . md5( $domain );
		$kept   = get_transient( $key );

		// The live part is read every few seconds: the zone is read once in ten (a paused zone does not change, and the answer, a failure too, is kept).
		if ( is_array( $kept ) ) {
			return $kept;
		}

		$client = Clients::dns();

		if ( $client instanceof LiveDns ) {
			$client = $client->with_timeout( Panels::PAGE_TIMEOUT );
		}

		$zone = $client->zone( $domain );
		$out  = is_array( $zone ) ? array( 'rows' => Records::to_rows( $domain, (array) ( $zone['rrsets'] ?? array() ) ) ) : array( 'unavailable' => true );

		set_transient( $key, $out, self::PAUSED_KEPT );

		return $out;
	}

	/**
	 * The renewal and restore block of the Overview, as UnpaidView prints it, with what its Restore button posts.
	 *
	 * @param Resource $r Domain.
	 * @return array<string, mixed>|null
	 */
	private function renewal( Resource $r ): ?array {
		if ( 'domain' !== $r->get( 'driver' ) || ( ! Notices::enabled() && ! Restore::enabled() ) ) {
			return null;
		}

		$view = UnpaidView::lines( $r );

		if ( ! $view['lines'] ) {
			return null;
		}

		$license = $r->license();

		return array(
			'lines'       => array_map( array( Text::class, 'plain_text' ), $view['lines'] ),
			'pay_url'     => (string) $view['pay_url'],
			'restore_url' => (string) $view['restore_url'],
			'contact'     => (bool) $view['contact'],
			// The classic page posts a form to its own address (a field, the licence, a nonce): the page does the same from here.
			'restore'     => $view['restore_form'] ? array(
				'url'     => self::area()->url( $license ),
				'field'   => Restore::FIELD,
				'license' => (int) $license['id'],
				'nonce'   => wp_create_nonce( Restore::nonce_action( (int) $license['id'] ) ),
			) : null,
		);
	}

	/**
	 * The Danger zone: auto-renew (a subscription's switch) or stopping DNS hosting, with what the classic form posts.
	 *
	 * @param Resource $r       Domain.
	 * @param int      $user_id Customer.
	 * @return array<string, mixed>|null
	 */
	private function danger( Resource $r, int $user_id ): ?array {
		$offer = DomainDanger::offer( $r, $user_id );

		if ( null === $offer ) {
			return null;
		}

		$license = $r->license();

		return array(
			'kind'       => (string) $offer['kind'],
			'manual'     => ! empty( $offer['manual'] ),
			'can_enable' => ! empty( $offer['can_enable'] ),
			'next'       => (string) ( $offer['next'] ?? '' ),
			// An expired domain does not renew: the block points to the restore instead of the renewal sentences.
			'expired'    => Stage::EXPIRED === Stage::of( $r )['stage'],
			'url'        => self::area()->url( $license, 'danger' ),
			'field'      => DomainDanger::FIELD,
			'license'    => (int) $license['id'],
			'nonce'      => wp_create_nonce( DomainDanger::nonce_action( (int) $license['id'] ) ),
		);
	}
}

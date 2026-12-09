<?php
/**
 * The Email area in the v2 dashboard: the list of email domains and one domain with every tab of the classic page.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Account\V2\View;
use BeltoftServices\Domains\HostName;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses: Email::row() for the list, MailView::data() for the domain (through
 * V2Panes), ServiceArea::state() for the state word. build() holds what only a write changes and asks the mail server for nothing;
 * live() holds the state, the mailboxes and aliases (read from the mail server), the counts and the Check now gap, on every request.
 */
final class V2Views implements View {

	/** The first part of every address of the area. */
	public const SEGMENT = 'email';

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
		add_filter( 'beltoft_services_v2_overview_blocks', array( __CLASS__, 'overview_blocks' ), 25, 3 );
		add_filter( 'beltoft_services_v2_overview_live', array( __CLASS__, 'overview_live' ), 25, 2 );
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 55 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 25 );
		add_filter( 'beltoft_services_v2_service_routes', array( __CLASS__, 'service_routes' ), 25 );
		add_filter( 'beltoft_services_v2_classic_route', array( __CLASS__, 'classic_route' ), 10, 4 );
	}

	/**
	 * Answers beltoft_services_v2_service_routes: the classic address part of the email tab and the dashboard's route for it.
	 *
	 * @param mixed $routes Routes so far.
	 * @return array<string, string>
	 */
	public static function service_routes( $routes ): array {
		return ( is_array( $routes ) ? $routes : array() ) + array( self::area()->slug() => self::SEGMENT );
	}

	/**
	 * The scripts of the area: the decisions, then the list and the domain page, then the other tabs. They use what the server page
	 * shares (its actions), so they come after those scripts.
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		return array_merge( is_array( $files ) ? $files : array(), array( 'assets/v2/poll-logic.js', 'assets/v2/mail-logic.js', 'assets/v2/email.js', 'assets/v2/mail-tabs.js' ) );
	}

	/**
	 * The words of the list that are not in its data.
	 *
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'email'           => __( 'Email', 'beltoft-services' ),
			'email_back'      => __( 'All email domains', 'beltoft-services' ),
			'email_none'      => __( 'You have no email domains yet.', 'beltoft-services' ),
			'email_domain'    => __( 'Domain', 'beltoft-services' ),
			'email_mailboxes' => __( 'Mailboxes', 'beltoft-services' ),
		);
	}

	/**
	 * The segment of a domain's address: its slug as one plain segment, or the licence number when two of the customer's domains would
	 * have the same one.
	 *
	 * @param array<string, mixed> $license License row.
	 */
	public static function segment_of( array $license ): string {
		$resource = Resource::for_license( (int) ( $license['id'] ?? 0 ) );
		$plain    = $resource ? Slugs::plain( $resource ) : '';

		return '' !== $plain && Slugs::resolve_plain( $plain, 'email' ) === (int) $license['id'] ? $plain : (string) (int) ( $license['id'] ?? 0 );
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the email endpoint: the classic address `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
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

		return \BeltoftServices\Account\V2\ClassicRoute::service( (string) $value, self::area()->key_name(), self::SEGMENT, array( __CLASS__, 'segment_of' ), (int) $user, array() );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || self::SEGMENT !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => 'email_domains', 'arg' => '' );
		}

		// email/<slug>/<tab> is the same view: all tabs are in one answer, so a tab switch is made in the browser.
		return array( 'name' => 'email_domain', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a domain must resolve among the customer's own services
	 * and its licence must belong to the customer (user_id).
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		return 'email_domains' === $name || null !== $this->owned_domain( $user_id, $arg );
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => self::area()->label(), 'route' => self::SEGMENT, 'order' => 60, 'icon' => 'M3 6h18v12H3zM3 6l9 7 9-7' ) );
	}

	/**
	 * The classic area.
	 */
	private static function area(): ServiceArea {
		return ServiceArea::get( Email::class );
	}

	/**
	 * The customer's email domain for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	private function owned_domain( int $user_id, string $slug ): ?Resource {
		$area       = self::area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve_plain( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || MailDriver::ID !== $resource->get( 'driver' ) ) {
			return null;
		}

		$license = $resource->license();

		return is_array( $license ) && $area->is_member( $license ) && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( 'email_domains' === $name ) {
			return $this->build_list( $user_id );
		}

		$resource = $this->owned_domain( $user_id, $arg );

		return $resource ? $this->build_domain( $resource ) : null;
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

		return array(
			'rows'    => self::static_rows( $area->rows( $sorted['members'], $sorted['resources'] ) ),
			'buttons' => $area->buttons(),
		);
	}

	/**
	 * The static part of rows: what only a write changes, with the route of the domain's v2 page.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of Email::row().
	 * @return array<int, array<string, mixed>>
	 */
	private static function static_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : array();
			$out[]    = array(
				'id'    => (int) $row['id'],
				'route' => $license ? self::SEGMENT . '/' . self::segment_of( $license ) : '',
				'url'   => (string) $row['url'],
				'name'  => (string) $row['name'],
			);
		}

		return $out;
	}

	/**
	 * The live values of rows, by resource id: the state word and its tone, and the mailboxes used of the plan, as the classic row prints
	 * them (remembered counts, no call to the mail server).
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<int, array<string, string>>
	 */
	private static function rows_live( array $rows ): array {
		$live = array();
		$area = self::area();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );

			// The ids come from the cached list: a service that has changed hands since is left out.
			if ( $resource && ! Resource::gone( $resource ) && $resource->visible_to( get_current_user_id() ) ) {
				$view                     = LicenseView::license( $resource->license() );
				$full                     = $area->row( $view, $resource );
				$live[ (int) $row['id'] ] = array( 'state' => (string) $full['state'], 'tone' => (string) $full['tone'], 'details' => (string) $full['details'] );
			}
		}

		return $live;
	}

	/**
	 * Answers beltoft_services_v2_overview_blocks: the email rows of the overview, without their state. The block takes the place of the
	 * classic section of the same key (mail).
	 *
	 * @param mixed $blocks Blocks so far.
	 * @param mixed $data   OverviewData::data().
	 * @param mixed $limit  Rows per block.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_blocks( $blocks, $data = array(), $limit = 0 ): array {
		$blocks = is_array( $blocks ) ? $blocks : array();
		$area   = ServiceArea::find( 'email' );
		$rows   = array();

		foreach ( is_array( $data ) && is_array( $data['mail'] ?? null ) ? $data['mail'] : array() as $row ) {
			$rows[] = array(
				'id'   => (int) ( $row['service'] ?? 0 ),
				'url'  => (string) ( $row['url'] ?? '' ),
				'name' => (string) ( $row['name'] ?? '' ),
			);
		}

		if ( ! $area ) {
			return $blocks;
		}

		$count    = count( $rows );
		$rows     = (int) $limit > 0 ? array_slice( $rows, 0, (int) $limit ) : $rows;
		$blocks[] = array(
			'key'      => 'mail',
			'replaces' => 'mail',
			'heading'  => $area->label(),
			'empty'    => $area->empty_line(),
			'route'    => self::SEGMENT,
			'more'     => $area->all_label(),
			'rows'     => self::static_rows( $rows ),
			'count'    => $count,
		);

		return $blocks;
	}

	/**
	 * Answers beltoft_services_v2_overview_live: the state of the email rows shown, under the block's key.
	 *
	 * @param mixed $live   Live values so far, by block key.
	 * @param mixed $blocks The blocks of the overview.
	 * @return array<string, mixed>
	 */
	public static function overview_live( $live, $blocks = array() ): array {
		$live = is_array( $live ) ? $live : array();

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( is_array( $block ) && 'mail' === ( $block['key'] ?? '' ) ) {
				$live['mail'] = self::rows_live( (array) ( $block['rows'] ?? array() ) );
			}
		}

		return $live;
	}

	/**
	 * One email domain: the tab list of the classic page and one pane per tab.
	 *
	 * @param Resource $r Email domain.
	 * @return array<string, mixed>
	 */
	private function build_domain( Resource $r ): array {
		$area    = self::area();
		$license = $r->license();
		$view    = MailView::data( $r, array(), false );
		$panes   = V2Panes::panes( $r, $view );
		$tabs    = array();

		foreach ( $area->nav() as $slug => $title ) {
			$tabs[] = array(
				'slug'    => (string) $slug,
				'title'   => (string) $title,
				'classic' => $area->url( $license, 'overview' === $slug ? '' : (string) $slug ),
				'pane'    => isset( $panes[ $slug ] ),
			);
		}

		return array(
			'id'      => $r->id(),
			'name'    => $area->title_of( $r, LicenseView::license( $license ) ),
			'label'   => $area->label_of( $r ),
			'classic' => $area->url( $license ),
			'domain'  => HostName::display( (string) $view['domain'] ),
			'tabs'    => $tabs,
			'panes'   => array_intersect_key( $panes, array_flip( array_column( $tabs, 'slug' ) ) ),
			't'       => Text::common() + V2Words::words(),
		);
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( 'email_domains' === $name ) {
			return array( 'rows' => self::rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		$resource = $this->owned_domain( $user_id, $arg );

		if ( ! $resource ) {
			return array();
		}

		return V2Panes::live( $resource, MailView::data( $resource, array( 'mailboxes', 'aliases' ) ) ) + \BeltoftServices\Account\V2\ViewOnly::of( $resource, $user_id );
	}
}

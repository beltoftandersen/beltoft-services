<?php
/**
 * The shape the list-and-page areas of the v2 dashboard share: a list of the customer's services of one area and one page per service.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftLicenses\Account\Endpoint;
use BeltoftLicenses\Account\View as LicenseView;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\Slugs;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * A feature extends this, names its classic area, its address segment and what its page holds, and calls hook() from its register(). The
 * routes are `<segment>` (the list) and `<segment>/<slug>[/<more>]` (one service; a further part is read by the browser only). The owner
 * check, the list rows (the classic area's own row()), the menu entry and the optional overview block are done here once; build() of a page
 * holds what only a write changes, live() what is read on every request. The core names no feature: the feature passes everything in.
 */
abstract class AreaView implements View {

	/**
	 * The classic area.
	 */
	abstract protected function area(): ServiceArea;

	/**
	 * The first part of every address of the area, and the base of the two data names (<segment>_list, <segment>_page).
	 */
	abstract protected function segment(): string;

	/**
	 * Place in the menu.
	 */
	abstract protected function order(): int;

	/**
	 * Does the resource belong to this area's driver?
	 *
	 * @param Resource $r Resource.
	 */
	abstract protected function owns( Resource $r ): bool;

	/**
	 * What only a write changes on a service's page (the shared head of name, label and words is added here).
	 *
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	abstract protected function page( Resource $r ): array;

	/**
	 * What is read on every request on a service's page.
	 *
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	abstract protected function page_live( Resource $r ): array;

	/**
	 * The words of the page (data.t), apart from the shared ones.
	 *
	 * @return array<string, string>
	 */
	abstract protected function words(): array;

	/**
	 * The words of the list (they are in the page's own words table, not in the data).
	 *
	 * @return array<string, string>
	 */
	abstract protected function list_words(): array;

	/**
	 * The scripts of the area, in load order.
	 *
	 * @return array<int, string>
	 */
	abstract protected function scripts(): array;

	/**
	 * The key of the classic overview's section this area replaces, '' when the overview has none for it.
	 */
	protected function overview_key(): string {
		return '';
	}

	/**
	 * The priority the area's scripts and words are added at (after the scripts they read from).
	 */
	protected function priority(): int {
		return 60;
	}

	/**
	 * The live values of one list row: what the classic row says now. A feature adds to it (usage, the Open button).
	 *
	 * @param array<string, mixed> $full The classic row (ServiceArea::row()).
	 * @param Resource             $r    Resource.
	 * @return array<string, mixed>
	 */
	protected function row_live( array $full, Resource $r ): array {
		unset( $r );

		return array( 'state' => (string) $full['state'], 'tone' => (string) $full['tone'], 'details' => (string) $full['details'], 'extra' => (string) $full['extra'] );
	}

	/**
	 * Hooks of the view, the scripts, the words and the overview block.
	 */
	public function hook(): void {
		$self = $this;
		add_filter(
			'beltoft_services_v2_views',
			static function ( $views ) use ( $self ) {
				$views   = is_array( $views ) ? $views : array();
				$views[] = $self;

				return $views;
			},
			10
		);
		add_filter(
			'beltoft_services_v2_scripts',
			static fn( $files ) => array_merge( is_array( $files ) ? $files : array(), $self->scripts() ),
			$this->priority()
		);
		add_filter(
			'beltoft_services_v2_strings',
			static fn( $words ) => ( is_array( $words ) ? $words : array() ) + $self->list_words(),
			$this->priority()
		);

		add_filter(
			'beltoft_services_v2_service_routes',
			static fn( $routes ) => ( is_array( $routes ) ? $routes : array() ) + array( $self->area()->slug() => $self->segment() ),
			$this->priority()
		);

		add_filter( 'beltoft_services_v2_classic_route', array( $this, 'classic_route' ), 10, 4 );

		if ( '' !== $this->overview_key() ) {
			add_filter( 'beltoft_services_v2_overview_blocks', array( $this, 'overview_blocks' ), 25, 3 );
			add_filter( 'beltoft_services_v2_overview_live', array( $this, 'overview_live' ), 25, 2 );
		}
	}

	/**
	 * The segment of a service's address: its slug as one plain segment, or the licence number when two of the customer's services would
	 * have the same one.
	 *
	 * @param array<string, mixed> $license License row.
	 */
	public function segment_of( array $license ): string {
		$resource = Resource::for_license( (int) ( $license['id'] ?? 0 ) );
		$plain    = $resource ? Slugs::plain( $resource ) : '';

		return '' !== $plain && Slugs::resolve_plain( $plain, $this->area()->key_name() ) === (int) $license['id'] ? $plain : (string) (int) ( $license['id'] ?? 0 );
	}

	/**
	 * Answers beltoft_services_v2_classic_route for the area's own endpoint: `<endpoint>/<slug>[/<tab>]` is the page of the same service here.
	 *
	 * @param mixed $route Route so far.
	 * @param mixed $key   Endpoint key.
	 * @param mixed $value Value after the endpoint.
	 * @param mixed $user  Customer.
	 */
	public function classic_route( $route, $key = '', $value = '', $user = 0 ): string {
		if ( '' !== (string) $route || $this->area()->slug() !== (string) $key ) {
			return (string) $route;
		}

		return ClassicRoute::service( (string) $value, $this->area()->key_name(), $this->segment(), fn( array $license ): string => $this->segment_of( $license ), (int) $user );
	}

	/** @inheritDoc */
	public function route( array $segments ): ?array {
		if ( array() === $segments || $this->segment() !== $segments[0] ) {
			return null;
		}

		if ( 1 === count( $segments ) ) {
			return array( 'name' => $this->segment() . '_list', 'arg' => '' );
		}

		return array( 'name' => $this->segment() . '_page', 'arg' => (string) $segments[1] );
	}

	/**
	 * The owner check, before the cache is asked: a list is the customer's own; a page must resolve among the customer's own services and
	 * its licence must belong to the customer.
	 *
	 * @inheritDoc
	 */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		if ( $user_id <= 0 || $user_id !== get_current_user_id() ) {
			return false;
		}

		return $this->segment() . '_list' === $name || null !== $this->owned( $user_id, $arg );
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => $this->area()->label(), 'route' => $this->segment(), 'order' => $this->order(), 'icon' => $this->icon() ) );
	}

	/**
	 * The picture beside the menu entry: the path data of a 24 by 24 line drawing ('' for the plain one).
	 */
	protected function icon(): string {
		return '';
	}

	/**
	 * The customer's own service for a slug (or a licence number), or null.
	 *
	 * @param int    $user_id Customer.
	 * @param string $slug    Slug from the route.
	 */
	protected function owned( int $user_id, string $slug ): ?Resource {
		$area       = $this->area();
		$license_id = ctype_digit( $slug ) ? (int) $slug : Slugs::resolve_plain( $slug, $area->key_name() );

		if ( $license_id <= 0 ) {
			return null;
		}

		$resource = Resource::for_license( $license_id );

		if ( ! $resource || ! $resource->visible_to( $user_id ) || Resource::gone( $resource ) || ! $this->owns( $resource ) ) {
			return null;
		}

		$license = $resource->license();

		return is_array( $license ) && $area->is_member( $license ) && ! ServiceArea::ended_and_gone( $license, $resource ) ? $resource : null;
	}

	/** @inheritDoc */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( $this->segment() . '_list' === $name ) {
			return $this->build_list( $user_id );
		}

		$resource = $this->owned( $user_id, $arg );

		if ( ! $resource ) {
			return null;
		}

		$area    = $this->area();
		$license = $resource->license();

		return array(
			'id'      => $resource->id(),
			'name'    => $area->title_of( $resource, LicenseView::license( $license ) ),
			'label'   => $area->label_of( $resource ),
			'classic' => $area->url( $license ),
			't'       => Text::common() + $this->words(),
		) + $this->page( $resource );
	}

	/**
	 * The list: the rows of the classic area, without their state.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	private function build_list( int $user_id ): array {
		$area     = $this->area();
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
			'rows'    => $this->static_rows( $area->rows( $sorted['members'], $sorted['resources'] ) ),
			'buttons' => $area->buttons(),
		);
	}

	/**
	 * The static part of rows: what only a write changes, with the route of the service's page.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows of ServiceArea::row().
	 * @return array<int, array<string, mixed>>
	 */
	protected function static_rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) $row['id'] );
			$license  = $resource ? $resource->license() : array();
			$out[]    = array(
				'id'    => (int) $row['id'],
				'route' => $license ? $this->segment() . '/' . $this->segment_of( $license ) : '',
				'url'   => (string) $row['url'],
				'name'  => (string) $row['name'],
			);
		}

		return $out;
	}

	/**
	 * The live values of rows, by resource id.
	 *
	 * @param array<int, array<string, mixed>> $rows Static rows.
	 * @return array<int, array<string, mixed>>
	 */
	protected function rows_live( array $rows ): array {
		$live = array();
		$area = $this->area();

		foreach ( $rows as $row ) {
			$resource = Resource::find( (int) ( $row['id'] ?? 0 ) );

			// The ids come from the cached list: a service that has changed hands since is left out.
			if ( $resource && ! Resource::gone( $resource ) && $resource->visible_to( get_current_user_id() ) ) {
				$full                     = $area->row( LicenseView::license( $resource->license() ), $resource );
				$live[ (int) $row['id'] ] = $this->row_live( $full, $resource );
			}
		}

		return $live;
	}

	/**
	 * Answers beltoft_services_v2_overview_blocks: the rows of the classic overview's section, without their state. The block takes the
	 * place of that section.
	 *
	 * @param mixed $blocks Blocks so far.
	 * @param mixed $data   OverviewData::data().
	 * @param mixed $limit  Rows per block.
	 * @return array<int, array<string, mixed>>
	 */
	public function overview_blocks( $blocks, $data = array(), $limit = 0 ): array {
		$blocks = is_array( $blocks ) ? $blocks : array();
		$key    = $this->overview_key();
		$area   = $this->area();
		$rows   = array();

		foreach ( is_array( $data ) && is_array( $data[ $key ] ?? null ) ? $data[ $key ] : array() as $row ) {
			$rows[] = array(
				'id'   => (int) ( $row['service'] ?? 0 ),
				'url'  => (string) ( $row['url'] ?? '' ),
				'name' => (string) ( $row['name'] ?? '' ),
			);
		}

		$count    = count( $rows );
		$rows     = (int) $limit > 0 ? array_slice( $rows, 0, (int) $limit ) : $rows;
		$blocks[] = array(
			'key'      => $key,
			'replaces' => $key,
			'heading'  => $area->label(),
			'empty'    => $area->empty_line(),
			'route'    => $this->segment(),
			'more'     => $area->all_label(),
			'rows'     => $this->static_rows( $rows ),
			'count'    => $count,
		);

		return $blocks;
	}

	/**
	 * Answers beltoft_services_v2_overview_live: the state of the rows shown, under the block's key.
	 *
	 * @param mixed $live   Live values so far, by block key.
	 * @param mixed $blocks The blocks of the overview.
	 * @return array<string, mixed>
	 */
	public function overview_live( $live, $blocks = array() ): array {
		$live = is_array( $live ) ? $live : array();
		$key  = $this->overview_key();

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( is_array( $block ) && $key === ( $block['key'] ?? '' ) ) {
				$live[ $key ] = $this->rows_live( (array) ( $block['rows'] ?? array() ) );
			}
		}

		return $live;
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		if ( $this->segment() . '_list' === $name ) {
			return array( 'rows' => $this->rows_live( (array) ( $static['rows'] ?? array() ) ) );
		}

		$resource = $this->owned( $user_id, $arg );

		return $resource ? $this->page_live( $resource ) + ViewOnly::of( $resource, $user_id ) : array();
	}

	/**
	 * The head of a page, read on every request: the classic head's state word, tone and message, and the progress of what is going on.
	 *
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	protected function head( Resource $r ): array {
		$state = (string) $r->get( 'state' );
		$group = \BeltoftServices\Account\Panel::group( $state, $r );
		$build = \BeltoftServices\Progress::build( $r );
		list( $badge, $tone ) = ServiceArea::state( $r );

		return array(
			'group'    => $group,
			'badge'    => $badge,
			'tone'     => $tone,
			'message'  => ! empty( $build['active'] ) ? '' : Text::plain_text( \BeltoftServices\Account\Panel::message( $state, $r ) ),
			'progress' => Text::progress( $build ),
		);
	}
}

<?php
/**
 * The Overview of the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Account\Overview;
use BeltoftServices\Account\OverviewActivity;
use BeltoftServices\Account\OverviewData;
use BeltoftServices\Account\ServiceArea;

defined( 'ABSPATH' ) || exit;

/**
 * Plain values from OverviewData (the array the classic Overview prints), reshaped for the browser: no HTML, and the server rows
 * without their live values. The sections are the classic ones; a section the customer has nothing in is an empty line. What this
 * prototype leaves out: the order card, the activity list, priority support and the Pay as you go estimate (they stay in the
 * current My Account, and the page says so with a link).
 */
final class OverviewView implements View {

	/**
	 * Rows of one card of the overview.
	 */
	private const CARD_ROWS = 5;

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
			5
		);
		add_filter( 'beltoft_services_v2_scripts', array( __CLASS__, 'scripts' ), 5 );
		add_filter( 'beltoft_services_v2_strings', array( __CLASS__, 'words' ), 5 );
	}

	/**
	 * The overview's script and its words (the same for every visitor).
	 *
	 * @param mixed $files Scripts so far.
	 * @return array<int, string>
	 */
	public static function scripts( $files ): array {
		$files   = is_array( $files ) ? $files : array();
		$files[] = 'assets/v2/overview-logic.js';
		$files[] = 'assets/v2/overview.js';

		return $files;
	}

	/**
	 * @param mixed $words Words so far.
	 * @return array<string, string>
	 */
	public static function words( $words ): array {
		return ( is_array( $words ) ? $words : array() ) + array(
			'overview'     => __( 'Overview', 'beltoft-services' ),
			'billing'      => __( 'Billing', 'beltoft-services' ),
			'billing_link' => __( 'Go to Billing', 'beltoft-services' ),
			'next'         => __( 'Next payment', 'beltoft-services' ),
			'due'          => __( 'Due', 'beltoft-services' ),
			/* translators: %s: date. */
			'overdue'      => __( 'Payment overdue since %s', 'beltoft-services' ),
			'covers'       => __( 'Covers', 'beltoft-services' ),
			'more'         => __( 'Everything here is also in the current My Account.', 'beltoft-services' ),
			'welcome'      => __( 'Welcome', 'beltoft-services' ),
			// The activity log: the classic section's own words.
			'activity'        => __( 'Recent activity', 'beltoft-services' ),
			'activityMore'    => __( 'Show more', 'beltoft-services' ),
			'activityAll'     => __( 'All services', 'beltoft-services' ),
			'activityFor'     => __( 'Show activity for', 'beltoft-services' ),
			'activityFailed'  => __( 'Could not load the activity. Please try again.', 'beltoft-services' ),
			'activityEmpty'   => __( 'Nothing to show for this service yet.', 'beltoft-services' ),
			'activityNone'    => __( 'No activity yet.', 'beltoft-services' ),
			'activityTime'    => __( 'Time', 'beltoft-services' ),
			'activityWhat'    => __( 'What happened', 'beltoft-services' ),
		);
	}

	public function route( array $segments ): ?array {
		return array() === $segments ? array( 'name' => 'overview', 'arg' => '' ) : null;
	}

	/** @inheritDoc */
	public function allowed( int $user_id, string $name, string $arg ): bool {
		return $user_id > 0 && $user_id === get_current_user_id();
	}

	/** @inheritDoc */
	public function menu(): array {
		return array( array( 'label' => __( 'Overview', 'beltoft-services' ), 'route' => '', 'order' => 10, 'icon' => 'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z' ) );
	}

	/**
	 * The customer's own values. OverviewData reads the logged-in user, so the call is refused for any other id.
	 *
	 * @inheritDoc
	 */
	public function build( int $user_id, string $name, string $arg ): ?array {
		if ( $user_id !== get_current_user_id() ) {
			return null;
		}

		OverviewData::reset();
		$data = OverviewData::data();
		$out  = array(
			'attention' => array(),
			'sections'  => array(),
			'blocks'    => array(),
			'payment'   => null,
			'welcome'   => $data['welcome'],
			// The activity log is read by the page from the classic route, newest first and never cached; the lines of a service that is a
			// view of the dashboard lead there (the classic address part => the route).
			'activity'  => array(
				'url'    => esc_url_raw( rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/activity' ) ),
				'first'  => OverviewActivity::FIRST,
				'more'   => OverviewActivity::MORE,
				'routes' => BootExtras::routes(),
			),
		);

		foreach ( (array) $data['attention'] as $item ) {
			$out['attention'][] = array(
				'tone'  => (string) $item['tone'],
				'state' => (string) $item['state'],
				'name'  => (string) $item['name'],
				'sep'   => (string) ( $item['sep'] ?? '' ),
				'text'  => (string) $item['text'],
				'link'  => (string) $item['link'],
				'label' => (string) $item['label'],
				'link2' => (string) ( $item['link2'] ?? '' ),
				'label2' => (string) ( $item['label2'] ?? '' ),
			);
		}

		// The cards of the dashboard hold five rows; the link of the card leads to the whole list.
		$limit = max( 1, (int) apply_filters( 'beltoft_services_overview_limit', self::CARD_ROWS ) );

		/**
		 * The blocks of the overview that a view of the dashboard draws itself (the server rows, with their live bars). A feature adds:
		 * key (its script draws the rows under ui.part( 'overview.<key>' )), heading, empty, route and more (the link to its list), rows
		 * (static, at most $limit) and count (all of the customer's, for "nothing yet"). A block with replaces (a key of Overview::AREAS)
		 * takes the place of that classic section, so the area is not listed twice.
		 *
		 * @param array<int, array<string, mixed>> $blocks Blocks so far.
		 * @param array<string, mixed>             $data   OverviewData::data().
		 * @param int                              $limit  Rows per block.
		 */
		$out['blocks'] = array_values( array_filter( (array) apply_filters( 'beltoft_services_v2_overview_blocks', array(), $data, $limit ), 'is_array' ) );

		$replaced = array_column( $out['blocks'], 'replaces' );

		// The domains are not in Overview::AREAS: a block that replaces them takes their place too.
		if ( ! in_array( 'domains', $replaced, true ) ) {
			$out['sections'][] = $this->section( 'domains', ServiceArea::by_key( 'domains' )->label(), ServiceArea::by_key( 'domains' )->empty_line(), ServiceArea::by_key( 'domains' )->all_label(), (string) $data['domains_url'], array_slice( array_map( array( $this, 'domain_row' ), (array) $data['domains'] ), 0, $limit ) );
		}

		foreach ( Overview::AREAS as $key => $area_key ) {
			$area = ServiceArea::find( $area_key );

			if ( ! $area || in_array( $key, $replaced, true ) ) {
				continue;
			}

			$out['sections'][] = $this->section( $key, $area->label(), $area->empty_line(), $area->all_label(), (string) $data[ $key . '_url' ], array_slice( (array) $data[ $key ], 0, $limit ) );
		}

		if ( $data['licenses'] ) {
			$out['sections'][] = $this->section( 'licenses', __( 'Licenses', 'beltoft-services' ), '', __( 'Manage', 'beltoft-services' ), (string) $data['licenses_url'], array_slice( (array) $data['licenses'], 0, $limit ) );
		}

		if ( $data['next_payment'] && $data['next_payment']['total'] > 0 ) {
			$pay            = $data['next_payment'];
			$out['payment'] = array(
				'amount' => trim( html_entity_decode( wp_strip_all_tags( (string) $pay['amount'] ), ENT_QUOTES, 'UTF-8' ) ),
				'date'   => (string) $pay['date'],
				'overdue' => ! empty( $pay['overdue'] ),
				'time'   => (string) $pay['time'],
				'covers' => (string) $pay['covers'],
				'card'   => (string) $pay['card'],
				'label'  => (string) $pay['label'],
				'url'    => (string) $pay['url'],
			);
		}

		return $out;
	}

	/** @inheritDoc */
	public function live( int $user_id, string $name, string $arg, array $static ): array {
		/**
		 * The live values of the overview's blocks, by block key (the feature that added a block answers for it).
		 *
		 * @param array<string, mixed>             $live   Live values so far.
		 * @param array<int, array<string, mixed>> $blocks The blocks of build().
		 */
		return array( 'blocks' => (array) apply_filters( 'beltoft_services_v2_overview_live', array(), (array) ( $static['blocks'] ?? array() ) ) );
	}

	/**
	 * One section of rows.
	 *
	 * @param string                           $key     Key.
	 * @param string                           $heading Heading.
	 * @param string                           $empty   Empty line.
	 * @param string                           $more    The link text.
	 * @param string                           $url     The link.
	 * @param array<int, array<string, mixed>> $rows    Rows.
	 * @return array<string, mixed>
	 */
	private function section( string $key, string $heading, string $empty, string $more, string $url, array $rows ): array {
		return array(
			'key'     => $key,
			'heading' => $heading,
			'empty'   => $empty,
			'more'    => $more,
			'url'     => $url,
			'rows'    => array_values(
				array_map(
					static fn( $row ) => array(
						'name'   => (string) ( $row['name'] ?? '' ),
						'sub'    => (string) ( $row['sub'] ?? '' ),
						'state'  => (string) ( $row['state'] ?? '' ),
						'tone'   => (string) ( $row['tone'] ?? '' ),
						'renews' => (string) ( $row['renews'] ?? '' ),
						'url'    => (string) ( $row['url'] ?? '' ),
					),
					$rows
				)
			),
		);
	}

	/**
	 * A domain row in the shape of the other sections.
	 *
	 * @param array<string, mixed> $row ServiceArea row.
	 * @return array<string, mixed>
	 */
	private function domain_row( array $row ): array {
		$sub = array_filter( array( (string) ( $row['details'] ?? '' ), (string) ( $row['extra'] ?? '' ) ), 'strlen' );

		return array(
			'name'   => (string) ( $row['name'] ?? '' ),
			'sub'    => implode( ', ', $sub ),
			'state'  => (string) ( $row['state'] ?? '' ),
			'tone'   => (string) ( $row['tone'] ?? '' ),
			'renews' => (string) ( $row['renews'] ?? '' ),
			'url'    => (string) ( $row['url'] ?? '' ),
		);
	}
}

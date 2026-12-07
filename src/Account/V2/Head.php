<?php
/**
 * The head of a service page in the v2 dashboard: the state, the sentence about it and the task that is running.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Account\Panel;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Progress;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * What the classic head of a service page prints (ServiceArea::head()), as plain data, for the pages that have no head of their own. It reads
 * what the site stores (Panel::group(), Panel::message(), ServiceArea::state(), Progress::build()): never an outside system. Live: the
 * running task changes without a write.
 */
final class Head {

	/**
	 * The head of a service.
	 *
	 * @param Resource $r The service.
	 * @return array<string, mixed> group, badge, tone, message, busy and progress (null when nothing runs).
	 */
	public static function of( Resource $r ): array {
		$state                = (string) $r->get( 'state' );
		$build                = Progress::build( $r );
		$steps                = array();
		list( $badge, $tone ) = ServiceArea::state( $r );

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		return array(
			'group'    => Panel::group( $state, $r ),
			'badge'    => $badge,
			'tone'     => $tone,
			'message'  => ! empty( $build['active'] ) ? '' : Panel::message( $state, $r ),
			'busy'     => (bool) $build['active'],
			'progress' => ! empty( $build['active'] ) || 'idle' !== (string) ( $build['phase'] ?? 'idle' ) ? array(
				'phase' => (string) ( $build['phase'] ?? '' ),
				'text'  => Text::plain_text( (string) ( $build['text'] ?? '' ) ),
				'steps' => $steps,
				'note'  => Text::plain_text( (string) ( $build['note'] ?? '' ) ),
				'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
				'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
				'leave' => Text::plain_text( (string) ( $build['leave'] ?? '' ) ),
			) : null,
		);
	}
}

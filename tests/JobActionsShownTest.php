<?php
/**
 * JobActions: the fixed sentences of an outcome are given at read time, in the language of the reader.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests;

use BeltoftServices\JobActions;

/**
 * JobActions::result() and ::shown() tests.
 */
final class JobActionsShownTest extends TestCase {

	/**
	 * Translate the two fixed sentences, as the Danish site would.
	 */
	private function danish(): void {
		add_filter(
			'gettext',
			static function ( $text ) {
				$map = array(
					'This did not finish. We have been told and will look into it.' => 'DA failed',
					'This was not done. Your server was not changed.'               => 'DA not done',
				);

				return $map[ $text ] ?? $text;
			}
		);
	}

	public function test_a_failed_or_refused_result_stores_its_kind_and_keeps_the_array_shape(): void {
		$failed = JobActions::result( 'reboot', false, true );
		$not    = JobActions::result( 'reboot', false );
		$ok     = JobActions::result( 'reboot', true );

		$this->assertSame( 'failed', $failed['kind'] );
		$this->assertSame( 'not_done', $not['kind'] );
		$this->assertSame( 'This did not finish. We have been told and will look into it.', $failed['text'] );
		$this->assertSame( array( 'action', 'ok', 'at', 'text' ), array_keys( $ok ) );
		$this->assertSame( array( 'action', 'ok', 'at', 'text', 'kind' ), array_keys( $failed ) );
		$this->assertArrayNotHasKey( 'kind', JobActions::result( 'x', false, false, 'Own sentence.' ) );
	}

	public function test_the_read_gives_the_fixed_sentence_in_the_current_language(): void {
		$stored = JobActions::result( 'reboot', false, true );
		$this->danish();

		$this->assertSame( 'DA failed', JobActions::shown( $stored )['text'] );
		$this->assertSame( 'DA not done', JobActions::shown( JobActions::result( 'reboot', false ) )['text'] );
	}

	public function test_an_old_result_without_a_kind_is_translated_when_its_text_is_a_fixed_sentence(): void {
		$this->danish();
		$old = array( 'action' => 'reboot', 'ok' => false, 'at' => 5, 'text' => 'This was not done. Your server was not changed.' );

		$this->assertSame( 'DA not done', JobActions::shown( $old )['text'] );
		$this->assertSame( 5, JobActions::shown( $old )['at'] );
	}

	public function test_a_drivers_own_sentence_and_a_non_array_are_left_alone(): void {
		$this->danish();
		$own = array( 'action' => 'reboot', 'ok' => false, 'at' => 5, 'text' => 'Delete a snapshot first.' );

		$this->assertSame( $own, JobActions::shown( $own ) );
		$this->assertNull( JobActions::shown( '' ) );
		$this->assertNull( JobActions::shown( null ) );
	}
}

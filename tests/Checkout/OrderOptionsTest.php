<?php
/**
 * The seam between an order page and the add-on fields of the classic checkout: what it collects, what it refuses, what it hands the features.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Checkout;

use BeltoftServices\Checkout\OrderOptions;
use BeltoftServices\Proxmox\Backup\BackupField;
use BeltoftServices\Proxmox\Db\DbDiskField;
use BeltoftServices\Proxmox\Disk\DiskField;
use BeltoftServices\Proxmox\Ipv4\Ipv4Field;
use BeltoftServices\Proxmox\Managed\ManagedField;
use BeltoftServices\Support\PriorityField;
use BeltoftServices\Tests\TestCase;

class OrderOptionsTest extends TestCase {

	/**
	 * What the fake feature was handed.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $seen = array();

	private const HOOKS = array( 'beltoft_services_order_options', 'beltoft_services_order_apply', 'beltoft_services_order_check' );

	/**
	 * The hooks put aside.
	 *
	 * @var array<string, mixed>
	 */
	private $saved = array();

	public function set_up(): void {
		parent::set_up();
		$this->seen = array();

		// The classic fields' own answers are put aside for these tests and put back after (they register once for the whole run).
		foreach ( self::HOOKS as $hook ) {
			$this->saved[ $hook ] = $GLOBALS['wp_filter'][ $hook ] ?? null;
			unset( $GLOBALS['wp_filter'][ $hook ] );
		}
	}

	public function tear_down(): void {
		foreach ( self::HOOKS as $hook ) {
			unset( $GLOBALS['wp_filter'][ $hook ] );

			if ( null !== $this->saved[ $hook ] ) {
				$GLOBALS['wp_filter'][ $hook ] = $this->saved[ $hook ];
			}
		}

		parent::tear_down();
	}

	/**
	 * A fake feature with a tick, a select and an option that is not a tick or a select.
	 */
	private function feature(): void {
		add_filter(
			'beltoft_services_order_options',
			static function ( $options, $kind ) {
				$options[] = array( 'id' => 'late', 'type' => 'check', 'label' => 'Late', 'order' => 90 );
				$options[] = array( 'id' => 'pick', 'type' => 'select', 'label' => 'Pick', 'choices' => array( array( 'value' => 3, 'label' => 'Three' ) ), 'order' => 10 );
				$options[] = array( 'id' => 'odd', 'type' => 'slider', 'label' => 'Odd' );
				$options[] = array( 'type' => 'check', 'label' => 'No id' );
				$options[] = 'not an option';

				return 'database' === $kind ? $options : array();
			},
			10,
			2
		);
		add_filter(
			'beltoft_services_order_apply',
			function ( $errors, $kind, $values ) {
				$this->seen[] = array( 'kind' => $kind, 'values' => $values );

				if ( '9' === ( $values['pick'] ?? '' ) ) {
					$errors['pick'] = 'Nine is too many';
				}

				return $errors;
			},
			10,
			3
		);
	}

	public function test_the_options_are_what_the_features_answer_in_the_order_they_say(): void {
		$this->feature();
		$options = OrderOptions::options( 'database', 1, 1 );

		$this->assertSame( array( 'pick', 'late' ), array_column( $options, 'id' ), 'An answer without an id or a known type is dropped.' );
		$this->assertSame( array( array( 'value' => '3', 'label' => 'Three', 'disabled' => false ) ), $options[0]['choices'] );
		$this->assertSame( array(), OrderOptions::options( 'server', 1, 1 ), 'A kind that no feature answers for offers nothing.' );
		$this->assertSame( array(), OrderOptions::apply( 'server', 1, array(), 1 ) );
		$this->assertSame( array( array( 'kind' => 'server', 'values' => array() ) ), $this->seen, 'Nothing is offered: the features are handed nothing to change.' );
	}

	public function test_a_choice_not_made_is_off_and_every_offered_one_reaches_the_features(): void {
		$this->feature();

		$this->assertSame( array(), OrderOptions::apply( 'database', 1, array(), 1 ) );
		$this->assertSame( array( 'kind' => 'database', 'values' => array( 'pick' => '', 'late' => '0' ) ), $this->seen[0] );

		$this->seen = array();
		OrderOptions::apply( 'database', 1, array( 'late' => true, 'pick' => ' 3 ' ), 1 );
		$this->assertSame( array( 'pick' => '3', 'late' => '1' ), $this->seen[0]['values'] );
	}

	public function test_a_choice_that_is_not_offered_is_refused_unless_it_is_off(): void {
		$this->feature();

		$this->assertSame( array( 'ghost' ), array_keys( OrderOptions::apply( 'database', 1, array( 'ghost' => '1' ), 1 ) ) );
		$this->assertSame( array(), $this->seen, 'The features are not asked when something is refused.' );
		$this->assertSame( array(), OrderOptions::apply( 'database', 1, array( 'ghost' => '0', 'also' => '', 'more' => 'false' ), 1 ), 'Off is nothing to refuse.' );
	}

	public function test_a_value_that_is_no_value_and_a_tick_that_is_no_tick_are_refused(): void {
		$this->feature();

		$this->assertSame( array( 'pick' ), array_keys( OrderOptions::apply( 'database', 1, array( 'pick' => array( '1' ) ), 1 ) ) );
		$this->assertSame( array( 'late' ), array_keys( OrderOptions::apply( 'database', 1, array( 'late' => '3' ), 1 ) ) );
		$this->assertSame( OrderOptions::refusal(), OrderOptions::apply( 'database', 1, array( 'late' => 'maybe' ), 1 )['late'] );
	}

	public function test_a_feature_refusal_comes_back_under_its_id(): void {
		$this->feature();

		$this->assertSame( array( 'pick' => 'Nine is too many' ), OrderOptions::apply( 'database', 1, array( 'pick' => '9' ), 1 ) );
	}

	public function test_the_request_body_is_read_as_plain_values_by_id(): void {
		$this->assertSame( array( 'a' => '1', 'b' => '0', 'c' => 'x', 'd' => array( 'y' ) ), OrderOptions::from_request( array( 'a' => true, 'b' => false, 'c' => 'x', 'd' => array( 'y' ), 5 => 'numbered', '' => 'empty' ) ) );
		$this->assertSame( array(), OrderOptions::from_request( 'text' ) );
		$this->assertSame( array(), OrderOptions::from_request( null ) );
	}

	public function test_each_feature_answers_through_the_filters_and_the_core_names_none(): void {
		// The classic fields' own registrations, which this test class put aside while it runs.
		foreach ( array( DiskField::class, DbDiskField::class, BackupField::class, Ipv4Field::class, ManagedField::class, PriorityField::class ) as $class ) {
			$this->assertTrue( method_exists( $class, 'order_options' ), $class );
			$this->assertTrue( method_exists( $class, 'order_apply' ), $class );
		}

		$source = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'src/Checkout/OrderOptions.php' );
		$this->assertDoesNotMatchRegularExpression( '/Proxmox|Ipv4|Managed|Priority|DiskField|BackupField/', $source, 'The core class names no feature.' );
	}

	public function test_a_choice_a_feature_refuses_in_the_check_is_refused_before_the_service_is_placed(): void {
		$this->feature();
		add_filter(
			'beltoft_services_order_check',
			static function ( $errors, $kind, $values ) {
				if ( '3' === ( $values['pick'] ?? '' ) ) {
					$errors['pick'] = 'Too big';
				}

				return $errors;
			},
			10,
			3
		);
		$placed = 0;
		$place  = static function () use ( &$placed ): array {
			++$placed;

			return array( 'redirect' => 'x', 'errors' => array() );
		};

		$result = OrderOptions::run( $place, 'database', 1, array( 'pick' => '3' ), 1, 'failed' );

		$this->assertSame( 0, $placed, 'The cart is not touched by a refused try.' );
		$this->assertSame( 422, $result['status'] );
		$this->assertSame( array( 'options.pick' => 'Too big' ), $result['errors'] );
	}
}

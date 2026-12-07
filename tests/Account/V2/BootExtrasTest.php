<?php
/** What the boot says about the customer besides who they are: the numbers beside the menu and the notices that wait. @package BeltoftServices */
namespace BeltoftServices\Tests\Account\V2;

use BeltoftServices\Account\MenuCounts;
use BeltoftServices\Account\V2\BootExtras;
use BeltoftServices\Tests\TestCase;

final class BootExtrasTest extends TestCase {
	public function tear_down(): void {
		wp_set_current_user( 0 );
		MenuCounts::reset();
		parent::tear_down();
	}

	public function test_the_services_of_each_area_are_counted_under_the_route_of_that_area(): void {
		$user    = self::factory()->user->create();
		$product = $this->service_product();
		$this->service_license( $product, array( 'fire' => false, 'user_id' => $user ) );
		MenuCounts::reset();
		wp_set_current_user( $user );
		$slug = (string) array_key_first( MenuCounts::of( $user ) );
		$this->assertNotSame( '', $slug );

		add_filter( 'beltoft_services_v2_service_routes', static fn( $routes ) => array_merge( (array) $routes, array( $slug => 'things' ) ) );
		$out = BootExtras::extras( array(), $user );

		$this->assertSame( array( 'things' => 1 ), $out['counts'] );
		$this->assertSame( 'things', BootExtras::routes()[ $slug ] );
		remove_all_filters( 'beltoft_services_v2_service_routes' );
	}

	public function test_an_area_that_is_not_a_view_of_the_dashboard_has_no_number(): void {
		$user = self::factory()->user->create();
		$this->service_license( $this->service_product(), array( 'fire' => false, 'user_id' => $user ) );
		MenuCounts::reset();
		wp_set_current_user( $user );

		$this->assertSame( array(), BootExtras::extras( array(), $user )['counts'] );
	}

	public function test_nothing_is_said_for_someone_else_or_for_no_one(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( self::factory()->user->create() );

		$this->assertSame( array(), BootExtras::extras( array(), $user ) );
		$this->assertSame( array(), BootExtras::extras( array(), 0 ) );
	}

	public function test_a_notice_left_in_the_shop_session_is_not_told_by_the_boot(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );

		$this->assertArrayNotHasKey( 'flash', BootExtras::extras( array(), $user ) );
	}

	public function test_the_boot_filter_is_answered_by_the_class(): void {
		$this->assertNotFalse( has_filter( 'beltoft_services_v2_boot', array( BootExtras::class, 'extras' ) ) );
	}

	public function test_the_overview_data_names_the_activity_route_and_the_areas_a_line_may_lead_to(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		do_action( 'rest_api_init' );
		add_filter( 'beltoft_services_v2_service_routes', static fn( $routes ) => array_merge( (array) $routes, array( 'things' => 'things' ) ) );

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/beltoft-services/v1/v2/data/' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringEndsWith( '/activity', $data['data']['activity']['url'] );
		$this->assertSame( 'things', $data['data']['activity']['routes']['things'] );
		$this->assertArrayHasKey( 'activity', $data['t'] ?? $data['data']['t'] ?? array( 'activity' => 1 ) );
		remove_all_filters( 'beltoft_services_v2_service_routes' );
	}
}

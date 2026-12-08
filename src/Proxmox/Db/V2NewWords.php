<?php
/**
 * The words of the New database page in the v2 dashboard (data.t).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, with the same text, so the translations are the classic ones. The words every page of the server
 * section shares (a failed call, an expired session) are Vm\V2Words::strings(); a word is in one of the two, never both.
 */
final class V2NewWords {

	/**
	 * The words only this page uses.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'dbNewIntro'    => __( 'Choose a plan. You pay on the next page.', 'beltoft-services' ),
			'dbNewEngine'   => __( 'Database', 'beltoft-services' ),
			'dbNewPlan'     => __( 'Plan', 'beltoft-services' ),
			'dbNewNone'     => __( 'No database can be ordered right now.', 'beltoft-services' ),
			'dbNewSoldOut'  => __( 'Every plan is out of stock right now. Please check back soon.', 'beltoft-services' ),
			'dbNewOutOfStock' => __( 'Out of stock', 'beltoft-services' ),
			'dbNewBlocked'  => __( 'Continue is unavailable until new databases can be ordered.', 'beltoft-services' ),
			'dbNewContinue' => __( 'Continue to checkout', 'beltoft-services' ),
		);
	}
}

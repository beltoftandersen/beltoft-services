<?php
/**
 * The words of the app page of the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. Every name starts with apps.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'appsDetails' => __( 'App', 'beltoft-services' ),
			'appsOrders'  => __( 'Billed orders', 'beltoft-services' ),
			'appsOrder'   => __( 'Order', 'beltoft-services' ),
			'appsDate'    => __( 'Order date', 'beltoft-services' ),
			'appsOdoo'    => __( 'Odoo order', 'beltoft-services' ),
			'appsCounted' => __( 'Counted', 'beltoft-services' ),
		);
	}
}

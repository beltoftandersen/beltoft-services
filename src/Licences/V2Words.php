<?php
/**
 * The words of the licence page of the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Licences;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. Every name starts with lic.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'licDetails'   => __( 'License', 'beltoft-services' ),
			'licKey'       => __( 'License key', 'beltoft-services' ),
			'licEnded'     => __( 'This license has ended. The key no longer works.', 'beltoft-services' ),
			'licPreparing' => __( 'Your license key is being prepared. It appears here as soon as it is ready.', 'beltoft-services' ),
			'licWorks'     => __( 'The license works for the server address above. You can change the address below.', 'beltoft-services' ),
			'licMove'      => __( 'Change server address', 'beltoft-services' ),
			'licServer'    => __( 'Server', 'beltoft-services' ),
			'licOther'     => __( 'Another server (enter the address)', 'beltoft-services' ),
			'licNewIp'     => __( 'New server address (IPv4)', 'beltoft-services' ),
			'licChange'    => __( 'Change address', 'beltoft-services' ),
			'licMoving'    => __( 'Changing the server address...', 'beltoft-services' ),
			'licNoIp'      => __( 'Enter the new server address.', 'beltoft-services' ),
		);
	}
}

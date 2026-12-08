<?php
/**
 * The words of the New server page in the v2 dashboard (data.t).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, with the same text, so the translations are the classic ones. The words every page of the server
 * section shares (the server name, the operating system, a failed call) are V2Words::strings(); a word is in one of the two, never both.
 */
final class V2NewWords {

	/**
	 * The words only this page uses.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'newIntro'      => __( 'Choose a plan and what the server starts with. You pay on the next page.', 'beltoft-services' ),
			'newPlan'       => __( 'Plan', 'beltoft-services' ),
			'newNone'       => __( 'No server can be ordered right now.', 'beltoft-services' ),
			'newSoldOut'    => __( 'Every plan is out of stock right now. Please check back soon.', 'beltoft-services' ),
			'newOutOfStock' => __( 'Out of stock', 'beltoft-services' ),
			'newNameHint'   => __( "Optional. Used as the server's hostname, for example web-01. You can change it later.", 'beltoft-services' ),
			'newKeyToggle'  => __( '+ Add an SSH public key (optional)', 'beltoft-services' ),
			'newKeyHint'    => __( 'Optional. Paste the single line from your .pub file to log in to your server without a password. The key is used for every server of this product on the order.', 'beltoft-services' ),
			'newContinue'   => __( 'Continue to checkout', 'beltoft-services' ),
		);
	}
}

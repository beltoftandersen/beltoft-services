<?php
/**
 * The words of the SSL certificates page of the v2 dashboard (data.t), apart from the ones every page shares.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Ssl;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. Every name starts with ssl.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'sslCertificate'   => __( 'Certificate', 'beltoft-services' ),
			'sslValidation'    => __( 'Validation', 'beltoft-services' ),
			'sslFound'         => /* translators: 1: records found, 2: records in all. */ __( '%1$d of %2$d records found', 'beltoft-services' ),
			'sslAddress'       => __( 'Address', 'beltoft-services' ),
			'sslContent'       => __( 'Content', 'beltoft-services' ),
			'sslDnsName'       => __( 'Name', 'beltoft-services' ),
			'sslDnsValue'      => __( 'Value', 'beltoft-services' ),
			'sslYours'         => __( 'Your certificate', 'beltoft-services' ),
			'sslPull'          => __( 'To fetch the current certificate from a script, read this address with an API token (read access is enough). It never holds a key.', 'beltoft-services' ),
			'sslKeyText'       => __( 'We made the key for you. You can take it once in the next days, then we delete it. If you miss it, reissue the certificate for free to get a new key.', 'beltoft-services' ),
			'sslKeyGone'       => __( 'The private key has been taken or has been deleted. We keep no copy. Reissue the certificate for free to get a new key.', 'beltoft-services' ),
			'sslTakeKey'       => __( 'Take the private key', 'beltoft-services' ),
			'sslTakeP12'       => __( 'Take the key and certificate as a .p12 file', 'beltoft-services' ),
			'sslP12Password'   => __( 'Password for the .p12 file (at least 12 characters, or leave empty and we make one)', 'beltoft-services' ),
			'sslWorking'       => __( 'Working...', 'beltoft-services' ),
			'sslKeyTaken'      => __( 'The key has already been taken or is no longer available.', 'beltoft-services' ),
			'sslKeyOnce'       => __( 'The key is saved on your device. It is shown one time only and we keep no copy.', 'beltoft-services' ),
			'sslP12Once'       => __( 'The .p12 file is saved on your device. It is made one time only and we keep no copy. Your password is', 'beltoft-services' ),
			'sslP12Saved'      => __( 'The .p12 file is saved on your device. We keep no copy.', 'beltoft-services' ),
			'sslManage'        => __( 'Manage', 'beltoft-services' ),
			'sslCsr'           => __( 'Certificate request (CSR), or leave empty and we make a new key for you', 'beltoft-services' ),
			'sslName'          => __( 'Name', 'beltoft-services' ),
			'sslMethod'        => __( 'Validation method', 'beltoft-services' ),
			'sslApprover'      => __( 'Approval address', 'beltoft-services' ),
			'sslPanel'         => __( 'Open the certificate authority page', 'beltoft-services' ),
			'sslQueued'        => __( 'Your request is on its way. This can take a minute.', 'beltoft-services' ),
			'sslCancelAsk'     => /* translators: %s: the word to type */ __( 'Type %s to confirm', 'beltoft-services' ),
		);
	}
}

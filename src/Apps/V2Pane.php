<?php
/**
 * The App tab of a server in the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Apps;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * What the App tab states: the app, its version and status, the address, the domain, the licence line and the way to try again. The flows
 * with their own routes and checks (one-time login, domain change, own-domain DNS check, licence tier change) stay on the classic App tab and
 * are linked to from the pane. No login, no code and no driver detail is part of it.
 */
final class V2Pane {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_server_panes', array( __CLASS__, 'panes' ), 40, 2 );
	}

	/**
	 * Answers beltoft_services_v2_server_panes.
	 *
	 * @param mixed $panes Panes so far.
	 * @param mixed $r     The server.
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( $panes, $r = null ): array {
		$panes = is_array( $panes ) ? $panes : array();
		$view  = $r instanceof Resource ? AppTab::view( $r ) : null;

		if ( null === $view ) {
			return $panes;
		}

		$licence = is_array( $view['licence'] ) ? $view['licence'] : array();

		$panes[ AppTab::SLUG ] = array(
			'name'            => (string) $view['name'],
			'version'         => (string) $view['version'],
			'kind'            => (string) $view['kind'],
			'installed'       => (string) $view['installed'],
			'url'             => (string) $view['url'],
			'domain'          => (string) $view['domain'],
			'step_label'      => (string) $view['step_label'],
			'position'        => (int) $view['position'],
			'total'           => (int) $view['total'],
			'can_retry'       => (bool) $view['can_retry'],
			'getting_started' => (string) $view['getting_started'],
			'docs_url'        => (string) $view['docs_url'],
			'newer'           => (string) $view['newer'],
			'retired'         => (bool) $view['retired'],
			'support_url'     => (string) $view['support_url'],
			'retry_action'    => AppInstall::RETRY,
			'licence'         => array() === $licence ? null : array(
				'state' => (string) ( $licence['state'] ?? '' ),
				'tier'  => (string) ( $licence['tier'] ?? '' ),
				'usage' => (string) ( $licence['usage'] ?? '' ),
				'price' => (string) ( $licence['price'] ?? '' ),
				'next'  => (string) ( $licence['next'] ?? '' ),
			),
			'strings'         => array(
				'app'        => __( 'App', 'beltoft-services' ),
				'version'    => __( 'Version', 'beltoft-services' ),
				'status'     => __( 'Status', 'beltoft-services' ),
				'installed'  => __( 'Installed', 'beltoft-services' ),
				'address'    => __( 'Address', 'beltoft-services' ),
				'domain'     => __( 'Domain', 'beltoft-services' ),
				'licence'    => __( 'Licence', 'beltoft-services' ),
				'waiting'    => __( 'Waiting for the server', 'beltoft-services' ),
				'installing' => __( 'Installing', 'beltoft-services' ),
				'slow'       => __( 'Taking longer than usual', 'beltoft-services' ),
				'dns'        => __( 'Waiting for your DNS record', 'beltoft-services' ),
				'ready'      => __( 'Ready', 'beltoft-services' ),
				'failed'     => __( 'Not installed', 'beltoft-services' ),
				'leave'      => __( 'You can leave this page. The login appears here when the app is ready.', 'beltoft-services' ),
				'slowText'   => __( 'The install has not reported back yet. Your server is running. After an hour you can try again, or contact support.', 'beltoft-services' ),
				'failedText' => __( 'Your server is running and you can log in over SSH. We have been told about the problem. Contact support and we will help you.', 'beltoft-services' ),
				'retry'      => __( 'Try again', 'beltoft-services' ),
				'support'    => __( 'Contact support', 'beltoft-services' ),
				'noLicence'  => __( 'This server has no licence for the app. Contact support.', 'beltoft-services' ),
				/* translators: %s: tier name */
				'tier'       => __( 'Tier: %s', 'beltoft-services' ),
				/* translators: %s: price such as 14.29 / month excl. VAT */
				'price'      => __( 'Licence price: %s.', 'beltoft-services' ),
				/* translators: %s: date */
				'next'       => __( 'Next payment: %s. A whole month is charged in advance.', 'beltoft-services' ),
				'ended'      => __( 'The licence for this app has ended. Your server keeps running and the app stays installed, but it may stop working without a licence. Nothing is removed from your server.', 'beltoft-services' ),
				'paused'     => __( 'The licence for this app is on hold because its subscription is not active. Your server keeps running.', 'beltoft-services' ),
			),
		);

		return $panes;
	}
}

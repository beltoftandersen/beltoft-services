<?php
/**
 * The Console tab of a server in the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Console;

use BeltoftServices\Api\Routes;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The pane carries what the existing console script reads (assets/console.js): the console route, the noVNC library and the strings. The
 * script, the route (ConsoleRoute, with its sessions, ownership and rate limits) and the websocket proxy are the ones of the classic page; the
 * v2 page only prints the same markup and loads the script. The nonce is the page's REST nonce, not part of the pane.
 */
final class V2Pane {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_v2_server_panes', array( __CLASS__, 'panes' ), 30, 2 );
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

		if ( ! $r instanceof Resource || ! Console::eligible( $r ) ) {
			return $panes;
		}

		$panes[ ConsoleTab::SLUG ] = array(
			'rest'    => esc_url_raw( rest_url( Routes::NAMESPACE . '/resources/' . $r->id() . '/console' ) ),
			'novnc'   => plugins_url( 'assets/novnc/core/rfb.js', BELTOFT_SERVICES_FILE ),
			'script'  => plugins_url( 'assets/console.js', BELTOFT_SERVICES_FILE ) . '?ver=' . \BeltoftServices\Assets::version( 'assets/console.js' ),
			'pending' => (bool) $r->get( 'display_pending_at' ),
			'strings' => ConsoleTab::strings(),
		);

		return $panes;
	}
}

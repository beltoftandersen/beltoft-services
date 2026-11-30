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
		add_filter( 'beltoft_services_v2_server_live', array( __CLASS__, 'live' ), 10, 2 );
		add_filter( 'beltoft_services_v2_scripts', static fn( $files ) => array_merge( (array) $files, array( 'assets/v2/console-tab.js' ) ), 30 );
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

		// The pane is cached per customer and the power state changes without a write: the pane is there for every server that can have a
		// console, and live() says when it cannot be opened now.
		if ( ! $r instanceof Resource || ! Console::possible( $r ) ) {
			return $panes;
		}

		$panes[ ConsoleTab::SLUG ] = array(
			'tab'     => array( 'title' => __( 'Console', 'beltoft-services' ), 'after' => 'overview' ),
			'rest'    => esc_url_raw( rest_url( Routes::NAMESPACE . '/resources/' . $r->id() . '/console' ) ),
			'novnc'   => plugins_url( 'assets/novnc/core/rfb.js', BELTOFT_SERVICES_FILE ),
			'script'  => plugins_url( 'assets/console.js', BELTOFT_SERVICES_FILE ) . '?ver=' . \BeltoftServices\Assets::version( 'assets/console.js' ),
			'pending' => (bool) $r->get( 'display_pending_at' ),
			'strings' => ConsoleTab::strings(),
			't'       => self::words(),
		);

		return $panes;
	}

	/**
	 * Answers beltoft_services_v2_server_live: the console cannot be opened while the server is stopped (the classic pane says the same).
	 *
	 * @param mixed $live Live part so far.
	 * @param mixed $r    The server.
	 * @return array<string, mixed>
	 */
	public static function live( $live, $r = null ): array {
		$live = is_array( $live ) ? $live : array();

		if ( $r instanceof Resource && Console::possible( $r ) && ! Console::eligible( $r ) ) {
			$live['unavailable'][ ConsoleTab::SLUG ] = __( 'The console is not available while the server is stopped or paused.', 'beltoft-services' );
		}

		return $live;
	}

	/**
	 * The words of this tab that are not part of the classic tab's own strings (pane.t; the page reads them over the shared words).
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			'console' => __( 'Console', 'beltoft-services' ),
			'consolePending' => __( 'The console shows the server screen after the next restart.', 'beltoft-services' ),
			'consoleType' => __( 'Type or paste text here, then press Enter', 'beltoft-services' ),
			'keyboardInput' => __( 'Keyboard input', 'beltoft-services' ),
			'paste' => __( 'Paste', 'beltoft-services' ),
		);
	}
}

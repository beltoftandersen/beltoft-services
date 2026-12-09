<?php
/**
 * The New database page in the v2 dashboard: what the customer can choose, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Api\Routes;
use BeltoftServices\Checkout\OrderOptions;
use BeltoftServices\Proxmox\Network\PrivateNets;
use BeltoftServices\Proxmox\Vm\Tiles;

defined( 'ABSPATH' ) || exit;

/**
 * The same builders as the classic page (DbPicker for the plans, the engines, every line and price, DbNeedsServer for the notice); nothing is
 * worked out here. Every price is ready text, so the script only picks which text to show. build() holds what a write changes (plans,
 * engines, the notice of a customer without a server); live() holds what the pool of private networks decides on every read.
 */
final class V2NewDatabase {

	/**
	 * The page's data.
	 *
	 * @param int $user Customer.
	 * @return array<string, mixed>
	 */
	public static function data( int $user ): array {
		$plans   = DbPicker::plans();
		$engines = DbPicker::engines( $plans );
		$list    = array();
		$o_keys  = array();
		$o_sets  = array();
		$first   = 0;
		$notices = array();

		foreach ( $plans as $plan ) {
			$id      = (int) $plan['variation_id'];
			$options = OrderOptions::options( 'database', $id, $user );
			$okey    = md5( (string) wp_json_encode( $options ) );

			if ( ! isset( $o_keys[ $okey ] ) ) {
				$o_keys[ $okey ] = count( $o_sets );
				$o_sets[]        = $options;
			}

			$stock = ! empty( $plan['in_stock'] );
			$first = 0 === $first && $stock ? $id : $first;
			$list[] = array(
				'id'     => $id,
				'name'   => Text::plain_text( (string) $plan['name'] ),
				'engine' => DbPicker::engine_id( $plan ),
				'stock'  => $stock,
				'specs'  => array_map( array( Text::class, 'plain_text' ), DbPicker::specs( $plan ) ),
				'payg'   => ! empty( $plan['usage'] ),
				'texts'  => array_map( array( Text::class, 'plain_text' ), DbPicker::card_texts( $plan ) ),
				// The add-on choices of an order of this plan (the classic checkout's lines), by set.
				'options' => $o_keys[ $okey ],
			);
		}

		$parts = DbNeedsServer::parts();

		foreach ( array_keys( $engines ) as $id ) {
			$mine = array_filter( $plans, static fn( $plan ) => DbPicker::engine_id( $plan ) === $id );

			if ( DbPicker::needs_notice( $mine, $user ) ) {
				$notices[ $id ] = array(
					'text' => Text::plain_text( $parts['text'] ),
					'link' => array( 'label' => Text::plain_text( $parts['link'] ), 'url' => esc_url_raw( DbNeedsServer::url() ) ),
				);
			}
		}

		$out = array();

		foreach ( $engines as $id => $engine ) {
			$logo  = Tiles::engine_logo_file( (string) $id );
			$out[] = array(
				'id'   => (string) $id,
				'name' => Text::plain_text( $engine['name'] ),
				'line' => Text::plain_text( $engine['line'] ),
				'logo' => $logo,
			);
		}

		return array(
			'ready'   => array() !== $list,
			'engines' => $out,
			'plans'   => $list,
			'optionSets' => $o_sets,
			// The plan the page starts on when the address names none that can be chosen: the first that can be bought; 0 when none can.
			'first'   => $first,
			'notices' => $notices,
			'order'   => esc_url_raw( rest_url( Routes::NAMESPACE . '/databases/order' ) ),
			// The names a link gives its choices (a plan is ?plan=, an engine ?engine=): the page starts from them, the server decides when the order is sent.
			'query'   => array( 'plan' => 'plan', 'engine' => 'engine' ),
			't'       => \BeltoftServices\Proxmox\Vm\V2Words::strings() + V2NewWords::words(),
		);
	}

	/**
	 * What is read again on every request: whether no private network can be given to this customer (then Continue is off and says so).
	 *
	 * @param int $user Customer.
	 * @return array{unavailable: string}
	 */
	public static function live( int $user ): array {
		return array( 'unavailable' => PrivateNets::available_for( $user ) ? '' : Text::plain_text( PrivateNets::unavailable_message() ) );
	}
}

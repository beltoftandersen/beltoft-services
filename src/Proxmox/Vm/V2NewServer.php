<?php
/**
 * The New server page in the v2 dashboard: what the customer can choose, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Vm;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Api\Routes;
use BeltoftServices\Apps\AppField;
use BeltoftServices\Apps\V2Choice;
use BeltoftServices\Checkout\OrderOptions;

defined( 'ABSPATH' ) || exit;

/**
 * The same builders as the classic page (Offers for the plans, ServerPicker for every price and line, OsField and AppField for what the
 * server starts with); nothing is worked out here. Every price is ready text for every case the page needs (a plan with and without
 * backups, pay as you go with its rate), so the script only picks which text to show. The data holds nothing private: it is the
 * customer's own answer (kept licences and domains are theirs), cached per customer like every view.
 */
final class V2NewServer {

	/**
	 * The page's data.
	 *
	 * @param int $user Customer.
	 * @return array<string, mixed>
	 */
	public static function data( int $user ): array {
		$products = Offers::products();
		$sets     = array();
		$keys     = array();
		$opt_keys = array();
		$opt_sets = array();
		$list     = array();
		$first    = 0;
		$out      = array();

		foreach ( $products as $product ) {
			$ids = array();

			foreach ( $product['plans'] as $plan ) {
				$set = self::set( $plan, $user );
				$key = md5( (string) wp_json_encode( $set ) );

				if ( ! isset( $keys[ $key ] ) ) {
					$keys[ $key ] = count( $sets );
					$sets[]       = $set;
				}

				$id      = (int) $plan['variation_id'];
				$options = OrderOptions::options( 'server', $id, $user );
				$okey    = md5( (string) wp_json_encode( $options ) );

				if ( ! isset( $opt_keys[ $okey ] ) ) {
					$opt_keys[ $okey ] = count( $opt_sets );
					$opt_sets[]        = $options;
				}

				$stock = ! empty( $plan['in_stock'] );
				$first = 0 === $first && $stock ? $id : $first;
				$ids[] = $id;
				$list[] = array(
					'id'        => $id,
					'product'   => (int) $product['product_id'],
					'name'      => Text::plain_text( (string) $plan['name'] ),
					'note'      => Text::plain_text( (string) ( $plan['note'] ?? '' ) ),
					'stock'     => $stock,
					'specs'     => array_map( array( Text::class, 'plain_text' ), ServerPicker::specs( $plan ) ),
					'cores'     => (int) $plan['cores'],
					'memory_mb' => (int) $plan['memory_mb'],
					'disk_gb'   => (int) $plan['disk_gb'],
					'payg'      => ! empty( $plan['usage'] ),
					'backups'   => ! empty( $plan['backups'] ),
					'texts'     => array_map( array( Text::class, 'plain_text' ), ServerPicker::card_texts( $plan ) ),
					'set'       => $keys[ $key ],
					// The add-on choices of an order of this plan (the classic checkout's lines), by set.
					'options'   => $opt_keys[ $okey ],
				);
			}

			$out[] = array( 'id' => (int) $product['product_id'], 'name' => Text::plain_text( (string) $product['name'] ), 'plans' => $ids );
		}

		return array(
			'ready'    => array() !== $list,
			'products' => $out,
			'plans'    => $list,
			'sets'     => $sets,
			'optionSets' => $opt_sets,
			// The plan the page starts on when the address names none that can be chosen: the first that can be bought; 0 when none can.
			'first'    => $first,
			'order'    => esc_url_raw( rest_url( Routes::NAMESPACE . '/servers/order' ) ),
			// The names a link gives its choices (a plan is ?plan=): the page starts from them, the server decides when the order is sent.
			'query'    => array( 'plan' => 'plan' ) + ServerPicker::prefill_fields(),
			'limits'   => array( 'name' => ServerName::MAX, 'key' => SshKeyField::MAX_BYTES ),
			't'        => V2Words::strings() + V2NewWords::words(),
		);
	}

	/**
	 * What a plan lets the customer choose: the systems of its cluster and the apps it offers (null for none).
	 *
	 * @param array<string, mixed> $plan Plan (Offers).
	 * @param int                  $user Customer.
	 * @return array{system: array<string, mixed>|null, apps: array<string, mixed>|null, app_os: int}
	 */
	private static function set( array $plan, int $user ): array {
		$product = (int) $plan['product_id'];
		$variant = (int) $plan['variation_id'];
		$choice  = OsField::choice_for( $product, $variant );
		$offer   = AppField::offer_for( $product, $variant );
		$system  = null;

		if ( null !== $choice ) {
			$system = V2Panes::system_choices( (string) $choice['cluster'], (array) $choice['options'], (int) $choice['default'] ) + array( 'default' => (int) $choice['default'] );
		}

		return array(
			'system' => $system,
			'apps'   => null === $offer ? null : V2Choice::view( $offer, $user ),
			// The system the offer names for an app (the picker's script uses it when a cluster lists no families).
			'app_os' => null === $offer ? 0 : (int) $offer['os'],
		);
	}
}

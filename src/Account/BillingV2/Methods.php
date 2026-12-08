<?php
/**
 * Billing in the v2 dashboard: the saved payment methods.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\V2\Takeover;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Card\Card;
use BeltoftServices\Card\DeleteGuard;

defined( 'ABSPATH' ) || exit;

/**
 * The list is wc_get_customer_saved_methods_list(), the function the classic table reads, with every filter on it (the guard that keeps a
 * needed card, the wording of a wallet without an expiry). The links carry a nonce, so the whole tab is live. Entering a new card is the
 * payment provider's own form: the dashboard's page billing/payment-methods/add draws it in a frame.
 */
final class Methods {

	/**
	 * The text a column prints: the action that draws it (a gateway or this plugin may hook it), else the classic sentence.
	 *
	 * @param string               $column Column id.
	 * @param array<string, mixed> $method List item.
	 */
	private static function column( string $column, array $method ): string {
		if ( has_action( 'woocommerce_account_payment_methods_column_' . $column ) ) {
			ob_start();
			do_action( 'woocommerce_account_payment_methods_column_' . $column, $method ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's hook.

			return trim( Text::plain_text( (string) ob_get_clean() ) );
		}

		if ( 'expires' === $column ) {
			return Text::plain_text( (string) ( $method['expires'] ?? '' ) );
		}

		$info  = (array) ( $method['method'] ?? array() );
		$label = wc_get_credit_card_type_label( (string) ( $info['brand'] ?? '' ) );

		/* translators: 1: credit card type 2: last 4 digits */
		return ! empty( $info['last4'] ) ? sprintf( __( '%1$s ending in %2$s', 'woocommerce' ), $label, (string) $info['last4'] ) : $label; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's sentence.
	}

	/**
	 * The live part of the tab.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function live( int $user_id ): array {
		$tag = static function ( $item, $token = null ) {
			return is_array( $item ) && $token instanceof \WC_Payment_Token ? $item + array( 'beltoft_token' => $token->get_id() ) : $item;
		};

		add_filter( 'woocommerce_payment_methods_list_item', $tag, 100, 2 );
		$list = function_exists( 'wc_get_customer_saved_methods_list' ) ? wc_get_customer_saved_methods_list( $user_id ) : array();
		remove_filter( 'woocommerce_payment_methods_list_item', $tag, 100 );

		$rows = array();

		foreach ( $list as $methods ) {
			foreach ( (array) $methods as $method ) {
				$token   = class_exists( \WC_Payment_Tokens::class ) ? \WC_Payment_Tokens::get( (int) ( $method['beltoft_token'] ?? 0 ) ) : null;
				$needed  = $token instanceof \WC_Payment_Token ? DeleteGuard::needed( $user_id, $token ) : null;
				$actions = (array) ( $method['actions'] ?? array() );
				$rows[]  = array(
					'id'      => (int) ( $method['beltoft_token'] ?? 0 ),
					'method'  => self::column( 'method', $method ),
					'expires' => self::column( 'expires', $method ),
					'default' => ! empty( $method['is_default'] ),
					'make'    => Subs::url( (string) ( $actions['default']['url'] ?? '' ) ),
					'delete'  => null === $needed ? Subs::url( (string) ( $actions['delete']['url'] ?? '' ) ) : '',
					'needed'  => null === $needed ? '' : $needed,
				);
			}
		}

		// The reasons the guard remembered for the classic line under the table are not printed here: forget them.
		ob_start();
		DeleteGuard::print_reason();
		ob_end_clean();

		return array(
			'rows' => $rows,
			'note' => Card::note_text( $user_id ),
			'add'  => '' !== self::add_url(),
		);
	}

	/**
	 * The classic add-payment-method page as the frame of the dashboard opens it (no frame of its own: bs_embed), or '' when the shop has no
	 * gateway that takes a new card.
	 */
	public static function add_url(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways || ! WC()->payment_gateways->get_available_payment_gateways() ) {
			return '';
		}

		return add_query_arg( Takeover::EMBED, '1', (string) wc_get_account_endpoint_url( 'add-payment-method' ) );
	}
}

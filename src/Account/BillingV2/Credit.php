<?php
/**
 * Billing in the v2 dashboard: the account credit.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use Bgca\Account;
use Bgca\Attach;
use Bgca\TopUp;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\GiftCredit\GiftCredit;
use BeltoftServices\GiftCredit\Page;

defined( 'ABSPATH' ) || exit;

/**
 * What the classic credit page prints: Page::data() (the add-on's wallet and the reservation of this month's usage), the amounts formatted by the
 * add-on's own Account::money(). The wallet changes without a write the cache hears, so the whole tab is live. The top-up and the code are the
 * classic forms: the same fields and nonces, posted to the credit address.
 */
final class Credit {

	/**
	 * Whether the tab exists (gift credit is on).
	 */
	public static function active(): bool {
		return GiftCredit::active();
	}

	/**
	 * The live part of the tab.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function live( int $user_id ): array {
		if ( ! self::active() ) {
			return array();
		}

		$data     = Page::data( $user_id );
		$currency = (string) $data['currency'];
		$money    = static fn( int $cents, bool $sign = false ): string => Text::plain_text( ( $cents < 0 ? '-' : ( $sign && $cents > 0 ? '+' : '' ) ) . Account::money( abs( $cents ), $currency ) );
		$reserve  = $data['reserve'] ?? null;
		$top      = (array) $data['topup'];
		$history  = array();

		foreach ( (array) $data['history'] as $row ) {
			$order = $row['order_id'] > 0 && $row['cents'] < 0 ? Orders::owned( get_current_user_id(), (string) $row['order_id'] ) : null;
			$note  = (string) $row['note'];

			if ( $order ) {
				/* translators: %s: order number. */
				$what = __( 'Used on order', 'beltoft-services' ) . ' ' . sprintf( _x( '#%s', 'order number in the credit history', 'beltoft-services' ), $order->get_order_number() );
				$what = '' !== Page::order_names( $order ) ? $what . sprintf( /* translators: %s: what the order was for. */ __( ': %s', 'beltoft-services' ), Page::order_names( $order ) ) : $what;
			} else {
				$what = 'Moved from account credit' === $note ? __( 'Moved from account credit', 'beltoft-services' ) : $note;
			}

			$history[] = array(
				'date'    => wp_date( (string) get_option( 'date_format' ), (int) strtotime( $row['created'] . ' UTC' ) ),
				'what'    => Text::plain_text( $what ),
				'route'   => $order ? 'billing/orders/' . $order->get_id() : '',
				'amount'  => $money( (int) $row['cents'], true ),
				'balance' => $money( (int) $row['balance'] ),
			);
		}

		return array(
			'balance'  => $money( (int) $data['totals']['total'] ),
			'paid'     => $money( (int) $data['totals']['paid'] ),
			'free'     => $money( (int) $data['totals']['free'] ),
			'has_free' => (int) $data['totals']['free'] > 0,
			'reserve'  => $reserve ? array(
				'usage'   => $money( (int) $reserve['usage'] ),
				'left'    => $money( (int) $reserve['left'] ),
				'carried' => (bool) $reserve['carried'],
				'rest'    => (int) $reserve['rest'] > 0 ? $money( (int) $reserve['rest'] ) : '',
			) : null,
			'topup'    => array(
				'available' => (bool) $top['available'],
				'amounts'   => array_map(
					static fn( $amount ): array => array( 'value' => (string) $amount, 'label' => Text::plain_text( Account::money( (int) $amount * 100, $currency ) ) ),
					(array) $top['amounts']
				),
				'min'       => (string) $top['min'],
				'range'     => Text::plain_text(
					sprintf(
						/* translators: 1: smallest amount, 2: largest amount, with currency. */
						__( '%1$s to %2$s, all of it goes to your balance. No VAT on top-ups; VAT is on your usage invoices.', 'beltoft-services' ),
						Account::money( (int) $top['min'] * 100, $currency ),
						Account::money( (int) $top['max'] * 100, $currency )
					)
				),
			),
			'history'  => $history,
			'forms'    => array(
				'url'          => Page::url(),
				'topup_nonce'  => wp_create_nonce( TopUp::NONCE ),
				'topup_action' => TopUp::ACTION,
				'code_nonce'   => wp_create_nonce( Attach::NONCE ),
				'code_action'  => Attach::ACTION,
			),
		);
	}
}

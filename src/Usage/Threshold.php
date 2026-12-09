<?php
/**
 * Billing a usage account early, when its unbilled usage passes a threshold.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage;

use BeltoftServices\Billing\Subscriptions;
use BeltoftServices\Alerts;
use BeltoftServices\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce Subscriptions' early renewal does not fit: wcs_can_user_renew_early() refuses a subscription
 * with a total of 0 (the usage account is one), and the early renewal is a cart the customer pays. So the
 * renewal order is made by the same function a scheduled renewal uses (wcs_create_renewal_order(), which runs
 * our line builder and claims the rows) and charged through the gateway hook a scheduled payment uses
 * (Billing\Subscriptions::charge_now()). The subscription's dates and
 * status are not touched; a payment that fails puts it on hold like any failed renewal. Runs after the hourly meter.
 * The rows are claimed by the order, so the next run finds nothing until more usage has accrued.
 */
final class Threshold {

	public const META_HOLD = '_beltoft_services_usage_early_hold';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( Meter::HOOK, array( __CLASS__, 'run' ), 20 );
	}

	/**
	 * The threshold for an account, in the account's currency. Null when that currency has no amount for it: no early bill.
	 *
	 * @param \WC_Subscription $account Account.
	 */
	public static function for_account( \WC_Subscription $account ): ?float {
		$value = Currency::amount( Trusted::established( (int) $account->get_customer_id(), $account ) ? 'usage_threshold' : 'usage_threshold_new', (string) $account->get_currency() );

		return null === $value ? null : (float) $value;
	}

	/**
	 * Checks every customer with unbilled usage.
	 *
	 * @return int Early renewals made.
	 */
	public static function run(): int {
		$made = 0;

		foreach ( Ledger::open_users() as $user_id ) {
			// One account that breaks must not stop the early bills of the others.
			try {
				$account = Account::for_user( $user_id, array( 'active' ) );

				if ( $account && self::check( $account ) ) {
					++$made;
				}
			} catch ( \Throwable $e ) {
				\BeltoftServices\Alerts::notify(
					/* translators: %d: customer id */
					sprintf( __( 'Early usage bill failed for customer %d', 'beltoft-services' ), (int) $user_id ),
					array( sprintf( 'The early bill check of customer %1$d threw %2$s in %3$s line %4$d. The other customers were checked.', (int) $user_id, get_class( $e ), basename( $e->getFile() ), $e->getLine() ) ),
					null,
					'beltoft_services_usage_early_failed_' . (int) $user_id
				);
			}
		}

		return $made;
	}

	/**
	 * Bills one account early when its usage has reached its threshold.
	 *
	 * @param \WC_Subscription $account Account.
	 * @return bool Whether an order was made.
	 */
	public static function check( \WC_Subscription $account ): bool {
		// No card that can be charged (none, or its token is gone or expired): no early bill; the monthly renewal handles it.
		if ( ! Account::card_usable( $account ) ) {
			return false;
		}

		// An invoice that still waits for its payment is not piled on.
		$last = $account->get_last_order( 'all', 'renewal' );

		if ( $last instanceof \WC_Order && $last->needs_payment() ) {
			return false;
		}

		$accrued = Renewal::statement( Ledger::unbilled( (int) $account->get_customer_id(), Ledger::hour( time() ), (string) $account->get_currency() ) )['total'];

		if ( $accrued <= 0 ) {
			return false;
		}

		$threshold = self::for_account( $account );

		// A currency with no threshold amount gets no early bill; the monthly renewal still bills the usage.
		if ( null === $threshold ) {
			$currency = (string) $account->get_currency();

			Alerts::notify(
				/* translators: %s: currency code */
				sprintf( __( 'No early bill threshold for %s', 'beltoft-services' ), $currency ),
				array( sprintf( 'The settings usage_threshold and usage_threshold_new have no amount in %s, so usage in that currency is billed at the monthly renewal only.', $currency ) ),
				null,
				'beltoft_services_usage_threshold_' . strtolower( $currency )
			);

			return false;
		}

		if ( $accrued < $threshold ) {
			return false;
		}

		// An early bill was just dropped for being under the minimum: not tried again for a day.
		if ( (int) $account->get_meta( self::META_HOLD ) > time() - DAY_IN_SECONDS ) {
			return false;
		}

		Renewal::$early = true;

		try {
			// The order is made in the account's currency whatever the job runs in; with no such currency nothing is billed.
			list( $ok, $order ) = Currency::with( (string) $account->get_currency(), static fn() => wcs_create_renewal_order( $account ) );
		} finally {
			// A throw must not leave the flag set for the rest of the request.
			Renewal::$early = false;
		}

		if ( ! $ok ) {
			$currency = (string) $account->get_currency();

			Alerts::notify(
				/* translators: %s: currency code */
				sprintf( __( 'Early bill not made in %s', 'beltoft-services' ), $currency ),
				array( sprintf( 'The early bill of account %1$d could not be made in %2$s: that currency could not be put in force. Nothing was billed.', $account->get_id(), $currency ) ),
				null,
				'beltoft_services_usage_early_currency_' . strtolower( $currency )
			);

			return false;
		}

		if ( is_wp_error( $order ) || ! $order instanceof \WC_Order ) {
			return false;
		}

		// Under the minimum for the card: nothing is billed early; the rows stay for the monthly renewal.
		if ( '' !== (string) $order->get_meta( Minimum::META_ORDER ) ) {
			$order->delete( true );
			$account->update_meta_data( self::META_HOLD, (string) time() );
			$account->save();

			return false;
		}

		// No usage lines (another order took the rows in the same moment): no empty paid order is left behind.
		if ( '' === (string) $order->get_meta( Renewal::META_LINES ) ) {
			$order->delete( true );

			return false;
		}

		// A scheduled renewal sets the payment method the same way (WC_Subscriptions_Manager::process_renewal()).
		$order->set_payment_method( $account->get_payment_method() );
		$order->update_meta_data( Renewal::META_EARLY, 'yes' );
		$order->save();
		$order->add_order_note( __( 'Usage billed early: the unbilled usage reached the threshold.', 'beltoft-services' ) );

		if ( $order->get_total() > 0 && $order->get_payment_method() ) {
			Subscriptions::charge_now( $order );
		} elseif ( 0.0 === (float) $order->get_total() ) {
			$order->payment_complete();
		}

		return true;
	}
}

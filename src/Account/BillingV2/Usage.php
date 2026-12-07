<?php
/**
 * Billing in the v2 dashboard: the pay as you go usage of this month.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\OverviewData;
use BeltoftServices\Account\SubscriptionPages;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\GiftCredit\GiftCredit;
use BeltoftServices\Resource;
use BeltoftServices\Usage\Account;
use BeltoftServices\Usage\Estimate;

defined( 'ABSPATH' ) || exit;

/**
 * The same estimate the classic card (UsageView) draws, with its figures formatted by Estimate::money() and the display (including VAT or not)
 * of Estimate itself: nothing is added up here. It changes by the hour, so it is read on every request and never cached.
 */
final class Usage {

	/**
	 * The usage block of the customer, or null without a pay as you go account (or without a running estimate).
	 *
	 * @param int  $user_id Customer.
	 * @param bool $full    The block of the account's own page (with the services), not the card of the list.
	 * @return array<string, mixed>|null
	 */
	public static function block( int $user_id, bool $full ): ?array {
		$estimate = Estimate::for_user( $user_id );
		$account  = $estimate ? Account::for_user( $user_id ) : null;

		if ( ! $estimate || ! $account ) {
			return null;
		}

		$currency = (string) $estimate['currency'];
		$total    = Estimate::money( Estimate::shown_total( $estimate ), $currency );
		$next     = (int) $estimate['next'] > 0 ? wp_date( (string) get_option( 'date_format' ), (int) $estimate['next'] ) : '';
		$credit   = GiftCredit::balance( $user_id, $currency );
		$notes    = array();
		$rows     = array();
		$has      = ! empty( $estimate['resources'] );

		if ( $has ) {
			$money = rtrim( $total, '.' );

			if ( ! $full ) {
				$notes[] = '' !== $next
					/* translators: 1: amount so far this month, 2: date of the next usage invoice. */
					? sprintf( __( 'This month\'s usage: %1$s. Next invoice %2$s.', 'beltoft-services' ), $money, $next )
					/* translators: %s: amount so far this month. */
					: sprintf( __( 'This month\'s usage: %s.', 'beltoft-services' ), $money );
			}
		}

		if ( $credit > 0 ) {
			/* translators: %s: amount. */
			$notes[] = sprintf( __( 'Account credit %s is used first.', 'beltoft-services' ), Estimate::money( $credit / 100, $currency ) );
		}

		if ( $full && '' !== $next ) {
			/* translators: %s: date */
			$notes[] = sprintf( __( 'Next usage invoice %s.', 'beltoft-services' ), $next );
		}

		if ( $full && ! empty( $estimate['carried'] ) && (float) $estimate['carried'] > 0 && ! empty( $estimate['minimum'] ) ) {
			$notes[] = sprintf(
				/* translators: 1: amount carried, 2: minimum amount. */
				__( 'Carried to next month: %1$s (under the %2$s minimum)', 'beltoft-services' ),
				Estimate::money( (float) $estimate['carried'], $currency ),
				Estimate::money( (float) $estimate['minimum'], $currency )
			);
		}

		if ( $full && $has ) {
			foreach ( (array) $estimate['resources'] as $id => $resource ) {
				$found = Resource::find( (int) $id );
				// A service deleted this month still has hours on the bill, but its page is gone: plain text, no link.
				$url = $found && $found->is_live() ? OverviewData::follow_url( (array) $found->license() ) : '';

				foreach ( (array) $resource['lines'] as $line ) {
					$rows[] = array(
						'name'   => Text::plain_text( (string) ( $line['subject'] ?? $resource['label'] ) ),
						'hours'  => (string) (int) $line['hours'],
						'amount' => Estimate::money( Estimate::shown_line( (float) $line['charge'] ), $currency ),
						'capped' => ! empty( $line['capped'] ),
						'url'    => $url,
					);
				}
			}
		}

		return array(
			'state' => Text::plain_text( wcs_get_subscription_status_name( $account->get_status() ) ),
			'tone'  => SubscriptionPages::tone( $account->get_status() ),
			'route' => 'billing/subscriptions/' . $account->get_id(),
			'empty' => ! $has,
			'total' => Text::plain_text( $total ),
			'incl'  => Estimate::incl() ? __( 'so far this month, incl. VAT (estimate)', 'beltoft-services' ) : __( 'so far this month, excl. VAT (estimate)', 'beltoft-services' ),
			'rows'  => $rows,
			'notes' => array_map( array( Text::class, 'plain_text' ), $notes ),
			'full'  => $full,
		);
	}
}

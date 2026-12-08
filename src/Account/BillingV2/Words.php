<?php
/**
 * The words of the Billing area of the v2 dashboard (data.t).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\V2\Text;

defined( 'ABSPATH' ) || exit;

/**
 * The classic pages' own sentences, in the page language: the scripts read them as t.<key>. Almost every one is a string of
 * WooCommerce, WooCommerce Subscriptions or the classic Billing pages, so the Danish exists already. The keys start with b where a
 * shared word of the dashboard has the same plain name (status, actions, price, usage).
 */
final class Words {

	/**
	 * The shared words of the dashboard and this area's.
	 *
	 * @return array<string, string>
	 */
	public static function data(): array {
		return Text::common() + self::words();
	}

	/**
	 * This area's words only.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		// phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- The sentences of WooCommerce and WooCommerce Subscriptions, which the classic pages print.
		return array(
			'bSections'        => __( 'Billing sections', 'beltoft-services' ),
			'bNoPane'          => __( 'This page is in the current My Account.', 'beltoft-services' ),
			// No way into the classic page on the account address ('' = no button, the script leaves it out).
			'bOpenClassic'     => \BeltoftServices\Account\V2\Takeover::on() ? '' : __( 'Open the current page', 'beltoft-services' ),
			'bOrder'           => __( 'Order', 'woocommerce' ),
			'bDate'            => __( 'Date', 'woocommerce' ),
			'bStatus'          => __( 'Status', 'woocommerce' ),
			'bTotal'           => _x( 'Total', 'table heading', 'woocommerce-subscriptions' ),
			'bProduct'         => __( 'Product', 'woocommerce' ),
			'bView'            => __( 'View', 'woocommerce' ),
			'bPay'             => __( 'Pay', 'woocommerce' ),
			'bSubscription'    => __( 'Subscription', 'woocommerce-subscriptions' ),
			'bNextPayment'     => _x( 'Next payment', 'table heading', 'woocommerce-subscriptions' ),
			'bNoSubs'          => __( 'You have no active subscriptions.', 'woocommerce-subscriptions' ),
			'bNoOrders'        => __( 'No order has been made yet.', 'woocommerce' ),
			'bUnread'          => __( 'We could not read the answer. The page now shows the current state.', 'beltoft-services' ),
			'bPrevious'        => __( 'Previous', 'woocommerce' ),
			'bNext'            => __( 'Next', 'woocommerce' ),
			/* translators: %d: number of ended subscriptions. */
			'bEnded'           => __( 'Ended subscriptions (%d)', 'beltoft-services' ),
			'bBack'            => __( 'Billing', 'beltoft-services' ),
			'bBackSubs'        => __( 'Subscriptions', 'beltoft-services' ),
			'bBackOrders'      => __( 'Orders and invoices', 'beltoft-services' ),
			/* translators: %s: subscription number. */
			'bSubTitle'        => __( 'Subscription #%s', 'beltoft-services' ),
			/* translators: %s: order number. */
			'bOrderTitle'      => __( 'Order #%s', 'woocommerce' ),
			'bSubTotals'       => __( 'Subscription totals', 'woocommerce-subscriptions' ),
			'bOrderDetails'    => __( 'Order details', 'woocommerce' ),
			'bSubUpdates'      => __( 'Subscription updates', 'woocommerce-subscriptions' ),
			'bOrderUpdates'    => __( 'Order updates', 'woocommerce' ),
			'bRelatedOrders'   => __( 'Related orders', 'woocommerce-subscriptions' ),
			'bRelatedSubs'     => __( 'Related subscriptions', 'woocommerce-subscriptions' ),
			'bBilling'         => __( 'Billing address', 'woocommerce' ),
			'bShipping'        => __( 'Shipping address', 'woocommerce' ),
			'bAutoRenew'       => __( 'Auto renew', 'woocommerce-subscriptions' ),
			'bOn'              => __( 'On', 'beltoft-services' ),
			'bOff'             => __( 'Off', 'beltoft-services' ),
			'bPayment'         => __( 'Payment', 'woocommerce-subscriptions' ),
			'bActions'         => __( 'Actions', 'woocommerce-subscriptions' ),
			'bCancel'          => _x( 'Cancel', 'an action on a subscription', 'woocommerce-subscriptions' ),
			'bCancelAsk'       => __( 'Cancel this subscription?', 'beltoft-services' ),
			'bRemoveAsk'       => __( 'Are you sure you want to remove this item from your subscription?', 'woocommerce-subscriptions' ),
			'bRemove'          => __( 'Remove', 'beltoft-services' ),
			'bOrderCancelAsk'  => __( 'Cancel this order?', 'beltoft-services' ),
			'bInvoices'        => __( 'Invoices', 'odoowoo-invoices' ),
			'bDownloadInvoice' => __( 'Download invoice', 'odoowoo-invoices' ),
			/* translators: %s: date. */
			'bEndedOn'         => __( 'This subscription ended on %s.', 'beltoft-services' ),
			'bEndedPlain'      => __( 'This subscription has ended.', 'beltoft-services' ),
			'bPaygNote'        => __( 'Servers and other services billed by the hour are invoiced here once a month. The amount depends on use.', 'beltoft-services' ),
			'bPaygTitle'       => __( 'Pay as you go', 'beltoft-services' ),
			'bSeeUsage'        => __( 'See usage', 'beltoft-services' ),
			'bUsageTitle'      => __( 'Usage this month', 'beltoft-services' ),
			'bNoUsage'         => __( 'No usage so far this month.', 'beltoft-services' ),
			'bService'         => __( 'Service', 'beltoft-services' ),
			'bHours'           => __( 'Hours', 'beltoft-services' ),
			'bAmount'          => __( 'Amount', 'beltoft-services' ),
			'bCapped'          => __( 'capped', 'beltoft-services' ),
			'bAddMethod'       => __( 'Add payment method', 'woocommerce' ),
			'bNoMethods'       => __( 'No saved methods found.', 'woocommerce' ),
			'bMethod'          => __( 'Method', 'woocommerce' ),
			'bExpires'         => __( 'Expires', 'woocommerce' ),
			'bDefault'         => __( 'Default', 'woocommerce' ),
			'bMakeDefault'     => __( 'Make default', 'woocommerce' ),
			'bDelete'          => __( 'Delete', 'woocommerce' ),
			'bDeleteAsk'       => __( 'Delete this payment method?', 'beltoft-services' ),
			'bInUse'           => __( 'In use', 'beltoft-services' ),
			'bAddressIntro'    => __( 'The following addresses will be used on the checkout page by default.', 'woocommerce' ),
			'bNoAddress'       => __( 'You have not set up this type of address yet.', 'woocommerce' ),
			'bEdit'            => __( 'Edit', 'woocommerce' ),
			'bAdd'             => __( 'Add', 'woocommerce' ),
			'bSaveAddress'     => __( 'Save address', 'woocommerce' ),
			'bAddressSaved'    => __( 'Address changed successfully.', 'woocommerce' ),
			'bChoose'          => html_entity_decode( __( 'Select an option&hellip;', 'woocommerce' ), ENT_QUOTES, 'UTF-8' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own text, translated by its language file.
			'bBalance'         => __( 'Balance', 'beltoft-services' ),
			'bPaidCredit'      => __( 'Paid credit', 'beltoft-services' ),
			'bFreeCredit'      => __( 'Free credit', 'beltoft-services' ),
			'bFreeNote'        => __( 'Free credit pays for pay as you go usage and for the services marked for it. Paid credit pays for anything.', 'beltoft-services' ),
			'bTopUp'           => __( 'Top up', 'beltoft-services' ),
			'bOther'           => __( 'Other', 'beltoft-services' ),
			'bOtherAmount'     => __( 'Other amount', 'beltoft-services' ),
			'bCheckout'        => __( 'Continue to checkout', 'beltoft-services' ),
			'bNoTopUp'         => __( 'Top-ups are not available in your currency.', 'beltoft-services' ),
			'bHaveCode'        => __( 'Have a code?', 'beltoft-services' ),
			'bCode'            => __( 'Code', 'beltoft-services' ),
			'bAddCode'         => __( 'Add to my credit', 'beltoft-services' ),
			'bCodeNote'        => __( 'A code adds its amount to your credit. You can also type it in the coupon field at checkout.', 'beltoft-services' ),
			'bHistory'         => __( 'History', 'beltoft-services' ),
			'bHistoryEmpty'    => __( 'Nothing yet. Top-ups and credit used on orders show here.', 'beltoft-services' ),
			'bWhat'            => __( 'What', 'beltoft-services' ),
			'bReserveUsage'    => __( 'Server and database usage so far this month (estimate)', 'beltoft-services' ),
			'bReserveLeft'     => __( "Left after this month's usage", 'beltoft-services' ),
			'bReserveNote'     => __( 'Usage is counted including VAT, as on the invoice. This is an estimate: nothing is taken from your balance until the invoice is paid.', 'beltoft-services' ),
			'bReserveCarried'  => __( 'This usage is under the minimum and is carried to next month, so no credit is used on it yet.', 'beltoft-services' ),
			/* translators: %s: amount. */
			'bReserveRest'     => __( 'Your usage is more than your balance. The rest, %s, is charged to your card.', 'beltoft-services' ),
		);
		// phpcs:enable
	}

	/**
	 * The words of the area's list pages that are not in the data (the shell and the frame read them).
	 *
	 * @return array<string, string>
	 */
	public static function shell(): array {
		return array(
			'billing'        => __( 'Billing', 'beltoft-services' ),
			'billing_subs'   => __( 'Subscriptions', 'beltoft-services' ),
			'billing_orders' => __( 'Orders and invoices', 'beltoft-services' ),
			'billing_methods' => __( 'Payment methods', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own tab name.
		);
	}
}

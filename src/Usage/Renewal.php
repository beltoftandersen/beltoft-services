<?php
/**
 * The usage account's renewal order: one line per resource and item for the closed period.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage;

use BeltoftServices\Alerts;
use BeltoftServices\Currency;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce Subscriptions creates the renewal order of the usage account (wcs_create_renewal_order()) and
 * runs the filter `wcs_renewal_order_created`. This class adds one fee line per resource, item and month to
 * the order, next to the account's 0 line (name, hours x rate, capped at the monthly cap), recalculates taxes and
 * totals and claims the ledger rows for the order. WooCommerce Subscriptions then charges get_total()
 * through the gateway. With no unbilled rows the 0 renewal stays as it is. Rows an order holds are never
 * billed again; a cancelled order gives them back.
 */
final class Renewal {

	public const META_LINES  = '_beltoft_services_usage_lines';
	public const META_BILLED = '_beltoft_services_usage_billed';
	public const META_PERIOD = '_beltoft_services_usage_period';
	public const META_EARLY  = '_beltoft_services_usage_early';

	/**
	 * Order meta: the ids of the ledger rows an order gave back (comma separated). An order that can be paid again takes them back.
	 */
	public const META_RELEASED = '_beltoft_services_usage_released';

	/**
	 * Set by Threshold while it builds an early bill (a carried one is then dropped, see Minimum).
	 *
	 * @var bool
	 */
	public static $early = false;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'wcs_renewal_order_created', array( __CLASS__, 'filter' ), 20, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'cancelled' ) );
		// An unpaid invoice that is trashed or deleted gives its rows back too (orders table, and the posts table of an older shop).
		add_action( 'woocommerce_before_trash_order', array( __CLASS__, 'removed' ) );
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'removed' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'removed_post' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'removed_post' ) );
		// An invoice that gave its rows back and can be paid again (opened again, restored, a late payment) takes them back.
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'reopened' ), 10, 3 );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'restored' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'restored_post' ) );
		add_filter( 'beltoft_services_order_cancel_refused', array( __CLASS__, 'refuse_cancel' ), 10, 2 );
	}

	/**
	 * A usage invoice is not cancelled through the dashboard or the MCP tools.
	 *
	 * @param mixed $refuse Answer so far.
	 * @param mixed $order  Order.
	 * @return mixed
	 */
	public static function refuse_cancel( $refuse, $order = null ) {
		return $refuse || ( $order instanceof \WC_Order && '' !== (string) $order->get_meta( self::META_LINES ) );
	}

	/**
	 * The statement of ledger rows: one entry per resource, item and UTC month. The cap is the most one
	 * resource's item costs in a month (the largest hourly amount x 730), less what earlier orders took
	 * in that month.
	 *
	 * @param array<int, array<string, mixed>> $rows   Ledger rows.
	 * @param int                              $except An order whose rows do not count as billed before.
	 * @return array{lines: array<int, array<string, mixed>>, total: float}
	 */
	public static function statement( array $rows, int $except = 0 ): array {
		$groups = array();

		foreach ( $rows as $row ) {
			$start = (int) strtotime( gmdate( 'Y-m-01 00:00:00', (int) strtotime( $row['hour_bucket'] . ' UTC' ) ) . ' UTC' );
			$cur   = Currency::of_row( $row );
			// A group is one currency: rows of two currencies are never added into one line or one cap.
			$key   = $row['resource_id'] . '|' . $row['item'] . '|' . $start . '|' . $cur;

			$groups[ $key ]['currency']    = $cur;
			$groups[ $key ]['resource_id'] = (int) $row['resource_id'];
			$groups[ $key ]['item']        = (string) $row['item'];
			$groups[ $key ]['unit']        = (string) $row['unit'];
			// Rows of one month with another quantity or rate (a resized disk, a price change) make the line a mixed one.
			$groups[ $key ]['mixed']       = ( $groups[ $key ]['mixed'] ?? false ) || ( isset( $groups[ $key ]['rate'] ) && ( abs( $groups[ $key ]['rate'] - (float) $row['rate'] ) > 1e-12 || abs( $groups[ $key ]['quantity'] - (float) $row['quantity'] ) > 1e-12 ) );
			$groups[ $key ]['quantity']    = (float) $row['quantity'];
			$groups[ $key ]['rate']        = (float) $row['rate'];
			$groups[ $key ]['month']       = $start;
			$groups[ $key ]['hours']       = ( $groups[ $key ]['hours'] ?? 0 ) + 1;
			$groups[ $key ]['units']       = ( $groups[ $key ]['units'] ?? 0.0 ) + (float) $row['quantity'];
			$groups[ $key ]['raw']         = ( $groups[ $key ]['raw'] ?? 0.0 ) + (float) $row['quantity'] * (float) $row['rate'];
			$groups[ $key ]['peak']        = max( $groups[ $key ]['peak'] ?? 0.0, (float) $row['quantity'] * (float) $row['rate'] );
		}

		$lines = array();
		$total = 0.0;

		foreach ( $groups as $group ) {
			// A counted item (orders) is billed per unit: no peak cap, the line is the units of the month at their rate.
			if ( null !== Items::counted( $group['item'] ) ) {
				$raw             = round( $group['raw'], 4 );
				$group['cap']    = 0.0;
				$group['raw']    = $raw;
				$group['charge'] = round( $raw, 2 );
				$group['capped'] = false;
				$group['counted'] = true;
				$lines[]         = $group;
				$total          += $group['charge'];
				continue;
			}

			$end    = (int) strtotime( gmdate( 'Y-m-01 00:00:00', $group['month'] + 32 * DAY_IN_SECONDS ) . ' UTC' );
			// The cap follows the month's peak, also of the rows earlier orders billed (a later price cut does not lower it).
			$cap    = round( max( $group['peak'], Ledger::billed_peak( $group['resource_id'], $group['item'], $group['month'], $end, $except, $group['currency'] ) ) * Rates::HOURS, 2 );
			$prior  = min( $cap, Ledger::billed( $group['resource_id'], $group['item'], $group['month'], $end, $except, $group['currency'] ) );
			$room   = max( 0.0, $cap - $prior );
			$raw    = round( $group['raw'], 4 );
			$charge = round( min( $raw, $room ), 2 );

			$group['cap']    = $cap;
			$group['raw']    = $raw;
			$group['charge'] = $charge;
			// Capped when the cap took at least a cent off, not when only the rounding to cents did.
			$group['capped'] = round( $raw, 2 ) > $charge;
			$lines[]         = $group;
			$total          += $charge;
		}

		return array(
			'lines' => $lines,
			'total' => round( $total, 2 ),
		);
	}

	/**
	 * What a resource is called on an invoice: the customer's server name, else the product name.
	 *
	 * @param int $resource_id Activation id.
	 */
	public static function label( int $resource_id ): string {
		$resource = Resource::find( $resource_id );

		if ( ! $resource ) {
			return '#' . $resource_id;
		}

		$name    = (string) $resource->get( 'server_name' );
		$product = wc_get_product( (int) ( $resource->license()['product_id'] ?? 0 ) );

		// An app licence and an extra disk are shown with their server: the driver says how.
		$own = Items::driver_of( $resource ) ?? null;
		$text = null === $own ? null : $own->usage_label( $resource );

		if ( null !== $text ) {
			return $text;
		}

		// A server without a name of its own is called as on its page: vm-<first 8 characters of the uuid>.
		if ( '' === $name && '' !== (string) $resource->get( 'uuid' ) ) {
			$name = 'vm-' . substr( (string) $resource->get( 'uuid' ), 0, 8 );
		}

		if ( '' !== $name ) {
			return $name;
		}

		return $product ? $product->get_name() : '#' . $resource_id;
	}

	/**
	 * The words for an item on an invoice.
	 *
	 * @param string $item Item.
	 */
	public static function item_label( string $item ): string {
		$counted = Items::counted( $item );

		if ( null !== $counted ) {
			return Items::title( $counted );
		}

		return Items::words( $item, 'label' );
	}

	/**
	 * A billed quantity for the customer: up to four decimals, no trailing zeros, in the site's number format.
	 *
	 * @param float $quantity Quantity.
	 */
	private static function quantity_text( float $quantity ): string {
		$plain    = rtrim( rtrim( number_format( $quantity, 4, '.', '' ), '0' ), '.' );
		$position = strpos( $plain, '.' );

		return number_format_i18n( $quantity, false === $position ? 0 : strlen( $plain ) - $position - 1 );
	}

	/**
	 * "1 hour", "600 hours": the count in the site's number format, the word by plural form.
	 *
	 * @param int $hours Hours.
	 */
	private static function hours_text( int $hours ): string {
		/* translators: %s: number of hours. */
		return sprintf( _n( '%s hour', '%s hours', $hours, 'beltoft-services' ), number_format_i18n( $hours ) );
	}

	/**
	 * The name of a billing unit, translated, for "per %s and hour".
	 *
	 * @param string $unit Unit as stored (hour, GB, pack).
	 */
	private static function unit_name( string $unit ): string {
		switch ( $unit ) {
			case 'hour':
				return __( 'hour', 'beltoft-services' );
			case 'GB':
				return _x( 'GB', 'unit symbol for gigabyte', 'beltoft-services' );
			case 'pack':
				return _x( 'pack', 'unit name, singular, as in "per pack and hour"', 'beltoft-services' );
		}

		return $unit;
	}

	/**
	 * The quantity of a line as a note: " (2.5 GB)", " (2 packs)", empty for hours.
	 *
	 * @param float  $quantity Quantity.
	 * @param string $unit     Unit as stored.
	 */
	private static function quantity_note( float $quantity, string $unit ): string {
		if ( 'hour' === $unit ) {
			return '';
		}

		$text = self::quantity_text( $quantity );

		if ( 'pack' === $unit ) {
			$count = floor( $quantity ) === $quantity ? (int) $quantity : 2;

			/* translators: %s: number of snapshot packs. */
			return ' (' . sprintf( _n( '%s pack', '%s packs', $count, 'beltoft-services' ), $text ) . ')';
		}

		return ' (' . sprintf( /* translators: 1: quantity, 2: unit symbol (GB). */ _x( '%1$s %2$s', 'quantity with unit', 'beltoft-services' ), $text, self::unit_name( $unit ) ) . ')';
	}

	/**
	 * Adds the usage lines of a statement to an order as fee lines, written in the order's language (setting usage_order_language_meta)
	 * and with the order's currency in force, so amounts read as the customer's currency does ("0,0397 kr."). Public for a test order.
	 *
	 * @param \WC_Order            $order     Order.
	 * @param array<string, mixed> $statement statement().
	 * @param string               $currency  Order currency.
	 */
	public static function add_lines( \WC_Order $order, array $statement, string $currency ): void {
		$write = static function () use ( $currency, $order, $statement ): void {
			self::write_lines( $order, $statement, $currency );
		};
		$run   = static function () use ( $order, $write ): void {
			\BeltoftServices\OrderLanguage::run( $order, $write );
		};

		// With no way to put the order's currency in force the lines are still written, in the site's number format.
		if ( ! Currency::with( $currency, $run )[0] ) {
			$run();
		}
	}

	/**
	 * Writes the fee lines of a statement onto an order.
	 *
	 * @param \WC_Order            $order     Order.
	 * @param array<string, mixed> $statement statement().
	 * @param string               $currency  Order currency.
	 */
	private static function write_lines( \WC_Order $order, array $statement, string $currency ): void {
		foreach ( $statement['lines'] as $line ) {
			if ( ! empty( $line['counted'] ) ) {
				self::write_counted_line( $order, $line, $currency );
				continue;
			}

			$fee = new \WC_Order_Item_Fee();
			$qty   = self::quantity_note( (float) $line['quantity'], (string) $line['unit'] );
			$hours = self::hours_text( (int) $line['hours'] );
			$subject = self::invoice_title( (string) $line['item'], (int) $line['resource_id'], (float) $line['quantity'], (string) $line['unit'] );
			$month   = wp_date( 'F Y', (int) $line['month'], new \DateTimeZone( 'UTC' ) );
			// The price of one hour of the whole item (a 100 GB disk, two snapshot packs), so the invoice reads hours x price per hour.
			// A month whose rows differ (a resized disk, a price change) shows the average price of an hour, so hours x price is the charge.
			$hourly  = ! empty( $line['mixed'] ) ? (float) $line['raw'] / max( 1, (int) $line['hours'] ) : (float) $line['rate'] * (float) $line['quantity'];
			$rate    = Rates::money( $hourly, 4, $currency );
			// The name is what the accounting system prints: the title and month, then the hours and the rate on a line of its own. The
			// amount stays the one charged, so the invoice there matches this order to the cent.
			$fee->set_name(
				sprintf(
					/* translators: 1: product and plan with the server ("VPS hosting Performance (web1)"), 2: month and year, 3: number of hours with the word ("600 hours"), 4: rate with currency, 5: unit, 6: cap note. */
					__( "%1\$s\n%2\$s: %3\$s at %4\$s per %5\$s%6\$s", 'beltoft-services' ),
					$subject,
					$month,
					$hours,
					$rate,
					self::unit_name( 'hour' ),
					$line['capped'] ? sprintf( /* translators: %s: amount with currency. */ __( ', capped at %s per month', 'beltoft-services' ), Rates::money( (float) $line['cap'], 2, $currency ) ) : ''
				)
			);
			// For an accounting system that prints hours and the price per hour as columns: the hours and the price of one hour (a
			// capped month: the charge spread over its hours, so hours x price is the charge).
			$hours_n = max( 1, (int) $line['hours'] );
			$fee->add_meta_data( '_beltoft_services_usage_price', (string) round( $line['capped'] ? (float) $line['charge'] / $hours_n : $hourly, 6 ), true );
			// What the invoice views show as name and detail (InvoiceView), so they need not take the long name apart.
			$fee->add_meta_data( InvoiceView::META_NAME, $subject, true );
			$fee->add_meta_data(
				InvoiceView::META_DETAIL,
				sprintf(
					/* translators: 1: month and year, 2: number of hours with the word ("600 hours"), 3: quantity note (" (2.5 GB)" or empty), 4: rate with currency, 5: unit, 6: cap note. */
					__( '%1$s: %2$s%3$s at %4$s per %5$s%6$s', 'beltoft-services' ),
					$month,
					$hours,
					$qty,
					$rate,
					self::unit_name( 'hour' ),
					$line['capped'] ? sprintf( /* translators: %s: amount with currency. */ __( ', capped at %s', 'beltoft-services' ), Rates::money( (float) $line['cap'], 2, $currency ) ) : ''
				),
				true
			);
			$fee->set_total( (string) $line['charge'] );
			$fee->set_tax_status( 'taxable' );
			$fee->set_tax_class( '' );
			$fee->add_meta_data( '_beltoft_services_usage_resource', $line['resource_id'], true );
			$fee->add_meta_data( '_beltoft_services_usage_item', $line['item'], true );
			$fee->add_meta_data( '_beltoft_services_usage_hours', $line['hours'], true );
			$order->add_item( $fee );
		}
	}

	/**
	 * One fee line of a counted item: the units of a month in one price step.
	 *
	 * @param \WC_Order            $order    Order.
	 * @param array<string, mixed> $line     Statement line.
	 * @param string               $currency Order currency.
	 */
	private static function write_counted_line( \WC_Order $order, array $line, string $currency ): void {
		$def     = Items::counted( (string) $line['item'] );
		$units   = (float) $line['units'];
		$rate    = Rates::money( (float) $line['rate'], 4, $currency );
		$month   = wp_date( 'F Y', (int) $line['month'], new \DateTimeZone( 'UTC' ) );
		$subject = sprintf( /* translators: 1: what is counted with its step ("Orders processed, step 2"), 2: service name. */ _x( '%1$s (%2$s)', 'usage invoice line title', 'beltoft-services' ), Items::title( $def ), self::reference( (int) $line['resource_id'] ) );
		$detail  = sprintf(
			/* translators: 1: month and year, 2: number of units with the word ("380 orders"), 3: price of one unit with currency. */
			__( '%1$s: %2$s at %3$s each', 'beltoft-services' ),
			$month,
			Items::units_text( $def, $units ),
			$rate
		);
		$fee     = new \WC_Order_Item_Fee();

		$fee->set_name( $subject . "\n" . $detail );
		$fee->add_meta_data( '_beltoft_services_usage_price', (string) round( (float) $line['rate'], 6 ), true );
		$fee->add_meta_data( InvoiceView::META_NAME, $subject, true );
		$fee->add_meta_data( InvoiceView::META_DETAIL, $detail, true );
		$fee->set_total( (string) $line['charge'] );
		$fee->set_tax_status( 'taxable' );
		$fee->set_tax_class( '' );
		$fee->add_meta_data( '_beltoft_services_usage_resource', $line['resource_id'], true );
		$fee->add_meta_data( '_beltoft_services_usage_item', $line['item'], true );
		$fee->add_meta_data( '_beltoft_services_usage_hours', (int) $units, true );
		$order->add_item( $fee );
	}

	/**
	 * The fixed reference of a resource on an invoice: vm-<first 8 characters of its uuid> (the server for an extra disk or an app
	 * licence), which never changes, unlike the name a customer gives a server. Without a uuid, label().
	 *
	 * @param int $resource_id Resource.
	 */
	public static function reference( int $resource_id ): string {
		$resource = Resource::find( $resource_id );

		if ( ! $resource ) {
			return '#' . $resource_id;
		}

		$own  = Items::driver_of( $resource );
		$text = null === $own ? null : $own->usage_reference( $resource );

		if ( null !== $text ) {
			return $text;
		}

		$uuid = (string) $resource->get( 'uuid' );

		return '' !== $uuid ? 'vm-' . substr( $uuid, 0, 8 ) : self::label( $resource_id );
	}

	/**
	 * The installed WordPress locale for a language value (OrderLanguage::locale_for(), kept here for callers of this class).
	 *
	 * @param string $value Language as the order keeps it.
	 */
	public static function locale_for( string $value ): string {
		return \BeltoftServices\OrderLanguage::locale_for( $value );
	}

	/**
	 * The title of a usage line on the invoice: the product and plan with the server it belongs to, "VPS hosting Performance (web1)",
	 * "Managed PostgreSQL Starter (db1)", "Backups (web1)", "Extra disk 100 GB (web1)", "Snapshot slots 2 packs (web1)".
	 *
	 * @param string $item        Item.
	 * @param int    $resource_id Resource.
	 * @param float  $quantity    Billed quantity of the unit (GB, packs; 1 for hours).
	 * @param string $unit        Unit as stored.
	 */
	public static function invoice_title( string $item, int $resource_id, float $quantity = 1.0, string $unit = 'hour' ): string {
		$label   = self::reference( $resource_id );
		$counted = Items::counted( $item );

		if ( null !== $counted ) {
			return sprintf( /* translators: 1: what is counted with its step ("Orders processed, step 2"), 2: service name. */ _x( '%1$s (%2$s)', 'usage invoice line title', 'beltoft-services' ), Items::title( $counted ), $label );
		}

		if ( Items::is_plan( $item ) ) {
			$resource  = Resource::find( $resource_id );
			$licence   = $resource ? $resource->license() : array();
			$parent    = wc_get_product( (int) ( $licence['product_id'] ?? 0 ) );
			$variation = wc_get_product( (int) ( $licence['variation_id'] ?? 0 ) );

			if ( $parent ) {
				$plan = $variation instanceof \WC_Product_Variation ? trim( (string) $variation->get_attribute( 'plan' ) ) : '';
				// The product's name in the language in force (the order's), as the site gives it (Billing\LineOptions::title()).
				$base = (string) apply_filters( 'beltoft_services_line_title', $parent->get_name(), null, $parent );
				$name = trim( $base . ( '' !== $plan ? ' ' . $plan : '' ) );

				return $label !== $parent->get_name() ? sprintf( /* translators: 1: product and plan, 2: server or database name. */ _x( '%1$s (%2$s)', 'usage invoice line title', 'beltoft-services' ), $name, $label ) : $name;
			}

			return self::line_subject( $item, $label );
		}

		$what  = Items::words( $item, 'word' ) . ( 'hour' === $unit ? '' : ' ' . trim( self::quantity_note( $quantity, $unit ), ' ()' ) );

		return sprintf( /* translators: 1: product and plan, 2: server or database name. */ _x( '%1$s (%2$s)', 'usage invoice line title', 'beltoft-services' ), $what, $label );
	}

	/**
	 * What a usage fee line is about, in words for the customer: "Server web1", "Backups for web1".
	 *
	 * @param string $item  Item.
	 * @param string $label Server or app name (label()).
	 */
	public static function line_subject( string $item, string $label ): string {
		$counted = Items::counted( $item );

		if ( null !== $counted ) {
			return sprintf( /* translators: 1: what is counted with its step ("Orders processed, step 2"), 2: service name. */ _x( '%1$s (%2$s)', 'usage invoice line title', 'beltoft-services' ), Items::title( $counted ), $label );
		}

		$subject = (string) ( Items::hourly( $item )['subject'] ?? '' );

		if ( '' !== $subject ) {
			return sprintf( $subject, $label );
		}

		/* translators: 1: item (Backups, Extra disk), 2: server name. */
		return sprintf( __( '%1$s for %2$s', 'beltoft-services' ), Items::words( $item, 'word' ), $label );
	}

	/**
	 * The renewal order of a usage account gets its usage lines.
	 *
	 * @param mixed $order        Renewal order.
	 * @param mixed $subscription Subscription.
	 * @return mixed
	 */
	public static function filter( $order, $subscription ) {
		if ( ! $order instanceof \WC_Order || ! Account::is_account( $subscription ) || '' !== (string) $order->get_meta( self::META_LINES ) || '' !== (string) $order->get_meta( Minimum::META_ORDER ) ) {
			return $order;
		}

		// An order bills the rows of its own currency only. Rows of another currency stay unbilled (and are told to the admin once).
		$currency = (string) $order->get_currency();
		$user_id  = (int) $subscription->get_customer_id();
		$before   = Ledger::hour( time() );
		$stray    = Ledger::stray( $user_id, $before, $currency );

		if ( $stray > 0 ) {
			Alerts::notify(
				/* translators: %d: customer id */
				sprintf( __( 'Usage in two currencies for customer %d', 'beltoft-services' ), $user_id ),
				array( sprintf( 'Customer %1$d has %2$d unbilled usage rows in a currency other than %3$s (order %4$d). They were left unbilled; the order bills %3$s rows only.', $user_id, $stray, $currency, (int) $order->get_id() ) ),
				null,
				'beltoft_services_usage_mixed_' . $user_id
			);
		}

		$rows = Ledger::unbilled( $user_id, $before, $currency );

		if ( ! $rows ) {
			return $order;
		}

		$claimed = Ledger::claim( array_column( $rows, 'id' ), (int) $order->get_id(), $currency );

		if ( ! $claimed ) {
			return $order;
		}

		self::stamp_language( $order, $user_id );

		$statement  = self::statement( $claimed, (int) $order->get_id() );
		// The account's 0 product line stays: WooCommerce Subscriptions builds the order-pay cart of a renewal from
		// the order's product lines, so without it a failed usage invoice cannot be paid ("Your checkout is empty").
		// The fee lines below travel into that cart with it (WCS_Cart_Renewal::maybe_add_fees()).

		self::add_lines( $order, $statement, $currency );

		$order->calculate_totals( true );

		// A month whose card amount is under the minimum is carried: the lines go, the rows wait for the next renewal.
		if ( Minimum::carries( Minimum::cents( $order->get_total() ), (int) $subscription->get_customer_id(), $currency ) ) {
			Minimum::carry( $order, $subscription, self::$early );
			$order->save();

			return $order;
		}

		Minimum::clear( $subscription );
		$order->update_meta_data( self::META_LINES, 'yes' );
		$order->update_meta_data( self::META_BILLED, (string) $statement['total'] );
		// The latest month among the lines (Unix time of its first hour), for the emails.
		$order->update_meta_data( self::META_PERIOD, (string) max( array_column( $statement['lines'], 'month' ) ) );
		// Gift cards pay after the usage lines and taxes are final: the add-on does it in its own renewal hook.
		$order->save();

		return $order;
	}

	/**
	 * Gives an order with no language the customer's (OrderLanguage::customer_locale()): the usage account is made outside a request of the
	 * customer's, so its renewal carries no language, and the language plugin then composes the email body in the site's language while
	 * the subject and heading (built through OrderLanguage::run_for_mail()) are in the customer's. Written before the lines, which are
	 * written in the order's language, and before the email.
	 *
	 * @param \WC_Order $order   Renewal order.
	 * @param int       $user_id Customer.
	 */
	private static function stamp_language( \WC_Order $order, int $user_id ): void {
		$key = trim( (string) \BeltoftServices\Settings::get( 'usage_order_language_meta' ) );

		if ( '' === $key || '' !== (string) $order->get_meta( $key ) ) {
			return;
		}

		$locale = \BeltoftServices\OrderLanguage::customer_locale( $user_id );

		if ( '' !== $locale ) {
			$order->update_meta_data( $key, strtolower( substr( $locale, 0, 2 ) ) );
		}
	}

	/**
	 * A cancelled renewal order gives its usage rows back.
	 *
	 * @param int $order_id Order.
	 */
	public static function cancelled( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( $order instanceof \WC_Order ) {
			self::give_back( $order );
		}
	}

	/**
	 * Gives the rows of a usage invoice back and remembers which they were.
	 *
	 * @param \WC_Order $order Order.
	 */
	private static function give_back( \WC_Order $order ): void {
		if ( '' === (string) $order->get_meta( self::META_LINES ) ) {
			return;
		}

		$ids = Ledger::ids_of_order( (int) $order->get_id() );

		Ledger::release( (int) $order->get_id() );
		$order->delete_meta_data( self::META_LINES );
		$order->update_meta_data( self::META_RELEASED, implode( ',', $ids ) );
		$order->save();
	}

	/**
	 * An unpaid usage invoice that is trashed or deleted gives its rows back; a paid one keeps them (paid usage is never billed again).
	 *
	 * @param mixed $order_id Order.
	 */
	public static function removed( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( $order instanceof \WC_Order && ! $order->is_paid() && ! $order->get_date_paid() ) {
			self::give_back( $order );
		}
	}

	/**
	 * The same for a shop that keeps its orders as posts. A post of another kind can share its number with an order: it is left alone.
	 *
	 * @param mixed $post_id Post.
	 */
	public static function removed_post( $post_id ): void {
		if ( 'shop_order' === get_post_type( (int) $post_id ) ) {
			self::removed( $post_id );
		}
	}

	/**
	 * An invoice that gave its rows back and leaves cancelled (opened again, or paid late) takes them back.
	 *
	 * @param mixed $order_id Order.
	 * @param mixed $from     Status before.
	 * @param mixed $to       Status now.
	 */
	public static function reopened( $order_id, $from = '', $to = '' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- action signature.
		if ( ! in_array( (string) $to, array( 'cancelled', 'trash' ), true ) ) {
			self::restored( $order_id );
		}
	}

	/**
	 * Takes back the rows an order gave away. Rows that another order billed in the meantime stay there, and the admin is told:
	 * this order still charges for them.
	 *
	 * @param mixed $order_id Order.
	 */
	public static function restored( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( ! $order instanceof \WC_Order || '' === (string) $order->get_meta( self::META_RELEASED ) || in_array( $order->get_status(), array( 'cancelled', 'trash' ), true ) ) {
			return;
		}

		$ids     = array_filter( array_map( 'intval', explode( ',', (string) $order->get_meta( self::META_RELEASED ) ) ) );
		$claimed = Ledger::claim( $ids, (int) $order->get_id(), (string) $order->get_currency() );

		$order->delete_meta_data( self::META_RELEASED );
		if ( $claimed ) {
			$order->update_meta_data( self::META_LINES, 'yes' );
		}
		$order->save();

		if ( count( $claimed ) < count( $ids ) ) {
			Alerts::notify(
				/* translators: %d: order id */
				sprintf( __( 'Usage may be billed twice on order %d', 'beltoft-services' ), (int) $order->get_id() ),
				array( sprintf( 'Order %1$d was cancelled or trashed, gave its %2$d usage rows back and is now open or paid again. %3$d of them were billed by another order in the meantime, and this order still charges for them. Check both orders and refund one if the customer paid twice.', (int) $order->get_id(), count( $ids ), count( $ids ) - count( $claimed ) ) ),
				null,
				'beltoft_services_usage_twice_' . (int) $order->get_id()
			);
		}
	}

	/**
	 * The same for a shop that keeps its orders as posts.
	 *
	 * @param mixed $post_id Post.
	 */
	public static function restored_post( $post_id ): void {
		if ( 'shop_order' === get_post_type( (int) $post_id ) ) {
			self::restored( $post_id );
		}
	}
}

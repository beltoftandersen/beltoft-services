<?php
/**
 * The pay-as-you-go usage ledger.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage;

use BeltoftServices\Currency;
use BeltoftServices\Proxmox\Vm\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * One row per resource, item and UTC hour (table {prefix}bs_usage). The unique key on
 * (resource_id, item, hour_bucket) makes writing idempotent. `order_id` stays NULL until a renewal
 * order bills the row. The amount of a row is quantity x rate (the rate is per unit and hour).
 */
final class Ledger {

	/**
	 * Table name.
	 */
	public static function table(): string {
		return Schema::tables()['usage'];
	}

	/**
	 * Start of the UTC hour a time falls in.
	 *
	 * @param int $time Unix time.
	 */
	public static function hour( int $time ): int {
		return $time - ( $time % HOUR_IN_SECONDS );
	}

	/**
	 * Writes one row; a row for the same resource, item and hour is left as it is.
	 *
	 * @param int    $resource_id Activation id of the resource.
	 * @param int    $user_id     Customer.
	 * @param string $item        server, backups, disk or snapshots.
	 * @param float  $quantity    Units.
	 * @param string $unit        Unit label.
	 * @param float  $rate        Price per unit and hour.
	 * @param int    $hour        Start of the hour (unix time).
	 * @param string $currency    Currency of the rate, empty for the shop's.
	 * @return bool Whether a row was added.
	 */
	public static function record( int $resource_id, int $user_id, string $item, float $quantity, string $unit, float $rate, int $hour, string $currency = '' ): bool {
		global $wpdb;

		// The currency column exists once the schema upgrade has finished; before that rows are written the old way and read as the shop's currency.
		$currency = Currency::clean( $currency );
		$has      = Schema::has_currency();
		$column = $has ? ', currency' : '';
		$value  = $has ? ', %s' : '';
		$args   = $has ? array( '' !== $currency ? $currency : Currency::base() ) : array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- own table; the column list is fixed text.
		$done = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (resource_id, user_id, item, quantity, unit, rate, hour_bucket, created$column) VALUES (%d, %d, %s, %s, %s, %s, %s, %s$value)",
				self::table(),
				$resource_id,
				$user_id,
				$item,
				number_format( $quantity, 4, '.', '' ),
				$unit,
				number_format( $rate, 8, '.', '' ),
				gmdate( 'Y-m-d H:i:s', self::hour( $hour ) ),
				gmdate( 'Y-m-d H:i:s' ),
				...$args
			)
		);

		return 1 === (int) $done;
	}

	/**
	 * One row, by its unique key, or null.
	 *
	 * @param int    $resource_id Resource.
	 * @param string $item        Item.
	 * @param int    $hour        Start of the hour (unix time).
	 * @return array<string, mixed>|null
	 */
	public static function row( int $resource_id, string $item, int $hour ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d AND item = %s AND hour_bucket = %s', self::table(), $resource_id, $item, gmdate( 'Y-m-d H:i:s', self::hour( $hour ) ) ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Hours already written for a resource since a time, as "item|unix hour" keys.
	 *
	 * @param int $resource_id Resource.
	 * @param int $since       Unix time.
	 * @return array<string, true>
	 */
	public static function written( int $resource_id, int $since ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item, hour_bucket FROM %i WHERE resource_id = %d AND hour_bucket >= %s', self::table(), $resource_id, gmdate( 'Y-m-d H:i:s', $since ) ), ARRAY_A );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ $row['item'] . '|' . strtotime( $row['hour_bucket'] . ' UTC' ) ] = true;
		}

		return $out;
	}

	/**
	 * SQL that keeps the rows of one currency (an empty column value is the shop's currency, see Currency::of_row()) or,
	 * with $other, the rows of every other currency. Before the schema upgrade has finished every row is the shop's.
	 *
	 * @param string $currency Currency code, '' for the shop's.
	 * @param bool   $other    The rows that are NOT in that currency.
	 * @return array{0: string, 1: array<int, string>} Condition (starting with AND) and its arguments.
	 */
	private static function in_currency( string $currency, bool $other = false ): array {
		$base  = Currency::base();
		$given = $currency;
		$currency = Currency::clean( $currency );

		// A value that is not a currency code fails closed: it matches no row (every row is "other"). Only '' is the shop's.
		if ( '' === $currency && '' !== $given ) {
			return array( $other ? '' : ' AND 1 = 0', array() );
		}

		$currency = '' !== $currency ? $currency : $base;

		if ( ! Schema::has_currency() ) {
			return array( $currency === $base ? ( $other ? ' AND 1 = 0' : '' ) : ( $other ? '' : ' AND 1 = 0' ), array() );
		}

		return array( ' AND COALESCE( NULLIF( currency, \'\' ), %s ) ' . ( $other ? '<>' : '=' ) . ' %s', array( $base, $currency ) );
	}

	/**
	 * The last hour a resource has a row for (unix time), or null.
	 *
	 * @param int $resource_id Resource.
	 */
	public static function last_hour( int $resource_id ): ?int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(hour_bucket) FROM %i WHERE resource_id = %d', self::table(), $resource_id ) );

		return $max ? (int) strtotime( $max . ' UTC' ) : null;
	}

	/**
	 * Rows of a customer that no order has billed yet, from hours that ended before $before, in one currency (the shop's by
	 * default): an order is made in one currency and only bills rows of it.
	 *
	 * @param int    $user_id  Customer.
	 * @param int    $before   Unix time (the start of an hour).
	 * @param string $currency Currency code, '' for the shop's.
	 * @return array<int, array<string, mixed>>
	 */
	public static function unbilled( int $user_id, int $before, string $currency = '' ): array {
		global $wpdb;

		list( $sql, $args ) = self::in_currency( $currency );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $sql is fixed text.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE user_id = %d AND order_id IS NULL AND hour_bucket < %s$sql ORDER BY resource_id, item, hour_bucket", self::table(), $user_id, gmdate( 'Y-m-d H:i:s', $before ), ...$args ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many unbilled rows of a customer are in a currency other than the given one. Such rows are never put on an order of
	 * that currency; a caller that finds some tells the admin.
	 *
	 * @param int    $user_id  Customer.
	 * @param int    $before   Unix time (the start of an hour).
	 * @param string $currency Currency code, '' for the shop's.
	 *
	 * Not index-only: the key user_open (user_id, order_id, hour_bucket) narrows it to the customer's unbilled rows, and the currency of each is
	 * read from the row. It runs once per renewal and sees one customer's unbilled rows (about a month of hours), so no new index is worth a schema change.
	 */
	public static function stray( int $user_id, int $before, string $currency = '' ): int {
		global $wpdb;

		list( $sql, $args ) = self::in_currency( $currency, true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $sql is fixed text.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE user_id = %d AND order_id IS NULL AND hour_bucket < %s$sql", self::table(), $user_id, gmdate( 'Y-m-d H:i:s', $before ), ...$args ) );
	}

	/**
	 * Customers with rows that no order has billed.
	 *
	 * @return int[]
	 */
	public static function open_users(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE order_id IS NULL', self::table() ) ) );
	}

	/**
	 * Claims rows for an order: only rows still unbilled are taken, so two runs never bill a row twice.
	 *
	 * Only rows in the order's currency are taken (an empty value is the shop's), whatever ids are given.
	 *
	 * @param int[]  $ids      Row ids.
	 * @param int    $order_id Order.
	 * @param string $currency Currency of the order, '' for the shop's.
	 * @return array<int, array<string, mixed>> The rows the order now holds (among $ids).
	 */
	public static function claim( array $ids, int $order_id, string $currency = '' ): array {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );

		if ( ! $ids ) {
			return array();
		}

		$in = implode( ',', $ids );

		list( $sql, $args ) = self::in_currency( $currency );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $in holds integers only, $sql is fixed text.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET order_id = %d WHERE order_id IS NULL AND id IN ($in)$sql", self::table(), $order_id, ...$args ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d AND id IN ($in) ORDER BY resource_id, item, hour_bucket", self::table(), $order_id ), ARRAY_A );
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The ids of the rows an order holds.
	 *
	 * @param int $order_id Order.
	 * @return int[]
	 */
	public static function ids_of_order( int $order_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d', self::table(), $order_id ) ) );
	}

	/**
	 * Frees the rows of an order (it was cancelled), so the next renewal bills them.
	 *
	 * @param int $order_id Order.
	 */
	public static function release( int $order_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET order_id = NULL WHERE order_id = %d', self::table(), $order_id ) );
	}

	/**
	 * What earlier orders have taken from a resource's item in a UTC calendar month (the amount of the rows they hold).
	 *
	 * @param int    $resource_id Resource.
	 * @param string $item        Item.
	 * @param int    $month_start Unix time of the first hour of the month.
	 * @param int    $month_end   Unix time of the first hour of the next month.
	 * @param int    $except      An order whose rows do not count.
	 * @param string $currency    Only rows in this currency count (an amount of another currency is no part of this cap), '' for the shop's.
	 */
	public static function billed( int $resource_id, string $item, int $month_start, int $month_end, int $except = 0, string $currency = '' ): float {
		global $wpdb;

		list( $sql, $args ) = self::in_currency( $currency );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $sql is fixed text.
		$sum = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(quantity * rate) FROM %i WHERE resource_id = %d AND item = %s AND order_id IS NOT NULL AND order_id <> %d AND hour_bucket >= %s AND hour_bucket < %s$sql", self::table(), $resource_id, $item, $except, gmdate( 'Y-m-d H:i:s', $month_start ), gmdate( 'Y-m-d H:i:s', $month_end ), ...$args ) );

		return (float) $sum;
	}

	/**
	 * The largest hourly amount of the rows that earlier orders billed in a month, for the monthly cap.
	 *
	 * @param int    $resource_id Resource.
	 * @param string $item        Item.
	 * @param int    $month_start Unix time, first second of the month.
	 * @param int    $month_end   Unix time, first second of the next month.
	 * @param int    $except      An order whose rows do not count.
	 * @param string $currency    Only rows in this currency count, '' for the shop's.
	 */
	public static function billed_peak( int $resource_id, string $item, int $month_start, int $month_end, int $except = 0, string $currency = '' ): float {
		global $wpdb;

		list( $sql, $args ) = self::in_currency( $currency );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; $sql is fixed text.
		$peak = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(quantity * rate) FROM %i WHERE resource_id = %d AND item = %s AND order_id IS NOT NULL AND order_id <> %d AND hour_bucket >= %s AND hour_bucket < %s$sql", self::table(), $resource_id, $item, $except, gmdate( 'Y-m-d H:i:s', $month_start ), gmdate( 'Y-m-d H:i:s', $month_end ), ...$args ) );

		return (float) $peak;
	}

	/**
	 * Rows of a customer in a time range, newest hours last (for reports).
	 *
	 * @param int $user_id Customer.
	 * @param int $from    Unix time.
	 * @param int $to      Unix time (exclusive).
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_user( int $user_id, int $from, int $to ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND hour_bucket >= %s AND hour_bucket < %s ORDER BY resource_id, item, hour_bucket', self::table(), $user_id, gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}
}

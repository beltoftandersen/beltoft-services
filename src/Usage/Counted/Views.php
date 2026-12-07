<?php
/**
 * Settings and the customer's view of a counted service: the free intro and the list of billed orders.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage\Counted;

use BeltoftServices\Currency;
use BeltoftServices\Resource;
use BeltoftServices\Usage\Meter as HourlyMeter;
use BeltoftServices\Usage\Rates;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks: the settings fields (section usage) and `beltoft_services_http_account_extra`, which the HTTP driver's account card runs
 * after its own rows. Nothing is shown for a service that is not counted.
 */
final class Views {

	public const LIST_ROWS = 50;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_settings_fields', array( __CLASS__, 'settings_fields' ) );
		add_action( 'beltoft_services_http_account_extra', array( __CLASS__, 'render' ) );
		add_filter( 'beltoft_services_v2_app_extra', array( __CLASS__, 'v2_extra' ), 10, 2 );
	}

	/**
	 * Answers beltoft_services_v2_app_extra: the card of a counted service as plain text for the dashboard's app page.
	 *
	 * @param mixed $extra Extra so far.
	 * @param mixed $r     Resource.
	 * @return mixed
	 */
	public static function v2_extra( $extra, $r = null ) {
		$model = self::model( $r );

		return null === $model ? $extra : $model;
	}

	/**
	 * The settings.
	 *
	 * @param mixed $fields Fields.
	 * @return mixed
	 */
	public static function settings_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		$base = array(
			'tab'     => 'general',
			'section' => 'usage',
			'type'    => 'number',
			'min'     => 0,
		);

		return array_merge(
			$fields,
			array(
				'counted_billing'     => array_merge( $base, array( 'type' => 'checkbox', 'default' => 0, 'label' => __( 'Bill counted services (orders processed)', 'beltoft-services' ), 'desc' => __( 'Off: the events of counted services are pulled and kept, free ones are marked free, but nothing is written to the usage ledger.', 'beltoft-services' ) ) ),
				'counted_intro_days'  => array_merge( $base, array( 'default' => 7, 'label' => __( 'Free intro for a counted service, in days', 'beltoft-services' ), 'desc' => __( 'Counted from the first event the plugin receives. 0 turns the intro off. A variation can set its own with the meta _beltoft_services_intro_days.', 'beltoft-services' ) ) ),
				'counted_intro_alert' => array_merge( $base, array( 'default' => 1000, 'label' => __( 'Alert when a free intro passes this many events', 'beltoft-services' ) ) ),
				'counted_cap_min'     => array_merge( $base, array( 'default' => 500, 'min' => 1, 'label' => __( 'Daily cap of new events per service: at least', 'beltoft-services' ), 'desc' => __( 'Events over the cap are held, not billed, until staff release them. The cap is the larger of this and the factor below times the service\'s daily average of the last 14 days.', 'beltoft-services' ) ) ),
				'counted_cap_factor'  => array_merge( $base, array( 'default' => 5, 'min' => 1, 'label' => __( 'Daily cap factor', 'beltoft-services' ) ) ),
				'counted_hold_hours'  => array_merge( $base, array( 'default' => 24, 'label' => __( 'Hold events this many hours before billing them', 'beltoft-services' ) ) ),
			)
		);
	}

	/**
	 * The card of a counted service as plain data: label and value rows, and the billed orders. Null for a service that is not counted.
	 * The classic card prints it, the dashboard draws it.
	 *
	 * @param mixed $r Resource.
	 * @return array{rows: array<int, array{label: string, value: string}>, orders: array<int, array<string, string>>}|null
	 */
	public static function model( $r ): ?array {
		if ( ! $r instanceof Resource || ! Rates::is_counted( (int) ( $r->license()['variation_id'] ?? 0 ) ) ) {
			return null;
		}

		$now      = time();
		$intro    = Intro::status( $r, $now );
		$free     = Rule::free_rate( $r );
		$states   = Store::states( $r->id() );
		$currency = HourlyMeter::currency_of( $r->license(), (int) ( $r->license()['user_id'] ?? 0 ) );
		$variation = wc_get_product( (int) ( $r->license()['variation_id'] ?? 0 ) );
		$steps    = $variation ? Currency::with( $currency, static fn() => Rates::unit_steps( $variation, $currency ) )[1] : array();
		$first    = $steps ? (float) $steps[0]['rate'] : 0.0;
		$rows     = array();

		if ( $free ) {
			$rows[] = array( 'label' => __( 'Rate', 'beltoft-services' ), 'value' => __( 'Free of charge', 'beltoft-services' ) );
		} elseif ( 'running' === $intro['state'] ) {
			/* translators: 1: number of days left, 2: end date and time. */
			$text   = sprintf( _n( 'Free intro: %1$d day left, ends %2$s', 'Free intro: %1$d days left, ends %2$s', $intro['days_left'], 'beltoft-services' ), $intro['days_left'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $intro['ends'] ) );
			$rows[] = array( 'label' => __( 'Intro', 'beltoft-services' ), 'value' => $text );
			$rows[] = array( 'label' => __( 'Orders so far', 'beltoft-services' ), 'value' => number_format_i18n( $states[ Store::FREE ] ?? 0 ) );

			if ( $first > 0 ) {
				/* translators: %s: amount excluding VAT. */
				$rows[] = array( 'label' => __( 'At the normal price', 'beltoft-services' ), 'value' => sprintf( __( '%s excluding VAT', 'beltoft-services' ), Rates::money( ( $states[ Store::FREE ] ?? 0 ) * $first, 2, $currency ) ) );
			}
		} elseif ( 'ended' === $intro['state'] ) {
			/* translators: %s: date. */
			$rows[] = array( 'label' => __( 'Intro', 'beltoft-services' ), 'value' => sprintf( __( 'Free intro ended %s', 'beltoft-services' ), wp_date( get_option( 'date_format' ), $intro['ends'] ) ) );
		} elseif ( 'waiting' === $intro['state'] && Intro::days( $r ) > 0 ) {
			$rows[] = array( 'label' => __( 'Intro', 'beltoft-services' ), 'value' => __( 'The free days start when the first order is synced.', 'beltoft-services' ) );
		}

		$month  = (int) strtotime( gmdate( 'Y-m-01 00:00:00' ) . ' UTC' );
		$count  = Store::billed_in_month( $r->id(), $month, $now + HOUR_IN_SECONDS ) + 0;
		$rows[] = array( 'label' => __( 'Billed orders this month', 'beltoft-services' ), 'value' => number_format_i18n( $count ) );
		$orders = array();

		foreach ( Store::recent( $r->id(), self::LIST_ROWS ) as $row ) {
			$date     = '' !== (string) $row['order_date'] ? wp_date( get_option( 'date_format' ), (int) strtotime( $row['order_date'] . ' UTC' ) ) : '';
			$orders[] = array( 'number' => (string) $row['order_number'], 'date' => (string) $date, 'odoo' => (string) $row['odoo_order_name'], 'state' => self::state_text( $row ) );
		}

		return array( 'rows' => $rows, 'orders' => $orders );
	}

	/**
	 * The card rows of a counted service.
	 *
	 * @param mixed $r Resource.
	 */
	public static function render( $r ): void {
		$model = self::model( $r );

		if ( null === $model ) {
			return;
		}

		echo '<div class="beltoft-services-counted">';
		echo '<dl class="beltoft-services-http__facts">';

		foreach ( $model['rows'] as $row ) {
			echo '<dt>' . esc_html( $row['label'] ) . '</dt><dd>' . esc_html( $row['value'] ) . '</dd>';
		}

		echo '</dl>';

		if ( $model['orders'] ) {
			echo '<h4>' . esc_html__( 'Billed orders', 'beltoft-services' ) . '</h4>';
			echo '<table class="beltoft-services-counted__list"><thead><tr><th>' . esc_html__( 'Order', 'beltoft-services' ) . '</th><th>' . esc_html__( 'Order date', 'beltoft-services' ) . '</th><th>' . esc_html__( 'Odoo order', 'beltoft-services' ) . '</th><th>' . esc_html__( 'Counted', 'beltoft-services' ) . '</th></tr></thead><tbody>';

			foreach ( $model['orders'] as $row ) {
				echo '<tr><td>' . esc_html( $row['number'] ) . '</td><td>' . esc_html( $row['date'] ) . '</td><td>' . esc_html( $row['odoo'] ) . '</td><td>' . esc_html( $row['state'] ) . '</td></tr>';
			}

			echo '</tbody></table>';
		}

		echo '</div>';
	}

	/**
	 * What an event's state is called for the customer.
	 *
	 * @param array<string, mixed> $row Event row.
	 */
	public static function state_text( array $row ): string {
		switch ( (string) $row['state'] ) {
			case Store::FREE:
				return 'rate' === (string) $row['free_reason'] ? __( 'Free of charge', 'beltoft-services' ) : __( 'Free (intro)', 'beltoft-services' );
			case Store::HELD:
				return __( 'Under review', 'beltoft-services' );
			case Store::CREDITED:
				return __( 'Credited', 'beltoft-services' );
		}

		return __( 'Billed', 'beltoft-services' );
	}
}

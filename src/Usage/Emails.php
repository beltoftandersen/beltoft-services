<?php
/**
 * Subject and heading of the WooCommerce Subscriptions renewal emails for a usage invoice.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * A usage charge is a renewal of the usage account, so WooCommerce Subscriptions sends its renewal emails.
 * Their words do not fit metered usage: for an order that holds usage lines (Renewal::META_LINES) the subject
 * and heading change, and the body stays WooCommerce's order table. Other renewals are left alone.
 */
final class Emails {

	/**
	 * Hooks. The admin email and the two customer receipts use the filters every WooCommerce email has
	 * (woocommerce_email_subject_{id}, woocommerce_email_heading_{id}); the customer invoice builds its subject and
	 * heading itself, so it has its own filters in WooCommerce Subscriptions.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_email_subject_new_renewal_order', array( __CLASS__, 'admin_subject' ), 20, 2 );
		add_filter( 'woocommerce_email_heading_new_renewal_order', array( __CLASS__, 'admin_heading' ), 20, 2 );
		// The subject we build replaces the one WooCommerce Subscriptions got through woocommerce_email_subject_{id}, so it goes through that
		// filter again: a language plugin that translates emails by id sees the text the customer will get.
		foreach ( array( 'customer_processing_renewal_order', 'customer_completed_renewal_order' ) as $id ) {
			add_filter(
				'woocommerce_subscriptions_email_subject_' . $id,
				static fn( $subject, $order = null ) => self::filtered( 'subject', $id, self::customer_subject( $subject, $order ), $order ),
				20,
				2
			);
		}
		// The customer invoice email (to pay, or its paid variant) builds its subject through this hook.
		add_filter(
			'woocommerce_subscriptions_email_subject_new_renewal_order',
			static fn( $subject, $order = null ) => self::filtered( 'subject', 'customer_renewal_invoice', self::customer_subject( $subject, $order ), $order ),
			20,
			2
		);
		// One heading filter for the customer's processing, completed and invoice emails.
		add_filter( 'woocommerce_email_heading_customer_renewal_order', array( __CLASS__, 'customer_heading' ), 20, 2 );
		// Our text is built in the order's language and is the last word: a language plugin that stores a default text per email id
		// (priority 20) must not replace the usage subject or heading of a usage invoice.
		foreach ( array( 'customer_renewal_invoice', 'customer_processing_renewal_order', 'customer_completed_renewal_order' ) as $id ) {
			add_filter( 'woocommerce_email_subject_' . $id, static fn( $text, $order = null ) => self::last_word( 'subject', $text, $order ), 9999, 2 );
			add_filter( 'woocommerce_email_heading_' . $id, static fn( $text, $order = null ) => self::last_word( 'heading', $text, $order ), 9999, 2 );
		}
	}

	/**
	 * The usage subject or heading for a usage invoice, after every other filter of the email id has run.
	 *
	 * @param string $kind  'subject' or 'heading'.
	 * @param mixed  $text  Text so far.
	 * @param mixed  $order Order.
	 * @return mixed
	 */
	private static function last_word( string $kind, $text, $order ) {
		static $busy = false;

		// Building the text passes it through the id filter again (filtered()): that inner run must not come back here.
		if ( $busy || ! self::is_usage( $order ) ) {
			return $text;
		}

		$busy = true;

		try {
			return 'subject' === $kind ? self::customer_subject( $text, $order ) : self::customer_heading( $text, $order );
		} finally {
			$busy = false;
		}
	}

	/**
	 * Passes a subject or heading of a usage invoice email through the filter every WooCommerce email has, woocommerce_email_subject_{id} or
	 * woocommerce_email_heading_{id}, with the email object, when the order is a usage invoice (the text was changed by this class).
	 *
	 * @param string $kind  'subject' or 'heading'.
	 * @param string $id    Email id.
	 * @param mixed  $text  Text.
	 * @param mixed  $order Order.
	 * @return mixed
	 */
	private static function filtered( string $kind, string $id, $text, $order ) {
		if ( ! self::is_usage( $order ) || ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return $text;
		}

		$email = null;

		foreach ( WC()->mailer()->get_emails() as $candidate ) {
			if ( $candidate->id === $id ) {
				$email = $candidate;
				break;
			}
		}

		// Filters see the text (a plugin may log or adapt other emails by it) but cannot replace it: it is already in the order's language,
		// and a language plugin's stored default for the email id would turn a usage invoice into a plain renewal email.
		apply_filters( 'woocommerce_email_' . $kind . '_' . $id, $text, $order, $email );

		return $text; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
	}

	/**
	 * Whether an order is a usage invoice.
	 *
	 * @param mixed $order Order.
	 */
	public static function is_usage( $order ): bool {
		return $order instanceof \WC_Order && '' !== (string) $order->get_meta( Renewal::META_LINES );
	}

	/**
	 * The invoice date as a long date in the current language ("December 11, 2026", "11. december 2026"): the day the order was
	 * created, in the site's time zone. An invoice can hold the usage of two months, so it is named by its date, not by a month.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function date( \WC_Order $order ): string {
		$time = (int) $order->get_date_created()?->getTimestamp();

		/* translators: Date format (PHP date()) of the date a usage invoice is named by, such as "December 11, 2026". */
		return wp_date( _x( 'F j, Y', 'date of a usage invoice', 'beltoft-services' ), $time > 0 ? $time : time() );
	}

	/**
	 * "Usage invoice" or "Usage invoice (early)".
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function name( \WC_Order $order ): string {
		return '' !== (string) $order->get_meta( Renewal::META_EARLY )
			? __( 'Usage invoice (early)', 'beltoft-services' )
			: __( 'Usage invoice', 'beltoft-services' );
	}

	/**
	 * Admin subject.
	 *
	 * @param mixed $subject Subject.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function admin_subject( $subject, $order ) {
		if ( ! self::is_usage( $order ) ) {
			return $subject;
		}

		/* translators: 1: "Usage invoice" or "Usage invoice (early)", 2: order number, 3: invoice date. */
		return sprintf( __( '%1$s #%2$s of %3$s', 'beltoft-services' ), self::name( $order ), $order->get_order_number(), self::date( $order ) );
	}

	/**
	 * Admin heading.
	 *
	 * @param mixed $heading Heading.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function admin_heading( $heading, $order ) {
		return self::is_usage( $order ) ? self::name( $order ) : $heading;
	}

	/**
	 * Customer subject: the invoice to pay or the paid one.
	 *
	 * @param mixed $subject Subject.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function customer_subject( $subject, $order ) {
		if ( ! self::is_usage( $order ) ) {
			return $subject;
		}

		$text = $subject;
		\BeltoftServices\OrderLanguage::run_for_mail( $order, function () use ( &$text, $order ): void { $text = self::customer_subject_text( $order ); } );

		return $text;
	}

	/**
	 * The text of customer_subject(), built in the order's language.
	 *
	 * @param \WC_Order $order Usage invoice.
	 */
	private static function customer_subject_text( \WC_Order $order ): string {
		$name  = self::name( $order );
		$date  = self::date( $order );

		if ( $order->needs_payment() ) {
			/* translators: 1: "Usage invoice" or "Usage invoice (early)", 2: invoice date. */
			return sprintf( __( 'Your %1$s of %2$s needs payment', 'beltoft-services' ), lcfirst( $name ), $date );
		}

		/* translators: 1: "Usage invoice" or "Usage invoice (early)", 2: invoice date. */
		return sprintf( __( 'Your %1$s of %2$s', 'beltoft-services' ), lcfirst( $name ), $date );
	}

	/**
	 * Customer heading.
	 *
	 * @param mixed $heading Heading.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public static function customer_heading( $heading, $order ) {
		if ( ! self::is_usage( $order ) ) {
			return $heading;
		}

		$text = $heading;
		\BeltoftServices\OrderLanguage::run_for_mail( $order, function () use ( &$text, $order ): void { $text = self::customer_heading_text( $order ); } );

		return $text;
	}

	/**
	 * The text of customer_heading(), built in the order's language.
	 *
	 * @param \WC_Order $order Usage invoice.
	 */
	private static function customer_heading_text( \WC_Order $order ): string {

		// Which email this is, for its own filter: the invoice to pay, or the receipt of a processing or completed order.
		$id = $order->needs_payment() ? 'customer_renewal_invoice' : ( $order->has_status( 'completed' ) ? 'customer_completed_renewal_order' : 'customer_processing_renewal_order' );

		if ( $order->needs_payment() ) {
			return self::filtered( 'heading', $id, __( 'Usage invoice needs payment', 'beltoft-services' ), $order );
		}

		/* translators: 1: "Usage invoice" or "Usage invoice (early)", 2: invoice date. */
		return self::filtered( 'heading', $id, sprintf( __( '%1$s of %2$s', 'beltoft-services' ), self::name( $order ), self::date( $order ) ), $order );
	}
}

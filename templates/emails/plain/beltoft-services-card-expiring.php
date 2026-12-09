<?php
/**
 * Customer email (plain text): the saved card of a pay as you go account expires.
 *
 * Override by copying it to yourtheme/woocommerce/emails/plain/beltoft-services-card-expiring.php.
 *
 * @package BeltoftServices
 *
 * @var string    $email_heading      Heading.
 * @var string    $customer_name      Customer's first name, or ''.
 * @var string    $card_last4         Last four digits of the card.
 * @var string    $card_date          The last day the card is valid.
 * @var bool      $card_expired       Whether the card has expired.
 * @var string    $card_url           The payment methods page.
 * @var string    $additional_content Additional content from the email's settings.
 * @var \WC_Email $email              The email.
 */

defined( 'ABSPATH' ) || exit;

// A plain text email: tags are stripped, and HTML-escaping would show entities such as &amp; in the text.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-heading.php';

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-greeting.php';

if ( $card_expired ) {
	/* translators: %s: last four digits of the card. */
	echo wp_strip_all_tags( sprintf( __( 'Your card ending in %s has expired. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $card_last4 ) ) . "\n\n";
} else {
	/* translators: 1: last four digits of the card, 2: date. */
	echo wp_strip_all_tags( sprintf( __( 'Your card ending in %1$s expires on %2$s. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $card_last4, $card_date ) ) . "\n\n";
}

echo __( 'Update card', 'beltoft-services' ) . ': ' . esc_url_raw( $card_url ) . "\n\n";

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-footer.php';

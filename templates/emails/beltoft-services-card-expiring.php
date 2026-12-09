<?php
/**
 * Customer email: the saved card of a pay as you go account expires.
 *
 * Override by copying it to yourtheme/woocommerce/emails/beltoft-services-card-expiring.php.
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

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
?>

<?php require BELTOFT_SERVICES_PATH . 'templates/parts/emails/html-greeting.php'; ?>
<p>
<?php
if ( $card_expired ) {
	echo esc_html( sprintf( /* translators: %s: last four digits of the card. */ __( 'Your card ending in %s has expired. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $card_last4 ) );
} else {
	echo esc_html( sprintf( /* translators: 1: last four digits of the card, 2: date. */ __( 'Your card ending in %1$s expires on %2$s. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $card_last4, $card_date ) );
}
?>
</p>
<p><a href="<?php echo esc_url( $card_url ); ?>"><?php esc_html_e( 'Update card', 'beltoft-services' ); ?></a></p>
<?php

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/html-footer.php';

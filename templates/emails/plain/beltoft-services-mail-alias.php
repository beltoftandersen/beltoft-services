<?php
/**
 * Customer email (plain text): an alias that forwards outside the domain was created.
 *
 * Override by copying it to yourtheme/woocommerce/emails/plain/beltoft-services-mail-alias.php.
 *
 * @package BeltoftServices
 *
 * @var string                           $email_heading      Heading.
 * @var string                           $customer_name      Customer's first name, or ''.
 * @var string                           $account_url        The Email area.
 * @var string                           $mail_domain        The email domain.
 * @var string                           $alias_address      The alias.
 * @var string[]                         $alias_targets      The addresses outside the domain it forwards to.
 * @var string                           $alias_when         Date and time it was created.
 * @var string                           $additional_content Additional content from the email's settings.
 * @var \WC_Email                        $email              The email.
 */

defined( 'ABSPATH' ) || exit;

// A plain text email: tags are stripped, and HTML-escaping would show entities such as &amp; in the text.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-heading.php';

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-greeting.php';

/* translators: 1: domain name, 2: date and time. */
echo wp_strip_all_tags( sprintf( __( 'An alias was created on your email domain %1$s on %2$s.', 'beltoft-services' ), $mail_domain, $alias_when ) ) . "\n\n";
echo __( 'Alias:', 'beltoft-services' ) . ' ' . wp_strip_all_tags( $alias_address ) . "\n";
echo _n( 'Forwards to an address outside your domain:', 'Forwards to addresses outside your domain:', count( $alias_targets ), 'beltoft-services' ) . "\n";

foreach ( $alias_targets as $beltoft_services_target ) {
	echo '- ' . wp_strip_all_tags( $beltoft_services_target ) . "\n";
}

echo "\n" . __( 'If this was not you, delete the alias under Email in your account and change your account password.', 'beltoft-services' ) . ' ' . esc_url_raw( $account_url ) . "\n\n";

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/plain-footer.php';

<?php
/**
 * Customer email: an alias that forwards outside the domain was created.
 *
 * Override by copying it to yourtheme/woocommerce/emails/beltoft-services-mail-alias.php.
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

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
?>

<?php require BELTOFT_SERVICES_PATH . 'templates/parts/emails/html-greeting.php'; ?>
<p><?php echo esc_html( sprintf( /* translators: 1: domain name, 2: date and time. */ __( 'An alias was created on your email domain %1$s on %2$s.', 'beltoft-services' ), $mail_domain, $alias_when ) ); ?></p>
<table cellspacing="0" cellpadding="6" style="width:100%;margin-bottom:16px;border-collapse:collapse">
	<tr>
		<th scope="row" style="text-align:left;font-weight:normal;color:#555;border-bottom:1px solid #e5e5e5"><?php esc_html_e( 'Alias', 'beltoft-services' ); ?></th>
		<td style="word-break:break-all;border-bottom:1px solid #e5e5e5"><?php echo esc_html( $alias_address ); ?></td>
	</tr>
	<tr>
		<th scope="row" style="text-align:left;font-weight:normal;color:#555;border-bottom:1px solid #e5e5e5"><?php echo esc_html( _n( 'Forwards to an address outside your domain', 'Forwards to addresses outside your domain', count( $alias_targets ), 'beltoft-services' ) ); ?></th>
		<td style="word-break:break-all;border-bottom:1px solid #e5e5e5">
			<?php foreach ( $alias_targets as $beltoft_services_target ) : ?>
				<?php echo esc_html( $beltoft_services_target ); ?><br>
			<?php endforeach; ?>
		</td>
	</tr>
</table>
<p><?php esc_html_e( 'If this was not you, delete the alias under Email in your account and change your account password.', 'beltoft-services' ); ?> <a href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'Open your Email area', 'beltoft-services' ); ?></a></p>
<?php

require BELTOFT_SERVICES_PATH . 'templates/parts/emails/html-footer.php';

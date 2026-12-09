<?php
/**
 * The Delete block of a pay-as-you-go server or database: what deleting does, the billing line and the typed confirmation.
 * Printed by the server page (templates/account/vm.php) and the database page (templates/account/db.php); nothing is printed for
 * a service that is not pay as you go. The work is done by BeltoftServices\Usage\CustomerDelete through the route
 * resources/<id>/delete, driven by assets/delete.js.
 *
 * Variables: $beltoft_services_delete_id (the resource id).
 *
 * @package BeltoftServices
 */

defined( 'ABSPATH' ) || exit;

$beltoft_services_delete_r    = \BeltoftServices\Resource::find( (int) $beltoft_services_delete_id );
$beltoft_services_delete_kind = $beltoft_services_delete_r ? \BeltoftServices\Usage\CustomerDelete::kind( $beltoft_services_delete_r ) : '';

if ( '' === $beltoft_services_delete_kind ) {
	return;
}

\BeltoftServices\Usage\CustomerDelete::assets();

$beltoft_services_delete_why   = \BeltoftServices\Usage\CustomerDelete::blocker( $beltoft_services_delete_r );
$beltoft_services_delete_word  = \BeltoftServices\Usage\CustomerDelete::word( $beltoft_services_delete_r );
// The fixed word is shown in the page language; a server's own name is shown as it is.
$beltoft_services_delete_shown = \BeltoftServices\Usage\CustomerDelete::CONFIRM === $beltoft_services_delete_word ? \BeltoftServices\Phrases::shown( $beltoft_services_delete_word ) : $beltoft_services_delete_word;
$beltoft_services_delete_attrs = \BeltoftServices\Usage\CustomerDelete::CONFIRM === $beltoft_services_delete_word ? \BeltoftServices\Phrases::attrs( $beltoft_services_delete_word ) : '';
$beltoft_services_delete_title = 'ipv4' === $beltoft_services_delete_kind ? __( 'Remove IPv4 address', 'beltoft-services' ) : ( 'database' === $beltoft_services_delete_kind ? __( 'Delete database', 'beltoft-services' ) : ( 'dedicated' === $beltoft_services_delete_kind ? __( 'Delete server', 'beltoft-services' ) : __( 'Delete server', 'beltoft-services' ) ) );
$beltoft_services_delete_lic   = \BeltoftServices\Usage\CustomerDelete::licence_note( $beltoft_services_delete_r );
$beltoft_services_delete_list  = 'ipv4' === $beltoft_services_delete_kind ? '' : ( function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'database' === $beltoft_services_delete_kind ? \BeltoftServices\Account\ServiceArea::get( \BeltoftServices\Proxmox\Db\Databases::class )->slug() : ( 'dedicated' === $beltoft_services_delete_kind ? \BeltoftServices\Account\ServiceArea::get( \BeltoftServices\ManualServer\Dedicated::class )->slug() : \BeltoftServices\Account\ServerLinks::slug() ) ) : '' );
?>
<details class="bs-danger beltoft-services-delete" data-delete-box data-delete-after="<?php echo esc_url( $beltoft_services_delete_list ); ?>" data-resource-id="<?php echo (int) $beltoft_services_delete_id; ?>" data-bs-scope="<?php echo (int) $beltoft_services_delete_id; ?>" data-delete-word="<?php echo esc_attr( $beltoft_services_delete_word ); ?>" data-delete-shown="<?php echo esc_attr( $beltoft_services_delete_shown ); ?>" data-delete-ask="<?php echo esc_attr( ( 'ipv4' === $beltoft_services_delete_kind ? __( 'Remove this IPv4 address? Anything that connects through it stops working. Billing stops in the hour it is removed.', 'beltoft-services' ) : ( 'database' === $beltoft_services_delete_kind ? __( 'Delete this database and all its data, including backups? This cannot be undone. Billing stops in the hour it is deleted.', 'beltoft-services' ) : ( 'dedicated' === $beltoft_services_delete_kind ? __( 'Delete this server? All its data is deleted at once and cannot be brought back. This cannot be undone. Billing stops in the hour you delete it.', 'beltoft-services' ) : __( 'Delete this server and all its data, including snapshots and backups? This cannot be undone. Billing stops in the hour it is deleted.', 'beltoft-services' ) ) ) ) . ( '' !== $beltoft_services_delete_lic ? ' ' . $beltoft_services_delete_lic : '' ) ); ?>">
	<summary class="bs-danger__row"><?php echo esc_html( $beltoft_services_delete_title ); ?></summary>
	<div class="bs-danger__body">
	<p><?php echo esc_html( \BeltoftServices\Usage\CustomerDelete::text( $beltoft_services_delete_kind ) ); ?></p>
	<?php if ( '' !== $beltoft_services_delete_lic ) : ?>
		<p data-delete-licence><?php echo esc_html( $beltoft_services_delete_lic ); ?></p>
	<?php endif; ?>
	<?php if ( ! in_array( $beltoft_services_delete_kind, array( 'server', 'dedicated' ), true ) ) : /* A server's billing note is under its power buttons, once; a dedicated server's is on its card. */ ?>
		<p class="description" data-delete-billing><?php echo esc_html( \BeltoftServices\Usage\CustomerDelete::billing_note( $beltoft_services_delete_kind ) ); ?></p>
	<?php endif; ?>
	<?php if ( null !== $beltoft_services_delete_why ) : ?>
		<p class="beltoft-services-panel__notice" data-delete-blocked><?php echo esc_html( $beltoft_services_delete_why ); ?></p>
	<?php else : ?>
		<p>
			<label for="beltoft-delete-confirm-<?php echo (int) $beltoft_services_delete_id; ?>"><?php echo esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'beltoft-services' ), $beltoft_services_delete_shown ) ); ?></label>
			<input type="text" id="beltoft-delete-confirm-<?php echo (int) $beltoft_services_delete_id; ?>" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="<?php echo esc_attr( $beltoft_services_delete_shown ); ?>" data-delete-confirm<?php echo $beltoft_services_delete_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by Phrases::attrs(), escaped there. ?>>
		</p>
		<p><button type="button" class="button woocommerce-button bs-btn bs-btn--danger-solid beltoft-services-delete__go" data-delete-go><?php echo esc_html( $beltoft_services_delete_title ); ?></button></p>
	<?php endif; ?>
	</div>
</details>

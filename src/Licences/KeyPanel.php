<?php
/** What My Account and the admin screen show of a licence key. @package BeltoftServices */

namespace BeltoftServices\Licences;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The account part shows the licence to its owner only, with the key once it is there. The admin part shows the vendor
 * ids and the state, never the key.
 */
final class KeyPanel {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_slug_name', array( __CLASS__, 'slug_name' ), 10, 4 );
	}

	/**
	 * The name a licence's My Account address is made from.
	 *
	 * @param mixed $name     Name so far.
	 * @param mixed $type     Type of service.
	 * @param mixed $resource Resource.
	 * @return mixed
	 */
	public static function slug_name( $name, $type, $resource ) {
		return 'licences' === $type && $resource instanceof Resource ? self::label( $resource ) : $name;
	}

	/**
	 * What the customer calls the licence.
	 *
	 * @param Resource $r Licence resource.
	 */
	public static function label( Resource $r ): string {
		$plan = (array) $r->get( 'plan' );

		if ( '' !== (string) ( $plan['lic_label'] ?? '' ) ) {
			return (string) $plan['lic_label'];
		}

		$key   = KeyOrder::key_of( $r );
		$names = KeyCatalog::keys_of( KeyCatalog::FAMILY_PLESK );

		if ( isset( $names[ $key ] ) ) {
			return 'Plesk ' . $names[ $key ];
		}

		return KeyCatalog::ADDONS[ $key ][1] ?? ucfirst( $key );
	}

	/**
	 * A customer word for the state.
	 *
	 * @param Resource $r Licence resource.
	 */
	public static function status_text( Resource $r ): string {
		if ( KeyOrder::ended( $r ) ) {
			return __( 'Ended', 'beltoft-services' );
		}

		return 'ready' === (string) $r->get( 'lic_state' ) && '' !== (string) $r->get( 'lic_key' ) ? __( 'Active', 'beltoft-services' ) : __( 'Being prepared', 'beltoft-services' );
	}

	/**
	 * The facts of the licence page as label and value: the licence, the server address, what it is valid on, the status. The classic page
	 * and the dashboard print these; the key is not one of them.
	 *
	 * @param Resource $r Licence resource.
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function facts( Resource $r ): array {
		$key  = KeyOrder::key_of( $r );
		$rows = array(
			array( 'label' => __( 'License', 'beltoft-services' ), 'value' => self::label( $r ) ),
			array( 'label' => __( 'Server address', 'beltoft-services' ), 'value' => (string) $r->get( 'lic_ip' ) ),
		);

		if ( KeyCatalog::is_edition( $key ) ) {
			$rows[] = array( 'label' => __( 'Valid on', 'beltoft-services' ), 'value' => KeyCatalog::is_physical( $key ) ? __( 'A physical server', 'beltoft-services' ) : __( 'A virtual server (VPS)', 'beltoft-services' ) );
		}

		$rows[] = array( 'label' => __( 'Status', 'beltoft-services' ), 'value' => self::status_text( $r ) );

		return $rows;
	}

	/**
	 * Where the key is: ended (it no longer works), preparing (not delivered yet) or ready (it is shown). Reads no key.
	 *
	 * @param Resource $r Licence resource.
	 */
	public static function phase( Resource $r ): string {
		if ( KeyOrder::ended( $r ) ) {
			return 'ended';
		}

		return '' === KeyOrder::key_text( $r ) ? 'preparing' : 'ready';
	}

	/**
	 * The account part.
	 *
	 * @param Resource $r Licence resource.
	 */
	public static function account( Resource $r ): void {
		if ( (int) ( $r->license()['user_id'] ?? 0 ) !== get_current_user_id() ) {
			return;
		}

		$edition = KeyCatalog::is_edition( KeyOrder::key_of( $r ) );
		$phase   = self::phase( $r );
		$text    = 'ready' === $phase ? KeyOrder::key_text( $r ) : '';

		echo '<div class="beltoft-services-lickey">';
		echo '<table class="woocommerce-table shop_table"><tbody>';

		foreach ( self::facts( $r ) as $fact ) {
			self::row( $fact['label'], $fact['value'] );
		}

		echo '</tbody></table>';

		if ( 'ended' === $phase ) {
			echo '<p>' . esc_html__( 'This license has ended. The key no longer works.', 'beltoft-services' ) . '</p>';
		} elseif ( 'preparing' === $phase ) {
			echo '<p>' . esc_html__( 'Your license key is being prepared. It appears here as soon as it is ready.', 'beltoft-services' ) . '</p>';
		} else {
			echo '<h3>' . esc_html__( 'License key', 'beltoft-services' ) . '</h3>';
			echo '<p>' . esc_html( self::how( $r, $edition ) ) . '</p>';
			echo '<p><textarea readonly rows="3" onclick="this.select()" aria-label="' . esc_attr__( 'License key', 'beltoft-services' ) . '">' . esc_textarea( $text ) . '</textarea></p>';
			echo '<p><button type="button" class="button bs-btn bs-btn--secondary bs-btn--sm" data-lickey-copy data-copied="' . esc_attr__( 'Copied', 'beltoft-services' ) . '">' . esc_html__( 'Copy', 'beltoft-services' ) . '</button></p>';
			echo '<p>' . esc_html__( 'The license works for the server address above. You can change the address below.', 'beltoft-services' ) . '</p>';
			KeyMove::form( $r );
		}

		echo '</div>';
	}

	/**
	 * How the key is used.
	 *
	 * @param Resource $r       Licence resource.
	 * @param bool     $edition Whether it is a Plesk edition.
	 */
	public static function how( Resource $r, bool $edition ): string {
		if ( 'file' === (string) $r->get( 'lic_key_kind' ) ) {
			return $edition
				? __( 'Save this key as a file on your server and run: plesk bin license --install followed by the file name. You can also upload it in Plesk under Tools and Settings, License Management.', 'beltoft-services' )
				: __( 'Save this key as a file and upload it in Plesk under Tools and Settings, License Management.', 'beltoft-services' );
		}

		return $edition
			? __( 'Enter this activation code in Plesk under Tools and Settings, License Management.', 'beltoft-services' )
			: __( 'Enter this key on your server. For a Plesk add-on, open Tools and Settings, License Management in Plesk and add it there.', 'beltoft-services' );
	}

	/**
	 * One table row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private static function row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	/**
	 * The admin part: ids and state, never the key.
	 *
	 * @param Resource $r Licence resource.
	 */
	public static function admin( Resource $r ): void {
		$id   = (int) $r->get( 'lic_key_id' );
		$rows = array(
			__( 'License', 'beltoft-services' )               => self::label( $r ),
			__( 'Catalogue key', 'beltoft-services' )         => KeyOrder::key_of( $r ),
			__( 'Server address', 'beltoft-services' )        => (string) $r->get( 'lic_ip' ),
			__( 'Openprovider licence id', 'beltoft-services' ) => $id > 0 ? (string) $id : ( (int) $r->get( 'lic_deleted' ) > 0 ? __( 'deleted', 'beltoft-services' ) : __( 'not ordered', 'beltoft-services' ) ),
			__( 'Openprovider item', 'beltoft-services' )     => (string) $r->get( 'lic_item' ),
			__( 'Parent Plesk licence id', 'beltoft-services' ) => (string) (int) $r->get( 'lic_parent' ),
			__( 'Key', 'beltoft-services' )                   => '' === (string) $r->get( 'lic_key' ) ? __( 'not delivered yet', 'beltoft-services' ) : sprintf( /* translators: %s: file or code. */ __( 'kept (%s)', 'beltoft-services' ), (string) $r->get( 'lic_key_kind' ) ),
			__( 'Delivery tries', 'beltoft-services' )        => (string) (int) $r->get( 'lic_tries' ),
			__( 'Fields the vendor answered', 'beltoft-services' ) => (string) $r->get( 'lic_shape' ),
		);

		echo '<h3>' . esc_html__( 'License key', 'beltoft-services' ) . '</h3><table class="widefat striped"><tbody>';

		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}

		echo '</tbody></table>';
	}
}

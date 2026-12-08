<?php
/**
 * Billing in the v2 dashboard: the customer's addresses and the form that edits them.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\BillingV2;

use BeltoftServices\Account\V2\Text;

defined( 'ABSPATH' ) || exit;

/**
 * The address types, their formatted text and the fields of the form are what the classic edit-address page builds
 * (WC_Shortcode_My_Account::edit_address(): the country, WC()->countries->get_address_fields(), the stored values through the same filters,
 * so the VAT number of beltoft-eu-vat is a field here too). The form is posted as the classic form is: to the edit-address address, with its
 * nonce and the field "action", and WooCommerce validates and saves (the VAT number is checked by the VAT plugin's own hook).
 */
final class Addresses {

	/**
	 * The address types the classic page lists, as type => title.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, string>
	 */
	public static function types( int $user_id ): array {
		$types = ! wc_ship_to_billing_address_only() && wc_shipping_enabled()
			? array( 'billing' => __( 'Billing address', 'woocommerce' ), 'shipping' => __( 'Shipping address', 'woocommerce' ) ) // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's titles.
			: array( 'billing' => __( 'Billing address', 'woocommerce' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's title.

		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter of the My Account addresses.
		$types = apply_filters( 'woocommerce_my_account_get_addresses', $types, $user_id );

		return is_array( $types ) ? array_map( 'strval', $types ) : array();
	}

	/**
	 * The country the form starts with: the stored one, else the shop's, kept to the countries the shop sells to or ships to.
	 *
	 * @param int    $user_id Customer.
	 * @param string $type    Address type.
	 */
	private static function country( int $user_id, string $type ): string {
		$country = (string) get_user_meta( $user_id, $type . '_country', true );
		if ( '' === $country ) {
			// What the checkout starts with for a customer without an address: WooCommerce's default customer location.
			$location = wc_get_customer_default_location();
			$country  = (string) ( $location['country'] ?? '' );
			$country  = '' !== $country ? $country : (string) WC()->countries->get_base_country();
		}

		$allowed = self::countries( $type );

		return array_key_exists( $country, $allowed ) ? $country : (string) key( $allowed );
	}

	/**
	 * The countries the field offers.
	 *
	 * @param string $type Address type.
	 * @return array<string, string>
	 */
	private static function countries( string $type ): array {
		return 'shipping' === $type ? (array) WC()->countries->get_shipping_countries() : (array) WC()->countries->get_allowed_countries();
	}

	/**
	 * The fields of one address, as the classic form lists them, with the value stored for the customer.
	 *
	 * @param int    $user_id Customer.
	 * @param string $type    Address type.
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields( int $user_id, string $type ): array {
		$country = self::country( $user_id, $type );
		$address = WC()->countries->get_address_fields( $country, $type . '_' );
		$user    = get_userdata( $user_id );

		foreach ( $address as $key => $field ) {
			$value = get_user_meta( $user_id, $key, true );

			if ( ! $value && in_array( $key, array( 'billing_email', 'shipping_email' ), true ) && $user ) {
				$value = $user->user_email;
			}

			if ( ! $value && $type . '_country' === $key ) {
				$value = $country;
			}

			// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter of the value in the edit form.
			$address[ $key ]['value'] = apply_filters( 'woocommerce_my_account_edit_address_field_value', $value, $key, $type );
		}

		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter of the fields of the edit form.
		$address = apply_filters( 'woocommerce_address_to_edit', $address, $type );
		$out     = array();

		foreach ( (array) $address as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$kind = (string) ( $field['type'] ?? 'text' );
			$kind = in_array( $kind, array( 'country', 'state', 'select', 'textarea', 'checkbox', 'hidden', 'tel', 'email' ), true ) ? $kind : 'text';

			$out[] = array(
				'key'      => (string) $key,
				'label'    => Text::plain_text( (string) ( $field['label'] ?? '' ) ),
				'kind'     => $kind,
				'required' => ! empty( $field['required'] ),
				'hidden'   => ! empty( $field['hidden'] ) || 'hidden' === $kind,
				'value'    => is_scalar( $field['value'] ?? '' ) ? (string) ( $field['value'] ?? '' ) : '',
				'options'  => self::options( $kind, (array) ( $field['options'] ?? array() ) ),
				'hint'     => Text::plain_text( (string) ( $field['description'] ?? '' ) ),
				'priority' => (int) ( $field['priority'] ?? 100 ),
			);
		}

		usort( $out, static fn( array $a, array $b ): int => $a['priority'] <=> $b['priority'] );

		return $out;
	}

	/**
	 * The options of a pick-one field, as value and label.
	 *
	 * @param string               $kind    Field kind.
	 * @param array<string, mixed> $options Options of the field.
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function options( string $kind, array $options ): array {
		if ( 'select' !== $kind ) {
			return array();
		}

		$out = array();

		foreach ( $options as $value => $label ) {
			$out[] = array( 'value' => (string) $value, 'label' => Text::plain_text( (string) $label ) );
		}

		return $out;
	}

	/**
	 * The states of the countries a form may offer (only those that have states), so the state field follows the country in the browser.
	 *
	 * @param array<int, string> $types Address types listed.
	 * @return array<string, array<int, array{value: string, label: string}>>
	 */
	private static function states( array $types ): array {
		$all    = (array) WC()->countries->get_states();
		$wanted = array();

		foreach ( $types as $type ) {
			$wanted += self::countries( $type );
		}

		$out = array();

		foreach ( array_intersect_key( $all, $wanted ) as $country => $states ) {
			if ( is_array( $states ) && array() !== $states ) {
				$out[ (string) $country ] = array();

				foreach ( $states as $code => $name ) {
					$out[ (string) $country ][] = array( 'value' => (string) $code, 'label' => Text::plain_text( (string) $name ) );
				}
			}
		}

		return $out;
	}

	/**
	 * The static part of the tab: each address as text and its form fields.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function pane( int $user_id ): array {
		$cards = array();
		$types = self::types( $user_id );

		foreach ( $types as $type => $title ) {
			$cards[] = array(
				'type'      => $type,
				'title'     => Text::plain_text( $title ),
				'lines'     => Subs::address_lines( (string) wc_get_account_formatted_address( $type ) ),
				'fields'    => self::fields( $user_id, $type ),
				'countries' => self::country_options( $type ),
			);
		}

		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter of the sentence above the addresses.
		$intro = (string) apply_filters( 'woocommerce_my_account_my_address_description', esc_html__( 'The following addresses will be used on the checkout page by default.', 'woocommerce' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's sentence.

		return array(
			'intro'  => Text::plain_text( $intro ),
			'cards'  => $cards,
			'states' => self::states( array_keys( $types ) ),
		);
	}

	/**
	 * The country list of a type's form.
	 *
	 * @param string $type Address type.
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function country_options( string $type ): array {
		$out = array();

		foreach ( self::countries( $type ) as $code => $name ) {
			$out[] = array( 'value' => (string) $code, 'label' => Text::plain_text( (string) $name ) );
		}

		return $out;
	}

	/**
	 * The live part: where each form is posted and the nonce it carries (the classic form's own: "woocommerce-edit_address").
	 *
	 * @param int $user_id Customer.
	 * @return array<string, mixed>
	 */
	public static function live( int $user_id ): array {
		$posts = array();

		foreach ( array_keys( self::types( $user_id ) ) as $type ) {
			$posts[ $type ] = wc_get_endpoint_url( 'edit-address', $type, wc_get_page_permalink( 'myaccount' ) );
		}

		return array(
			'posts' => $posts,
			'nonce' => wp_create_nonce( 'woocommerce-edit_address' ),
		);
	}
}

<?php
/**
 * Text for the v2 dashboard's data: the page puts every value in as text, so a value holds no tag and no entity.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account\V2;

use BeltoftServices\Billing\TaxNote;
use BeltoftServices\Phrases;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the panes of every feature: a confirm word, a plain text, a price with its tax note, a value as strings.
 */
final class Text {

	/**
	 * A confirm word as the page types it: the English word the route wants and the word in the page language.
	 *
	 * @param string $english English word.
	 * @return array{send: string, shown: string}
	 */
	public static function phrase( string $english ): array {
		return array( 'send' => $english, 'shown' => Phrases::shown( $english ) );
	}

	/**
	 * The words every page of the dashboard shares (OK, Done, Cancel, Copy, Working, the refusals of S.act(), the password shown once): the
	 * scripts read them as t.<key>. A feature that is not the one that owns them names none; they come through the filter
	 * beltoft_services_v2_common_words, which the server page answers.
	 *
	 * @return array<string, string>
	 */
	public static function common(): array {
		/**
		 * Filters the words every page of the dashboard shares.
		 *
		 * @param array<string, string> $words Words, key => text.
		 */
		$words = apply_filters( 'beltoft_services_v2_common_words', array() );

		return is_array( $words ) ? array_map( 'strval', $words ) : array();
	}

	/**
	 * Text for the page: no tags and no entities (a price from wc_price() holds a non-breaking space as an entity; the page puts text in as text).
	 *
	 * @param string $text Text.
	 */
	public static function plain_text( string $text ): string {
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A price line with the tax note the shop is set to.
	 *
	 * @param string $vat   Tax mode of the offer.
	 * @param string $price Price text.
	 */
	public static function priced( string $vat, string $price ): string {
		$price = self::plain_text( $price );
		/* translators: %s: price */
		return sprintf( TaxNote::pick_mode( '' === $vat ? 'excl' : $vat, __( '%s excluding VAT', 'beltoft-services' ), __( '%s including VAT', 'beltoft-services' ), '%s' ), $price );
	}

	/**
	 * A nested value as strings only (a guide holds text and commands): scalars become strings, everything else is kept as nested arrays.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function plain( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'plain' ), $value );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The progress block of a service as plain data (what Progress::build() says, no markup), or null when nothing is going on.
	 *
	 * @param array<string, mixed> $build Progress::build().
	 * @return array<string, mixed>|null
	 */
	public static function progress( array $build ): ?array {
		if ( empty( $build['active'] ) && 'idle' === (string) ( $build['phase'] ?? 'idle' ) ) {
			return null;
		}

		$steps = array();

		foreach ( (array) ( $build['steps'] ?? array() ) as $step ) {
			$steps[] = array( 'label' => (string) $step['label'], 'status' => (string) $step['status'], 'status_label' => (string) ( $step['status_label'] ?? '' ) );
		}

		return array(
			'phase' => (string) ( $build['phase'] ?? '' ),
			'text'  => self::plain_text( (string) ( $build['text'] ?? '' ) ),
			'steps' => $steps,
			'note'  => self::plain_text( (string) ( $build['note'] ?? '' ) ),
			'hosts' => array_map( 'strval', (array) ( $build['hosts'] ?? array() ) ),
			'link'  => ! empty( $build['link']['url'] ) ? array( 'url' => (string) $build['link']['url'], 'label' => (string) ( $build['link']['label'] ?? '' ) ) : null,
			'leave' => self::plain_text( (string) ( $build['leave'] ?? '' ) ),
		);
	}
}

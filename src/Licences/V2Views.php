<?php
/**
 * The Server licences area in the v2 dashboard: the list of licences and one page per licence.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Licences;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\AreaView;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The facts, the way the key is used and the change-address form come from the builders of the classic page (KeyPanel::facts(), how(),
 * phase(), KeyMove::model()). The licence key is shown the way the classic page shows it, to its owner on the page: it is in live() only
 * (read on every request, `private, no-store`, never in the cache and never in the shell), and the owner check runs before either part.
 */
final class V2Views extends AreaView {

	/** The first part of every address of the area. */
	public const SEGMENT = 'licences';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		( new self() )->hook();
	}

	/** @inheritDoc */
	protected function area(): ServiceArea {
		return ServiceArea::get( Licences::class );
	}

	/** @inheritDoc */
	protected function segment(): string {
		return self::SEGMENT;
	}

	/** @inheritDoc */
	protected function order(): int {
		return 80;
	}

	/** @inheritDoc */
	protected function icon(): string {
		return 'M4 16a4 4 0 1 0 8 0a4 4 0 1 0-8 0M11 13l9-9M16 8l3 3';
	}

	/** @inheritDoc */
	protected function owns( Resource $r ): bool {
		return KeyDriver::ID === $r->get( 'driver' );
	}

	/** @inheritDoc */
	protected function scripts(): array {
		return array( 'assets/v2/licences-logic.js', 'assets/v2/licences.js' );
	}

	/** @inheritDoc */
	protected function list_words(): array {
		return array(
			'licences'         => __( 'Server licenses', 'beltoft-services' ),
			'licences_back'    => __( 'All server licenses', 'beltoft-services' ),
			'licences_none'    => __( 'You have no server licenses yet.', 'beltoft-services' ),
			'licences_name'    => __( 'License', 'beltoft-services' ),
			'licences_address' => __( 'Server address', 'beltoft-services' ),
		);
	}

	/** @inheritDoc */
	protected function words(): array {
		return V2Words::words();
	}

	/** @inheritDoc */
	protected function page( Resource $r ): array {
		unset( $r );

		return array();
	}

	/** @inheritDoc */
	protected function page_live( Resource $r ): array {
		$phase = KeyPanel::phase( $r );
		$key   = null;
		$move  = null;

		if ( 'ready' === $phase ) {
			$edition = KeyCatalog::is_edition( KeyOrder::key_of( $r ) );
			$key     = array( 'text' => KeyOrder::key_text( $r ), 'how' => KeyPanel::how( $r, $edition ) );
			$move    = KeyMove::model( $r );
		}

		return array(
			'head'  => $this->head( $r ),
			'facts' => KeyPanel::facts( $r ),
			'phase' => $phase,
			'key'   => $key,
			'move'  => $move,
		);
	}
}

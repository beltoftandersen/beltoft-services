<?php
/**
 * The SSL certificates area in the v2 dashboard: the list of certificates and one page per certificate.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Ssl;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\AreaView;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Every value comes from the builders the classic page uses (Ssl::row() for the list, Panels::facts(), validation_model(), downloads_model()
 * and manage_model() for the page). build() holds the name and the words; live() holds the facts (the status counts days), what validation
 * waits for, the downloads, the way the private key is given and the offered actions. The private key is never in an answer: the page asks
 * for it by the classic route, with the emailed code.
 */
final class V2Views extends AreaView {

	/** The first part of every address of the area. */
	public const SEGMENT = 'ssl';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		( new self() )->hook();
	}

	/** @inheritDoc */
	protected function area(): ServiceArea {
		return ServiceArea::get( Ssl::class );
	}

	/** @inheritDoc */
	protected function segment(): string {
		return self::SEGMENT;
	}

	/** @inheritDoc */
	protected function order(): int {
		return 70;
	}

	/** @inheritDoc */
	protected function icon(): string {
		return 'M12 3l7 3v5c0 4.6-3 8.2-7 10-4-1.8-7-5.4-7-10V6zM9 12l2 2 4-4';
	}

	/** @inheritDoc */
	protected function owns( Resource $r ): bool {
		return SslDriver::ID === $r->get( 'driver' );
	}

	/** @inheritDoc */
	protected function scripts(): array {
		return array( 'assets/v2/ssl-logic.js', 'assets/v2/ssl.js' );
	}

	/** @inheritDoc */
	protected function list_words(): array {
		return array(
			'ssl'         => __( 'SSL certificates', 'beltoft-services' ),
			'ssl_back'    => __( 'All SSL certificates', 'beltoft-services' ),
			'ssl_none'    => __( 'You have no SSL certificates yet.', 'beltoft-services' ),
			'ssl_name'    => __( 'Name', 'beltoft-services' ),
			'ssl_valid'   => __( 'Valid to', 'beltoft-services' ),
		);
	}

	/** @inheritDoc */
	protected function words(): array {
		return V2Words::words();
	}

	/** @inheritDoc */
	protected function row_live( array $full, Resource $r ): array {
		return parent::row_live( $full, $r ) + array( 'valid' => Ssl::valid_to( $r ) );
	}

	/** @inheritDoc */
	protected function page( Resource $r ): array {
		return array(
			'smime' => Provision::is_smime( $r ),
			'note'  => Panels::note( $r ),
		);
	}

	/** @inheritDoc */
	protected function page_live( Resource $r ): array {
		$status  = (string) $r->get( 'ssl_status' );
		$rows    = array_values( array_filter( (array) $r->get( 'ssl_validation_rows' ), 'is_array' ) );
		$actions = Operations::offered( $r );
		$has     = '' !== (string) $r->get( 'ssl_cert' );
		$out     = array(
			'head'       => $this->head( $r ),
			'facts'      => Panels::facts( $r ),
			'validation' => null,
			'downloads'  => null,
			'manage'     => null,
		);

		if ( 'REQ' === $status && array() !== $rows ) {
			$model = Panels::validation_model( $r, $rows );

			$out['validation'] = array(
				'intro'       => array_map( array( Text::class, 'plain_text' ), $model['intro'] ),
				'guides'      => array_map( array( \BeltoftServices\Domains\DnsRecordsGuide::class, 'data' ), $model['guides'] ),
				'files'       => array_map( static fn( $row ) => array( 'domain' => (string) ( $row['domain'] ?? '' ), 'name' => (string) ( $row['name'] ?? '' ), 'value' => (string) ( $row['value'] ?? '' ) ), $model['files'] ),
				'files_intro' => $model['files_intro'],
				'files_note'  => $model['files_note'],
				'multi'       => $model['multi'],
			);
		}

		if ( $has ) {
			$down = Panels::downloads_model( $r );
			$list = array();

			foreach ( $down['parts'] as $part => $label ) {
				$list[] = array( 'part' => (string) $part, 'label' => (string) $label );
			}

			$out['downloads'] = array( 'parts' => $list, 'pull' => $down['pull'], 'smime' => $down['smime'], 'key' => $down['key'] );
		}

		if ( array() !== $actions && '' !== $r->get( 'remote_id' ) ) {
			$out['manage'] = Panels::manage_model( $r, $actions );
		}

		return $out;
	}
}

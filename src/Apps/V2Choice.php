<?php
/**
 * The app choice of the New server page in the v2 dashboard.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Apps;

use BeltoftServices\Domains\ZoneAccess;
use BeltoftServices\Proxmox\Pve\Clusters;
use BeltoftServices\Proxmox\Vm\Tiles;

defined( 'ABSPATH' ) || exit;

/**
 * What AppField::print_fields() prints for a plan, as plain data: the tiles with their versions and the smallest plan each runs on, the
 * tiers of a paid app and the customer's kept licences, the zones the customer may use for a domain, and the words (the classic ones).
 * Which tile a plan is too small for is decided by the page from the numbers (the picker's rule); what the server accepts is decided
 * again by AppField::resolve() when the order is sent.
 */
final class V2Choice {

	/**
	 * The choice for an offer (AppField::offer_for()).
	 *
	 * @param array<string, mixed> $offer The offer.
	 * @param int                  $user  Customer.
	 * @return array<string, mixed>
	 */
	public static function view( array $offer, int $user ): array {
		$cluster = (array) Clusters::get( (string) ( $offer['cluster'] ?? '' ) );
		$items   = array(
			array(
				'value'    => '',
				'app'      => '',
				'name'     => __( 'No app', 'beltoft-services' ),
				'logo'     => Tiles::app_logo_file( array() ),
				'line'     => __( 'Just the operating system', 'beltoft-services' ),
				'runs'     => '',
				'disabled' => false,
				'why'      => '',
				'checked'  => true,
				'none'     => true,
				'domain'   => false,
				'paid'     => false,
				'families' => array(),
				'dropped'  => '',
				'versions' => array(),
				'min'      => array( 'cores' => 0, 'memory_mb' => 0, 'disk_gb' => 0 ),
			),
		);
		$tiers   = array();
		$any     = false;

		foreach ( (array) $offer['apps'] as $id => $app ) {
			$id       = (string) $id;
			$families = Apps::families( (array) $app['choices'] );
			$current  = reset( $app['choices'] );
			$versions = array();

			foreach ( Apps::language_first( (array) $app['choices'] ) as $vid => $version ) {
				$versions[] = array( 'value' => (string) $vid, 'label' => Apps::version_label( $version ), 'families' => array_values( (array) $version['os'] ) );
			}

			$paid     = AppLicence::paid( $id );
			$items[]  = array(
				'value'    => (string) ( $versions[0]['value'] ?? '' ),
				'app'      => $id,
				'name'     => (string) $app['name'],
				'logo'     => Tiles::app_logo_file( (array) $app ),
				'line'     => (string) ( $app['summary'] ?? '' ),
				'runs'     => self::runs_note( $cluster, $families ),
				'disabled' => false,
				'why'      => AppField::needs( (array) $current ),
				'checked'  => false,
				'none'     => false,
				'domain'   => ! empty( $app['domain'] ),
				'paid'     => $paid,
				'families' => array_values( $families ),
				'dropped'  => Apps::dropped_text( $cluster, $families, (string) $app['name'] ),
				'versions' => $versions,
				'min'      => AppField::minimum( (array) $current ),
			);
			$any      = $any || ! empty( $app['domain'] );

			if ( $paid ) {
				$list = array();

				foreach ( AppLicenceKeep::usable( $user, $id ) as $kept ) {
					$list[] = array( 'value' => AppLicenceKeep::value_of( $kept ), 'label' => AppLicenceKeep::choice_label( $kept ), 'price' => '', 'price_usage' => '' );
				}

				foreach ( AppLicence::tiers( $id ) as $key => $tier ) {
					$list[] = array(
						'value'       => (string) $key,
						'label'       => (string) $tier['label'],
						'price'       => AppLicence::price_text( $tier, false ),
						'price_usage' => AppLicence::price_text( $tier, true ),
					);
				}

				if ( array() !== $list ) {
					/* translators: %s: app name */
					$tiers[ $id ] = array( 'title' => sprintf( __( '%s tier', 'beltoft-services' ), (string) $app['name'] ), 'options' => $list );
				}
			}
		}

		return array(
			'items'     => $items,
			'selected'  => '',
			'retired'   => false,
			'tiers'     => $tiers,
			'usage'     => false,
			'domain'    => $any ? array( 'zones' => array_values( ZoneAccess::zones( $user ) ), 'current' => '', 'made' => false ) : null,
			'paid_note' => AppLicence::advance_note(),
			'strings'   => self::strings(),
		);
	}

	/**
	 * The words of the choice: the classic page's own sentences.
	 *
	 * @return array<string, string>
	 */
	public static function strings(): array {
		return array(
			'legend'            => __( 'App (optional)', 'beltoft-services' ),
			'version'           => __( 'Version', 'beltoft-services' ),
			'domain'            => __( 'Domain (optional)', 'beltoft-services' ),
			'useAnother'        => __( 'A domain on our name servers', 'beltoft-services' ),
			'useAnotherText'    => __( 'Adds an A record to one of your domains on our name servers, and the site is served with HTTPS. Your other records are not changed. On the domain itself, www is added too when it has no record yet, and redirects to the domain.', 'beltoft-services' ),
			'subdomain'         => __( 'Subdomain (optional)', 'beltoft-services' ),
			'subdomainHint'     => __( 'Leave it empty to use the domain itself; www is then added too when it has no record yet. The name must not have an address record yet.', 'beltoft-services' ),
			'useOwn'            => __( 'Use my own domain', 'beltoft-services' ),
			'useOwnText'        => __( 'For a domain registered or hosted elsewhere. After the server starts you point an A record at its address, and the app is installed with HTTPS when the name resolves to the server. For a bare domain such as example.com, point A records for both example.com and www.example.com at the address; www redirects to example.com.', 'beltoft-services' ),
			'yourDomain'        => __( 'Your domain name', 'beltoft-services' ),
			'yourDomainExample' => __( 'shop.example.com', 'beltoft-services' ),
			'noDomain'          => __( 'No domain', 'beltoft-services' ),
			'noDomainText'      => __( 'The app uses the server address, without HTTPS.', 'beltoft-services' ),
		);
	}

	/**
	 * "Runs on Ubuntu 24.04. To use it, choose that system.": the tile says which choice to change when the system chosen is another one.
	 *
	 * @param array<string, mixed> $cluster  Cluster.
	 * @param array<int, string>   $families Families the app runs on.
	 */
	private static function runs_note( array $cluster, array $families ): string {
		$list = Apps::os_names( $cluster, $families );

		/* translators: %s: operating systems such as Ubuntu 24.04 */
		return '' === $list ? '' : sprintf( __( 'Runs on %s. To use it, choose that system.', 'beltoft-services' ), $list );
	}
}

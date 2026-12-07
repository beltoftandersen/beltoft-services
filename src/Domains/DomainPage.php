<?php
/**
 * The view-model of one domain's page: plain values, built once per request.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Domains;

use BeltoftServices\Domains\Cart;
use BeltoftServices\Domains\Clients;
use BeltoftServices\Domains\DnsAdopt;
use BeltoftServices\Domains\DomainDriver;
use BeltoftServices\Domains\Dnssec;
use BeltoftServices\Domains\WhoisPrivacy;
use BeltoftServices\Domains\LiveDns;
use BeltoftServices\Domains\Panels as DomainPanels;
use BeltoftServices\Domains\Records;
use BeltoftServices\Domains\TransferDns;
use BeltoftServices\Domains\TransferFix;
use BeltoftServices\Domains\Zone;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the page's template prints, from the resource meta and one read of the zone (with the short page
 * timeout). The template does no lookups of its own.
 */
final class DomainPage {

	/**
	 * Builds the values.
	 *
	 * @param Resource             $r    The domain's resource.
	 * @param array<string, mixed> $page The page being printed: license and requested tab.
	 * @return array<string, mixed>
	 */
	public static function build( Resource $r, array $page ): array {
		$domain   = (string) $r->get( 'domain' );
		$dns_only = 'dns' === $r->get( 'driver' );
		$external = ! $dns_only && (bool) $r->get( 'dns_external' );
		$ours     = ! $external && ( $dns_only || 'custom' !== $r->get( 'ns_mode' ) );
		$can      = $r->accepts_actions();
		$off      = $dns_only && (bool) $r->get( 'records_off' );
		// A transfer that copies the DNS: our zone exists and the customer can review it, but the domain does not use it yet.
		$transfer = $dns_only ? null : TransferDns::view( $r );
		$adopt     = $dns_only ? null : DnsAdopt::view( $r );
		$zone_here = ( null !== $transfer && $transfer['editable'] ) || ( null !== $adopt && $adopt['started'] );

		if ( null !== $transfer && ! $transfer['in_use'] ) {
			$external = true;
			$ours     = false;
		}

		if ( $external ) {
			$hosts = 'custom' === $r->get( 'ns_mode' ) ? (array) $r->get( 'nameservers' ) : DomainDriver::stored_nameservers( $r );
		} else {
			$hosts = $ours ? Zone::nameservers() : (array) $r->get( 'nameservers' );
		}

		// One zone read, with a few seconds of patience, not the thirty a background job may take. Only the records tab
		// waits for the DNS server: on another tab the editor reads the rows itself (the records route) when it is opened.
		$zone_unavailable = false;
		$rows             = array();
		$has_editor       = ( $ours && ( $can || $off ) ) || $zone_here;
		$rows_lazy        = $has_editor && 'dns' !== (string) ( $page['tab'] ?? '' );

		if ( $has_editor && ! $rows_lazy ) {
			$client = Clients::dns();

			if ( $client instanceof LiveDns ) {
				$client = $client->with_timeout( DomainPanels::PAGE_TIMEOUT );
			}

			$zone = $client->zone( $domain );

			// Without the zone the editor would show no records: it says so instead.
			$zone_unavailable = is_wp_error( $zone );
			$rows             = is_array( $zone ) ? Records::to_rows( $domain, (array) ( $zone['rrsets'] ?? array() ) ) : array();
		}

		$expires = (string) $r->get( 'expires_at' );
		$time    = '' !== $expires ? strtotime( $expires . ' UTC' ) : false;
		$price   = null;

		if ( $dns_only && $can ) {
			$price = Cart::price_for( array( 'beltoft_services_domain' => array( 'domain' => $domain, 'mode' => 'transfer' ) ) );
		}

		$data = array(
			'r'                => $r,
			'license'          => $page['license'],
			'domain'           => $domain,
			'dns_only'         => $dns_only,
			'external'         => $external,
			'ours'             => $ours,
			'can'              => $can,
			'off'              => $off,
			'hosts'            => array_values( array_map( 'strval', $hosts ) ),
			'locked'           => (bool) $r->get( 'is_locked' ),
			'expires'          => $time ? wp_date( (string) get_option( 'date_format' ), $time ) : '',
			'renews'           => DomainRows::renewal( $r ),
			'kind'             => DomainRows::kind( $r ),
			'delegation'       => (string) $r->get( 'delegation' ),
			'parent_ds'        => true === $r->get( 'parent_ds' ),
			'import_error'     => (string) $r->get( 'import_error' ),
			'zone_unavailable' => $zone_unavailable,
			'rows'             => $rows,
			'rows_lazy'        => $rows_lazy,
			'notes'            => $has_editor ? RecordRoutes::notes( strtolower( (string) $r->get( 'domain' ) ), (int) ( $r->license()['user_id'] ?? 0 ) ) : array(),
			'transfer_price'   => $price,
			'transfer'         => $transfer,
			'fix'              => $dns_only ? null : TransferFix::view( $r ),
			'zone_pending'     => $zone_here,
			'adopt'            => $adopt,
			// DNSSEC and WHOIS privacy: null when the extension or the registrar does not offer them (nothing is shown then).
			'dnssec'           => $dns_only || ! $can ? null : Dnssec::view( $r ),
			'whois'            => $dns_only || ! $can ? null : self::whois( $r ),
		);

		$data['tabs']   = self::tabs( $data );
		$data['active'] = isset( $data['tabs'][ (string) ( $page['tab'] ?? '' ) ] ) ? (string) $page['tab'] : 'overview';

		return $data;
	}

	/**
	 * WHOIS privacy for the page: only where the registrar says the domain allows it (domainGetDomainResponseData.is_private_whois_allowed).
	 *
	 * @param Resource $r Domain service.
	 * @return array{on: bool}|null
	 */
	private static function whois( Resource $r ): ?array {
		return WhoisPrivacy::allowed( $r ) ? array( 'on' => WhoisPrivacy::enabled( $r ) ) : null;
	}

	/**
	 * The tabs of the page, slug => title, only the ones that have something to show.
	 *
	 * @param array<string, mixed> $d Values so far.
	 * @return array<string, string>
	 */
	private static function tabs( array $d ): array {
		$tabs = array( 'overview' => __( 'Overview', 'beltoft-services' ) );

		// The DNS records are ours to show and change only when our name servers answer for the domain.
		if ( ( $d['ours'] && ( $d['can'] || $d['off'] ) ) || $d['zone_pending'] ) {
			$tabs['dns'] = __( 'DNS records', 'beltoft-services' );
		}

		$tabs['nameservers'] = __( 'Name servers', 'beltoft-services' );

		if ( null !== $d['dnssec'] || null !== $d['whois'] ) {
			$tabs['security'] = __( 'Security', 'beltoft-services' );
		}

		if ( ( $d['can'] && ! $d['dns_only'] ) || null !== $d['transfer_price'] ) {
			$tabs['transfer'] = __( 'Transfer', 'beltoft-services' );
		}

		/**
		 * Filters the tabs of a domain page, slug => title, in the order they are shown. An extension adds its
		 * slug to beltoft_services_domain_page_tabs too and prints its pane on beltoft_services_domain_tab_pane.
		 * The slug danger is kept for the danger zone.
		 *
		 * @param array<string, string> $tabs        Tabs.
		 * @param int                   $resource_id The domain's resource id.
		 */
		$tabs = (array) apply_filters( 'beltoft_services_domain_tabs', $tabs, $d['r']->id() );

		return array_filter( array_map( 'strval', $tabs ), static fn( string $title ): bool => '' !== $title );
	}

	/**
	 * What the Overview says about the name servers of the domain.
	 *
	 * @param array<string, mixed> $d Values.
	 */
	public static function hosts_text( array $d ): string {
		if ( $d['dns_only'] ) {
			if ( 'ours' === $d['delegation'] ) {
				return __( 'Pointing at our name servers', 'beltoft-services' );
			}

			return 'other' === $d['delegation'] ? __( 'Not pointing here yet', 'beltoft-services' ) : __( 'Unable to check right now', 'beltoft-services' );
		}

		return $d['external'] || ! $d['ours'] ? __( 'Using other name servers', 'beltoft-services' ) : __( 'Using our name servers', 'beltoft-services' );
	}

	/**
	 * What the Overview says about who answers for the DNS records.
	 *
	 * @param array<string, mixed> $d Values.
	 */
	public static function dns_text( array $d ): string {
		if ( $d['off'] ) {
			return __( 'Paused', 'beltoft-services' );
		}

		return $d['ours'] ? __( 'Answered by our servers', 'beltoft-services' ) : __( 'Hosted elsewhere', 'beltoft-services' );
	}

	/**
	 * The next thing the customer has to do, as a sentence and the tab that holds it, or null.
	 *
	 * @param array<string, mixed> $d Values.
	 * @return array{text: string, tab: string, link: string}|null
	 */
	public static function next_step( array $d ): ?array {
		if ( $d['off'] ) {
			return array(
				'text' => __( 'DNS hosting is paused. Your records are kept but not answered.', 'beltoft-services' ),
				'tab'  => 'dns',
				'link' => __( 'See the records', 'beltoft-services' ),
			);
		}

		if ( $d['dns_only'] && 'ours' !== $d['delegation'] && $d['can'] ) {
			return array(
				'text' => __( 'This domain does not point at our name servers yet. Copy your DNS records here before you change the name servers at your registrar.', 'beltoft-services' ),
				'tab'  => 'nameservers',
				'link' => __( 'Show the name servers', 'beltoft-services' ),
			);
		}

		return null;
	}
}

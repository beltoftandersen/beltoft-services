<?php
/**
 * The tabs of one domain in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Domains;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Billing\TaxNote;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * One pane per tab of the classic domain page, each built from DomainPage::build(), the array the classic template prints, so the two
 * screens cannot state different facts. The panes are part of the cached view of a domain: they hold only what a write to the resource, the
 * subscription or the settings changes. What follows the clock (the renewal stage), the subscription's auto-renew switch and the nonces of
 * the form posts are in V2Views::live(). Nothing here is a secret: a transfer code is never in a pane (showing it is a call that asks for a
 * code first), and the DNS records are read by the page from the classic records route when the tab is opened.
 */
final class V2Panes {

	/**
	 * The panes, by tab slug (a tab the classic page does not offer has no pane).
	 *
	 * @param Resource             $r Domain.
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( Resource $r, array $d ): array {
		$tabs  = (array) $d['tabs'];
		$panes = array( 'overview' => self::overview( $d ) );

		if ( isset( $tabs['dns'] ) ) {
			$panes['dns'] = self::dns( $d );
		}

		if ( isset( $tabs['nameservers'] ) ) {
			$panes['nameservers'] = self::nameservers( $d );
		}

		if ( isset( $tabs['security'] ) ) {
			$panes['security'] = self::security( $d );
		}

		if ( isset( $tabs['transfer'] ) ) {
			$panes['transfer'] = self::transfer( $d );
		}

		if ( isset( $tabs['danger'] ) ) {
			$offer = DomainDanger::offer( $r, get_current_user_id() );

			if ( null !== $offer ) {
				$panes['danger'] = array(
					'kind'    => (string) $offer['kind'],
					'shown'   => HostName::display( (string) $d['domain'] ),
					'domain'  => strtolower( (string) $d['domain'] ),
					'expires' => (string) $d['expires'],
				);
			}
		}

		return $panes;
	}

	/**
	 * A sentence as plain text.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		return Text::plain_text( $text );
	}

	/**
	 * Overview: the facts the classic Overview lists, and its notes.
	 *
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, mixed>
	 */
	private static function overview( array $d ): array {
		$facts = array( array( 'label' => __( 'Service', 'beltoft-services' ), 'value' => (string) $d['kind'] ) );

		if ( ! $d['dns_only'] && '' !== $d['expires'] ) {
			$facts[] = array( 'label' => __( 'Registered until', 'beltoft-services' ), 'value' => (string) $d['expires'] );
		}

		if ( '' !== $d['renews'] ) {
			$facts[] = array( 'label' => __( 'Subscription', 'beltoft-services' ), 'value' => (string) $d['renews'] );
		}

		$facts[] = array( 'label' => __( 'Name servers', 'beltoft-services' ), 'value' => DomainPage::hosts_text( $d ) );

		if ( ! $d['dns_only'] ) {
			$facts[] = array( 'label' => __( 'Transfer lock', 'beltoft-services' ), 'value' => $d['locked'] ? __( 'Locked', 'beltoft-services' ) : __( 'Unlocked', 'beltoft-services' ) );
		}

		$facts[] = array( 'label' => __( 'DNS', 'beltoft-services' ), 'value' => DomainPage::dns_text( $d ) );

		$notes = array();

		if ( $d['dns_only'] && true === $d['parent_ds'] && 'ours' !== $d['delegation'] ) {
			$notes[] = __( 'This domain uses DNSSEC at your registrar. Remove the DS record there before you change the name servers, then wait a day.', 'beltoft-services' );
		}

		if ( $d['fix'] ) {
			$notes = array_merge( $notes, self::fix_notes( $d['fix'] ) );
		}

		if ( $d['transfer'] && ! $d['transfer']['in_use'] ) {
			$notes[] = 'first' === $d['transfer']['choice']
				? __( 'We have copied your DNS records here. The transfer starts when your domain uses our name servers, so your website and email keep working.', 'beltoft-services' )
				: __( 'We have copied your DNS records here. When the transfer is done we move your domain to our name servers, so your website and email keep working.', 'beltoft-services' );
		}

		if ( ( $d['dns_only'] || null !== $d['transfer'] ) && '' !== $d['import_error'] ) {
			/* translators: %s: the reason some records were not imported. */
			$notes[] = sprintf( __( 'Some imported records could not be added: %s. Add them in DNS records.', 'beltoft-services' ), $d['import_error'] );
		}

		$next = DomainPage::next_step( $d );

		return array(
			'facts' => $facts,
			'notes' => array_map( array( __CLASS__, 'plain' ), $notes ),
			'next'  => $next && isset( $d['tabs'][ $next['tab'] ] ) ? array( 'text' => $next['text'], 'tab' => $next['tab'], 'link' => $next['link'] ) : null,
			// A transfer that waits for the customer: which form the page draws (a new transfer code, or Check now). The sentences are in notes.
			'fix'   => $d['fix'] ? array( 'reason' => (string) $d['fix']['reason'] ) : null,
			// The classic page links to the Name servers tab under the note that the DNS records were copied.
			'ns_link' => $d['transfer'] && ! $d['transfer']['in_use'] && isset( $d['tabs']['nameservers'] ) ? (string) $d['tabs']['nameservers'] : '',
		);
	}

	/**
	 * The sentences of a transfer that waits for the customer.
	 *
	 * @param array<string, string> $fix TransferFix::view().
	 * @return string[]
	 */
	private static function fix_notes( array $fix ): array {
		$who = '' !== $fix['registrar'] ? $fix['registrar'] : __( 'your current registrar', 'beltoft-services' );

		if ( 'auth_refused' === $fix['reason'] ) {
			return array(
				__( 'The transfer code was not accepted.', 'beltoft-services' ),
				/* translators: %s: the current registrar. */
				sprintf( __( 'Ask %s for a new transfer code (also called auth code or EPP code). You find it in the domain settings there. Enter the new code here and we send the transfer again.', 'beltoft-services' ), $who ),
			);
		}

		/* translators: %s: the current registrar. */
		return array( sprintf( __( 'The domain is locked at %s. Unlock it there (the setting is called transfer lock or registrar lock), then click Check now.', 'beltoft-services' ), $who ) );
	}

	/**
	 * DNS records tab: what the classic tab says around the editor. The records themselves are read by the page from the records route.
	 *
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, mixed>
	 */
	private static function dns( array $d ): array {
		$notes = array();

		if ( $d['off'] ) {
			$notes[] = __( 'DNS hosting is paused. Your records are kept but not answered.', 'beltoft-services' );
		}

		if ( $d['transfer'] && $d['transfer']['in_use'] ) {
			$notes[] = __( 'In use: your domain uses our name servers.', 'beltoft-services' );
		}

		if ( $d['transfer'] && ! $d['transfer']['in_use'] ) {
			/* translators: %s: the name servers the domain uses now. */
			$notes[] = sprintf( __( 'Not in use yet: your domain still uses %s. These records were copied from there. Check them and change what you need.', 'beltoft-services' ), implode( ', ', $d['transfer']['current'] ) );
		}

		$review = $d['transfer'] && $d['transfer']['review'];

		return array(
			'zone'   => strtolower( (string) $d['domain'] ),
			'off'    => (bool) $d['off'],
			'notes'  => array_map( array( __CLASS__, 'plain' ), $notes ),
			'review' => $review ? array( 'imported' => (bool) $d['transfer']['imported'], 'error' => '' !== $d['import_error'] ? self::plain( sprintf( /* translators: %s: the reason some records were not imported. */ __( 'Some records could not be added: %s.', 'beltoft-services' ), $d['import_error'] ) ) : '' ) : null,
			// The zone file import is there while the zone answers (not while DNS hosting is paused).
			'import' => ! $d['off'],
		);
	}

	/**
	 * Name servers tab.
	 *
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, mixed>
	 */
	private static function nameservers( array $d ): array {
		$notes = array();
		$t     = $d['transfer'];
		$lead  = $t && ! $t['in_use'] && $d['hosts'] ? __( 'Your domain still uses these name servers:', 'beltoft-services' ) : '';

		$ours = array();

		if ( $t && $t['review'] ) {
			$notes[] = __( 'First import or check your DNS records. The name server instructions follow after that.', 'beltoft-services' );
		} elseif ( $t && ! $t['in_use'] ) {
			$ours    = array_values( array_map( 'strval', (array) $t['ours'] ) );
			$notes[] = 'first' === $t['choice']
				? __( 'To go on with the transfer, set these name servers at your current registrar. We send the transfer when your domain uses them. This can take a few hours.', 'beltoft-services' )
				: __( 'The transfer goes ahead with the name servers above. When it is done we move your domain to these name servers, and the DNS records copied here start to answer.', 'beltoft-services' );

			if ( $t['waiting'] && $t['checked'] > 0 ) {
				/* translators: %s: time of the last check. */
				$notes[] = sprintf( __( 'Last checked %s. Your domain does not use our name servers yet.', 'beltoft-services' ), wp_date( (string) get_option( 'time_format' ), $t['checked'] ) );
			}
		} elseif ( $t && 'first' === $t['choice'] && $t['in_use'] && 'ready' !== (string) $d['r']->get( 'state' ) ) {
			$notes[] = __( 'Your domain uses our name servers. The transfer is with the registry now. Your current registrar can take up to 5 days to release the domain. Approve the transfer at your current registrar, or in the email they send, to finish sooner.', 'beltoft-services' );
		}

		$adopt = $d['adopt'];

		return array(
			'lead'     => $lead,
			'hosts'    => array_values( array_map( 'strval', $d['hosts'] ) ),
			'external' => (bool) $d['external'],
			'ours'     => (bool) $d['ours'],
			'dns_only' => (bool) $d['dns_only'],
			'can'      => (bool) $d['can'],
			'custom'   => $d['ours'] ? '' : implode( ', ', $d['hosts'] ),
			'ours_list' => $ours,
			'notes'    => array_map( array( __CLASS__, 'plain' ), $notes ),
			// What a transfer in progress offers: the form of the step it is at.
			'transfer' => $t ? array(
				'step'     => $t['review'] ? 'review' : ( ! $t['in_use'] ? 'copy' : ( 'first' === $t['choice'] && 'ready' !== (string) $d['r']->get( 'state' ) ? 'registry' : '' ) ),
				'waiting'  => (bool) $t['waiting'],
				'registry' => (bool) $t['registry'],
				'dns_tab'  => isset( $d['tabs']['dns'] ) ? (string) $d['tabs']['dns'] : '',
			) : null,
			'adopt'    => $adopt ? self::adopt( $adopt ) : null,
		);
	}

	/**
	 * The "Use Beltoft DNS" block: the step the customer is at, and the sentences of that step.
	 *
	 * @param array<string, mixed> $adopt DnsAdopt::view().
	 * @return array<string, mixed>
	 */
	private static function adopt( array $adopt ): array {
		$step = ! $adopt['started'] ? 'start' : ( ! $adopt['reviewed'] ? 'confirm' : 'switch' );

		return array(
			'step'     => $step,
			'imported' => (bool) $adopt['imported'],
			'error'    => '' !== (string) $adopt['error'] ? self::plain( sprintf( /* translators: %s: the reason some records were not imported. */ __( 'Some records could not be added: %s.', 'beltoft-services' ), $adopt['error'] ) ) : '',
			'brand'    => \BeltoftServices\Brand::name(),
		);
	}

	/**
	 * Security tab: DNSSEC and WHOIS privacy.
	 *
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, mixed>
	 */
	private static function security( array $d ): array {
		$dnssec = null;

		if ( is_array( $d['dnssec'] ) ) {
			$view   = $d['dnssec'];
			$dnssec = array(
				'ours'        => (bool) $view['ours'],
				'on'          => (bool) $view['on'],
				'turning_off' => (bool) $view['turning_off'],
				'offered'     => array_keys( (array) $view['offered'] ),
				'keys'        => array_values( array_map(
					static fn( $key ) => array(
						'id'       => (string) $key['id'],
						'alg'      => (int) $key['alg'],
						'flags'    => (int) $key['flags'],
						'protocol' => (int) $key['protocol'],
						'pub_key'  => (string) $key['pub_key'],
						'readonly' => (bool) $key['readonly'],
					),
					(array) $view['keys']
				) ),
				'algs'        => array_values( array_map( 'intval', (array) $view['algs'] ) ),
				'max'         => (int) $view['max'],
				'full'        => (bool) $view['full'],
				'max_text'    => sprintf(
					/* translators: %d: the number of keys the extension allows */
					_n( 'This extension allows %d key. We email you a code to confirm a change.', 'This extension allows up to %d keys. We email you a code to confirm a change.', (int) $view['max'], 'beltoft-services' ),
					(int) $view['max']
				),
			);
		}

		return array(
			'dnssec' => $dnssec,
			'whois'  => is_array( $d['whois'] ) ? array( 'on' => (bool) $d['whois']['on'] ) : null,
		);
	}

	/**
	 * Transfer tab: moving the registration here (DNS hosting only) and the way out.
	 *
	 * @param array<string, mixed> $d DomainPage::build().
	 * @return array<string, mixed>
	 */
	private static function transfer( array $d ): array {
		$in = null;

		if ( null !== $d['transfer_price'] ) {
			$product = Cart::domain_product();
			$in      = array(
				'domain' => (string) $d['domain'],
				'cart'   => esc_url_raw( rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/domains/cart' ) ),
				'text' => self::plain(
					sprintf(
						/* translators: %s: transfer price per year */
						TaxNote::pick( $product, __( 'At your current registrar, turn off DNSSEC if it is on, unlock the domain and copy the transfer code (also called auth or EPP code). The transfer adds one year to the registration: %s per year, excluding VAT.', 'beltoft-services' ), __( 'At your current registrar, turn off DNSSEC if it is on, unlock the domain and copy the transfer code (also called auth or EPP code). The transfer adds one year to the registration: %s per year, including VAT.', 'beltoft-services' ), __( 'At your current registrar, turn off DNSSEC if it is on, unlock the domain and copy the transfer code (also called auth or EPP code). The transfer adds one year to the registration: %s per year.', 'beltoft-services' ) ),
						TaxNote::html( (float) $d['transfer_price'], 'domain-transfer', array( 'product' => $product ) )
					)
				),
			);
		}

		return array(
			'in'  => $in,
			'out' => $d['can'] && ! $d['dns_only'] ? array( 'locked' => (bool) $d['locked'] ) : null,
		);
	}
}

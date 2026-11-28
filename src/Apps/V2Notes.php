<?php
/**
 * The sentences of the App tab in the v2 dashboard: the state of the domain change, the own-domain wait, the www name and the other notes. The
 * words are the ones templates/account/app.php prints (same msgids), put together here as plain text.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Apps;

use BeltoftServices\Domains\HostName;

defined( 'ABSPATH' ) || exit;

final class V2Notes {

	/**
	 * What DNS said about a name the customer must point at the server, as a sentence.
	 *
	 * @param string $reason none, other, aaaa, unreachable or ''.
	 */
	public static function dns_reason( string $reason ): string {
		return match ( $reason ) {
			'none'        => __( 'The name has no A record yet.', 'beltoft-services' ),
			'other'       => __( 'The name has an A record, but it does not point to this server only. Remove the other addresses.', 'beltoft-services' ),
			'aaaa'        => __( 'The name points to this server, but it also has an AAAA record. Remove the AAAA record, because this server has no IPv6 address.', 'beltoft-services' ),
			'unreachable' => __( 'The name could not be looked up. We will try again.', 'beltoft-services' ),
			default       => __( 'We have not looked yet. We check soon.', 'beltoft-services' ),
		};
	}

	/**
	 * The state block of a domain change.
	 *
	 * @param array<string, mixed> $c Change view (AppTab::change_view()).
	 * @return array{tone: string, status: string, hints: array<int, string>}
	 */
	public static function change( array $c ): array {
		$state = (string) $c['state'];
		$new   = (string) $c['name'];
		$ip    = (string) $c['ip'];
		$out   = array( 'tone' => 'off', 'status' => '', 'hints' => array() );

		if ( 'applying' === $state ) {
			$out['tone']   = 'busy';
			/* translators: %s: a domain name */
			$out['status'] = sprintf( __( 'Changing the address to %s', 'beltoft-services' ), $new );
			$out['hints'][] = 'slow' === (string) $c['reason'] ? __( 'The change is taking longer than expected. We have been told and are looking at it.', 'beltoft-services' ) : __( 'The app keeps answering on the current address until the new one works. This takes a few minutes.', 'beltoft-services' );
		} elseif ( 'waiting' === $state ) {
			$out['tone']   = 'busy';
			$out['status'] = __( 'Waiting for your DNS record', 'beltoft-services' );
			$record        = '';

			if ( '' !== $ip && '' !== (string) $c['www'] ) {
				/* translators: 1: domain name, 2: www name, 3: server IPv4 address */
				$record = sprintf( __( 'Point A records for %1$s and %2$s to %3$s.', 'beltoft-services' ), $new, (string) $c['www'], $ip );
			} elseif ( '' !== $ip ) {
				/* translators: 1: domain name, 2: server IPv4 address */
				$record = sprintf( __( 'Point an A record for %1$s to %2$s.', 'beltoft-services' ), $new, $ip );
			}

			$out['hints'][] = trim( $record . ' ' . self::dns_reason( (string) $c['reason'] ) );
			/* translators: 1: minutes between two looks, 2: a date */
			$out['hints'][] = sprintf( __( 'We check every %1$d minutes until %2$s. When the name points to this server, the app switches to it. Until then nothing changes and the app keeps answering on the current address.', 'beltoft-services' ), (int) $c['minutes'], (string) $c['deadline'] );
		} elseif ( 'failed' === $state ) {
			$out['tone']   = 'bad';
			/* translators: %s: a domain name */
			$out['status'] = sprintf( __( 'The address was not changed to %s', 'beltoft-services' ), $new );
			$cert          = 'change' === (string) $c['mode'];
			$reason        = match ( (string) $c['reason'] ) {
				'certificate' => $cert
					? __( 'A certificate could not be issued for the name. Try again in a few minutes. If it fails again, contact support.', 'beltoft-services' )
					: __( 'A certificate could not be issued for the name. Check that its A record points to this server and that no CAA record blocks it.', 'beltoft-services' ),
				'timeout'     => __( 'The name did not point to this server in time.', 'beltoft-services' ),
				'agent'       => __( 'The server did not answer. Check that it is running.', 'beltoft-services' ),
				'late'        => __( 'The change did not finish in time, so everything was put back.', 'beltoft-services' ),
				'rollback'    => __( 'The change failed and could not be put back. We are looking at it.', 'beltoft-services' ),
				'busy'        => __( 'Another change was still running. Try again in a few minutes.', 'beltoft-services' ),
				'caddy', 'app', 'probe' => __( 'The app did not answer on the new address, so everything was put back.', 'beltoft-services' ),
				default       => __( 'The change could not be finished.', 'beltoft-services' ),
			};
			$tail          = 'rollback' === (string) $c['reason'] ? '' : ( 'certificate' === (string) $c['reason'] && $cert
				? __( 'The app still answers on the current address.', 'beltoft-services' )
				: __( 'The app still answers on the current address. You can try again. If it fails again, contact support.', 'beltoft-services' ) );
			$out['hints'][] = trim( $reason . ' ' . $tail );
		} elseif ( '' !== (string) $c['changed'] ) {
			/* translators: %s: a date */
			$out['hints'][] = sprintf( __( 'The address was changed on %s. Links saved elsewhere or inside the app, such as posts, webhook addresses or emails already sent, still name the old address. Update them yourself.', 'beltoft-services' ), (string) $c['changed'] );
		} elseif ( '' !== (string) $c['why'] ) {
			$out['hints'][] = (string) $c['why'];
		}

		return $out;
	}

	/**
	 * The questions asked before a domain change starts, for the mode the customer picked.
	 *
	 * @param array<string, mixed> $c Change view.
	 * @return array{change: array<int, string>, own: array<int, string>}
	 */
	public static function confirm( array $c ): array {
		$ip   = (string) $c['ip'];
		$days = (int) $c['days'];
		$mins = (int) $c['minutes'];
		$own  = '' !== $ip
			/* translators: 1: server IPv4 address, 2: number of days, 3: minutes between two looks */
			? sprintf( _n( 'We change no DNS records. Add an A record that points the name to %1$s. We check every %3$d minutes for up to %2$d day, and switch when the name points to this server. Until then nothing changes.', 'We change no DNS records. Add an A record that points the name to %1$s. We check every %3$d minutes for up to %2$d days, and switch when the name points to this server. Until then nothing changes.', $days, 'beltoft-services' ), $ip, $days, $mins )
			/* translators: 1: number of days, 2: minutes between two looks */
			: sprintf( _n( 'We change no DNS records. Add an A record that points the name to this server. We check every %2$d minutes for up to %1$d day, and switch when the name points to this server. Until then nothing changes.', 'We change no DNS records. Add an A record that points the name to this server. We check every %2$d minutes for up to %1$d days, and switch when the name points to this server. Until then nothing changes.', $days, 'beltoft-services' ), $days, $mins );
		$last = __( 'Links saved elsewhere or inside the app, such as posts, webhook addresses or emails already sent, still name the old address. We do not change them. Update them yourself.', 'beltoft-services' );

		return array(
			'change' => array(
				__( 'The app keeps answering on the current address until the new one works. Then the app switches to the new address. This can take up to a minute, and the current address stops working.', 'beltoft-services' ),
				__( 'We add an A record for the new name to your domain on our name servers. Your other records are not changed.', 'beltoft-services' ),
				$last,
			),
			'own'    => array(
				__( 'The app keeps answering on the current address until the new one works. Then the app switches to the new address, and the current address stops working.', 'beltoft-services' ),
				$own,
				$last,
			),
		);
	}

	/**
	 * The notes under the App tab, each with a tone (info, warn).
	 *
	 * @param array<string, mixed> $v    AppTab::view().
	 * @param string               $kind View kind.
	 * @return array<int, array{tone: string, text: string}>
	 */
	public static function notes( array $v, string $kind ): array {
		$notes = array();
		$own   = (array) $v['own'];
		$www   = (array) $v['www'];

		if ( $v['domain_failed'] ) {
			$text = sprintf(
				/* translators: %s: a domain name */
				__( 'The domain %s could not be pointed at this server. Check the domain in your DNS settings.', 'beltoft-services' ),
				(string) HostName::display( (string) $v['domain_wanted'] )
			);
			$text .= '' !== $v['domain_reason'] ? ' ' . $v['domain_reason'] : '';
			$text .= 'failed' === $kind ? '' : ' ' . __( 'The app uses the server address instead.', 'beltoft-services' );
			$notes[] = array( 'tone' => 'warn', 'text' => $text );
		}

		if ( '' !== (string) $own['name'] && 'waiting' === $own['state'] && 'dns' !== $kind ) {
			if ( '' !== (string) $own['ip'] && '' !== (string) $www['name'] ) {
				/* translators: 1: domain name, 2: www name, 3: server IPv4 address */
				$text = sprintf( __( 'Point A records for %1$s and %2$s to %3$s. We check them once the server is ready, and the app is installed with HTTPS when the first name points to the server. The www name is added when its record is there too.', 'beltoft-services' ), (string) $own['name'], (string) $www['name'], (string) $own['ip'] );
			} elseif ( '' !== (string) $own['ip'] ) {
				/* translators: 1: domain name, 2: server IPv4 address */
				$text = sprintf( __( 'Point an A record for %1$s to %2$s. We check it once the server is ready, and the app is installed with HTTPS when the name points to the server.', 'beltoft-services' ), (string) $own['name'], (string) $own['ip'] );
			} else {
				/* translators: %s: domain name */
				$text = sprintf( __( 'When the server has its address you can point an A record for %s to it here. The app is installed with HTTPS when the name points to the server.', 'beltoft-services' ), (string) $own['name'] );
			}

			$notes[] = array( 'tone' => 'info', 'text' => $text );
		}

		if ( 'ready' === $kind && '' !== (string) $www['name'] && in_array( $www['state'], array( 'waiting', 'applying', 'live' ), true ) ) {
			if ( 'live' === $www['state'] ) {
				/* translators: 1: www name, 2: domain name */
				$text = sprintf( __( '%1$s is served too and redirects to %2$s.', 'beltoft-services' ), (string) HostName::display( (string) $www['name'] ), (string) HostName::display( (string) $v['domain'] ) );
			} elseif ( 'applying' === $www['state'] ) {
				/* translators: %s: www name */
				$text = sprintf( __( '%s: the A record was found, adding it to the server.', 'beltoft-services' ), (string) $www['name'] );
			} else {
				/* translators: %s: www name */
				$text = sprintf( __( '%s: waiting for the A record', 'beltoft-services' ), (string) $www['name'] );

				if ( '' !== (string) $www['ip'] ) {
					/* translators: %s: server IPv4 address */
					$text .= ' ' . sprintf( __( 'Point an A record for it to %s and we add it within about ten minutes.', 'beltoft-services' ), (string) $www['ip'] );
				}

				$text .= ' ' . match ( (string) $www['reason'] ) {
					'other' => __( 'It has an A record, but it does not point to this server only.', 'beltoft-services' ),
					'aaaa'  => __( 'It also has an AAAA record, which this server cannot answer. Remove the AAAA record.', 'beltoft-services' ),
					default => '',
				};
			}

			$notes[] = array( 'tone' => 'info', 'text' => trim( $text ) );
		}

		if ( 'timeout' === $own['state'] ) {
			$notes[] = array( 'tone' => 'warn', 'text' => sprintf(
				/* translators: 1: domain name, 2: number of days */
				_n( 'The name %1$s did not point to this server within %2$d day, so the app was installed on the server address, without HTTPS. You can reinstall the server and choose the domain again.', 'The name %1$s did not point to this server within %2$d days, so the app was installed on the server address, without HTTPS. You can reinstall the server and choose the domain again.', (int) $own['days'], 'beltoft-services' ),
				(string) $own['name'],
				(int) $own['days']
			) );
		}

		if ( '' !== $v['domain_wanted'] && '' === $v['domain'] && ! $v['domain_failed'] ) {
			/* translators: %s: domain name the customer selected. */
			$notes[] = array( 'tone' => 'info', 'text' => sprintf( __( 'We will point %s at this server when the server is ready.', 'beltoft-services' ), (string) HostName::display( (string) $v['domain_wanted'] ) ) );
		}

		if ( '' !== $v['url'] && ! $v['secure'] && 'ready' === $kind ) {
			$notes[] = array( 'tone' => 'warn', 'text' => __( 'This address is not encrypted. Add a domain to use HTTPS before you enter real data.', 'beltoft-services' ) );
		}

		if ( '' !== $v['domain_left'] ) {
			/* translators: %s: old domain name. */
			$notes[] = array( 'tone' => 'info', 'text' => sprintf( __( 'The DNS record for %s was not made by us, so it was left in place.', 'beltoft-services' ), (string) $v['domain_left'] ) . ( '' !== $v['domain_left_url'] ? ' ' . __( 'You can remove it in DNS records.', 'beltoft-services' ) : '' ), 'url' => (string) $v['domain_left_url'] );
		}

		if ( '' !== $v['newer'] || $v['retired'] ) {
			$text = '' !== $v['newer'] ? sprintf(
				/* translators: %s: a version such as WordPress 7.2.0 */
				__( 'A newer version is available: %s. Updating the app is up to you; the documentation explains how. You can also reinstall the server with the newer version, which erases everything on it.', 'beltoft-services' ),
				(string) $v['newer']
			) : '';
			$text .= $v['retired'] ? ' ' . __( 'This version is no longer offered for new servers.', 'beltoft-services' ) : '';
			$notes[] = array( 'tone' => 'info', 'text' => trim( $text ) );
		}

		return $notes;
	}
}

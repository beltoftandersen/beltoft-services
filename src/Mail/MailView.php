<?php
/**
 * What the customer sees of an email domain: one plain array for the account page and the REST route.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

use BeltoftServices\Domains\DnsWatchSettings;
use BeltoftServices\Domains\DnsRecordsGuide;
use BeltoftServices\Domains\HostName;
use BeltoftServices\Domains\ManualCheck;
use BeltoftServices\Domains\Ownership;
use BeltoftServices\Jobs;
use BeltoftServices\Progress;
use BeltoftServices\Resource;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing secret is in the array: a mailbox only says whether a password can still be shown. The mailboxes and the
 * aliases are read from the mail server, so a caller asks for them with $want; the rest comes from what the site stored.
 */
final class MailView {

	/** The ports a mail program uses. */
	public const IMAP_PORT = 993;
	public const SMTP_SSL  = 465;
	public const SMTP_TLS  = 587;
	public const POP_PORT  = 995;

	/** The times of the customer's Check now presses of the last hour (Domains\ManualCheck). */
	public const MANUAL_META = 'mail_dns_manual';

	/**
	 * The view.
	 *
	 * @param Resource           $r    Resource.
	 * @param array<int, string> $want    Parts to read from the mail server: mailboxes, aliases.
	 * @param bool               $measure Whether to count what the plan uses by asking the mail server (the v2 page's cached part asks for none).
	 * @return array<string, mixed>
	 */
	public static function data( Resource $r, array $want = array( 'mailboxes', 'aliases' ), bool $measure = true ): array {
		$state  = (string) $r->get( 'state' );
		$ready  = null === MailGuard::check( $r );
		$kind   = $ready ? 'ready' : ( 'paused' === $state ? 'paused' : ( 'failed' === $state ? 'failed' : ( in_array( $state, array( 'deleting', 'deleted' ), true ) ? 'removed' : 'building' ) ) );
		$limits = MailGuard::limits( $r );
		$out    = array(
			'id'        => $r->id(),
			'domain'    => MailGuard::domain( $r ),
			'included'  => (string) apply_filters( 'beltoft_services_mail_included_label', '', $r ),
			'kind'      => $kind,
			// The same words as the list row and the head of the page.
			'status'    => \BeltoftServices\Account\ServiceArea::state( $r )[0],
			'ready'     => $ready,
			'limits'    => $limits,
			'mailboxes' => null,
			'aliases'   => null,
			'errors'    => array(),
			'dns'       => self::dns( $r, $kind ),
			// The date a paused service keeps its mailboxes and mail until ('' when nothing is deleted or no date is known).
			'kept_until' => 'paused' === $kind ? MailDnsState::kept_until( $r ) : '',
			'send_held' => $ready && MailHold::held( $r ),
			'hold_text' => $ready ? MailHold::notice( $r ) : '',
			'connect'   => self::connect( MailGuard::domain( $r ) ),
			'send'      => array(
				'mailbox_day'   => MailSettings::override( $r, 'day', (int) Settings::get( 'mail_rl_day' ) ),
				'domain_minute' => MailSettings::override( $r, 'minute', (int) Settings::get( 'mail_rl_minute' ) ),
			),
			'forward_external' => (bool) Settings::get( 'mail_allow_external_forward' ),
			'plan'      => self::plan( $r ),
			'counts'    => array( 'mailboxes' => (int) $r->get( 'mail_boxes' ), 'aliases' => 0 ),
			'delete_word' => MailRoutes::CONFIRM_DELETE,
			'task'      => self::task( $r ),
		);

		if ( ! $ready ) {
			return $out;
		}

		if ( in_array( 'mailboxes', $want, true ) ) {
			$rows = Mailboxes::all( $r );

			if ( is_wp_error( $rows ) ) {
				$out['errors']['mailboxes'] = $rows->get_error_message();
			} else {
				$out['mailboxes']           = $rows;
				$out['counts']['mailboxes'] = count( $rows );
				self::remember( $r, count( $rows ) );
			}
		}

		if ( in_array( 'aliases', $want, true ) ) {
			$rows = Aliases::all( $r );

			if ( is_wp_error( $rows ) ) {
				$out['errors']['aliases'] = $rows->get_error_message();
			} else {
				$out['aliases']           = $rows;
				$out['counts']['aliases'] = count( $rows );
			}
		}

		if ( ! $measure ) {
			return $out;
		}

		$out['plan']['used'] = MailPlan::used( MailPlan::root( $r ) );

		// The way to a larger plan is only looked up when the plan is full: it is all the page uses it for.
		if ( $out['plan']['used']['mailboxes'] >= $limits['mailboxes'] ) {
			$out['plan']['upgrade'] = MailPlan::larger_plan_url( MailPlan::root( $r ) );
		}

		return $out;
	}

	/**
	 * The sentence a service that is not ready says on its page, by kind (building, paused, failed, removed). An empty one says nothing:
	 * while the ownership proof is missing the page head already says so.
	 *
	 * @param array<string, mixed> $view data().
	 * @return array<string, string>
	 */
	public static function wait_text( array $view ): array {
		$days = DnsWatchSettings::wait_days( MailDnsWatch::ID );

		return array(
			'building' => null !== $view['dns']['proof']
				? ''
				: __( 'Your email domain is being set up. Mailboxes can be made when it is ready. You can leave this page.', 'beltoft-services' ),
			'paused'   => '' !== (string) $view['kept_until']
				? sprintf( /* translators: %s: a date such as 12 January 2027 */ __( 'Your email service is paused. Mail to your addresses is not delivered until it is active again. Mailboxes and mail are kept until %s.', 'beltoft-services' ), $view['kept_until'] )
				: __( 'Your email service is paused. Mail to your addresses is not delivered until it is active again.', 'beltoft-services' ),
			'failed'   => 'open' === $view['dns']['retry']['state']
				? sprintf( /* translators: 1: number of days the record was waited for, 2: a date such as 12 January */ _n( 'The ownership record was not found in %1$d day. You can try again until %2$s.', 'The ownership record was not found in %1$d days. You can try again until %2$s.', $days, 'beltoft-services' ), $days, $view['dns']['retry']['until'] )
				: ( 'expired' === $view['dns']['retry']['state']
					? sprintf( /* translators: %d: number of days the record was waited for. */ _n( 'The ownership record was not found in %d day, and the time to try again is over. Order the email domain again.', 'The ownership record was not found in %d days, and the time to try again is over. Order the email domain again.', $days, 'beltoft-services' ), $days )
					: __( 'Your email domain could not be set up. We have been told about the problem. Please contact support.', 'beltoft-services' ) ),
			'removed'  => __( 'This email service has been removed.', 'beltoft-services' ),
		);
	}

	/**
	 * A size in words: 5 GB, 2.5 GB, 500 MB.
	 *
	 * @param int $mb Megabytes.
	 */
	public static function size( int $mb ): string {
		return $mb >= 1024 ? sprintf( /* translators: %s: size in GB, such as 5 or 2.5 */ __( '%s GB', 'beltoft-services' ), (string) round( $mb / 1024, 1 ) ) : sprintf( /* translators: %d: size in MB */ __( '%d MB', 'beltoft-services' ), $mb );
	}

	/**
	 * The change of the domain that runs in the background (a new mailbox, a new password, the DNS check): whether one is pending and
	 * how the last one ended. The outcome is the shared last_result of the resource.
	 *
	 * @param Resource $r Resource.
	 * @return array{working: bool, action: string, label: string, last_result: array<string, mixed>|null}
	 */
	private static function task( Resource $r ): array {
		$marker = Progress::pending( $r );
		$last   = $r->get( Jobs::RESULT );

		return array(
			'working'     => null !== $marker,
			'action'      => $marker ? $marker['action'] : '',
			'label'       => $marker ? $marker['label'] : '',
			'last_result' => is_array( $last ) && in_array( $last['action'] ?? '', Mailboxes::ACTIONS, true ) ? \BeltoftServices\JobActions::shown( $last ) : null,
		);
	}

	/**
	 * The plan the domain belongs to: counts, limits, its domains, whether this is the first one, and the plan root.
	 *
	 * @param Resource $r Resource.
	 * @return array<string, mixed>
	 */
	private static function plan( Resource $r ): array {
		$root    = MailPlan::root( $r );
		$members = MailPlan::counted( $root );

		return array(
			'used'       => MailPlan::cached( $root ),
			'upgrade'    => '',
			'limits'     => MailPlan::limits( $r ),
			'domains'    => array_values( array_filter( array_map( array( MailGuard::class, 'domain' ), $members ) ) ),
			'is_root'    => $root->id() === $r->id(),
			'root'       => array( 'id' => $root->id(), 'domain' => MailGuard::domain( $root ), 'name' => \BeltoftLicenses\Account\View::product_name( $root->license() ) ),
			'root_ready' => 'ready' === (string) $root->get( 'state' ) && 'ready' === (string) $root->get( 'desired' ),
			'members'    => array_map(
				static fn( Resource $m ): array => array( 'id' => $m->id(), 'domain' => MailGuard::domain( $m ), 'is_root' => $m->id() === $root->id() ),
				$members
			),
		);
	}

	/**
	 * Remembers how many mailboxes the domain has, for the list of domains (which does not ask the mail server).
	 *
	 * @param Resource $r     Resource.
	 * @param int      $count Mailboxes.
	 */
	public static function remember( Resource $r, int $count ): void {
		if ( (int) $r->get( 'mail_boxes' ) === $count ) {
			return;
		}

		$r->locked(
			static function () use ( $r, $count ): bool {
				$fresh = Resource::find( $r->id() );

				return $fresh && $fresh->set( array( 'mail_boxes' => $count ) );
			}
		);
	}

	/**
	 * The DNS records with their status, and what the customer is waiting for.
	 *
	 * @param Resource $r    Resource.
	 * @param string   $kind ready, building, paused, failed or removed.
	 * @return array<string, mixed>
	 */
	private static function dns( Resource $r, string $kind ): array {
		$domain = MailGuard::domain( $r );
		$mode   = (string) $r->get( 'mail_mode' );
		$mode   = '' !== $mode ? $mode : ( MailDomain::on_our_servers( $domain, (int) ( $r->license()['user_id'] ?? 0 ) ) ? 'ours' : 'external' );
		$rows   = array();

		foreach ( (array) $r->get( 'mail_records' ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$rows[] = array(
				'key'      => (string) ( $row['key'] ?? '' ),
				'seen'     => array_map( 'strval', array_slice( (array) ( $row['seen'] ?? array() ), 0, 3 ) ),
				'merged'   => (string) ( $row['merged'] ?? '' ),
				'name'     => '@' === ( $row['name'] ?? '' ) ? $domain : (string) ( $row['name'] ?? '' ) . '.' . $domain,
				'type'     => (string) ( $row['type'] ?? '' ),
				'priority' => isset( $row['priority'] ) ? (int) $row['priority'] : null,
				'value'    => (string) ( $row['value'] ?? '' ),
				'status'   => in_array( $row['status'] ?? '', array( 'ok', 'conflict' ), true ) ? (string) $row['status'] : 'missing',
				'reason'   => MailDns::reason_text( (string) ( $row['reason'] ?? '' ) ),
				'code'     => (string) ( $row['reason'] ?? '' ),
			);
		}

		// The proof record, while the customer has not shown that the domain is theirs.
		$proof = null;

		// Not shown when the customer has proven the domain already (a zone of ours, a record for another service).
		$user = (int) ( $r->license()['user_id'] ?? 0 );

		if ( 'external' === $mode && ! in_array( 'proof', (array) $r->get( 'steps' ), true ) && ( (int) $r->get( 'mail_proof_until' ) > 0 || '' !== MailDomain::legacy_token( $r ) ) && in_array( $kind, array( 'building' ), true ) && ! Ownership::proven( $user, $domain ) ) {
			$proof = MailDomain::proof_record( $domain, $user );
		}

		// A failed proof can be tried again for a while: the proof record is shown again, with the button.
		$retry = array( 'state' => MailRetry::state( $r ), 'until' => '' );

		if ( 'open' === $retry['state'] ) {
			$retry['until'] = wp_date( get_option( 'date_format' ), MailRetry::until( $r ) );
			$proof          = MailDomain::proof_record( $domain, $user );
		}

		$checked = (int) $r->get( 'mail_dns_checked' );
		$status  = (string) $r->get( 'mail_dns' );
		$word    = MailDnsState::of( $r );
		$state   = in_array( $status, array( 'ok', 'timeout' ), true ) ? $status : ( array() === $rows ? '' : 'waiting' );
		$can     = 'ready' === $kind && array() !== $rows && 'ok' !== $status;
		$next    = $can ? ManualCheck::next( $r, self::MANUAL_META, DnsWatchSettings::check_gap( MailDnsWatch::ID ), DnsWatchSettings::check_per_hour( MailDnsWatch::ID ) ) : 0;

		return array(
			'mode'       => $mode,
			'state'      => $word,
			'word'       => MailDnsState::word( $r ),
			'tone'       => MailDnsState::tone( $r ),
			'notice'     => 'ready' === $kind ? MailDnsState::notice( $r, \BeltoftServices\Domains\HostName::display( $domain ) ) : '',
			'status'     => $state,
			'rows'       => $rows,
			'proof'      => $proof,
			'retry'      => $retry,
			'can_check'  => $can,
			'next'       => $next,
			'next_text'  => $next > 0 ? ManualCheck::text( $next ) : '',
			'checked'    => $checked > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $checked ) : '',
			'checked_at' => $checked,
			'days'       => DnsWatchSettings::wait_days( MailDnsWatch::ID ),
			'guide'      => self::guide( $domain, $mode, $rows, $proof, $state, $can, $checked, $next, 'open' === $retry['state'] ),
		);
	}

	/**
	 * The DNS guide of the domain as the shared renderer takes it (Domains\DnsRecordsGuide), or null when there is nothing
	 * to show yet: the proof record first, then the records of the domain.
	 *
	 * @param string                               $domain  Domain.
	 * @param string                               $mode    ours or external.
	 * @param array<int, array<string, mixed>>     $rows    Rows of dns().
	 * @param array{name:string,type:string,value:string}|null $proof The proof record while it is asked for.
	 * @param string                               $state   ok, timeout, waiting or ''.
	 * @param bool                                 $can     The customer can start a check.
	 * @param int                                  $checked Time of the last check, 0 for never.
	 * @param int                                  $next    The moment the customer may press Check now again, 0 when now.
	 * @param bool                                 $retry   The proof was not found in time and the customer may try again.
	 * @return array<string, mixed>|null
	 */
	private static function guide( string $domain, string $mode, array $rows, ?array $proof, string $state, bool $can, int $checked, int $next = 0, bool $retry = false ): ?array {
		$shown = HostName::display( $domain );
		$days  = DnsWatchSettings::wait_days( MailDnsWatch::ID );

		if ( null !== $proof ) {
			return array(
				'id'       => 'proof',
				'domain'   => $domain,
				'title'    => sprintf( /* translators: %s: domain name. */ __( 'Show that %s is yours', 'beltoft-services' ), $shown ),
				'why'      => $retry
					? sprintf( /* translators: %d: number of days the record was waited for. */ _n( 'The ownership record was not found in %d day. Add this record, then press Try again.', 'The ownership record was not found in %d days. Add this record, then press Try again.', $days, 'beltoft-services' ), $days )
					: __( 'We set up email for the domain after we find this record. Nothing else works until then.', 'beltoft-services' ),
				'records'  => array(
					array(
						'key'      => 'proof',
						'type'     => $proof['type'],
						'name'     => $proof['name'],
						'value'    => $proof['value'],
						'required' => true,
						'purpose'  => DnsRecordsGuide::proof_purpose(),
						'status'   => 'unchecked',
					),
				),
				'check'    => $retry ? array( 'label' => __( 'Try again', 'beltoft-services' ), 'attrs' => array( 'data-mail-retry' => '' ) ) : array( 'attrs' => array( 'data-mail-proof-check' => '' ) ),
				'interval' => $retry ? 0 : DnsWatchSettings::look_seconds( MailDnsWatch::ID ),
				'days'     => DnsWatchSettings::wait_days( MailDnsWatch::ID ),
			);
		}

		if ( array() === $rows ) {
			return null;
		}

		$records = array();
		$second  = '';

		foreach ( $rows as $row ) {
			$key    = (string) $row['key'];
			$note   = '';
			$status = 'missing' === $row['status'] && 0 === $checked && 'external' === $mode ? 'unchecked' : $row['status'];

			$wrong = '';

			if ( 'mx' === $key && array() !== $row['seen'] && 'ok' !== $row['status'] ) {
				$note = __( 'This domain has MX records for another mail provider. Remove them, or mail keeps going there.', 'beltoft-services' );

				if ( 'mx_second' === $row['code'] ) {
					$note  = '';
					/* translators: %s: another mail server with its priority, such as 5 mx.example.com. */
					$wrong = __( 'Another mail server has the same or a better priority: %s. Remove it.', 'beltoft-services' );
				}
			}

			// An address where the alias should be: the name is behind a proxy, or has an A record of its own.
			if ( in_array( $key, array( 'autoconfig', 'autodiscover' ), true ) && array() !== $row['seen'] && 'ok' !== $row['status'] && array() === array_filter( $row['seen'], static fn( $v ) => false === filter_var( $v, FILTER_VALIDATE_IP ) ) ) {
				$note = __( 'This name has an address record, not an alias. Using Cloudflare? Set it to DNS only (grey cloud) and make it an alias to our mail server.', 'beltoft-services' );
			}

			// Ours is found and another server is listed after it: some mail may go there.
			if ( 'mx' === $key && array() !== $row['seen'] && 'ok' === $row['status'] ) {
				$second = sprintf( /* translators: %s: another mail server with its priority, such as 20 mx.example.com. */ __( 'Some mail may also go to %s.', 'beltoft-services' ), (string) $row['seen'][0] );
			}

			if ( 'spf' === $key && array() !== $row['seen'] && 'ok' !== $row['status'] ) {
				$note = '' !== $row['merged']
					? __( 'Your domain already has an SPF record, and a domain may have only one. Change the existing record to the value below instead of adding a second one.', 'beltoft-services' )
					: sprintf( /* translators: %s: the SPF include to add. */ __( 'Your domain already has an SPF record, and a domain may have only one. Add include:%s to it instead of adding a second one.', 'beltoft-services' ), MailSettings::spf_include() );
			}

			$records[] = array(
				'key'      => $key,
				'type'     => $row['type'],
				'name'     => $row['name'],
				'value'    => $row['value'],
				'priority' => $row['priority'],
				'required' => MailDns::required( $key ),
				'purpose'  => MailDns::purpose( $key ),
				'status'   => $status,
				'seen'     => $row['seen'],
				'reason'   => $row['reason'],
				'merged'   => $row['merged'],
				'note'     => $note,
				'wrong_text' => $wrong,
			);
		}

		$notes   = '' !== $second ? array( $second ) : array();
		$missing = array_column( array_filter( $rows, static fn( $row ) => 'ok' !== $row['status'] ), 'key' );

		$model = array(
			'id'        => 'mail',
			'domain'    => $domain,
			'title'     => sprintf( /* translators: %s: domain name. */ __( 'Make email work on %s', 'beltoft-services' ), $shown ),
			'why'       => sprintf( /* translators: %s: domain name. */ __( 'These records send email for %s to our mail server and let it send email as you. The needed records decide what works: receiving waits for MX, sending waits for SPF and DKIM. The recommended records are not required.', 'beltoft-services' ), $shown ),
			'records'   => $records,
			'notes'     => $notes,
			'done_text' => sprintf( /* translators: %s: domain name. */ __( 'Email DNS for %s is set up. All needed records were found.', 'beltoft-services' ), $shown ),
			'check'     => $can ? array( 'attrs' => array( 'data-mail-dns-check' => '' ), 'next' => $next, 'next_text' => $next > 0 ? ManualCheck::text( $next ) : '' ) : null,
			'hints'     => 'ours' === $mode ? array() : array( __( 'Using Cloudflare? Set these records to DNS only (grey cloud). Mail records cannot be proxied.', 'beltoft-services' ) ),
			'done_hint' => array_values( array_filter( array( $second, in_array( 'dmarc', $missing, true ) ? __( 'Recommended: add a DMARC record.', 'beltoft-services' ) : '' ) ) ),
			'checked'   => $checked,
			'interval'  => 'external' === $mode && 'timeout' !== $state && 'ok' !== $state ? DnsWatchSettings::look_seconds( MailDnsWatch::ID ) : 0,
			'days'      => DnsWatchSettings::wait_days( MailDnsWatch::ID ),
		);

		if ( 'ours' === $mode ) {
			$model['steps'] = array(
				__( 'The DNS of this domain is on our name servers. We keep these records in place for you.', 'beltoft-services' ),
				__( 'A record marked Another value is there now was not added, because something else is already there. Change or remove that record, then press Check now.', 'beltoft-services' ),
			);

			if ( DnsWatchSettings::cleanup_on_delete( MailDnsWatch::ID ) ) {
				$model['steps'][] = __( 'If you delete this email domain, we also remove the records we made in your DNS.', 'beltoft-services' );
			}

			// Nothing is added by hand: the table stays folded unless a record needs the customer.
			if ( array() === array_filter( $records, static fn( $rec ) => in_array( $rec['status'], array( 'conflict', 'wrong' ), true ) ) ) {
				$model['collapse'] = __( 'Show the records', 'beltoft-services' );
			}
		} else {
			$model['steps'] = array(
				sprintf( /* translators: %s: domain name. */ __( 'Log in where the DNS of %s is managed. That is usually where you bought the domain.', 'beltoft-services' ), $shown ),
				__( 'Add or change these records. Copy each name and value as it is. Delete other MX records.', 'beltoft-services' ),
				__( 'Come back here and press Check now.', 'beltoft-services' ),
			);
		}

		return $model;
	}

	/**
	 * The settings for a mail program.
	 *
	 * @param string $domain Domain.
	 * @return array<string, mixed>
	 */
	private static function connect( string $domain ): array {
		$webmail = esc_url_raw( trim( (string) Settings::get( 'mail_webmail_url' ) ), array( 'https' ) );

		return array(
			'host'    => MailSettings::host(),
			'imap'    => self::IMAP_PORT,
			'smtp'    => array( self::SMTP_SSL, self::SMTP_TLS ),
			'pop'     => self::POP_PORT,
			'webmail' => $webmail,
			'guide'   => MailSetup::page_url(),
			'dav'     => MailSetup::dav_url(),
			'domain'  => $domain,
		);
	}
}

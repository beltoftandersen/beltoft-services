<?php
/**
 * The tabs of an email domain in the v2 dashboard: one pane per tab of the classic page, built from MailView, the array the classic
 * template prints. No HTML, no password.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\Text;
use BeltoftServices\Domains\DnsRecordsGuide;
use BeltoftServices\Domains\DnsWatchSettings;
use BeltoftServices\Domains\Domains;
use BeltoftServices\Domains\HostName;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * panes() is what only a write changes (the plan, the limits, the DNS records as last read, the settings for a mail program): cached per
 * customer. live() is what is read from the mail server or changes with time (the mailboxes, the aliases, the counts, the Check now
 * gap, the state word, a running change): read on every request.
 */
final class V2Panes {

	/**
	 * The panes by tab slug.
	 *
	 * @param Resource             $r    The email domain.
	 * @param array<string, mixed> $view MailView::data( $r, array(), false ).
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( Resource $r, array $view ): array {
		return array(
			'overview' => self::overview( $r, $view ),
			'aliases'  => self::aliases( $view ),
			'dns'      => self::dns( $view ),
			'settings' => self::settings( $view ),
		);
	}

	/**
	 * The Mailboxes tab: the plan's numbers, the domains of the plan and what the forms need.
	 *
	 * @param Resource             $r    The email domain.
	 * @param array<string, mixed> $view MailView::data().
	 * @return array<string, mixed>
	 */
	private static function overview( Resource $r, array $view ): array {
		$limits  = $view['limits'];
		$plan    = $view['plan'];
		$ready   = 'ready' === $view['kind'];
		$members = array();
		$in      = count( $plan['members'] );
		$room    = $in < (int) $plan['limits']['domains'];
		$root    = Resource::find( (int) $plan['root']['id'] );

		foreach ( (array) $plan['members'] as $member ) {
			$other     = Resource::find( (int) $member['id'] );
			$members[] = array(
				'id'      => (int) $member['id'],
				'domain'  => HostName::display( (string) $member['domain'] ),
				'route'   => $other ? V2Views::SEGMENT . '/' . V2Views::segment_of( $other->license() ) : '',
				'current' => (int) $member['id'] === $r->id(),
				'is_root' => (bool) $member['is_root'],
			);
		}

		$zones = array();

		if ( $plan['is_root'] && $room && $ready ) {
			foreach ( array_values( array_diff( MailField::zones( (int) ( $r->license()['user_id'] ?? 0 ) ), $plan['domains'] ) ) as $zone ) {
				$zones[] = array( 'value' => (string) $zone, 'label' => HostName::display( (string) $zone ) );
			}
		}

		$register = ServiceArea::get( Domains::class )->url_register();
		// The classic template's own filter: the address of the "Transfer a domain to us" link.
		$transfer = (string) apply_filters( 'beltoft_services_mail_transfer_url', '' !== $register ? $register . '#beltoft-transfer-domain' : '' );
		$for      = (int) $plan['root']['id'];
		$register = '' !== $register ? add_query_arg( 'mail_for', $for, $register ) : '';
		$transfer = '' !== $transfer ? add_query_arg( 'mail_for', $for, $transfer ) : '';

		return array(
			'kind'        => $view['kind'],
			'shown'       => HostName::display( (string) $view['domain'] ),
			'raw'         => (string) $view['domain'],
			'included'    => (string) $view['included'],
			'limits'      => array(
				'mailboxes' => (int) $limits['mailboxes'],
				'aliases'   => (int) $limits['aliases'],
				'domains'   => (int) $plan['limits']['domains'],
				'quota_mb'  => (int) $limits['quota_mb'],
				'quota'     => MailView::size( (int) $limits['quota_mb'] ),
				'max_gb'    => (int) floor( (int) $limits['quota_mb'] / 1024 ),
			),
			'plan'        => array(
				'is_root'    => (bool) $plan['is_root'],
				'root_ready' => (bool) $plan['root_ready'],
				'root'       => array(
					'name'   => (string) $plan['root']['name'],
					'domain' => HostName::display( (string) $plan['root']['domain'] ),
					'route'  => $root ? V2Views::SEGMENT . '/' . V2Views::segment_of( $root->license() ) : '',
				),
				'members'    => $members,
				'room'       => $room,
				'zones'      => $zones,
				'count'      => sprintf( /* translators: 1: domains in the plan, 2: domains the plan allows */ _n( '%1$d of %2$d domain', '%1$d of %2$d domains', (int) $plan['limits']['domains'], 'beltoft-services' ), $in, (int) $plan['limits']['domains'] ),
				'show'       => (int) $plan['limits']['domains'] > 1 || ! $plan['is_root'],
				'remove_ask' => DnsWatchSettings::cleanup_on_delete( MailDnsWatch::ID )
					? __( 'Remove this domain from your plan? We also remove the email records we made in your DNS on our name servers.', 'beltoft-services' )
					: __( 'Remove this domain from your plan?', 'beltoft-services' ),
				'register'   => $register,
				'transfer'   => '' !== $register ? $transfer : '',
			),
			'password'    => array(
				'min'  => MailPassword::min(),
				'max'  => MailPassword::MAX,
				'hint' => MailPassword::hint(),
			),
			'phrase'      => Text::phrase( MailRoutes::CONFIRM_DELETE ),
			'size_choice' => (int) $limits['quota_mb'] >= 2048,
			'proof'       => null !== $view['dns']['proof'],
			'forward'     => (bool) $view['forward_external'],
		);
	}

	/**
	 * The Aliases tab: what is the same for every read.
	 *
	 * @param array<string, mixed> $view MailView::data().
	 * @return array<string, mixed>
	 */
	private static function aliases( array $view ): array {
		return array(
			'kind'    => $view['kind'],
			'shown'   => HostName::display( (string) $view['domain'] ),
			'forward' => (bool) $view['forward_external'],
			'intro'   => $view['forward_external']
				? __( 'An alias is an extra address with no mailbox of its own. Mail sent to it is passed on to the addresses you choose, for example sales@ to two colleagues. Those addresses can be in this domain or elsewhere.', 'beltoft-services' )
				: __( 'An alias is an extra address with no mailbox of its own. Mail sent to it is passed on to the addresses you choose in this domain, for example sales@ to two colleagues.', 'beltoft-services' ),
			'limit'   => (int) $view['limits']['aliases'],
		);
	}

	/**
	 * The DNS tab: the records and what the guide says, from the same model the classic page prints (DnsRecordsGuide::data()). Check now's
	 * wait is live.
	 *
	 * @param array<string, mixed> $view MailView::data().
	 * @return array<string, mixed>
	 */
	private static function dns( array $view ): array {
		$dns   = $view['dns'];
		$guide = is_array( $dns['guide'] ) ? DnsRecordsGuide::data( $dns['guide'] ) : null;
		$check = '';

		if ( $guide && is_array( $guide['check'] ) ) {
			$attrs = (array) $guide['check']['attrs'];
			$check = in_array( 'data-mail-retry', $attrs, true ) ? 'retry' : ( in_array( 'data-mail-proof-check', $attrs, true ) ? 'proof' : 'dns' );

			$guide['check'] = array( 'kind' => $check, 'label' => (string) $guide['check']['label'] );
		}

		return array(
			'kind'  => $view['kind'],
			'shown' => HostName::display( (string) $view['domain'] ),
			'mode'  => (string) $dns['mode'],
			'guide' => $guide,
		);
	}

	/**
	 * The Connect tab: the settings for a mail program and the plan.
	 *
	 * @param array<string, mixed> $view MailView::data().
	 * @return array<string, mixed>
	 */
	private static function settings( array $view ): array {
		$c      = $view['connect'];
		$limits = $view['limits'];
		$send   = array();

		if ( $view['send']['mailbox_day'] > 0 ) {
			$send[] = sprintf( /* translators: %d: messages */ _n( 'Each mailbox can send %d message a day.', 'Each mailbox can send %d messages a day.', (int) $view['send']['mailbox_day'], 'beltoft-services' ), (int) $view['send']['mailbox_day'] );
		}

		if ( $view['send']['domain_minute'] > 0 ) {
			$send[] = sprintf( /* translators: %d: messages */ _n( 'All mailboxes of the domain together can send %d message a minute.', 'All mailboxes of the domain together can send %d messages a minute.', (int) $view['send']['domain_minute'], 'beltoft-services' ), (int) $view['send']['domain_minute'] );
		}

		return array(
			'kind'    => $view['kind'],
			'host'    => (string) $c['host'],
			'imap'    => (int) $c['imap'],
			'pop'     => (int) $c['pop'],
			'smtp'    => array_map( 'intval', (array) $c['smtp'] ),
			'dav'     => (string) ( $c['dav'] ?? '' ),
			'guide'   => (string) $c['guide'],
			'webmail' => (string) $c['webmail'],
			'plan'    => array(
				'mailboxes' => (int) $limits['mailboxes'],
				'quota'     => MailView::size( (int) $limits['quota_mb'] ),
				'aliases'   => (int) $limits['aliases'],
			),
			'send'    => $send,
		);
	}

	/**
	 * What is read on every request: the state, the mailboxes and aliases of the mail server, the counts, the Check now gap.
	 *
	 * @param Resource             $r    The email domain.
	 * @param array<string, mixed> $view MailView::data( $r, array( 'mailboxes', 'aliases' ) ).
	 * @return array<string, mixed>
	 */
	public static function live( Resource $r, array $view ): array {
		list( , $tone ) = ServiceArea::state( $r );
		$state          = (string) $r->get( 'state' );
		$group          = \BeltoftServices\Account\Panel::group( $state, $r );
		$wait           = MailView::wait_text( $view );
		$limits         = $view['limits'];
		$used           = $view['plan']['used'];
		$task           = $view['task'];
		$boxes          = null;
		$aliases        = null;
		$message        = '';

		if ( 'ready' !== $group && ! ( 'failed' === $state && 'open' === $view['dns']['retry']['state'] ) ) {
			$message = \BeltoftServices\Account\Panel::message( $state, $r );
		}

		if ( is_array( $view['mailboxes'] ) ) {
			$boxes = array();

			foreach ( $view['mailboxes'] as $box ) {
				$percent = $box['quota_mb'] > 0 ? (int) min( 100, floor( $box['used_mb'] * 100 / $box['quota_mb'] ) ) : 0;
				$boxes[] = array(
					'email'   => (string) $box['email'],
					'shown'   => HostName::display( (string) $box['email'] ),
					'name'    => (string) $box['name'],
					'active'  => (bool) $box['active'],
					'percent' => $percent,
					'usage'   => sprintf( /* translators: 1: storage used, 2: storage of the mailbox, 3: percent used */ __( '%1$s of %2$s (%3$d%%)', 'beltoft-services' ), MailView::size( (int) $box['used_mb'] ), MailView::size( (int) $box['quota_mb'] ), $percent ),
					'reveal'  => (bool) $box['reveal'],
				);
			}
		}

		if ( is_array( $view['aliases'] ) ) {
			$aliases = array();

			foreach ( $view['aliases'] as $alias ) {
				$aliases[] = array(
					'address' => (string) $alias['address'],
					'shown'   => HostName::display( (string) $alias['address'] ),
					'goto'    => array_map( 'strval', (array) $alias['goto'] ),
				);
			}
		}

		$dns = $view['dns'];

		return array(
			'head'      => array(
				'kind'    => $view['kind'],
				'badge'   => (string) $view['status'],
				'tone'    => $tone,
				'message' => Text::plain_text( $message ),
				'wait'    => Text::plain_text( (string) ( $wait[ $view['kind'] ] ?? '' ) ),
				'working' => (bool) $task['working'],
				'label'   => (string) $task['label'],
			),
			'mailboxes' => $boxes,
			'aliases'   => $aliases,
			'errors'    => array_map( array( Text::class, 'plain_text' ), (array) $view['errors'] ),
			'counts'    => array(
				'on_domain' => (int) $view['counts']['mailboxes'],
				'used'      => sprintf( /* translators: 1: mailboxes in use in the whole plan, 2: mailboxes the plan allows */ _n( '%1$d of %2$d mailbox in your plan', '%1$d of %2$d mailboxes in your plan', (int) $limits['mailboxes'], 'beltoft-services' ), (int) $used['mailboxes'], (int) $limits['mailboxes'] ),
				'aliases'   => sprintf( /* translators: 1: aliases in use over all domains of the plan, 2: aliases the plan allows */ _n( '%1$d of %2$d alias used.', '%1$d of %2$d aliases used.', (int) $limits['aliases'], 'beltoft-services' ), (int) $used['aliases'], (int) $limits['aliases'] ),
				'boxes_full' => (int) $used['mailboxes'] >= (int) $limits['mailboxes'],
				'aliases_full' => (int) $used['aliases'] >= (int) $limits['aliases'],
			),
			'upgrade'   => (string) $view['plan']['upgrade'],
			'held'      => (bool) $view['send_held'],
			'dns'       => array(
				'word'      => (string) $dns['word'],
				'tone'      => (string) $dns['tone'],
				'state'     => (string) $dns['state'],
				'notice'    => Text::plain_text( (string) $dns['notice'] ),
				'next'      => (int) $dns['next'],
				'next_text' => (string) $dns['next_text'],
			),
		);
	}
}

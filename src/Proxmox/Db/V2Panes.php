<?php
/**
 * The tabs of one managed database in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

use BeltoftServices\Account\V2\Text;
use BeltoftServices\Phrases;
use BeltoftServices\Proxmox\Network\NetworkTab;
use BeltoftServices\Resource;
use BeltoftServices\Usage\CustomerDelete;

defined( 'ABSPATH' ) || exit;

/**
 * One pane per tab of the classic page, each built from DbCard::view(), the array the classic template prints, so the two screens cannot
 * state different facts. The panes are part of the cached view of a database: nothing here follows the power, the visitor's address
 * or a running job (flags() is the live part) and nothing is a secret: the password is never here (a reveal is a call), nor is the link
 * of the certificate (it carries a nonce; the page builds it).
 */
final class V2Panes {

	/**
	 * The panes, by tab slug.
	 *
	 * @param Resource             $r    Database.
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( Resource $r, array $view ): array {
		return array(
			'overview' => self::overview( $r, $view ),
			'access'   => self::access( $view ),
			'network'  => self::network( $view ),
			'backups'  => self::backups( $view ),
			'password' => self::password( $r ),
			'delete'   => self::delete( $r ),
		);
	}

	/**
	 * What follows the power, the visitor's address or a running job: the page reads it on every request and never from the cache.
	 *
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, mixed>
	 */
	public static function flags( array $view ): array {
		$policy = is_array( $view['policy'] ?? null ) ? $view['policy'] : null;

		return array(
			'stopped'         => (bool) $view['stopped'],
			'can_reveal'      => (bool) $view['can_reveal'],
			'can_reset'       => (bool) $view['can_reset'],
			'resetting'       => (bool) $view['resetting'],
			'access_editable' => (bool) $view['access']['editable'],
			'access_state'    => self::access_state( (string) $view['access']['state'] ),
			'policy_can_set'  => null !== $policy && (bool) $policy['can_set'],
			'policy_working'  => null !== $policy && (bool) $policy['working'],
			'can_restore'     => (bool) $view['backups']['can_restore'],
			'can_delete'      => (bool) $view['backups']['can_delete'],
		);
	}

	/**
	 * The state of an access change as the classic route reports it to the page that waits (a change nobody works on any more did not finish).
	 *
	 * @param string $state The stored state.
	 */
	private static function access_state( string $state ): string {
		return in_array( $state, array( 'applying', 'failed' ), true ) ? $state : '';
	}

	/**
	 * The Overview tab.
	 *
	 * @param Resource             $r    Database.
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, mixed>
	 */
	private static function overview( Resource $r, array $view ): array {
		$ready   = 'ready' === $view['kind'];
		$backups = $view['backups'];
		$storage = $view['storage'];
		$policy  = is_array( $view['policy'] ?? null ) ? $view['policy'] : null;
		$managed = is_array( $view['managed'] ?? null ) ? $view['managed'] : null;
		$choices = array();

		foreach ( null === $policy ? array() : (array) $policy['choices'] as $value => $choice ) {
			$choices[] = array( 'value' => (string) $value, 'label' => (string) $choice[0], 'note' => (string) $choice[1] );
		}

		$options = array();

		foreach ( $ready ? (array) $storage['options'] : array() as $option ) {
			$options[] = array(
				/* translators: %d: new size in GB */
				'label' => sprintf( __( 'Make larger: %d GB', 'beltoft-services' ), (int) $option['total'] ),
				'price' => Text::plain_text( (string) $option['price'] ),
				'url'   => (string) $option['url'],
			);
		}

		return array(
			'kind'            => (string) $view['kind'],
			'engine'          => (string) $view['engine'],
			'size'            => (string) $view['size'],
			'host'            => (string) $view['host'],
			'port'            => (int) $view['port'],
			'database'        => (string) $view['database'],
			'user'            => (string) $view['user'],
			'limits'          => (string) $view['limits'],
			'backups'         => $backups['enabled']
				? array(
					/* translators: %d: number of days */
					'text'    => sprintf( _n( 'Daily, kept %d day', 'Daily, kept %d days', (int) $backups['days'], 'beltoft-services' ), (int) $backups['days'] ),
					'last_ok' => (string) $backups['last_ok'],
				)
				: null,
			'note'            => (string) $view['power']['note'],
			'managed'         => $ready && null !== $managed ? array(
				'active'    => (bool) $managed['active'],
				'text'      => $managed['active']
					? __( 'This database is managed: we install updates, act on its alerts and check that the backups run. Help with your own data and queries is billed per started 15 minutes.', 'beltoft-services' )
					: __( "We install updates, act on the database's alerts and check that the backups run. Help with your own data and queries is billed per started 15 minutes.", 'beltoft-services' ),
				'add_url'   => (string) $managed['add_url'],
				'add_price' => Text::plain_text( (string) $managed['add_price'] ),
			) : null,
			'connections'     => $ready ? self::lines( (array) $view['connections'] ) : array(),
			'connection_note' => (string) $view['connection_note'],
			'public'          => $ready ? self::lines( (array) $view['public_connections'] ) : array(),
			'has_ca'          => '' !== (string) $view['ca_url'],
			'ca_hint'         => (string) $view['ca_hint'],
			'fingerprint'     => (string) $view['fingerprint'],
			'policy'          => $ready && null !== $policy ? array(
				'choices'  => $choices,
				'current'  => (string) $policy['current'],
				'old_text' => $policy['old'] ? (string) $policy['old_text'] : '',
			) : null,
			'storage'         => $ready ? array(
				'gb'      => (int) $storage['gb'],
				/* translators: %d: size of the data disk in GB */
				'text'    => sprintf( __( 'Your database has %d GB of storage.', 'beltoft-services' ), (int) $storage['gb'] ),
				'growing' => (bool) $storage['growing'],
				'manual'  => (bool) $storage['manual'],
				'options' => $options,
				'full'    => (bool) $storage['full'],
			) : null,
		);
	}

	/**
	 * Connection lines as label and value, nothing else. The value holds the word PASSWORD where the password goes.
	 *
	 * @param array<int, array<string, mixed>> $lines Lines of the engine.
	 * @return array<int, array<string, string>>
	 */
	private static function lines( array $lines ): array {
		$out = array();

		foreach ( $lines as $line ) {
			$out[] = array( 'label' => (string) ( $line['label'] ?? '' ), 'value' => (string) $line['value'] );
		}

		return $out;
	}

	/**
	 * The Access tab: the addresses, the IPv4 add-on and the allow-list. The visitor's address and the box that depends on it are live.
	 *
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, mixed>
	 */
	private static function access( array $view ): array {
		$a       = $view['access'];
		$entries = array();

		foreach ( (array) $a['entries'] as $entry ) {
			$entries[] = array( 'cidr' => (string) $entry['cidr'], 'label' => (string) $entry['label'], 'added' => (string) $entry['added'] );
		}

		return array(
			'address'    => (string) $a['address'],
			'address6'   => (string) $a['address6'],
			'port'       => (int) $view['port'],
			'adding'     => (bool) $a['adding'],
			'removing'   => (bool) $a['removing'],
			'sold_out'   => (bool) $a['sold_out'],
			'add_url'    => (string) $a['add_url'],
			'add_price'  => Text::plain_text( (string) $a['add_price'] ),
			'remove_url' => (string) $a['remove_url'],
			'delete'     => self::ipv4_delete( (int) $a['delete_id'] ),
			'world'      => (bool) $a['world'],
			'entries'    => $entries,
			'max'        => (int) $a['max'],
			// The word that opens the database to everyone, in the page language and in English (the route knows both).
			'phrase'     => array( 'send' => DbAccess::CONFIRM_WORLD, 'shown' => DbAccess::phrase_world() ),
			'has_public' => '' !== (string) $a['address'] || '' !== (string) $a['address6'],
			// The test of the visitor's own connection, as the classic box prints it (no test page, no button).
			'ipv6_test'  => '' === \BeltoftServices\Proxmox\Ipv4\Ipv6Test::url() ? null : array(
				'url'      => \BeltoftServices\Proxmox\Ipv4\Ipv6Test::url(),
				'timeout'  => 5000,
				'label'    => __( 'Check my connection', 'beltoft-services' ),
				'checking' => __( 'Checking your connection', 'beltoft-services' ),
				'yes'      => __( 'Your connection has IPv6. You can connect to this database.', 'beltoft-services' ),
				'no'       => __( 'Your connection has no IPv6. Buy an IPv4 address, or connect from your own server over the private network.', 'beltoft-services' ),
				'unknown'  => __( 'We could not check. Your browser says it has no network.', 'beltoft-services' ),
			),
		);
	}

	/**
	 * The typed question that removes a pay-as-you-go IPv4 address (the classic row prints templates/account/delete.php for it).
	 *
	 * @param int $id The address's own resource id; 0 when the row is not removed this way.
	 * @return array<string, mixed>|null
	 */
	private static function ipv4_delete( int $id ): ?array {
		$r = $id > 0 ? Resource::find( $id ) : null;

		if ( null === $r || 'ipv4' !== CustomerDelete::kind( $r ) ) {
			return null;
		}

		$word = CustomerDelete::word( $r );

		return array(
			'id'    => $id,
			'title' => __( 'Remove IPv4 address', 'beltoft-services' ),
			'ask'   => __( 'Remove this IPv4 address? Anything that connects through it stops working. Billing stops in the hour it is removed.', 'beltoft-services' ),
			'word'  => array( 'send' => $word, 'shown' => CustomerDelete::CONFIRM === $word ? Phrases::shown( $word ) : $word ),
		);
	}

	/**
	 * The Network tab: the server's own tab, from the same builder (PrivateAttach::view, the MAC address left out).
	 *
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, mixed>
	 */
	private static function network( array $view ): array {
		$network = (array) $view['network'];
		unset( $network['mac'] );

		return array( 'view' => $network, 'strings' => NetworkTab::strings(), 't' => \BeltoftServices\Proxmox\Network\V2Panes::words() );
	}

	/**
	 * The Backups tab.
	 *
	 * @param array<string, mixed> $view DbCard::view().
	 * @return array<string, mixed>
	 */
	private static function backups( array $view ): array {
		$b = $view['backups'];

		return array(
			'enabled'    => (bool) $b['enabled'],
			'days'       => (int) $b['days'],
			'text'       => sprintf(
				/* translators: %d: number of days */
				_n( 'A backup of the whole database server is taken every night and kept for %d day.', 'A backup of the whole database server is taken every night and kept for %d days.', (int) $b['days'], 'beltoft-services' ),
				(int) $b['days']
			),
			'list'       => array_values( array_map(
				static fn( $item ) => array( 'volid' => (string) $item['volid'], 'when' => (string) $item['when'], 'size' => (string) $item['size'] ),
				(array) $b['list']
			) ),
			'last_dump'  => (string) $b['last_dump'],
			'add_url'    => (string) $b['add_url'],
			'add_price'  => Text::plain_text( (string) $b['add_price'] ),
			'remove_url' => (string) $b['remove_url'],
			'phrase'     => array( 'send' => (string) $b['confirm'], 'shown' => Phrases::shown( (string) $b['confirm'] ) ),
		);
	}

	/**
	 * The New password tab.
	 *
	 * @param Resource $r Database.
	 * @return array<string, mixed>
	 */
	private static function password( Resource $r ): array {
		return array(
			// The words to type: the page language, and the English one the route always knows.
			'phrase'     => array( 'send' => DbActions::CONFIRM, 'shown' => DbActions::phrase() ),
			// The step-up purpose the action needs (the same filter the action route asks), so the page asks for the code the route will want.
			'reset_step' => (string) apply_filters( 'beltoft_services_action_step_up', '', $r, DbActions::RESET ),
		);
	}

	/**
	 * The Delete tab, the last one: the block the Overview used to end with. Null (no tab) where a delete is not offered. The blocker is
	 * live and comes with the page's live part, not from here.
	 *
	 * @param Resource $r Database.
	 * @return array<string, mixed>|null
	 */
	private static function delete( Resource $r ): ?array {
		$kind = CustomerDelete::kind( $r );

		if ( 'database' !== $kind ) {
			return null;
		}

		$word  = CustomerDelete::word( $r );
		$fixed = CustomerDelete::CONFIRM === $word;

		return array(
			'title'   => __( 'Delete database', 'beltoft-services' ),
			'text'    => CustomerDelete::text( $kind ),
			'licence' => CustomerDelete::licence_note( $r ),
			'ask'     => __( 'Delete this database and all its data, including backups? This cannot be undone. Billing stops in the hour it is deleted.', 'beltoft-services' ),
			'billing' => CustomerDelete::billing_note( $kind ),
			'word'    => array( 'send' => $word, 'shown' => $fixed ? Phrases::shown( $word ) : $word ),
		);
	}
}

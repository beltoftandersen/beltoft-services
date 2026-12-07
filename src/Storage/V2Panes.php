<?php
/**
 * The tabs of one backup storage box in the v2 dashboard, as plain data.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Storage;

use BeltoftServices\Account\V2\Head;
use BeltoftServices\Resource;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page (StoragePanel::account()) has one page of sections; the dashboard groups them in tabs, each section built from the same
 * builders: Boxes::connection(), StorageCommands::for(), StoragePanel::status_text(). The panes are part of the cached view of a box: they
 * hold what only a write or a setting changes (host, user, ports, commands) and no secret. live() is what the page reads on every request.
 */
final class V2Panes {

	/**
	 * The tabs: slug => title (the sections of the classic page, grouped).
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		return array(
			'overview'  => __( 'Overview', 'beltoft-services' ),
			'access'    => __( 'Access', 'beltoft-services' ),
			'snapshots' => __( 'Snapshots', 'beltoft-services' ),
			'commands'  => __( 'Commands', 'beltoft-services' ),
		);
	}

	/**
	 * The panes, by tab slug. Read from what the site stores: no call to the storage provider.
	 *
	 * @param Resource $r Box.
	 * @return array<string, array<string, mixed>>
	 */
	public static function panes( Resource $r ): array {
		$c        = Boxes::connection( $r );
		$commands = array();

		foreach ( StorageCommands::for( (string) $c['host'], (string) $c['user'] ) as $tool => $lines ) {
			$commands[] = array( 'tool' => (string) $tool, 'lines' => array_values( array_map( 'strval', (array) $lines ) ) );
		}

		return array(
			'overview'  => array(
				'host'      => (string) $c['host'],
				'tls_host'  => (string) $c['tls_host'],
				'show_tls'  => StorageSettings::alias_enabled() || (bool) Settings::get( 'storage_extra_protocols' ),
				'user'      => (string) $c['user'],
				'port_sftp' => (int) $c['port_sftp'],
				'port_ssh'  => (int) $c['port_ssh'],
			),
			'access'    => array( 'extra' => (bool) Settings::get( 'storage_extra_protocols' ) ),
			'snapshots' => array( 'hour' => SnapshotPlan::HOUR ),
			'commands'  => array( 'tools' => $commands ),
		);
	}

	/**
	 * What the page reads on every request: the head, and for a box that is set up the facts and usage as the provider reports them (the
	 * same Boxes::refresh() the classic page calls), the access switches, the snapshots and the plan.
	 *
	 * @param Resource $r Box.
	 * @return array<string, mixed>
	 */
	public static function live( Resource $r ): array {
		return array( 'head' => self::head( $r ) ) + self::read( $r );
	}

	/**
	 * The head as the classic head states it: a ready or paused box that does nothing says Active or Access off.
	 *
	 * @param Resource $r Box.
	 * @return array<string, mixed>
	 */
	private static function head( Resource $r ): array {
		$head = Head::of( $r );

		if ( in_array( (string) $r->get( 'state' ), array( 'ready', 'paused' ), true ) && ! $head['busy'] ) {
			$head['badge'] = StoragePanel::status_text( $r );
		}

		return $head;
	}

	/**
	 * The box's own facts, read from the provider for a box that is set up.
	 *
	 * @param Resource $r Box.
	 * @return array<string, mixed>
	 */
	private static function read( Resource $r ): array {
		$state = (string) $r->get( 'state' );
		$set   = in_array( $state, array( 'ready', 'paused' ), true ) && '' !== Boxes::id( $r );

		if ( ! $set ) {
			return array( 'set_up' => false );
		}

		if ( 'ready' === $state ) {
			Boxes::refresh( $r );
			$r = Resource::find( $r->id() ) ?? $r;
		}

		$c   = Boxes::connection( $r );
		$off = 'paused' === $state || (int) $r->get( 'storage_locked_at' ) > 0;
		$out = array(
			'set_up' => true,
			'off'    => $off,
			'facts'  => array(
				'status'   => StoragePanel::status_text( $r ),
				'size'     => Boxes::size_text( (int) $c['size_bytes'] ),
				'location' => (string) $c['country'],
			),
			'usage'  => array(
				/* translators: 1: space used, 2: size of the storage, 3: percent. */
				'text'    => sprintf( __( '%1$s of %2$s used (%3$d%%).', 'beltoft-services' ), Boxes::size_text( (int) $c['used_bytes'] + (int) $c['snapshot_bytes'] ), Boxes::size_text( (int) $c['size_bytes'] ), (int) $c['percent'] ),
				'percent' => (int) $c['percent'],
			),
			'access' => array( 'ssh' => (bool) $c['ssh'], 'smb' => (bool) $c['smb'], 'webdav' => (bool) $c['webdav'] ),
		);

		if ( $off ) {
			return $out;
		}

		$list = Boxes::snapshots( $r );
		$plan = (array) $r->get( 'storage_snapshot_plan' );
		$rows = array();

		foreach ( is_array( $list ) ? $list : array() as $snap ) {
			$rows[] = array(
				'id'        => (string) $snap['id'],
				'created'   => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $snap['created'] ),
				'automatic' => (bool) $snap['automatic'],
			);
		}

		$out['snapshots'] = $rows;
		$out['plan']      = array( 'every' => (string) ( $plan['every'] ?? 'off' ), 'hour' => (int) ( $plan['hour'] ?? SnapshotPlan::HOUR ) );

		return $out;
	}
}

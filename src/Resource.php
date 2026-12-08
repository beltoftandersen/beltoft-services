<?php
/**
 * A provisioned service resource and its state machine.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices;

use BeltoftLicenses\Events;
use BeltoftLicenses\Install;
use BeltoftLicenses\Licenses;
use BeltoftServices\Drivers\Driver;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps one beltoft-licenses activation row of a non-site kind. All state lives in the
 * row's meta, so a resource is always found from its license and nothing can go missing
 * between the two.
 *
 * States: requested, provisioning, ready, paused, deleting, deleted, failed.
 * Desired states: ready, paused, deleted.
 */
final class Resource {

	public const STATES  = array( 'requested', 'provisioning', 'ready', 'paused', 'deleting', 'deleted', 'failed' );
	public const DESIRED = array( 'ready', 'paused', 'deleted' );

	/**
	 * Activation row with meta decoded.
	 *
	 * @var array<string, mixed>
	 */
	private array $row;

	/**
	 * Use create(), find() or for_license().
	 *
	 * @param array<string, mixed> $row Activation row.
	 */
	private function __construct( array $row ) {
		$this->row = $row;
	}

	/**
	 * Creates the license's resource, or returns the live one it already holds (one resource
	 * per license). A live resource that is already 'deleted' counts as gone: it is closed
	 * and a new one is made. A 'uuid' in $meta becomes the identifier, otherwise one is made.
	 *
	 * @param array<string, mixed> $license License row.
	 * @param Driver               $driver  Driver.
	 * @param array<string, mixed> $plan    Plan snapshot.
	 * @param array<string, mixed> $meta    Initial meta merged over the defaults (for imports).
	 * @return Resource|\WP_Error
	 */
	public static function create( array $license, Driver $driver, array $plan, array $meta = array() ) {
		$license_id = (int) $license['id'];
		$existing   = self::reusable( $license_id );

		if ( $existing ) {
			return $existing;
		}

		$uuid = isset( $meta['uuid'] ) ? (string) $meta['uuid'] : wp_generate_uuid4();

		if ( ! preg_match( '/^[A-Za-z0-9._:-]{1,180}$/D', $uuid ) ) {
			return new \WP_Error( 'invalid', 'Invalid resource identifier' );
		}

		$meta = array_merge(
			array(
				'driver'     => $driver->id(),
				'state'      => 'requested',
				'desired'    => 'ready',
				'plan'       => $plan,
				'plan_dirty' => false,
				'steps'      => array(),
				'attempts'   => 0,
				'protected'  => false,
			),
			$meta,
			array( 'uuid' => $uuid )
		);

		if ( false === json_encode( $meta ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- strict check: wp_json_encode would repair invalid UTF-8 silently.
			return new \WP_Error( 'invalid', 'Resource data cannot be stored' );
		}

		$lock = self::lock_name( $license_id );

		/**
		 * Seconds to wait for the license lock when creating a resource.
		 *
		 * @param int $seconds Seconds.
		 */
		$timeout = max( 0, (int) apply_filters( 'beltoft_services_lock_timeout', 5 ) );

		if ( ! Locks::acquire( $lock, $timeout ) ) {
			return new \WP_Error( 'locked', 'Another request is creating this resource' );
		}

		try {
			/**
			 * Fires under the license lock, before the one-resource-per-license check is made again.
			 *
			 * @param int $license_id License id.
			 */
			do_action( 'beltoft_services_resource_locked', $license_id );

			$existing = self::reusable( $license_id );

			if ( $existing ) {
				return $existing;
			}

			$result = Licenses::add_resource( $license, $driver->kind(), $uuid, $meta );
		} finally {
			Locks::release( $lock );
		}

		if ( empty( $result['success'] ) || empty( $result['activation_id'] ) ) {
			return new \WP_Error( (string) ( $result['code'] ?? 'error' ), (string) ( $result['message'] ?? 'Resource could not be stored' ) );
		}

		$resource = self::find( (int) $result['activation_id'] );

		if ( ! $resource ) {
			return new \WP_Error( 'error', 'Resource could not be stored' );
		}

		// Another request's resource (already_active) is returned as it is.
		if ( 'activated' === $result['code'] && ( ! $resource->is_valid() || $resource->get( 'uuid' ) !== $uuid || $resource->get( 'plan' ) !== $plan ) ) {
			$resource->close();

			return new \WP_Error( 'error', 'Resource data was not stored completely' );
		}

		return $resource;
	}

	/**
	 * The license's live resource, closing it first when it is already deleted (then null).
	 *
	 * @param int $license_id License id.
	 */
	private static function reusable( int $license_id ): ?Resource {
		$existing = self::for_license( $license_id );

		if ( $existing && $existing->is_valid() && 'deleted' === $existing->get( 'state' ) ) {
			$existing->close();
			return null;
		}

		return $existing;
	}

	/**
	 * Lock name for a license.
	 *
	 * @param int $license_id License id.
	 */
	private static function lock_name( int $license_id ): string {
		return Locks::name( 'license', $license_id );
	}

	/**
	 * A resource by activation id (live or closed), or null if the row is not a resource.
	 *
	 * @param int $activation_id Activation id.
	 */
	public static function find( int $activation_id ): ?Resource {
		$row = Licenses::activation( $activation_id );

		if ( ! $row || 'site' === $row['kind'] ) {
			return null;
		}

		return new self( $row );
	}

	/**
	 * Several resources in one query, keyed by activation id, in the order of the ids given (each once). An id that is unknown or names a site
	 * activation is left out.
	 *
	 * @param int[] $activation_ids Activation ids.
	 * @return array<int, Resource>
	 */
	public static function find_many( array $activation_ids ): array {
		$out  = array();
		$rows = Licenses::activations( $activation_ids );

		// In the order of the ids given (a sum of floats over the result depends on its order), each id once.
		foreach ( $activation_ids as $id ) {
			$id = (int) $id;

			if ( isset( $rows[ $id ] ) && ! isset( $out[ $id ] ) && 'site' !== $rows[ $id ]['kind'] ) {
				$out[ $id ] = new self( $rows[ $id ] );
			}
		}

		return $out;
	}

	/**
	 * The license's live resource, or null.
	 *
	 * @param int $license_id License id.
	 */
	public static function for_license( int $license_id ): ?Resource {
		$rows = self::remembered( 'resources:' . $license_id, static fn() => Licenses::resources( $license_id ) );

		return $rows ? new self( $rows[0] ) : null;
	}

	/**
	 * Loads the live resources of many licenses into the request memo with one query, so the for_license() calls of a list
	 * find them there. Does nothing while the memo is off or when beltoft-licenses has no bulk read (before 0.8.10), and
	 * leaves alone a license that is already in the memo.
	 *
	 * @param int[] $license_ids License ids.
	 */
	public static function preload( array $license_ids ): void {
		if ( null === self::$memo || ! method_exists( Licenses::class, 'resources_for' ) ) {
			return;
		}

		$ids = array();

		foreach ( $license_ids as $id ) {
			$id = (int) $id;

			if ( $id > 0 && ! array_key_exists( 'resources:' . $id, self::$memo ) ) {
				$ids[ $id ] = $id;
			}
		}

		if ( ! $ids ) {
			return;
		}

		foreach ( Licenses::resources_for( array_values( $ids ) ) as $id => $rows ) {
			self::$memo[ 'resources:' . (int) $id ] = array_values( $rows );
		}
	}

	/**
	 * The newest closed (ended) resource of each license, for naming a service that no longer exists: its meta still holds the
	 * name it had (server name, domain). One query for all licenses, then one read of the rows. A license without a closed
	 * resource is left out.
	 *
	 * @param int[] $license_ids License ids.
	 * @return array<int, Resource> License id => resource.
	 */
	public static function latest_closed( array $license_ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $license_ids ), static fn( $id ) => $id > 0 ) ) );

		if ( ! $ids ) {
			return array();
		}

		$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table, one query; the placeholders are built to match the ids.
		$found = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT license_id, MAX(id) AS activation_id FROM %i WHERE license_id IN ( $marks ) AND deactivated_at IS NOT NULL AND kind <> 'site' GROUP BY license_id",
				array_merge( array( Install::tables()['activations'] ), $ids )
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_license = array();

		foreach ( $found as $row ) {
			$by_license[ (int) $row['license_id'] ] = (int) $row['activation_id'];
		}

		$rows = Licenses::activations( array_values( $by_license ) );
		$out  = array();

		foreach ( $by_license as $license_id => $activation_id ) {
			if ( isset( $rows[ $activation_id ] ) ) {
				$out[ $license_id ] = new self( $rows[ $activation_id ] );
			}
		}

		return $out;
	}

	/**
	 * Ids of the last closed activation of every license that has one of this kind (a maintenance read, for the repair of add-ons
	 * left behind).
	 *
	 * @param string $kind Activation kind.
	 * @return int[]
	 */
	public static function latest_closed_ids_of_kind( string $kind ): array {
		global $wpdb;

		if ( '' === $kind || 'site' === $kind ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, a rare maintenance read.
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE kind = %s AND deactivated_at IS NOT NULL GROUP BY license_id', Install::tables()['activations'], $kind )
		);
		// phpcs:enable

		return array_map( 'intval', $ids );
	}

	/**
	 * The live resources of many licenses, one read (beltoft-licenses 0.8.10 and newer; one read per license before). A license
	 * without one is left out.
	 *
	 * @param int[] $license_ids License ids.
	 * @return array<int, Resource[]> License id => live resources, oldest first.
	 */
	public static function live_for_licenses( array $license_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $license_ids ), static fn( $id ) => $id > 0 ) ) );
		$out = array();

		if ( ! $ids ) {
			return $out;
		}

		$found = method_exists( Licenses::class, 'resources_for' ) ? Licenses::resources_for( $ids ) : array_combine( $ids, array_map( static fn( $id ) => Licenses::resources( $id ), $ids ) );

		foreach ( (array) $found as $license_id => $rows ) {
			foreach ( (array) $rows as $row ) {
				$out[ (int) $license_id ][] = new self( $row );
			}
		}

		return $out;
	}

	/**
	 * The newest closed (ended) resources of many licenses, at most $per_license each, for naming services that no longer exist.
	 * Two reads for all licenses (ids, then rows).
	 *
	 * @param int[] $license_ids License ids.
	 * @param int   $per_license Most resources per license.
	 * @return array<int, Resource[]> License id => closed resources, newest first.
	 */
	public static function closed_for_licenses( array $license_ids, int $per_license = 3 ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $license_ids ), static fn( $id ) => $id > 0 ) ) );

		if ( ! $ids || $per_license < 1 ) {
			return array();
		}

		$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table, one query; the placeholders are built to match the ids.
		$found = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, license_id FROM %i WHERE license_id IN ( $marks ) AND deactivated_at IS NOT NULL AND kind <> 'site' ORDER BY id DESC",
				array_merge( array( Install::tables()['activations'] ), $ids )
			),
			ARRAY_A
		);
		// phpcs:enable

		$pick = array();
		$by   = array();

		foreach ( $found as $row ) {
			$license_id = (int) $row['license_id'];

			if ( count( $by[ $license_id ] ?? array() ) < $per_license ) {
				$by[ $license_id ][] = (int) $row['id'];
				$pick[]              = (int) $row['id'];
			}
		}

		$rows = Licenses::activations( $pick );
		$out  = array();

		foreach ( $by as $license_id => $activation_ids ) {
			foreach ( $activation_ids as $id ) {
				if ( isset( $rows[ $id ] ) ) {
					$out[ $license_id ][] = new self( $rows[ $id ] );
				}
			}
		}

		return $out;
	}

	/**
	 * A state in words, translated.
	 *
	 * @param string $state State (see STATES).
	 */
	public static function state_label( string $state ): string {
		$labels = array(
			'requested'    => __( 'Requested', 'beltoft-services' ),
			'provisioning' => __( 'Being set up', 'beltoft-services' ),
			'ready'        => __( 'Ready', 'beltoft-services' ),
			'paused'       => __( 'Paused', 'beltoft-services' ),
			'deleting'     => __( 'Being removed', 'beltoft-services' ),
			'deleted'      => __( 'Removed', 'beltoft-services' ),
			'failed'       => __( 'Needs attention', 'beltoft-services' ),
		);

		return $labels[ $state ] ?? $state;
	}

	/**
	 * Ids of the live resources of a kind, oldest first unless told otherwise. The one query behind every
	 * sweep; the licences API answers it, so no other class reads the licences tables.
	 *
	 * @param string $kind  Activation kind.
	 * @param int    $after Only ids above this one (0 = all), for a paged run.
	 * @param int    $limit At most this many (0 = no limit).
	 * @param string $order 'ASC' (default) or 'DESC'.
	 * @return int[]
	 */
	public static function live_ids( string $kind, int $after = 0, int $limit = 0, string $order = 'ASC' ): array {
		// The licences API reads an empty kind as every kind; here it has never meant that.
		return '' === $kind ? array() : Licenses::live_resource_ids( $kind, $after, $limit, $order );
	}

	/**
	 * Ids of the live resources of a kind whose stored meta has a key set to a value. The match is exact:
	 * 12 does not find 112 or "12", and a text value is found whatever its characters. Pass a list of values
	 * to find any of them; the ids come back in one order, each once.
	 *
	 * @param string                                       $kind  Activation kind.
	 * @param string                                       $key   Meta key.
	 * @param string|int|float|bool|null|array<int, mixed> $value One scalar, or a list of scalars (any of them).
	 * @param string                                       $order 'ASC' (default) or 'DESC'.
	 * @return int[]
	 */
	public static function find_by_meta( string $kind, string $key, $value, string $order = 'ASC' ): array {
		if ( '' === $kind ) {
			return array();
		}

		// One query for the whole list; the ids come back in id order, each once.
		return Licenses::resource_ids_by_meta_any( $kind, $key, is_array( $value ) ? $value : array( $value ), $order );
	}

	/**
	 * Ids of the live resources of a kind whose meta holds a list under a key (empty or not).
	 *
	 * @param string $kind  Activation kind.
	 * @param string $key   Meta key.
	 * @param string $order 'ASC' (default) or 'DESC'.
	 * @return int[]
	 */
	public static function find_with_list( string $kind, string $key, string $order = 'ASC' ): array {
		$ids = array();

		foreach ( '' === $kind ? array() : Licenses::resource_ids_having_meta( $key ) as $id ) {
			$row = Licenses::activation( (int) $id );

			if ( $row && $kind === $row['kind'] && isset( $row['meta'][ $key ] ) && is_array( $row['meta'][ $key ] ) && array_is_list( $row['meta'][ $key ] ) ) {
				$ids[] = (int) $id;
			}
		}

		return 'DESC' === strtoupper( $order ) ? array_reverse( $ids ) : $ids;
	}

	/**
	 * How many live resources (not closed, not a site) run on these variations of a product.
	 *
	 * @param int[] $variation_ids Variation ids.
	 */
	public static function count_live_on_variations( array $variation_ids ): int {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'intval', $variation_ids ) ) );

		if ( ! $ids ) {
			return 0;
		}

		$tables = Install::tables();
		$sql    = 'SELECT COUNT(*) FROM %i a JOIN %i l ON l.id = a.license_id WHERE a.deactivated_at IS NULL AND a.kind <> \'site\' AND l.variation_id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the licenses tables, always fresh; fixed fragments, every value a placeholder.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( $tables['activations'], $tables['licenses'] ), $ids ) ) );
	}

	/**
	 * Is any live resource (of any kind) holding a value under a key? Set means present and not null.
	 *
	 * @param string $key Meta key.
	 */
	public static function any_meta_set( string $key ): bool {
		return array() !== Licenses::resource_ids_having_meta( $key );
	}

	/**
	 * Ids of the resources of any kind but site, live or closed, whose meta holds a value under a key (a cleared null does not count).
	 * Unlike find_by_meta() this includes closed resources: what a closed resource is still owed is found through it.
	 *
	 * @param string   $key    Meta key.
	 * @param string[] $any_of Narrowing: JSON fragments as stored (for example '"state":"deleted"'); when given, only rows whose meta holds
	 *                         at least one of them. Narrows in SQL, so a list of what is left to do never reads every row.
	 * @param string   $kind   Narrowing: only this activation kind, or empty for any.
	 * @return int[]
	 */
	public static function ids_with_meta_value( string $key, array $any_of = array(), string $kind = '' ): array {
		global $wpdb;

		$prefix = wp_json_encode( $key ) . ':';
		$sql    = "SELECT id FROM %i WHERE kind <> 'site' AND meta LIKE %s AND meta NOT LIKE %s";
		$args   = array( Install::tables()['activations'], '%' . $wpdb->esc_like( $prefix ) . '%', '%' . $wpdb->esc_like( $prefix . 'null' ) . '%' );

		if ( '' !== $kind ) {
			$sql   .= ' AND kind = %s';
			$args[] = $kind;
		}

		$any_of = array_values( array_filter( array_map( 'strval', $any_of ), 'strlen' ) );

		if ( $any_of ) {
			$sql .= ' AND ( ' . implode( ' OR ', array_fill( 0, count( $any_of ), 'meta LIKE %s' ) ) . ' )';

			foreach ( $any_of as $fragment ) {
				$args[] = '%' . $wpdb->esc_like( $fragment ) . '%';
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the licenses table, always fresh; fixed fragments, every value a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$ids  = array();

		foreach ( (array) $rows as $row ) {
			$ids[] = (int) $row['id'];
		}

		return $ids;
	}

	/**
	 * Ids of the resources of the given kinds that match a search term, newest first. One query over the activation row
	 * (its domain, live domain, the whole stored meta) and its license (key, email, user, order, subscription); a term
	 * that is an IP address matches that address exactly in the meta (a longer address is not found by a shorter
	 * one), a number also matches the activation id, license id, order, subscription and VM id, and vm-<hex> finds the
	 * uuid it was made from. Users found elsewhere (login, name) come in as $user_ids and match through the license.
	 *
	 * @param string   $term            Search term (trimmed here; empty finds nothing).
	 * @param string[] $kinds           Activation kinds to look in.
	 * @param bool     $include_deleted Also closed (deactivated) resources.
	 * @param int[]    $user_ids        Users whose licenses match too.
	 * @param int[]    $resource_ids    Resources found by other means (the address tables) that match too.
	 * @return int[]
	 */
	public static function search_ids( string $term, array $kinds, bool $include_deleted = false, array $user_ids = array(), array $resource_ids = array() ): array {
		global $wpdb;

		$term  = trim( $term );
		$kinds = array_values( array_filter( array_map( 'strval', $kinds ), 'strlen' ) );

		if ( '' === $term || ! $kinds ) {
			return array();
		}

		$like   = static fn( string $v ): string => '%' . $wpdb->esc_like( $v ) . '%';
		$conds  = array();
		$args   = array();
		$ip     = false !== filter_var( $term, FILTER_VALIDATE_IP ) ? $term : '';
		$packed = '' !== $ip ? inet_pton( $ip ) : false;
		$digits = ctype_digit( $term ) && strlen( $term ) <= 12;

		if ( '' !== $ip ) {
			$forms = array_unique( array_filter( array( $ip, false !== $packed ? (string) inet_ntop( $packed ) : '' ) ) );

			foreach ( $forms as $form ) {
				$conds[] = '( a.meta LIKE %s OR a.meta LIKE %s )';
				$args[]  = $like( '"' . $form . '"' );
				$args[]  = $like( '"' . $form . '/' );
			}

			$conds[] = 'a.domain = %s';
			$args[]  = $ip;
		} else {
			$encoded = trim( (string) wp_json_encode( $term ), '"' );

			// A number is an id, not a piece of text: it would match half of the meta (addresses, sizes).
			foreach ( $digits ? array() : array_unique( array( $term, $encoded ) ) as $form ) {
				$conds[] = 'a.meta LIKE %s';
				$args[]  = $like( $form );
			}

			foreach ( array( 'a.domain', 'a.live_domain', 'l.email', 'l.license_key' ) as $column ) {
				$conds[] = $column . ' LIKE %s';
				$args[]  = $like( $term );
			}

			if ( preg_match( '/^vm-([0-9a-f]{4,})$/iD', $term, $m ) ) {
				$conds[] = 'a.meta LIKE %s';
				$args[]  = $like( '"uuid":"' . strtolower( $m[1] ) );
			}
		}

		if ( $digits ) {
			$n = (int) $term;

			foreach ( array( 'a.id', 'a.license_id', 'l.order_id', 'l.subscription_id', 'l.user_id' ) as $column ) {
				$conds[] = $column . ' = %d';
				$args[]  = $n;
			}

			$conds[] = 'a.meta REGEXP %s';
			$args[]  = '"vmid":"?' . $n . '"?[,}]';
		}

		$user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ), static fn( $id ) => $id > 0 ) ) );

		if ( $user_ids ) {
			$conds[] = 'l.user_id IN ( ' . implode( ', ', array_fill( 0, count( $user_ids ), '%d' ) ) . ' )';
			$args    = array_merge( $args, $user_ids );
		}

		$resource_ids = array_values( array_unique( array_filter( array_map( 'intval', $resource_ids ), static fn( $id ) => $id > 0 ) ) );

		if ( $resource_ids ) {
			$conds[] = 'a.id IN ( ' . implode( ', ', array_fill( 0, count( $resource_ids ), '%d' ) ) . ' )';
			$args    = array_merge( $args, $resource_ids );
		}

		$sql  = 'SELECT a.id FROM %i a LEFT JOIN %i l ON l.id = a.license_id WHERE a.kind IN ( ' . implode( ', ', array_fill( 0, count( $kinds ), '%s' ) ) . " ) AND a.kind <> 'site'";
		$sql .= $include_deleted ? '' : ' AND a.deactivated_at IS NULL';
		$sql .= ' AND ( ' . implode( ' OR ', $conds ) . ' ) ORDER BY a.id DESC';

		$tables = Install::tables();
		$args   = array_merge( array( $tables['activations'], $tables['licenses'] ), $kinds, $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the licenses tables, always fresh; fixed fragments, every value a placeholder.
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );

		return array_map( 'intval', (array) $rows );
	}

	/**
	 * When the resource was closed (its activation ended), as stored (UTC), or empty while it is live.
	 */
	public function ended_at(): string {
		return (string) ( $this->row['deactivated_at'] ?? '' );
	}

	/**
	 * The activation kind (the kind of its driver).
	 */
	public function kind(): string {
		return (string) ( $this->row['kind'] ?? '' );
	}

	/**
	 * The activation id.
	 */
	public function id(): int {
		return (int) $this->row['id'];
	}

	/**
	 * The license row.
	 *
	 * @return array<string, mixed>
	 */
	public function license(): array {
		$id      = (int) $this->row['license_id'];
		$license = self::remembered( 'license:' . $id, static fn() => Licenses::find( $id ) );

		return $license ? $license : array();
	}

	/**
	 * The per-request memo of the licenses and live resources read for a My Account page. It is OFF unless a page turns it on
	 * (memo_begin), so a job, a webhook or a test never reads a value that is not fresh. It is emptied by every write that
	 * goes through this class and by the license actions of beltoft-licenses (memo_hooks).
	 *
	 * @var array<string, mixed>|null Null when off.
	 */
	private static ?array $memo = null;

	/**
	 * Turns the per-request memo on (empty). Call memo_end() when the request or the test is done.
	 */
	public static function memo_begin(): void {
		self::$memo = array();
	}

	/**
	 * Turns the memo off and drops what it holds.
	 */
	public static function memo_end(): void {
		self::$memo = null;
	}

	/**
	 * Drops what the memo holds (a row was written). The memo stays on.
	 */
	public static function memo_flush(): void {
		if ( null !== self::$memo ) {
			self::$memo = array();
		}
	}

	/**
	 * A value read once per request while the memo is on, read every time when it is off. A null value is remembered too.
	 *
	 * @param string   $key  Key, for example "license:12".
	 * @param callable $load Reads the value.
	 * @return mixed
	 */
	public static function remembered( string $key, callable $load ) {
		if ( null === self::$memo ) {
			return $load();
		}

		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = $load();
		}

		return self::$memo[ $key ];
	}

	/**
	 * Empties the memo whenever beltoft-licenses writes a license or an activation, and turns it on for My Account pages.
	 */
	public static function memo_hooks(): void {
		foreach ( array( 'license_created', 'license_updated', 'status_changed', 'expiry_changed', 'activated', 'deactivated' ) as $name ) {
			add_action( 'beltoft_licenses_' . $name, array( __CLASS__, 'memo_flush' ), 1, 0 );
		}

		add_action(
			'wp',
			static function (): void {
				if ( function_exists( 'is_account_page' ) && is_account_page() && ! wp_doing_ajax() ) {
					self::memo_begin();
				}
			},
			1
		);
	}

	/**
	 * Does the row carry its metadata? A row without a uuid is corrupt: it reads as failed
	 * and must never be provisioned again.
	 */
	public function is_valid(): bool {
		$meta = is_array( $this->row['meta'] ?? null ) ? $this->row['meta'] : array();

		return isset( $meta['uuid'] ) && is_scalar( $meta['uuid'] ) && '' !== (string) $meta['uuid'];
	}

	/**
	 * Is the service gone: its activation closed, or its state deleted? Such a service is never listed as live.
	 * Pass the resource a lookup gave (null when the license has no live resource).
	 *
	 * @param Resource|null $resource Resource, or null when there is none.
	 */
	public static function gone( ?Resource $resource ): bool {
		// A service the customer asked to delete is gone for the lists from that moment, also while the deletion still runs:
		// its licence is revoked at once, so a row would only say "Working" until the next page load.
		return ! $resource || ! $resource->is_live() || 'deleted' === $resource->get( 'state' ) || 'deleted' === $resource->get( 'desired' );
	}

	/**
	 * Is the resource still live (not closed)?
	 */
	public function is_live(): bool {
		return ! empty( $this->row['live_domain'] );
	}

	/**
	 * Is the service the customer's own? The one rule for "this service belongs to the signed-in customer": a missing
	 * customer (0) owns nothing. Callers add their own state check (is_live, accepts_actions, shows_status).
	 *
	 * @param int $user_id Customer.
	 */
	public function owned_by( int $user_id ): bool {
		return $user_id > 0 && (int) ( $this->license()['user_id'] ?? 0 ) === $user_id;
	}

	/**
	 * May the customer open it? What the classic lists show: the customer's own, and a license held by the e-mail address alone
	 * (user_id empty) while the customer's address is verified (beltoft-licenses Endpoint::licenses_for_user()). The classic page draws
	 * such a service without its buttons; every action route still asks owned_by().
	 */
	public function visible_to( int $user_id ): bool {
		if ( $this->owned_by( $user_id ) ) {
			return true;
		}

		$license = $this->license();

		if ( $user_id < 1 || ! $license || ! empty( $license['user_id'] ) ) {
			return false;
		}

		return in_array( (int) $license['id'], array_map( 'intval', array_column( \BeltoftLicenses\Account\Endpoint::licenses_for_user( $user_id ), 'id' ) ), true );
	}

	/**
	 * May its customer see its state? While it is live, its license is active and it is
	 * meant to run: not when it is paused or on its way out. A failed resource shows (as
	 * failed), so the customer knows to get in touch.
	 */
	public function shows_status(): bool {
		if ( ! $this->is_live() || $this->on_hold() || 'ready' !== $this->get( 'desired' ) || in_array( $this->get( 'state' ), array( 'paused', 'deleting', 'deleted' ), true ) ) {
			return false;
		}

		$license = $this->license();

		return $license && Licenses::STATUS_ACTIVE === Licenses::effective_status( $license );
	}

	/**
	 * Is the service held for a breach of the terms (meta breach_at)? A held service stays
	 * paused: no license event, renewal, admin resume or customer action lifts the hold, only
	 * "Lift hold" does (Admin\Panel).
	 */
	public function on_hold(): bool {
		return null !== $this->get( 'breach_at' );
	}

	/**
	 * May its customer run actions on it now? Only when it shows its status, is ready, is valid
	 * and no other desired state is waiting to be applied.
	 */
	public function accepts_actions(): bool {
		return $this->is_valid()
			&& ! $this->on_hold()
			&& 'ready' === $this->get( 'state' )
			&& null === $this->pending_desire()
			&& $this->shows_status();
	}

	/**
	 * The domain resource this DNS hosting was folded into (0 when it was not). A folded resource
	 * is history: it sends no mail, is not listed, and never touches the zone the domain owns.
	 */
	public function folded_into(): int {
		return (int) $this->get( 'folded_into' );
	}

	/**
	 * One property, typed, with its default when unset.
	 *
	 * @param string $key Property.
	 * @return mixed
	 */
	public function get( string $key ) {
		$meta  = is_array( $this->row['meta'] ?? null ) ? $this->row['meta'] : array();
		$value = $meta[ $key ] ?? null;

		if ( ! $this->is_valid() ) {
			if ( 'state' === $key ) {
				return 'failed';
			}
			if ( 'last_error' === $key ) {
				return 'Resource metadata missing';
			}
		}

		switch ( $key ) {
			case 'plan':
			case 'steps':
				return is_array( $value ) ? $value : array();
			case 'attempts':
			case 'progress_resets':
			case 'wait_since':
				return (int) $value;
			case 'plan_dirty':
			case 'protected':
			case 'replace_after_delete':
				return (bool) $value;
			case 'desired_at':
				return is_numeric( $value ) ? (float) $value : 0.0;
			case 'next_attempt_at':
			case 'paused_at':
			case 'warned_at':
			case 'deletes_at':
			case 'breach_at':
				return null === $value || '' === $value ? null : (int) $value;
			case 'state':
				return is_string( $value ) ? $value : 'requested';
			case 'desired':
				return is_string( $value ) ? $value : 'ready';
			case 'uuid':
			case 'driver':
			case 'last_error':
			case 'waiting':
			case 'remote_id':
			case 'breach_reason':
				return is_scalar( $value ) ? (string) $value : '';
			default:
				return $value;
		}
	}

	/**
	 * Merges values into the meta. Returns false when nothing could be stored.
	 *
	 * @param array<string, mixed> $meta Values.
	 */
	public function set( array $meta ): bool {
		if ( false === json_encode( $meta ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- strict check: wp_json_encode would repair invalid UTF-8 silently.
			return false;
		}

		self::memo_flush();

		if ( ! Licenses::update_resource_meta( $this->id(), $meta ) ) {
			return false;
		}

		self::memo_flush();

		$fresh = Licenses::activation( $this->id() );

		if ( $fresh ) {
			$this->row = $fresh;
		}

		/**
		 * Values were stored in a resource's meta (the one writer of a state or a plan). Features that remember
		 * something derived from the meta, such as a capacity total, forget it here.
		 *
		 * @param Resource             $resource The resource.
		 * @param array<string, mixed> $meta     The values stored.
		 */
		do_action( 'beltoft_services_resource_saved', $this, $meta );

		return true;
	}

	/**
	 * Option prefix for a desired state that is waiting for the resource lock.
	 */
	public const PENDING_DESIRE_PREFIX = 'beltoft_services_pending_desire_';

	/**
	 * The option that holds a resource's desired state waiting for its lock.
	 *
	 * @param int $activation_id Activation id.
	 */
	public static function pending_desire_option( int $activation_id ): string {
		return self::PENDING_DESIRE_PREFIX . $activation_id;
	}

	/**
	 * The desired state waiting for the lock, or null. Read from the database, not the
	 * option cache: another request may have written or applied it.
	 *
	 * @return array{state: string, reason: string, replace: bool, at: float}|null
	 */
	public function pending_desire(): ?array {
		$raw = self::pending_raw( $this->id() );

		return null === $raw ? null : self::decode_pending( $raw );
	}

	/**
	 * Queues a desired state for the next step instead of storing it now: what desire() does
	 * when the resource lock stays busy. A pending desire that was requested later is kept.
	 *
	 * @param string $state   ready, paused or deleted.
	 * @param string $reason  What happened, for the history.
	 * @param bool   $replace For deleted: make a new service once the deletion completes.
	 */
	public function queue_desire( string $state, string $reason, bool $replace = false ): void {
		$this->queue( $state, $reason, $replace, microtime( true ) );
	}

	/**
	 * Applies the desired state waiting for the lock, through desire(). Called by the
	 * reconciler under the resource lock. The option is removed by desire() once the desire
	 * is stored (or refused), never before, so a failed write keeps it for the next step.
	 *
	 * @return bool Whether a desire was stored.
	 */
	public function apply_pending_desire(): bool {
		$pending = $this->pending_desire();

		if ( ! $pending ) {
			return false;
		}

		return $this->store_desire( $pending['state'], $pending['reason'], $pending['replace'], $pending['at'] );
	}

	/**
	 * Seconds desire() waits for the resource lock.
	 */
	public const DESIRE_LOCK_WAIT = 2;

	/**
	 * History text when a desired state other than deleted arrives during a deletion.
	 */
	public const DELETION_IN_PROGRESS = 'Deletion in progress.';

	/**
	 * Added to DELETION_IN_PROGRESS when a new service follows the deletion.
	 */
	public const DELETION_REPLACED = ' A new service will follow when it completes.';

	/**
	 * Error alerted when a desired state cannot be stored.
	 */
	public const DESIRE_ERROR = 'Desired state "%s" could not be stored';

	/**
	 * Sets the desired state and writes a history event. Pausing records when; wanting it
	 * ready again clears that. A change of the desired state resets the reconciler's attempt
	 * count (meta op, attempts) and its alert memory. Never deletes anything by itself. The
	 * event is written only when the change was stored.
	 *
	 * Runs under the resource lock (the reconciler's, re-entrant within one connection), so
	 * a running job never overwrites it. When the lock stays busy, the change is kept in its
	 * own option (queue_desire(), so no meta write can drop it), the resource is queued, and
	 * the next step applies it. Desires are ordered by when they were requested (meta
	 * `desired_at`): an older pending desire never overrides a newer stored one.
	 *
	 * Deleted is terminal: once desired, it is never left. With $replace, the reconciler
	 * makes a new service when the deletion completes on an active license (meta
	 * `replace_after_delete`); the history of a refused desire says so.
	 *
	 * A desired state that cannot be stored alerts the admin (at most once an hour) and keeps
	 * a pending desire in place for the next step.
	 *
	 * @param string $state   ready, paused or deleted.
	 * @param string $reason  What happened, for the history.
	 * @param bool   $replace For deleted: make a new service once the deletion completes.
	 * @param string $origin  For deleted: retention or breach when that asked for it (such a deletion that has not
	 *                        started can still be cancelled, see delete_cancellable()); empty for anyone else, which is terminal.
	 * @return bool Whether it was stored now.
	 */
	public function desire( string $state, string $reason, bool $replace = false, string $origin = '' ): bool {
		return $this->store_desire( $state, $reason, $replace, microtime( true ), $origin );
	}

	/**
	 * Stores a desired state requested at a given time (see desire()).
	 *
	 * @param string $state   ready, paused or deleted.
	 * @param string $reason  What happened, for the history.
	 * @param bool   $replace For deleted: make a new service once the deletion completes.
	 * @param float  $at      When it was requested (microtime).
	 * @param string $origin  For deleted: retention, breach or empty.
	 * @return bool Whether it was stored now.
	 */
	private function store_desire( string $state, string $reason, bool $replace, float $at, string $origin = '' ): bool {
		if ( ! in_array( $state, self::DESIRED, true ) ) {
			_doing_it_wrong( __CLASS__ . '::desire', esc_html( sprintf( 'Unknown desired state "%s".', $state ) ), '0.1.0' );
			return false;
		}

		$lock = Locks::name( 'resource', $this->id() );

		/**
		 * Seconds desire() waits for the resource lock before it queues the desired state.
		 *
		 * @param int $seconds Seconds (default Resource::DESIRE_LOCK_WAIT).
		 */
		$wait = max( 0, (int) apply_filters( 'beltoft_services_desire_lock_wait', self::DESIRE_LOCK_WAIT ) );

		if ( ! Locks::acquire( $lock, $wait ) ) {
			$this->queue( $state, $reason, $replace, $at );
			return false;
		}

		$event = $reason;

		try {
			$fresh = Licenses::activation( $this->id() );

			if ( $fresh ) {
				$this->row = $fresh;
			}

			// A desire requested after this one was stored already: this one is superseded.
			if ( $at < $this->get( 'desired_at' ) ) {
				$this->forget_pending( $at );
				return false;
			}

			$cancel = false;

			if ( 'deleted' === $this->get( 'desired' ) && 'deleted' !== $state ) {
				// A renewal cancels a deletion that retention or a breach hold asked for, as long as
				// nothing was deleted yet. Anything else is terminal.
				if ( 'ready' === $state && $this->delete_cancellable() ) {
					$cancel = true;
				} else {
					$this->forget_pending( $at );
					Events::add( (int) $this->row['license_id'], 'service', $this->deletion_in_progress() );
					return false;
				}
			}

			// A breach hold is lifted by an admin only: nothing else may make the service ready.
			if ( 'ready' === $state && $this->on_hold() ) {
				$this->forget_pending( $at );
				Events::add( (int) $this->row['license_id'], 'service', self::HOLD_REFUSED );
				return false;
			}

			$meta = array(
				'desired'    => $state,
				'desired_at' => $at,
			);

			// A new desired state is a new start for the reconciler: a fresh attempt count, and a
			// failure under it is alerted again.
			if ( $this->get( 'desired' ) !== $state ) {
				$meta['op']              = '';
				$meta['attempts']        = 0;
				$meta['progress_resets'] = 0;
				$meta['alerted']         = '';
			}

			if ( 'deleted' === $state ) {
				// Once a deletion is desired, "no replacement" wins: a later request (retention)
				// cannot turn replacement back on after a deliberate deletion.
				$already                      = 'deleted' === $this->get( 'desired' );
				$meta['replace_after_delete'] = $already ? ( $replace && $this->get( 'replace_after_delete' ) ) : $replace;
				// Whoever asks again for a deletion that was started by retention makes it their own: terminal.
				$meta['delete_origin']        = $already ? ( '' === $origin ? '' : (string) $this->get( 'delete_origin' ) ) : $origin;
			} elseif ( 'paused' === $state ) {
				if ( null === $this->get( 'paused_at' ) ) {
					$meta['paused_at']     = time();
					$meta['paused_reason'] = $reason;
				}
			} else {
				if ( $cancel ) {
					$meta['delete_origin']        = '';
					$meta['delete_started']       = false;
					$meta['delete_held_alerted']  = null;
					$meta['delete_paused']        = false;
					$meta['replace_after_delete'] = false;

					// Nothing was deleted: the service goes back to what it was before the deletion started.
					if ( 'deleting' === $this->get( 'state' ) ) {
						$meta['state'] = 'paused';
					}

					$event = $reason . ': the deletion was cancelled';
				}

				$meta['paused_at']     = null;
				$meta['paused_reason'] = '';
				$meta['warned_at']       = null;
				$meta['deletes_at']      = null;
				$meta['warn_started_at'] = null;
				$meta['warn_alerted']    = null;
				$meta['reported']        = '';
			}

			if ( ! $this->set( $meta ) ) {
				Alerts::write_failed( $this, sprintf( self::DESIRE_ERROR, $state ) );
				return false;
			}

			// Stored: a pending desire requested up to now is done (a newer one stays).
			$this->forget_pending( $at );
		} finally {
			Locks::release( $lock );
		}

		Events::add( (int) $this->row['license_id'], 'service', $event );

		return true;
	}

	/**
	 * Can a pending deletion still be called off? Only one that retention or a breach hold asked
	 * for (meta delete_origin), before the first driver delete call (meta delete_started), and, for
	 * a retention deletion, only while the license is active again. A breach deletion needs the
	 * hold lifted. An admin's deletion is terminal.
	 */
	public function delete_cancellable(): bool {
		if ( 'deleted' !== $this->get( 'desired' ) || $this->get( 'delete_started' ) || ! in_array( $this->get( 'delete_origin' ), array( 'retention', 'breach' ), true ) ) {
			return false;
		}

		if ( 'breach' === $this->get( 'delete_origin' ) && $this->on_hold() ) {
			return false;
		}

		$license = $this->license();

		return $license && Licenses::STATUS_ACTIVE === Licenses::effective_status( $license );
	}

	/**
	 * History text when a ready desire is refused during a breach hold.
	 */
	public const HOLD_REFUSED = 'Resume refused: the service is on breach hold. Lift the hold first.';

	/**
	 * History text of a desire refused during a deletion.
	 */
	private function deletion_in_progress(): string {
		$text = self::DELETION_IN_PROGRESS;

		if ( $this->get( 'replace_after_delete' ) ) {
			$license = $this->license();

			if ( $license && Licenses::STATUS_ACTIVE === Licenses::effective_status( $license ) ) {
				$text .= self::DELETION_REPLACED;
			}
		}

		return $text;
	}

	/**
	 * Writes a pending desire, unless one requested later is already waiting, and queues the
	 * resource. A waiting deletion is terminal here too: a later other desire leaves it in
	 * place, and a later deletion keeps "no replacement" if the waiting one had it. A write
	 * that fails alerts the admin (at most once an hour), so no desire is lost silently.
	 *
	 * @param string $state   Desired state.
	 * @param string $reason  Reason.
	 * @param bool   $replace Replace after deletion.
	 * @param float  $at      When it was requested.
	 */
	private function queue( string $state, string $reason, bool $replace, float $at ): void {
		global $wpdb;

		$waiting = $this->pending_desire();

		if ( $waiting && 'deleted' === $waiting['state'] && $waiting['at'] <= $at ) {
			if ( 'deleted' !== $state ) {
				Jobs::enqueue( $this->id() );
				return;
			}

			$replace = $replace && $waiting['replace'];
		}

		if ( ! $waiting || $waiting['at'] <= $at ) {
			$name  = self::pending_desire_option( $this->id() );
			$value = maybe_serialize(
				array(
					'state'   => $state,
					'reason'  => $reason,
					'replace' => $replace,
					'at'      => $at,
					'token'   => wp_generate_uuid4(),
				)
			);

			// One statement, whether or not the option exists: no cached view of it can turn
			// the write into an update of nothing.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- caches are cleared below.
			$written = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( option_name, option_value, autoload ) VALUES ( %s, %s, %s ) ON DUPLICATE KEY UPDATE option_value = VALUES( option_value )', $wpdb->options, $name, $value, 'off' ) );
			self::forget_cached_option( $name );

			if ( false === $written ) {
				Alerts::write_failed( $this, sprintf( self::DESIRE_ERROR, $state ) );
			}
		}

		Jobs::enqueue( $this->id() );
	}

	/**
	 * Removes the pending desire if it was requested at or before $at. A newer one, or one
	 * written after it was read, stays.
	 *
	 * @param float $at Request time of the desire just handled.
	 */
	private function forget_pending( float $at ): void {
		global $wpdb;

		$name = self::pending_desire_option( $this->id() );
		$raw  = self::pending_raw( $this->id() );

		if ( null === $raw ) {
			return;
		}

		$pending = self::decode_pending( $raw );

		if ( $pending && $pending['at'] > $at ) {
			return;
		}

		// Only the value that was read: a pending desire written since then stays.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- caches are cleared below.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $name, $raw ) );
		self::forget_cached_option( $name );
	}

	/**
	 * The stored value of a resource's pending desire option, or null.
	 *
	 * @param int $activation_id Activation id.
	 */
	private static function pending_raw( int $activation_id ): ?string {
		global $wpdb;

		// Always fresh (other requests write it), except inside a My Account page request, where the memo holds it until a write here.
		return self::remembered(
			'pending:' . $activation_id,
			static function () use ( $wpdb, $activation_id ): ?string {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- always fresh: other requests write it.
				$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::pending_desire_option( $activation_id ) ) );

				return null === $raw ? null : (string) $raw;
			}
		);
	}

	/**
	 * A pending desire from its stored value, or null when it is unreadable.
	 *
	 * @param string $raw Stored value.
	 * @return array{state: string, reason: string, replace: bool, at: float}|null
	 */
	private static function decode_pending( string $raw ): ?array {
		$pending = maybe_unserialize( $raw );

		if ( ! is_array( $pending ) || ! isset( $pending['state'] ) ) {
			return null;
		}

		return array(
			'state'   => (string) $pending['state'],
			'reason'  => (string) ( $pending['reason'] ?? '' ),
			'replace' => ! empty( $pending['replace'] ),
			'at'      => (float) ( $pending['at'] ?? 0 ),
		);
	}

	/**
	 * Drops WordPress's cached copy of an option written with SQL.
	 *
	 * @param string $name Option name.
	 */
	private static function forget_cached_option( string $name ): void {
		self::memo_flush();
		wp_cache_delete( $name, 'options' );

		$missing = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}

	/**
	 * Error alerted when a new plan cannot be stored.
	 */
	public const PLAN_ERROR = 'The new plan could not be stored';

	/**
	 * Stores a new plan snapshot and marks it dirty, so the reconciler applies it
	 * (update_plan), and writes a history event. Runs under the resource lock like desire(),
	 * so a running job never overwrites it or marks it applied by mistake. A resource whose
	 * deletion is desired keeps its plan: a replacement takes the product's plan anyway.
	 *
	 * @param array<string, mixed> $plan   Plan snapshot.
	 * @param string               $reason What happened, for the history.
	 * @return bool|null True when stored (or nothing to do), false when it could not be stored
	 *                   (the admin is alerted), null when the lock stayed busy (try again later).
	 */
	public function change_plan( array $plan, string $reason ): ?bool {
		return $this->locked(
			function () use ( $plan, $reason ): bool {
				// A resource on its way out keeps its plan.
				if ( 'deleted' === $this->get( 'desired' ) ) {
					return true;
				}

				if ( ! $this->set(
					array(
						'plan'       => $plan,
						'plan_dirty' => true,
					)
				) ) {
					Alerts::write_failed( $this, self::PLAN_ERROR );
					return false;
				}

				Events::add( (int) $this->row['license_id'], 'service', $reason );
				return true;
			}
		);
	}

	/**
	 * Error alerted when retention bookkeeping cannot be stored.
	 */
	public const RETENTION_ERROR = 'The retention state could not be stored';

	/**
	 * Stores retention bookkeeping (warned_at, reported) under the resource lock, only while
	 * the resource is still paused since $paused_at: a desire that changed it in the meantime
	 * (a renewal) wins, and the caller must then not warn.
	 *
	 * @param array<string, mixed> $meta      Values (warned_at, reported).
	 * @param int                  $paused_at The paused_at the caller decided on.
	 * @return bool Whether it was stored.
	 */
	public function record_retention( array $meta, int $paused_at ): bool {
		$meta = array_intersect_key( $meta, array_flip( array( 'warned_at', 'deletes_at', 'reported', 'warn_started_at', 'warn_alerted' ) ) );

		return true === $this->locked(
			function () use ( $meta, $paused_at ): bool {
				if ( 'paused' !== $this->get( 'desired' ) || $this->get( 'paused_at' ) !== $paused_at ) {
					return false;
				}

				if ( ! $this->set( $meta ) ) {
					Alerts::write_failed( $this, self::RETENTION_ERROR );
					return false;
				}

				return true;
			}
		);
	}

	/**
	 * Requests the deletion of a paused service after its retention period (with a new
	 * service to follow on a renewal), only if, under the resource lock, it is still meant to
	 * be paused since $paused_at, is not protected, has no desired state waiting, and its
	 * license is not active. A renewal stored in the meantime wins. When the lock stays busy
	 * nothing is stored or queued: the next retention run decides again.
	 *
	 * @param int    $paused_at The paused_at the caller decided on.
	 * @param string $reason    History text.
	 * @return bool Whether the deletion was stored.
	 */
	public function delete_if_still_paused( int $paused_at, string $reason ): bool {
		return true === $this->locked(
			function () use ( $paused_at, $reason ): bool {
				if ( 'paused' !== $this->get( 'desired' ) || $this->get( 'paused_at' ) !== $paused_at || $this->get( 'protected' ) ) {
					return false;
				}

				if ( null !== $this->pending_desire() ) {
					return false;
				}

				$license = $this->license();

				if ( ! $license || Licenses::STATUS_ACTIVE === Licenses::effective_status( $license ) ) {
					return false;
				}

				// The lock is re-entrant within this connection: desire() takes it again at once.
				return $this->desire( 'deleted', $reason, true, 'retention' );
			}
		);
	}

	/**
	 * Requests the deletion of a service whose breach hold began at $breach_at, under the
	 * resource lock and only while that hold is still the same one, the service is still meant
	 * to be paused and is not protected. No replacement follows, whatever the license says:
	 * billing is the admin's. A lifted hold, a protected service or a busy lock stores nothing.
	 *
	 * @param int    $breach_at The breach_at the caller decided on.
	 * @param string $reason    History text.
	 * @return bool Whether the deletion was stored.
	 */
	public function delete_if_still_held( int $breach_at, string $reason ): bool {
		return true === $this->locked(
			function () use ( $breach_at, $reason ): bool {
				if ( $this->get( 'breach_at' ) !== $breach_at || 'paused' !== $this->get( 'desired' ) || $this->get( 'protected' ) ) {
					return false;
				}

				return $this->desire( 'deleted', $reason, false, 'breach' );
			}
		);
	}

	/**
	 * Runs a callback under the resource lock (waiting as desire() does), on a fresh read of
	 * the row. Every meta write from outside a job (admin actions, the usage check) goes
	 * through here, so it never overwrites a running step's meta or is overwritten by it.
	 *
	 * @param callable $callback Returns whether it stored something.
	 * @return bool|null The callback's result, or null when the lock stayed busy.
	 */
	public function locked( callable $callback ): ?bool {
		$lock = Locks::name( 'resource', $this->id() );

		/** This filter is documented in src/Resource.php (store_desire()). */
		$wait = max( 0, (int) apply_filters( 'beltoft_services_desire_lock_wait', self::DESIRE_LOCK_WAIT ) );

		if ( ! Locks::acquire( $lock, $wait ) ) {
			return null;
		}

		try {
			$fresh = Licenses::activation( $this->id() );

			if ( $fresh ) {
				$this->row = $fresh;
			}

			return (bool) $callback();
		} finally {
			Locks::release( $lock );
		}
	}

	/**
	 * The four keys that clear a retry: the operation, its attempts, the next attempt and the admin alert mark.
	 * Merge it into a larger write when the same write changes more.
	 *
	 * @return array{op: string, attempts: int, next_attempt_at: null, alerted: string}
	 */
	public static function retry_reset(): array {
		return array(
			'op'              => '',
			'attempts'        => 0,
			'next_attempt_at' => null,
			'alerted'         => '',
		);
	}

	/**
	 * Clears the retry bookkeeping (see retry_reset()): the next run starts the operation afresh.
	 *
	 * @return bool Whether it was stored.
	 */
	public function reset_retries(): bool {
		return $this->set( self::retry_reset() );
	}

	/**
	 * Moves to a state and writes a history event, only when the change was stored.
	 *
	 * This fires nothing: no beltoft_services_state_changed, so no email, cascade or secret wipe follows (see
	 * ResourceTest::test_transition_fires_no_state_changed_action). Reconciler::move() is the path that tells
	 * listeners (transition, then Reconciler::notify()). Direct callers stay silent on purpose, and
	 * Structure\TransitionCallersTest lists them with the reason: Admin\Panel (forced delete; it calls
	 * Reconciler::notify() itself after the transition and the close), Apps\AppLicence (announces
	 * "cancelled" itself), Proxmox\Disk\DiskMeta (releases the disk capacity itself), Proxmox\Snapshot\SnapshotMeta (the
	 * parent's own email covers the customer), Proxmox\Vm\RestoreSteps (a failed disk keeps its volume, so no
	 * capacity release) and Proxmox\Vm\Reinstall (a reinstall to provisioning, which no listener acts on).
	 *
	 * @param string $state ready, paused, etc. (see STATES).
	 * @param string $event What happened, for the history.
	 * @return bool Whether it was stored.
	 */
	public function transition( string $state, string $event ): bool {
		if ( ! in_array( $state, self::STATES, true ) ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown state "%s".', $state ) ), '0.1.0' );
			return false;
		}

		if ( ! $this->set( array( 'state' => $state ) ) ) {
			return false;
		}

		Events::add( (int) $this->row['license_id'], 'service', $event );

		return true;
	}

	/**
	 * Closes the activation once the resource is deleted. The row stays as history.
	 */
	public function close(): void {
		Licenses::close_resource( $this->license(), (string) $this->row['kind'], (string) $this->row['domain'] );
		self::memo_flush();

		$fresh = Licenses::activation( $this->id() );

		if ( $fresh ) {
			$this->row = $fresh;
		}
	}
}

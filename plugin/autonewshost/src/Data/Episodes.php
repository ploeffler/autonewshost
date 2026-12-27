<?php
/**
 * Episodes and the events they contain.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Stores episodes. The meaning of further status values belongs to the callers.
 */
final class Episodes {

	public const PLANNED  = 'planned';
	public const APPROVED = 'approved';

	/**
	 * Creates an episode. One show has at most one episode per planned time.
	 *
	 * @param int      $show_id    Show (post id).
	 * @param int|null $planned_at Unix time, null for unplanned episodes.
	 * @return int Id of the new or already existing episode, 0 on error.
	 */
	public static function create( int $show_id, ?int $planned_at = null ): int {
		global $wpdb;
		$table  = Schema::table( 'episodes' );
		$now    = time();
		$result = $wpdb->query(
			$wpdb->prepare(
				// NULLIF keeps unplanned episodes outside the unique key.
				"INSERT INTO {$table} (show_id, planned_at, media_ids, created_at, updated_at)
				VALUES (%d, NULLIF(%d, 0), '[]', %d, %d)
				ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
				$show_id,
				(int) $planned_at,
				$now,
				$now
			)
		);
		return false === $result ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * One episode.
	 *
	 * @param int $id Episode id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'show_id', 'post_id', 'version', 'approved_by', 'approved_at', 'created_at', 'updated_at' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['planned_at']    = null === $row['planned_at'] ? null : (int) $row['planned_at'];
		$row['auto_approved'] = (bool) $row['auto_approved'];
		$media                = json_decode( (string) $row['media_ids'], true );
		$row['media_ids']     = is_array( $media ) ? array_map( 'intval', $media ) : array();
		return $row;
	}

	/**
	 * Sets status, post or media of an episode.
	 *
	 * Script and approval have their own methods.
	 *
	 * @param int                 $id   Episode id.
	 * @param array<string,mixed> $data Keys: status, post_id, media_ids.
	 */
	public static function update( int $id, array $data ): bool {
		global $wpdb;
		$data = array_intersect_key( $data, array_flip( array( 'status', 'post_id', 'media_ids' ) ) );
		if ( ! $data ) {
			return false;
		}
		if ( isset( $data['media_ids'] ) ) {
			$data['media_ids'] = (string) wp_json_encode( array_values( array_map( 'intval', (array) $data['media_ids'] ) ) );
		}
		$data['updated_at'] = time();
		return false !== $wpdb->update( Schema::table( 'episodes' ), $data, array( 'id' => $id ) );
	}

	/**
	 * Stores the hash of a new script. A changed script raises the version and voids the approval.
	 *
	 * @param int    $id   Episode id.
	 * @param string $hash Script hash (e.g. SHA-256).
	 */
	public static function set_script( int $id, string $hash ): bool {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		return false !== $wpdb->query(
			$wpdb->prepare(
				// MySQL assigns from left to right: script_hash is changed last.
				"UPDATE {$table} SET
					version = version + IF(script_hash = '', 0, 1),
					status = IF(status = %s, %s, status),
					approved_by = 0, approved_by_type = '', approved_at = 0, auto_approved = 0,
					updated_at = %d,
					script_hash = %s
				WHERE id = %d AND script_hash <> %s",
				self::APPROVED,
				self::PLANNED,
				time(),
				$hash,
				$id,
				$hash
			)
		);
	}

	/**
	 * Approves exactly this script version. Only the first of concurrent decisions takes effect.
	 *
	 * @param int    $id         Episode id.
	 * @param string $hash       Hash of the script that was checked.
	 * @param string $actor_type Log::VIRTUAL or Log::REAL.
	 * @param int    $actor_id   Virtual staff or user id.
	 * @param bool   $auto       Approved by rules without a person.
	 */
	public static function approve( int $id, string $hash, string $actor_type, int $actor_id, bool $auto ): bool {
		global $wpdb;
		if ( '' === $hash || ! in_array( $actor_type, array( Log::VIRTUAL, Log::REAL ), true ) ) {
			return false;
		}
		$table = Schema::table( 'episodes' );
		$now   = time();
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, approved_by = %d, approved_by_type = %s, approved_at = %d, auto_approved = %d, updated_at = %d
				WHERE id = %d AND script_hash = %s AND approved_at = 0",
				self::APPROVED,
				$actor_id,
				$actor_type,
				$now,
				$auto ? 1 : 0,
				$now,
				$id,
				$hash
			)
		);
	}

	/**
	 * Replaces the events of an episode, in the given order.
	 *
	 * @param int                                               $id    Episode id.
	 * @param array<int,array{event_id:int,updated_at?:int}>    $items Events.
	 */
	public static function set_items( int $id, array $items ): bool {
		global $wpdb;
		$table = Schema::table( 'episode_items' );
		if ( false === $wpdb->delete( $table, array( 'episode_id' => $id ) ) ) {
			return false;
		}
		$position = 0;
		foreach ( $items as $item ) {
			$row = array(
				'episode_id'       => $id,
				'event_id'         => (int) $item['event_id'],
				'position'         => $position++,
				'event_updated_at' => (int) ( $item['updated_at'] ?? 0 ),
			);
			if ( ! $wpdb->insert( $table, $row ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Which of these events a show has already used, with the newest event state it used.
	 *
	 * @param int            $show_id   Show (post id).
	 * @param array<int,int> $event_ids Events to look up.
	 * @return array<int,int> Event id => event_updated_at.
	 */
	public static function used_events( int $show_id, array $event_ids ): array {
		global $wpdb;
		if ( ! $event_ids ) {
			return array();
		}
		$items    = Schema::table( 'episode_items' );
		$episodes = Schema::table( 'episodes' );
		$marks    = implode( ',', array_fill( 0, count( $event_ids ), '%d' ) );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.event_id, MAX(i.event_updated_at) AS updated_at
				FROM {$items} i INNER JOIN {$episodes} e ON e.id = i.episode_id
				WHERE e.show_id = %d AND i.event_id IN ({$marks}) GROUP BY i.event_id", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
				array_merge( array( $show_id ), array_map( 'intval', array_values( $event_ids ) ) )
			),
			ARRAY_A
		);
		$used     = array();
		foreach ( $rows as $row ) {
			$used[ (int) $row['event_id'] ] = (int) $row['updated_at'];
		}
		return $used;
	}
}

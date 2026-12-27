<?php
/**
 * Audit log: who did what, virtual or real.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Appends and reads log entries.
 */
final class Log {

	public const VIRTUAL = 'virtual';
	public const REAL    = 'real';

	/**
	 * Adds an entry.
	 *
	 * @param string              $object_type Kind of object, e.g. "episode".
	 * @param int                 $object_id   Its id, 0 if none.
	 * @param string              $action      What happened, e.g. "approved".
	 * @param string              $actor_type  self::VIRTUAL or self::REAL.
	 * @param int                 $actor_id    Virtual staff or user id, 0 for the system itself.
	 * @param array<string,mixed> $details     Further data; never secrets.
	 * @return int Entry id, 0 on error or unknown actor type.
	 */
	public static function add( string $object_type, int $object_id, string $action, string $actor_type, int $actor_id = 0, array $details = array() ): int {
		global $wpdb;
		if ( ! in_array( $actor_type, array( self::VIRTUAL, self::REAL ), true ) ) {
			return 0;
		}
		$ok = $wpdb->insert(
			Schema::table( 'log' ),
			array(
				'object'     => $object_type,
				'object_id'  => $object_id,
				'action'     => $action,
				'actor_type' => $actor_type,
				'actor_id'   => $actor_id,
				'details'    => (string) wp_json_encode( $details ),
				'created_at' => time(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Entries of one object, oldest first.
	 *
	 * @param string $object_type Kind of object.
	 * @param int    $object_id   Its id.
	 * @param int    $limit       Maximum number.
	 * @return array<int,array<string,mixed>>
	 */
	public static function of( string $object_type, int $object_id, int $limit = 100 ): array {
		global $wpdb;
		$table = Schema::table( 'log' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE object = %s AND object_id = %d ORDER BY id LIMIT %d", $object_type, $object_id, $limit ),
			ARRAY_A
		);
		foreach ( $rows as &$row ) {
			$details        = json_decode( (string) $row['details'], true );
			$row['details'] = is_array( $details ) ? $details : array();
		}
		return $rows;
	}

	/**
	 * Deletes entries older than the given time.
	 *
	 * @param int $before Unix time.
	 */
	public static function purge_before( int $before ): int {
		global $wpdb;
		$table = Schema::table( 'log' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %d", $before ) );
	}
}

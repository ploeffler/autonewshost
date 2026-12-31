<?php
/**
 * The clip of one story in one newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- names of own options.

/**
 * Option `anh_clip_{newsroom}_{event}`, without show and episode. Uninstalling removes it with
 * the other options of the plugin.
 */
final class Record {

	public const TEXT    = 'text';
	public const QUEUED  = 'queued';
	public const RUNNING = 'running';
	public const DONE    = 'done';
	public const FAILED  = 'failed';

	private const PREFIX = 'anh_clip_';

	/**
	 * Whether a clip is being made.
	 *
	 * @param array<string,mixed> $record Result of get().
	 */
	public static function busy( array $record ): bool {
		return in_array( $record['status'] ?? '', array( self::QUEUED, self::RUNNING ), true );
	}

	/**
	 * Stored record, empty if there is none.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array<string,mixed>
	 */
	public static function get( int $newsroom, int $event ): array {
		$name = self::name( $newsroom, $event );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$record = get_option( $name, array() );
		return is_array( $record ) ? $record : array();
	}

	/**
	 * Changes some keys.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $change   New values.
	 * @return array<string,mixed> The record.
	 */
	public static function update( int $newsroom, int $event, array $change ): array {
		$record = $change + self::get( $newsroom, $event );
		update_option( self::name( $newsroom, $event ), $record, false );
		return $record;
	}

	/**
	 * Removes a record.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	public static function delete( int $newsroom, int $event ): void {
		delete_option( self::name( $newsroom, $event ) );
	}

	/**
	 * Every stored clip.
	 *
	 * @return array<int,array{0:int,1:int}> Newsroom and story.
	 */
	public static function all(): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		$found = array();
		foreach ( $names as $name ) {
			if ( preg_match( '/^' . self::PREFIX . '(\d+)_(\d+)$/', (string) $name, $m ) ) {
				$found[] = array( (int) $m[1], (int) $m[2] );
			}
		}
		return $found;
	}

	/**
	 * Name of the option.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	private static function name( int $newsroom, int $event ): string {
		return self::PREFIX . $newsroom . '_' . $event;
	}
}

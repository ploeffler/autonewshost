<?php
/**
 * Keeps what the selection of an episode has left out, and why.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Coverage;

use Autonewshost\Approval\Store;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Reason;
use Autonewshost\Selection\Selection;

defined( 'ABSPATH' ) || exit;

/**
 * One option per episode that is not loaded automatically. uninstall.php removes it with the
 * other options of the episodes.
 */
final class Archive {

	public const PREFIX = Store::PREFIX . 'selection_';

	/**
	 * Days a record is kept.
	 */
	public const DAYS = 90;

	/**
	 * Most omissions kept per episode.
	 */
	public const MAX = 500;

	private const MAX_DETAIL = 100;

	/**
	 * Old records removed with each new one.
	 */
	private const BATCH = 20;

	/**
	 * Stores the result of a selection instead of an earlier one.
	 *
	 * @param int       $episode_id Episode.
	 * @param Selection $selection  Result.
	 */
	public static function save( int $episode_id, Selection $selection ): void {
		update_option( self::PREFIX . $episode_id, self::record( $selection ), false );
		self::prune();
	}

	/**
	 * A selection in the form it is stored.
	 *
	 * @param Selection $selection Result.
	 * @return array{at:int,chosen:int[],skipped:array<int,array{0:int,1:string,2:string}>,cut:int}
	 */
	public static function record( Selection $selection ): array {
		// Stories that only lacked room come last, so the end of a long list tells more.
		$skipped = array_slice( $selection->skipped, -self::MAX );
		return array(
			'at'      => time(),
			'chosen'  => array_map( static fn( Item $item ): int => $item->event->id, array_values( $selection->items ) ),
			'skipped' => array_map(
				static fn( Reason $reason ): array => array( $reason->event_id, $reason->code, mb_substr( $reason->detail, 0, self::MAX_DETAIL ) ),
				$skipped
			),
			'cut'     => count( $selection->skipped ) - count( $skipped ),
		);
	}

	/**
	 * The record of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array{at:int,chosen:int[],skipped:array<int,array{0:int,1:string,2:string}>,cut:int}|null
	 */
	public static function get( int $episode_id ): ?array {
		$data = get_option( self::PREFIX . $episode_id );
		return is_array( $data ) && isset( $data['at'], $data['chosen'], $data['skipped'], $data['cut'] ) ? $data : null;
	}

	/**
	 * Removes the record of an episode.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function delete( int $episode_id ): void {
		delete_option( self::PREFIX . $episode_id );
	}

	/**
	 * Removes the oldest records once their time is over.
	 */
	private static function prune(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- names of own options.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT %d", $wpdb->esc_like( self::PREFIX ) . '%', self::BATCH ) );
		foreach ( $names as $name ) {
			$data = get_option( $name );
			if ( ! is_array( $data ) || (int) ( $data['at'] ?? 0 ) < time() - self::DAYS * DAY_IN_SECONDS ) {
				delete_option( $name );
			}
		}
	}
}

<?php
/**
 * Render state of an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Store;

defined( 'ABSPATH' ) || exit;

/**
 * One option per episode, removed on uninstall with the other episode options.
 *
 * Keys: key (approval it belongs to), status, job_id, tries (renderer => failed attempts),
 * renderer, submitted_at, waiting_since, token_hash, token_expires, media, error, progress; for
 * breaking news also passed (renderer => why another one took over) and text_at (see Fallback).
 */
final class State {

	public const QUEUED    = 'queued';
	public const RUNNING   = 'running';
	public const DONE      = 'done';
	public const FAILED    = 'failed';
	public const CANCELLED = 'cancelled';

	private const PREFIX = Store::PREFIX . 'render_';

	/**
	 * Identifies one approval of one script; a new approval needs new media.
	 *
	 * @param string $script_hash Approved script.
	 * @param int    $approved_at Time of the approval.
	 */
	public static function key( string $script_hash, int $approved_at ): string {
		return $approved_at . ':' . substr( $script_hash, 0, 32 );
	}

	/**
	 * State as stored now, also if another request changed it.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed> Empty if none.
	 */
	public static function read( int $episode_id ): array {
		wp_cache_delete( self::PREFIX . $episode_id, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$data = get_option( self::PREFIX . $episode_id, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Changes some keys.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $change     New values.
	 */
	public static function update( int $episode_id, array $change ): void {
		update_option( self::PREFIX . $episode_id, $change + self::read( $episode_id ), false );
	}

	/**
	 * Starts over for a new approval.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $data       State.
	 */
	public static function reset( int $episode_id, array $data ): void {
		update_option( self::PREFIX . $episode_id, $data, false );
	}
}

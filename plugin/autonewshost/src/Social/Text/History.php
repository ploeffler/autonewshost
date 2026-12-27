<?php
/**
 * Locks against repeating a post.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers per network which episodes and which state of which events were posted.
 */
final class History {

	public const OPTION = 'anh_social_history';

	/**
	 * How long an episode is never posted again and an unchanged event is not named again.
	 */
	public const WINDOW = 604800;

	private const MAX = 500;

	/**
	 * Whether the episode has been posted on the network.
	 *
	 * @param string $network    Network id.
	 * @param int    $episode_id Episode.
	 */
	public static function has_episode( string $network, int $episode_id ): bool {
		foreach ( self::entries() as $entry ) {
			if ( $entry['network'] === $network && $entry['episode'] === $episode_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The events that may be named: never posted on the network, or changed since.
	 *
	 * @param string         $network Network id.
	 * @param array<int,int> $events  Event id => version.
	 * @return array<int,int>
	 */
	public static function fresh( string $network, array $events ): array {
		foreach ( self::entries() as $entry ) {
			if ( $entry['network'] !== $network ) {
				continue;
			}
			foreach ( $entry['events'] as $id => $version ) {
				if ( isset( $events[ $id ] ) && $events[ $id ] <= $version ) {
					unset( $events[ $id ] );
				}
			}
		}
		return $events;
	}

	/**
	 * Stores a published draft. Call it also when the outcome is unknown: a missing post is
	 * better than a doubled one.
	 *
	 * @param Draft    $draft Published draft.
	 * @param int|null $now   Unix time.
	 */
	public static function record( Draft $draft, ?int $now = null ): void {
		$now       = $now ?? time();
		$entries   = self::entries( $now );
		$entries[] = array(
			'network' => $draft->network,
			'episode' => $draft->episode_id,
			'events'  => $draft->events,
			'at'      => $now,
		);
		update_option( self::OPTION, array_slice( $entries, -self::MAX ), false );
	}

	/**
	 * Entries inside the window.
	 *
	 * @param int|null $now Unix time.
	 * @return array<int,array{network:string,episode:int,events:array<int,int>,at:int}>
	 */
	private static function entries( ?int $now = null ): array {
		$from = ( $now ?? time() ) - self::WINDOW;
		return array_values(
			array_filter( (array) get_option( self::OPTION, array() ), static fn( $e ): bool => is_array( $e ) && ( $e['at'] ?? 0 ) > $from )
		);
	}
}

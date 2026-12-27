<?php
/**
 * Locks against repeating a post.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

use Autonewshost\Social\Core\Ledger;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers per network which state of which events was posted and when. That an episode
 * goes out only once is the channel module's job.
 */
final class History {

	public const OPTION = 'anh_social_history';

	/**
	 * How long an unchanged event is not named again.
	 */
	public const WINDOW = 604800;

	private const MAX = 500;

	/**
	 * The events that may be named: in no other post of the network, or changed since. A post
	 * that was rejected, dropped or taken back told nothing.
	 *
	 * @param string         $network    Network id.
	 * @param array<int,int> $events     Event id => version.
	 * @param int            $episode_id Episode whose own post does not count.
	 * @return array<int,int>
	 */
	public static function fresh( string $network, array $events, int $episode_id = 0 ): array {
		foreach ( self::others( $network, $episode_id ) as $entry ) {
			foreach ( $entry['events'] as $id => $version ) {
				if ( isset( $events[ $id ] ) && $events[ $id ] <= $version ) {
					unset( $events[ $id ] );
				}
			}
		}
		return $events;
	}

	/**
	 * Planned times of the other posts of a network.
	 *
	 * @param string $network    Network id.
	 * @param int    $episode_id Episode whose own post does not count.
	 * @return int[]
	 */
	public static function times( string $network, int $episode_id = 0 ): array {
		return array_column( self::others( $network, $episode_id ), 'at' );
	}

	/**
	 * Stores a submitted draft; it replaces an earlier one of the same episode.
	 *
	 * @param Draft    $draft Submitted draft.
	 * @param int      $at    Planned time.
	 * @param int|null $now   Unix time.
	 */
	public static function record( Draft $draft, int $at, ?int $now = null ): void {
		$entries   = array_filter(
			self::entries( $now ),
			static fn( array $e ): bool => $e['network'] !== $draft->network || $e['episode'] !== $draft->episode_id
		);
		$entries[] = array(
			'network' => $draft->network,
			'episode' => $draft->episode_id,
			'events'  => $draft->events,
			'at'      => $at,
		);
		update_option( self::OPTION, array_slice( $entries, -self::MAX ), false );
	}

	/**
	 * Entries of a network that still count, without those of one episode.
	 *
	 * @param string $network    Network id.
	 * @param int    $episode_id Episode.
	 * @return array<int,array{network:string,episode:int,events:array<int,int>,at:int}>
	 */
	private static function others( string $network, int $episode_id ): array {
		$dropped = array( Ledger::REJECTED, Ledger::CANCELLED, Ledger::WITHDRAWN );
		return array_values(
			array_filter(
				self::entries(),
				static fn( array $e ): bool => $e['network'] === $network && $e['episode'] !== $episode_id
					&& ! in_array( Ledger::get( Ledger::name( $e['episode'], $network ) )['state'] ?? '', $dropped, true )
			)
		);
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

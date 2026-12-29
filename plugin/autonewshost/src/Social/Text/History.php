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
 * Remembers per network and account which state of which events was posted and when: readers of
 * one account do not know what another one has told. That an episode goes out only once is the
 * channel module's job.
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
	 * @param string|null    $account    Connection id, null for all accounts.
	 * @return array<int,int>
	 */
	public static function fresh( string $network, array $events, int $episode_id = 0, ?string $account = null ): array {
		foreach ( self::others( $network, $episode_id, $account ) as $entry ) {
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
	 * @param string      $network    Network id.
	 * @param int         $episode_id Episode whose own post does not count.
	 * @param string|null $account    Connection id, null for all accounts.
	 * @return int[]
	 */
	public static function times( string $network, int $episode_id = 0, ?string $account = null ): array {
		return array_column( self::others( $network, $episode_id, $account ), 'at' );
	}

	/**
	 * Stores a submitted draft; it replaces an earlier one of the same episode.
	 *
	 * @param Draft    $draft   Submitted draft.
	 * @param int      $at      Planned time.
	 * @param int|null $now     Unix time.
	 * @param string   $account Connection id, empty if there is none.
	 */
	public static function record( Draft $draft, int $at, ?int $now = null, string $account = '' ): void {
		$entries   = array_filter(
			self::entries( $now ),
			static fn( array $e ): bool => $e['network'] !== $draft->network || $e['episode'] !== $draft->episode_id
		);
		$entries[] = array(
			'network' => $draft->network,
			'account' => $account,
			'episode' => $draft->episode_id,
			'events'  => $draft->events,
			'at'      => $at,
		);
		update_option( self::OPTION, array_slice( $entries, -self::MAX ), false );
	}

	/**
	 * Entries of a network that still count, without those of one episode. Until version 1.1 there
	 * was one account and it was not stored.
	 *
	 * @param string      $network    Network id.
	 * @param int         $episode_id Episode.
	 * @param string|null $account    Connection id, null for all accounts.
	 * @return array<int,array{network:string,account?:string,episode:int,events:array<int,int>,at:int}>
	 */
	private static function others( string $network, int $episode_id, ?string $account ): array {
		$dropped = array( Ledger::REJECTED, Ledger::CANCELLED, Ledger::WITHDRAWN );
		return array_values(
			array_filter(
				self::entries(),
				static function ( array $e ) use ( $network, $episode_id, $account, $dropped ): bool {
					if ( $e['network'] !== $network || $e['episode'] === $episode_id ) {
						return false;
					}
					$record = Ledger::get( Ledger::name( $e['episode'], $network ) );
					// The connection may have changed between planning and sending.
					$used = empty( $record['connection'] ) ? $e['account'] ?? Ledger::first( $network ) : $record['connection'];
					return ( null === $account || $used === $account ) && ! in_array( $record['state'] ?? '', $dropped, true );
				}
			)
		);
	}

	/**
	 * Entries inside the window.
	 *
	 * @param int|null $now Unix time.
	 * @return array<int,array{network:string,account?:string,episode:int,events:array<int,int>,at:int}>
	 */
	private static function entries( ?int $now = null ): array {
		$from = ( $now ?? time() ) - self::WINDOW;
		return array_values(
			array_filter( (array) get_option( self::OPTION, array() ), static fn( $e ): bool => is_array( $e ) && ( $e['at'] ?? 0 ) > $from )
		);
	}
}

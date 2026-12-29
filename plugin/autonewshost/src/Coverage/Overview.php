<?php
/**
 * What was in an episode, what was not, and why.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Coverage;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Script\Script;
use Autonewshost\Selection\Reason;
use Autonewshost\Selection\Selector;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables, no object cache layer.

/**
 * Compares the script of an episode with the record of its selection. A story counts as "in the
 * show" only if the script tells it. Without a record no reason is made up.
 */
final class Overview {

	public const IN   = 'in';
	public const HELD = 'held';
	public const OUT  = 'out';

	/**
	 * Reasons besides those of Selection\Reason and Script::$skipped: the episode is still being
	 * made, no text came about, and nobody has written down why.
	 */
	public const IN_PROGRESS = 'in_progress';
	public const NOT_WRITTEN = 'not_written';
	public const NOT_STORED  = 'not_stored';

	/**
	 * Reasons that may be gone by the next show: the check or the post is still missing.
	 */
	private const WAITING = array( Reason::HELD, Reason::NO_POST, self::IN_PROGRESS );

	/**
	 * State of every story that is known for an episode; stories of the script come first.
	 *
	 * @param string                                                                $status Status of the episode.
	 * @param Script|null                                                           $script Script.
	 * @param array{chosen:int[],skipped:array<int,array{0:int,1:string,2:string}>}|null $record Result of Archive::get().
	 * @param int[]                                                                 $others Stories of the time of the episode, used without a record.
	 * @return array<int,array{state:string,reason:string,detail:string}> By event id.
	 */
	public static function states( string $status, ?Script $script, ?array $record, array $others = array() ): array {
		if ( Status::DISCARDED === $status ) {
			return array();
		}
		// Such an episode may still have the script of an attempt that did not count.
		if ( in_array( $status, array( Status::PLANNED, Status::SKIPPED ), true ) ) {
			$script = null;
		}
		$found = array();
		$add   = static function ( int $id, string $reason, string $detail = '' ) use ( &$found ): void {
			$state          = in_array( $reason, self::WAITING, true ) ? self::HELD : self::OUT;
			$found[ $id ] ??= array(
				'state'  => '' === $reason ? self::IN : $state,
				'reason' => $reason,
				'detail' => $detail,
			);
		};
		foreach ( $script->segments ?? array() as $segment ) {
			if ( $segment->event_id && '' !== trim( $segment->text ) ) {
				$add( $segment->event_id, '' );
			}
		}
		foreach ( $script->skipped ?? array() as $entry ) {
			$add( (int) ( $entry['event_id'] ?? 0 ), (string) ( $entry['reason'] ?? '' ) ?: self::NOT_STORED );
		}
		foreach ( $record['skipped'] ?? array() as list( $id, $code, $detail ) ) {
			$add( (int) $id, (string) $code ?: self::NOT_STORED, (string) $detail );
		}
		foreach ( $record['chosen'] ?? array() as $id ) {
			$add( (int) $id, Status::PLANNED === $status ? self::IN_PROGRESS : self::NOT_WRITTEN );
		}
		foreach ( $record ? array() : $others as $id ) {
			$add( (int) $id, self::NOT_STORED );
		}
		unset( $found[0] );
		return $found;
	}

	/**
	 * Stories of an episode that an actor may see, those several media report on first; in each
	 * part the ones in the show, then the held ones, then the rest.
	 *
	 * @param Actor               $actor     Who looks; decides which sections are visible.
	 * @param int[]|null          $newsrooms Newsrooms whose stories the actor sees, null for all.
	 * @param Episode             $episode   Episode.
	 * @param array<string,mixed> $show      Its show.
	 * @param string              $search    Only stories with these words.
	 * @return array{rows:array<int,array{event:object,state:string,reason:string,detail:string}>,recorded:bool,cut:int,gone:int}
	 *         `gone`: stories the newsdesk has removed since.
	 */
	public static function of( Actor $actor, ?array $newsrooms, Episode $episode, array $show, string $search = '' ): array {
		$record = Archive::get( $episode->id );
		$done   = ! in_array( $episode->status, array( Status::PLANNED, Status::DISCARDED ), true );
		$states = self::states( $episode->status, $episode->script, $record, $record || ! $done ? array() : self::around( $episode, $show ) );
		$ids    = array_keys( $states );
		$order  = array_flip( $ids );
		$rank   = array_flip( array( self::IN, self::HELD, self::OUT ) );
		$rows   = array();
		foreach ( self::visible( $actor, self::events( $ids, $newsrooms, $search ) ) as $event ) {
			$rows[] = array( 'event' => $event ) + $states[ (int) $event->id ];
		}
		usort(
			$rows,
			static function ( array $a, array $b ) use ( $order, $rank ): int {
				$key = static fn( array $row ): array => array(
					(int) $row['event']->publisher_count > 1 ? 0 : 1,
					$rank[ $row['state'] ],
					self::IN === $row['state'] ? $order[ (int) $row['event']->id ] : 0,
					- (int) $row['event']->publisher_count,
					- (int) $row['event']->last_at,
					- (int) $row['event']->id,
				);
				return $key( $a ) <=> $key( $b );
			}
		);
		return array(
			'rows'     => $rows,
			'recorded' => null !== $record,
			'cut'      => $record['cut'] ?? 0,
			'gone'     => count( $ids ) - self::existing( $ids ),
		);
	}

	/**
	 * Stories the sources of the show reported on in the time an episode looks back.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Its show.
	 * @return int[] Event ids, newest report first.
	 */
	private static function around( Episode $episode, array $show ): array {
		global $wpdb;
		$until = $episode->planned_at ?? (int) ( Episodes::get( $episode->id )['created_at'] ?? 0 );
		$since = $until - ( Selector::LOOKBACK[ $show['format'] ?? '' ] ?? Selector::DEFAULT_LOOKBACK );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT a.event_id FROM %i a INNER JOIN %i f ON f.source_id = a.source_id
				WHERE a.event_id > 0 AND a.published_at BETWEEN %d AND %d AND ( %d = 0 OR f.newsroom_id = %d )
				GROUP BY a.event_id ORDER BY MAX(a.published_at) DESC, a.event_id DESC LIMIT %d',
				Schema::table( 'articles' ),
				Schema::table( 'feeds' ),
				$since,
				$until,
				(int) ( $show['newsroom_id'] ?? 0 ),
				(int) ( $show['newsroom_id'] ?? 0 ),
				Archive::MAX
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Some events.
	 *
	 * @param int[]      $ids       Event ids.
	 * @param int[]|null $newsrooms Newsrooms whose sources report on them, null for all.
	 * @param string     $search    Words in headline or summary.
	 * @return object[] Event rows.
	 */
	private static function events( array $ids, ?array $newsrooms, string $search ): array {
		global $wpdb;
		if ( ! $ids || array() === $newsrooms ) {
			return array();
		}
		$marks = static fn( array $values ): string => implode( ',', array_fill( 0, count( $values ), '%d' ) );
		$where = 'e.id IN (' . $marks( $ids ) . ')';
		$args  = array_merge( array( Schema::table( 'events' ) ), $ids );
		if ( null !== $newsrooms ) {
			$where .= ' AND e.id IN (SELECT a.event_id FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE f.newsroom_id IN (' . $marks( $newsrooms ) . '))';
			$args   = array_merge( $args, array( Schema::table( 'articles' ), Schema::table( 'feeds' ) ), array_values( $newsrooms ) );
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND (e.title LIKE %s OR e.headline LIKE %s OR e.summary LIKE %s)';
			array_push( $args, $like, $like, $like );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- $where holds only fixed text and placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.* FROM %i e WHERE {$where}", $args ) );
	}

	/**
	 * How many of some events the newsdesk still has.
	 *
	 * @param int[] $ids Event ids.
	 */
	private static function existing( array $ids ): int {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id IN ({$marks})", array_merge( array( Schema::table( 'events' ) ), $ids ) ) );
	}

	/**
	 * Without the events of sections that are closed to an actor.
	 *
	 * @param Actor    $actor  Who looks.
	 * @param object[] $events Event rows.
	 * @return object[]
	 */
	private static function visible( Actor $actor, array $events ): array {
		if ( ! array_filter( array_column( Rights::config(), 'view' ) ) ) {
			return $events;
		}
		$details = Store::check_details( array_map( static fn( object $event ): int => (int) $event->check_id, $events ) );
		return array_filter( $events, static fn( object $event ): bool => Desk::section_allows( $actor, 'view', Rights::event_path( $details[ (int) $event->check_id ] ?? array() ) ) );
	}
}

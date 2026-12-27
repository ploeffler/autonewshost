<?php
/**
 * Numbers per episode and show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Stats;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Publish\Telegram\Ledger as Telegram;
use Autonewshost\Social\Core\Ledger as Social;

defined( 'ABSPATH' ) || exit;

// Own tables and records: direct, uncached queries are intended; table names come from
// Schema::table(). Lists of ids are cast to integers before they enter a query.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

/**
 * Read-only. Stores nothing and reads no data about people: neither who approved an episode
 * nor who watched it.
 */
final class Report {

	/**
	 * Most episodes of one report, the newest ones.
	 */
	public const LIMIT = 5000;

	/**
	 * One row per episode that was due between `$since` and `$now`, newest first. Costs,
	 * failures and posts cover the whole life of the episode, as far as they are still
	 * stored (see the cleanup settings).
	 *
	 * @param int        $since    Unix time.
	 * @param int[]|null $show_ids Only these shows; null means all.
	 * @param int|null   $now      Unix time.
	 * @return array<int,array{id:int,show_id:int,time:int,status:string,published:bool,views:?int,costs:array<string,int>,unpriced:int,failed_jobs:int,failed_posts:int,posts:int}>
	 */
	public static function episodes( int $since, ?array $show_ids = null, ?int $now = null ): array {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		$where = $wpdb->prepare( 'COALESCE(planned_at, created_at) BETWEEN %d AND %d', $since, $now ?? time() );
		if ( null !== $show_ids ) {
			$where .= $show_ids ? ' AND show_id IN (' . implode( ',', array_map( 'intval', $show_ids ) ) . ')' : ' AND 1=0';
		}
		$found = (array) $wpdb->get_results(
			"SELECT id, show_id, post_id, status, COALESCE(planned_at, created_at) AS due
			FROM {$table} WHERE {$where} ORDER BY due DESC, id DESC LIMIT " . self::LIMIT,
			ARRAY_A
		);
		if ( ! $found ) {
			return array();
		}
		_prime_post_caches( array_filter( array_map( 'intval', array_column( $found, 'post_id' ) ) ), false, false );

		$rows = array();
		foreach ( $found as $episode ) {
			$id          = (int) $episode['id'];
			$post_id     = (int) $episode['post_id'];
			$published   = $post_id && 'publish' === get_post_status( $post_id );
			$rows[ $id ] = array(
				'id'           => $id,
				'show_id'      => (int) $episode['show_id'],
				'time'         => (int) $episode['due'],
				'status'       => (string) $episode['status'],
				'published'    => $published,
				'views'        => $published ? self::views( $post_id, $id ) : null,
				'costs'        => array(),
				'unpriced'     => 0,
				'failed_jobs'  => 0,
				'failed_posts' => 0,
				'posts'        => 0,
			);
		}

		$ids   = implode( ',', array_keys( $rows ) );
		$usage = Schema::table( 'usage' );
		foreach ( (array) $wpdb->get_results( "SELECT episode_id, currency, COUNT(*) AS calls, SUM(cost_micro) AS cost FROM {$usage} WHERE episode_id IN ({$ids}) GROUP BY episode_id, currency" ) as $sum ) {
			if ( '' === $sum->currency ) {
				$rows[ (int) $sum->episode_id ]['unpriced'] = (int) $sum->calls;
			} else {
				$rows[ (int) $sum->episode_id ]['costs'][ $sum->currency ] = (int) $sum->cost;
			}
		}

		$jobs = Schema::table( 'jobs' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT episode_id, COUNT(*) AS failed FROM {$jobs} WHERE status = %s AND episode_id IN ({$ids}) GROUP BY episode_id", Jobs::FAILED ) ) as $sum ) {
			$rows[ (int) $sum->episode_id ]['failed_jobs'] = (int) $sum->failed;
		}

		return array_values( self::posts( $rows ) );
	}

	/**
	 * Totals per show of the rows of episodes().
	 *
	 * @param array<int,array<string,mixed>> $rows Result of episodes().
	 * @return array<int,array<string,mixed>> Show id => episodes, skipped, published, views,
	 *                                        costs, average, failed_jobs, failed_posts, posts.
	 */
	public static function by_show( array $rows ): array {
		$shows = array();
		foreach ( $rows as $row ) {
			$sum = $shows[ $row['show_id'] ] ?? array(
				'episodes'     => 0,
				'skipped'      => 0,
				'published'    => 0,
				'views'        => null,
				'costs'        => array(),
				'average'      => array(),
				'unpriced'     => 0,
				'failed_jobs'  => 0,
				'failed_posts' => 0,
				'posts'        => 0,
			);
			++$sum['episodes'];
			$sum['skipped']   += Status::SKIPPED === $row['status'] ? 1 : 0;
			$sum['published'] += $row['published'] ? 1 : 0;
			if ( null !== $row['views'] ) {
				$sum['views'] = (int) $sum['views'] + $row['views'];
			}
			foreach ( $row['costs'] as $currency => $cost ) {
				$sum['costs'][ $currency ] = ( $sum['costs'][ $currency ] ?? 0 ) + $cost;
			}
			foreach ( array( 'unpriced', 'failed_jobs', 'failed_posts', 'posts' ) as $key ) {
				$sum[ $key ] += $row[ $key ];
			}
			$shows[ $row['show_id'] ] = $sum;
		}
		foreach ( $shows as &$sum ) {
			// Skipped episodes had nothing to produce and would only lower the average.
			$produced = $sum['episodes'] - $sum['skipped'];
			foreach ( $sum['costs'] as $currency => $cost ) {
				$sum['average'][ $currency ] = (int) round( $cost / max( 1, $produced ) );
			}
		}
		unset( $sum );
		return $shows;
	}

	/**
	 * Views of a published episode. The plugin counts none itself.
	 *
	 * @param int $post_id    Post.
	 * @param int $episode_id Episode.
	 * @return int|null Null if nobody can tell.
	 */
	private static function views( int $post_id, int $episode_id ): ?int {
		/**
		 * Lets a statistics tool of the site report the views of an episode, as a sum without
		 * data about people. Nothing is stored by this plugin.
		 *
		 * @param int|null $views      Null if unknown.
		 * @param int      $post_id    Post of the episode.
		 * @param int      $episode_id Episode.
		 */
		$views = apply_filters( 'anh_stats_views', null, $post_id, $episode_id );
		return is_numeric( $views ) ? max( 0, (int) $views ) : null;
	}

	/**
	 * Adds what was sent to Telegram and the social channels, and what failed there.
	 *
	 * @param array<int,array<string,mixed>> $rows Episode id => row.
	 * @return array<int,array<string,mixed>>
	 */
	private static function posts( array $rows ): array {
		global $wpdb;
		$kinds = array(
			'anh_ep_tg_' => array(
				'posts'        => array( Telegram::SENT, Telegram::EXPIRED, Telegram::KEPT ),
				'failed_posts' => array( Telegram::FAILED, Telegram::UNKNOWN ),
			),
			'anh_ep_so_' => array(
				'posts'        => array( Social::PUBLISHED, Social::KEPT ),
				'failed_posts' => array( Social::FAILED, Social::UNKNOWN ),
			),
		);
		foreach ( $kinds as $prefix => $kind ) {
			$after = 0;
			do {
				$count = 0;
				$found = (array) $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d ORDER BY option_id LIMIT 500",
						$wpdb->esc_like( $prefix ) . '%',
						$after
					)
				);
				foreach ( $found as $option ) {
					$after = (int) $option->option_id;
					++$count;
					// The episode id follows the prefix; social records add "_<channel>".
					$id     = (int) substr( $option->option_name, strlen( $prefix ) );
					$record = json_decode( (string) $option->option_value, true );
					if ( ! isset( $rows[ $id ] ) || ! is_array( $record ) ) {
						continue;
					}
					foreach ( $kind as $column => $states ) {
						if ( in_array( $record['state'] ?? '', $states, true ) ) {
							++$rows[ $id ][ $column ];
						}
					}
				}
			} while ( 500 === $count );
		}
		return $rows;
	}
}

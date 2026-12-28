<?php
/**
 * Stage "breaking": after grouping, finds at most one new breaking event,
 * publishes it at once with the note "Prüfung läuft" and moves it to the
 * front of the check queue. Ends the mark "Eilmeldung" after the display window.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Breaking;

use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsdesk\Run\RunLog;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the breaking-news detection.
 */
final class BreakingStage {

	public const OPTION = 'anh_nd_breaking';

	/**
	 * Hooks the stage.
	 */
	public static function register(): void {
		add_action( 'anh_nd_stage_breaking', array( self::class, 'run' ) );
	}

	/**
	 * Current settings, with the sources marked as breaking feeds.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$raw                     = (array) get_option( self::OPTION, array() );
		$raw['breaking_sources'] = get_posts(
			array(
				'post_type'      => SourcePostType::NAME,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => 'anh_nd_breaking_feed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few sources.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- few sources.
			)
		);
		return Detector::settings( $raw );
	}

	/**
	 * Detects, publishes and expires breaking news.
	 *
	 * @return array<string,mixed> Summary.
	 */
	public static function run(): array {
		$now      = time();
		$settings = self::settings();
		$summary  = array(
			'at'      => $now,
			'event'   => 0,
			'reason'  => '',
			'expired' => Publisher::expire_breaking( $now ),
			'retried' => Publisher::retry_provisional( $now ),
		);
		if ( $settings['enabled'] ) {
			$chosen = self::detect( $settings, $now );
			if ( $chosen ) {
				$articles = Store::event_articles( $chosen['id'] );
				$target   = \Autonewshost\Newsdesk\Lang\Target::code();
				$calls    = 0;
				$headline = Headline::localized(
					$articles,
					$target,
					(string) $chosen['headline'],
					Headline::translator( $target, 1, $calls )
				);
				if ( '' === $headline['title'] ) {
					// No headline in the target language and no translation: the post waits for the check.
					$summary['held'] = 'translation';
				}
				$summary['event']  = $chosen['id'];
				$summary['reason'] = $chosen['reason'];
				self::mark( $chosen['id'], $chosen['reason'], $now, $headline['title'] );
			}
		}
		update_option( 'anh_nd_last_breaking_summary', $summary, false );
		RunLog::record( 'breaking', $summary );
		return $summary;
	}

	/**
	 * Makes an event breaking news: stores it, publishes its post and tells the shows.
	 *
	 * @param int         $event_id Event id.
	 * @param string      $reason   marked, severe, office, regional or manual.
	 * @param int         $now      Current time.
	 * @param string|null $headline New headline; empty if there is none in the target language, then
	 *                              nothing is published yet; null keeps the stored one.
	 */
	public static function mark( int $event_id, string $reason, int $now, ?string $headline = null ): void {
		$row = array(
			'breaking_at'     => $now,
			'breaking_reason' => $reason,
		);
		if ( null !== $headline && '' !== $headline ) {
			$row['headline'] = mb_substr( $headline, 0, 1000 );
		}
		Store::save_event( $event_id, $row );
		if ( '' !== $headline ) {
			Publisher::publish_event( $event_id );
			$event = Store::event( $event_id );
			if ( $event && (int) $event->post_id ) {
				Publisher::mark_breaking( (int) $event->post_id, Publisher::breaking_until( $event ) );
			}
		}
		/**
		 * Fires when an event became breaking news.
		 *
		 * @param int    $event_id Event id.
		 * @param string $reason   marked, severe, office, regional or manual.
		 */
		do_action( 'anh_nd_breaking', $event_id, $reason );
	}

	/**
	 * Picks the next breaking event, if any.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @param int                 $now      Current time.
	 * @return array<string,mixed>|null
	 */
	public static function detect( array $settings, int $now ): ?array {
		$candidates = array();
		foreach ( Store::breaking_candidates( $now - $settings['freshness_minutes'] * MINUTE_IN_SECONDS - HOUR_IN_SECONDS ) as $event ) {
			$articles           = Store::event_articles( (int) $event->id );
			[ $reason, $count ] = Detector::assess( $articles, $settings, $now );
			if ( '' === $reason ) {
				continue;
			}
			$candidates[] = array(
				'id'       => (int) $event->id,
				'headline' => (string) $event->headline,
				'reason'   => $reason,
				'count'    => $count,
				'newest'   => max( array_map( array( Detector::class, 'time' ), $articles ) ),
			);
		}
		if ( ! $candidates ) {
			return null;
		}
		$recent   = array();
		$today    = 0;
		$midnight = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( 0, 0 )->getTimestamp();
		foreach ( Store::breaking_since( min( $midnight, $now - DAY_IN_SECONDS ) ) as $row ) {
			if ( (int) $row->breaking_at > $now - DAY_IN_SECONDS ) {
				$recent[] = array(
					'headline' => (string) $row->headline,
					'at'       => (int) $row->breaking_at,
				);
			}
			$today += (int) $row->breaking_at >= $midnight ? 1 : 0;
		}
		return Detector::select( $candidates, $recent, $today, $settings, $now );
	}
}

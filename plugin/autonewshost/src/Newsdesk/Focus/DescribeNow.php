<?php
/**
 * The button "Generate descriptions now": writes the automatic description of
 * every focus topic that takes part, without waiting for new posts and the
 * nightly job. One AI call per focus topic, in the background and in small
 * steps. The switches, text written by hand, the limit of one generation per
 * day and the AI limit apply as in the nightly job.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Provider;
use Autonewshost\Newsdesk\AI\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Start, background steps and controls of the run.
 */
final class DescribeNow {

	public const HOOK          = 'anh_nd_focus_describe_step';
	public const STATE         = 'anh_nd_focus_describe_run';
	public const TIME_BUDGET_S = 40;
	public const STALE_S       = 900;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'step' ) );
	}

	/**
	 * Focus topics a click would generate now. Only term data, no query per topic:
	 * the settings page asks for this on every load.
	 *
	 * @param int $now      Now.
	 * @param int $newsroom Only focus topics with posts of this newsroom, 0 for all.
	 * @return int[] Term ids.
	 */
	public static function eligible( int $now, int $newsroom = 0 ): array {
		$own   = $newsroom ? NewsroomPosts::topics( $newsroom ) : null;
		$terms = get_terms(
			array(
				'taxonomy'   => Focus::TAXONOMY,
				'hide_empty' => true,
			)
		);
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$id = (int) $term->term_id;
			if ( ( null === $own || in_array( $id, $own, true ) ) && self::wanted( $id, $now ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Whether the switches, the manual mark and the day limit allow a generation.
	 *
	 * @param int $term_id Term.
	 * @param int $now     Now.
	 */
	private static function wanted( int $term_id, int $now ): bool {
		return Description::enabled_for( $term_id )
			&& ! Description::manual( $term_id )
			&& Description::due( (int) get_term_meta( $term_id, Description::META_AT, true ), $now );
	}

	/**
	 * State of the last run.
	 *
	 * @return array<string,mixed>
	 */
	public static function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Whether a run is under way. A run without a sign of life counts as ended.
	 *
	 * @param array<string,mixed> $state From state().
	 * @param int                 $now   Now.
	 */
	public static function running( array $state, int $now ): bool {
		return 'running' === ( $state['status'] ?? '' ) && $now - (int) ( $state['at'] ?? 0 ) < self::STALE_S;
	}

	/**
	 * Starts a run in the background.
	 *
	 * @param int $now      Now.
	 * @param int $newsroom Only focus topics with posts of this newsroom, 0 for all.
	 * @return bool False when switched off, already running or nothing to do.
	 */
	public static function start( int $now, int $newsroom = 0 ): bool {
		if ( ! Description::enabled() || self::running( self::state(), $now ) ) {
			return false;
		}
		$queue = self::eligible( $now, $newsroom );
		if ( ! $queue ) {
			return false;
		}
		update_option(
			self::STATE,
			array(
				'status'   => 'running',
				'newsroom' => $newsroom,
				'queue'    => $queue,
				'total'    => count( $queue ),
				'written'  => 0,
				'error'    => '',
				'at'       => $now,
			),
			false
		);
		self::schedule( 0 );
		return true;
	}

	/**
	 * Plans the next step.
	 *
	 * @param int $delay Seconds from now.
	 */
	private static function schedule( int $delay ): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + $delay, self::HOOK );
	}

	/**
	 * One background step: as many focus topics as fit into the time budget.
	 *
	 * @param Provider|null $provider Model (tests); null uses the active connection.
	 * @param callable|null $clock    Returns seconds (tests).
	 * @return int Descriptions written in this step.
	 */
	public static function step( ?Provider $provider = null, ?callable $clock = null ): int {
		$clock = $clock ?? 'time';
		$state = self::state();
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return 0;
		}
		if ( ! Description::enabled() ) {
			$state['status'] = 'stopped';
			update_option( self::STATE, $state, false );
			return 0;
		}
		// Picks the run up again should this request die on the way.
		self::schedule( self::STALE_S );
		$start = (int) $clock();
		$done  = 0;
		while ( ! empty( $state['queue'] ) && (int) $clock() - $start < self::TIME_BUDGET_S ) {
			$id          = (int) array_shift( $state['queue'] );
			$state['at'] = (int) $clock();
			update_option( self::STATE, $state, false );
			$term  = get_term( $id, Focus::TAXONOMY );
			$items = $term instanceof \WP_Term && self::wanted( $id, $state['at'] ) ? Description::items( $id ) : array();
			if ( ! $items ) {
				continue;
			}
			try {
				$provider = $provider ?? Base::tiered( Registry::make(), 'routine' );
				$text     = Description::generate( (string) $term->name, $items, $provider );
			} catch ( \Throwable $e ) {
				// AI limit or a broken connection: the next call would fail as well.
				$state['status'] = 'stopped';
				$state['error']  = $e->getMessage();
				break;
			}
			if ( '' !== $text && Description::write( $id, $text, $state['at'] ) ) {
				$state['written'] = (int) ( $state['written'] ?? 0 ) + 1;
				++$done;
			}
		}
		if ( 'running' === $state['status'] && empty( $state['queue'] ) ) {
			$state['status'] = 'done';
		}
		$state['at'] = (int) $clock();
		update_option( self::STATE, $state, false );
		if ( 'running' === $state['status'] ) {
			self::schedule( 0 );
		} else {
			wp_clear_scheduled_hook( self::HOOK );
		}
		return $done;
	}
}

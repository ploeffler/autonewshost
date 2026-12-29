<?php
/**
 * Plans the social posts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger;
use Autonewshost\Social\Core\Post;
use Autonewshost\Social\Core\Publisher;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the texts and hands them to the channel module with their planned time. Release,
 * sending, withdrawal and the log are the module's job (Social\Core\Publisher).
 *
 * Only channels with known limits (Networks) that are enabled for the newsroom get a post. A text once submitted is
 * not written again for the same approval.
 */
final class Planner {

	/**
	 * Older approvals are not caught up, later times are not planned.
	 */
	public const WINDOW = 86400;

	/**
	 * Constructor.
	 *
	 * @param Builder   $builder   Texts.
	 * @param Publisher $publisher Channel module.
	 */
	public function __construct( private readonly Builder $builder, private readonly Publisher $publisher ) {}

	/**
	 * Cron callback.
	 */
	public static function cron(): void {
		$builder   = Builder::create();
		$publisher = Publisher::create();
		if ( $builder && $publisher ) {
			( new self( $builder, $publisher ) )->run();
		}
	}

	/**
	 * Channels with known limits that at least one newsroom uses.
	 *
	 * @return string[]
	 */
	public static function channels(): array {
		return array_values(
			array_filter(
				array_intersect( array_keys( Channels::all() ), array_keys( Networks::all() ) ),
				static fn( string $id ): bool => Config::enabled_anywhere( $id )
			)
		);
	}

	/**
	 * Submits the missing posts of approved episodes.
	 *
	 * @param int|null $now Unix time.
	 * @return string[] Names of the submitted records.
	 */
	public function run( ?int $now = null ): array {
		$now      = $now ?? time();
		$channels = self::channels();
		if ( ! $channels || (int) get_option( Schema::OPTION, 0 ) < 1 ) {
			return array();
		}
		global $wpdb;
		$table = Schema::table( 'episodes' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s AND approved_at >= %d ORDER BY approved_at, id LIMIT 100", Status::APPROVED, $now - self::WINDOW )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = array();
		foreach ( $ids as $id ) {
			foreach ( $channels as $channel ) {
				$name = $this->plan( (int) $id, $channel, $now );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}
		return $names;
	}

	/**
	 * The post of one episode on one channel.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $channel    Channel and network id.
	 * @param int    $now        Unix time.
	 * @return string Name of a newly submitted record, empty if nothing was submitted.
	 */
	private function plan( int $episode_id, string $channel, int $now ): string {
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $row || ! $show || ! in_array( 'social', (array) $show['channels'], true )
			|| ! Config::of( $channel, (int) $show['newsroom_id'] )['enabled'] ) {
			return '';
		}
		$old = Ledger::get( Ledger::name( $episode_id, $channel ) );
		if ( $old && State::key( $row['script_hash'], $row['approved_at'] ) === $old['key'] ) {
			return '';
		}
		// What may be online is not replaced.
		if ( $old && in_array( $old['state'], array( Ledger::SENDING, Ledger::PUBLISHED, Ledger::UNKNOWN, Ledger::KEPT ), true ) ) {
			return '';
		}
		$draft = $this->builder->build( $episode_id, $channel );
		if ( is_wp_error( $draft ) ) {
			return '';
		}
		// An upload needs the media file of the episode.
		$media = $draft->long ? Queue::media( $episode_id ) : null;
		if ( $draft->long && ! $media ) {
			return '';
		}

		/**
		 * Filters delay, gap and quiet hours of a network.
		 *
		 * @param array<string,mixed> $settings See Timing::defaults().
		 * @param string              $network  Network id.
		 * @param array<string,mixed> $show     Show template.
		 */
		$settings = (array) apply_filters( 'anh_social_timing', Timing::defaults(), $channel, $show );
		// Not before the time in the show's schedule.
		$release = max( (int) $row['planned_at'], (int) $row['approved_at'] );
		$account = (string) Config::connection( $channel, (int) $show['newsroom_id'] )?->id;
		$slot    = Timing::slot( max( $release, $now ), $settings, History::times( $channel, $episode_id, $account ), wp_timezone(), $episode->breaking );
		if ( $slot > $release + self::WINDOW ) {
			return '';
		}
		$name = $this->publisher->submit(
			new Post(
				$episode_id,
				$channel,
				$draft->text,
				$draft->link,
				$media ? (int) $media['attachment_id'] : 0,
				$draft->title,
				(string) $draft->disclosure['kind'],
				'',
				$slot
			)
		);
		if ( is_wp_error( $name ) ) {
			return '';
		}
		History::record( $draft, $slot, null, $account );
		return $name;
	}
}

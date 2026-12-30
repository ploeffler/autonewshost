<?php
/**
 * The own videos of an episode, from writing until production.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos as ShowVideos;
use Autonewshost\Video\Library;

defined( 'ABSPATH' ) || exit;

// Own tables; waiting jobs change all the time.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * A video that cannot be used holds the episode up or is left out, as its block says. Neither
 * happens silently: a job names the reason, and a script notes what is not in it.
 */
final class Videos {

	/**
	 * Beginning of the reason a job waits with, see Startbild\Production::WAITS.
	 */
	public const WAITS = 'missing: own video';

	/**
	 * Reason besides those of Library::usable() and Show\Videos: the content of the file is not
	 * the one that was approved.
	 */
	public const DAMAGED = 'anh_video_damaged';

	/**
	 * Meta entry of a video for each episode that has it in its script.
	 */
	private const EPISODE = '_anh_video_episode';

	/**
	 * How long finished episodes are remembered, as one of them may be taken back.
	 */
	private const REMEMBER = 30 * DAY_IN_SECONDS;

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_video_uses', array( self::class, 'uses' ), 10, 2 );
		add_action( 'anh_video_approved', array( self::class, 'wake' ), 10, 0 );
	}

	/**
	 * Why videos of a show keep an episode from being written.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<int,array{id:int,title:string,reason:string,message:string,missing:string}>
	 */
	public static function before( array $show ): array {
		$found = array();
		foreach ( ShowVideos::get( (int) $show['id'] ) as $entry ) {
			$data = ShowVideos::resolve( $entry, (int) $show['newsroom_id'] );
			if ( is_wp_error( $data ) ) {
				$found[] = self::problem( $entry, $data );
			}
		}
		return $found;
	}

	/**
	 * Puts the videos of a show into a new script. Those that cannot be used are left out with
	 * a note; whoever calls has asked before() whether the episode has to wait for one.
	 *
	 * @param Script              $script Script.
	 * @param array<string,mixed> $show   Show.
	 */
	public static function add( Script $script, array $show ): Script {
		$videos = array();
		$notes  = array();
		foreach ( ShowVideos::get( (int) $show['id'] ) as $entry ) {
			$data = ShowVideos::resolve( $entry, (int) $show['newsroom_id'] );
			if ( is_wp_error( $data ) ) {
				$notes[] = OwnVideo::left_out( $entry['title'], (string) $data->get_error_code() );
			} else {
				$videos[] = array(
					'place'   => $entry['place'],
					'segment' => OwnVideo::segment( $data ),
				);
			}
		}
		return $videos || $notes ? OwnVideo::insert( $script, $videos )->with_notes( $notes ) : $script;
	}

	/**
	 * Videos of an episode that cannot be used now.
	 *
	 * @param Episode             $episode  Episode.
	 * @param array<string,mixed> $show     Its show.
	 * @param bool                $thorough Whether the content of the files is compared as well.
	 * @return array<int,array{id:int,title:string,reason:string,message:string,missing:string}> By position of the block.
	 */
	public static function problems( Episode $episode, array $show, bool $thorough = false ): array {
		$found = array();
		foreach ( $episode->script?->videos() ?? array() as $index => $segment ) {
			$error = self::error( $segment->video, (int) ( $show['newsroom_id'] ?? 0 ), $thorough );
			if ( $error ) {
				$found[ $index ] = self::problem( $segment->video, $error );
			}
		}
		return $found;
	}

	/**
	 * Why a video cannot be used, null if it can.
	 *
	 * @param array<string,mixed> $data     Data of its block.
	 * @param int                 $newsroom Newsroom of the show.
	 * @param bool                $thorough Whether the content of the file is compared as well.
	 */
	private static function error( array $data, int $newsroom, bool $thorough ): ?\WP_Error {
		$video = Library::usable( $data['id'], $newsroom, $data['version'] );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		if ( $thorough && ! hash_equals( $video['hash'], (string) hash_file( 'sha256', $video['path'] ) ) ) {
			/* translators: %s: title of a video. */
			return new \WP_Error( self::DAMAGED, sprintf( __( 'The file of the video “%s” is damaged. Upload it again as a new version.', 'autonewshost' ), $video['title'] ) );
		}
		return ShowVideos::excerpt( $data, $video['seconds'] );
	}

	/**
	 * A problem for the workspace.
	 *
	 * @param array<string,mixed> $data  Block or entry of a show.
	 * @param \WP_Error           $error Why it cannot be used.
	 * @return array{id:int,title:string,reason:string,message:string,missing:string}
	 */
	private static function problem( array $data, \WP_Error $error ): array {
		$message = Library::MISSING === $error->get_error_code()
			/* translators: %s: title of a video. */
			? sprintf( __( 'The video “%s” does not exist here. Upload it or choose another one.', 'autonewshost' ), $data['title'] )
			: $error->get_error_message();
		return array(
			'id'      => (int) $data['id'],
			'title'   => (string) $data['title'],
			'reason'  => (string) $error->get_error_code(),
			'message' => $message,
			'missing' => (string) $data['missing'],
		);
	}

	/**
	 * Those the episode has to wait for.
	 *
	 * @param array<int,array<string,mixed>> $problems Result of before() or problems().
	 * @return array<int,array<string,mixed>>
	 */
	public static function waiting( array $problems ): array {
		return array_filter( $problems, static fn( array $problem ): bool => OwnVideo::WAIT === $problem['missing'] );
	}

	/**
	 * The reason a job waits with.
	 *
	 * @param array<int,array<string,mixed>> $problems Problems.
	 */
	public static function reason( array $problems ): string {
		return self::WAITS . ': ' . implode( ' ', array_unique( array_column( $problems, 'message' ) ) );
	}

	/**
	 * The script without the videos that are left out when they cannot be used, and with the
	 * present source of those that were approved anew since.
	 *
	 * @param Script              $script   Script.
	 * @param array<string,mixed> $show     Its show.
	 * @param bool                $thorough Whether the content of the files is compared as well.
	 * @return Script|null Null if it stays as it is.
	 */
	public static function renew( Script $script, array $show, bool $thorough = false ): ?Script {
		$segments = $script->segments;
		$notes    = array();
		foreach ( $script->videos() as $index => $segment ) {
			$data  = $segment->video;
			$error = self::error( $data, (int) ( $show['newsroom_id'] ?? 0 ), $thorough );
			if ( $error && OwnVideo::SKIP === $data['missing'] ) {
				unset( $segments[ $index ] );
				$notes[] = OwnVideo::left_out( $data['title'], (string) $error->get_error_code() );
			} elseif ( ! $error && ShowVideos::seal( $data['id'], $data['version'] ) !== $data['seal'] ) {
				$video              = Library::usable( $data['id'], (int) $show['newsroom_id'], $data['version'] );
				$segments[ $index ] = OwnVideo::segment(
					array(
						'seal'   => ShowVideos::seal( $data['id'], $data['version'] ),
						'source' => $video['source'],
					) + $data,
					$segment->origin
				);
			}
		}
		return $segments === $script->segments ? null : $script->with_segments( array_values( $segments ) )->with_notes( $notes );
	}

	/**
	 * The script with other videos, for a person who changes the episode. The spoken blocks stay
	 * as they are and in their order.
	 *
	 * @param Script              $script Script.
	 * @param array<string,mixed> $show   Its show.
	 * @param mixed               $order  List of positions of blocks (numbers), and new or changed videos: fields of
	 *                                    Show\Videos::check(), `segment` with the position for one that is there already.
	 * @return Script|\WP_Error
	 */
	public static function arrange( Script $script, array $show, mixed $order ) {
		$segments = array();
		$spoken   = array();
		$videos   = $script->videos();
		$used     = array();
		foreach ( is_array( $order ) ? $order : array() as $item ) {
			$at = is_array( $item ) ? $item['segment'] ?? null : $item;
			if ( is_int( $at ) && ( in_array( $at, $used, true ) || ! isset( $script->segments[ $at ] ) || ( is_array( $item ) && ! isset( $videos[ $at ] ) ) ) ) {
				return self::wrong();
			}
			if ( is_int( $at ) ) {
				$used[] = $at;
			}
			if ( is_int( $item ) ) {
				$segments[] = $script->segments[ $item ];
				if ( ! isset( $videos[ $item ] ) ) {
					$spoken[] = $item;
				}
				continue;
			}
			$old   = is_int( $at ) ? $videos[ $at ] : null;
			$entry = ShowVideos::check( ( is_array( $item ) ? $item : array() ) + ( $old ? $old->video : array() ), $show );
			$data  = is_wp_error( $entry ) ? $entry : ShowVideos::resolve( $entry, (int) $show['newsroom_id'] );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$segment    = OwnVideo::segment( $data, Segment::ORIGIN_PERSON );
			$segments[] = $old && $old->video === $segment->video ? $old : $segment;
		}
		if ( array_keys( $script->spoken() ) !== $spoken ) {
			return self::wrong();
		}
		if ( count( $segments ) - count( $spoken ) > ShowVideos::MOST ) {
			/* translators: %d: number of videos. */
			return \Autonewshost\Admin\NewsroomGuard::invalid( array( sprintf( __( 'At most %d own videos are possible.', 'autonewshost' ), ShowVideos::MOST ) ) );
		}
		return $script->with_segments( $segments );
	}

	/**
	 * The order does not belong to the script.
	 */
	private static function wrong(): \WP_Error {
		return \Autonewshost\Admin\NewsroomGuard::invalid( array( __( 'The order of the blocks does not match the script. Reload the page.', 'autonewshost' ) ) );
	}

	/**
	 * Remembers which videos the script of an episode has. Called whenever a script is stored.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $script  Stored script.
	 */
	public static function remember( int $episode, array $script ): void {
		foreach ( (array) ( $script['segments'] ?? array() ) as $segment ) {
			$id = Segment::VIDEO === ( $segment['type'] ?? '' ) ? (int) ( $segment['video']['id'] ?? 0 ) : 0;
			if ( $id && Library::get( $id ) && ! in_array( (string) $episode, array_map( 'strval', get_post_meta( $id, self::EPISODE, false ) ), true ) ) {
				add_post_meta( $id, self::EPISODE, $episode );
			}
		}
	}

	/**
	 * Answers the filter `anh_video_uses`: shows, and episodes that still need their version.
	 *
	 * @param mixed $uses Uses so far.
	 * @param mixed $id   Video.
	 * @return array<int,array{type:string,id:int,title:string,version:int|null}>
	 */
	public static function uses( $uses, $id ): array {
		$uses = array_values( (array) $uses );
		foreach ( ShowVideos::shows( (int) $id ) as $show ) {
			$uses[] = array(
				'type'    => 'show',
				'id'      => $show,
				'title'   => (string) ( Template::get( $show )['title'] ?? '' ),
				'version' => null,
			);
		}
		foreach ( array_unique( array_map( 'intval', get_post_meta( (int) $id, self::EPISODE, false ) ) ) as $episode_id ) {
			$episode = Episode::load( $episode_id );
			$open    = $episode && in_array( $episode->status, array( Status::PLANNED, Status::DRAFT, Status::PENDING, Status::APPROVED ), true );
			$done    = $open && Status::APPROVED === $episode->status && Queue::media( $episode_id );
			$row     = $done ? \Autonewshost\Data\Episodes::get( $episode_id ) : null;
			if ( ! $episode || Status::DISCARDED === $episode->status || ( $row && $row['approved_at'] < time() - self::REMEMBER ) ) {
				delete_post_meta( (int) $id, self::EPISODE, $episode_id );
				continue;
			}
			if ( ! $open || $done ) {
				continue;
			}
			$versions = array();
			foreach ( $episode->script?->videos() ?? array() as $segment ) {
				if ( (int) $id === $segment->video['id'] ) {
					$versions[] = $segment->video['version'];
				}
			}
			foreach ( array_unique( $versions ) as $version ) {
				$uses[] = array(
					'type'    => 'episode',
					'id'      => $episode_id,
					'title'   => (string) ( Template::get( $episode->show_id )['title'] ?? '' ),
					'version' => $version,
				);
			}
		}
		return $uses;
	}

	/**
	 * Lets everything that waits for a video try again in the next run.
	 */
	public static function wake(): void {
		global $wpdb;
		$jobs = Schema::table( 'jobs' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$jobs} SET available_at = %d WHERE type IN (%s, %s) AND status = %s AND available_at > %d AND error LIKE %s",
				time(),
				Queue::JOB,
				Schedule::JOB,
				Jobs::QUEUED,
				time(),
				$wpdb->esc_like( self::WAITS ) . '%'
			)
		);
	}
}

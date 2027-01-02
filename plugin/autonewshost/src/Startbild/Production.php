<?php
/**
 * Start pictures on the way to the video: use them, or wait for them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Show\Template;
use Autonewshost\Studio\RenderData;
use Autonewshost\Studio\Seating;

defined( 'ABSPATH' ) || exit;

// Own tables; waiting jobs change all the time.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Nothing is ordered here. Only the avatar service that makes a clip for each block uses the
 * pictures of the broadcast; short videos use those in 9:16 as their background.
 */
final class Production {

	/**
	 * Beginning of the reason a job waits with. `missing: ` is common to all reasons a person
	 * can remove.
	 */
	public const WAITS = 'missing: start pictures';

	/**
	 * State of an episode: which pictures it waits for, and whether somebody decided to make it
	 * with the portraits. Uninstalling removes options with `anh_ep_`.
	 */
	private const PREFIX = 'anh_ep_startbild_';

	/**
	 * Lets an episode wait for missing pictures, before anything is ordered for it.
	 *
	 * @param Episode                        $episode  Episode.
	 * @param array<string,mixed>            $show     Result of Show\Template::get().
	 * @param array<int,array<string,mixed>> $segments Blocks with scene and, with several speakers, presenter.
	 * @param int[]                          $people   Staff ids by place.
	 * @throws RenderLimit If pictures are missing; the message names person, scene and format.
	 */
	public static function check( Episode $episode, array $show, array $segments, array $people ): void {
		if ( ! Settings::uses( $episode->show_id, Settings::LANDSCAPE ) || self::with_portrait( $episode->id ) || ! self::by_clips( $episode, $show ) ) {
			return;
		}
		if ( Settings::per_episode( (int) $show['id'] ) ) {
			$own = Batch::run( $episode, $show, $segments, $people );
			if ( '' === $own['fallback'] && Batch::complete( (int) $episode->id, $show, $segments, $people ) ) {
				self::store( $episode->id, array( 'missing' => array() ) );
				return;
			}
		}
		$missing = array();
		foreach ( $segments as $segment ) {
			$person = $people[ (int) ( $segment['presenter'] ?? 0 ) ] ?? 0;
			if ( $person && ! Pictures::picture( $episode->show_id, $person, $segment['scene'] ) ) {
				$missing[] = Needs::key( $person, $segment['scene'], Settings::LANDSCAPE );
			}
		}
		$missing = array_values( array_unique( $missing ) );
		self::store( $episode->id, array( 'missing' => $missing ) );
		if ( $missing ) {
			throw new RenderLimit( self::WAITS . ': ' . implode( ', ', array_map( array( self::class, 'name' ), $missing ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the runner cleans it.
		}
	}

	/**
	 * Whether the avatar service makes the clips of an episode, by the rule Render\Core\Runner
	 * chooses a renderer.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 */
	private static function by_clips( Episode $episode, array $show ): bool {
		$state = State::read( $episode->id );
		$tries = (array) ( $state['tries'] ?? array() );
		foreach ( Runner::order( $episode, $show ) as $id => $renderer ) {
			if ( ! isset( $state['passed'][ $id ] ) && ( $tries[ $id ] ?? 0 ) < Runner::ATTEMPTS_PER_RENDERER && Runner::suits( $renderer, $episode ) && '' === Runner::refuses( $renderer, $episode ) && $renderer->available()->ok ) {
				return $renderer instanceof TalkRenderer;
			}
		}
		return false;
	}

	/**
	 * How a picture is called in a reason, such as "Ada (desk, 16:9)".
	 *
	 * @param string $key Name from Needs::key().
	 */
	private static function name( string $key ): string {
		$parts = Needs::parts( $key );
		return Repository::member( $parts['person'] )?->name . ' (' . $parts['scene'] . ', ' . ( Settings::PORTRAIT === $parts['format'] ? '9:16' : '16:9' ) . ')';
	}

	/**
	 * Start pictures for the clips of a job.
	 *
	 * @param RenderJob $job Job.
	 * @return (\Closure(int,string):int)|null Gets staff id and scene, returns the attachment or 0;
	 *                                         null if the clips start with the portraits.
	 */
	public static function images( RenderJob $job ): ?\Closure {
		if ( ! Settings::uses( $job->show_id, Settings::LANDSCAPE ) || self::with_portrait( $job->episode_id ) ) {
			return null;
		}
		// The wide shot of a discussion shows the group picture, if there is one (issue #562).
		$group = self::group_picture( $job->show_id );
		return static function ( int $person, string $scene ) use ( $group, $job ): int {
			if ( $group > 0 && Seating::TOTAL === $scene ) {
				return $group;
			}
			$own = Batch::picture( $job->episode_id, $job->show_id, $person, $scene );
			return $own > 0 ? $own : Pictures::picture( $job->show_id, $person, $scene );
		};
	}

	/**
	 * The picture that shows the whole group of a discussion, the wide shot of the video.
	 *
	 * @param int $show Show.
	 * @return int Attachment, 0 if the show is no discussion of three or four or the picture is missing.
	 */
	private static function group_picture( int $show ): int {
		$data = Template::get( $show );
		if ( ! $data ) {
			return 0;
		}
		$cast = Needs::cast( $data );
		sort( $cast );
		foreach ( Needs::groups( $data ) as $key ) {
			$people = Needs::parts( $key )['people'];
			sort( $people );
			if ( $people === $cast ) {
				return (int) Pictures::image( $show, $key );
			}
		}
		return 0;
	}

	/**
	 * What changes in the job of a short video that has a picture in 9:16: the picture fills
	 * the background, the person in it stands still, and nobody is drawn in front. The
	 * subtitles go to the top, because the face is in the lower half.
	 *
	 * @param RenderJob $job    Job of the whole episode.
	 * @param int       $person Staff id of who speaks the story.
	 * @param string    $scene  Scene of the story.
	 * @return array{studio:array<string,mixed>}|null Null if the short video stays as it is without.
	 */
	public static function upright( RenderJob $job, int $person, string $scene ): ?array {
		$studio = $job->studio;
		$image  = $person && isset( $studio['logo_mode'] ) && Settings::uses( $job->show_id, Settings::PORTRAIT )
			? Pictures::picture( $job->show_id, $person, $scene, Settings::PORTRAIT )
			: 0;

		$studio['media']['background'] = array(
			'attachment_id' => $image,
			'source'        => '',
			'rights'        => '',
		);
		if ( '' === RenderData::media_file( $studio, 'background' ) ) {
			return null;
		}
		unset( $studio['scenes'] );
		$studio['subtitle_position'] = 'top';
		return array( 'studio' => $studio );
	}

	/**
	 * Pictures that episodes of a show wait for and that are still missing.
	 *
	 * @param int $show Show.
	 * @return array<int,string[]> Names from Needs::key() by episode.
	 */
	public static function waiting( int $show ): array {
		global $wpdb;
		$jobs     = Schema::table( 'jobs' );
		$episodes = Schema::table( 'episodes' );
		$ids      = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT e.id FROM {$jobs} j JOIN {$episodes} e ON e.id = j.episode_id WHERE j.type = %s AND j.status = %s AND e.show_id = %d AND j.error LIKE %s ORDER BY e.id",
				Queue::JOB,
				Jobs::QUEUED,
				$show,
				$wpdb->esc_like( self::WAITS ) . '%'
			)
		);
		$found    = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$found[ $id ] = self::missing( $id, $show );
		}
		return array_filter( $found );
	}

	/**
	 * Pictures an episode was waiting for at its last attempt and that are missing now.
	 *
	 * @param int $episode Episode.
	 * @param int $show    Its show.
	 * @return string[] Names from Needs::key().
	 */
	public static function missing( int $episode, int $show ): array {
		return array_values(
			array_filter(
				self::read( $episode )['missing'],
				static function ( string $key ) use ( $show ): bool {
					$parts = Needs::parts( $key );
					return ! Pictures::picture( $show, $parts['person'], $parts['scene'], $parts['format'] );
				}
			)
		);
	}

	/**
	 * Pair pictures a show still lacks. Nothing waits for them: without one an episode runs alternately
	 * as before, and the workspace says so.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return string[] Names from Needs::pair_key().
	 */
	public static function pairs_missing( array $show ): array {
		if ( ! Settings::uses( (int) $show['id'], Settings::LANDSCAPE ) ) {
			return array();
		}
		return array_values(
			array_filter(
				Needs::pairs( $show ),
				static fn( string $key ): bool => ! Pictures::image( (int) $show['id'], $key )
			)
		);
	}

	/**
	 * Group pictures a show still lacks, the wide shot of a discussion with three or four people.
	 * Nothing waits for them either: without one an episode runs as before, and the workspace says so.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return string[] Names from Needs::group_key().
	 */
	public static function groups_missing( array $show ): array {
		if ( ! Settings::uses( (int) $show['id'], Settings::LANDSCAPE ) ) {
			return array();
		}
		return array_values(
			array_filter(
				Needs::groups( $show ),
				static fn( string $key ): bool => ! Pictures::image( (int) $show['id'], $key )
			)
		);
	}

	/**
	 * The missing pictures of an episode for the workspace.
	 *
	 * @param int $episode Episode.
	 * @param int $show    Its show.
	 * @return array<int,array{key:string,name:string,scene:string,format:string}>
	 */
	public static function describe( int $episode, int $show ): array {
		return array_map(
			static function ( string $key ): array {
				$parts = Needs::parts( $key );
				return array(
					'key'    => $key,
					'name'   => (string) Repository::member( $parts['person'] )?->name,
					'scene'  => $parts['scene'],
					'format' => $parts['format'],
				);
			},
			self::missing( $episode, $show )
		);
	}

	/**
	 * Makes one episode with the portraits instead of start pictures.
	 *
	 * @param int $episode Episode.
	 * @return bool False if it does not wait for start pictures.
	 */
	public static function use_portrait( int $episode ): bool {
		$row = Episodes::get( $episode );
		if ( ! $row || ! isset( self::waiting( $row['show_id'] )[ $episode ] ) ) {
			return false;
		}
		self::store( $episode, array( 'portrait' => true ) );
		self::wake( $row['show_id'], $episode );
		return true;
	}

	/**
	 * Whether somebody decided that an episode is made with the portraits.
	 *
	 * @param int $episode Episode.
	 */
	public static function with_portrait( int $episode ): bool {
		return self::read( $episode )['portrait'];
	}

	/**
	 * Lets waiting episodes try again in the next run. Those that still lack a picture go on
	 * waiting.
	 *
	 * @param int $show    Show.
	 * @param int $episode Only this episode, 0 for all.
	 */
	public static function wake( int $show, int $episode = 0 ): void {
		global $wpdb;
		$jobs     = Schema::table( 'jobs' );
		$episodes = Schema::table( 'episodes' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$jobs} j JOIN {$episodes} e ON e.id = j.episode_id SET j.available_at = %d
				WHERE j.type = %s AND j.status = %s AND e.show_id = %d AND ( 0 = %d OR e.id = %d ) AND j.available_at > %d AND j.error LIKE %s",
				time(),
				Queue::JOB,
				Jobs::QUEUED,
				$show,
				$episode,
				$episode,
				time(),
				$wpdb->esc_like( self::WAITS ) . '%'
			)
		);
	}

	/**
	 * Action `anh_episode_rendered`: the state is not needed any more.
	 *
	 * @param mixed $episode Episode.
	 */
	public static function finish( $episode ): void {
		delete_option( self::PREFIX . (int) $episode );
		Batch::forget( (int) $episode );
	}

	/**
	 * Action `anh_episode_unapproved`: a deleted episode takes its state with it.
	 *
	 * @param mixed $episode Episode.
	 */
	public static function discarded( $episode ): void {
		if ( Status::DISCARDED === ( Episodes::get( (int) $episode )['status'] ?? '' ) ) {
			self::finish( $episode );
		}
	}

	/**
	 * Stored state of an episode.
	 *
	 * @param int $episode Episode.
	 * @return array{missing:string[],portrait:bool}
	 */
	private static function read( int $episode ): array {
		$stored = get_option( self::PREFIX . $episode );
		return ( is_array( $stored ) ? $stored : array() ) + array(
			'missing'  => array(),
			'portrait' => false,
		);
	}

	/**
	 * Changes the state of an episode.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $values  Fields of read().
	 */
	private static function store( int $episode, array $values ): void {
		$state = $values + self::read( $episode );
		if ( $state['missing'] || $state['portrait'] ) {
			update_option( self::PREFIX . $episode, $state, false );
		} else {
			self::finish( $episode );
		}
	}
}

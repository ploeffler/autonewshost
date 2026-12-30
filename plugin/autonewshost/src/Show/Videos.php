<?php
/**
 * Own videos that every episode of a show contains.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Render\OpenHands\Excerpts;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Video\Library;
use Autonewshost\Video\Limits;

defined( 'ABSPATH' ) || exit;

/**
 * A show names video, place and excerpt; each episode takes the current version of the video
 * when it is written and keeps it. An `end` of 0 means the end of the video.
 */
final class Videos {

	public const META = '_anh_show_videos';

	/**
	 * Most videos in one show or episode.
	 */
	public const MOST = 10;

	/**
	 * Reason besides those of Library::usable(): the video is shorter than the excerpt, or the
	 * excerpt longer than episodes may show.
	 */
	public const EXCERPT = 'anh_video_excerpt';

	/**
	 * Videos of a show in the order they were put.
	 *
	 * @param int $show Show.
	 * @return array<int,array{id:int,title:string,place:string,start:float,end:float,sound:bool,volume:int,fit:string,missing:string}>
	 */
	public static function get( int $show ): array {
		$stored = $show > 0 ? get_post_meta( $show, self::META, true ) : array();
		return array_map( array( self::class, 'entry' ), array_values( array_filter( is_array( $stored ) ? $stored : array(), 'is_array' ) ) );
	}

	/**
	 * An entry with the right types.
	 *
	 * @param array<string,mixed> $data Values.
	 * @return array<string,mixed> As in get().
	 */
	private static function entry( array $data ): array {
		$place = (string) ( $data['place'] ?? '' );
		return array_diff_key( OwnVideo::data( $data ), array_flip( array( 'version', 'seal', 'source' ) ) ) + array(
			'place' => in_array( $place, OwnVideo::places(), true ) ? $place : OwnVideo::INTRO,
		);
	}

	/**
	 * Stores the videos of a show. Callers check rights.
	 *
	 * @param int                            $show   Show.
	 * @param array<int,array<string,mixed>> $videos Entries as in get().
	 */
	public static function save( int $show, array $videos ): void {
		$videos = array_map( array( self::class, 'entry' ), array_values( $videos ) );
		if ( $videos ) {
			update_post_meta( $show, self::META, wp_slash( $videos ) );
		} else {
			delete_post_meta( $show, self::META );
		}
	}

	/**
	 * Checks what somebody has chosen for one video.
	 *
	 * @param mixed               $input Fields `id`, `place`, `start`, `end`, `sound`, `volume`, `fit`, `missing`.
	 * @param array<string,mixed> $show  Result of Template::get().
	 * @param array<string,mixed>|null $old What the show has already for this video: it may be missing for now, and an excerpt that does not fit any more may stay.
	 * @return array<string,mixed>|\WP_Error Entry as in get().
	 */
	public static function check( mixed $input, array $show, ?array $old = null ) {
		$input = is_array( $input ) ? array_filter( $input, 'is_scalar' ) : array();
		$video = Library::get( absint( $input['id'] ?? 0 ) );
		if ( ! $old && ( ! $video || $video['newsroom_id'] !== (int) $show['newsroom_id'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a video of this newsroom.', 'autonewshost' ) ) );
		}
		foreach ( array(
			'start'  => array( 0, Limits::seconds() ),
			'end'    => array( 0, Limits::seconds() ),
			'volume' => array( 1, OwnVideo::LOUDEST ),
		) as $field => list( $from, $to ) ) {
			$value = $input[ $field ] ?? null;
			if ( null !== $value && ( ! is_numeric( $value ) || (float) $value < $from || (float) $value > $to ) ) {
				/* translators: 1: lowest number, 2: highest number. */
				$range = sprintf( __( 'from %1$d to %2$d', 'autonewshost' ), $from, $to );
				return NewsroomGuard::invalid( array( ( 'volume' === $field ? __( 'The volume is a percentage', 'autonewshost' ) : __( 'Start and end are seconds', 'autonewshost' ) ) . ' ' . $range . '.' ) );
			}
		}
		if ( ! in_array( $input['place'] ?? OwnVideo::INTRO, OwnVideo::places(), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a place in the show.', 'autonewshost' ) ) );
		}
		$entry          = self::entry( array( 'sound' => rest_sanitize_boolean( $input['sound'] ?? true ) ) + $input );
		$entry['title'] = $video ? $video['title'] : $entry['title'];
		if ( Breaking::is_kind( $show ) ) {
			// Breaking news never waits for a video.
			$entry['missing'] = OwnVideo::SKIP;
		}
		$newest = $video ? $video['versions'][ $video['current'] ] : null;
		$wrong  = $newest ? self::excerpt( $entry, (float) $newest['seconds'] ) : null;
		$same   = $old && array( $entry['start'], $entry['end'] ) === array( round( (float) ( $old['start'] ?? 0 ), 3 ), round( (float) ( $old['end'] ?? 0 ), 3 ) );
		return $wrong && ! $same ? $wrong : $entry;
	}

	/**
	 * What somebody can choose for the videos of a show or an episode.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{most:int,longest:int,loudest:int,places:string[],may_wait:bool,openhands:string} `longest`: seconds of an
	 *         excerpt; `openhands`: see Excerpts::travel().
	 */
	public static function options( array $show ): array {
		return array(
			'most'      => self::MOST,
			'longest'   => Limits::excerpt(),
			'loudest'   => OwnVideo::LOUDEST,
			'places'    => OwnVideo::places(),
			'may_wait'  => ! Breaking::is_kind( $show ),
			'openhands' => Excerpts::travel(),
		);
	}

	/**
	 * What a block in an episode needs, from the version that may be used now.
	 *
	 * @param array<string,mixed> $entry    Entry as in get().
	 * @param int                 $newsroom Newsroom of the show.
	 * @return array<string,mixed>|\WP_Error Values for OwnVideo::segment(), or why the video cannot be used.
	 */
	public static function resolve( array $entry, int $newsroom ) {
		$video = Library::usable( (int) $entry['id'], $newsroom );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		$wrong = self::excerpt( $entry, $video['seconds'] );
		if ( $wrong ) {
			return $wrong;
		}
		return array(
			'version' => $video['version'],
			'seal'    => self::seal( $video['id'], $video['version'] ),
			'title'   => $video['title'],
			'source'  => $video['source'],
			'end'     => $entry['end'] > 0 ? $entry['end'] : $video['seconds'],
		) + $entry;
	}

	/**
	 * Short form of what the approval of a version refers to.
	 *
	 * @param int $id      Video.
	 * @param int $version Version.
	 */
	public static function seal( int $id, int $version ): string {
		$entry = Library::get( $id )['versions'][ $version ] ?? null;
		return $entry ? substr( Library::seal( $entry ), 0, 16 ) : '';
	}

	/**
	 * Whether a video has the excerpt.
	 *
	 * @param array<string,mixed> $entry   Entry with start and end.
	 * @param float               $seconds Length of the video.
	 */
	public static function excerpt( array $entry, float $seconds ): ?\WP_Error {
		$end    = $entry['end'] > 0 ? $entry['end'] : $seconds;
		$length = $end - $entry['start'];
		// Lengths are measured and rounded, so a tenth of a second more does not count.
		if ( $end > $seconds + 0.1 || $length < Limits::MIN_SECONDS - 0.001 ) {
			/* translators: 1: title of a video, 2: its length in seconds. */
			return new \WP_Error( self::EXCERPT, sprintf( __( 'The chosen part does not fit the video “%1$s”, which has %2$s seconds. A part has at least one second.', 'autonewshost' ), $entry['title'], number_format_i18n( $seconds, 1 ) ) );
		}
		if ( $length > Limits::excerpt() + 0.1 ) {
			/* translators: 1: title of a video, 2: number of seconds. */
			return new \WP_Error( self::EXCERPT, sprintf( __( 'An episode may show at most %2$d seconds of the video “%1$s” at once.', 'autonewshost' ), $entry['title'], Limits::excerpt() ) );
		}
		return null;
	}

	/**
	 * Estimated length of the videos of a show in an episode, in seconds.
	 *
	 * @param array<int,array<string,mixed>> $entries Result of get().
	 */
	public static function seconds( array $entries ): int {
		$sum = 0.0;
		foreach ( $entries as $entry ) {
			$video = $entry['end'] > 0 ? null : Library::get( $entry['id'] );
			$end   = $video ? (float) $video['versions'][ $video['current'] ]['seconds'] : $entry['end'];
			$sum  += max( 0.0, $end - $entry['start'] );
		}
		return (int) ceil( $sum );
	}

	/**
	 * Shows with an own video.
	 *
	 * @param int $id Video.
	 * @return int[]
	 */
	public static function shows( int $id ): array {
		$shows = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only shows, of which there are few.
			)
		);
		return array_values( array_filter( array_map( 'intval', $shows ), static fn( int $show ): bool => in_array( $id, array_column( self::get( $show ), 'id' ), true ) ) );
	}
}

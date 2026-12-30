<?php
/**
 * An own video as a block of a script.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\I18n\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Which video a block shows and how, and where such blocks go. Video, version, title and source
 * are fixed when the block is made and count for the version of the script, so an approval of
 * the episode is also one of exactly this excerpt.
 */
final class OwnVideo {

	/**
	 * How the picture gets into the frame: complete with a border, or cut to fill it.
	 */
	public const PAD  = 'pad';
	public const CROP = 'crop';

	/**
	 * What happens to an episode whose video cannot be used.
	 */
	public const WAIT = 'wait';
	public const SKIP = 'skip';

	/**
	 * Places in a show besides the stories, `story_1` and so on.
	 */
	public const START     = 'start';
	public const INTRO     = 'intro';
	public const HEADLINES = 'headlines';
	public const CLOSE     = 'close';
	public const END       = 'end';

	/**
	 * Highest number of a story a video can follow.
	 */
	public const STORIES = 20;

	/**
	 * Loudest sound, in percent of the voice.
	 */
	public const LOUDEST = 150;

	/**
	 * Notes of a script about its videos.
	 */
	public const NOTE_LEFT_OUT = 'video_left_out';
	public const NOTE_MOVED    = 'video_moved';

	/**
	 * What stands in the picture while a video runs, by language of the episode; all others get
	 * the English words.
	 */
	private const LABELS = array(
		'de' => 'Eigenes Video, Quelle: %s',
		'en' => 'Own video, source: %s',
		'es' => 'Vídeo propio, fuente: %s',
		'fr' => 'Vidéo de la rédaction, source : %s',
		'it' => 'Video proprio, fonte: %s',
		'nl' => 'Eigen video, bron: %s',
		'pl' => 'Własne nagranie, źródło: %s',
		'pt' => 'Vídeo próprio, fonte: %s',
		'sv' => 'Egen video, källa: %s',
	);

	/**
	 * Where a video comes from, in the language of the episode.
	 *
	 * @param string $source   Author or source.
	 * @param string $language Language of the episode.
	 */
	public static function label( string $source, string $language ): string {
		return sprintf( self::LABELS[ Language::of( $language ) ] ?? self::LABELS['en'], $source );
	}

	/**
	 * Data of a block with the right types.
	 *
	 * @param array<string,mixed> $data Stored or chosen values.
	 * @return array{id:int,version:int,seal:string,title:string,source:string,start:float,end:float,sound:bool,volume:int,fit:string,missing:string}
	 */
	public static function data( array $data ): array {
		return array(
			'id'      => (int) ( $data['id'] ?? 0 ),
			'version' => (int) ( $data['version'] ?? 0 ),
			'seal'    => (string) ( $data['seal'] ?? '' ),
			'title'   => (string) ( $data['title'] ?? '' ),
			'source'  => (string) ( $data['source'] ?? '' ),
			'start'   => round( (float) ( $data['start'] ?? 0 ), 3 ),
			'end'     => round( (float) ( $data['end'] ?? 0 ), 3 ),
			'sound'   => (bool) ( $data['sound'] ?? true ),
			'volume'  => min( self::LOUDEST, max( 1, (int) ( $data['volume'] ?? 100 ) ) ),
			'fit'     => self::CROP === ( $data['fit'] ?? '' ) ? self::CROP : self::PAD,
			'missing' => self::SKIP === ( $data['missing'] ?? '' ) ? self::SKIP : self::WAIT,
		);
	}

	/**
	 * Length of an excerpt.
	 *
	 * @param array<string,mixed> $data Result of data().
	 */
	public static function seconds( array $data ): float {
		return max( 0.0, round( $data['end'] - $data['start'], 3 ) );
	}

	/**
	 * What counts for the version of a script.
	 *
	 * @param array<string,mixed> $data Result of data().
	 */
	public static function line( array $data ): string {
		return implode(
			'|',
			array(
				$data['id'] . '.' . $data['version'],
				$data['seal'],
				number_format( $data['start'], 3, '.', '' ) . '-' . number_format( $data['end'], 3, '.', '' ),
				$data['sound'] ? $data['volume'] : 0,
				$data['fit'],
				$data['missing'],
				str_replace( array( '|', "\n" ), ' ', $data['source'] ),
				$data['title'],
			)
		);
	}

	/**
	 * A block that shows a video.
	 *
	 * @param array<string,mixed> $data   Values for data().
	 * @param string              $origin ORIGIN_TEMPLATE from the show, ORIGIN_PERSON if somebody has put it into the episode.
	 */
	public static function segment( array $data, string $origin = Segment::ORIGIN_TEMPLATE ): Segment {
		return new Segment( Segment::VIDEO, '', 0, $origin, 0, '', array(), self::data( $data ) );
	}

	/**
	 * All places in the order of a show.
	 *
	 * @return string[]
	 */
	public static function places(): array {
		return array_merge(
			array( self::START, self::INTRO, self::HEADLINES ),
			array_map( static fn( int $n ): string => 'story_' . $n, range( 1, self::STORIES ) ),
			array( self::CLOSE, self::END )
		);
	}

	/**
	 * Puts videos into a script without any. Where an episode does not have the place, the next
	 * one before it counts, and a note says so.
	 *
	 * @param Script                                           $script Script.
	 * @param array<int,array{place:string,segment:Segment}> $videos Blocks in order; several at one place keep it.
	 */
	public static function insert( Script $script, array $videos ): Script {
		$places = self::found( $script->segments );
		$at     = array();
		$notes  = array();
		$rank   = array_flip( self::places() );
		// Two places can be the same spot, such as the last story and the one before the end.
		usort( $videos, static fn( array $a, array $b ): int => $rank[ $a['place'] ] <=> $rank[ $b['place'] ] );
		foreach ( $videos as $video ) {
			$place = $video['place'];
			$used  = $place;
			$order = self::places();
			for ( $i = (int) array_search( $place, $order, true ); ! isset( $places[ $used ] ); --$i ) {
				$used = $order[ $i ];
			}
			$at[ $places[ $used ] ][] = $video['segment'];
			if ( $used !== $place ) {
				$notes[] = array(
					'event_id' => 0,
					'note'     => self::NOTE_MOVED,
					'title'    => $video['segment']->video['title'],
					'wanted'   => $place,
					'place'    => $used,
				);
			}
		}
		$segments = array();
		for ( $i = 0, $count = count( $script->segments ); $i <= $count; $i++ ) {
			array_push( $segments, ...( $at[ $i ] ?? array() ) );
			if ( $i < $count ) {
				$segments[] = $script->segments[ $i ];
			}
		}
		return $script->with_segments( $segments )->with_notes( $notes );
	}

	/**
	 * The places a script has.
	 *
	 * @param Segment[] $segments Blocks.
	 * @return array<string,int> Position a video gets there.
	 */
	private static function found( array $segments ): array {
		$found   = array(
			self::START => 0,
			self::END   => count( $segments ),
		);
		$stories = array();
		foreach ( array_values( $segments ) as $i => $segment ) {
			if ( 'outro' === $segment->type ) {
				$found[ self::CLOSE ] = $found[ self::CLOSE ] ?? $i;
			} elseif ( 'story' === $segment->type ) {
				// A story may have several blocks, and a show may come back to it.
				$stories[ $segment->event_id ]                      = $stories[ $segment->event_id ] ?? count( $stories ) + 1;
				$found[ 'story_' . $stories[ $segment->event_id ] ] = $i + 1;
			} elseif ( 'headlines' === $segment->type ) {
				$found[ self::HEADLINES ] = $i + 1;
			} elseif ( in_array( $segment->type, array( 'intro', 'alert' ), true ) ) {
				$found[ self::INTRO ] = $i + 1;
			}
		}
		return $found;
	}

	/**
	 * A note that a video is not in an episode.
	 *
	 * @param string $title  Title.
	 * @param string $reason Code of the reason.
	 * @return array{event_id:int,note:string,title:string,reason:string}
	 */
	public static function left_out( string $title, string $reason ): array {
		return array(
			'event_id' => 0,
			'note'     => self::NOTE_LEFT_OUT,
			'title'    => $title,
			'reason'   => $reason,
		);
	}
}

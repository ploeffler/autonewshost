<?php
/**
 * Which scene of the studio a block is shown in.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Script\Segment;
use Autonewshost\Studio\Seating;

defined( 'ABSPATH' ) || exit;

/**
 * The names are fixed: studios keep their pictures under them and the renderer reads them.
 */
final class Scenes {

	public const TOTAL    = 'total';
	public const DESK     = 'desk';
	public const SCREEN   = 'screen';
	public const PAIR     = 'pair';
	public const TALK     = 'talk';
	public const ROUND    = 'round';
	public const CLOSE    = 'close';
	public const BREAKING = 'breaking';

	/**
	 * Scenes that can be shown for a moment at the start of a block, before its own.
	 */
	public const INSERTS = array( self::TOTAL, self::TALK, self::ROUND );

	private const ROLES = array(
		'known'      => self::SCREEN,
		'open'       => self::DESK,
		'outlook'    => self::SCREEN,
		'agreement'  => self::SCREEN,
		'difference' => self::DESK,
		'question'   => self::CLOSE,
		'answer'     => self::CLOSE,
		'facts'      => self::CLOSE,
		'round'      => self::CLOSE,
		'position'   => self::CLOSE,
		'summary'    => self::CLOSE,
		'analysis'   => self::DESK,
		'comment'    => self::DESK,
		'counter'    => self::DESK,
	);

	/**
	 * Scene of a block.
	 *
	 * @param Segment $segment    Block.
	 * @param bool    $breaking   Whether it is a breaking news edition.
	 * @param bool    $talk       Result of Script::is_talk().
	 * @param bool    $several    Whether several people speak in the episode.
	 * @param bool    $picture    Whether the story has a picture.
	 * @param bool    $discussion Result of Script::is_discussion().
	 */
	public static function of( Segment $segment, bool $breaking, bool $talk, bool $several, bool $picture, bool $discussion = false ): string {
		if ( $breaking ) {
			return self::BREAKING;
		}
		if ( isset( self::ROLES[ $segment->role ] ) ) {
			return self::ROLES[ $segment->role ];
		}
		if ( 'story' === $segment->type ) {
			return $picture ? self::SCREEN : self::DESK;
		}
		if ( 'headlines' === $segment->type || 'recap' === $segment->type ) {
			return self::SCREEN;
		}
		if ( $talk ) {
			return $discussion ? self::ROUND : self::TALK;
		}
		return $several ? self::PAIR : self::DESK;
	}

	/**
	 * Scenes shown for a moment at the start of the blocks of a script: everybody when a round
	 * of a discussion begins, both people when a talk comes to its next question, and the insert of
	 * the format when the commentary section starts.
	 *
	 * @param Segment[]           $segments Blocks.
	 * @param array<string,mixed> $format   Format of the show from Formats::load().
	 * @return string[] One of INSERTS or empty for each block.
	 */
	public static function inserts( array $segments, array $format ): array {
		$intro   = (string) ( array_column( $format['segments'] ?? array(), 'insert', 'type' )['intro'] ?? '' );
		$section = (string) ( Formats::commentary( $format )['insert'] ?? '' );
		$asked   = false;
		$opened  = false;
		$noted   = false;
		$rounds  = 0;
		$last    = '';
		// A discussion shows its people around a table: every round begins with everybody or with the
		// leader and the person speaking, never with the empty round view (Seating, issue #630).
		$around = (int) ( $format['presenters']['min'] ?? 1 ) >= 3;
		return array_map(
			static function ( Segment $segment ) use ( $intro, $section, $around, &$asked, &$opened, &$noted, &$rounds, &$last ): string {
				if ( $segment->section ) {
					$insert = $noted ? '' : $section;
					$noted  = true;
					return $insert;
				}
				if ( 'question' === $segment->role ) {
					$insert = $asked ? self::TALK : '';
					$asked  = true;
					return $insert;
				}
				if ( 'round' === $segment->role ) {
					if ( ! $around ) {
						return self::ROUND;
					}
					$insert = Seating::insert_for( $rounds++ );
					// Two establishing shots in a row show nothing new; the intro already had one.
					if ( $insert === $last ) {
						$insert = Seating::TOTAL === $insert ? Seating::PAIR : Seating::TOTAL;
					}
					$last = $insert;
					return $insert;
				}
				// A greeting that two people share has two blocks.
				if ( 'intro' !== $segment->type || Segment::STATION === $segment->role || $opened ) {
					return '';
				}
				$opened = true;
				$last   = $intro;
				return $intro;
			},
			$segments
		);
	}
}

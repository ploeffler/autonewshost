<?php
/**
 * Which scene of the studio a block is shown in.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Script\Segment;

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

	private const ROLES = array(
		'known'      => self::SCREEN,
		'open'       => self::DESK,
		'outlook'    => self::SCREEN,
		'agreement'  => self::SCREEN,
		'difference' => self::DESK,
		'question'   => self::CLOSE,
		'answer'     => self::CLOSE,
	);

	/**
	 * Scene of a block.
	 *
	 * @param Segment $segment  Block.
	 * @param bool    $breaking Whether it is a breaking news edition.
	 * @param bool    $talk     Result of Script::is_talk().
	 * @param bool    $several  Whether several people speak in the episode.
	 * @param bool    $picture  Whether the story has a picture.
	 */
	public static function of( Segment $segment, bool $breaking, bool $talk, bool $several, bool $picture ): string {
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
			return self::TALK;
		}
		return $several ? self::PAIR : self::DESK;
	}
}

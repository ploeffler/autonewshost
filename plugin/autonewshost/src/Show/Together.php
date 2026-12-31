<?php
/**
 * Two presenters who are on air together.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Script\Segment;

defined( 'ABSPATH' ) || exit;

/**
 * The setting of a show with two presenters: they take turns, share greeting and sign-off, or
 * are together throughout.
 */
final class Together {

	public const ALTERNATE = 'alternate';
	public const ENDS      = 'ends';
	public const ALWAYS    = 'always';

	public const MODES = array( self::ALTERNATE, self::ENDS, self::ALWAYS );

	/**
	 * Whether an episode has a double presentation: exactly two people who are not in a
	 * discussion and not on air with breaking news.
	 *
	 * @param array<string,mixed> $show     Result of Template::get().
	 * @param array<string,mixed> $format   Format of the show from Formats::load().
	 * @param int                 $speakers How many speak in the episode.
	 */
	public static function applies( array $show, array $format, int $speakers ): bool {
		return 2 === $speakers
			&& in_array( $show['together'] ?? '', array( self::ENDS, self::ALWAYS ), true )
			&& 'breaking' !== ( $format['kind'] ?? '' )
			&& ! in_array( 'position', Formats::roles( $format ), true );
	}

	/**
	 * Whether both are in the picture while a block is spoken, in an episode applies() is true
	 * for. A story with a picture has one presenter next to the screen, except in a talk that is
	 * together throughout.
	 *
	 * @param Segment $segment Block.
	 * @param string  $mode    One of MODES.
	 * @param bool    $picture Whether the story has a picture.
	 */
	public static function shown( Segment $segment, string $mode, bool $picture ): bool {
		if ( self::ENDS !== $mode && self::ALWAYS !== $mode ) {
			return false;
		}
		if ( 'intro' === $segment->type || 'outro' === $segment->type ) {
			return true;
		}
		if ( self::ALWAYS !== $mode ) {
			return false;
		}
		if ( 'headlines' === $segment->type || 'recap' === $segment->type ) {
			return true;
		}
		return 'story' === $segment->type && ( ! $picture || 'question' === $segment->role || 'answer' === $segment->role );
	}
}

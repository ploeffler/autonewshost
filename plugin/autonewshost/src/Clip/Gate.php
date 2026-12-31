<?php
/**
 * Whether a clip may be made of a story.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Profile;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;

defined( 'ABSPATH' ) || exit;

/**
 * Only a checked story that is not held, in a newsroom that has set a daily limit.
 */
final class Gate {

	/**
	 * Language of a newsroom.
	 *
	 * @param int $newsroom Newsroom.
	 */
	public static function language( int $newsroom ): string {
		return Language::of( (string) ( Repository::find( $newsroom )->language ?? '' ) );
	}

	/**
	 * The story of a newsroom, else null.
	 *
	 * @param EventSource|null $source   Stories.
	 * @param int              $newsroom Newsroom.
	 * @param int              $event    Story.
	 */
	public static function story( ?EventSource $source, int $newsroom, int $event ): ?Event {
		$story = $source?->event( $event );
		return $story && $story->belongs_to( $newsroom ) ? $story : null;
	}

	/**
	 * Why a story is locked, empty if it is not.
	 *
	 * @param Event $story    Story.
	 * @param int   $newsroom Newsroom.
	 */
	public static function locked( Event $story, int $newsroom ): string {
		if ( 'held' === $story->status || 'held' === $story->rating ) {
			return __( 'This story is held.', 'autonewshost' );
		}
		if ( 'checked' !== $story->status ) {
			return __( 'This story has not been checked yet.', 'autonewshost' );
		}
		if ( ! Profile::can_say( self::language( $newsroom ), $story->rating ) ) {
			return __( 'The rating of this story cannot be said in the language of the newsroom.', 'autonewshost' );
		}
		if ( Settings::get( $newsroom )['daily_usd'] <= 0 ) {
			return __( 'Clips are locked: the newsroom has no daily limit for them.', 'autonewshost' );
		}
		return '';
	}
}

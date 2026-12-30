<?php
/**
 * Wires the presenters into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Approval\Episode;
use Autonewshost\Episode\Record;

defined( 'ABSPATH' ) || exit;

/**
 * Names the presenter to the renderer and on the episode page.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_render_presenter', array( self::class, 'presenter' ), 10, 3 );
		add_filter( 'anh_episode_player', array( self::class, 'player' ), 10, 2 );
	}

	/**
	 * Filter `anh_render_presenter`.
	 *
	 * @param mixed               $presenter Default presenter.
	 * @param array<string,mixed> $show      Show.
	 * @param Episode             $episode   Episode.
	 * @return array{name:string,voice:string}
	 */
	public static function presenter( $presenter, array $show, Episode $episode ): array {
		return Speaker::assign( $episode, $show );
	}

	/**
	 * Filter `anh_episode_player`: the speaker stands below the disclosure.
	 *
	 * @param string              $html   Player.
	 * @param array<string,mixed> $record Result of Episode\Record::get().
	 */
	public static function player( $html, array $record ): string {
		$html = (string) $html;
		// Nobody presents an episode that is only a text.
		$line = Record::is_text( $record ) ? '' : Speaker::line( $record );
		if ( '' === $line ) {
			return $html;
		}
		$at = strpos( $html, '</p>' );
		return false === $at ? $html . $line : substr_replace( $html, $line, $at + 4, 0 );
	}
}

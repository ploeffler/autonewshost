<?php
/**
 * Wires the record of selections into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Coverage;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Selection\Selection;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers why stories were not in an episode. Only the workspace shows it.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_selection_made', array( self::class, 'on_selection' ), 10, 2 );
		add_action( 'anh_episode_unapproved', array( self::class, 'on_unapproved' ) );
	}

	/**
	 * Action `anh_selection_made`: a later attempt replaces the record of an earlier one.
	 *
	 * @param int       $episode_id Episode.
	 * @param Selection $selection  What was chosen and what was left out.
	 */
	public static function on_selection( $episode_id, $selection ): void {
		if ( (int) $episode_id > 0 && $selection instanceof Selection ) {
			Archive::save( (int) $episode_id, $selection );
		}
	}

	/**
	 * Action `anh_episode_unapproved`: the record goes with a deleted episode.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function on_unapproved( $episode_id ): void {
		$row = Episodes::get( (int) $episode_id );
		if ( ! $row || Status::DISCARDED === $row['status'] ) {
			Archive::delete( (int) $episode_id );
		}
	}
}

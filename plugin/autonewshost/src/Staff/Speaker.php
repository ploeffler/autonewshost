<?php
/**
 * Who presents an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The presenter is fixed when an episode is handed to a renderer and kept for
 * that version of the script, so that a repeated attempt and the episode page
 * name the same one.
 */
final class Speaker {

	/**
	 * Options of the plugin start with `anh_`; uninstalling removes them.
	 */
	public const PREFIX = 'anh_speaker_';

	/**
	 * The presenter of this version of an episode; chosen on the first call, and
	 * again if that one has been deactivated since.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @return array{name:string,voice:string} Empty strings if the newsroom has no active presenter.
	 */
	public static function assign( Episode $episode, array $show ): array {
		$stored = self::stored( $episode->id );
		$member = ( $stored['hash'] ?? '' ) === $episode->script_hash ? Repository::member( (int) $stored['id'] ) : null;
		if ( ! $member || ! $member->active ) {
			$member = Presenters::choose( $episode->show_id, $show, $episode->planned_at ?? time() );
			if ( $member ) {
				update_post_meta( $episode->show_id, Presenters::META_LAST, $member->id );
			}
		}
		if ( ! $member ) {
			delete_option( self::PREFIX . $episode->id );
			return array(
				'name'  => '',
				'voice' => '',
			);
		}
		update_option(
			self::PREFIX . $episode->id,
			array(
				'hash'     => $episode->script_hash,
				'id'       => $member->id,
				'name'     => $member->name,
				'newsroom' => (string) ( Repository::find( $member->newsroom_id )?->name ),
			),
			false
		);
		return array(
			'name'  => $member->name,
			'voice' => $member->voice,
		);
	}

	/**
	 * The stored assignment of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed> Keys hash, id, name, newsroom; empty if none.
	 */
	public static function stored( int $episode_id ): array {
		$data = get_option( self::PREFIX . $episode_id, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The speaker line of an episode page, empty if the speaker of this version
	 * is not known.
	 *
	 * @param array<string,mixed> $record Result of Episode\Record::get().
	 */
	public static function line( array $record ): string {
		$stored = self::stored( (int) ( $record['episode_id'] ?? 0 ) );
		if ( ! $stored || ( $record['script_hash'] ?? null ) !== $stored['hash'] ) {
			return '';
		}
		/* translators: 1: presenter, 2: newsroom. */
		$text = sprintf( __( 'Presenter: %1$s (virtual). Newsroom: %2$s.', 'autonewshost' ), $stored['name'], $stored['newsroom'] );
		return '<p class="anh-speaker">' . esc_html( $text ) . '</p>';
	}
}

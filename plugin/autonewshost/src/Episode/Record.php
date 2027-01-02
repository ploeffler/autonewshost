<?php
/**
 * What an episode post knows about its episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Disclosure\Label;

defined( 'ABSPATH' ) || exit;

/**
 * Snapshot stored with the post: media, stories, sources and transcript. The disclosure is
 * not stored as text; it is always built by Disclosure\Label.
 */
final class Record {

	/**
	 * The stored record of a post, empty if it has none.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed> Keys episode_id, script_hash, auto_approved, language, media,
	 *                             stories, partners (texts of partner newsrooms, see
	 *                             Publisher::partners()), transcript, speakers (see
	 *                             Publisher::speakers()); `text` if breaking news came out before
	 *                             its media, see is_text(); `videos` for own videos, see
	 *                             Publisher::videos().
	 */
	public static function get( int $post_id ): array {
		$data = get_post_meta( $post_id, PostType::RECORD, true );
		return is_array( $data ) && ! empty( $data['episode_id'] ) && ( ! empty( $data['media']['attachment_id'] ) || self::is_text( $data ) ) ? $data : array();
	}

	/**
	 * Whether an episode was published as text and has no media yet.
	 *
	 * @param array<string,mixed> $record Result of get().
	 */
	public static function is_text( array $record ): bool {
		return ! empty( $record['text'] ) && empty( $record['media']['attachment_id'] );
	}

	/**
	 * Whether the approval behind the record still stands and the media exist, if it is no text.
	 *
	 * @param array<string,mixed> $record Result of get().
	 */
	public static function is_current( array $record ): bool {
		if ( ! $record ) {
			return false;
		}
		$row = Episodes::get( (int) $record['episode_id'] );
		return $row && Status::APPROVED === $row['status'] && $row['script_hash'] === $record['script_hash']
			&& ( self::is_text( $record ) || (string) wp_get_attachment_url( (int) $record['media']['attachment_id'] ) !== '' );
	}

	/**
	 * The disclosure of the episode.
	 *
	 * @param array<string,mixed> $record Result of get(), or the one of a reel (see Playlist).
	 * @return array<string,mixed> Result of Label::for().
	 */
	public static function disclosure( array $record ): array {
		// The words for episodes speak of voice and presenters, which a text does not have.
		$kind = self::is_text( $record ) ? Label::KIND_POST : Label::KIND_EPISODE;
		return Label::for(
			'reel' === ( $record['kind'] ?? '' ) ? Label::KIND_REEL : $kind,
			array(
				'language'      => (string) ( $record['language'] ?? '' ),
				'auto_approved' => ! empty( $record['auto_approved'] ),
			)
		);
	}
}

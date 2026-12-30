<?php
/**
 * Stores a result exactly once.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Episode;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Episode\Playlist;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;

defined( 'ABSPATH' ) || exit;

/**
 * The one way into the media library, for fetched and for uploaded results. A lock per
 * episode keeps the upload route and the runner apart.
 */
final class Delivery {

	private const LOCK_STALE = 3600;

	/**
	 * Stores the result of the current approval and marks the state as done. The caller
	 * has checked that the episode is still releasable.
	 *
	 * @param Result $result     Result; its files are consumed.
	 * @param int    $episode_id Episode.
	 * @param string $key        Approval the result was made for, see State::key().
	 * @return bool False if the result is not needed (any more) or another one is being stored.
	 * @throws RenderException|\Autonewshost\Disclosure\MissingDisclosure If it must not be stored.
	 */
	public static function accept( Result $result, int $episode_id, string $key ): bool {
		return self::locked(
			$result,
			$episode_id,
			static function () use ( $result, $episode_id, $key ): bool {
				$state = State::read( $episode_id );
				$media = State::DONE === ( $state['status'] ?? '' ) ? null : self::store( $result, $episode_id, $key, $state );
				if ( ! $media ) {
					self::discard( $result );
					return false;
				}
				/**
				 * Fires when the media of an episode are in the library.
				 *
				 * @param int                 $episode_id Episode.
				 * @param array<string,mixed> $media      attachment_id, subtitles_id, checksum, mime, bytes.
				 */
				do_action( 'anh_episode_rendered', $episode_id, $media );
				return true;
			}
		);
	}

	/**
	 * Exchanges the media of a finished episode for a better version of the same words and
	 * times: here, in its post and for everything that is sent later. What was sent already
	 * stays as it is, and nothing is sent again. The old files stay in the library, as messages
	 * may link to them.
	 *
	 * @param Result $result     Result; its files are consumed.
	 * @param int    $episode_id Episode.
	 * @param string $key        Approval the result was made for, see State::key().
	 * @return bool False if the episode is not finished (any more).
	 * @throws RenderException|\Autonewshost\Disclosure\MissingDisclosure If it must not be stored.
	 */
	public static function replace( Result $result, int $episode_id, string $key ): bool {
		return self::locked(
			$result,
			$episode_id,
			static function () use ( $result, $episode_id, $key ): bool {
				$state = State::read( $episode_id );
				$media = State::DONE === ( $state['status'] ?? '' ) ? self::store( $result, $episode_id, $key, $state ) : null;
				if ( ! $media ) {
					self::discard( $result );
					return false;
				}
				$post_id = (int) Episodes::get( $episode_id )['post_id'];
				$record  = $post_id ? Record::get( $post_id ) : array();
				if ( $record && get_post_meta( $post_id, PostType::KEY, true ) === $key ) {
					// Only the files: the times of chapters and speakers are the same.
					update_post_meta( $post_id, PostType::RECORD, wp_slash( array( 'media' => $media ) + $record ) );
					clean_post_cache( $post_id );
					Playlist::flush();
				}
				/**
				 * Fires when the media of a finished episode were exchanged.
				 *
				 * @param int                 $episode_id Episode.
				 * @param array<string,mixed> $media      attachment_id, subtitles_id, checksum, mime, bytes.
				 */
				do_action( 'anh_episode_media_replaced', $episode_id, $media );
				return true;
			}
		);
	}

	/**
	 * Does something while nobody else stores media of the episode.
	 *
	 * @param Result           $result     Result, removed if somebody else does.
	 * @param int              $episode_id Episode.
	 * @param \Closure():bool $work       Work.
	 */
	private static function locked( Result $result, int $episode_id, \Closure $work ): bool {
		$lock = 'anh_ep_store_' . $episode_id;
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( time() - (int) get_option( $lock, 0 ) < self::LOCK_STALE ) {
				self::discard( $result );
				return false;
			}
			update_option( $lock, time(), false );
		}
		try {
			return $work();
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * Puts a result into the library and notes it.
	 *
	 * @param Result              $result     Result.
	 * @param int                 $episode_id Episode.
	 * @param string              $key        Approval.
	 * @param array<string,mixed> $state      Render state.
	 * @return array<string,mixed>|null Result of Media::store(), null if the approval is another one.
	 */
	private static function store( Result $result, int $episode_id, string $key, array $state ): ?array {
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		if ( ! $row || ! $episode || ! $episode->script || ( $state['key'] ?? '' ) !== $key ) {
			return null;
		}
		$media = Media::store( $result, $episode, $row['auto_approved'] );
		State::update(
			$episode_id,
			array(
				'status'     => State::DONE,
				'media'      => $media,
				'token_hash' => '',
				'error'      => '',
				'progress'   => 100,
			)
		);
		Episodes::update( $episode_id, array( 'media_ids' => array_values( array_filter( array( $media['attachment_id'], $media['subtitles_id'] ) ) ) ) );
		Log::add( 'episode', $episode_id, 'rendered', Log::VIRTUAL, 0, array( 'renderer' => $state['renderer'] ?? '', 'checksum' => $media['checksum'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		return $media;
	}

	/**
	 * Removes the files of a result that is not stored.
	 *
	 * @param Result $result Result.
	 */
	public static function discard( Result $result ): void {
		if ( $result->attachment_id ) {
			// Never the media that are already in use.
			if ( ! get_post_meta( $result->attachment_id, '_anh_episode_id', true ) ) {
				wp_delete_attachment( $result->attachment_id, true );
			}
		} elseif ( is_file( $result->path ) ) {
			wp_delete_file( $result->path );
		}
	}
}

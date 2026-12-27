<?php
/**
 * Takes the files of withdrawn episodes off the web.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Data\Log;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;

defined( 'ABSPATH' ) || exit;

/**
 * When an episode stops being public, its files get new, unguessable names (the old
 * addresses stop working) and become private (WordPress does not list them any more).
 * Nothing is deleted. Publishing the episode again makes the files it shows public again.
 */
final class Withdrawal {

	/**
	 * Marks a file that could not be renamed yet.
	 */
	private const PENDING = '_anh_withdraw_failed';

	/**
	 * Action `transition_post_status`.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Old status.
	 * @param \WP_Post $post   Post.
	 */
	public static function on_transition( $status, $old, $post ): void {
		if ( PostType::NAME !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $old && 'publish' !== $status ) {
			self::withdraw( (int) $post->ID );
		} elseif ( 'publish' === $status && 'publish' === get_post_status( $post->ID ) ) {
			// The status is read again: the publication lock may just have taken it back.
			foreach ( self::shown( (int) $post->ID ) as $file ) {
				delete_post_meta( $file, self::PENDING );
				self::set_status( $file, 'inherit' );
			}
		}
	}

	/**
	 * Action `before_delete_post`: a published episode is removed for good.
	 *
	 * @param int $post_id Post.
	 */
	public static function on_delete( $post_id ): void {
		if ( PostType::NAME === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
			self::withdraw( (int) $post_id );
		}
	}

	/**
	 * Hides all files of the episode behind a post.
	 *
	 * @param int $post_id Episode post.
	 */
	public static function withdraw( int $post_id ): void {
		$episode_id = (int) ( Record::get( $post_id )['episode_id'] ?? 0 );
		if ( $episode_id ) {
			self::hide_episode( $episode_id );
		}
	}

	/**
	 * Hides all files of an episode. Also for episodes without a post, or with a draft only:
	 * their files are listed and reachable all the same. Action `anh_episode_unapproved`.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function hide_episode( $episode_id ): void {
		foreach ( self::files( (int) $episode_id ) as $file ) {
			self::hide( $file );
		}
	}

	/**
	 * Tries the files again that could not be renamed.
	 */
	public static function retry(): void {
		$files = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => array( 'inherit', 'private' ),
				'meta_key'    => self::PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $files as $file ) {
			self::hide( $file );
		}
	}

	/**
	 * Every file the plugin has stored for an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return int[] Attachment ids.
	 */
	public static function files( int $episode_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => array( 'inherit', 'private' ),
					'meta_key'    => '_anh_episode_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => (string) $episode_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * Files an episode post shows.
	 *
	 * @param int $post_id Episode post.
	 * @return int[] Attachment ids.
	 */
	public static function shown( int $post_id ): array {
		$media = Record::get( $post_id )['media'] ?? array();
		return array_values( array_filter( array( (int) ( $media['attachment_id'] ?? 0 ), (int) ( $media['subtitles_id'] ?? 0 ) ) ) );
	}

	/**
	 * Renames one file and makes it private.
	 *
	 * @param int $file Attachment.
	 */
	private static function hide( int $file ): void {
		self::set_status( $file, 'private' );
		$path = (string) get_attached_file( $file );
		if ( '' === $path || ! is_file( $path ) ) {
			delete_post_meta( $file, self::PENDING );
			return;
		}
		$ext    = pathinfo( $path, PATHINFO_EXTENSION );
		$target = dirname( $path ) . '/anh-withdrawn-' . strtolower( wp_generate_password( 24, false ) ) . ( $ext ? '.' . $ext : '' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors -- same folder; a failure is handled.
		if ( @rename( $path, $target ) ) {
			update_attached_file( $file, $target );
			delete_post_meta( $file, self::PENDING );
			return;
		}
		update_post_meta( $file, self::PENDING, '1' );
		Log::add( 'attachment', $file, 'withdraw_failed', Log::VIRTUAL );
	}

	/**
	 * Sets the status of an attachment.
	 *
	 * @param int    $file   Attachment.
	 * @param string $status "inherit" or "private".
	 */
	private static function set_status( int $file, string $status ): void {
		if ( get_post_field( 'post_status', $file ) !== $status ) {
			wp_update_post(
				array(
					'ID'          => $file,
					'post_status' => $status,
				)
			);
		}
	}
}

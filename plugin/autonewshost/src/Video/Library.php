<?php
/**
 * The own videos of the newsrooms, and what other parts of the plugin may ask about them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

defined( 'ABSPATH' ) || exit;

/**
 * One post per video, its texts, newsroom and versions in meta entries. A new
 * file is a new version; each version has its own source, rights, subtitles and approval. The
 * newest one is the current one.
 *
 * For shows and episodes: usable() gives a version that may be used now, or the reason why not,
 * and the filter `anh_video_uses` tells where a video is used, so that nothing is deleted there.
 */
final class Library {

	public const META     = '_anh_video';
	public const NEWSROOM = '_anh_video_newsroom';
	public const TEXTS    = '_anh_video_texts';

	public const FRESH    = 'new';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';

	/**
	 * Error codes of usable().
	 */
	public const MISSING    = 'anh_video_missing';
	public const FOREIGN    = 'anh_video_foreign';
	public const UNAPPROVED = 'anh_video_unapproved';
	public const DECLINED   = 'anh_video_rejected';
	public const NO_FILE    = 'anh_video_no_file';

	private const ORPHAN_AGE = 2 * DAY_IN_SECONDS;

	/**
	 * A version that may be used in a newsroom now.
	 *
	 * @param int      $id       Video.
	 * @param int      $newsroom Newsroom of the show.
	 * @param int|null $version  Version, null for the current one.
	 * @return array{id:int,newsroom_id:int,version:int,title:string,description:string,source:string,rights:string,path:string,type:string,mime:string,bytes:int,hash:string,seconds:float,width:int,height:int,rate:float|null,sound:bool,subtitles:array{language:string,path:string}|null}|\WP_Error Error codes are the constants above; the message is for people.
	 */
	public static function usable( int $id, int $newsroom, ?int $version = null ) {
		$video = self::get( $id );
		$entry = $video ? $video['versions'][ $version ?? $video['current'] ] ?? null : null;
		if ( ! $entry ) {
			return new \WP_Error( self::MISSING, __( 'The video does not exist any more.', 'autonewshost' ) );
		}
		if ( $newsroom !== $video['newsroom_id'] ) {
			return new \WP_Error( self::FOREIGN, __( 'The video belongs to another newsroom.', 'autonewshost' ) );
		}
		if ( self::REJECTED === $entry['state'] ) {
			/* translators: %s: title of a video. */
			return new \WP_Error( self::DECLINED, sprintf( __( 'The video “%s” was rejected.', 'autonewshost' ), $video['title'] ) );
		}
		if ( self::APPROVED !== $entry['state'] ) {
			/* translators: %s: title of a video. */
			return new \WP_Error( self::UNAPPROVED, sprintf( __( 'The video “%s” is not approved yet.', 'autonewshost' ), $video['title'] ) );
		}
		$path = Folder::path( $entry['file'] );
		if ( '' === $path || (int) filesize( $path ) !== $entry['bytes'] ) {
			/* translators: %s: title of a video. */
			return new \WP_Error( self::NO_FILE, sprintf( __( 'The file of the video “%s” is missing or was changed on the server.', 'autonewshost' ), $video['title'] ) );
		}
		$subtitles = $entry['subtitles'] ? Folder::path( $entry['subtitles']['file'] ) : '';
		return array(
			'id'          => $id,
			'newsroom_id' => $video['newsroom_id'],
			'version'     => $entry['version'],
			'title'       => $video['title'],
			'description' => $video['description'],
			'source'      => $entry['source'],
			'rights'      => $entry['rights'],
			'path'        => $path,
			'type'        => $entry['type'],
			'mime'        => $entry['mime'],
			'bytes'       => $entry['bytes'],
			'hash'        => $entry['hash'],
			'seconds'     => $entry['seconds'],
			'width'       => $entry['width'],
			'height'      => $entry['height'],
			'rate'        => $entry['rate'],
			'sound'       => '' !== $entry['sound'],
			'subtitles'   => '' === $subtitles ? null : array(
				'language' => $entry['subtitles']['language'],
				'path'     => $subtitles,
			),
		);
	}

	/**
	 * Shows and open episodes that use a video.
	 *
	 * @param int $id Video.
	 * @return array<int,array{type:string,id:int,title:string,version:int|null}>
	 */
	public static function uses( int $id ): array {
		/**
		 * Filters where an own video is used. A part of the plugin that uses videos adds its
		 * shows and its episodes that are not finished yet. As long as there is an entry, the
		 * video cannot be deleted; a version an entry names is kept, even if a newer one is approved.
		 *
		 * @param array<int,array{type:string,id:int,title:string,version:int|null}> $uses `type`
		 *        is "show" or "episode", `version` null for whichever is current.
		 * @param int                                                                $id   Video.
		 */
		$uses = array();
		foreach ( (array) apply_filters( 'anh_video_uses', array(), $id ) as $use ) {
			if ( is_array( $use ) ) {
				$uses[] = array(
					'type'    => 'episode' === ( $use['type'] ?? '' ) ? 'episode' : 'show',
					'id'      => (int) ( $use['id'] ?? 0 ),
					'title'   => (string) ( $use['title'] ?? '' ),
					'version' => isset( $use['version'] ) ? (int) $use['version'] : null,
				);
			}
		}
		return $uses;
	}

	/**
	 * One video with all its versions.
	 *
	 * @param int $id Post id.
	 * @return array{id:int,newsroom_id:int,title:string,description:string,current:int,versions:array<int,array<string,mixed>>}|null Null if there is none.
	 */
	public static function get( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || PostType::NAME !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$versions = self::versions( $id );
		$texts    = (array) get_post_meta( $id, self::TEXTS, true );
		return $versions ? array(
			'id'          => $id,
			'newsroom_id' => (int) get_post_meta( $id, self::NEWSROOM, true ),
			'title'       => (string) ( $texts['title'] ?? $post->post_title ),
			'description' => (string) ( $texts['description'] ?? '' ),
			'current'     => (int) max( array_keys( $versions ) ),
			'versions'    => $versions,
		) : null;
	}

	/**
	 * All videos of a newsroom, newest first.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array<int,array<string,mixed>> As get().
	 */
	public static function of_newsroom( int $newsroom ): array {
		return array_values( array_filter( array_map( array( self::class, 'get' ), self::ids( $newsroom ) ) ) );
	}

	/**
	 * Post ids, newest first.
	 *
	 * @param int $newsroom Newsroom, 0 for all.
	 * @return int[]
	 */
	private static function ids( int $newsroom ): array {
		$query = array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'DESC',
			'fields'      => 'ids',
		);
		if ( $newsroom ) {
			$query['meta_key']   = self::NEWSROOM; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few videos.
			$query['meta_value'] = (string) $newsroom; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- few videos.
		}
		return array_map( 'intval', get_posts( $query ) );
	}

	/**
	 * Creates a video with its first version.
	 *
	 * @param int                 $newsroom    Newsroom.
	 * @param string              $title       Title.
	 * @param string              $description Description.
	 * @param int                 $author      User.
	 * @param array<string,mixed> $entry       Version without number.
	 * @return int Post id, 0 on error.
	 */
	public static function create( int $newsroom, string $title, string $description, int $author, array $entry ): int {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_author' => $author,
					'meta_input'  => array(
						self::NEWSROOM => $newsroom,
						self::TEXTS    => array(
							'title'       => $title,
							'description' => $description,
						),
						self::META     => array( 1 => array( 'version' => 1 ) + $entry ),
					),
				)
			)
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Changes title and description. They are also kept in a meta entry, because WordPress
	 * rewrites characters such as "&" in the title of a post.
	 *
	 * @param int    $id          Video.
	 * @param string $title       Title.
	 * @param string $description Description.
	 */
	public static function rename( int $id, string $title, string $description ): void {
		update_post_meta(
			$id,
			self::TEXTS,
			wp_slash(
				array(
					'title'       => $title,
					'description' => $description,
				)
			)
		);
		wp_update_post(
			wp_slash(
				array(
					'ID'         => $id,
					'post_title' => $title,
				)
			)
		);
	}

	/**
	 * Changes the versions of a video. If another request was faster, the change is made again on
	 * the new state, so that no version and no decision is lost.
	 *
	 * @param int      $id     Video.
	 * @param \Closure $change Gets the versions by number and returns the new ones, or an error.
	 * @return array<int,array<string,mixed>>|\WP_Error The new versions.
	 */
	public static function change( int $id, \Closure $change ) {
		for ( $try = 0; $try < 5; $try++ ) {
			$old = self::versions( $id );
			$new = $old ? $change( $old ) : new \WP_Error( self::MISSING, __( 'The video does not exist any more.', 'autonewshost' ) );
			if ( is_wp_error( $new ) || $new === $old ) {
				return $new;
			}
			// Writes only where the old value still stands.
			if ( update_post_meta( $id, self::META, wp_slash( $new ), $old ) ) {
				return $new;
			}
			wp_cache_delete( $id, 'post_meta' );
		}
		return new \WP_Error( 'anh_approval_stale', __( 'Somebody else has just changed this video. Look at it again.', 'autonewshost' ) );
	}

	/**
	 * Removes versions nobody needs: older ones that no open episode uses, except the last
	 * approved one as long as no newer one is approved.
	 *
	 * @param int $id Video.
	 */
	public static function prune( int $id ): void {
		$used    = array_column( self::uses( $id ), 'version' );
		$removed = array();
		$done    = self::change(
			$id,
			static function ( array $versions ) use ( $used, &$removed ): array {
				$removed  = array();
				$approved = array_keys( array_filter( $versions, static fn( array $entry ): bool => self::APPROVED === $entry['state'] ) );
				$keep     = array_merge( array( max( array_keys( $versions ) ) ), $approved ? array( max( $approved ) ) : array(), $used );
				foreach ( $versions as $number => $entry ) {
					if ( ! in_array( $number, $keep, true ) ) {
						$removed[] = $entry;
						unset( $versions[ $number ] );
					}
				}
				return $versions;
			}
		);
		if ( ! is_wp_error( $done ) ) {
			array_map( array( self::class, 'remove_files' ), $removed );
		}
	}

	/**
	 * Daily: removes old versions whose episodes are finished, and files that belong to no video,
	 * for example after a request that was cut off.
	 */
	public static function clean(): void {
		$known = array();
		foreach ( self::ids( 0 ) as $id ) {
			self::prune( $id );
			foreach ( self::versions( $id ) as $entry ) {
				$known[] = $entry['file'];
				$known[] = $entry['subtitles']['file'] ?? '';
			}
		}
		array_map( array( Folder::class, 'remove' ), array_diff( Folder::older_than( time() - self::ORPHAN_AGE ), $known ) );
	}

	/**
	 * Removes the files when a video is deleted, by whatever way, and the videos of a newsroom
	 * that is deleted.
	 *
	 * @param int $id Post that is being deleted.
	 */
	public static function on_delete( $id ): void {
		$type = get_post_type( (int) $id );
		if ( PostType::NAME === $type ) {
			array_map( array( self::class, 'remove_files' ), self::versions( (int) $id ) );
		} elseif ( \Autonewshost\Newsroom\PostTypes::NEWSROOM === $type ) {
			foreach ( self::ids( (int) $id ) as $video ) {
				wp_delete_post( $video, true );
			}
		}
	}

	/**
	 * Removes the files of a version.
	 *
	 * @param array<string,mixed> $entry Version.
	 */
	public static function remove_files( array $entry ): void {
		Folder::remove( (string) $entry['file'] );
		Folder::remove( (string) ( $entry['subtitles']['file'] ?? '' ) );
	}

	/**
	 * What an approval refers to: the file, its source, its rights and its subtitles. Whoever
	 * decides sends it back, so that nobody approves something other than what they have seen.
	 *
	 * @param array<string,mixed> $entry Version.
	 */
	public static function seal( array $entry ): string {
		return hash( 'sha256', (string) wp_json_encode( array( $entry['version'], $entry['hash'], $entry['source'], $entry['rights'], $entry['subtitles'] ) ) );
	}

	/**
	 * Stored versions by number.
	 *
	 * @param int $id Video.
	 * @return array<int,array<string,mixed>>
	 */
	private static function versions( int $id ): array {
		$stored = get_post_meta( $id, self::META, true );
		return is_array( $stored ) ? $stored : array();
	}
}

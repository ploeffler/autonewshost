<?php
/**
 * Puts a rendered reel into the media library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Approval\Episode;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Render\Core\Bundle;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Only an upright MP4 of 15 to 60 seconds with the disclosure of a reel is taken. The
 * files carry `_anh_episode_id` like all media of an episode, so withdrawal, cleanup and
 * uninstall treat them the same way.
 */
final class Storage {

	public const EVENT_META = '_anh_reel_event_id';

	public const MIN_SECONDS = 15;
	public const MAX_SECONDS = 60;

	/**
	 * Takes a result over. Its files are consumed, also on failure.
	 *
	 * @param Result    $result  Result of a renderer.
	 * @param Episode   $episode Episode.
	 * @param RenderJob $job     Job of the reel.
	 * @return array{attachment_id:int,subtitles_id:int,checksum:string}
	 * @throws RenderException|MissingDisclosure If it must not be stored.
	 */
	public static function store( Result $result, Episode $episode, RenderJob $job ): array {
		Media::load_admin();
		$path     = $result->attachment_id ? (string) get_attached_file( $result->attachment_id ) : $result->path;
		$filename = $result->attachment_id ? basename( $path ) : $result->filename;
		$inner    = null;
		try {
			if ( ! is_file( $path ) ) {
				throw new RenderException( 'The result does not exist.' );
			}
			if ( 'zip' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
				$inner = Bundle::open( $path, Media::max_bytes() );
			}
			$use      = $inner ?? $result;
			$file     = $inner ? $inner->path : $path;
			$filename = $inner ? $inner->filename : $filename;
			clearstatcache( true, $file );
			$size = (int) filesize( $file );
			if ( $size < 1 || $size > Media::max_bytes() ) {
				throw new RenderException( 'The result is empty or larger than allowed.' );
			}
			$type = wp_check_filetype_and_ext( $file, 'reel.' . strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ), array( 'mp4' => 'video/mp4' ) );
			if ( 'video/mp4' !== $type['type'] ) {
				throw new RenderException( 'A reel has to be an MP4 video.' );
			}
			self::check_disclosure( $use, $job );

			$checksum = (string) hash_file( 'sha256', $file );
			$name     = 'anh-reel-' . $episode->id . '-' . strtolower( wp_generate_password( 12, false ) );
			$meta     = $job->disclosure['metadata'] + array(
				'_anh_episode_id'  => $episode->id,
				'_anh_script_hash' => $episode->script_hash,
				self::EVENT_META   => $job->segments[0]['event_id'],
			);
			// A copy, because the source file is removed below in every case.
			$copy = wp_tempnam( $name . '.mp4' );
			if ( ! copy( $file, $copy ) ) {
				wp_delete_file( $copy );
				throw new RenderException( 'The result cannot be copied.' );
			}
			$id = self::insert( $copy, $name . '.mp4', $job, $meta + array( '_anh_checksum' => $checksum ) );
			try {
				self::check_shape( $id );
				$subtitles_id = 0;
				if ( '' !== $use->subtitles ) {
					$ext = str_starts_with( ltrim( $use->subtitles, "\xEF\xBB\xBF \r\n" ), 'WEBVTT' ) ? 'vtt' : 'srt';
					$tmp = wp_tempnam( $name . '.' . $ext );
					file_put_contents( $tmp, $use->subtitles ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- temporary file.
					$subtitles_id = self::insert( $tmp, $name . '.' . $ext, $job, $meta );
				}
			} catch ( RenderException $error ) {
				wp_delete_attachment( $id, true );
				throw $error;
			}
			return array(
				'attachment_id' => $id,
				'subtitles_id'  => $subtitles_id,
				'checksum'      => $checksum,
			);
		} finally {
			if ( $inner && is_file( $inner->path ) ) {
				wp_delete_file( $inner->path );
			}
			if ( $result->attachment_id ) {
				wp_delete_attachment( $result->attachment_id, true );
			} elseif ( is_file( $result->path ) ) {
				wp_delete_file( $result->path );
			}
		}
	}

	/**
	 * The renderer has to state the disclosure of the job, and the gate checks the rest.
	 *
	 * @param Result    $result Result.
	 * @param RenderJob $job    Job.
	 * @throws MissingDisclosure If it is missing.
	 */
	private static function check_disclosure( Result $result, RenderJob $job ): void {
		$label = $job->disclosure;
		// JSON does not keep the order of keys.
		if ( null === $result->disclosure || $result->disclosure != $label ) { // phpcs:ignore Universal.Operators.StrictComparisons
			throw new MissingDisclosure( 'The renderer did not put the required AI disclosure into the video.' );
		}
		Gate::assert(
			array(
				'disclosure'    => $label,
				'auto_approved' => $label['auto_approved'],
				'spoken'        => $job->segments[0]['text'],
				'description'   => $label['description'],
				'metadata'      => $label['metadata'],
			)
		);
	}

	/**
	 * Format and length, as far as WordPress can read them from the file.
	 *
	 * @param int $id Attachment.
	 * @throws RenderException If it is no reel.
	 */
	private static function check_shape( int $id ): void {
		$data   = (array) wp_get_attachment_metadata( $id );
		$width  = (int) ( $data['width'] ?? 0 );
		$height = (int) ( $data['height'] ?? 0 );
		$length = (int) ( $data['length'] ?? 0 );
		if ( $width && $height && $width >= $height ) {
			throw new RenderException( 'The video is not in portrait format.' );
		}
		// WordPress rounds to whole seconds.
		if ( $length && ( $length < self::MIN_SECONDS || $length > self::MAX_SECONDS + 1 ) ) {
			throw new RenderException( 'The video is not 15 to 60 seconds long.' );
		}
	}

	/**
	 * Moves a temporary file into the library.
	 *
	 * @param string              $path Temporary file.
	 * @param string              $name File name.
	 * @param RenderJob           $job  Job.
	 * @param array<string,mixed> $meta Post meta.
	 * @return int Attachment id.
	 * @throws RenderException If WordPress refuses the file.
	 */
	private static function insert( string $path, string $name, RenderJob $job, array $meta ): int {
		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $path,
			),
			0,
			null,
			wp_slash(
				array(
					'post_content' => $job->disclosure['description'],
					'post_excerpt' => $job->disclosure['short'],
				)
			)
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $path );
			throw new RenderException( 'The file could not be stored.' );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return (int) $id;
	}
}

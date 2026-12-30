<?php
/**
 * Delivery as ZIP file.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * A bundle holds at the top level: media.{mp3,m4a,wav,ogg,mp4,webm}, optionally
 * subtitles.vtt or subtitles.srt, and result.json with the key "disclosure" (unchanged
 * from job.json), for an episode with own videos also "videos" (see OwnVideos::shown()). Only these names are read, so paths in the archive cannot do harm.
 */
final class Bundle {

	private const MAX_JSON = 1048576;

	/**
	 * Unpacks into a Result whose media is a temporary file.
	 *
	 * @param string $path      ZIP file.
	 * @param int    $max_bytes Largest media file.
	 * @return Result
	 * @throws RenderException If the bundle is incomplete or too large.
	 */
	public static function open( string $path, int $max_bytes ): Result {
		if ( ! class_exists( \ZipArchive::class ) ) {
			throw new RenderException( 'This server cannot open ZIP files.' );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			throw new RenderException( 'The bundle is not a readable ZIP file.' );
		}
		try {
			$info = json_decode( self::read( $zip, 'result.json', self::MAX_JSON ), true );
			if ( ! is_array( $info ) || ! is_array( $info['disclosure'] ?? null ) ) {
				throw new RenderException( 'result.json with the disclosure is missing in the bundle.' );
			}
			$subtitles = self::read( $zip, 'subtitles.vtt', Media::MAX_SUBTITLE_BYTES );
			if ( '' === $subtitles ) {
				$subtitles = self::read( $zip, 'subtitles.srt', Media::MAX_SUBTITLE_BYTES );
			}
			foreach ( array_keys( Media::TYPES ) as $ext ) {
				$name = 'media.' . $ext;
				if ( false !== $zip->locateName( $name ) ) {
					return Result::file( self::extract( $zip, $name, $max_bytes ), $name, $subtitles, $info['disclosure'], is_array( $info['videos'] ?? null ) ? $info['videos'] : array() );
				}
			}
			throw new RenderException( 'The bundle has no media file.' );
		} finally {
			$zip->close();
		}
	}

	/**
	 * Content of a small entry, empty if there is none.
	 *
	 * @param \ZipArchive $zip  Archive.
	 * @param string      $name Entry.
	 * @param int         $max  Largest size.
	 * @throws RenderException If it is too large.
	 */
	private static function read( \ZipArchive $zip, string $name, int $max ): string {
		$stat = $zip->statName( $name );
		if ( false === $stat ) {
			return '';
		}
		if ( $stat['size'] > $max ) {
			throw new RenderException( 'A file in the bundle is too large.' );
		}
		return (string) $zip->getFromName( $name, $max );
	}

	/**
	 * Copies the media entry to a temporary file, never more than the limit.
	 *
	 * @param \ZipArchive $zip  Archive.
	 * @param string      $name Entry.
	 * @param int         $max  Largest size.
	 * @throws RenderException If it is too large or cannot be read.
	 */
	private static function extract( \ZipArchive $zip, string $name, int $max ): string {
		$stat = $zip->statName( $name );
		if ( false === $stat || $stat['size'] > $max ) {
			throw new RenderException( 'The media file is too large.' );
		}
		Media::load_admin();
		$target = wp_tempnam( $name );
		$in     = $zip->getStream( $name );
		// phpcs:disable WordPress.WP.AlternativeFunctions -- streaming a large local file.
		$out    = $in ? fopen( $target, 'wb' ) : false;
		$copied = $out ? stream_copy_to_stream( $in, $out, $max + 1 ) : false;
		if ( $out ) {
			fclose( $out );
		}
		if ( $in ) {
			fclose( $in );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( false === $copied || $copied > $max ) {
			wp_delete_file( $target );
			throw new RenderException( 'The media file could not be unpacked.' );
		}
		return $target;
	}
}

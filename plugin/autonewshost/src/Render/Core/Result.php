<?php
/**
 * What a renderer delivers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One file per job. It is either a media file or a ZIP bundle (see Bundle).
 *
 * For a plain media file the renderer states the disclosure it has put into it (normally
 * RenderJob::$disclosure, unchanged); a bundle states it in its result.json.
 */
final class Result {

	/**
	 * Constructor, use file() or attachment().
	 *
	 * @param string                   $path          Local file, empty for an attachment. The core deletes it.
	 * @param int                      $attachment_id Attachment already in the media library. The core takes it over.
	 * @param string                   $filename      Name with the ending that tells the type.
	 * @param string                   $subtitles     Content of a VTT or SRT file, empty if none.
	 * @param array<string,mixed>|null $disclosure    Disclosure in the media.
	 * @param array<int,array<string,mixed>> $videos What became of the own videos, see OwnVideos::shown() and left_out().
	 */
	private function __construct(
		public readonly string $path,
		public readonly int $attachment_id,
		public readonly string $filename,
		public readonly string $subtitles,
		public readonly ?array $disclosure,
		public readonly array $videos = array()
	) {}

	/**
	 * A local file.
	 *
	 * @param string                   $path       File; the core deletes it.
	 * @param string                   $filename   E.g. "episode.mp4" or "bundle.zip".
	 * @param string                   $subtitles  VTT or SRT content.
	 * @param array<string,mixed>|null $disclosure Disclosure in the media.
	 * @param array<int,array<string,mixed>> $videos What became of the own videos.
	 */
	public static function file( string $path, string $filename, string $subtitles = '', ?array $disclosure = null, array $videos = array() ): self {
		return new self( $path, 0, $filename, $subtitles, $disclosure, $videos );
	}

	/**
	 * A file that is already in the media library, e.g. from a Factchecker job.
	 *
	 * @param int                      $attachment_id Attachment.
	 * @param string                   $subtitles     VTT or SRT content.
	 * @param array<string,mixed>|null $disclosure    Disclosure in the media.
	 */
	public static function attachment( int $attachment_id, string $subtitles = '', ?array $disclosure = null ): self {
		return new self( '', $attachment_id, '', $subtitles, $disclosure );
	}
}

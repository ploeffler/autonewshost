<?php
/**
 * Puts results into the media library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Episode;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;

defined( 'ABSPATH' ) || exit;

/**
 * Checks size, type and disclosure, then creates the attachments. Nothing reaches the
 * library without passing Disclosure\Gate::assert().
 */
final class Media {

	/**
	 * Accepted media files by ending.
	 */
	public const TYPES = array(
		'mp3'  => 'audio/mpeg',
		'm4a'  => 'audio/mp4',
		'wav'  => 'audio/wav',
		'ogg'  => 'audio/ogg',
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
	);

	public const DEFAULT_MAX_BYTES  = 524288000; // 500 MB.
	public const MAX_SUBTITLE_BYTES = 2097152;

	/**
	 * Largest accepted file.
	 */
	public static function max_bytes(): int {
		/**
		 * Filters the largest accepted result file in bytes.
		 *
		 * @param int $bytes Default 500 MB.
		 */
		return max( 1, (int) apply_filters( 'anh_render_max_bytes', self::DEFAULT_MAX_BYTES ) );
	}

	/**
	 * Takes a result over. The files of the result are consumed, also on failure.
	 *
	 * @param Result  $result  Result of a renderer or upload.
	 * @param Episode $episode Approved episode with script.
	 * @param bool    $auto    Whether no person approved it.
	 * @return array{attachment_id:int,subtitles_id:int,checksum:string,mime:string,bytes:int,videos?:array<int,array<string,mixed>>}
	 * @throws RenderException|MissingDisclosure If the result must not be stored.
	 */
	public static function store( Result $result, Episode $episode, bool $auto ): array {
		self::load_admin();
		$path     = $result->path;
		$filename = $result->filename;
		if ( $result->attachment_id ) {
			$path     = (string) get_attached_file( $result->attachment_id );
			$filename = basename( $path );
			if ( 'attachment' !== get_post_type( $result->attachment_id ) || ! is_file( $path ) ) {
				throw new RenderException( 'The attachment of the result does not exist.' );
			}
		}
		$inner = null;
		$keep  = false;
		try {
			if ( 'zip' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
				$inner = Bundle::open( $path, self::max_bytes() );
			}
			$use      = $inner ?? $result;
			$file     = $inner ? $inner->path : $path;
			$ext      = strtolower( pathinfo( $inner ? $inner->filename : $filename, PATHINFO_EXTENSION ) );
			$checked  = self::check( $file, $ext );
			$label    = self::disclosure( $use, $episode, $auto );
			$videos   = OwnVideos::checked( $use->videos, $episode->script->segments );
			$checksum = (string) hash_file( 'sha256', $file );
			$name     = 'anh-episode-' . $episode->id . '-' . strtolower( wp_generate_password( 12, false ) );
			$meta     = $label['metadata'] + array(
				'_anh_episode_id'  => $episode->id,
				'_anh_script_hash' => $episode->script_hash,
			);

			if ( $result->attachment_id && ! $inner ) {
				$id = $result->attachment_id;
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $label['description'],
							'post_excerpt' => $label['short'],
						)
					)
				);
				self::set_meta( $id, $meta + array( '_anh_checksum' => $checksum ) );
				$keep = true;
			} else {
				$id = self::insert( $file, $name . '.' . $ext, $checked['mime'], $label, $meta + array( '_anh_checksum' => $checksum ) );
			}

			$subtitles_id = 0;
			if ( '' !== $use->subtitles ) {
				$sub = str_starts_with( ltrim( $use->subtitles, "\xEF\xBB\xBF \r\n" ), 'WEBVTT' ) ? 'vtt' : 'srt';
				$tmp = wp_tempnam( $name . '.' . $sub );
				file_put_contents( $tmp, $use->subtitles ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- temporary file.
				try {
					$subtitles_id = self::insert( $tmp, $name . '.' . $sub, 'vtt' === $sub ? 'text/vtt' : 'text/plain', $label, $meta );
				} catch ( RenderException $error ) {
					if ( ! $keep ) {
						wp_delete_attachment( $id, true );
					}
					$keep = false;
					throw $error;
				} finally {
					wp_delete_file( $tmp );
				}
			}
			return array(
				'attachment_id' => $id,
				'subtitles_id'  => $subtitles_id,
				'checksum'      => $checksum,
				'mime'          => $checked['mime'],
				'bytes'         => $checked['bytes'],
			) + ( $videos ? array( 'videos' => $videos ) : array() );
		} finally {
			if ( $inner && is_file( $inner->path ) ) {
				wp_delete_file( $inner->path );
			}
			if ( $result->attachment_id ) {
				// A bundle or a rejected file must not stay public.
				if ( ! $keep ) {
					wp_delete_attachment( $result->attachment_id, true );
				}
			} elseif ( is_file( $result->path ) ) {
				wp_delete_file( $result->path );
			}
		}
	}

	/**
	 * Loads the functions for files and uploads, which REST and cron requests lack.
	 */
	public static function load_admin(): void {
		if ( ! function_exists( 'wp_handle_sideload' ) || ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
	}

	/**
	 * Size, ending and content of a media file.
	 *
	 * @param string $path File.
	 * @param string $ext  Ending.
	 * @return array{mime:string,bytes:int}
	 * @throws RenderException If it is not acceptable.
	 */
	private static function check( string $path, string $ext ): array {
		if ( ! isset( self::TYPES[ $ext ] ) ) {
			throw new RenderException( 'This file type is not accepted.' );
		}
		clearstatcache( true, $path );
		$size = is_file( $path ) ? (int) filesize( $path ) : 0;
		if ( $size < 1 || $size > self::max_bytes() ) {
			throw new RenderException( 'The result is empty or larger than allowed.' );
		}
		$found = wp_check_filetype_and_ext( $path, 'media.' . $ext, array( $ext => self::TYPES[ $ext ] ) );
		if ( empty( $found['type'] ) ) {
			throw new RenderException( 'The content does not match the file type.' );
		}
		return array(
			'mime'  => self::TYPES[ $ext ],
			'bytes' => $size,
		);
	}

	/**
	 * The disclosure of this episode, after the gate has seen everything that goes out.
	 *
	 * @param Result  $result  Result with the disclosure of the renderer and the subtitles.
	 * @param Episode $episode Episode.
	 * @param bool    $auto    Whether no person approved it.
	 * @return array<string,mixed> Result of Label::for().
	 * @throws MissingDisclosure If it is missing.
	 */
	private static function disclosure( Result $result, Episode $episode, bool $auto ): array {
		$auto  = $auto || $episode->script->auto_approved;
		$label = Label::for(
			Label::KIND_EPISODE,
			array(
				'language'      => $episode->script->language,
				'auto_approved' => $auto,
			)
		);
		// JSON does not keep the order of keys.
		if ( null === $result->disclosure || $result->disclosure != $label ) { // phpcs:ignore Universal.Operators.StrictComparisons
			throw new MissingDisclosure( 'The renderer did not put the required AI disclosure into the media.' );
		}
		$payload = array(
			'disclosure'    => $label,
			'auto_approved' => $auto,
			'spoken'        => $episode->script->text(),
			'description'   => $label['description'],
			'metadata'      => $label['metadata'],
		);
		if ( '' !== $result->subtitles ) {
			$payload['subtitle'] = self::cue_text( $result->subtitles );
		}
		Gate::assert( $payload );
		return $label;
	}

	/**
	 * Spoken words of a VTT or SRT file, so a sentence split over cues is found.
	 *
	 * @param string $subtitles File content.
	 */
	private static function cue_text( string $subtitles ): string {
		$text = array();
		foreach ( preg_split( '/\R{2,}/', trim( str_replace( "\r\n", "\n", $subtitles ) ) ) as $block ) {
			$lines = preg_split( '/\R/', $block );
			foreach ( $lines as $i => $line ) {
				// Only what follows the timing line of a cue is shown.
				if ( str_contains( $line, '-->' ) ) {
					array_push( $text, ...array_slice( $lines, $i + 1 ) );
					break;
				}
			}
		}
		return (string) preg_replace( '/\s+/u', ' ', implode( ' ', $text ) );
	}

	/**
	 * Moves a temporary file into the library.
	 *
	 * @param string              $path  Temporary file.
	 * @param string              $name  File name.
	 * @param string              $mime  Type.
	 * @param array<string,mixed> $label Disclosure.
	 * @param array<string,mixed> $meta  Post meta.
	 * @return int Attachment id.
	 * @throws RenderException If WordPress refuses the file.
	 */
	private static function insert( string $path, string $name, string $mime, array $label, array $meta ): int {
		// Passed by reference, so it needs a variable.
		$upload = array(
			'name'     => $name,
			'type'     => $mime,
			'tmp_name' => $path,
			'error'    => 0,
			'size'     => (int) filesize( $path ),
		);
		$moved  = wp_handle_sideload(
			$upload,
			array(
				'test_form' => false,
				'mimes'     => array( pathinfo( $name, PATHINFO_EXTENSION ) => $mime ),
			)
		);
		if ( ! is_array( $moved ) || isset( $moved['error'] ) ) {
			throw new RenderException( 'The file could not be stored: ' . (string) ( $moved['error'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		$id = wp_insert_attachment(
			wp_slash(
				array(
					'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
					'post_mime_type' => $mime,
					'post_status'    => 'inherit',
					'post_content'   => $label['description'],
					'post_excerpt'   => $label['short'],
				)
			),
			$moved['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $moved['file'] );
			throw new RenderException( 'The attachment could not be created.' );
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $moved['file'] ) );
		self::set_meta( $id, $meta );
		return (int) $id;
	}

	/**
	 * Stores post meta.
	 *
	 * @param int                 $id   Post.
	 * @param array<string,mixed> $meta Values.
	 */
	private static function set_meta( int $id, array $meta ): void {
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
	}
}

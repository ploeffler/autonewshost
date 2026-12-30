<?php
/**
 * Pictures of a website: check by content, small copies.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

defined( 'ABSPATH' ) || exit;

/**
 * Works in memory and with temporary files; nothing reaches the media library here.
 */
final class Picture {

	/**
	 * Accepted types with the ending of their files.
	 */
	public const TYPES = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
	);

	/**
	 * Longest side of a copy for the list, and for the AI.
	 */
	public const THUMB  = 240;
	public const FOR_AI = 1024;

	private const MAX_PIXELS = 40000000;
	private const MAX_COPY   = 300000;

	/**
	 * Type by content, null for anything but a usable picture.
	 *
	 * @param string $bytes Content.
	 */
	public static function type( string $bytes ): ?string {
		$size = strlen( $bytes ) > 12 ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- broken files are a "no".
		$type = is_array( $size ) ? (string) $size['mime'] : '';
		return isset( self::TYPES[ $type ] ) && $size[0] > 0 && $size[1] > 0 && $size[0] * $size[1] <= self::MAX_PIXELS ? $type : null;
	}

	/**
	 * A temporary file with the content. The caller deletes it.
	 *
	 * @param string $bytes Content.
	 * @return string Path, empty on failure.
	 */
	public static function file( string $bytes ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path = wp_tempnam( 'anh-website' );
		if ( '' !== $path && strlen( $bytes ) !== file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file of this request.
			wp_delete_file( $path );
			return '';
		}
		return $path;
	}

	/**
	 * A copy that is not larger than needed.
	 *
	 * @param string $bytes Content of a picture that passed type().
	 * @param int    $side  Longest side.
	 * @return array{type:string,data:string}|null `data` is base64; null if this server cannot do it.
	 */
	public static function scaled( string $bytes, int $side ): ?array {
		$type = self::type( $bytes );
		$path = null === $type ? '' : self::file( $bytes );
		if ( '' === $path ) {
			return null;
		}
		$made = '';
		try {
			$editor = wp_get_image_editor( $path );
			if ( is_wp_error( $editor ) ) {
				return null;
			}
			$size = $editor->get_size();
			if ( max( $size['width'], $size['height'] ) > $side && is_wp_error( $editor->resize( $side, $side ) ) ) {
				return null;
			}
			// A logo keeps its transparency; for the AI a small file matters more.
			$type  = self::FOR_AI === $side ? 'image/jpeg' : $type;
			$saved = $editor->save( $path . '-small.' . self::TYPES[ $type ], $type );
			if ( is_wp_error( $saved ) ) {
				return null;
			}
			$made = (string) $saved['path'];
			$type = (string) $saved['mime-type'];
			$copy = (string) file_get_contents( $made ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temporary file.
			if ( '' === $copy || ! isset( self::TYPES[ $type ] ) || ( self::THUMB === $side && strlen( $copy ) > self::MAX_COPY ) ) {
				return null;
			}
			return array(
				'type' => $type,
				'data' => base64_encode( $copy ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- picture in a request or page.
			);
		} finally {
			wp_delete_file( $path );
			if ( '' !== $made ) {
				wp_delete_file( $made );
			}
		}
	}
}

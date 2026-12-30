<?php
/**
 * Pictures in a form every avatar model takes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * JPEG or PNG, not larger than Full HD on the longer side.
 */
final class Fitting {

	private const MAX_SIDE = 1920;
	private const TYPES    = array( 'image/jpeg', 'image/png' );

	/**
	 * Type of a picture that can go to the service as it is, empty if it cannot.
	 *
	 * @param string $file File.
	 */
	public static function type( string $file ): string {
		$size = self::size( $file );
		return $size && max( $size[0], $size[1] ) <= self::MAX_SIDE && in_array( $size['mime'], self::TYPES, true ) ? $size['mime'] : '';
	}

	/**
	 * Content for the service, as JPEG if the picture is large or of a kind not every model takes.
	 *
	 * @param string $file File.
	 * @return array{0:string,1:string} Content and MIME type.
	 * @throws RenderException If it cannot be read.
	 */
	public static function content( string $file ): array {
		$size = self::size( $file );
		if ( ! $size ) {
			throw new RenderException( 'The picture of the presenter cannot be read.' );
		}
		$type  = self::type( $file );
		$small = '';
		if ( '' === $type ) {
			$editor = wp_get_image_editor( $file );
			$done   = is_wp_error( $editor ) ? $editor : true;
			if ( true === $done && max( $size[0], $size[1] ) > self::MAX_SIDE ) {
				$done = $editor->resize( self::MAX_SIDE, self::MAX_SIDE );
			}
			$done = is_wp_error( $done ) ? $done : $editor->save( get_temp_dir() . 'anh-avatar-' . wp_generate_password( 20, false ) . '.jpg', 'image/jpeg' );
			if ( is_wp_error( $done ) ) {
				throw new RenderException( 'The picture of the presenter cannot be scaled.' );
			}
			$small = $done['path'];
			$file  = $small;
			$type  = 'image/jpeg';
		}
		$bytes = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( '' !== $small ) {
			wp_delete_file( $small );
		}
		return array( $bytes, $type );
	}

	/**
	 * Size and type by content.
	 *
	 * @param string $file File.
	 * @return array<int|string,mixed>|null Null if it is no readable picture.
	 */
	private static function size( string $file ): ?array {
		$size = '' !== $file && is_readable( $file ) ? wp_getimagesize( $file ) : false;
		return $size ? $size : null;
	}
}

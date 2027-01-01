<?php
/**
 * Taking imported pictures into the media library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Only the pictures a person matched are taken over, and each one is checked again the way a
 * single upload is. The file is named after its place, so the caller finds it without guessing;
 * the name it came with stays its title, and the source and the rights of use stay with it.
 */
final class Store {

	/**
	 * Prefix of what stays with the attachment.
	 */
	public const META = '_anh_import';

	/**
	 * Takes the matched pictures over.
	 *
	 * @param Actor               $actor Who takes them over.
	 * @param array<string,mixed> $index Data of the import; the pictures taken over leave it.
	 * @return array{files:array<int,array{target:string,id:int,name:string,url:string,source:string,rights:string}>,left:array<int,array<string,mixed>>,errors:string[]}
	 */
	public static function take( Actor $actor, array &$index ): array {
		self::load();
		$files  = array();
		$left   = array();
		$errors = array();
		foreach ( (array) ( $index['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$target = (string) ( $item['target'] ?? '' );
			if ( '' === $target ) {
				$left[] = $item;
				continue;
			}
			$stored = self::one( $actor, $index, $item, $target );
			if ( is_wp_error( $stored ) ) {
				$errors[] = $stored->get_error_message();
				$left[]   = $item;
				continue;
			}
			$files[] = $stored;
		}
		$index['items'] = $left;
		return array(
			'files'  => $files,
			'left'   => $left,
			'errors' => $errors,
		);
	}

	/**
	 * One picture.
	 *
	 * @param Actor               $actor  Who takes it over.
	 * @param array<string,mixed> $index  Data of the import.
	 * @param array<string,mixed> $item   Picture.
	 * @param string              $target Its place.
	 * @return array{target:string,id:int,name:string,url:string,source:string,rights:string}|\WP_Error
	 */
	private static function one( Actor $actor, array $index, array $item, string $target ) {
		$key  = (string) ( $item['key'] ?? '' );
		$path = Stash::path( $index, $key );
		if ( '' === $path || ! is_file( $path ) ) {
			return new \WP_Error( 'anh_not_found', __( 'A picture of the import is gone. Upload it again.', 'autonewshost' ) );
		}
		$ending = (string) ( $item['ending'] ?? 'png' );
		if ( in_array( $ending, array( 'jpeg' ), true ) ) {
			$ending = 'jpg';
		}
		if ( ! in_array( $ending, array( 'png', 'jpg', 'webp' ), true ) ) {
			return new \WP_Error( 'anh_invalid', __( 'A picture of the import is not a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) );
		}
		$checked = wp_check_filetype_and_ext( $path, $target . '.' . $ending, Upload::PICTURES );
		if ( ! $checked['type'] || ! wp_getimagesize( $path ) ) {
			return new \WP_Error( 'anh_invalid', __( 'A picture of the import is not a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) );
		}
		$title = sanitize_text_field( (string) pathinfo( (string) ( $item['name'] ?? $target ), PATHINFO_FILENAME ) );
		$image = media_handle_sideload(
			array(
				'name'     => $target . '.' . $ending,
				'tmp_name' => $path,
				'size'     => (int) filesize( $path ),
				'error'    => UPLOAD_ERR_OK,
			),
			0,
			'' === $title ? $target : $title,
			array(
				'post_title'  => '' === $title ? $target : $title,
				'post_author' => $actor->user_id,
			)
		);
		if ( is_wp_error( $image ) ) {
			return new \WP_Error( 'anh_invalid', $image->get_error_message() );
		}
		$source = Assign::source( $index, $item );
		$rights = Assign::rights( $index, $item );
		update_post_meta( (int) $image, self::META . '_source', $source );
		update_post_meta( (int) $image, self::META . '_rights', $rights );
		update_post_meta( (int) $image, self::META . '_target', $target );
		// The caller needs both to store the picture at its scene, so the answer says them.
		return array(
			'target' => $target,
			'id'     => (int) $image,
			'name'   => (string) wp_basename( (string) get_attached_file( (int) $image ) ),
			'url'    => (string) wp_get_attachment_url( (int) $image ),
			'source' => $source,
			'rights' => $rights,
		);
	}

	/**
	 * The helpers of the media library, which a REST request does not load by itself.
	 */
	private static function load(): void {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
	}
}

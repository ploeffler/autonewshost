<?php
/**
 * Takes files for studios from people who have no access to the media library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Core\Media;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Newsroom roles do not have the WordPress right `upload_files`. Whoever manages studios may
 * add a file nevertheless, but only of the types and sizes a studio can use.
 */
final class Files {

	/**
	 * Accepted endings by slot, as WordPress expects them.
	 */
	private const IMAGES = array(
		'png'          => 'image/png',
		'jpg|jpeg|jpe' => 'image/jpeg',
		'webp'         => 'image/webp',
	);
	private const CLIPS  = array(
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
	);
	private const TYPES  = array(
		'background' => self::IMAGES,
		'logo'       => self::IMAGES,
		'scene'      => self::IMAGES,
		'intro'      => self::CLIPS,
		'outro'      => self::CLIPS,
		'jingle'     => array(
			'mp3' => 'audio/mpeg',
			'm4a' => 'audio/mp4',
			'wav' => 'audio/wav',
			'ogg' => 'audio/ogg',
		),
	);

	/**
	 * Stores an uploaded file in the media library.
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $slot  Key of Repository::SLOTS, or "scene".
	 * @param array<string,mixed> $file  Entry of $_FILES.
	 * @return array{id:int,name:string,url:string}|\WP_Error
	 */
	public static function add( Actor $actor, string $slot, array $file ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STUDIO, null );
		if ( $denied ) {
			return $denied;
		}
		$path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		$name = is_string( $file['name'] ?? null ) ? $file['name'] : '';
		if ( ! isset( self::TYPES[ $slot ] ) || '' === $path || '' === $name || UPLOAD_ERR_OK !== ( $file['error'] ?? null ) ) {
			return NewsroomGuard::invalid( array( __( 'The file did not arrive. It may be larger than this server accepts.', 'autonewshost' ) ) );
		}
		if ( filesize( $path ) > Repository::max_bytes( $slot ) ) {
			/* translators: %d: size in megabytes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The file must not be larger than %d MB.', 'autonewshost' ), Repository::max_bytes( $slot ) >> 20 ) ) );
		}
		Media::load_admin();
		$upload = array(
			'name'     => $name,
			'type'     => '',
			'tmp_name' => $path,
			'error'    => UPLOAD_ERR_OK,
			'size'     => (int) filesize( $path ),
		);
		// Compares the content with the ending.
		$stored = wp_handle_sideload(
			$upload,
			array(
				'test_form' => false,
				'mimes'     => self::TYPES[ $slot ],
			)
		);
		if ( isset( $stored['error'] ) ) {
			return NewsroomGuard::invalid( array( (string) $stored['error'] ) );
		}
		$id = wp_insert_attachment(
			wp_slash(
				array(
					'post_title'     => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
					'post_mime_type' => $stored['type'],
					'post_status'    => 'inherit',
					'post_author'    => $actor->user_id,
				)
			),
			$stored['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $stored['file'] );
			return NewsroomGuard::invalid( array( __( 'The file could not be stored.', 'autonewshost' ) ) );
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $stored['file'] ) );
		NewsroomGuard::log( $actor, 'studio', 0, 'file_added', array( 'attachment_id' => $id ) );
		return self::describe( $id );
	}

	/**
	 * Name and address of a file, empty strings if it is gone.
	 *
	 * @param int $id Attachment.
	 * @return array{id:int,name:string,url:string}
	 */
	public static function describe( int $id ): array {
		$url = $id ? (string) wp_get_attachment_url( $id ) : '';
		return array(
			'id'   => $id,
			'name' => wp_basename( $url ),
			'url'  => $url,
		);
	}
}

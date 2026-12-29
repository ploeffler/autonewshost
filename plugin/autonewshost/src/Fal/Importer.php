<?php
/**
 * Brings a picture from fal into the media library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Render\Core\Media;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Loads from fal.media only, looks at the content instead of the name, and notes the origin.
 */
final class Importer {

	/**
	 * Where a picture came from: kind, id, url, at, and for generated ones prompt, model and usd.
	 */
	public const META = '_anh_fal';

	/**
	 * Largest file, as for pictures of a studio.
	 */
	public const MAX_BYTES = Studios::MAX_IMAGE_BYTES;

	/**
	 * Longest side after scaling down, and most pixels that are opened at all.
	 */
	private const MAX_SIDE   = 2048;
	private const MAX_PIXELS = 60000000;

	private const MAX_REDIRECTS = 3;
	private const TIMEOUT       = 20;

	private const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);

	/**
	 * Whether pictures may be loaded from an address: https on fal.media or a subdomain.
	 *
	 * @param string $url Address.
	 */
	public static function allowed( string $url ): bool {
		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) ? strtolower( (string) ( $parts['host'] ?? '' ) ) : '';
		return is_array( $parts )
			&& 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) )
			&& ! isset( $parts['port'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
			&& 1 === preg_match( '/^(?:[a-z0-9-]+\.)*fal\.media$/', $host );
	}

	/**
	 * Loads a picture and stores it.
	 *
	 * @param string              $url    Address at fal.
	 * @param array<string,mixed> $origin kind, id and what else is worth knowing.
	 * @param string              $title  Title in the media library.
	 * @param int                 $user   Owner in the media library.
	 * @return int|\WP_Error Attachment.
	 */
	public static function add( string $url, array $origin, string $title, int $user ) {
		$bytes = self::fetch( $url );
		return is_wp_error( $bytes ) ? $bytes : self::store( $bytes, array( 'url' => $url ) + $origin, $title, $user );
	}

	/**
	 * Loads a picture. Redirects are followed by hand, so that each address is checked.
	 *
	 * @param string $url Address.
	 * @return string|\WP_Error Content.
	 */
	private static function fetch( string $url ) {
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			if ( ! self::allowed( $url ) ) {
				return self::error( __( 'Pictures are only loaded from fal.media.', 'autonewshost' ) );
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES + 1,
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: error message. */
				return self::error( sprintf( __( 'The picture could not be loaded from fal (%s).', 'autonewshost' ), $response->get_error_message() ) );
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( $code >= 300 && $code < 400 && is_string( $location ) && '' !== $location ) {
				$url = \WP_Http::make_absolute_url( $location, $url );
				continue;
			}
			if ( 200 !== $code ) {
				/* translators: %s: error message. */
				return self::error( sprintf( __( 'The picture could not be loaded from fal (%s).', 'autonewshost' ), 'HTTP ' . $code ) );
			}
			$bytes = wp_remote_retrieve_body( $response );
			if ( strlen( $bytes ) > self::MAX_BYTES ) {
				/* translators: %d: size in megabytes. */
				return self::error( sprintf( __( 'The file must not be larger than %d MB.', 'autonewshost' ), self::MAX_BYTES >> 20 ) );
			}
			return $bytes;
		}
		return self::error( __( 'The picture could not be loaded: too many redirects.', 'autonewshost' ) );
	}

	/**
	 * Checks a picture by its content, scales it down and stores it.
	 *
	 * @param string              $bytes  Content.
	 * @param array<string,mixed> $origin Origin.
	 * @param string              $title  Title.
	 * @param int                 $user   Owner.
	 * @return int|\WP_Error Attachment.
	 */
	private static function store( string $bytes, array $origin, string $title, int $user ) {
		Media::load_admin();
		$path = wp_tempnam( 'anh-fal' );
		$file = $path;
		try {
			if ( '' === $path || strlen( $bytes ) !== file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file of this request.
				return self::error( __( 'The file could not be stored.', 'autonewshost' ) );
			}
			$size = strlen( $bytes ) > 12 ? wp_getimagesize( $path ) : false; // PHP complains about shorter files.
			$type = is_array( $size ) ? (string) ( $size['mime'] ?? '' ) : '';
			if ( ! isset( self::TYPES[ $type ] ) || $size[0] < 1 || $size[1] < 1 ) {
				return self::error( __( 'Choose a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) );
			}
			if ( $size[0] * $size[1] > self::MAX_PIXELS ) {
				return self::error( __( 'This picture has too many pixels.', 'autonewshost' ) );
			}
			if ( max( $size[0], $size[1] ) > self::MAX_SIDE ) {
				$editor = wp_get_image_editor( $path, array( 'mime_type' => $type ) );
				$small  = is_wp_error( $editor ) ? $editor : $editor->resize( self::MAX_SIDE, self::MAX_SIDE );
				$small  = is_wp_error( $small ) ? $small : $editor->save( $path . '-small.' . self::TYPES[ $type ], $type );
				if ( is_wp_error( $small ) ) {
					return self::error( __( 'The picture could not be scaled down.', 'autonewshost' ) );
				}
				$file = $small['path'];
			}
			$name = sanitize_title( mb_substr( $title, 0, 60 ) );
			$id   = media_handle_sideload(
				array(
					'name'     => ( '' === $name ? 'fal' : $name ) . '.' . self::TYPES[ $type ],
					'tmp_name' => $file,
					'size'     => (int) filesize( $file ),
					'error'    => UPLOAD_ERR_OK,
				),
				0,
				null,
				array(
					'post_title'  => sanitize_text_field( $title ),
					'post_author' => $user,
				)
			);
		} finally {
			foreach ( array_unique( array( $path, $file ) ) as $left ) {
				if ( '' !== $left && file_exists( $left ) ) {
					wp_delete_file( $left );
				}
			}
		}
		if ( is_wp_error( $id ) ) {
			return self::error( $id->get_error_message() );
		}
		update_post_meta( $id, self::META, wp_slash( $origin + array( 'at' => time() ) ) );
		return $id;
	}

	/**
	 * The latest pictures from fal in the media library, newest first.
	 *
	 * @param int $count Most pictures.
	 * @return array<int,array{id:int,name:string,url:string}>
	 */
	public static function recent( int $count = 12 ): array {
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => $count,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only on the page of administrators.
			)
		);
		return array_map( array( self::class, 'describe' ), array_map( 'intval', $ids ) );
	}

	/**
	 * Id, title and address of a picture for the workspace.
	 *
	 * @param int $id Attachment.
	 * @return array{id:int,name:string,url:string}
	 */
	public static function describe( int $id ): array {
		return array(
			'id'   => $id,
			'name' => (string) get_post_field( 'post_title', $id, 'raw' ),
			'url'  => (string) wp_get_attachment_image_url( $id, 'medium' ),
		);
	}

	/**
	 * Error for people.
	 *
	 * @param string $text Message.
	 */
	private static function error( string $text ): \WP_Error {
		return new \WP_Error( 'anh_fal_picture', $text );
	}
}

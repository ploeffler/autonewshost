<?php
/**
 * Studios: how an episode looks and sounds.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes studios (post type `anh_studio`, all fields in one meta entry).
 * Studio id 0 is the built-in standard studio, which needs no settings.
 *
 * Callers check capability and nonce before save(), trash() and assign().
 */
final class Repository {

	public const META = '_anh_studio';

	/**
	 * Media of a studio and the kinds of file each accepts. Every chosen file needs its
	 * source and the rights under which it may be used.
	 */
	public const SLOTS = array(
		'background' => array( 'image/png', 'image/jpeg', 'image/webp' ),
		'logo'       => array( 'image/png', 'image/jpeg', 'image/webp' ),
		'intro'      => array( 'video/mp4', 'video/webm' ),
		'outro'      => array( 'video/mp4', 'video/webm' ),
		'jingle'     => array( 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/x-wav', 'audio/ogg' ),
	);

	/**
	 * Largest picture the render scripts take.
	 */
	public const MAX_IMAGE_BYTES = 20971520;

	/**
	 * Largest intro or outro, and largest jingle. A file job carries them into the sandbox.
	 */
	public const MAX_CLIP_BYTES   = 52428800;
	public const MAX_JINGLE_BYTES = 20971520;

	public const LOGO_MODES = array( 'plugin', 'own', 'none' );

	public const PRESENTER_POSITIONS = array( 'left', 'center', 'right' );

	/**
	 * The disclosure sits bottom right, so no overlay can be put there.
	 */
	public const SOURCE_POSITIONS = array( 'bottom_left', 'top_left' );

	public const SUBTITLE_POSITIONS = array( 'bottom', 'top' );

	/**
	 * Value of every field of the standard studio. The colours are those of the render
	 * scripts.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		$media = array();
		foreach ( array_keys( self::SLOTS ) as $slot ) {
			$media[ $slot ] = array(
				'id'     => 0,
				'source' => '',
				'rights' => '',
			);
		}
		return array(
			'title'              => '',
			'background_color'   => '#13243a',
			'accent_color'       => '#19b9b0',
			'station_name'       => '',
			'logo_mode'          => 'plugin',
			'presenter_position' => 'right',
			'source_position'    => 'bottom_left',
			'subtitle_position'  => 'bottom',
			'media'              => $media,
		);
	}

	/**
	 * One studio, `id` included.
	 *
	 * @param int $id Post id.
	 * @return array<string,mixed> Empty when there is no such studio.
	 */
	public static function get( int $id ): array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || PostType::NAME !== $post->post_type || 'trash' === $post->post_status ) {
			return array();
		}
		$meta = get_post_meta( $id, self::META, true );
		$data = self::sanitize( is_array( $meta ) ? $meta : array() );
		return array_merge(
			$data,
			array(
				'id'    => $id,
				'title' => $post->post_title,
			)
		);
	}

	/**
	 * All studios without the standard studio.
	 *
	 * @return array<int,array<string,mixed>> By id, ordered by name.
	 */
	public static function all(): array {
		$studios = array();
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		) as $id ) {
			$studios[ (int) $id ] = self::get( (int) $id );
		}
		return $studios;
	}

	/**
	 * Sanitises, checks and stores a studio.
	 *
	 * @param array<string,mixed> $data Fields as in defaults().
	 * @param int                 $id   Existing studio, 0 for a new one.
	 * @return int|\WP_Error Post id.
	 */
	public static function save( array $data, int $id = 0 ) {
		$data   = self::sanitize( $data );
		$errors = self::validate( $data );
		if ( $id && ! self::get( $id ) ) {
			$errors[] = __( 'This studio does not exist.', 'autonewshost' );
		}
		if ( $errors ) {
			return new \WP_Error( 'anh_studio_invalid', implode( ' ', $errors ), $errors );
		}
		$post = array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'post_title'  => $data['title'],
		);
		if ( $id ) {
			$post['ID'] = $id;
			$saved      = wp_update_post( wp_slash( $post ), true );
		} else {
			$saved = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		unset( $data['title'] );
		update_post_meta( $saved, self::META, wp_slash( $data ) );
		return $saved;
	}

	/**
	 * Brings input into the shape of defaults(). Unknown keys are dropped; values that are
	 * wrong but well formed stay, so that validate() can report them.
	 *
	 * @param array<string,mixed> $input Raw fields.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		$data = self::defaults();
		foreach ( array( 'title', 'station_name' ) as $key ) {
			$data[ $key ] = sanitize_text_field( self::text( $input[ $key ] ?? $data[ $key ] ) );
		}
		$data['station_name'] = mb_substr( $data['station_name'], 0, 80 );
		foreach ( array( 'background_color', 'accent_color' ) as $key ) {
			$value        = strtolower( trim( self::text( $input[ $key ] ?? '' ) ) );
			$data[ $key ] = '' === $value ? $data[ $key ] : sanitize_text_field( $value );
		}
		foreach ( array( 'logo_mode', 'presenter_position', 'source_position', 'subtitle_position' ) as $key ) {
			$data[ $key ] = sanitize_key( self::text( $input[ $key ] ?? $data[ $key ] ) );
		}
		$media = is_array( $input['media'] ?? null ) ? $input['media'] : array();
		foreach ( array_keys( self::SLOTS ) as $slot ) {
			$entry   = is_array( $media[ $slot ] ?? null ) ? $media[ $slot ] : array();
			$chosen  = max( 0, (int) self::text( $entry['id'] ?? 0 ) );
			$details = array( 'id' => $chosen );
			foreach ( array( 'source', 'rights' ) as $key ) {
				// Without a file there is nothing to describe.
				$details[ $key ] = $chosen ? mb_substr( sanitize_text_field( self::text( $entry[ $key ] ?? '' ) ), 0, 300 ) : '';
			}
			$data['media'][ $slot ] = $details;
		}
		return $data;
	}

	/**
	 * Errors of a sanitised studio.
	 *
	 * @param array<string,mixed> $data Result of sanitize().
	 * @return string[] Empty when the studio is valid.
	 */
	public static function validate( array $data ): array {
		$errors = array();
		if ( '' === $data['title'] ) {
			$errors[] = __( 'The studio needs a name.', 'autonewshost' );
		}
		foreach ( array( 'background_color', 'accent_color' ) as $key ) {
			if ( ! preg_match( '/^#[0-9a-f]{6}$/', $data[ $key ] ) ) {
				$errors[] = __( 'Colours must look like #13243a.', 'autonewshost' );
				break;
			}
		}
		$choices = array(
			'logo_mode'          => self::LOGO_MODES,
			'presenter_position' => self::PRESENTER_POSITIONS,
			'source_position'    => self::SOURCE_POSITIONS,
			'subtitle_position'  => self::SUBTITLE_POSITIONS,
		);
		foreach ( $choices as $key => $allowed ) {
			if ( ! in_array( $data[ $key ], $allowed, true ) ) {
				$errors[] = __( 'Unknown layout choice.', 'autonewshost' );
				break;
			}
		}
		if ( 'own' === $data['logo_mode'] && ! $data['media']['logo']['id'] ) {
			$errors[] = __( 'Choose a logo file, or another logo setting.', 'autonewshost' );
		}
		$labels = self::slot_labels();
		foreach ( self::SLOTS as $slot => $types ) {
			$entry = $data['media'][ $slot ];
			if ( ! $entry['id'] ) {
				continue;
			}
			if ( 'attachment' !== get_post_type( $entry['id'] ) || ! in_array( (string) get_post_mime_type( $entry['id'] ), $types, true ) ) {
				/* translators: 1: name of the media, 2: allowed file types. */
				$errors[] = sprintf( __( '%1$s: choose a file from the media library of one of these types: %2$s.', 'autonewshost' ), $labels[ $slot ], implode( ', ', $types ) );
				continue;
			}
			$file = (string) get_attached_file( $entry['id'] );
			if ( is_file( $file ) && filesize( $file ) > self::max_bytes( $slot ) ) {
				/* translators: 1: name of the media, 2: size in megabytes. */
				$errors[] = sprintf( __( '%1$s: the file must not be larger than %2$d MB.', 'autonewshost' ), $labels[ $slot ], self::max_bytes( $slot ) >> 20 );
			}
			if ( '' === $entry['source'] || '' === $entry['rights'] ) {
				/* translators: %s: name of the media. */
				$errors[] = sprintf( __( '%s: enter the source and the rights of use.', 'autonewshost' ), $labels[ $slot ] );
			}
		}
		return $errors;
	}

	/**
	 * Largest file of a slot.
	 *
	 * @param string $slot Key of SLOTS.
	 */
	public static function max_bytes( string $slot ): int {
		if ( 'intro' === $slot || 'outro' === $slot ) {
			return self::MAX_CLIP_BYTES;
		}
		return 'jingle' === $slot ? self::MAX_JINGLE_BYTES : self::MAX_IMAGE_BYTES;
	}

	/**
	 * Translated names of the media.
	 *
	 * @return array<string,string>
	 */
	public static function slot_labels(): array {
		return array(
			'background' => __( 'Background', 'autonewshost' ),
			'logo'       => __( 'Logo', 'autonewshost' ),
			'intro'      => __( 'Intro', 'autonewshost' ),
			'outro'      => __( 'Outro', 'autonewshost' ),
			'jingle'     => __( 'Jingle', 'autonewshost' ),
		);
	}

	/**
	 * Moves a studio to the trash. Its shows use the standard studio again.
	 *
	 * @param int $id Studio.
	 */
	public static function trash( int $id ): void {
		if ( ! self::get( $id ) ) {
			return;
		}
		foreach ( array_keys( self::shows_of( $id ) ) as $show ) {
			self::assign( $show, 0 );
		}
		wp_trash_post( $id );
	}

	/**
	 * Shows that use a studio, deactivated ones included.
	 *
	 * @param int $id Studio, not 0.
	 * @return array<int,array<string,mixed>> Templates by show id.
	 */
	public static function shows_of( int $id ): array {
		return array_filter( self::shows(), static fn( array $show ): bool => (int) $show['studio_id'] === $id );
	}

	/**
	 * All shows.
	 *
	 * @return array<int,array<string,mixed>> Templates by show id.
	 */
	public static function shows(): array {
		$shows = array();
		foreach ( get_posts(
			array(
				'post_type'   => \Autonewshost\Show\PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		) as $id ) {
			$shows[ (int) $id ] = Template::get( (int) $id );
		}
		return array_filter( $shows );
	}

	/**
	 * Sets the studio of a show. Nothing else changes, in particular not its state or date.
	 *
	 * @param int $show   Show id.
	 * @param int $studio Studio id, 0 for the standard studio.
	 */
	public static function assign( int $show, int $studio ): void {
		if ( ! Template::get( $show ) ) {
			return;
		}
		$meta              = get_post_meta( $show, Template::META, true );
		$meta              = is_array( $meta ) ? $meta : array();
		$meta['studio_id'] = max( 0, $studio );
		update_post_meta( $show, Template::META, wp_slash( $meta ) );
	}

	/**
	 * A scalar as string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}

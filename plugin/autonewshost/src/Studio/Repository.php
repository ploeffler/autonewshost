<?php
/**
 * Studios: how an episode looks and sounds.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Show\Template;
use Autonewshost\Style\Prompt;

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
	 * Scenes: the empty studio from several viewpoints. A block of a render job names one
	 * of them as `scene`.
	 */
	public const SCENES = array( 'total', 'desk', 'screen', 'pair', 'talk', 'round', 'close', 'breaking' );

	/**
	 * Stands in for a scene without a picture, before the background does.
	 */
	public const FALLBACK_SCENE = 'desk';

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
			'kind'               => Kind::DESK,
			'look'               => array(),
			'background_color'   => '#13243a',
			'accent_color'       => '#19b9b0',
			'station_name'       => '',
			'logo_mode'          => 'plugin',
			'presenter_position' => 'right',
			'source_position'    => 'bottom_left',
			'subtitle_position'  => 'bottom',
			'environment'        => '',
			'room'               => Room::empty(),
			'style_text'         => '',
			'media'              => $media,
			'scenes'             => array_fill_keys(
				self::SCENES,
				array(
					'id'     => 0,
					'source' => '',
					'rights' => '',
					'prompt' => '',
				)
			),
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
		$data = self::plans( self::sanitize( is_array( $meta ) ? $meta : array() ) );
		// Only a request says whether a camera list was sent; a stored studio never does.
		unset( $data['room']['cameras_sent'] );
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
		$data = self::mark_plan( $data, $id );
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
		$data['kind'] = Kind::sanitize( $input['kind'] ?? $data['kind'] );
		$data['room'] = Room::sanitize( $input['room'] ?? $data['room'] );
		// Told apart, because an empty camera list is only held against a plan that was sent.
		$data['room']['cameras_sent'] = is_array( $input['room'] ?? null ) && array_key_exists( 'cameras', $input['room'] );
		$data['look']                 = Kind::look( $input['look'] ?? $data['look'] );
		$media                        = is_array( $input['media'] ?? null ) ? $input['media'] : array();
		foreach ( array_keys( self::SLOTS ) as $slot ) {
			$data['media'][ $slot ] = self::file( $media[ $slot ] ?? null );
		}
		foreach ( array( 'environment', 'style_text' ) as $key ) {
			$data[ $key ] = self::long_text( $input[ $key ] ?? '' );
		}
		$scenes = is_array( $input['scenes'] ?? null ) ? $input['scenes'] : array();
		foreach ( self::SCENES as $scene ) {
			// The description of the viewpoint also stands without a picture.
			$entry                    = self::file( $scenes[ $scene ] ?? null ) + array(
				'prompt' => self::long_text( is_array( $scenes[ $scene ] ?? null ) ? $scenes[ $scene ]['prompt'] ?? '' : '' ),
				'plan'   => sanitize_text_field( self::text( is_array( $scenes[ $scene ] ?? null ) ? $scenes[ $scene ]['plan'] ?? '' : '' ) ),
			);
			$data['scenes'][ $scene ] = $entry;
		}
		return $data;
	}

	/**
	 * A chosen file with its source and rights.
	 *
	 * @param mixed $entry Raw entry.
	 * @return array{id:int,source:string,rights:string}
	 */
	private static function file( $entry ): array {
		$entry   = is_array( $entry ) ? $entry : array();
		$chosen  = max( 0, (int) self::text( $entry['id'] ?? 0 ) );
		$details = array( 'id' => $chosen );
		foreach ( array( 'source', 'rights' ) as $key ) {
			// Without a file there is nothing to describe.
			$details[ $key ] = $chosen ? mb_substr( sanitize_text_field( self::text( $entry[ $key ] ?? '' ) ), 0, 300 ) : '';
		}
		return $details;
	}

	/**
	 * A description for prompts, of several lines at most.
	 *
	 * @param mixed $value Raw text.
	 */
	private static function long_text( $value ): string {
		return mb_substr( sanitize_textarea_field( self::text( $value ) ), 0, Prompt::MAX_LENGTH );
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
		if ( ! Kind::exists( (string) ( $data['kind'] ?? '' ) ) ) {
			$errors[] = __( 'There is no such kind of studio.', 'autonewshost' );
		}
		$errors  = array_merge( $errors, Room::errors( (array) ( $data['room'] ?? array() ) ) );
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
			$errors = array_merge( $errors, self::file_errors( $data['media'][ $slot ], $labels[ $slot ], $types, self::max_bytes( $slot ) ) );
		}
		$labels = self::scene_labels();
		foreach ( self::SCENES as $scene ) {
			$errors = array_merge( $errors, self::file_errors( $data['scenes'][ $scene ], $labels[ $scene ], self::SLOTS['background'], self::MAX_IMAGE_BYTES ) );
		}
		return $errors;
	}

	/**
	 * Errors of a chosen file.
	 *
	 * @param array{id:int,source:string,rights:string} $entry Sanitised entry.
	 * @param string                                    $label Name for messages.
	 * @param string[]                                  $types Accepted types.
	 * @param int                                       $limit Largest size in bytes.
	 * @return string[]
	 */
	private static function file_errors( array $entry, string $label, array $types, int $limit ): array {
		if ( ! $entry['id'] ) {
			return array();
		}
		if ( 'attachment' !== get_post_type( $entry['id'] ) || ! in_array( (string) get_post_mime_type( $entry['id'] ), $types, true ) ) {
			/* translators: 1: name of the media, 2: allowed file types. */
			return array( sprintf( __( '%1$s: choose a file from the media library of one of these types: %2$s.', 'autonewshost' ), $label, implode( ', ', $types ) ) );
		}
		$errors = array();
		$file   = (string) get_attached_file( $entry['id'] );
		if ( is_file( $file ) && filesize( $file ) > $limit ) {
			/* translators: 1: name of the media, 2: size in megabytes. */
			$errors[] = sprintf( __( '%1$s: the file must not be larger than %2$d MB.', 'autonewshost' ), $label, $limit >> 20 );
		}
		if ( '' === $entry['source'] || '' === $entry['rights'] ) {
			/* translators: %s: name of the media. */
			$errors[] = sprintf( __( '%s: enter the source and the rights of use.', 'autonewshost' ), $label );
		}
		return $errors;
	}

	/**
	 * Marks every scene whose picture is chosen now with the plan it is made for, so that a
	 * picture says later whether the plan still matches it. A picture that stays keeps its mark.
	 *
	 * @param array<string,mixed> $data Sanitised studio, about to be stored.
	 * @param int                 $id   Existing studio, 0 for a new one.
	 * @return array<string,mixed>
	 */
	private static function mark_plan( array $data, int $id ): array {
		unset( $data['room']['cameras_sent'] );
		$before = $id ? self::get( $id ) : array();
		foreach ( self::SCENES as $scene ) {
			$was                              = (int) ( $before['scenes'][ $scene ]['id'] ?? 0 );
			$now                              = (int) $data['scenes'][ $scene ]['id'];
			$data['scenes'][ $scene ]['plan'] = $now > 0 && $now !== $was
				? Room::mark( $data, $scene )
				: (string) ( $before['scenes'][ $scene ]['plan'] ?? '' );
		}
		return self::plans( $data );
	}

	/**
	 * Drops the mark of a scene that has none, so that a studio without a room plan keeps the
	 * shape it had before room plans existed.
	 *
	 * @param array<string,mixed> $data Sanitised studio.
	 * @return array<string,mixed>
	 */
	private static function plans( array $data ): array {
		foreach ( self::SCENES as $scene ) {
			if ( '' === (string) ( $data['scenes'][ $scene ]['plan'] ?? '' ) ) {
				unset( $data['scenes'][ $scene ]['plan'] );
			}
		}
		return $data;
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
	 * Translated names of the scenes.
	 *
	 * @return array<string,string>
	 */
	public static function scene_labels(): array {
		return array(
			'total'    => __( 'Wide view', 'autonewshost' ),
			'desk'     => __( 'Desk', 'autonewshost' ),
			'screen'   => __( 'Desk with screen', 'autonewshost' ),
			'pair'     => __( 'Desk for two', 'autonewshost' ),
			'talk'     => __( 'Conversation', 'autonewshost' ),
			'round'    => __( 'Discussion round', 'autonewshost' ),
			'close'    => __( 'Close view', 'autonewshost' ),
			'breaking' => __( 'Breaking news', 'autonewshost' ),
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

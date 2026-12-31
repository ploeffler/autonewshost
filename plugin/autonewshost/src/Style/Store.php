<?php
/**
 * The look of the station, with versions.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Style;

defined( 'ABSPATH' ) || exit;

/**
 * One style for the whole website, kept in one option: a draft, and versions that never change.
 * The newest version is the active one, so going back to an older one adds a version with its
 * content. Callers check capability and nonce before writing.
 */
final class Store {

	public const OPTION = 'anh_station_style';

	/**
	 * Meta entry of an episode or picture for each version its prompts were made with.
	 */
	public const META = '_anh_style_version';

	/**
	 * Versions that are kept. Those an episode or picture refers to stay beyond that.
	 */
	public const MAX_VERSIONS = 20;

	public const MIN_COLORS = 2;
	public const MAX_COLORS = 5;

	/**
	 * Most reference pictures a style may have.
	 */
	public const MAX_IMAGES = 4;

	/**
	 * Longest value of the text fields.
	 */
	public const LENGTHS = array(
		'name'    => 80,
		'fonts'   => 200,
		'imagery' => Prompt::MAX_LENGTH,
		'rules'   => Prompt::MAX_LENGTH,
		'bans'    => Prompt::MAX_LENGTH,
	);

	/**
	 * Kinds of file for the logo and the reference pictures.
	 */
	public const PICTURE_TYPES = array( 'image/png', 'image/jpeg', 'image/webp' );

	/**
	 * A style without any setting.
	 *
	 * @return array{name:string,colors:string[],fonts:string,logo:int,images:int[],imagery:string,rules:string,bans:string,voice:string}
	 */
	public static function defaults(): array {
		return array(
			'name'    => '',
			'colors'  => array(),
			'fonts'   => '',
			'logo'    => 0,
			'images'  => array(),
			'imagery' => '',
			'rules'   => '',
			'bans'    => '',
			// Voice of the avatar service that speaks the announcement of the station.
			'voice'   => '',
		);
	}

	/**
	 * All versions, oldest first. `from` is the version it repeats, else 0.
	 *
	 * @return array<int,array{style:array<string,mixed>,time:int,from:int}>
	 */
	public static function versions(): array {
		return self::state()['versions'];
	}

	/**
	 * Number of the active version, 0 without one.
	 */
	public static function active_version(): int {
		return (int) array_key_last( self::versions() );
	}

	/**
	 * The active style.
	 *
	 * @return array<string,mixed>
	 */
	public static function active(): array {
		return self::versions()[ self::active_version() ]['style'] ?? self::defaults();
	}

	/**
	 * The draft, null when nothing differs from the active style.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function draft(): ?array {
		return self::state()['draft'];
	}

	/**
	 * Stores a draft. It has no effect on prompts.
	 *
	 * @param array<string,mixed> $input Fields as in defaults().
	 * @return true|\WP_Error
	 */
	public static function save_draft( array $input ) {
		$style = self::sanitize( $input );
		$error = self::check( $style );
		if ( $error ) {
			return $error;
		}
		$state          = self::state();
		$state['draft'] = self::active() === $style ? null : $style;
		update_option( self::OPTION, $state, false );
		return true;
	}

	/**
	 * Makes a style the active one, as a new version. Without a change there is no new version.
	 *
	 * @param array<string,mixed> $input Fields as in defaults().
	 * @return int|\WP_Error Number of the active version.
	 */
	public static function publish( array $input ) {
		$style = self::sanitize( $input );
		$error = self::check( $style );
		if ( $error ) {
			return $error;
		}
		$state          = self::state();
		$state['draft'] = null;
		return self::add( $state, $style, 0 );
	}

	/**
	 * Makes the content of an older version active again, as a new version. A draft stays.
	 *
	 * @param int $version Number.
	 * @return int|\WP_Error Number of the active version.
	 */
	public static function restore( int $version ) {
		$state = self::state();
		if ( ! isset( $state['versions'][ $version ] ) ) {
			return new \WP_Error( 'anh_style_unknown', __( 'This version does not exist.', 'autonewshost' ) );
		}
		$style = $state['versions'][ $version ]['style'];
		if ( $state['draft'] === $style ) {
			$state['draft'] = null;
		}
		return self::add( $state, $style, $version );
	}

	/**
	 * Notes that an episode or picture was made with a version, so that the version stays.
	 *
	 * @param int $post_id Episode or attachment.
	 * @param int $version `style_version` of the snapshot; 0 needs no note.
	 */
	public static function keep( int $post_id, int $version ): void {
		if ( $version > 0 && ! in_array( (string) $version, get_post_meta( $post_id, self::META, false ), true ) ) {
			add_post_meta( $post_id, self::META, (string) $version );
		}
	}

	/**
	 * The station as a level of Prompt::compose(), empty without a style.
	 *
	 * @param array<string,mixed>|null $style Style to use instead of the active one, for a preview.
	 * @return array<string,mixed>
	 */
	public static function layer( ?array $style = null ): array {
		$version = $style ? 0 : self::active_version();
		$style   = $style ?? self::active();
		// The voice is no part of a prompt.
		if ( array_merge( self::defaults(), $style, array( 'voice' => '' ) ) === self::defaults() ) {
			return array();
		}
		return array(
			'name'    => $style['name'],
			'imagery' => $style['imagery'],
			'rules'   => $style['rules'],
			'fonts'   => $style['fonts'],
			'bans'    => $style['bans'],
			'colors'  => implode( ', ', $style['colors'] ),
			'version' => $version,
		);
	}

	/**
	 * Brings input into the shape of defaults(). Unknown keys are dropped; wrong colours stay,
	 * so that check() can report them.
	 *
	 * @param array<string,mixed> $input Raw fields, unslashed.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		$style = self::defaults();
		foreach ( self::LENGTHS as $key => $length ) {
			$text          = is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '';
			$text          = in_array( $key, array( 'name', 'fonts' ), true ) ? sanitize_text_field( $text ) : sanitize_textarea_field( str_replace( "\r\n", "\n", $text ) );
			$style[ $key ] = trim( mb_substr( $text, 0, $length ) );
		}
		$colors = array();
		foreach ( is_array( $input['colors'] ?? null ) ? $input['colors'] : array() as $color ) {
			$color = is_scalar( $color ) ? mb_substr( strtolower( sanitize_text_field( (string) $color ) ), 0, 20 ) : '';
			if ( '' !== $color && ! in_array( $color, $colors, true ) ) {
				$colors[] = $color;
			}
		}
		$style['colors'] = array_slice( $colors, 0, self::MAX_COLORS + 1 );
		$style['logo']   = is_scalar( $input['logo'] ?? null ) ? max( 0, (int) $input['logo'] ) : 0;
		$images          = array();
		foreach ( is_array( $input['images'] ?? null ) ? $input['images'] : array() as $image ) {
			$image = is_scalar( $image ) ? absint( $image ) : 0;
			if ( $image && ! in_array( $image, $images, true ) ) {
				$images[] = $image;
			}
		}
		$style['images'] = array_slice( $images, 0, self::MAX_IMAGES + 1 );
		// Whether the service has this voice is checked when something is spoken.
		$style['voice'] = is_scalar( $input['voice'] ?? null ) ? mb_substr( sanitize_text_field( (string) $input['voice'] ), 0, 100 ) : '';
		return $style;
	}

	/**
	 * What is wrong with a sanitised style.
	 *
	 * @param array<string,mixed> $style Result of sanitize().
	 */
	public static function check( array $style ): ?\WP_Error {
		$errors = array();
		if ( preg_grep( '/^#[0-9a-f]{6}$/D', $style['colors'], PREG_GREP_INVERT ) ) {
			$errors[] = __( 'Colours must look like #13243a.', 'autonewshost' );
		}
		$count = count( $style['colors'] );
		if ( $count && ( $count < self::MIN_COLORS || $count > self::MAX_COLORS ) ) {
			$errors[] = __( 'Enter two to five different colours, or none.', 'autonewshost' );
		}
		if ( $style['logo'] && ! self::picture( $style['logo'] ) ) {
			$errors[] = __( 'The logo must be a PNG, JPEG or WebP picture from the media library.', 'autonewshost' );
		}
		if ( count( $style['images'] ) > self::MAX_IMAGES ) {
			/* translators: %d: highest number of pictures. */
			$errors[] = sprintf( __( 'Choose at most %d reference pictures.', 'autonewshost' ), self::MAX_IMAGES );
		}
		if ( array_filter( $style['images'], static fn( int $image ): bool => ! self::picture( $image ) ) ) {
			$errors[] = __( 'The reference pictures must be PNG, JPEG or WebP pictures from the media library.', 'autonewshost' );
		}
		return $errors ? new \WP_Error( 'anh_style_invalid', implode( ' ', $errors ), $errors ) : null;
	}

	/**
	 * Whether an attachment is a picture of a kind the services take.
	 *
	 * @param int $id Attachment.
	 */
	private static function picture( int $id ): bool {
		return 'attachment' === get_post_type( $id ) && in_array( (string) get_post_mime_type( $id ), self::PICTURE_TYPES, true );
	}

	/**
	 * The reference pictures of the active style, for a picture order. A picture that is gone is
	 * left out, so that an order never fails on it.
	 *
	 * @param int $most How many at most.
	 * @return int[] Attachments.
	 */
	public static function pictures( int $most = self::MAX_IMAGES ): array {
		$pictures = array();
		foreach ( self::active()['images'] as $image ) {
			if ( count( $pictures ) >= $most ) {
				break;
			}
			if ( self::picture( $image ) ) {
				$pictures[] = (int) $image;
			}
		}
		return $pictures;
	}

	/**
	 * Adds a version and stores the state in one step.
	 *
	 * @param array{draft:array<string,mixed>|null,versions:array<int,array<string,mixed>>} $state State.
	 * @param array<string,mixed>                                                           $style Checked style.
	 * @param int                                                                           $from  Version it repeats.
	 */
	private static function add( array $state, array $style, int $from ): int {
		$last = (int) array_key_last( $state['versions'] );
		if ( ( $state['versions'][ $last ]['style'] ?? self::defaults() ) !== $style ) {
			++$last;
			$state['versions'][ $last ] = array(
				'style' => $style,
				'time'  => time(),
				'from'  => $from,
			);
			$state['versions']          = self::prune( $state['versions'] );
		}
		update_option( self::OPTION, $state, false );
		return $last;
	}

	/**
	 * Drops the oldest versions beyond the limit, except those that are referred to.
	 *
	 * @param array<int,array<string,mixed>> $versions Versions, oldest first.
	 * @return array<int,array<string,mixed>>
	 */
	private static function prune( array $versions ): array {
		global $wpdb;
		$excess = count( $versions ) - self::MAX_VERSIONS;
		if ( $excess <= 0 ) {
			return $versions;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must see entries of every post type and state.
		$used = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ) );
		// The newest one is the active one.
		$free = array_diff( array_slice( array_keys( $versions ), 0, -1 ), $used );
		return array_diff_key( $versions, array_flip( array_slice( $free, 0, $excess ) ) );
	}

	/**
	 * The stored option in its expected shape.
	 *
	 * @return array{draft:array<string,mixed>|null,versions:array<int,array{style:array<string,mixed>,time:int,from:int}>}
	 */
	private static function state(): array {
		$stored   = get_option( self::OPTION );
		$stored   = is_array( $stored ) ? $stored : array();
		$versions = array();
		foreach ( is_array( $stored['versions'] ?? null ) ? $stored['versions'] : array() as $number => $version ) {
			$versions[ (int) $number ] = array(
				'style' => array_merge( self::defaults(), (array) ( $version['style'] ?? array() ) ),
				'time'  => (int) ( $version['time'] ?? 0 ),
				'from'  => (int) ( $version['from'] ?? 0 ),
			);
		}
		return array(
			'draft'    => is_array( $stored['draft'] ?? null ) ? array_merge( self::defaults(), $stored['draft'] ) : null,
			'versions' => $versions,
		);
	}
}

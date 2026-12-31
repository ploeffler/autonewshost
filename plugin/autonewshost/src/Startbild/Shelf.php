<?php
/**
 * Pictures that are there already, to be chosen instead of uploading or ordering one.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Fal\Module as Area;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\Shelf\Rooms;
use Autonewshost\Fal\Shelf\Shelf as FalShelf;
use Autonewshost\Fal\Takeover;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Studio\Files;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Sources of pictures a person may choose from: start pictures of the same person, pictures of
 * the studio, the media library (only with the WordPress right `upload_files`) and the collection
 * of the newsroom at fal (only administrators). The browser only gets what this class allows, and
 * every choice is checked here again before anything is stored. Nothing is ordered or deleted.
 */
final class Shelf {

	public const START  = 'startbilder';
	public const STUDIO = 'studio';
	public const MEDIA  = 'mediathek';
	public const FAL    = 'fal';

	public const SOURCES = array( self::START, self::STUDIO, self::MEDIA, self::FAL );

	/**
	 * Pictures one look at a source answers with.
	 */
	public const PER_PAGE = 24;

	/**
	 * Kinds of picture a show may use.
	 */
	private const TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

	/**
	 * The sources, with the reason where one is not open to this person.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $studio   Studio of the show, 0 for none.
	 * @param int   $person   Staff id of the picture, 0 for none.
	 * @param int   $newsroom Newsroom whose collection fal shows, 0 for none.
	 * @param int   $partner  Second staff id of a picture with two presenters, 0 for none.
	 * @return array<string,array{source:string,label:string,why:string}> `why` is empty where the source is open.
	 */
	public static function sources( Actor $actor, int $studio, int $person, int $newsroom, int $partner = 0 ): array {
		$member = $person > 0 ? Repository::member( $person ) : null;
		$second = $partner > 0 ? Repository::member( $partner ) : null;
		$sees   = $member && NewsroomGuard::sees( $actor, $member->newsroom_id );
		$both   = $sees && ( ! $second || NewsroomGuard::sees( $actor, $second->newsroom_id ) );
		return array(
			self::START  => array(
				'source' => self::START,
				'label'  => $second ? __( 'Start pictures of both presenters', 'autonewshost' ) : __( 'Start pictures of this person', 'autonewshost' ),
				'why'    => $both ? '' : ( $second ? __( 'These presenters have no start pictures you may see.', 'autonewshost' ) : __( 'This person has no start pictures you may see.', 'autonewshost' ) ),
			),
			self::STUDIO => array(
				'source' => self::STUDIO,
				'label'  => __( 'Pictures of the studio', 'autonewshost' ),
				'why'    => $studio > 0 ? '' : __( 'The studio is not known.', 'autonewshost' ),
			),
			self::MEDIA  => array(
				'source' => self::MEDIA,
				'label'  => __( 'Media library', 'autonewshost' ),
				'why'    => user_can( $actor->user_id, 'upload_files' ) ? '' : __( 'The media library is not open to you.', 'autonewshost' ),
			),
			self::FAL    => array(
				'source' => self::FAL,
				'label'  => __( 'Collection at fal', 'autonewshost' ),
				'why'    => self::fal_ready( $newsroom ) ? '' : __( 'Only the administration may choose from fal.', 'autonewshost' ),
			),
		);
	}

	/**
	 * What a source offers. Nothing is stored, nothing is ordered.
	 *
	 * @param Actor  $actor    Who asks.
	 * @param int    $studio   Studio of the show, 0 for none.
	 * @param int    $person   Staff id of the picture, 0 for none.
	 * @param int    $newsroom Newsroom whose collection fal shows, 0 for none.
	 * @param string $source   One of SOURCES.
	 * @param string $search   Words for the media library, empty for the newest.
	 * @param string $format   One of Settings::FORMATS.
	 * @param int    $partner  Second staff id of a picture with two presenters, 0 for none.
	 * @return array{sources:array<string,array{source:string,label:string,why:string}>,source:string,search:string,pictures:array<int,array<string,mixed>>,more:bool,cursor:string}|\WP_Error
	 */
	public static function data( Actor $actor, int $studio, int $person, int $newsroom, string $source, string $search, string $format, int $partner = 0 ) {
		$source  = sanitize_key( $source );
		$sources = self::sources( $actor, $studio, $person, $newsroom, $partner );
		if ( ! isset( $sources[ $source ] ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such source of pictures.', 'autonewshost' ) ) );
		}
		if ( '' !== $sources[ $source ]['why'] ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, $sources[ $source ]['why'] );
		}
		$search   = trim( sanitize_text_field( $search ) );
		$pictures = match ( $source ) {
			self::START  => self::start_pictures( $actor, $person, $format, $partner ),
			self::STUDIO => self::studio_pictures( $studio, $format ),
			self::MEDIA  => self::media_pictures( $search, $format ),
			default      => self::fal_pictures( $newsroom, '', $format ),
		};
		if ( is_wp_error( $pictures ) ) {
			return $pictures;
		}
		return array(
			'sources'  => $sources,
			'source'   => $source,
			'search'   => $search,
			'pictures' => $pictures['pictures'],
			'more'     => $pictures['more'],
			'cursor'   => (string) ( $pictures['cursor'] ?? '' ),
		);
	}

	/**
	 * Checks a picture that is here already. Nothing is stored.
	 *
	 * @param Actor  $actor   Who asks.
	 * @param int    $studio  Studio of the show, 0 for none.
	 * @param int    $person  Staff id of the picture, 0 for none.
	 * @param string $source  One of START, STUDIO or MEDIA.
	 * @param int    $id      Attachment the browser sends.
	 * @param string $format  One of Settings::FORMATS.
	 * @param int    $partner Second staff id of a picture with two presenters, 0 for none.
	 * @return int|\WP_Error The attachment.
	 */
	public static function attachment( Actor $actor, int $studio, int $person, string $source, int $id, string $format, int $partner = 0 ) {
		$source  = sanitize_key( $source );
		$sources = self::sources( $actor, $studio, $person, 0, $partner );
		if ( ! in_array( $source, array( self::START, self::STUDIO, self::MEDIA ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such source of pictures.', 'autonewshost' ) ) );
		}
		if ( '' !== $sources[ $source ]['why'] ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, $sources[ $source ]['why'] );
		}
		if ( $id <= 0 ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture.', 'autonewshost' ) ) );
		}
		if ( self::MEDIA !== $source ) {
			// Exactly the pictures this person may see, not any number the browser sends.
			$allowed = self::START === $source ? self::start_ids( $actor, $person, $partner ) : array_values( Poses::rooms( $studio ) );
			if ( ! in_array( $id, array_map( 'intval', $allowed ), true ) ) {
				return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'This picture is not at your disposal.', 'autonewshost' ) );
			}
		}
		$refusal = self::usable( $id, $format );
		return $refusal ?? $id;
	}

	/**
	 * Takes one picture of the collection of the newsroom at fal into the media library. Asked at
	 * fal again, so that no address comes from the browser.
	 *
	 * @param Actor  $actor    Who asks.
	 * @param int    $newsroom Newsroom whose collection it is.
	 * @param string $id       Id of the picture at fal.
	 * @param string $cursor   The page it was on, as fal told it.
	 * @param string $format   One of Settings::FORMATS.
	 * @return int|\WP_Error Attachment.
	 */
	public static function fal( Actor $actor, int $newsroom, string $id, string $cursor, string $format ) {
		if ( ! self::fal_ready( $newsroom ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only the administration may choose from fal.', 'autonewshost' ) );
		}
		$id = sanitize_text_field( $id );
		if ( '' === $id ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture.', 'autonewshost' ) ) );
		}
		$found = self::fal_pictures( $newsroom, sanitize_text_field( $cursor ), $format );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$picture = array_column( $found['pictures'], null, 'key' )[ $id ] ?? null;
		if ( ! $picture ) {
			return NewsroomGuard::invalid( array( __( 'This picture no longer belongs to the collection. Load it again.', 'autonewshost' ) ) );
		}
		$here = self::from_fal( $picture['url'] );
		if ( $here ) {
			return self::usable( $here, $format ) ?? $here;
		}
		$added = Importer::add( $picture['url'], Takeover::collection_origin( self::collection( $newsroom ), $id ), '' === $picture['name'] ? 'fal' : $picture['name'], $actor->user_id );
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		return self::usable( (int) $added, $format ) ?? (int) $added;
	}

	/**
	 * Checks one picture against the kind and the shape of a format.
	 *
	 * @param int    $id     Attachment.
	 * @param string $format One of Settings::FORMATS.
	 * @return \WP_Error|null
	 */
	public static function usable( int $id, string $format ): ?\WP_Error {
		$error = self::readable( $id );
		return $error ?? self::shape( $id, $format );
	}

	/**
	 * Whether a file is a picture of a kind and a size a show may use.
	 *
	 * @param int $id Attachment.
	 * @return \WP_Error|null
	 */
	private static function readable( int $id ): ?\WP_Error {
		if ( 'attachment' !== get_post_type( $id ) || ! in_array( (string) get_post_mime_type( $id ), self::TYPES, true ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) ) );
		}
		$file = (string) get_attached_file( $id );
		if ( '' === $file || ! is_file( $file ) ) {
			return NewsroomGuard::invalid( array( __( 'This picture can no longer be read.', 'autonewshost' ) ) );
		}
		if ( filesize( $file ) > Studios::max_bytes( 'background' ) ) {
			/* translators: %d: size in megabytes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The file must not be larger than %d MB.', 'autonewshost' ), Studios::max_bytes( 'background' ) >> 20 ) ) );
		}
		return null;
	}

	/**
	 * Whether a picture has the shape the format needs. Nothing is cut.
	 *
	 * @param int    $id     Attachment.
	 * @param string $format One of Settings::FORMATS.
	 * @return \WP_Error|null
	 */
	private static function shape( int $id, string $format ): ?\WP_Error {
		$size = wp_getimagesize( (string) get_attached_file( $id ) );
		if ( ! $size ) {
			return NewsroomGuard::invalid( array( __( 'This picture can no longer be read.', 'autonewshost' ) ) );
		}
		if ( self::fits( (int) $size[0], (int) $size[1], $format ) ) {
			return null;
		}
		return NewsroomGuard::invalid( array( Settings::PORTRAIT === $format ? __( 'This picture must be upright, best in 9:16.', 'autonewshost' ) : __( 'This picture must be landscape, best in 16:9.', 'autonewshost' ) ) );
	}

	/**
	 * Whether width and height suit the format.
	 *
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $format One of Settings::FORMATS.
	 */
	private static function fits( int $width, int $height, string $format ): bool {
		return Settings::PORTRAIT === $format ? $height > $width : $width > $height;
	}

	/**
	 * Attachments of the start pictures of a person, in the shows this person may see.
	 *
	 * @param Actor $actor   Who asks.
	 * @param int   $person  Staff id.
	 * @param int   $partner Second staff id of a picture with two presenters, 0 for none.
	 * @return int[]
	 */
	private static function start_ids( Actor $actor, int $person, int $partner = 0 ): array {
		$member = $person > 0 ? Repository::member( $person ) : null;
		$second = $partner > 0 ? Repository::member( $partner ) : null;
		if ( ! $member || ( $partner > 0 && ! $second ) || ! NewsroomGuard::sees( $actor, $member->newsroom_id ) || ( $second && ! NewsroomGuard::sees( $actor, $second->newsroom_id ) ) ) {
			return array();
		}
		$ids = array_map( 'intval', array_merge( $member->images, $second ? $second->images : array() ) );
		foreach ( Studios::shows() as $show ) {
			if ( NewsroomGuard::deny( $actor, Capabilities::VIEW, (int) $show['newsroom_id'] ) ) {
				continue;
			}
			foreach ( Pictures::all( (int) $show['id'] )['cells'] as $key => $cell ) {
				$parts = Needs::parts( (string) $key );
				if ( ! empty( $cell['image'] ) && ( $parts['person'] === $person || ( $partner > 0 && $parts['partner'] === $partner ) ) ) {
					$ids[] = (int) $cell['image'];
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Start pictures of a person as the workspace shows them.
	 *
	 * @param Actor  $actor   Who asks.
	 * @param int    $person  Staff id.
	 * @param string $format  One of Settings::FORMATS.
	 * @param int    $partner Second staff id of a picture with two presenters, 0 for none.
	 * @return array{pictures:array<int,array<string,mixed>>,more:bool}
	 */
	private static function start_pictures( Actor $actor, int $person, string $format, int $partner = 0 ): array {
		$people   = array_values( array_filter( array( $person, $partner ) ) );
		$pictures = array();
		foreach ( self::start_ids( $actor, $person, $partner ) as $id ) {
			$entry = self::shown( $id, $format );
			if ( $entry ) {
				$pictures[] = $entry + array( 'where' => (string) Repository::member( self::owner( $id, $people ) )?->name );
			}
		}
		return self::page( $pictures );
	}

	/**
	 * Whose picture it is, out of the people one picture of the show may show.
	 *
	 * @param int   $image  Attachment.
	 * @param int[] $people Staff ids.
	 */
	private static function owner( int $image, array $people ): int {
		foreach ( $people as $person ) {
			if ( in_array( $image, array_map( 'intval', Repository::member( $person )?->images ?? array() ), true ) ) {
				return $person;
			}
		}
		return (int) ( $people[0] ?? 0 );
	}

	/**
	 * Pictures of a studio, with the source and the rights they were stored with.
	 *
	 * @param int    $studio Studio, 0 for none.
	 * @param string $format One of Settings::FORMATS.
	 * @return array{pictures:array<int,array<string,mixed>>,more:bool}
	 */
	private static function studio_pictures( int $studio, string $format ): array {
		$data     = $studio > 0 ? Studios::get( $studio ) : array();
		$labels   = Studios::scene_labels();
		$pictures = array();
		foreach ( Poses::rooms( $studio ) as $slot => $id ) {
			$entry = self::shown( $id, $format );
			if ( ! $entry ) {
				continue;
			}
			$stored     = 'background' === $slot ? ( $data['media']['background'] ?? array() ) : ( $data['scenes'][ $slot ] ?? array() );
			$pictures[] = $entry + array(
				'where'  => 'background' === $slot ? __( 'Background of the studio', 'autonewshost' ) : ( $labels[ $slot ] ?? $slot ),
				'source' => (string) ( $stored['source'] ?? '' ),
				'rights' => (string) ( $stored['rights'] ?? '' ),
			);
		}
		return array(
			'pictures' => $pictures,
			'more'     => false,
		);
	}

	/**
	 * Pictures of the media library, searched by their title.
	 *
	 * @param string $search Words, empty for the newest.
	 * @param string $format One of Settings::FORMATS.
	 * @return array{pictures:array<int,array<string,mixed>>,more:bool}
	 */
	private static function media_pictures( string $search, string $format ): array {
		$found    = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => self::TYPES,
				'numberposts'    => self::PER_PAGE + 1,
				's'              => $search,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$pictures = array();
		foreach ( array_slice( array_map( 'intval', $found ), 0, self::PER_PAGE ) as $id ) {
			$entry = self::shown( $id, $format );
			if ( $entry ) {
				$pictures[] = $entry + array( 'where' => get_the_title( $id ) );
			}
		}
		return array(
			'pictures' => $pictures,
			'more'     => count( $found ) > self::PER_PAGE,
		);
	}

	/**
	 * Pictures of the collection of a newsroom at fal.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param string $cursor   Where to go on.
	 * @param string $format   One of Settings::FORMATS.
	 * @return array{pictures:array<int,array<string,mixed>>,more:bool}|\WP_Error
	 */
	private static function fal_pictures( int $newsroom, string $cursor, string $format ) {
		$connection = Library::connection();
		$collection = self::collection( $newsroom );
		if ( '' === $collection || ! $connection ) {
			return NewsroomGuard::invalid( array( __( 'There is no collection of this newsroom at fal.', 'autonewshost' ) ) );
		}
		try {
			$page = ( new Library( $connection ) )->pictures( $collection, $cursor );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'anh_fal_unavailable', $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.
		}
		$pictures = array();
		foreach ( $page['items'] as $item ) {
			if ( ! self::fits( (int) $item['width'], (int) $item['height'], $format ) ) {
				continue;
			}
			$pictures[] = array(
				'key'     => (string) $item['id'],
				'name'    => (string) $item['title'],
				'url'     => (string) $item['url'],
				'preview' => (string) $item['url'],
				'where'   => __( 'Collection at fal', 'autonewshost' ),
			);
		}
		return array(
			'pictures' => $pictures,
			'more'     => '' !== $page['cursor'],
			'cursor'   => (string) $page['cursor'],
		);
	}

	/**
	 * One picture as the workspace shows it, null if it does not suit the format.
	 *
	 * @param int    $id     Attachment.
	 * @param string $format One of Settings::FORMATS.
	 * @return array{id:int,name:string,url:string,preview:string}|null
	 */
	private static function shown( int $id, string $format ): ?array {
		if ( self::usable( $id, $format ) ) {
			return null;
		}
		return array(
			'id'      => $id,
			'name'    => Files::describe( $id )['name'],
			'url'     => (string) wp_get_attachment_url( $id ),
			'preview' => (string) wp_get_attachment_image_url( $id, 'medium' ),
		);
	}

	/**
	 * The first pictures of a list, and whether there are more.
	 *
	 * @param array<int,array<string,mixed>> $pictures Pictures.
	 * @return array{pictures:array<int,array<string,mixed>>,more:bool}
	 */
	private static function page( array $pictures ): array {
		return array(
			'pictures' => array_slice( $pictures, 0, self::PER_PAGE ),
			'more'     => count( $pictures ) > self::PER_PAGE,
		);
	}

	/**
	 * A picture that was taken over from fal before, so that nothing is stored twice.
	 *
	 * @param string $url Address at fal.
	 * @return int Attachment, 0 for none.
	 */
	private static function from_fal( string $url ): int {
		$found = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 5,
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup when a picture is chosen.
				'meta_query'  => array(
					array(
						'key'     => Importer::META,
						'value'   => $url,
						'compare' => 'LIKE',
					),
				),
			)
		);
		foreach ( array_map( 'intval', $found ) as $id ) {
			$origin = get_post_meta( $id, Importer::META, true );
			// What was made here is left out: a part cut out of a picture carries the address of the whole one.
			if ( is_array( $origin ) && 'generated' !== ( $origin['kind'] ?? '' ) && ( $origin['url'] ?? '' ) === $url && wp_attachment_is_image( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Id of the collection of a newsroom at fal, empty for none.
	 *
	 * @param int $newsroom Newsroom.
	 */
	private static function collection( int $newsroom ): string {
		$found = Repository::find( $newsroom );
		$c     = FalShelf::connection();
		return $found && $c ? Rooms::collection( $found->id, $c ) : '';
	}

	/**
	 * Whether the collection at fal may be used.
	 *
	 * @param int $newsroom Newsroom, 0 for none.
	 */
	private static function fal_ready( int $newsroom ): bool {
		return $newsroom > 0 && current_user_can( Area::CAPABILITY ) && null !== Library::connection();
	}
}

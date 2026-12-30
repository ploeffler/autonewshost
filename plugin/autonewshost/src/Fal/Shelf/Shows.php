<?php
/**
 * Keeps the start pictures of every show at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures as StartPictures;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * They lie in a collection of the show inside the collection of its newsroom. It is known by its
 * id only and keeps its name when the show gets another one. If the newsroom gets another
 * collection, or the show another newsroom, there is one in the new place as well.
 */
final class Shows implements Handler {

	/**
	 * What is known, by connection id; see blank(). People and newsrooms use the same key.
	 */
	private const META = '_anh_fal_shelf';

	private const MAX_NAME = 255;

	/**
	 * Seconds after which the rest of the pictures is left to the next run.
	 */
	private const BUDGET = 40;

	/**
	 * Hooks everything that can change which pictures are kept and where.
	 */
	public static function register(): void {
		add_filter( 'anh_fal_shelf_handlers', array( self::class, 'add_handler' ) );
		add_action( 'save_post_' . PostType::NAME, array( self::class, 'saved' ), 10, 1 );
		add_action( 'added_post_meta', array( self::class, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( self::class, 'meta_changed' ), 10, 3 );
	}

	/**
	 * Filter `anh_fal_shelf_handlers`.
	 *
	 * @param mixed $handlers Handlers by post type.
	 * @return array<string,mixed>
	 */
	public static function add_handler( $handlers ): array {
		return array( PostType::NAME => self::class ) + (array) $handlers;
	}

	/**
	 * A show may belong to another newsroom now.
	 *
	 * @param mixed $id Show.
	 */
	public static function saved( $id ): void {
		if ( self::pictures( (int) $id ) ) {
			Queue::add( (int) $id );
		}
	}

	/**
	 * Marks shows as due whose pictures, newsroom collection or people have changed.
	 *
	 * @param mixed  $meta_id Unused.
	 * @param int    $id      Post.
	 * @param string $key     Meta key.
	 */
	public static function meta_changed( $meta_id, $id, $key ): void {
		if ( ! in_array( $key, array( StartPictures::META, self::META, Statement::META ), true ) ) {
			return;
		}
		$c = Shelf::connection();
		if ( ! $c ) {
			return;
		}
		$id   = (int) $id;
		$type = get_post_type( $id );
		if ( StartPictures::META === $key && PostType::NAME === $type ) {
			// The entry changes with every order as well.
			$known = self::read( $id, $c );
			if ( self::pictures( $id ) !== $known['pictures'] ) {
				Queue::add( $id );
			}
		} elseif ( self::META === $key && PostTypes::NEWSROOM === $type ) {
			$parent = Rooms::collection( $id, $c );
			foreach ( '' === $parent ? array() : Shelf::posts( array( PostType::NAME ) ) as $show ) {
				$known = self::read( $show, $c );
				if ( $parent !== $known['parent'] && self::pictures( $show ) && (int) ( Template::get( $show )['newsroom_id'] ?? 0 ) === $id ) {
					Queue::add( $show );
				}
			}
		} elseif ( Statement::META === $key && PostTypes::STAFF === $type ) {
			foreach ( Shelf::posts( array( PostType::NAME ) ) as $show ) {
				foreach ( array_keys( self::pictures( $show ) ) as $cell ) {
					if ( Needs::parts( $cell )['person'] === $id ) {
						Queue::add( $show );
						break;
					}
				}
			}
		}
	}

	/** {@inheritDoc} */
	public static function state( int $id, Connection $c ): string {
		return self::read( $id, $c )['state'];
	}

	/** {@inheritDoc} */
	public static function process( int $id, Connection $c ): void {
		$show = Template::get( $id );
		if ( ! $show ) {
			return;
		}
		$pictures = self::pictures( $id );
		$allowed  = array_unique( array_filter( $pictures, static fn( int $image, string $cell ): bool => self::may( Needs::parts( $cell )['person'], $image ), ARRAY_FILTER_USE_BOTH ) );
		$parent   = Rooms::collection( (int) $show['newsroom_id'], $c );
		$known    = array(
			'pictures' => $pictures,
			'parent'   => $parent,
			'again'    => 0,
			'reason'   => '',
		) + self::read( $id, $c );
		if ( '' === $parent || ! $allowed ) {
			// A newsroom without a collection marks its shows as due when it gets one.
			self::write( $id, $c, array( 'state' => '' !== $parent && $pictures ? Shelf::HELD : '' ) + $known );
			return;
		}
		self::write( $id, $c, $known );
		$room = $known['rooms'][ $parent ]['id'] ?? '';
		if ( '' === $room ) {
			$room = self::make( $id, $c, $known, $parent, (string) $show['title'] );
		} elseif ( ! Shelf::provider( $c )->collection( $room ) ) {
			// Deleted there on purpose, so it is not made again. Videos get their pictures all the same.
			self::write( $id, $c, array( 'state' => Shelf::GONE ) + $known );
			return;
		}
		$end = time() + self::BUDGET;
		foreach ( $allowed as $image ) {
			if ( time() >= $end ) {
				Queue::add( $id );
				return;
			}
			Pictures::place( $image, $c, $room, true );
		}
		self::write( $id, $c, array( 'state' => Shelf::STORED ) + self::read( $id, $c ) );
	}

	/** {@inheritDoc} */
	public static function failed( int $id, Connection $c, string $reason, int $again ): void {
		self::write(
			$id,
			$c,
			array(
				'state'  => Shelf::FAILED,
				'reason' => $reason,
				'again'  => $again,
			) + self::read( $id, $c )
		);
	}

	/**
	 * Address of a picture for a video. Checks that it can be loaded and uploads the picture
	 * again if not.
	 *
	 * @param int    $attachment Attachment, 0 if unknown.
	 * @param int    $person     Who is in it.
	 * @param string $file       File the video is to begin with.
	 * @param string $key        Key the video is ordered with.
	 * @return string Empty if the picture is not kept at this account or must not be.
	 * @throws RelayError If the upload fails.
	 */
	public static function for_video( int $attachment, int $person, string $file, string $key ): string {
		$c = Shelf::connection();
		if ( ! $c || ! $attachment || ! hash_equals( $c->get( 'key' ), $key ) || get_attached_file( $attachment ) !== $file || ! self::may( $person, $attachment ) ) {
			return '';
		}
		return Pictures::fitting( $attachment, $c, true );
	}

	/**
	 * Whether a picture of a person may be kept at fal.
	 *
	 * @param int $person Staff id.
	 * @param int $image  Attachment.
	 */
	private static function may( int $person, int $image ): bool {
		$member = Repository::member( $person );
		return $member && '' === Statement::objection( $member, array( $image ) );
	}

	/**
	 * Start pictures in use.
	 *
	 * @param int $show Show.
	 * @return array<string,int> Attachments by name from Needs::key().
	 */
	private static function pictures( int $show ): array {
		return array_filter( array_map( static fn( array $cell ): int => (int) ( $cell['image'] ?? 0 ), StartPictures::all( $show )['cells'] ) );
	}

	/**
	 * Makes the collection, or finds the one of an attempt whose outcome was unclear.
	 *
	 * @param int                 $id     Show.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $known  What is known.
	 * @param string              $within Collection of the newsroom.
	 * @param string              $name   Name of the show.
	 * @return string Id of the collection.
	 * @throws RelayError If it fails.
	 */
	private static function make( int $id, Connection $c, array $known, string $within, string $name ): string {
		$provider = Shelf::provider( $c );
		$note     = static function ( array $room ) use ( $id, $c, $within, $known ): void {
			$known['rooms'][ $within ] = $room;
			self::write( $id, $c, $known );
		};
		$room     = $known['rooms'][ $within ] ?? array(
			'id'   => '',
			'mark' => 'anh-' . bin2hex( random_bytes( 8 ) ), // Part of its description, to find it again.
			'open' => 0,                                    // When making it was sent, until the outcome is clear.
		);
		if ( $room['open'] ) {
			$found = $provider->collections();
			foreach ( $found['items'] as $item ) {
				if ( str_contains( $item['description'], $room['mark'] ) ) {
					$room['id'] = $item['id'];
				}
			}
			if ( '' === $room['id'] && ( ! $found['complete'] || $room['open'] > time() - People::SETTLED ) ) {
				throw new RelayError( __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' ) );
			}
		}
		if ( '' === $room['id'] ) {
			$room['open'] = time();
			$note( $room );
			try {
				$room['id'] = $provider->create_collection( mb_substr( '' === $name ? (string) $id : $name, 0, self::MAX_NAME ), 'Start pictures of a show, kept by Autonewshost (' . $room['mark'] . ')', $within )['id'];
			} catch ( RelayError $e ) {
				if ( ! $e->unclear ) {
					$note( array( 'open' => 0 ) + $room );
				}
				throw $e;
			}
		}
		$note( array( 'open' => 0 ) + $room );
		return $room['id'];
	}

	/**
	 * What is known about a show.
	 *
	 * @param int        $id Show.
	 * @param Connection $c  Connection.
	 * @return array<string,mixed>
	 */
	private static function read( int $id, Connection $c ): array {
		return Shelf::read( $id, self::META, $c->id ) + array(
			'state'    => '',
			'reason'   => '',
			'again'    => 0,       // When the next attempt is due.
			'parent'   => '',      // Collection of the newsroom at the last look.
			'pictures' => array(), // As from pictures() at the last look.
			'rooms'    => array(), // Collections of the show, by that of the newsroom: id, mark and open.
		);
	}

	/**
	 * Notes what is known.
	 *
	 * @param int                 $id    Show.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known As from read().
	 */
	private static function write( int $id, Connection $c, array $known ): void {
		Shelf::write( $id, self::META, $c->id, $known );
	}
}

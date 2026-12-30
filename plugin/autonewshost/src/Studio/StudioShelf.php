<?php
/**
 * Keeps the room and the scenes of every studio at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Relay;
use Autonewshost\Fal\RelayError;
use Autonewshost\Fal\Shelf\Handler;
use Autonewshost\Fal\Shelf\People;
use Autonewshost\Fal\Shelf\Pictures;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Fal\Shelf\Rooms;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\Takeover;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Show\PostType as Show;
use Autonewshost\Show\Template;
use Autonewshost\Style\Prompt;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * The entries themselves are the matter of FalEntries. The pictures also go into the collection
 * of every newsroom with a show in this studio. That is another way into the account, so it goes
 * on if fal refuses the entries.
 */
final class StudioShelf implements Handler {

	/**
	 * What is known about the studio as a whole, by connection id; see blank().
	 */
	private const META = '_anh_fal_shelf';

	/**
	 * What somebody has chosen for an entry and the queue has not carried out yet: action, version,
	 * and what the entry should have been at that moment (text and picture).
	 */
	private const CHOICE = '_anh_studio_fal_choice_';

	/**
	 * Written by Shelf whenever it was switched on or got another connection or key.
	 */
	private const SWITCHED = 'anh_fal_shelf_seen';

	public const OURS   = People::OURS;
	public const THEIRS = People::THEIRS;
	public const ANEW   = People::ANEW;

	/**
	 * Hooks everything that can change what fal has of a studio.
	 */
	public static function register(): void {
		add_filter( 'anh_fal_shelf_handlers', array( self::class, 'add_handler' ) );
		add_action( 'save_post_' . PostType::NAME, array( Queue::class, 'add' ), 10, 1 );
		foreach ( array( 'added_post_meta', 'updated_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'meta_changed' ), 10, 3 );
		}
		foreach ( array( 'add_option_', 'update_option_' ) as $hook ) {
			add_action( $hook . self::SWITCHED, array( self::class, 'switched' ), 10, 0 );
		}
	}

	/**
	 * Makes the queue know studios.
	 *
	 * @param mixed $handlers Post type => class.
	 * @return array<string,class-string<Handler>>
	 */
	public static function add_handler( $handlers ): array {
		return array( PostType::NAME => self::class ) + (array) $handlers;
	}

	/**
	 * Marks all studios as due. Does nothing if the shelf was switched off.
	 */
	public static function switched(): void {
		if ( Shelf::connection() ) {
			array_map( array( Queue::class, 'add' ), Shelf::posts( array( PostType::NAME ) ) );
		}
	}

	/**
	 * Marks a studio as due if it changed, or if its pictures belong into a further collection:
	 * a show was given this studio, or a newsroom has got its collection.
	 *
	 * @param mixed  $meta_id Unused.
	 * @param int    $id      Post.
	 * @param string $key     Meta key.
	 */
	public static function meta_changed( $meta_id, $id, $key ): void {
		$id   = (int) $id;
		$type = in_array( $key, array( Repository::META, Template::META, self::META ), true ) ? get_post_type( $id ) : '';
		if ( Repository::META === $key && PostType::NAME === $type ) {
			Queue::add( $id );
		} elseif ( Template::META === $key && Show::NAME === $type ) {
			$show = Template::get( $id );
			self::join( (int) ( $show['studio_id'] ?? 0 ), (int) ( $show['newsroom_id'] ?? 0 ) );
		} elseif ( self::META === $key && PostTypes::NEWSROOM === $type && Shelf::connection() ) {
			foreach ( Repository::shows() as $show ) {
				if ( (int) $show['newsroom_id'] === $id ) {
					self::join( (int) $show['studio_id'], $id );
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
		$studio = Repository::get( $id );
		if ( ! $studio ) {
			return;
		}
		$errors = array();
		try {
			self::place( $studio, $c );
		} catch ( RelayError $e ) {
			$errors[] = $e;
		}
		try {
			FalEntries::sync( $c, $id );
		} catch ( RelayError $e ) {
			$errors[] = $e;
		}
		if ( $errors ) {
			throw FalEntries::weightiest( $errors );
		}
		$state = Shelf::HELD;
		foreach ( FalRows::keys() as $key ) {
			if ( FalRows::wanted( $studio, $key ) ) {
				$row   = FalRows::read( $id, $key, $c );
				$found = FalRows::LINKED === $row['state'] ? Shelf::STORED : Shelf::GONE;
				$found = $row['theirs'] ? Shelf::CHANGED : $found;
				$state = in_array( $state, array( Shelf::HELD, Shelf::STORED ), true ) || Shelf::CHANGED === $found ? $found : $state;
			}
		}
		self::write(
			$id,
			$c,
			array(
				'state'  => $state,
				'reason' => Shelf::HELD === $state ? __( 'No scene of this studio has a picture yet.', 'autonewshost' ) : '',
				'again'  => 0,
				'at'     => time(),
			) + self::read( $id, $c )
		);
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
	 * What the workspace shows. Asks fal nothing.
	 *
	 * @param int $id Existing studio.
	 * @return array{state:string,reason:string,again:int,at:int,link:string,entries:array<int,array<string,mixed>>}|null Null while the shelf is off.
	 */
	public static function data( int $id ): ?array {
		$c = Shelf::connection();
		if ( ! $c ) {
			return null;
		}
		$studio  = Repository::get( $id );
		$known   = self::read( $id, $c );
		$waits   = Queue::waits( $id );
		$entries = array();
		foreach ( FalRows::keys() as $key ) {
			$wanted = FalRows::wanted( $studio, $key );
			$row    = FalRows::read( $id, $key, $c );
			if ( ! $wanted && ! in_array( $row['state'], array( FalRows::LINKED, FalRows::UNCLEAR ), true ) ) {
				continue;
			}
			$entries[] = self::entry( $row, $wanted, $waits, $known ) + array(
				'key'         => $key,
				'name'        => $wanted['name'] ?? $studio['title'] . FalRows::suffix( $key ),
				'description' => $wanted['description'] ?? '',
				'preview'     => $wanted ? (string) wp_get_attachment_image_url( $wanted['attachment'], 'large' ) : '',
			);
		}
		return array(
			'state'   => $waits ? Shelf::PENDING : $known['state'],
			'reason'  => $known['reason'],
			'again'   => $known['again'],
			'at'      => $known['at'],
			'link'    => Shelf::LINK,
			'entries' => $entries,
		);
	}

	/**
	 * Takes a decision of a person.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Existing studio.
	 * @param string              $key   Entry, empty for the whole studio.
	 * @param array<string,mixed> $input action (check for the whole studio; OURS, THEIRS or ANEW for an entry), version
	 *                                   (of the entry at fal, as seen on the page); for THEIRS with another picture also
	 *                                   source, rights and confirmed (right of use).
	 */
	public static function decide( Actor $actor, int $id, string $key, array $input ): ?\WP_Error {
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$c = Shelf::connection();
		if ( ! $c ) {
			return NewsroomGuard::invalid( array( __( 'Keeping studios at fal is switched off in the fal connection.', 'autonewshost' ) ) );
		}
		if ( '' === $key ) {
			Queue::add( $id );
			return null;
		}
		$action  = NewsroomGuard::text( $input['action'] ?? '' );
		$version = NewsroomGuard::text( $input['version'] ?? '' );
		$wanted  = in_array( $key, FalRows::keys(), true ) ? FalRows::wanted( Repository::get( $id ), $key ) : null;
		if ( ! $wanted ) {
			return NewsroomGuard::invalid( array( __( 'There is no picture for this entry.', 'autonewshost' ) ) );
		}
		$row     = FalRows::read( $id, $key, $c );
		$changed = $row['theirs'] && $version === $row['theirs']['version'];
		$allowed = array(
			self::OURS   => $changed,
			self::THEIRS => $changed,
			self::ANEW   => in_array( $row['state'], array( FalRows::GONE, FalRows::FOREIGN ), true ),
		);
		if ( ! ( $allowed[ $action ] ?? false ) ) {
			return self::outdated();
		}
		if ( self::THEIRS === $action ) {
			$error = self::pull( $actor, $id, $key, $c, $row, $version, $input );
			if ( $error ) {
				return $error;
			}
			$wanted = FalRows::wanted( Repository::get( $id ), $key ) ?? $wanted;
		}
		update_post_meta(
			$id,
			self::CHOICE . $key,
			array(
				'action'  => $action,
				'version' => $version,
				'text'    => $wanted['text'],
				'picture' => $wanted['picture'],
			)
		);
		NewsroomGuard::log( $actor, 'studio', $id, 'fal_shelf_' . $action, array( 'scene' => $key ) );
		Queue::add( $id );
		return null;
	}

	/**
	 * What somebody has chosen for an entry.
	 *
	 * @param int    $id  Studio.
	 * @param string $key Entry.
	 * @return array<string,string> Empty if there is nothing to carry out.
	 */
	public static function choice( int $id, string $key ): array {
		$choice = get_post_meta( $id, self::CHOICE . $key, true );
		return is_array( $choice ) ? $choice : array();
	}

	/**
	 * Forgets a choice, unless there is a newer one.
	 *
	 * @param int                  $id     Studio.
	 * @param string               $key    Entry.
	 * @param array<string,string> $choice As read at the start.
	 */
	public static function carried_out( int $id, string $key, array $choice ): void {
		if ( $choice ) {
			delete_post_meta( $id, self::CHOICE . $key, $choice );
		}
	}

	/**
	 * State of one entry for the workspace.
	 *
	 * @param array<string,mixed>      $row    What is known about it.
	 * @param array<string,mixed>|null $wanted What it should be.
	 * @param bool                     $waits  Whether the studio waits for its transfer.
	 * @param array<string,mixed>      $known  What is known about the studio.
	 * @return array{state:string,reason:string,linked:bool,theirs:array<string,mixed>|null}
	 */
	private static function entry( array $row, ?array $wanted, bool $waits, array $known ): array {
		$reason = '';
		if ( ! $wanted ) {
			$state = 'kept';
		} elseif ( $row['theirs'] ) {
			$state = Shelf::CHANGED;
		} elseif ( in_array( $row['state'], array( FalRows::GONE, FalRows::FOREIGN ), true ) ) {
			$state  = Shelf::GONE;
			$reason = FalRows::FOREIGN === $row['state'] ? __( 'The entry at fal no longer carries the mark of Autonewshost. It was not changed.', 'autonewshost' ) : '';
		} elseif ( FalRows::LINKED === $row['state'] && FalRows::same( $row, $wanted ) && '' === $row['fault'] ) {
			$state = Shelf::STORED;
		} elseif ( $waits ) {
			$state = Shelf::PENDING;
		} else {
			$state  = '' !== $row['fault'] || Shelf::FAILED === $known['state'] ? Shelf::FAILED : '';
			$reason = $row['fault'] === $known['reason'] ? '' : $row['fault']; // The studio shows that one already.
		}
		return array(
			'state'  => $state,
			'reason' => $reason,
			'linked' => FalRows::LINKED === $row['state'],
			'theirs' => $row['theirs'] ? $row['theirs'] : null,
		);
	}

	/**
	 * Takes the version of fal over into the studio: name, description and picture.
	 *
	 * @param Actor               $actor   Who acts, with the right to change the studio.
	 * @param int                 $id      Studio.
	 * @param string              $key     Entry.
	 * @param Connection          $c       Connection.
	 * @param array<string,mixed> $row     What is known about the entry.
	 * @param string              $version Version the person has seen.
	 * @param array<string,mixed> $input   As for decide().
	 */
	private static function pull( Actor $actor, int $id, string $key, Connection $c, array $row, string $version, array $input ): ?\WP_Error {
		try {
			$entry = ( new Relay( $c ) )->find( $row['id'] );
		} catch ( RelayError $e ) {
			return new \WP_Error( 'anh_unavailable', $e->getMessage() );
		}
		if ( ! $entry || ! FalEntries::own( $entry, $row, $key ) || FalEntries::version( $entry ) !== $version ) {
			Queue::add( $id );
			return self::outdated();
		}
		$studio = self::with_texts( Repository::get( $id ), $key, $entry );
		if ( is_wp_error( $studio ) ) {
			return $studio;
		}
		$first = $entry['references'][0] ?? null;
		$added = 0;
		if ( $first && ! FalEntries::ours( $first, $row ) ) {
			$source = sanitize_text_field( NewsroomGuard::text( $input['source'] ?? '' ) );
			$rights = sanitize_text_field( NewsroomGuard::text( $input['rights'] ?? '' ) );
			$errors = array();
			if ( true !== filter_var( $input['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
				$errors[] = __( 'Confirm that you may use the pictures and that they do not imitate a real person without consent.', 'autonewshost' );
			}
			if ( '' === $source || '' === $rights ) {
				$errors[] = __( 'Source and rights are required for every file.', 'autonewshost' );
			}
			if ( $errors ) {
				return NewsroomGuard::invalid( $errors );
			}
			$scene   = FalRows::scene( $studio, $key );
			$picture = Takeover::stored( array_column( $studio['scenes'], 'id' ), $first['url'] );
			if ( ! $picture ) {
				$origin  = array(
					'kind' => 'scene',
					'id'   => $entry['id'],
				);
				$picture = Importer::add( $first['url'], $origin, $studio['title'] . FalRows::suffix( $scene ), $actor->user_id );
				if ( is_wp_error( $picture ) ) {
					return $picture;
				}
				$added = $picture;
			}
			$studio['scenes'][ $scene ] = array(
				'id'     => $picture,
				'source' => $source,
				'rights' => $rights,
			) + $studio['scenes'][ $scene ];
		}
		// Shows that are left out would lose the studio.
		$saved = StudioActions::save( $actor, array( 'shows' => array_keys( Repository::shows_of( $id ) ) ) + $studio, $id );
		if ( ! is_wp_error( $saved ) ) {
			return null;
		}
		if ( $added ) {
			wp_delete_attachment( $added, true ); // Stored a moment ago in this request, nothing uses it.
		}
		return $saved;
	}

	/**
	 * The studio with name and description of an entry. The texts of the whole studio, which end
	 * the description of a scene, change only with the entry of the room.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @param string              $key    Entry.
	 * @param array<string,mixed> $entry  Entry at fal.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function with_texts( array $studio, string $key, array $entry ) {
		$suffix = FalRows::suffix( $key );
		if ( '' === $suffix || str_ends_with( $entry['name'], $suffix ) ) {
			$studio['title'] = substr( $entry['name'], 0, strlen( $entry['name'] ) - strlen( $suffix ) );
		}
		$text  = trim( str_replace( "\r\n", "\n", $entry['description'] ) );
		$whole = $text;
		$ends  = FalRows::ENVIRONMENT === $key ? array( $studio['style_text'] ) : array( $studio['style_text'], $studio['environment'] );
		foreach ( array_filter( $ends ) as $end ) {
			if ( ! str_ends_with( "\n" . $text, "\n" . $end ) ) {
				break;
			}
			$text = rtrim( substr( $text, 0, strlen( $text ) - strlen( $end ) ) );
		}
		if ( mb_strlen( $text ) > Prompt::MAX_LENGTH ) {
			/* translators: %d: highest number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The description at fal is too long for this studio (at most %d characters). Shorten it there, or use the version of Autonewshost.', 'autonewshost' ), Prompt::MAX_LENGTH ) ) );
		}
		if ( FalRows::ENVIRONMENT !== $key ) {
			$studio['scenes'][ $key ]['prompt'] = $text;
			return $studio;
		}
		if ( '' !== $studio['style_text'] && $text === $whole ) {
			$studio['style_text'] = ''; // The description at fal stands for both texts.
		}
		$studio['environment'] = $text;
		return $studio;
	}

	/**
	 * Puts the pictures into the collection of every newsroom with a show in this studio.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @param Connection          $c      Connection.
	 * @throws RelayError If it fails.
	 */
	private static function place( array $studio, Connection $c ): void {
		$pictures = array_filter( array_unique( array_column( $studio['scenes'], 'id' ) ), array( Pictures::class, 'file' ) );
		foreach ( array_unique( array_map( 'intval', array_column( Repository::shows_of( $studio['id'] ), 'newsroom_id' ) ) ) as $newsroom ) {
			$collection = Rooms::collection( $newsroom, $c );
			if ( '' === $collection ) {
				continue; // As soon as there is one, meta_changed() marks the studio again.
			}
			foreach ( $pictures as $picture ) {
				try {
					Pictures::place( $picture, $c, $collection );
				} catch ( RelayError $e ) {
					if ( 404 !== $e->status ) {
						throw $e;
					}
					Queue::add( $newsroom ); // The collection may be gone; its newsroom shows that.
					continue 2;
				}
			}
			$known = self::read( $studio['id'], $c );

			$known['rooms'][ $newsroom ] = $collection;
			self::write( $studio['id'], $c, $known );
		}
	}

	/**
	 * Marks a studio as due if its pictures are not yet in the collection of a newsroom.
	 *
	 * @param int $id       Studio, 0 for the standard studio.
	 * @param int $newsroom Newsroom.
	 */
	private static function join( int $id, int $newsroom ): void {
		$c = $id ? Shelf::connection() : null;
		if ( ! $c || PostType::NAME !== get_post_type( $id ) ) {
			return;
		}
		$collection = Rooms::collection( $newsroom, $c );
		if ( '' !== $collection && ( self::read( $id, $c )['rooms'][ $newsroom ] ?? '' ) !== $collection ) {
			Queue::add( $id );
		}
	}

	/**
	 * The error if a person has decided about something that is no longer so.
	 */
	private static function outdated(): \WP_Error {
		return NewsroomGuard::invalid( array( __( 'The state of this entry has changed in the meantime. Look at it again.', 'autonewshost' ) ) );
	}

	/**
	 * Nothing known.
	 *
	 * @return array<string,mixed>
	 */
	private static function blank(): array {
		return array(
			'state'  => '',
			'reason' => '',
			'again'  => 0,       // When the next attempt is due.
			'at'     => 0,       // When it was compared the last time.
			'rooms'  => array(), // Newsroom => collection its pictures were put into.
		);
	}

	/**
	 * What is known about a studio.
	 *
	 * @param int        $id Studio.
	 * @param Connection $c  Connection.
	 * @return array<string,mixed> As from blank().
	 */
	private static function read( int $id, Connection $c ): array {
		return Shelf::read( $id, self::META, $c->id ) + self::blank();
	}

	/**
	 * Notes what is known.
	 *
	 * @param int                 $id    Studio.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known As from blank().
	 */
	private static function write( int $id, Connection $c, array $known ): void {
		Shelf::write( $id, self::META, $c->id, $known );
	}
}

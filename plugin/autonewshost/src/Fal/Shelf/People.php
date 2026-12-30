<?php
/**
 * Keeps every person of the team as one character at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\RelayError;
use Autonewshost\Fal\Takeover;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Staff\Presenters;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * The entry at fal is read before every change. If it is not as Autonewshost left it, nothing is
 * changed until somebody has chosen which version counts. Nothing is ever deleted at fal.
 *
 * The voice of the person (class Voice) is transferred here as well, because the queue has one
 * handler per kind of post. Both have their own state, and neither waits for the other.
 */
final class People implements Handler {

	/**
	 * What is known, by connection id; see blank().
	 */
	public const META = '_anh_fal_shelf';

	/**
	 * What somebody has chosen and the queue has not carried out yet: action, version and
	 * hash of the person at that moment.
	 */
	private const CHOICE = '_anh_fal_shelf_choice';

	/**
	 * Choices: the version of Autonewshost counts, that of fal counts, make a new entry.
	 */
	public const OURS   = 'anh';
	public const THEIRS = 'fal';
	public const ANEW   = 'new';

	/**
	 * Answers to the question what happens to the entry a person has, if another character is chosen.
	 */
	public const SWITCH = 'switch';
	public const KEEP   = 'keep';

	private const MAX_NAME    = 255;
	private const MAX_TEXT    = 2000;
	private const MAX_IMAGES  = 20;
	private const MARK_LENGTH = 40;

	/**
	 * Seconds after which a request without an answer cannot arrive any more.
	 */
	public const SETTLED = 180;

	/**
	 * Seconds a click waits for a running transfer.
	 */
	private const PATIENCE = 5;

	/**
	 * What failed in the last run of process(): `voice` and `character`, by staff id.
	 *
	 * @var array<int,array<string,RelayError>>
	 */
	private static array $errors = array();

	/**
	 * Hooks everything that can change what a character shows.
	 */
	public static function register(): void {
		add_action( 'save_post_' . PostTypes::STAFF, array( Queue::class, 'add' ), 10, 1 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'meta_changed' ), 10, 3 );
		}
	}

	/**
	 * Marks a person as due if a field changed that matters here.
	 *
	 * @param mixed  $meta_id Unused.
	 * @param int    $id      Post.
	 * @param string $key     Meta key.
	 */
	public static function meta_changed( $meta_id, $id, $key ): void {
		if ( in_array( $key, array( Repository::META_IMAGES, Repository::META_ROLE, Repository::META_ACTIVE, Presenters::META_APPEARANCE, Takeover::META, Statement::META ), true ) && PostTypes::STAFF === get_post_type( $id ) ) {
			Queue::add( (int) $id );
		}
	}

	/**
	 * State of the character, or that of the voice if only that is at fal.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 */
	public static function state( int $id, Connection $c ): string {
		$state = self::read( $id, $c )['state'];
		$voice = Voice::state( $id, $c );
		return '' === $voice || in_array( $state, array( Shelf::STORED, Shelf::CHANGED, Shelf::GONE ), true ) ? $state : $voice;
	}

	/** {@inheritDoc} */
	public static function process( int $id, Connection $c ): void {
		self::$errors = array();
		$errors       = array();
		// The voice first: it is one short text, the pictures can take long.
		foreach ( array(
			'voice'     => array( Voice::class, 'process' ),
			'character' => array( self::class, 'character' ),
		) as $part => $transfer ) {
			try {
				$transfer( $id, $c );
			} catch ( RelayError $e ) {
				$errors[ $part ] = $e;
			}
		}
		if ( $errors ) {
			self::$errors = array( $id => $errors );
			// The queue tries again if that can help one of them.
			$open = array_filter( $errors, static fn( RelayError $e ): bool => ! Queue::is_final( $e ) );
			throw reset( $open ) ?: reset( $errors );
		}
	}

	/**
	 * Brings the character of a person up to date.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 * @throws RelayError If it fails.
	 */
	private static function character( int $id, Connection $c ): void {
		$member = Repository::member( $id );
		if ( ! $member ) {
			return;
		}
		$choice = get_post_meta( $id, self::CHOICE, true );
		$known  = self::read( $id, $c );
		$wanted = self::wanted( $member );
		$entry  = null;
		if ( self::ANEW === ( $choice['action'] ?? '' ) && '' !== $known['id'] && ! Shelf::provider( $c )->entry( $known['id'] ) ) {
			$known = array( 'own' => true ) + self::blank();
			self::write( $id, $c, $known );
		}
		if ( '' === $known['id'] && ! $known['own'] ) {
			$known['id'] = self::taken( $id )['id'];
		}
		if ( '' === $known['id'] ) {
			$reason = self::objection( $member, $wanted );
			// Something may have been sent before the reason came up.
			$entry = '' === $reason || $known['open'] ? self::make( $id, $c, $known, $wanted, '' === $reason ) : null;
			$known = self::read( $id, $c );
			if ( ! $entry ) {
				self::write( $id, $c, self::at_rest( Shelf::HELD, $reason ) + $known );
				return;
			}
		} else {
			$entry = Shelf::provider( $c )->entry( $known['id'] );
			if ( ! $entry ) {
				self::write( $id, $c, self::at_rest( Shelf::GONE ) + $known );
				return;
			}
			$version = self::version( $entry );
			$chosen  = in_array( $choice['action'] ?? '', array( self::OURS, self::THEIRS ), true ) && $choice['version'] === $version ? $choice['action'] : '';
			$same    = in_array( $version, array( $known['remote'], $known['trying'] ), true ) || ( '' === $known['remote'] && self::alike( $wanted, $entry ) );
			if ( ! $same && '' === $chosen ) {
				$theirs = array(
					'name'        => $entry['name'],
					'description' => $entry['description'],
					'pictures'    => count( $entry['images'] ),
					'version'     => $version,
				);
				self::write( $id, $c, array( 'theirs' => $theirs ) + self::at_rest( Shelf::CHANGED ) + $known );
				self::done( $id, $choice );
				return;
			}
			$known = array(
				'remote' => $version,
				'trying' => '',
				// A picture taken over and removed here before is no longer ours to remove there.
				'refs'   => $known['refs'] + array_intersect_key( self::taken( $id )['refs'], $wanted['pictures'] ),
				'theirs' => array(),
			) + $known;
			if ( self::THEIRS === $chosen ) {
				$known['sent'] = $choice['hash']; // It is here now; only what was changed since then goes there.
			} elseif ( self::OURS === $chosen ) {
				$known['sent'] = '';
			}
			self::write( $id, $c, $known );
			if ( $known['sent'] !== $wanted['hash'] ) {
				$reason = self::objection( $member, $wanted );
				if ( '' !== $reason ) {
					self::write( $id, $c, self::at_rest( Shelf::HELD, $reason ) + $known );
					self::done( $id, $choice );
					return;
				}
				self::change( $id, $c, $known, $wanted, $entry );
			}
		}
		self::done( $id, $choice );
		self::place( $member, $c, $wanted );
		self::write( $id, $c, array( 'at' => time() ) + self::at_rest( Shelf::STORED ) + self::read( $id, $c ) );
	}

	/** {@inheritDoc} */
	public static function failed( int $id, Connection $c, string $reason, int $again ): void {
		$errors       = self::$errors[ $id ] ?? array();
		self::$errors = array();
		// Without an error the run broke off, and nobody knows where.
		if ( ! $errors || isset( $errors['character'] ) ) {
			$text = isset( $errors['character'] ) ? $errors['character']->getMessage() : $reason;
			self::write( $id, $c, array( 'again' => $again ) + self::at_rest( Shelf::FAILED, $text ) + self::read( $id, $c ) );
		}
		if ( ! $errors || isset( $errors['voice'] ) ) {
			Voice::failed( $id, $c, isset( $errors['voice'] ) ? $errors['voice']->getMessage() : $reason, $again );
		}
	}

	/**
	 * What the page of a person shows. Asks fal nothing.
	 *
	 * @param StaffMember $member Member.
	 * @return array<string,mixed>|null Null while the shelf is off.
	 */
	public static function data( StaffMember $member ): ?array {
		$c = Shelf::connection();
		if ( ! $c ) {
			return null;
		}
		$known = self::read( $member->id, $c );
		return array(
			'state'     => Queue::waits( $member->id ) ? Shelf::PENDING : $known['state'],
			'reason'    => $known['reason'],
			'again'     => $known['again'],
			'at'        => $known['at'],
			'linked'    => '' !== $known['id'],
			'theirs'    => $known['theirs'] ? $known['theirs'] : null,
			'link'      => Shelf::LINK,
			'statement' => Statement::of( $member->id ),
		);
	}

	/**
	 * Takes a decision of a person.
	 *
	 * @param Actor               $actor  Who acts, with the right to manage the staff.
	 * @param StaffMember         $member Member.
	 * @param array<string,mixed> $input  action (check, OURS, THEIRS or ANEW), version (of the entry at fal, as
	 *                                    seen on the page), confirmed (right of use, for THEIRS).
	 */
	public static function decide( Actor $actor, StaffMember $member, array $input ): ?\WP_Error {
		$c = Shelf::connection();
		if ( ! $c ) {
			return NewsroomGuard::invalid( array( __( 'Keeping people at fal is switched off in the fal connection.', 'autonewshost' ) ) );
		}
		$action  = NewsroomGuard::text( $input['action'] ?? '' );
		$version = NewsroomGuard::text( $input['version'] ?? '' );
		$known   = self::read( $member->id, $c );
		$allowed = array(
			'check'      => true,
			self::OURS   => Shelf::CHANGED === $known['state'] && $version === $known['theirs']['version'],
			self::THEIRS => Shelf::CHANGED === $known['state'] && $version === $known['theirs']['version'],
			self::ANEW   => Shelf::GONE === $known['state'],
		);
		if ( ! ( $allowed[ $action ] ?? false ) ) {
			return NewsroomGuard::invalid( array( __( 'The state of this entry has changed in the meantime. Look at it again.', 'autonewshost' ) ) );
		}
		if ( self::THEIRS === $action ) {
			$error = self::pull( $actor, $member, $c, $version, $input['confirmed'] ?? false );
			if ( $error ) {
				return $error;
			}
		}
		if ( 'check' !== $action ) {
			update_post_meta(
				$member->id,
				self::CHOICE,
				array(
					'action'  => $action,
					'version' => $version,
					'hash'    => self::wanted( Repository::member( $member->id ) )['hash'],
				)
			);
			NewsroomGuard::log( $actor, 'staff', $member->id, 'fal_shelf_' . $action );
		}
		Queue::add( $member->id );
		return null;
	}

	/**
	 * Takes a character over and makes it the entry of the person, so that no second one is made.
	 * If another person is the same character, their voice comes along for somebody without one.
	 * While the shelf is off it is only taken over. Nothing is changed at fal here.
	 *
	 * @param Actor               $actor     Who acts.
	 * @param array<string,mixed> $character Character as from Library.
	 * @param array<string,mixed> $input     As for Takeover::person(), and `entry` (SWITCH or KEEP), needed if the
	 *                                       person has another entry.
	 * @return int|\WP_Error Staff id.
	 */
	public static function take( Actor $actor, array $character, array $input ) {
		$c = Shelf::connection();
		if ( ! $c ) {
			return Takeover::person( $actor, $character, $input );
		}
		// Else a transfer could make an entry between the look at the person and the link.
		if ( ! self::wait_for_queue() ) {
			return NewsroomGuard::invalid( array( __( 'A transfer to fal is running at the moment. Try again in a minute.', 'autonewshost' ) ) );
		}
		try {
			$id = absint( NewsroomGuard::text( $input['member'] ?? 0 ) );
			wp_cache_delete( $id, 'post_meta' );
			$known  = self::read( $id, $c );
			$entry  = self::entry( $id, $c );
			$other  = ! in_array( $entry, array( '', $character['id'] ), true );
			$answer = NewsroomGuard::text( $input['entry'] ?? '' );
			if ( $known['open'] ) {
				return NewsroomGuard::invalid( array( __( 'It is still unclear whether fal has made an entry for this person. Open the person, let it try again and link the character afterwards.', 'autonewshost' ) ) );
			}
			if ( $other && ! in_array( $answer, array( self::SWITCH, self::KEEP ), true ) ) {
				return NewsroomGuard::invalid( array( __( 'This person has another entry at fal. Choose whether to switch to this character.', 'autonewshost' ) ) );
			}
			$saved = Takeover::person( $actor, $character, $input );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( $other && self::KEEP === $answer ) {
				// Noted, because the character taken over last would count otherwise.
				self::write(
					$saved,
					$c,
					array(
						'id'  => $entry,
						'own' => true,
					) + $known
				);
			} elseif ( $known['id'] !== $character['id'] || Shelf::GONE === $known['state'] ) {
				self::write( $saved, $c, array( 'id' => $character['id'] ) + self::blank() );
				delete_post_meta( $saved, self::CHOICE );
				NewsroomGuard::log( $actor, 'staff', $saved, 'fal_linked' );
			}
			Voice::adopt( $actor, $saved, $c );
			Queue::add( $saved );
			return $saved;
		} finally {
			Queue::unlock();
		}
	}

	/**
	 * Id of the character that is the entry of a person, empty if there is none or it is gone.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 */
	public static function entry( int $id, Connection $c ): string {
		$known = self::read( $id, $c );
		if ( '' === $known['id'] ) {
			return $known['own'] ? '' : self::taken( $id )['id'];
		}
		return Shelf::GONE === $known['state'] ? '' : $known['id'];
	}

	/**
	 * Characters that are entries of the people of a newsroom.
	 *
	 * @param int        $newsroom Newsroom.
	 * @param Connection $c        Connection.
	 * @return string[] Ids at fal.
	 */
	public static function entries( int $newsroom, Connection $c ): array {
		$ids = array_map( static fn( StaffMember $member ): string => self::entry( $member->id, $c ), Repository::staff( $newsroom, null, false ) );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * The picture of a person that Autonewshost has put to an address at fal.
	 *
	 * @param int    $id  Staff id.
	 * @param string $url Address.
	 * @return int Attachment or 0.
	 */
	public static function picture( int $id, string $url ): int {
		$c = Shelf::connection();
		foreach ( $c ? self::read( $id, $c )['refs'] : array() as $picture => $ref ) {
			if ( md5( $url ) === $ref['url'] && wp_attachment_is_image( $picture ) ) {
				return $picture;
			}
		}
		return 0;
	}

	/**
	 * Takes the lock of the transfers, after a short wait if need be.
	 */
	private static function wait_for_queue(): bool {
		$locked = Queue::lock();
		for ( $i = 0; ! $locked && $i < self::PATIENCE; $i++ ) {
			sleep( 1 );
			$locked = Queue::lock();
		}
		return $locked;
	}

	/**
	 * People of a newsroom that have an entry at fal, for the question what happens to it.
	 *
	 * @param int $newsroom Newsroom.
	 * @return string[] Names.
	 */
	public static function kept( int $newsroom ): array {
		$names = array();
		foreach ( Repository::staff( $newsroom, null, false ) as $member ) {
			if ( Voice::kept( $member->id ) ) {
				$names[] = $member->name;
				continue;
			}
			$all = get_post_meta( $member->id, self::META, true );
			foreach ( is_array( $all ) ? $all : array() as $known ) {
				if ( '' !== (string) ( $known['id'] ?? '' ) && Shelf::GONE !== ( $known['state'] ?? '' ) ) {
					$names[] = $member->name;
					break;
				}
			}
		}
		return $names;
	}

	/**
	 * Makes the character, or finds the one of an attempt whose outcome was unclear.
	 *
	 * @param int                 $id     Staff id.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $known  What is known.
	 * @param array<string,mixed> $wanted From wanted().
	 * @param bool                $create Whether a new one may be made.
	 * @return array<string,mixed>|null The entry, null if there is none and none may be made.
	 * @throws RelayError If it fails.
	 */
	private static function make( int $id, Connection $c, array $known, array $wanted, bool $create ): ?array {
		$provider = Shelf::provider( $c );
		if ( $known['open'] ) {
			$found = $provider->find( $known['mark'] );
			if ( $found['entry'] ) {
				// What was sent then may be older than what is wanted now; the next look compares.
				self::link( $id, $c, $known, $found['entry'], $known['refs'], '' );
				Queue::add( $id );
				return $found['entry'];
			}
			if ( ! $found['complete'] || $known['open'] > time() - self::SETTLED ) {
				throw new RelayError( __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' ) );
			}
		}
		if ( ! $create ) {
			self::write( $id, $c, array( 'open' => 0 ) + $known );
			return null;
		}
		$urls = array();
		foreach ( array_slice( array_keys( $wanted['pictures'] ), 0, self::MAX_IMAGES ) as $picture ) {
			$urls[ $picture ] = Pictures::address( $picture, $c );
		}
		$known['mark'] = '' === $known['mark'] ? self::mark( $wanted['name'] ) : $known['mark'];
		$known['open'] = time();
		$images        = array_values( array_unique( $urls ) );
		$known['refs'] = self::refs( $wanted, $urls, $images, $images );
		self::write( $id, $c, $known );
		try {
			$entry = $provider->create( $known['mark'], $wanted['name'], '' === $wanted['description'] ? $wanted['name'] : $wanted['description'], $images );
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				self::write( $id, $c, array( 'open' => 0 ) + $known );
				self::refused( $e, array_keys( $urls ), $c );
			}
			throw $e;
		}
		self::link( $id, $c, $known, $entry, self::refs( $wanted, $urls, $images, $entry['images'] ), $wanted['hash'] );
		return $entry;
	}

	/**
	 * Notes a character that was made.
	 *
	 * @param int                 $id    Staff id.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known What is known.
	 * @param array<string,mixed> $entry Entry at fal.
	 * @param array<int,array>    $refs  From refs().
	 * @param string              $sent  Hash of what was sent, empty if unknown.
	 */
	private static function link( int $id, Connection $c, array $known, array $entry, array $refs, string $sent ): void {
		self::write(
			$id,
			$c,
			array(
				'id'     => $entry['id'],
				'open'   => 0,
				'own'    => true,
				'remote' => self::version( $entry ),
				'refs'   => $refs,
				'sent'   => $sent,
			) + $known
		);
	}

	/**
	 * Changes what differs at fal. Pictures that others have added there stay.
	 *
	 * @param int                 $id     Staff id.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $known  What is known.
	 * @param array<string,mixed> $wanted From wanted().
	 * @param array<string,mixed> $entry  Entry at fal, just read.
	 * @throws RelayError If it fails.
	 */
	private static function change( int $id, Connection $c, array $known, array $wanted, array $entry ): void {
		$there = array_combine( array_map( 'md5', $entry['images'] ), $entry['images'] );
		$urls  = array();
		foreach ( $wanted['pictures'] as $picture => $file ) {
			$ref              = $known['refs'][ $picture ] ?? null;
			$urls[ $picture ] = $ref && $ref['file'] === $file && isset( $there[ $ref['url'] ] ) ? $there[ $ref['url'] ] : Pictures::address( $picture, $c );
		}
		$siblings = self::siblings( $id, $known['id'], $c );
		$used     = array_merge( array(), ...array_map( static fn( array $sibling ): array => array_column( $sibling['refs'], 'url' ), array_values( $siblings ) ) );
		$removed  = array_diff( array_column( $known['refs'], 'url' ), $used, array_map( 'md5', $urls ) );
		$others   = array_values( array_diff( array_diff_key( $there, array_flip( $removed ) ), $urls ) );
		$images   = array_merge( array_slice( array_values( array_unique( $urls ) ), 0, max( 1, self::MAX_IMAGES - count( $others ) ) ), $others );
		$images   = array_slice( $images, 0, self::MAX_IMAGES );
		$fields   = array();
		foreach ( array( 'name', 'description' ) as $field ) {
			if ( '' !== $wanted[ $field ] && $wanted[ $field ] !== $entry[ $field ] ) {
				$fields[ $field ] = $wanted[ $field ];
			}
		}
		if ( $images && ( array_diff( $images, $entry['images'] ) || array_diff( $entry['images'], $images ) ) ) {
			$fields['images'] = $images;
			if ( in_array( md5( $entry['cover'] ), $removed, true ) ) {
				$fields['cover'] = $images[0];
			}
		}
		if ( $fields ) {
			self::write(
				$id,
				$c,
				array(
					'trying' => self::version( $fields + $entry ),
					'refs'   => self::refs( $wanted, $urls, $images, $images ) + $known['refs'],
				) + $known
			);
			$before = $known['remote'];
			try {
				$entry = Shelf::provider( $c )->update( $known['id'], $fields );
			} catch ( RelayError $e ) {
				if ( ! $e->unclear ) {
					self::write( $id, $c, $known );
					self::refused( $e, isset( $fields['images'] ) ? array_keys( $urls ) : array(), $c );
				}
				throw $e;
			}
			$known['remote'] = self::version( $entry );
			foreach ( $siblings as $sibling => $row ) {
				if ( $row['remote'] === $before ) {
					self::write( $sibling, $c, array( 'remote' => $known['remote'] ) + $row );
				}
			}
		}
		self::write(
			$id,
			$c,
			array(
				'refs' => self::refs( $wanted, $urls, $images, $entry['images'] ),
				'sent' => $wanted['hash'],
			) + $known
		);
	}

	/**
	 * Forgets addresses if fal has refused a request, which may be due to a picture that is gone.
	 *
	 * @param RelayError $e        Error.
	 * @param int[]      $pictures Attachments that were sent.
	 * @param Connection $c        Connection.
	 */
	private static function refused( RelayError $e, array $pictures, Connection $c ): void {
		if ( in_array( $e->status, array( 400, 404, 422 ), true ) ) {
			Pictures::forget( $pictures, $c );
		}
	}

	/**
	 * Puts the pictures into the collection of the newsroom.
	 *
	 * @param StaffMember         $member Member.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $wanted From wanted().
	 * @throws RelayError If it fails.
	 */
	private static function place( StaffMember $member, Connection $c, array $wanted ): void {
		$collection = Rooms::collection( $member->newsroom_id, $c );
		if ( '' === $collection || '' !== self::objection( $member, $wanted ) ) {
			return;
		}
		foreach ( array_keys( $wanted['pictures'] ) as $picture ) {
			try {
				Pictures::place( $picture, $c, $collection );
			} catch ( RelayError $e ) {
				if ( 404 !== $e->status ) {
					throw $e;
				}
				Queue::add( $member->newsroom_id ); // The collection may be gone; its newsroom shows that.
				return;
			}
		}
	}

	/**
	 * Takes the version of fal over: name, looks and pictures.
	 *
	 * @param Actor       $actor     Who acts.
	 * @param StaffMember $member    Member.
	 * @param Connection  $c         Connection.
	 * @param string      $version   Version the person has seen.
	 * @param mixed       $confirmed Whether the pictures may be used.
	 */
	private static function pull( Actor $actor, StaffMember $member, Connection $c, string $version, mixed $confirmed ): ?\WP_Error {
		$known = self::read( $member->id, $c );
		try {
			$entry = Shelf::provider( $c )->entry( $known['id'] );
		} catch ( RelayError $e ) {
			return new \WP_Error( 'anh_unavailable', $e->getMessage() );
		}
		if ( ! $entry || self::version( $entry ) !== $version ) {
			Queue::add( $member->id );
			return NewsroomGuard::invalid( array( __( 'The state of this entry has changed in the meantime. Look at it again.', 'autonewshost' ) ) );
		}
		$refs  = array_column( $known['refs'] + self::taken( $member->id )['refs'], 'url' );
		$new   = array_filter( $entry['images'], static fn( string $url ): bool => Importer::allowed( $url ) && ! in_array( md5( $url ), $refs, true ) );
		$parts = $new ? array_chunk( $new, Takeover::MAX_IMAGES ) : array( array() );
		foreach ( $parts as $images ) {
			$saved = Takeover::person(
				$actor,
				$entry,
				array(
					'confirmed'  => $confirmed,
					'member'     => $member->id,
					'name'       => $entry['name'],
					'appearance' => $entry['description'],
					'images'     => $images,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		$there   = array_map( 'md5', $entry['images'] );
		$gone    = array_keys( array_filter( $known['refs'], static fn( array $ref ): bool => ! in_array( $ref['url'], $there, true ) ) );
		$current = Repository::member( $member->id );
		$left    = array_diff( $current->images, $gone );
		if ( count( $left ) === count( $current->images ) ) {
			return null;
		}
		$saved = NewsroomActions::save_staff( $actor, array( 'images' => implode( ',', $left ) ) + get_object_vars( $current ), $member->id );
		return is_wp_error( $saved ) ? $saved : null;
	}

	/**
	 * What the character should be.
	 *
	 * @param StaffMember $member Member.
	 * @return array{name:string,description:string,pictures:array<int,string>,hash:string} `pictures` is attachment => hash of its file.
	 */
	private static function wanted( StaffMember $member ): array {
		$pictures = array();
		foreach ( $member->images as $picture ) {
			$pictures[ $picture ] = Pictures::file( $picture );
		}
		$wanted = array(
			'name'        => mb_substr( $member->name, 0, self::MAX_NAME ),
			'description' => Roles::PRESENTER === $member->role ? mb_substr( trim( Presenters::appearance( $member->id ) ), 0, self::MAX_TEXT ) : '',
			'pictures'    => array_filter( $pictures ),
		);
		return $wanted + array( 'hash' => md5( (string) wp_json_encode( $wanted ) ) );
	}

	/**
	 * Why a person stays here, empty if they may be transferred.
	 *
	 * @param StaffMember         $member Member.
	 * @param array<string,mixed> $wanted From wanted().
	 */
	private static function objection( StaffMember $member, array $wanted ): string {
		if ( ! $wanted['pictures'] ) {
			return __( 'The person has no picture yet.', 'autonewshost' );
		}
		if ( ! $member->active || ! Repository::find( $member->newsroom_id ) ) {
			return __( 'The person or the newsroom is deactivated.', 'autonewshost' );
		}
		return Statement::objection( $member, array_keys( $wanted['pictures'] ) );
	}

	/**
	 * Whether name and looks are the same here and at fal.
	 *
	 * @param array<string,mixed> $wanted From wanted().
	 * @param array<string,mixed> $entry  Entry at fal.
	 */
	private static function alike( array $wanted, array $entry ): bool {
		return $wanted['name'] === $entry['name'] && in_array( $wanted['description'], array( '', trim( $entry['description'] ) ), true );
	}

	/**
	 * Fingerprint of an entry at fal. Its cover and dates do not count.
	 *
	 * @param array<string,mixed> $entry Entry.
	 */
	private static function version( array $entry ): string {
		$images = array_map( 'md5', $entry['images'] );
		sort( $images );
		return md5( (string) wp_json_encode( array( $entry['name'], $entry['description'], $images ) ) );
	}

	/**
	 * Which picture at fal belongs to which one here.
	 *
	 * @param array<string,mixed> $wanted From wanted().
	 * @param array<int,string>   $urls   Attachment => address sent.
	 * @param string[]            $sent   All addresses in the order sent.
	 * @param string[]            $there  Addresses as fal answers them, which may be others.
	 * @return array<int,array{url:string,file:string}> By attachment; `url` is a hash.
	 */
	private static function refs( array $wanted, array $urls, array $sent, array $there ): array {
		$refs = array();
		foreach ( $urls as $picture => $url ) {
			$place = array_search( $url, $sent, true );
			if ( false === $place ) {
				continue; // Too many pictures.
			}
			$answer = $url;
			if ( ! in_array( $url, $there, true ) && count( $there ) === count( $sent ) ) {
				$answer = $there[ $place ];
			}
			$refs[ $picture ] = array(
				'url'  => md5( $answer ),
				'file' => $wanted['pictures'][ $picture ],
			);
		}
		return $refs;
	}

	/**
	 * The character a person was taken over from.
	 *
	 * @param int $id Staff id.
	 * @return array{id:string,refs:array<int,array{url:string,file:string}>}
	 */
	private static function taken( int $id ): array {
		$meta = get_post_meta( $id, Takeover::META, true );
		$refs = array();
		foreach ( is_array( $meta ) ? (array) ( $meta['images'] ?? array() ) : array() as $url => $picture ) {
			$refs[ (int) $picture ] = array(
				'url'  => (string) $url,
				'file' => Pictures::file( (int) $picture ),
			);
		}
		return array(
			'id'   => is_array( $meta ) ? (string) ( $meta['id'] ?? '' ) : '',
			'refs' => $refs,
		);
	}

	/**
	 * What is known about other members that are the same character, such as in another newsroom.
	 *
	 * @param int        $id        Staff id.
	 * @param string     $character Id at fal.
	 * @param Connection $c         Connection.
	 * @return array<int,array<string,mixed>> By staff id.
	 */
	private static function siblings( int $id, string $character, Connection $c ): array {
		$found = array();
		foreach ( Shelf::posts( array( PostTypes::STAFF ) ) as $other ) {
			$known = $other === $id ? null : self::read( $other, $c );
			if ( $known && $known['id'] === $character ) {
				$found[ $other ] = $known;
			}
		}
		return $found;
	}

	/**
	 * A new mark. The random part tells it from every other character of the account.
	 *
	 * @param string $name Name.
	 */
	private static function mark( string $name ): string {
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
		$slug = trim( substr( $slug, 0, self::MARK_LENGTH ), '-' );
		return ( '' === $slug ? 'anh' : $slug ) . '-' . bin2hex( random_bytes( 6 ) );
	}

	/**
	 * Forgets a choice once it is carried out, unless there is a newer one.
	 *
	 * @param int   $id     Staff id.
	 * @param mixed $choice Choice as read at the start.
	 */
	private static function done( int $id, mixed $choice ): void {
		if ( $choice ) {
			delete_post_meta( $id, self::CHOICE, $choice );
		}
	}

	/**
	 * Fields of a state in which nothing is waiting.
	 *
	 * @param string $state  State.
	 * @param string $reason Text for people.
	 * @return array{state:string,reason:string,again:int}
	 */
	private static function at_rest( string $state, string $reason = '' ): array {
		return array(
			'state'  => $state,
			'reason' => $reason,
			'again'  => 0,
		);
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
			'at'     => 0,       // When it was found current the last time.
			'id'     => '',      // Id of the character.
			'own'    => false,   // Whether the character was made here; then the one taken over does not count.
			'mark'   => '',      // Its identifier.
			'open'   => 0,       // When making it was sent, until the outcome is clear.
			'remote' => '',      // Fingerprint of the entry as left the last time.
			'trying' => '',      // The one it gets by a change whose outcome is unclear.
			'sent'   => '',      // Hash of what was wanted at the last transfer.
			'refs'   => array(), // Our pictures at fal, from refs().
			'theirs' => array(), // What fal has instead, if it was changed there.
		);
	}

	/**
	 * What is known about a person.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 * @return array<string,mixed> As from blank().
	 */
	private static function read( int $id, Connection $c ): array {
		return Shelf::read( $id, self::META, $c->id ) + self::blank();
	}

	/**
	 * Notes what is known.
	 *
	 * @param int                 $id    Staff id.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known As from blank().
	 */
	private static function write( int $id, Connection $c, array $known ): void {
		Shelf::write( $id, self::META, $c->id, $known );
	}
}

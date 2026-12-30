<?php
/**
 * The entries of a studio in the fal library: its room as an environment, its scenes as scenes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Relay;
use Autonewshost\Fal\RelayError;
use Autonewshost\Fal\Shelf\Pictures;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * Autonewshost stays the source: studios and episodes work without the entries, and nothing is
 * ever deleted at fal. check() and put() are the way on a click; while the shelf is switched on,
 * StudioShelf calls sync() in the background instead.
 *
 * fal does not protect against a repeated request. Each entry therefore carries a random mark in
 * its metadata, and what is about to be sent is noted before it is sent. While the outcome of a
 * request is unclear, nothing is made again: the mark is looked for first.
 */
final class FalEntries {

	/**
	 * Field in the metadata at fal that holds the mark.
	 */
	public const MARK = 'autonewshost';

	public const CREATE = 'create';
	public const UPDATE = 'update';

	private const STATUS = 'anh_fal_relay_';

	/**
	 * Seconds after which a request without an answer cannot arrive any more.
	 */
	private const SETTLED = 180;

	private const LOCK = 600;

	private const MAX_REFERENCES = 20;

	/**
	 * Refusals that concern one entry only, so that the others can go on.
	 */
	private const SINGLE = array( 400, 404, 409, 413, 422 );

	/**
	 * What the workspace shows while the shelf is off. Asks fal nothing.
	 *
	 * @param Connection $connection Connection to fal.
	 * @param int        $id         Existing studio.
	 * @return array{check:array{ok:bool,account:string,error:string}|null,entries:array<int,array<string,mixed>>}
	 */
	public static function data( Connection $connection, int $id ): array {
		$studio  = Repository::get( $id );
		$entries = array();
		foreach ( FalRows::keys() as $key ) {
			$stored = FalRows::read( $id, $key, $connection );
			$wanted = FalRows::wanted( $studio, $key );
			$state  = $stored['state'];
			if ( FalRows::LINKED === $state && $wanted ) {
				$state = FalRows::same( $stored, $wanted ) ? 'current' : 'outdated';
			} elseif ( FalRows::LINKED === $state ) {
				$state = 'kept';
			} elseif ( FalRows::UNCLEAR !== $state && ! $wanted ) {
				continue;
			}
			$entries[] = array(
				'key'         => $key,
				'state'       => $state,
				'name'        => $wanted['name'] ?? '',
				'description' => $wanted['description'] ?? '',
				'preview'     => $wanted ? (string) wp_get_attachment_image_url( $wanted['attachment'], 'large' ) : '',
			);
		}
		$check = get_transient( self::status( $connection ) );
		return array(
			'check'   => is_array( $check ) ? $check : null,
			'entries' => $entries,
		);
	}

	/**
	 * Checks the way into the library and compares the entries of this studio with it. Changes
	 * nothing at fal.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Existing studio.
	 * @return array<string,mixed>|\WP_Error As from data(). An unusable library is no error but `check`.
	 */
	public static function check( Actor $actor, int $id ) {
		return self::locked(
			$actor,
			$id,
			static function ( Connection $connection ) use ( $id ): ?\WP_Error {
				$relay = new Relay( $connection );
				try {
					$relay->prepare();
					self::compare( $relay, $connection, $id );
					self::note( $connection, $relay->account() );
				} catch ( RelayError $e ) {
					self::note( $connection, '', $e->getMessage() );
				}
				return null;
			}
		);
	}

	/**
	 * Makes or updates one entry.
	 *
	 * @param Actor  $actor  Who asks.
	 * @param int    $id     Existing studio.
	 * @param string $key    FalRows::ENVIRONMENT or a scene.
	 * @param string $action CREATE or UPDATE, as the person has seen it on the button.
	 * @return array<string,mixed>|\WP_Error As from data().
	 */
	public static function put( Actor $actor, int $id, string $key, string $action ) {
		return self::locked(
			$actor,
			$id,
			static function ( Connection $connection ) use ( $actor, $id, $key, $action ): ?\WP_Error {
				$wanted = in_array( $key, FalRows::keys(), true ) ? FalRows::wanted( Repository::get( $id ), $key ) : null;
				if ( ! $wanted ) {
					return NewsroomGuard::invalid( array( __( 'There is no picture for this entry.', 'autonewshost' ) ) );
				}
				$check = get_transient( self::status( $connection ) );
				if ( ! is_array( $check ) || ! $check['ok'] ) {
					return NewsroomGuard::invalid( array( __( 'Check the connection to the library first.', 'autonewshost' ) ) );
				}
				$stored  = FalRows::read( $id, $key, $connection );
				$allowed = array(
					FalRows::NONE    => self::CREATE,
					FalRows::GONE    => self::CREATE,
					FalRows::FOREIGN => self::CREATE,
					FalRows::LINKED  => self::UPDATE,
				);
				if ( ( $allowed[ $stored['state'] ] ?? '' ) !== $action ) {
					return NewsroomGuard::invalid( array( __( 'The state of this entry has changed in the meantime. Look at it again.', 'autonewshost' ) ) );
				}
				$relay = new Relay( $connection );
				try {
					$relay->prepare();
				} catch ( RelayError $e ) {
					self::note( $connection, '', $e->getMessage() );
					return self::failed( $e->getMessage() );
				}
				try {
					if ( self::UPDATE === $action ) {
						$entry = $relay->find( $stored['id'] );
						if ( ! $entry || ! self::own( $entry, $stored, $key ) ) {
							FalRows::write( $id, $key, $connection, array( 'state' => $entry ? FalRows::FOREIGN : FalRows::GONE ) + $stored );
							return self::failed( $entry ? __( 'The entry at fal no longer carries the mark of Autonewshost. It was not changed.', 'autonewshost' ) : __( 'The entry is no longer in this fal account.', 'autonewshost' ) );
						}
						self::update( $relay, $connection, $id, $key, self::arrived( $stored, $entry ), $wanted, $entry );
					} elseif ( FalRows::NONE !== $stored['state'] || ! self::adopt( $relay, $connection, $id, $key ) ) {
						self::create( $relay, $connection, $id, $key, $stored, $wanted );
					}
				} catch ( RelayError $e ) {
					$unclear = FalRows::UNCLEAR === FalRows::read( $id, $key, $connection )['state'];
					return self::failed( ( $unclear ? __( 'It is unclear whether fal has made the entry. Check the library again in a few minutes; until then nothing is sent again.', 'autonewshost' ) . ' ' : '' ) . $e->getMessage() );
				}
				NewsroomGuard::log( $actor, 'studio', $id, self::CREATE === $action ? 'fal_entry_created' : 'fal_entry_updated', array( 'scene' => $key ) );
				return null;
			}
		);
	}

	/**
	 * Brings all entries of a studio with a picture up to date. Done twice, it sends nothing twice.
	 *
	 * @param Connection $connection Connection.
	 * @param int        $id         Existing studio.
	 * @throws RelayError If something is left to do; the reason of each entry is noted with it.
	 */
	public static function sync( Connection $connection, int $id ): void {
		if ( ! self::lock( $id ) ) {
			throw new RelayError( __( 'Another request for this studio is still running. Try again in a moment.', 'autonewshost' ) );
		}
		$errors = array();
		try {
			$studio = Repository::get( $id );
			$relay  = new Relay( $connection );
			$found  = null;
			$list   = static function () use ( $relay, &$found ): array {
				$found = $found ?? $relay->entries();
				return $found;
			};
			foreach ( FalRows::keys() as $key ) {
				$wanted = FalRows::wanted( $studio, $key );
				if ( ! $wanted ) {
					continue;
				}
				$fault = '';
				$stop  = false;
				try {
					if ( ! self::sync_entry( $relay, $connection, $id, $key, $wanted, $list ) ) {
						$fault    = __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' );
						$errors[] = new RelayError( $fault );
					}
				} catch ( RelayError $e ) {
					$fault    = $e->getMessage();
					$errors[] = $e;
					$stop     = ! in_array( $e->status, self::SINGLE, true );
				}
				$row = FalRows::read( $id, $key, $connection );
				if ( $fault !== $row['fault'] ) {
					FalRows::write( $id, $key, $connection, array( 'fault' => $fault ) + $row );
				}
				if ( $stop ) {
					break;
				}
			}
		} finally {
			self::unlock( $id );
		}
		if ( $errors ) {
			throw self::weightiest( $errors );
		}
	}

	/**
	 * The error that decides whether it is tried again: one that may pass by itself comes first.
	 *
	 * @param RelayError[] $errors At least one.
	 */
	public static function weightiest( array $errors ): RelayError {
		foreach ( $errors as $error ) {
			if ( ! in_array( $error->status, array( 401, 402, 403, ...self::SINGLE ), true ) ) {
				return $error;
			}
		}
		return $errors[0];
	}

	/**
	 * Fingerprint of an entry at fal: name, description and pictures.
	 *
	 * @param array<string,mixed> $entry Entry at fal.
	 */
	public static function version( array $entry ): string {
		$pictures = self::pictures( $entry );
		sort( $pictures );
		return md5( (string) wp_json_encode( array( $entry['name'], $entry['description'], $pictures ) ) );
	}

	/**
	 * Whether an entry at fal is the one Autonewshost made.
	 *
	 * @param array<string,mixed> $entry  Entry at fal.
	 * @param array<string,mixed> $stored What is known.
	 * @param string              $key    Entry.
	 */
	public static function own( array $entry, array $stored, string $key ): bool {
		return '' !== $stored['mark'] && self::type( $key ) === $entry['type'] && ( $entry['metadata'][ self::MARK ] ?? null ) === $stored['mark'];
	}

	/**
	 * Whether a picture of an entry at fal is the one Autonewshost sent.
	 *
	 * @param array{asset:string,url:string} $reference Picture at fal.
	 * @param array<string,mixed>            $stored    What is known.
	 */
	public static function ours( array $reference, array $stored ): bool {
		return ( '' !== $stored['asset'] && $reference['asset'] === $stored['asset'] ) || ( '' !== $stored['file'] && md5( $reference['url'] ) === $stored['file'] );
	}

	/**
	 * Brings one entry up to date.
	 *
	 * @param Relay               $relay      Library.
	 * @param Connection          $connection Connection.
	 * @param int                 $id         Studio.
	 * @param string              $key        Entry.
	 * @param array<string,mixed> $wanted     What it should be.
	 * @param callable            $all        Returns all entries of the account, as from Relay::entries().
	 * @return bool False if it is still unclear whether an earlier attempt has made it.
	 * @throws RelayError If it fails.
	 */
	private static function sync_entry( Relay $relay, Connection $connection, int $id, string $key, array $wanted, callable $all ): bool {
		if ( FalRows::UNCLEAR === FalRows::read( $id, $key, $connection )['state'] ) {
			self::search( $all(), $connection, $id, $key );
		}
		$stored = FalRows::read( $id, $key, $connection );
		if ( FalRows::UNCLEAR === $stored['state'] ) {
			return false;
		}
		$choice = StudioShelf::choice( $id, $key );
		if ( FalRows::NONE === $stored['state'] ) {
			if ( ! self::adopt( $relay, $connection, $id, $key ) ) {
				self::create( $relay, $connection, $id, $key, $stored, $wanted );
				return true;
			}
			$stored = FalRows::read( $id, $key, $connection );
		}
		$entry = $relay->find( $stored['id'] );
		if ( ! $entry || ! self::own( $entry, $stored, $key ) ) {
			$stored = array(
				'state'  => $entry ? FalRows::FOREIGN : FalRows::GONE,
				'theirs' => array(),
				'trying' => array(),
			) + $stored;
			FalRows::write( $id, $key, $connection, $stored );
			if ( StudioShelf::ANEW === ( $choice['action'] ?? '' ) ) {
				self::create( $relay, $connection, $id, $key, $stored, $wanted );
			}
			StudioShelf::carried_out( $id, $key, $choice );
			return true;
		}
		$stored  = self::arrived( $stored, $entry );
		$version = self::version( $entry );
		$chosen  = ( $choice['version'] ?? '' ) === $version ? $choice['action'] : '';
		$known   = $version === $stored['remote'];
		if ( '' === $stored['remote'] ) { // Made by version 1.2.
			$known = FalRows::text( $entry['name'], $entry['description'] ) === $stored['text'] && ( '' === $stored['asset'] || in_array( $stored['asset'], self::pictures( $entry ), true ) );
		}
		if ( ! $known && '' === $chosen ) {
			$first  = $entry['references'][0] ?? null;
			$theirs = array(
				'name'        => $entry['name'],
				'description' => $entry['description'],
				'pictures'    => count( $entry['references'] ),
				'other'       => $first && ! self::ours( $first, $stored ), // Whether taking it over brings another picture.
				'version'     => $version,
			);
			FalRows::write(
				$id,
				$key,
				$connection,
				array(
					'state'  => FalRows::LINKED,
					'theirs' => $theirs,
				) + $stored
			);
			StudioShelf::carried_out( $id, $key, $choice );
			return true;
		}
		$first = $entry['references'][0] ?? array(
			'asset' => '',
			'url'   => '',
		);
		if ( StudioShelf::THEIRS === $chosen ) {
			// It is here now; only what was changed since then goes there.
			$stored = array(
				'text'    => $choice['text'],
				'picture' => $choice['picture'],
				'asset'   => $first['asset'],
				'file'    => md5( $first['url'] ),
			) + $stored;
		} elseif ( StudioShelf::OURS === $chosen ) {
			$stored = array(
				'text'    => '',
				'picture' => self::ours( $first, $stored ) ? $stored['picture'] : '',
			) + $stored;
		}
		$stored = array(
			'state'  => FalRows::LINKED,
			'remote' => $version,
			'theirs' => array(),
			'trying' => array(),
		) + $stored;
		FalRows::write( $id, $key, $connection, $stored );
		if ( ! FalRows::same( $stored, $wanted ) ) {
			self::update( $relay, $connection, $id, $key, $stored, $wanted, $entry );
		}
		StudioShelf::carried_out( $id, $key, $choice );
		return true;
	}

	/**
	 * Links an entry that was made through another connection, if that leads to the same account.
	 *
	 * @param Relay      $relay      Library.
	 * @param Connection $connection Connection.
	 * @param int        $id         Studio.
	 * @param string     $key        Entry.
	 * @return bool Whether there was one.
	 * @throws RelayError If fal gives no usable answer.
	 */
	private static function adopt( Relay $relay, Connection $connection, int $id, string $key ): bool {
		foreach ( FalRows::others( $id, $key, $connection ) as $row ) {
			$entry = '' === $row['id'] ? null : $relay->find( $row['id'] );
			if ( $entry && self::own( $entry, $row, $key ) ) {
				FalRows::write( $id, $key, $connection, array( 'state' => FalRows::LINKED ) + $row );
				return true;
			}
		}
		return false;
	}

	/**
	 * Makes an entry.
	 *
	 * @param Relay               $relay      Library.
	 * @param Connection          $connection Connection.
	 * @param int                 $id         Studio.
	 * @param string              $key        Entry.
	 * @param array<string,mixed> $stored     What is known.
	 * @param array<string,mixed> $wanted     What it should be.
	 * @throws RelayError If it fails or the outcome is unclear; then the state says so.
	 */
	private static function create( Relay $relay, Connection $connection, int $id, string $key, array $stored, array $wanted ): void {
		$url  = Pictures::address( $wanted['attachment'], $connection );
		$sent = array(
			'state'   => FalRows::UNCLEAR,
			'id'      => '',
			'asset'   => '',
			'file'    => md5( $url ),
			'mark'    => wp_generate_uuid4(),
			'text'    => $wanted['text'],
			'picture' => $wanted['picture'],
			'at'      => time(),
			'remote'  => '',
			'trying'  => array(),
			'theirs'  => array(),
		) + $stored;
		FalRows::write( $id, $key, $connection, $sent );
		try {
			$entry = $relay->create(
				array(
					'type'            => self::type( $key ),
					'name'            => $wanted['name'],
					'description'     => $wanted['description'],
					'referenceImages' => array( $url ),
					'metadata'        => array( self::MARK => $sent['mark'] ),
				)
			);
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				FalRows::write( $id, $key, $connection, $stored );
				self::refused( $e, $wanted['attachment'], $connection );
			}
			throw $e;
		}
		FalRows::write( $id, $key, $connection, self::linked( $sent, $entry ) );
	}

	/**
	 * Updates an entry. Pictures added at fal stay.
	 *
	 * @param Relay               $relay      Library.
	 * @param Connection          $connection Connection.
	 * @param int                 $id         Studio.
	 * @param string              $key        Entry.
	 * @param array<string,mixed> $stored     What is known.
	 * @param array<string,mixed> $wanted     What it should be.
	 * @param array<string,mixed> $entry      Entry at fal, just read, which is an own one.
	 * @throws RelayError If it fails.
	 */
	private static function update( Relay $relay, Connection $connection, int $id, string $key, array $stored, array $wanted, array $entry ): void {
		$fields = array(
			'name'        => $wanted['name'],
			'description' => $wanted['description'],
		);
		$new    = $stored['picture'] === $wanted['picture'] ? '' : Pictures::address( $wanted['attachment'], $connection );
		$others = self::pictures( $entry );
		if ( '' !== $new ) {
			$others = array();
			foreach ( $entry['references'] as $reference ) {
				if ( $reference['url'] !== $new && ! self::ours( $reference, $stored ) && '' !== $reference['asset'] ) {
					$others[] = $reference['asset'];
				}
			}
			$others                    = array_slice( $others, 0, self::MAX_REFERENCES - 1 );
			$fields['referenceImages'] = array( $new, ...$others );
			$fields['coverImageUrl']   = $new;
		}
		$trying = array(
			'text'    => $wanted['text'],
			'picture' => $wanted['picture'],
			'file'    => '' === $new ? '' : md5( $new ),
			'others'  => $others,
		);
		FalRows::write( $id, $key, $connection, array( 'trying' => $trying ) + $stored );
		try {
			$entry = $relay->update( $stored['id'], $fields );
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				FalRows::write( $id, $key, $connection, $stored );
				if ( '' !== $new ) {
					self::refused( $e, $wanted['attachment'], $connection );
				}
			}
			throw $e;
		}
		$sent = array(
			'state'   => FalRows::LINKED,
			'text'    => $wanted['text'],
			'picture' => $wanted['picture'],
			'remote'  => self::version( $entry ),
			'trying'  => array(),
			'theirs'  => array(),
		);
		if ( '' !== $new ) {
			$sent += array(
				'asset' => (string) ( $entry['references'][0]['asset'] ?? '' ),
				'file'  => $trying['file'],
			);
		}
		FalRows::write( $id, $key, $connection, $sent + $stored );
	}

	/**
	 * Notes that a change without an answer has arrived after all, if the entry shows that.
	 *
	 * @param array<string,mixed> $stored What is known.
	 * @param array<string,mixed> $entry  Entry at fal.
	 * @return array<string,mixed> What is known now.
	 */
	private static function arrived( array $stored, array $entry ): array {
		$trying = $stored['trying'];
		if ( ! $trying || FalRows::text( $entry['name'], $entry['description'] ) !== $trying['text'] || array_diff( $trying['others'], self::pictures( $entry ) ) ) {
			return $stored;
		}
		$added = array_values( array_filter( $entry['references'], static fn( array $reference ): bool => ! in_array( self::picture( $reference ), $trying['others'], true ) ) );
		$new   = array();
		if ( '' !== $trying['file'] ) {
			if ( 1 !== count( $added ) || self::ours( $added[0], $stored ) ) {
				return $stored;
			}
			$new = array(
				'asset' => $added[0]['asset'],
				'file'  => $trying['file'],
			);
		} elseif ( $added ) {
			return $stored;
		}
		return $new + array(
			'text'    => $trying['text'],
			'picture' => $trying['picture'],
			'remote'  => self::version( $entry ),
			'trying'  => array(),
		) + $stored;
	}

	/**
	 * Compares what is stored with the library: finds entries whose making was unclear, and
	 * notes which are gone.
	 *
	 * @param Relay      $relay      Library.
	 * @param Connection $connection Connection.
	 * @param int        $id         Studio.
	 * @throws RelayError If fal gives no usable answer.
	 */
	private static function compare( Relay $relay, Connection $connection, int $id ): void {
		$found = $relay->entries();
		foreach ( FalRows::keys() as $key ) {
			$stored = FalRows::read( $id, $key, $connection );
			if ( FalRows::UNCLEAR === $stored['state'] ) {
				self::search( $found, $connection, $id, $key );
			} elseif ( '' !== $stored['id'] ) {
				$entry = $found['items'][ $stored['id'] ] ?? $relay->find( $stored['id'] );
				$state = FalRows::GONE;
				if ( $entry ) {
					$state = self::own( $entry, $stored, $key ) ? FalRows::LINKED : FalRows::FOREIGN;
				}
				FalRows::write( $id, $key, $connection, array( 'state' => $state ) + $stored );
			}
		}
	}

	/**
	 * Looks for an entry whose making was unclear. If it is not there after a while, it can be
	 * made again.
	 *
	 * @param array{items:array<string,array<string,mixed>>,complete:bool} $found      All entries of the account.
	 * @param Connection                                                   $connection Connection.
	 * @param int                                                          $id         Studio.
	 * @param string                                                       $key        Entry.
	 */
	private static function search( array $found, Connection $connection, int $id, string $key ): void {
		$stored = FalRows::read( $id, $key, $connection );
		foreach ( $found['items'] as $entry ) {
			if ( self::own( $entry, $stored, $key ) ) {
				// Its content is compared with what was sent, see sync_entry().
				FalRows::write( $id, $key, $connection, array( 'remote' => '' ) + self::linked( $stored, $entry ) );
				return;
			}
		}
		if ( $found['complete'] && $stored['at'] < time() - self::SETTLED ) {
			FalRows::write( $id, $key, $connection, array( 'state' => FalRows::NONE ) + $stored );
		}
	}

	/**
	 * What to store for an entry that is there.
	 *
	 * @param array<string,mixed> $sent  What was sent.
	 * @param array<string,mixed> $entry Entry at fal.
	 * @return array<string,mixed>
	 */
	private static function linked( array $sent, array $entry ): array {
		return array(
			'state'  => FalRows::LINKED,
			'id'     => $entry['id'],
			'asset'  => (string) ( $entry['references'][0]['asset'] ?? '' ),
			'remote' => self::version( $entry ),
		) + $sent;
	}

	/**
	 * Forgets the uploaded picture if fal has refused the request, which may be due to it.
	 *
	 * @param RelayError $e          Error.
	 * @param int        $attachment Picture.
	 * @param Connection $connection Connection.
	 */
	private static function refused( RelayError $e, int $attachment, Connection $connection ): void {
		if ( in_array( $e->status, array( 400, 404, 422 ), true ) ) {
			Pictures::forget( array( $attachment ), $connection );
		}
	}

	/**
	 * The pictures of an entry at fal.
	 *
	 * @param array<string,mixed> $entry Entry at fal.
	 * @return string[]
	 */
	private static function pictures( array $entry ): array {
		return array_map( array( self::class, 'picture' ), $entry['references'] );
	}

	/**
	 * By what a picture of an entry is known: its id, or else a hash of its address.
	 *
	 * @param array{asset:string,url:string} $reference Picture at fal.
	 */
	private static function picture( array $reference ): string {
		return '' === $reference['asset'] ? md5( $reference['url'] ) : $reference['asset'];
	}

	/**
	 * Kind of an entry at fal.
	 *
	 * @param string $key Entry.
	 */
	private static function type( string $key ): string {
		return FalRows::ENVIRONMENT === $key ? 'environment' : 'scene';
	}

	/**
	 * Runs work on the entries of a studio, one request at a time.
	 *
	 * @param Actor    $actor Who asks.
	 * @param int      $id    Studio.
	 * @param callable $work  Gets the connection, returns null or an error.
	 * @return array<string,mixed>|\WP_Error As from data().
	 */
	private static function locked( Actor $actor, int $id, callable $work ) {
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$connection = Scenes::connection();
		if ( ! $connection ) {
			return NewsroomGuard::invalid( array( __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) ) );
		}
		if ( Shelf::connection() ) {
			return NewsroomGuard::invalid( array( __( 'Studios are kept at fal by themselves, because this is switched on in the fal connection. Load the page again.', 'autonewshost' ) ) );
		}
		if ( ! self::lock( $id ) ) {
			return self::failed( __( 'Another request for this studio is still running. Try again in a moment.', 'autonewshost' ) );
		}
		try {
			$error = $work( $connection );
		} finally {
			self::unlock( $id );
		}
		return $error ?? self::data( $connection, $id );
	}

	/**
	 * Takes the lock of a studio.
	 *
	 * @param int $id Studio.
	 */
	private static function lock( int $id ): bool {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( 'anh_studio_fal_' . $id, self::LOCK ) ) {
			return false;
		}
		wp_cache_delete( $id, 'post_meta' ); // The request before may have changed it.
		return true;
	}

	/**
	 * Gives the lock back.
	 *
	 * @param int $id Studio.
	 */
	private static function unlock( int $id ): void {
		\WP_Upgrader::release_lock( 'anh_studio_fal_' . $id );
	}

	/**
	 * Notes the result of a check for a day.
	 *
	 * @param Connection $connection Connection.
	 * @param string     $account    Name of the account.
	 * @param string     $error      Why the library cannot be used.
	 */
	private static function note( Connection $connection, string $account, string $error = '' ): void {
		set_transient(
			self::status( $connection ),
			array(
				'ok'      => '' === $error,
				'account' => $account,
				'error'   => $error,
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Where the result of a check is kept. Another key needs a new check.
	 *
	 * @param Connection $connection Connection.
	 */
	private static function status( Connection $connection ): string {
		return self::STATUS . md5( $connection->id . wp_hash( $connection->get( 'key' ) ) );
	}

	/**
	 * The error for a request that fal has not carried out as wanted.
	 *
	 * @param string $message Text for people.
	 */
	private static function failed( string $message ): \WP_Error {
		return new \WP_Error( 'anh_unavailable', $message );
	}
}

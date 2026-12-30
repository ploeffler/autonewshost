<?php
/**
 * The entries of a studio in the fal library: its room as an environment, its scenes as scenes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\PictureUpload;
use Autonewshost\Fal\Relay;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Autonewshost stays the source: nothing is read back, and studios and episodes work without the
 * entries. Entries are made and changed on a click only, and never deleted.
 *
 * fal does not protect against a repeated request. Each entry therefore carries a random mark in
 * its metadata, and what is about to be sent is noted before it is sent. While the outcome of a
 * request is unclear, nothing is made again: check() looks for the mark first.
 */
final class FalEntries {

	/**
	 * Key of the entry for the room, next to the keys of the scenes.
	 */
	public const ENVIRONMENT = 'environment';

	/**
	 * Field in the metadata at fal that holds the mark.
	 */
	public const MARK = 'autonewshost';

	public const CREATE = 'create';
	public const UPDATE = 'update';

	private const META   = '_anh_studio_fal_';
	private const STATUS = 'anh_fal_relay_';

	// Stored states.
	private const NONE    = 'none';
	private const UNCLEAR = 'unclear';
	private const LINKED  = 'linked';
	private const GONE    = 'gone';
	private const FOREIGN = 'foreign';

	/**
	 * Seconds after which a request without an answer cannot arrive any more.
	 */
	private const SETTLED = 180;

	private const LOCK = 600;

	private const MAX_NAME       = 255;
	private const MAX_TEXT       = 2000;
	private const MAX_REFERENCES = 20;

	/**
	 * Names of the scenes at fal. Like the viewpoints they are not translated, because the
	 * entry must not change with the language of the person who clicks.
	 */
	private const NAMES = array(
		'total'    => 'Wide view',
		'desk'     => 'Desk',
		'screen'   => 'Desk with screen',
		'pair'     => 'Desk for two',
		'talk'     => 'Conversation',
		'round'    => 'Discussion round',
		'close'    => 'Close view',
		'breaking' => 'Breaking news',
	);

	/**
	 * What the workspace shows. Asks fal nothing.
	 *
	 * @param Connection $connection Connection to fal.
	 * @param int        $id         Existing studio.
	 * @return array{check:array{ok:bool,account:string,error:string}|null,entries:array<int,array<string,mixed>>}
	 */
	public static function data( Connection $connection, int $id ): array {
		$studio  = Repository::get( $id );
		$entries = array();
		foreach ( self::keys() as $key ) {
			$stored = self::read( $id, $key );
			$wanted = self::wanted( $studio, $key );
			$state  = $stored['state'];
			if ( self::LINKED === $state && $wanted ) {
				$state = self::same( $stored, $wanted ) ? 'current' : 'outdated';
			} elseif ( self::LINKED === $state ) {
				$state = 'kept';
			} elseif ( self::UNCLEAR !== $state && ! $wanted ) {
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
					self::compare( $relay, $id );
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
	 * @param string $key    ENVIRONMENT or a scene.
	 * @param string $action CREATE or UPDATE, as the person has seen it on the button.
	 * @return array<string,mixed>|\WP_Error As from data().
	 */
	public static function put( Actor $actor, int $id, string $key, string $action ) {
		return self::locked(
			$actor,
			$id,
			static function ( Connection $connection ) use ( $actor, $id, $key, $action ): ?\WP_Error {
				$wanted = in_array( $key, self::keys(), true ) ? self::wanted( Repository::get( $id ), $key ) : null;
				if ( ! $wanted ) {
					return NewsroomGuard::invalid( array( __( 'There is no picture for this entry.', 'autonewshost' ) ) );
				}
				$check = get_transient( self::status( $connection ) );
				if ( ! is_array( $check ) || ! $check['ok'] ) {
					return NewsroomGuard::invalid( array( __( 'Check the connection to the library first.', 'autonewshost' ) ) );
				}
				$stored  = self::read( $id, $key );
				$allowed = array(
					self::NONE    => self::CREATE,
					self::GONE    => self::CREATE,
					self::FOREIGN => self::CREATE,
					self::LINKED  => self::UPDATE,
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
				$error = self::CREATE === $action ? self::create( $relay, $connection, $id, $key, $stored, $wanted ) : self::update( $relay, $connection, $id, $key, $stored, $wanted );
				if ( ! $error ) {
					NewsroomGuard::log( $actor, 'studio', $id, self::CREATE === $action ? 'fal_entry_created' : 'fal_entry_updated', array( 'scene' => $key ) );
				}
				return $error;
			}
		);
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
	 */
	private static function create( Relay $relay, Connection $connection, int $id, string $key, array $stored, array $wanted ): ?\WP_Error {
		try {
			$stored = self::uploaded( $connection, $id, $key, $stored, $wanted );
		} catch ( RelayError $e ) {
			return self::failed( $e->getMessage() );
		}
		$mark = wp_generate_uuid4();
		$sent = array(
			'state'   => self::UNCLEAR,
			'id'      => '',
			'asset'   => '',
			'mark'    => $mark,
			'text'    => $wanted['text'],
			'picture' => $wanted['picture'],
			'at'      => time(),
		) + $stored;
		self::write( $id, $key, $sent );
		try {
			$entry = $relay->create(
				array(
					'type'            => self::type( $key ),
					'name'            => $wanted['name'],
					'description'     => $wanted['description'],
					'referenceImages' => array( $stored['upload']['url'] ),
					'metadata'        => array( self::MARK => $mark ),
				)
			);
		} catch ( RelayError $e ) {
			if ( $e->unclear ) {
				return self::failed( __( 'It is unclear whether fal has made the entry. Check the library again in a few minutes; until then nothing is sent again.', 'autonewshost' ) . ' ' . $e->getMessage() );
			}
			self::write( $id, $key, self::without_upload( $stored, $e ) );
			return self::failed( $e->getMessage() );
		}
		self::write( $id, $key, self::linked( $sent, $entry ) );
		return null;
	}

	/**
	 * Updates an entry, if it is still there and still carries the mark. Pictures added at fal stay.
	 *
	 * @param Relay               $relay      Library.
	 * @param Connection          $connection Connection.
	 * @param int                 $id         Studio.
	 * @param string              $key        Entry.
	 * @param array<string,mixed> $stored     What is known.
	 * @param array<string,mixed> $wanted     What it should be.
	 */
	private static function update( Relay $relay, Connection $connection, int $id, string $key, array $stored, array $wanted ): ?\WP_Error {
		try {
			$entry = $relay->find( $stored['id'] );
			if ( ! $entry || ! self::own( $entry, $stored, $key ) ) {
				self::write( $id, $key, array( 'state' => $entry ? self::FOREIGN : self::GONE ) + $stored );
				return self::failed( $entry ? __( 'The entry at fal no longer carries the mark of Autonewshost. It was not changed.', 'autonewshost' ) : __( 'The entry is no longer in this fal account.', 'autonewshost' ) );
			}
			$fields = array(
				'name'        => $wanted['name'],
				'description' => $wanted['description'],
			);
			if ( $stored['picture'] !== $wanted['picture'] ) {
				$old    = $stored['upload']['url'] ?? null;
				$stored = self::uploaded( $connection, $id, $key, $stored, $wanted );
				$new    = $stored['upload']['url'];
				$others = array();
				foreach ( $entry['references'] as $reference ) {
					$ours = in_array( $reference['url'], array( $old, $new ), true ) || $reference['asset'] === $stored['asset'];
					if ( ! $ours && '' !== $reference['asset'] ) {
						$others[] = $reference['asset'];
					}
				}
				$fields['referenceImages'] = array_slice( array( $new, ...$others ), 0, self::MAX_REFERENCES );
				$fields['coverImageUrl']   = $new;
			}
			$entry = $relay->update( $stored['id'], $fields );
		} catch ( RelayError $e ) {
			self::write( $id, $key, self::without_upload( $stored, $e ) );
			return self::failed( $e->getMessage() );
		}
		$picture = isset( $fields['referenceImages'] );
		self::write(
			$id,
			$key,
			array(
				'text'    => $wanted['text'],
				'picture' => $wanted['picture'],
				'asset'   => $picture ? (string) ( $entry['references'][0]['asset'] ?? '' ) : $stored['asset'],
			) + $stored
		);
		return null;
	}

	/**
	 * Compares what is stored with the library: finds entries whose making was unclear, and
	 * notes which are gone.
	 *
	 * @param Relay $relay Library.
	 * @param int   $id    Studio.
	 * @throws RelayError If fal gives no usable answer.
	 */
	private static function compare( Relay $relay, int $id ): void {
		$found = $relay->entries();
		foreach ( self::keys() as $key ) {
			$stored = self::read( $id, $key );
			if ( self::UNCLEAR === $stored['state'] ) {
				foreach ( $found['items'] as $entry ) {
					if ( self::own( $entry, $stored, $key ) ) {
						self::write( $id, $key, self::linked( $stored, $entry ) );
						continue 2;
					}
				}
				if ( $found['complete'] && $stored['at'] < time() - self::SETTLED ) {
					self::write( $id, $key, array( 'state' => self::NONE ) + $stored );
				}
			} elseif ( '' !== $stored['id'] ) {
				$entry = $found['items'][ $stored['id'] ] ?? $relay->find( $stored['id'] );
				$state = self::GONE;
				if ( $entry ) {
					$state = self::own( $entry, $stored, $key ) ? self::LINKED : self::FOREIGN;
				}
				self::write( $id, $key, array( 'state' => $state ) + $stored );
			}
		}
	}

	/**
	 * Whether an entry at fal is the one Autonewshost made.
	 *
	 * @param array<string,mixed> $entry  Entry at fal.
	 * @param array<string,mixed> $stored What is known.
	 * @param string              $key    Entry.
	 */
	private static function own( array $entry, array $stored, string $key ): bool {
		return '' !== $stored['mark'] && self::type( $key ) === $entry['type'] && ( $entry['metadata'][ self::MARK ] ?? null ) === $stored['mark'];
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
			'state' => self::LINKED,
			'id'    => $entry['id'],
			'asset' => (string) ( $entry['references'][0]['asset'] ?? '' ),
		) + $sent;
	}

	/**
	 * Makes sure the picture is at fal. A copy left by a failed attempt is used again.
	 *
	 * @param Connection          $connection Connection.
	 * @param int                 $id         Studio.
	 * @param string              $key        Entry.
	 * @param array<string,mixed> $stored     What is known.
	 * @param array<string,mixed> $wanted     What it should be.
	 * @return array<string,mixed> $stored with the upload.
	 * @throws RelayError If the upload fails.
	 */
	private static function uploaded( Connection $connection, int $id, string $key, array $stored, array $wanted ): array {
		$upload = $stored['upload'];
		if ( ! $upload || $upload['picture'] !== $wanted['picture'] || $upload['connection'] !== $connection->id ) {
			$stored['upload'] = array(
				'url'        => PictureUpload::send( $wanted['attachment'], $connection ),
				'picture'    => $wanted['picture'],
				'connection' => $connection->id,
			);
			self::write( $id, $key, $stored );
		}
		return $stored;
	}

	/**
	 * Forgets the uploaded picture if fal has refused the request, which may be due to it.
	 *
	 * @param array<string,mixed> $stored What is known.
	 * @param RelayError          $e      Error.
	 * @return array<string,mixed>
	 */
	private static function without_upload( array $stored, RelayError $e ): array {
		return in_array( $e->status, array( 400, 404, 422 ), true ) ? array( 'upload' => null ) + $stored : $stored;
	}

	/**
	 * What an entry should be.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @param string              $key    Entry.
	 * @return array{name:string,description:string,attachment:int,picture:string,text:string}|null Null without a picture.
	 */
	private static function wanted( array $studio, string $key ): ?array {
		$scenes = $studio['scenes'] ?? array();
		$scene  = $key;
		if ( self::ENVIRONMENT === $key ) {
			$scene = empty( $scenes['total']['id'] ) ? 'desk' : 'total';
		}
		$attachment = (int) ( $scenes[ $scene ]['id'] ?? 0 );
		$file       = $attachment ? (string) get_attached_file( $attachment ) : '';
		if ( ! is_file( $file ) ) {
			return null;
		}
		$name  = $studio['title'];
		$texts = array( $studio['environment'], $studio['style_text'] );
		if ( self::ENVIRONMENT !== $key ) {
			$name .= ' – ' . self::NAMES[ $key ];
			array_unshift( $texts, '' === $scenes[ $key ]['prompt'] ? Scenes::VIEWPOINTS[ $key ] : $scenes[ $key ]['prompt'] );
		}
		$name        = mb_substr( $name, 0, self::MAX_NAME );
		$description = mb_substr( implode( "\n", array_filter( $texts, static fn( string $text ): bool => '' !== $text ) ), 0, self::MAX_TEXT );
		return array(
			'name'        => $name,
			'description' => $description,
			'attachment'  => $attachment,
			'picture'     => $attachment . ':' . filesize( $file ),
			'text'        => md5( $name . "\n" . $description ),
		);
	}

	/**
	 * Whether the entry at fal has the present name, description and picture.
	 *
	 * @param array<string,mixed> $stored What is known.
	 * @param array<string,mixed> $wanted What it should be.
	 */
	private static function same( array $stored, array $wanted ): bool {
		return $stored['text'] === $wanted['text'] && $stored['picture'] === $wanted['picture'];
	}

	/**
	 * Kind of an entry at fal.
	 *
	 * @param string $key Entry.
	 */
	private static function type( string $key ): string {
		return self::ENVIRONMENT === $key ? 'environment' : 'scene';
	}

	/**
	 * Keys of all possible entries.
	 *
	 * @return string[]
	 */
	private static function keys(): array {
		return array( self::ENVIRONMENT, ...Repository::SCENES );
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
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$lock = 'anh_studio_fal_' . $id;
		if ( ! \WP_Upgrader::create_lock( $lock, self::LOCK ) ) {
			return self::failed( __( 'Another request for this studio is still running. Try again in a moment.', 'autonewshost' ) );
		}
		try {
			wp_cache_delete( $id, 'post_meta' ); // The request before may have changed it.
			$error = $work( $connection );
		} finally {
			\WP_Upgrader::release_lock( $lock );
		}
		return $error ?? self::data( $connection, $id );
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
	 * What is known about an entry. The address of the picture is stored encrypted, because
	 * whoever knows it can load the picture.
	 *
	 * @param int    $id  Studio.
	 * @param string $key Entry.
	 * @return array{state:string,id:string,mark:string,text:string,picture:string,asset:string,at:int,upload:array{url:string,picture:string,connection:string}|null}
	 */
	private static function read( int $id, string $key ): array {
		$stored = get_post_meta( $id, self::META . $key, true );
		$stored = ( is_array( $stored ) ? $stored : array() ) + array(
			'state'   => self::NONE,
			'id'      => '',
			'mark'    => '',
			'text'    => '',
			'picture' => '',
			'asset'   => '',
			'at'      => 0,
			'upload'  => '',
		);
		$upload = json_decode( Vault::reveal( (string) $stored['upload'] ), true );

		$stored['upload'] = is_array( $upload ) ? $upload : null;
		return $stored;
	}

	/**
	 * Notes what is known about an entry.
	 *
	 * @param int                 $id    Studio.
	 * @param string              $key   Entry.
	 * @param array<string,mixed> $entry As from read().
	 */
	private static function write( int $id, string $key, array $entry ): void {
		$entry['upload'] = $entry['upload'] ? Vault::protect( (string) wp_json_encode( $entry['upload'] ) ) : '';
		update_post_meta( $id, self::META . $key, wp_slash( $entry ) );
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

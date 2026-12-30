<?php
/**
 * Keeps one collection per newsroom at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * The collection is known by its id only, never by its name: one of the same name may belong to
 * somebody else, and a newsroom that gets another name keeps its collection.
 */
final class Rooms implements Handler {

	/**
	 * What is known, by connection id; see blank().
	 */
	private const META = '_anh_fal_shelf';

	/**
	 * Collection somebody has assigned and the queue has not looked at yet: `id`, empty for an own one.
	 */
	private const CHOICE = '_anh_fal_shelf_choice';

	private const MAX_NAME = 255;

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'save_post_' . PostTypes::NEWSROOM, array( Queue::class, 'add' ), 10, 1 );
	}

	/** {@inheritDoc} */
	public static function state( int $id, Connection $c ): string {
		return self::read( $id, $c )['state'];
	}

	/** {@inheritDoc} */
	public static function process( int $id, Connection $c ): void {
		$newsroom = Repository::find( $id );
		if ( ! $newsroom ) {
			return;
		}
		$provider = Shelf::provider( $c );
		$known    = self::read( $id, $c );
		$before   = $known['id'];
		$choice   = get_post_meta( $id, self::CHOICE, true );
		if ( is_array( $choice ) ) {
			// Back to the own one, if it is still there; else a new one is made.
			$chosen = '' === $choice['id'] ? $known['own'] : $choice['id'];
			$found  = '' === $chosen ? null : $provider->collection( $chosen );
			if ( '' !== $choice['id'] && ( ! $found || ! $found['own'] ) ) {
				delete_post_meta( $id, self::CHOICE, $choice );
				throw new RelayError( __( 'The chosen collection is not there or cannot take pictures.', 'autonewshost' ), 404 );
			}
			$known['id'] = $found ? $found['id'] : '';
		}
		$found = '' === $known['id'] ? self::make( $id, $c, $known, $newsroom->name ) : $provider->collection( $known['id'] );
		$known = array( 'id' => $found['id'] ?? $known['id'] ) + self::read( $id, $c );
		self::write(
			$id,
			$c,
			array(
				'state'  => $found ? Shelf::STORED : Shelf::GONE,
				'reason' => '',
				'again'  => 0,
				'name'   => $found['name'] ?? $known['name'],
			) + $known
		);
		if ( is_array( $choice ) ) {
			delete_post_meta( $id, self::CHOICE, $choice );
		}
		if ( $found && $found['id'] !== $before ) {
			foreach ( Repository::staff( $id, null, false ) as $member ) {
				Queue::add( $member->id );
			}
		}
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
	 * Id of the collection of a newsroom, empty if there is none that can take pictures.
	 *
	 * @param int        $id Newsroom.
	 * @param Connection $c  Connection.
	 */
	public static function collection( int $id, Connection $c ): string {
		$known = self::read( $id, $c );
		return Shelf::GONE === $known['state'] ? '' : $known['id'];
	}

	/**
	 * What the profile shows. Asks fal nothing.
	 *
	 * @param int $id Newsroom.
	 * @return array{state:string,reason:string,again:int,id:string,name:string,link:string}|null Null while the shelf is off.
	 */
	public static function data( int $id ): ?array {
		$c = Shelf::connection();
		if ( ! $c ) {
			return null;
		}
		$known = self::read( $id, $c );
		return array(
			'state'  => Queue::waits( $id ) ? Shelf::PENDING : $known['state'],
			'reason' => $known['reason'],
			'again'  => $known['again'],
			'id'     => $known['id'],
			'name'   => $known['name'],
			'link'   => Shelf::LINK,
		);
	}

	/**
	 * Collections of the account that can take pictures.
	 *
	 * @return array<int,array{id:string,name:string}>|\WP_Error
	 */
	public static function choices() {
		$c = Shelf::connection();
		if ( ! $c ) {
			return self::off();
		}
		try {
			$items = Shelf::provider( $c )->collections()['items'];
		} catch ( RelayError $e ) {
			return new \WP_Error( 'anh_unavailable', $e->getMessage() );
		}
		return array_map(
			static fn( array $item ): array => array(
				'id'   => $item['id'],
				'name' => $item['name'],
			),
			array_values( array_filter( $items, static fn( array $item ): bool => $item['own'] ) )
		);
	}

	/**
	 * Assigns a collection. Pictures already in the one before stay there.
	 *
	 * @param Actor  $actor      Who acts; the caller has checked the right.
	 * @param int    $id         Newsroom.
	 * @param string $collection Id at fal, empty for the own one of the newsroom.
	 */
	public static function assign( Actor $actor, int $id, string $collection ): ?\WP_Error {
		if ( ! Shelf::connection() ) {
			return self::off();
		}
		if ( ! Repository::find( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist or is deactivated.', 'autonewshost' ) ) );
		}
		update_post_meta( $id, self::CHOICE, array( 'id' => sanitize_text_field( $collection ) ) );
		NewsroomGuard::log( $actor, 'newsroom', $id, 'fal_collection_assigned' );
		Queue::add( $id );
		return null;
	}

	/**
	 * The error while the shelf is off.
	 */
	private static function off(): \WP_Error {
		return NewsroomGuard::invalid( array( __( 'Keeping people at fal is switched off in the fal connection.', 'autonewshost' ) ) );
	}

	/**
	 * Makes the collection, or finds the one of an attempt whose outcome was unclear.
	 *
	 * @param int                 $id    Newsroom.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known What is known.
	 * @param string              $name  Name of the newsroom.
	 * @return array<string,mixed> The collection.
	 * @throws RelayError If it fails.
	 */
	private static function make( int $id, Connection $c, array $known, string $name ): array {
		$provider = Shelf::provider( $c );
		$made     = null;
		if ( $known['open'] ) {
			$found = $provider->collections();
			foreach ( $found['items'] as $item ) {
				$made = str_contains( $item['description'], $known['mark'] ) ? $item : $made;
			}
			if ( ! $made && ( ! $found['complete'] || $known['open'] > time() - People::SETTLED ) ) {
				throw new RelayError( __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' ) );
			}
		} else {
			$known['mark'] = 'anh-' . bin2hex( random_bytes( 8 ) );
		}
		if ( ! $made ) {
			$known['open'] = time();
			self::write( $id, $c, $known );
			try {
				$made = $provider->create_collection( mb_substr( $name, 0, self::MAX_NAME ), 'Pictures of a newsroom, kept by Autonewshost (' . $known['mark'] . ')' );
			} catch ( RelayError $e ) {
				if ( ! $e->unclear ) {
					self::write( $id, $c, array( 'open' => 0 ) + $known );
				}
				throw $e;
			}
		}
		self::write(
			$id,
			$c,
			array(
				'id'   => $made['id'],
				'own'  => $made['id'],
				'open' => 0,
			) + $known
		);
		return $made;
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
			'again'  => 0,  // When the next attempt is due.
			'id'     => '', // Collection in use.
			'own'    => '', // The one made for this newsroom.
			'name'   => '', // Its name at fal.
			'mark'   => '', // Part of its description, to find it again.
			'open'   => 0,  // When making it was sent, until the outcome is clear.
		);
	}

	/**
	 * What is known about a newsroom.
	 *
	 * @param int        $id Newsroom.
	 * @param Connection $c  Connection.
	 * @return array<string,mixed> As from blank().
	 */
	private static function read( int $id, Connection $c ): array {
		return Shelf::read( $id, self::META, $c->id ) + self::blank();
	}

	/**
	 * Notes what is known.
	 *
	 * @param int                 $id    Newsroom.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known As from blank().
	 */
	private static function write( int $id, Connection $c, array $known ): void {
		Shelf::write( $id, self::META, $c->id, $known );
	}
}

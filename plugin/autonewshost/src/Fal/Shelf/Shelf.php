<?php
/**
 * Whether people are kept at fal, and what else belongs to the whole shelf.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Newsroom\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The shelf is off until somebody switches it on in the fal connection. Switched off again, it
 * only stops sending: what is at fal and what is known about it stays.
 */
final class Shelf {

	/**
	 * Where people can see and delete what is at fal. fal describes no address of a single entry.
	 */
	public const LINK = 'https://fal.ai/assets';

	public const STORED  = 'stored';
	public const PENDING = 'pending';
	public const FAILED  = 'failed';
	public const CHANGED = 'changed';
	public const GONE    = 'gone';

	/**
	 * Stays here for a reason, such as a missing consent.
	 */
	public const HELD = 'held';

	/**
	 * Which connection the shelf ran with when it was filled the last time.
	 */
	private const SEEN = 'anh_fal_shelf_seen';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		$option = Connections::OPTION;
		add_action( "update_option_{$option}", array( self::class, 'connections_changed' ), 10, 0 );
		add_action( "add_option_{$option}", array( self::class, 'connections_changed' ), 10, 0 );
		Queue::register();
		People::register();
		Rooms::register();
		Voice::register();
	}

	/**
	 * The connection people are kept with: the first one that is on, has a key and the switch.
	 */
	public static function connection(): ?Connection {
		foreach ( Connections::all() as $c ) {
			if ( Fal::id() === $c->driver && $c->enabled && '' !== $c->get( 'key' ) && Fal::SHELF_ON === $c->get( Fal::SHELF ) ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Libraries by connection and key, so that one run greets the server once.
	 *
	 * @var array<string,Provider>
	 */
	private static array $providers = array();

	/**
	 * The library behind a connection.
	 *
	 * @param Connection $c Connection.
	 */
	public static function provider( Connection $c ): Provider {
		$key = md5( $c->id . "\n" . $c->get( 'key' ) );

		self::$providers[ $key ] = self::$providers[ $key ] ?? new McpShelf( $c );
		return self::$providers[ $key ];
	}

	/**
	 * Forgets what was learned about the servers.
	 */
	public static function reset(): void {
		self::$providers = array();
	}

	/**
	 * Fills the shelf when it was switched on, or got another connection or key.
	 */
	public static function connections_changed(): void {
		self::reset();
		$c   = self::connection();
		$now = $c ? md5( $c->id . wp_hash( $c->get( 'key' ) ) ) : '';
		if ( get_option( self::SEEN, '' ) === $now ) {
			return;
		}
		update_option( self::SEEN, $now, false );
		if ( $c ) {
			foreach ( self::posts( array( PostTypes::NEWSROOM, PostTypes::STAFF ) ) as $id ) {
				Queue::add( $id );
			}
		}
	}

	/**
	 * Ids of all posts of some types, newsrooms first.
	 *
	 * @param string[] $types Post types.
	 * @return int[]
	 */
	public static function posts( array $types ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => $types,
					'post_status' => 'publish',
					'numberposts' => -1,
					'fields'      => 'ids',
					'orderby'     => array(
						'type' => 'ASC',
						'ID'   => 'ASC',
					),
				)
			)
		);
	}

	/**
	 * What is known about a post for a connection.
	 *
	 * @param int    $id         Post.
	 * @param string $key        Meta key.
	 * @param string $connection Connection id.
	 * @return array<string,mixed>
	 */
	public static function read( int $id, string $key, string $connection ): array {
		$all = get_post_meta( $id, $key, true );
		$row = is_array( $all ) ? ( $all[ $connection ] ?? array() ) : array();
		return is_array( $row ) ? $row : array();
	}

	/**
	 * Notes what is known. Each account has its own note, because its ids mean nothing in another.
	 *
	 * @param int                 $id         Post.
	 * @param string              $key        Meta key.
	 * @param string              $connection Connection id.
	 * @param array<string,mixed> $row        What is known.
	 */
	public static function write( int $id, string $key, string $connection, array $row ): void {
		$all = get_post_meta( $id, $key, true );
		$all = is_array( $all ) ? $all : array();

		$all[ $connection ] = $row;
		update_post_meta( $id, $key, wp_slash( $all ) );
	}
}

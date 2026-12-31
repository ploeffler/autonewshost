<?php
/**
 * Keeps the reference pictures of the station style at fal, as one style.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Fal\Shelf\Pictures;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Style\Store;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * fal has a style of its own that holds reference pictures. Autonewshost stays the source: the
 * style there is a copy of the active version, made while the shelf is switched on, and it is
 * updated as soon as the version or its pictures change. There is one such copy per station, and
 * nothing is ever deleted at fal.
 *
 * fal does not protect against a repeated request. The entry therefore carries a random mark in
 * its description, and what is about to be sent is noted before it is sent. While the outcome of
 * a request is unclear, nothing is made again: the mark is looked for first.
 */
final class StationStyle {

	public const HOOK = 'anh_fal_station_style';

	/**
	 * What is known, by connection id; see blank().
	 */
	private const OPTION = 'anh_fal_station_style';

	/**
	 * Seconds after which a request without an answer cannot arrive any more.
	 */
	private const SETTLED = 180;

	private const MAX_NAME = 255;

	/**
	 * Hooks everything that can change the copy.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'add_option_' . Store::OPTION, array( self::class, 'due' ), 10, 0 );
		add_action( 'update_option_' . Store::OPTION, array( self::class, 'due' ), 10, 0 );
		add_action( Maintenance::HOOK, array( self::class, 'due' ), 20, 0 );
	}

	/**
	 * Plans a comparison with fal. Does nothing while the shelf is off.
	 */
	public static function due(): void {
		if ( Shelf::connection() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/**
	 * Brings the copy up to date. Reasons for a failure are kept; the next change of the style or
	 * the daily maintenance tries again.
	 */
	public static function run(): void {
		$c = Shelf::connection();
		if ( ! $c ) {
			return;
		}
		try {
			self::sync( $c );
		} catch ( RelayError $e ) {
			self::write(
				$c,
				array(
					'state'  => Shelf::FAILED,
					'reason' => $e->getMessage(),
					'again'  => Queue::is_final( $e ) ? 0 : time() + 3600,
				) + self::read( $c )
			);
		}
	}

	/**
	 * Makes or updates the one entry of the station style.
	 *
	 * @param Connection $c Connection with the switched on shelf.
	 * @throws RelayError If fal does not do it.
	 */
	private static function sync( Connection $c ): void {
		$style  = Store::active();
		$images = Store::pictures();
		$known  = self::read( $c );
		if ( ! $images ) {
			// Without pictures there is nothing to keep. A copy that exists stays, because nothing is deleted.
			if ( '' !== $known['id'] ) {
				self::write( $c, array( 'state' => Shelf::STORED ) + $known );
			}
			return;
		}
		$relay = new Relay( $c );
		$relay->prepare();
		if ( '' === $known['mark'] ) {
			$known['mark'] = 'anh-' . bin2hex( random_bytes( 8 ) );
			self::write( $c, $known );
		}
		$version     = Store::active_version();
		$description = self::description( $known['mark'], $version );
		$entry       = self::entry( $relay, $known );
		if ( $entry && ( $known['version'] !== $version || $known['images'] !== $images ) ) {
			$entry = $relay->update(
				$entry['id'],
				array(
					'name'            => self::name( $style ),
					'description'     => $description,
					'referenceImages' => self::addresses( $images, $c ),
				)
			);
		} elseif ( ! $entry ) {
			$entry = self::make( $relay, $c, $known, $images, self::name( $style ), $description );
		}
		self::write(
			$c,
			array(
				'state'   => Shelf::STORED,
				'reason'  => '',
				'again'   => 0,
				'id'      => $entry['id'],
				'open'    => 0,
				'version' => $version,
				'images'  => $images,
			) + self::read( $c )
		);
	}

	/**
	 * The entry of this station: the known one, or the one that carries the mark.
	 *
	 * @param Relay               $relay Relay.
	 * @param array<string,mixed> $known What is known.
	 * @return array<string,mixed>|null Null if fal has none.
	 * @throws RelayError If fal gives no usable answer.
	 */
	private static function entry( Relay $relay, array $known ): ?array {
		if ( '' !== $known['id'] ) {
			$entry = $relay->find( $known['id'] );
			if ( $entry && str_contains( $entry['description'], $known['mark'] ) ) {
				return $entry;
			}
		}
		foreach ( $relay->entries( array( Relay::STYLE ) )['items'] as $row ) {
			if ( str_contains( $row['description'], $known['mark'] ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Makes the entry, or finds the one of an attempt whose outcome was unclear.
	 *
	 * @param Relay               $relay       Relay.
	 * @param Connection          $c           Connection.
	 * @param array<string,mixed> $known       What is known.
	 * @param int[]               $images      Attachments.
	 * @param string              $name        Name.
	 * @param string              $description Description with the mark.
	 * @return array<string,mixed> The entry.
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	private static function make( Relay $relay, Connection $c, array $known, array $images, string $name, string $description ): array {
		if ( $known['open'] ) {
			$found = self::entry( $relay, $known );
			if ( $found ) {
				return $found;
			}
			if ( $known['open'] > time() - self::SETTLED ) {
				throw new RelayError( __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' ) );
			}
		}
		$known['open'] = time();
		self::write( $c, $known );
		try {
			$entry = $relay->create(
				array(
					'type'            => Relay::STYLE,
					'name'            => $name,
					'description'     => $description,
					'referenceImages' => self::addresses( $images, $c ),
				)
			);
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				self::write( $c, array( 'open' => 0 ) + $known );
			}
			throw $e;
		}
		self::write( $c, array( 'open' => 0 ) + $known );
		return $entry;
	}

	/**
	 * Addresses of the pictures at fal, uploaded once per picture.
	 *
	 * @param int[]      $images Attachments.
	 * @param Connection $c      Connection.
	 * @return string[]
	 * @throws RelayError If an upload fails.
	 */
	private static function addresses( array $images, Connection $c ): array {
		return array_values( array_map( static fn( int $image ): string => Pictures::address( $image, $c ), $images ) );
	}

	/**
	 * Name of the entry at fal.
	 *
	 * @param array<string,mixed> $style Active style.
	 */
	private static function name( array $style ): string {
		return mb_substr( '' === $style['name'] ? __( 'Station style', 'autonewshost' ) : $style['name'], 0, self::MAX_NAME );
	}

	/**
	 * Description of the entry: it carries the mark and says which version the copy shows.
	 *
	 * @param string $mark    Mark.
	 * @param int    $version Number of the version.
	 */
	private static function description( string $mark, int $version ): string {
		return sprintf( 'Reference pictures of the station style, kept by Autonewshost (%1$s), version %2$d.', $mark, $version );
	}

	/**
	 * Nothing known.
	 *
	 * @return array{state:string,reason:string,again:int,id:string,mark:string,open:int,version:int,images:int[]}
	 */
	private static function blank(): array {
		return array(
			'state'   => '',
			'reason'  => '',
			'again'   => 0,       // When the next attempt is due.
			'id'      => '',      // Id at fal.
			'mark'    => '',      // Part of the description, to find the entry again.
			'open'    => 0,       // When making it was sent, until the outcome is clear.
			'version' => 0,       // Version the copy shows.
			'images'  => array(), // Pictures the copy shows.
		);
	}

	/**
	 * What is known for a connection.
	 *
	 * @param Connection $c Connection.
	 * @return array<string,mixed> As from blank().
	 */
	private static function read( Connection $c ): array {
		$all = get_option( self::OPTION );
		$row = is_array( $all ) ? ( $all[ $c->id ] ?? array() ) : array();
		return array_merge( self::blank(), is_array( $row ) ? $row : array() );
	}

	/**
	 * Notes what is known.
	 *
	 * @param Connection          $c   Connection.
	 * @param array<string,mixed> $row As from blank().
	 */
	private static function write( Connection $c, array $row ): void {
		$all           = get_option( self::OPTION );
		$all           = is_array( $all ) ? $all : array();
		$all[ $c->id ] = $row;
		update_option( self::OPTION, $all, false );
	}
}

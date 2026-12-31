<?php
/**
 * The one image service: exactly one image connection is chosen, and the plugin never switches on its own.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Publish\Image\ElevenLabs;

defined( 'ABSPATH' ) || exit;

/**
 * Which image connection makes the AI images.
 */
final class ImageService {

	public const OPTION = 'anh_nd_image_service';

	/**
	 * Keeps the service that was first in turn when the choice did not exist yet.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'adopt' ), 102 );
	}

	/**
	 * Stores the choice once: the first image connection that could run now.
	 */
	public static function adopt(): void {
		if ( '' !== (string) get_option( self::OPTION, '' ) ) {
			return;
		}
		foreach ( Repository::for_purpose( 'image' ) as $c ) {
			if ( null === Gate::check( $c, 0.0 ) ) {
				update_option( self::OPTION, $c->id, false );
				return;
			}
		}
	}

	/**
	 * The image connections one can choose from.
	 *
	 * @return Connection[]
	 */
	public static function choices(): array {
		$drivers = Repository::drivers();
		return array_values( array_filter( Repository::all(), static fn( Connection $c ): bool => isset( $drivers[ $c->driver ] ) && 'image' === $drivers[ $c->driver ]::type() ) );
	}

	/**
	 * The chosen connection. As long as nothing was chosen: the first one that could run, else the first
	 * one switched on. A chosen connection that was deleted is not replaced by another one.
	 */
	public static function chosen(): ?Connection {
		$id = (string) get_option( self::OPTION, '' );
		if ( '' !== $id ) {
			return Repository::get( $id );
		}
		$list = Repository::for_purpose( 'image' );
		foreach ( $list as $c ) {
			if ( null === Gate::check( $c, 0.0 ) ) {
				return $c;
			}
		}
		return $list[0] ?? null;
	}

	/**
	 * Chooses a connection.
	 *
	 * @param string $id Connection id.
	 */
	public static function choose( string $id ): bool {
		if ( ! in_array( $id, array_map( static fn( Connection $c ): string => $c->id, self::choices() ), true ) ) {
			return false;
		}
		update_option( self::OPTION, $id, false );
		return true;
	}

	/**
	 * Why the chosen service cannot make an image now; null if it can.
	 */
	public static function blocker(): ?string {
		$c = self::chosen();
		if ( ! $c ) {
			return self::choices() ? __( 'The chosen image service does not exist any more. Choose one under Connections.', 'autonewshost' ) : __( 'no image connection with key and limit left', 'autonewshost' );
		}
		if ( ! in_array( 'image', $c->purposes, true ) ) {
			/* translators: %s: name of the connection. */
			return sprintf( __( 'The image service “%s” is not used for images.', 'autonewshost' ), $c->label );
		}
		$code = Gate::check( $c, 0.0 );
		if ( null !== $code ) {
			return $c->label . ': ' . Gate::reason_text( $code, $c );
		}
		if ( ElevenLabs::id() === $c->driver ) {
			$why = ElevenLabs::blocked( $c );
			return null === $why ? null : $c->label . ': ' . $why;
		}
		return null;
	}

	/**
	 * The chosen connection if it can run now.
	 */
	public static function ready(): ?Connection {
		return null === self::blocker() ? self::chosen() : null;
	}
}

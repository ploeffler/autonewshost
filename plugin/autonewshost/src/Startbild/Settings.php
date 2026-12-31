<?php
/**
 * Whether a show has start pictures, in which formats, and what they may cost.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

defined( 'ABSPATH' ) || exit;

/**
 * An own meta entry of the show, because Show\Template rewrites its own as a whole. A show
 * without the entry works as before there were start pictures.
 */
final class Settings {

	public const META = '_anh_startbilder';

	/**
	 * Names of ImageMaker::FORMATS: for the broadcast and for short videos.
	 */
	public const LANDSCAPE = 'landscape';
	public const PORTRAIT  = 'portrait';
	public const FORMATS   = array( self::LANDSCAPE, self::PORTRAIT );

	/**
	 * Monthly limit of a show in US dollars until somebody sets another one. The limits of
	 * Fal\ImageMaker apply as well.
	 */
	public const LIMIT = 5.0;

	/**
	 * Settings of a show.
	 *
	 * @param int $show Show.
	 * @return array{on:bool,landscape:bool,portrait:bool,limit:float,pose:string,own:string,nodesk:bool,room:string,place:string} The last five: see Poses and Places.
	 */
	public static function get( int $show ): array {
		$meta = $show > 0 ? get_post_meta( $show, self::META, true ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'on'            => ! empty( $meta['on'] ),
			self::LANDSCAPE => (bool) ( $meta[ self::LANDSCAPE ] ?? true ),
			self::PORTRAIT  => (bool) ( $meta[ self::PORTRAIT ] ?? false ),
			'limit'         => max( 0.0, (float) ( $meta['limit'] ?? self::LIMIT ) ),
			'pose'          => (string) ( $meta['pose'] ?? Poses::SCENE ),
			'own'           => (string) ( $meta['own'] ?? '' ),
			'nodesk'        => ! empty( $meta['nodesk'] ),
			'room'          => (string) ( $meta['room'] ?? '' ),
			'place'         => (string) ( $meta['place'] ?? Places::SCENE ),
		);
	}

	/**
	 * Stores settings; what is left out stays.
	 *
	 * @param int                 $show   Show.
	 * @param array<string,mixed> $values Fields of get().
	 */
	public static function save( int $show, array $values ): void {
		$stored = self::get( $show );
		update_post_meta( $show, self::META, wp_slash( array_intersect_key( $values, $stored ) + $stored ) );
	}

	/**
	 * Whether a show uses start pictures of a format.
	 *
	 * @param int    $show   Show.
	 * @param string $format One of FORMATS.
	 */
	public static function uses( int $show, string $format ): bool {
		$settings = self::get( $show );
		return $settings['on'] && $settings[ $format ];
	}
}

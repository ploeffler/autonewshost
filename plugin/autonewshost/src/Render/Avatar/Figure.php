<?php
/**
 * The whole digital figure of a person in a video.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Fal\Shelf\Statement;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Staff\Presenters;

defined( 'ABSPATH' ) || exit;

/**
 * Up to three pictures of a person, each with a role. A model that takes several reference
 * pictures gets them beside the start picture, with the description of the looks; every other
 * model gets one picture as before. Without a marked picture nothing changes at all.
 *
 * Post meta `anh_figure`: role => attachment, only pictures of the person count.
 */
final class Figure {

	public const META = 'anh_figure';

	public const FRONT = 'front';
	public const SIDE  = 'side';
	public const FULL  = 'full';

	public const ROLES = array( self::FRONT, self::SIDE, self::FULL );

	/**
	 * Reference tokens a request includes, and the price of 1000 more in US dollars, as read at
	 * fal on FalDriver::PRICES_FROM.
	 */
	public const INCLUDED_TOKENS = 4096;
	public const USD_PER_1000    = 0.02;

	/**
	 * Tokens of a reference picture by the shape of it: highest long side by short side.
	 */
	private const SHAPES = array(
		array( 1.02, 1024 ),
		array( 1.36, 1376 ),
		array( 1.8, 1824 ),
		array( 2.5, 2560 ),
	);

	/**
	 * Longest part of the description of the looks in a prompt.
	 */
	private const MAX_APPEARANCE = 300;

	/**
	 * The marked pictures of a person.
	 *
	 * @param int $id Staff id.
	 * @return array<string,int> Role => attachment, in the order of ROLES.
	 */
	public static function of( int $id ): array {
		$meta   = $id > 0 ? get_post_meta( $id, self::META, true ) : array();
		$images = is_array( $meta ) ? ( Repository::member( $id )->images ?? array() ) : array();
		$found  = array();
		foreach ( self::ROLES as $role ) {
			$image = (int) ( $meta[ $role ] ?? 0 );
			if ( in_array( $image, $images, true ) ) {
				$found[ $role ] = $image;
			}
		}
		return $found;
	}

	/**
	 * Stores the marks. A picture has one role; what is no picture of the person is left out.
	 * The caller has checked the right.
	 *
	 * @param int                 $id    Staff id.
	 * @param array<string,mixed> $roles Role => attachment, 0 or missing for none.
	 */
	public static function save( int $id, array $roles ): void {
		$images = Repository::member( $id )->images ?? array();
		$kept   = array();
		foreach ( self::ROLES as $role ) {
			$image = absint( is_scalar( $roles[ $role ] ?? null ) ? $roles[ $role ] : 0 );
			if ( in_array( $image, $images, true ) && ! in_array( $image, $kept, true ) ) {
				$kept[ $role ] = $image;
			}
		}
		if ( $kept ) {
			update_post_meta( $id, self::META, $kept );
		} else {
			delete_post_meta( $id, self::META );
		}
	}

	/**
	 * Highest number of reference pictures of a model, the start picture included.
	 *
	 * @param array<string,mixed> $model Entry of SoundDriver::models().
	 */
	public static function capacity( array $model ): int {
		return max( 1, (int) ( $model['references'] ?? 1 ) );
	}

	/**
	 * What a clip gets from the figure of a person. Empty if the model takes one picture only or
	 * nothing is marked, so that the clip stays exactly as without a figure.
	 *
	 * @param array<string,mixed> $model Entry of SoundDriver::models().
	 * @param int                 $id    Staff id.
	 * @param string              $start File the video starts with.
	 * @return array{figure?:array<string,int>,appearance?:string,extra_micro?:int,left_out?:int} Fields of
	 *         Clip::create().
	 */
	public static function for_clip( array $model, int $id, string $start ): array {
		$room = self::capacity( $model ) - 1;
		$all  = $room > 0 ? self::of( $id ) : array();
		// The start picture is sent anyway.
		$all = array_filter( $all, static fn( int $image ): bool => get_attached_file( $image ) !== $start );
		if ( ! $all ) {
			return array();
		}
		$usable = array_slice( self::usable( $id, $all ), 0, $room, true );
		$lost   = count( $all ) - count( $usable );
		if ( ! $usable ) {
			return array( 'left_out' => $lost );
		}
		$files = array_map( static fn( int $image ): string => Looks::picture( $image ), $usable );
		$text  = trim( (string) preg_replace( '/\s+/u', ' ', Presenters::appearance( $id ) ) );
		return array(
			'figure'      => $usable,
			'appearance'  => str_replace( '"', '', mb_substr( $text, 0, self::MAX_APPEARANCE ) ),
			'extra_micro' => self::surcharge( $start, array_values( $files ) ),
		) + ( $lost ? array( 'left_out' => $lost ) : array() );
	}

	/**
	 * The pictures that may leave this site and can be read: a real person only with consent.
	 * Asked again right before the order, as a consent can be taken back.
	 *
	 * @param int               $id     Staff id.
	 * @param array<string,int> $images Role => attachment.
	 * @return array<string,int>
	 */
	public static function usable( int $id, array $images ): array {
		$member = Repository::member( $id );
		return $member ? array_filter(
			$images,
			static fn( int $image ): bool => null !== self::tokens( Looks::picture( $image ) ) && '' === Statement::objection( $member, array( $image ) )
		) : array();
	}

	/**
	 * Reference tokens of a picture, null if the service would not take it.
	 *
	 * @param string $file File.
	 */
	public static function tokens( string $file ): ?int {
		$size = '' === $file ? false : wp_getimagesize( $file );
		if ( ! $size || ! $size[0] || ! $size[1] ) {
			return null;
		}
		$ratio = max( $size[0], $size[1] ) / min( $size[0], $size[1] );
		foreach ( self::SHAPES as list( $highest, $tokens ) ) {
			if ( $ratio <= $highest ) {
				return $tokens;
			}
		}
		return null;
	}

	/**
	 * What the reference pictures of one order add to its price, in millionths of a US dollar.
	 * The start picture counts twice: as the first frame and as the first reference.
	 *
	 * @param string   $start Start picture.
	 * @param string[] $files Further references.
	 */
	public static function surcharge( string $start, array $files ): int {
		$size   = wp_getimagesize( $start );
		$ratio  = $size && $size[0] && $size[1] ? max( $size[0], $size[1] ) / min( $size[0], $size[1] ) : 16 / 9;
		$tokens = (int) ceil( 576 * min( 2.5, $ratio ) ); // First frame at 768p: 24 by 24 units for a square.
		foreach ( array_merge( array( $start ), $files ) as $file ) {
			$tokens += self::tokens( $file ) ?? 2560;
		}
		return (int) ceil( max( 0, $tokens - self::INCLUDED_TOKENS ) * self::USD_PER_1000 * 1000 );
	}

	/**
	 * The words about the pictures and the description, to add to a prompt. The first reference is
	 * the start picture.
	 *
	 * @param string[] $roles      Roles of the further references, in the order they are sent.
	 * @param string   $appearance Description of the looks, may be empty.
	 */
	public static function words( array $roles, string $appearance ): string {
		$names = array(
			self::FRONT => 'the face from the front',
			self::SIDE  => 'the face from the side',
			self::FULL  => 'the whole figure',
		);
		$list  = array();
		foreach ( array_values( $roles ) as $i => $role ) {
			$list[] = 'Image ' . ( $i + 2 ) . ' shows ' . ( $names[ $role ] ?? 'the person' );
		}
		if ( ! $list ) {
			return '';
		}
		return ' Image 1 is the start picture. The other images show the same person: ' . implode( ', ', $list ) . '.'
			. ' They count only for face, hair and build; clothes, desk, studio and framing are those of Image 1.'
			. ( '' === $appearance ? '' : ' The person: ' . rtrim( $appearance, ' .' ) . '. Where this differs from the pictures, the pictures count.' );
	}
}

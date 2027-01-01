<?php
/**
 * What can be said about a picture of a person without a model.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Render\Avatar\Figure;

defined( 'ABSPATH' ) || exit;

/**
 * Format and size are refused, everything else is only a hint that does not hold anybody up: a
 * picture in landscape may still be the right one. What a model would have to look at, such as a
 * closed mouth or the feet in the picture, is a list to tick off beside the picture. No model is
 * asked, so nothing here costs anything.
 */
final class Checks {

	/**
	 * Smallest side of a picture of a person, in pixels.
	 */
	public const MIN_SIDE = 512;

	/**
	 * Up to this share of width to height a picture still counts as upright.
	 */
	public const UPRIGHT = 1.4;

	/**
	 * The kinds of a picture of the draft that an import brings.
	 */
	public const ENDINGS = array( 'png', 'jpg', 'webp' );

	/**
	 * What a person ticks off beside a picture of the given role.
	 *
	 * @param string $role One of Figure::ROLES, or empty for a further picture of the person.
	 * @return string[]
	 */
	public static function todo( string $role ): array {
		$list = array( __( 'Face fully visible and mouth closed', 'autonewshost' ) );
		if ( Figure::FULL === $role ) {
			$list[] = __( 'Head and feet are in the picture', 'autonewshost' );
		}
		$list[] = __( 'The same person with the same clothes as on the other pictures', 'autonewshost' );
		return $list;
	}

	/**
	 * Format and size of a picture, and the hints that do not hold anybody up.
	 *
	 * @param int    $width  Width in pixels.
	 * @param int    $height Height in pixels.
	 * @param string $ending Ending the file was checked as.
	 * @return array{ok:bool,error:string,hint:string}
	 */
	public static function verdict( int $width, int $height, string $ending ): array {
		$ending = strtolower( $ending );
		if ( ! in_array( 'jpeg' === $ending ? 'jpg' : $ending, self::ENDINGS, true ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'This is no picture in the format JPEG, PNG or WebP.', 'autonewshost' ),
				'hint'  => '',
			);
		}
		if ( $width < 1 || $height < 1 ) {
			return array(
				'ok'    => false,
				'error' => __( 'The picture cannot be read.', 'autonewshost' ),
				'hint'  => '',
			);
		}
		if ( min( $width, $height ) < self::MIN_SIDE ) {
			/* translators: %d: smallest side in pixels. */
			$small = sprintf( __( 'The picture is too small. Every side needs at least %d pixels.', 'autonewshost' ), self::MIN_SIDE );
			return array(
				'ok'    => false,
				'error' => $small,
				'hint'  => '',
			);
		}
		return array(
			'ok'    => true,
			'error' => '',
			'hint'  => $width > $height * self::UPRIGHT ? __( 'This picture is wide. An upright picture suits a person better.', 'autonewshost' ) : '',
		);
	}

	/**
	 * The checks of all pictures of a draft, by attachment.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<int,array{width:int,height:int,ok:bool,error:string,hint:string}>
	 */
	public static function of( array $draft ): array {
		$images  = array_keys( Pictures::all( $draft ) );
		$doubles = self::doubles( $images );
		$found   = array();
		foreach ( $images as $image ) {
			$meta    = wp_get_attachment_metadata( $image );
			$ending  = strtolower( (string) pathinfo( (string) get_attached_file( $image ), PATHINFO_EXTENSION ) );
			$verdict = self::verdict( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), $ending );
			if ( isset( $doubles[ $image ] ) ) {
				$verdict['hint'] = trim( $verdict['hint'] . ' ' . __( 'This picture appears twice in this draft.', 'autonewshost' ) );
			}
			$found[ (int) $image ] = array(
				'width'  => (int) ( $meta['width'] ?? 0 ),
				'height' => (int) ( $meta['height'] ?? 0 ),
			) + $verdict;
		}
		return $found;
	}

	/**
	 * The attachments that hold the same file as another one of them.
	 *
	 * @param int[] $images Attachments.
	 * @return array<int,bool> Attachment => true.
	 */
	public static function doubles( array $images ): array {
		$seen = array();
		$same = array();
		foreach ( $images as $image ) {
			$file = (string) get_attached_file( (int) $image );
			if ( '' === $file || ! is_file( $file ) ) {
				continue;
			}
			$print = md5_file( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_md5_file -- a picture of the media library.
			if ( false === $print ) {
				continue;
			}
			if ( isset( $seen[ $print ] ) ) {
				$same[ (int) $image ]          = true;
				$same[ (int) $seen[ $print ] ] = true;
				continue;
			}
			$seen[ $print ] = (int) $image;
		}
		return $same;
	}
}

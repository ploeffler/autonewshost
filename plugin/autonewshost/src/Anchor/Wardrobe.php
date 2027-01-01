<?php
/**
 * The wardrobe of a presenter: the outfits they may wear.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\StaffMember;

defined( 'ABSPATH' ) || exit;

/**
 * A list of short descriptions at the person, each with an occasion, the shows it may be worn in
 * and the picture that was made of it. An outfit is always made from the original picture of the
 * person, never from the outfit of the last episode; a picture that is there is used again and
 * costs nothing. Which outfit comes next is decided here, so that every caller decides the same way.
 */
final class Wardrobe {

	public const META  = '_anh_wardrobe';
	public const RULES = '_anh_wardrobe_rules';
	public const HOW   = '_anh_wardrobe_how';
	public const LAST  = '_anh_wardrobe_last';

	/**
	 * Occasions an outfit is kept for.
	 */
	public const OCCASIONS = array( 'alltag', 'festlich', 'ernst', 'sommer', 'winter' );

	/**
	 * How the next outfit is chosen: one after the other, at random, or by the occasion.
	 */
	public const ORDER       = 'reihe';
	public const RANDOM      = 'zufall';
	public const BY_OCCASION = 'anlass';
	public const WAYS        = array( self::ORDER, self::RANDOM, self::BY_OCCASION );

	public const MAX_NAME  = 60;
	public const MAX_TEXT  = 200;
	public const MAX_RULES = 300;
	public const MAX       = 40;

	/**
	 * Outfits of a person, oldest first.
	 *
	 * @param int $member Staff id.
	 * @return array<int,array{id:string,name:string,description:string,occasion:string,shows:int[],image:int,source:int,created:int}>
	 */
	public static function of( int $member ): array {
		return self::clean( $member > 0 ? get_post_meta( $member, self::META, true ) : array() );
	}

	/**
	 * Rules for every outfit of a person, such as "not too much glitter".
	 *
	 * @param int $member Staff id.
	 */
	public static function rules( int $member ): string {
		return $member > 0 ? self::text( (string) get_post_meta( $member, self::RULES, true ), self::MAX_RULES ) : '';
	}

	/**
	 * How the next outfit of a person is chosen.
	 *
	 * @param int $member Staff id.
	 */
	public static function way( int $member ): string {
		$way = $member > 0 ? (string) get_post_meta( $member, self::HOW, true ) : '';
		return in_array( $way, self::WAYS, true ) ? $way : self::ORDER;
	}

	/**
	 * Stores the rules. An empty text removes them.
	 *
	 * @param StaffMember $member Person.
	 * @param string      $rules  Text.
	 */
	public static function save_rules( StaffMember $member, string $rules ): void {
		$rules = self::text( $rules, self::MAX_RULES );
		if ( '' === $rules ) {
			delete_post_meta( $member->id, self::RULES );
		} else {
			update_post_meta( $member->id, self::RULES, $rules );
		}
	}

	/**
	 * Stores how the next outfit is chosen; an unknown way counts as one after the other.
	 *
	 * @param StaffMember $member Person.
	 * @param string      $way    One of WAYS.
	 */
	public static function save_way( StaffMember $member, string $way ): void {
		update_post_meta( $member->id, self::HOW, in_array( $way, self::WAYS, true ) ? $way : self::ORDER );
	}

	/**
	 * Adds an outfit and returns it; null if the wardrobe is full.
	 *
	 * @param StaffMember         $member Person.
	 * @param array<string,mixed> $entry  name, description, occasion, shows, image and source.
	 * @return array<string,mixed>|null
	 */
	public static function add( StaffMember $member, array $entry ): ?array {
		$entries = self::of( $member->id );
		if ( count( $entries ) >= self::MAX ) {
			return null;
		}
		$id      = wp_generate_uuid4();
		$entries = self::clean(
			array_merge(
				$entries,
				array(
					array(
						'id'      => $id,
						'created' => time(),
					) + $entry,
				)
			)
		);
		self::save( $member, $entries );
		return self::find( self::of( $member->id ), $id );
	}

	/**
	 * Changes an outfit. A new id or date cannot come in.
	 *
	 * @param StaffMember         $member Person.
	 * @param string              $id     Outfit.
	 * @param array<string,mixed> $change Fields to change.
	 * @return array<string,mixed>|null Null if there is no such outfit.
	 */
	public static function change( StaffMember $member, string $id, array $change ): ?array {
		$entries = self::of( $member->id );
		$found   = false;
		foreach ( $entries as $index => $entry ) {
			if ( strtolower( $id ) !== $entry['id'] ) {
				continue;
			}
			$entries[ $index ] = self::clean(
				array(
					array(
						'id'      => $entry['id'],
						'created' => $entry['created'],
					) + $change + $entry,
				)
			)[0];
			$found             = true;
		}
		if ( ! $found ) {
			return null;
		}
		self::save( $member, $entries );
		return self::find( self::of( $member->id ), strtolower( $id ) );
	}

	/**
	 * Removes an outfit from the wardrobe. Its pictures stay in the media library.
	 *
	 * @param StaffMember $member Person.
	 * @param string      $id     Outfit.
	 */
	public static function remove( StaffMember $member, string $id ): bool {
		$entries = self::of( $member->id );
		$left    = array_values( array_filter( $entries, static fn( array $entry ): bool => strtolower( $id ) !== $entry['id'] ) );
		if ( count( $left ) === count( $entries ) ) {
			return false;
		}
		self::save( $member, $left );
		return true;
	}

	/**
	 * The outfit that comes next, and notes it as the one worn last. An outfit without shows may be
	 * worn everywhere; with shows only in those.
	 *
	 * @param int    $member   Staff id.
	 * @param string $way      One of WAYS; empty for the stored way.
	 * @param string $occasion Occasion of the episode; empty for any.
	 * @param int    $show     Show of the episode; 0 for any.
	 * @return array<string,mixed>|null Null if the wardrobe has nothing that fits.
	 */
	public static function next( int $member, string $way = '', string $occasion = '', int $show = 0 ): ?array {
		$entries = array_values(
			array_filter(
				self::of( $member ),
				static fn( array $entry ): bool => ( '' === $occasion || $entry['occasion'] === $occasion )
					&& ( $show <= 0 || ! $entry['shows'] || in_array( $show, $entry['shows'], true ) )
			)
		);
		if ( ! $entries ) {
			return null;
		}
		$way  = in_array( $way, self::WAYS, true ) ? $way : self::way( $member );
		$last = (string) get_post_meta( $member, self::LAST, true );
		$next = self::BY_OCCASION === $way ? self::after( $entries, $last ) : ( self::RANDOM === $way ? self::random( $entries, $last ) : self::after( $entries, $last ) );
		update_post_meta( $member, self::LAST, $next['id'] );
		return $next;
	}

	/**
	 * The outfit after the last one, from the start if there is none or it is gone.
	 *
	 * @param array<int,array<string,mixed>> $entries Outfits.
	 * @param string                         $last    Outfit worn last.
	 * @return array<string,mixed>
	 */
	private static function after( array $entries, string $last ): array {
		foreach ( $entries as $index => $entry ) {
			if ( $entry['id'] === $last ) {
				return $entries[ ( $index + 1 ) % count( $entries ) ];
			}
		}
		return $entries[0];
	}

	/**
	 * One at random, but never the one worn last while there is another.
	 *
	 * @param array<int,array<string,mixed>> $entries Outfits.
	 * @param string                         $last    Outfit worn last.
	 * @return array<string,mixed>
	 */
	private static function random( array $entries, string $last ): array {
		$rest = array_values( array_filter( $entries, static fn( array $entry ): bool => $entry['id'] !== $last ) );
		if ( ! $rest ) {
			return $entries[0];
		}
		return $rest[ wp_rand( 0, count( $rest ) - 1 ) ];
	}

	/**
	 * Pictures of the outfits of a person, as in Pictures::all().
	 *
	 * @param int $member Staff id.
	 * @return array<int,string> Attachment => wardrobe.
	 */
	public static function pictures( int $member ): array {
		$pictures = array();
		foreach ( self::of( $member ) as $entry ) {
			if ( $entry['image'] > 0 && wp_attachment_is_image( $entry['image'] ) ) {
				$pictures[ $entry['image'] ] = 'wardrobe';
			}
		}
		return $pictures;
	}

	/**
	 * One outfit by id.
	 *
	 * @param array<int,array<string,mixed>> $entries Outfits.
	 * @param string                         $id      Outfit.
	 * @return array<string,mixed>|null
	 */
	private static function find( array $entries, string $id ): ?array {
		foreach ( $entries as $entry ) {
			if ( $entry['id'] === $id ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Stores the whole list. Shows of other newsrooms and files that are no pictures are left out.
	 *
	 * @param StaffMember                    $member  Person.
	 * @param array<int,array<string,mixed>> $entries Outfits.
	 */
	private static function save( StaffMember $member, array $entries ): void {
		$shows = Repository::shows( $member->newsroom_id );
		foreach ( $entries as $index => $entry ) {
			$entries[ $index ]['shows'] = array_values( array_intersect( $entry['shows'], $shows ) );
		}
		$entries = array_slice( $entries, 0, self::MAX );
		if ( $entries ) {
			update_post_meta( $member->id, self::META, $entries );
		} else {
			delete_post_meta( $member->id, self::META );
		}
	}

	/**
	 * Only what the wardrobe understands, so that nothing else is stored or shown.
	 *
	 * @param mixed $stored Stored list.
	 * @return array<int,array{id:string,name:string,description:string,occasion:string,shows:int[],image:int,source:int,created:int}>
	 */
	private static function clean( mixed $stored ): array {
		$entries = array();
		foreach ( is_array( $stored ) ? $stored : array() as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$id = strtolower( (string) ( $entry['id'] ?? '' ) );
			if ( ! wp_is_uuid( $id ) || isset( $entries[ $id ] ) ) {
				continue;
			}
			$occasion       = (string) ( $entry['occasion'] ?? '' );
			$entries[ $id ] = array(
				'id'          => $id,
				'name'        => self::text( (string) ( $entry['name'] ?? '' ), self::MAX_NAME ),
				'description' => self::text( (string) ( $entry['description'] ?? '' ), self::MAX_TEXT ),
				'occasion'    => in_array( $occasion, self::OCCASIONS, true ) ? $occasion : self::OCCASIONS[0],
				'shows'       => array_values( array_unique( array_filter( array_map( 'absint', array_filter( (array) ( $entry['shows'] ?? array() ), 'is_scalar' ) ) ) ) ),
				'image'       => absint( $entry['image'] ?? 0 ),
				'source'      => absint( $entry['source'] ?? 0 ),
				'created'     => absint( $entry['created'] ?? 0 ),
			);
		}
		return array_slice( array_values( $entries ), 0, self::MAX );
	}

	/**
	 * A text of the wardrobe, cleaned and cut.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Highest number of characters.
	 */
	private static function text( string $text, int $limit ): string {
		return mb_substr( trim( sanitize_text_field( $text ) ), 0, $limit );
	}
}

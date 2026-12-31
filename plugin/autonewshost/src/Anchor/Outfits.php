<?php
/**
 * Which picture a presenter has in which show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Staff\Speaker;

defined( 'ABSPATH' ) || exit;

/**
 * Without a choice, or if the chosen picture is gone, the first picture of the person counts,
 * as Render\Avatar\Looks adds it.
 */
final class Outfits {

	public const META = '_anh_outfits';

	/**
	 * Choice of a person.
	 *
	 * @param int $id Staff id.
	 * @return array<int,int> Show => attachment.
	 */
	public static function of( int $id ): array {
		$meta = $id > 0 ? get_post_meta( $id, self::META, true ) : array();
		return is_array( $meta ) ? array_filter( array_map( 'intval', $meta ) ) : array();
	}

	/**
	 * Stores the choice. Shows of other newsrooms and files that are no pictures are left out.
	 *
	 * @param StaffMember    $member Person.
	 * @param array<int,int> $shows  Show => attachment, 0 for the first picture.
	 */
	public static function save( StaffMember $member, array $shows ): void {
		$shows = array_filter(
			array_intersect_key( array_map( 'intval', $shows ), array_flip( Repository::shows( $member->newsroom_id ) ) ),
			static fn( int $image ): bool => $image > 0 && wp_attachment_is_image( $image )
		);
		if ( $shows ) {
			update_post_meta( $member->id, self::META, $shows );
		} else {
			delete_post_meta( $member->id, self::META );
		}
	}

	/**
	 * Filter `anh_render_presenter`.
	 *
	 * @param mixed               $presenter Presenter so far.
	 * @param array<string,mixed> $show      Show.
	 * @param Episode             $episode   Episode.
	 * @return mixed
	 */
	public static function presenter( $presenter, array $show, Episode $episode ) {
		return is_array( $presenter ) ? self::dress( $presenter, (int) ( Speaker::stored( $episode->id )['id'] ?? 0 ), $episode->show_id ) : $presenter;
	}

	/**
	 * Filter `anh_render_co_presenters`: the same for everybody else who speaks.
	 *
	 * @param mixed               $others  List of people with id.
	 * @param array<string,mixed> $show    Show.
	 * @param Episode             $episode Episode.
	 * @return mixed
	 */
	public static function co_presenters( $others, array $show, Episode $episode ) {
		return is_array( $others )
			? array_map( static fn( $person ) => is_array( $person ) ? self::dress( $person, (int) ( $person['id'] ?? 0 ), $episode->show_id ) : $person, $others )
			: $others;
	}

	/**
	 * Puts in the picture for a show.
	 *
	 * @param array<string,mixed> $person Person as in the render job.
	 * @param int                 $id     Staff id.
	 * @param int                 $show   Show.
	 * @return array<string,mixed>
	 */
	private static function dress( array $person, int $id, int $show ): array {
		$image = self::of( $id )[ $show ] ?? 0;
		if ( $image && '' !== Looks::picture( $image ) ) {
			unset( $person['figure'] );
			$person['image_attachment'] = $image;
			$mouth                      = Looks::mouth_for_job( $id );
			unset( $person['mouth'] );
			if ( $mouth ) {
				$person['mouth'] = $mouth;
			}
		}
		return $person;
	}
}

<?php
/**
 * Whether a person is invented or real, and whether a real one agrees.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\StaffMember;

defined( 'ABSPATH' ) || exit;

/**
 * Pictures of a real person go to fal only with their consent, which must cover the transfer.
 * It is asked for once per person and kept with who gave the statement and when.
 */
final class Statement {

	public const META     = '_anh_person_statement';
	public const INVENTED = 'invented';
	public const REAL     = 'real';

	/**
	 * What was said about a person.
	 *
	 * @param int $id Staff id.
	 * @return array{kind:string,consent:bool,at:int} `kind` is empty if nothing was said.
	 */
	public static function of( int $id ): array {
		$meta = get_post_meta( $id, self::META, true );
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'kind'    => (string) ( $meta['kind'] ?? '' ),
			'consent' => ! empty( $meta['consent'] ),
			'at'      => (int) ( $meta['at'] ?? 0 ),
		);
	}

	/**
	 * Notes a statement. The caller has checked the right and the kind.
	 *
	 * @param Actor  $actor   Who says it.
	 * @param int    $id      Staff id.
	 * @param string $kind    INVENTED or REAL.
	 * @param bool   $consent Whether the real person agrees, also to the transfer to fal.
	 */
	public static function save( Actor $actor, int $id, string $kind, bool $consent ): void {
		update_post_meta(
			$id,
			self::META,
			array(
				'kind'    => $kind,
				'consent' => self::REAL === $kind && $consent,
				'by'      => $actor->user_id,
				'at'      => time(),
			)
		);
	}

	/**
	 * Why the pictures of a person must not go to fal, empty if they may.
	 *
	 * @param StaffMember $member   Member.
	 * @param int[]       $pictures Attachments.
	 */
	public static function objection( StaffMember $member, array $pictures ): string {
		$said = self::of( $member->id );
		if ( self::INVENTED === $said['kind'] || ( self::REAL === $said['kind'] && $said['consent'] ) ) {
			return '';
		}
		if ( self::REAL === $said['kind'] ) {
			return __( 'This is a real person, and their consent to the transfer of the pictures to fal is missing.', 'autonewshost' );
		}
		foreach ( $pictures as $picture ) {
			if ( ! Pictures::from_library( $picture ) ) {
				return __( 'Nobody has said yet whether this person is invented or real. Pictures of a real person go to fal only with their consent.', 'autonewshost' );
			}
		}
		return '';
	}
}

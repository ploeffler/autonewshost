<?php
/**
 * Presenters of newsrooms and shows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;

defined( 'ABSPATH' ) || exit;

/**
 * Presenters are virtual staff with the role "presenter". Name, images, voice
 * and state belong to the staff member; appearance, days on air and the choice
 * per show are stored here. Callers check capability and nonce before writing.
 */
final class Presenters {

	public const META_APPEARANCE = 'anh_appearance';
	public const META_WEEKDAYS   = 'anh_weekdays';
	public const META_SHOW       = '_anh_presenters';
	public const META_LAST       = '_anh_last_presenter';

	/**
	 * Description of the looks of a presenter.
	 *
	 * @param int $id Staff id.
	 */
	public static function appearance( int $id ): string {
		return (string) get_post_meta( $id, self::META_APPEARANCE, true );
	}

	/**
	 * Days on air, 1 (Monday) to 7; empty means every day.
	 *
	 * @param int $id Staff id.
	 * @return int[]
	 */
	public static function weekdays( int $id ): array {
		$days = get_post_meta( $id, self::META_WEEKDAYS, true );
		return is_array( $days ) ? self::days( $days ) : array();
	}

	/**
	 * Stores looks and days on air.
	 *
	 * @param int    $id         Staff id.
	 * @param string $appearance Description.
	 * @param int[]  $weekdays   Days.
	 */
	public static function save( int $id, string $appearance, array $weekdays ): void {
		update_post_meta( $id, self::META_APPEARANCE, wp_slash( sanitize_textarea_field( $appearance ) ) );
		update_post_meta( $id, self::META_WEEKDAYS, self::days( $weekdays ) );
	}

	/**
	 * Presenters of a show and how they alternate.
	 *
	 * @param int $show_id Show.
	 * @return array{ids:int[],mode:string}
	 */
	public static function of_show( int $show_id ): array {
		$meta = get_post_meta( $show_id, self::META_SHOW, true );
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'ids'  => array_values( array_map( 'intval', (array) ( $meta['ids'] ?? array() ) ) ),
			'mode' => Rotation::ROTATE === ( $meta['mode'] ?? '' ) ? Rotation::ROTATE : Rotation::FIXED,
		);
	}

	/**
	 * Stores the presenters of a show.
	 *
	 * @param int    $show_id Show.
	 * @param int[]  $ids     Staff ids; empty means all presenters of the newsroom.
	 * @param string $mode    Rotation::FIXED or Rotation::ROTATE.
	 */
	public static function save_show( int $show_id, array $ids, string $mode ): void {
		update_post_meta(
			$show_id,
			self::META_SHOW,
			array(
				'ids'  => array_values( array_unique( array_map( 'intval', $ids ) ) ),
				'mode' => Rotation::ROTATE === $mode ? Rotation::ROTATE : Rotation::FIXED,
			)
		);
	}

	/**
	 * The presenter of the next episode of a show. Deactivated ones are replaced.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @param int                 $time    Time of the broadcast.
	 */
	public static function choose( int $show_id, array $show, int $time ): ?StaffMember {
		$members = array();
		$days    = array();
		foreach ( Repository::staff( (int) ( $show['newsroom_id'] ?? 0 ), Roles::PRESENTER ) as $member ) {
			$members[ $member->id ] = $member;
			$days[ $member->id ]    = self::weekdays( $member->id );
		}
		$choice = self::of_show( $show_id );
		$id     = Rotation::pick(
			$days,
			$choice['ids'],
			$choice['mode'],
			(int) wp_date( 'N', $time ),
			(int) get_post_meta( $show_id, self::META_LAST, true )
		);
		return $members[ $id ] ?? null;
	}

	/**
	 * Valid, unique weekdays in order.
	 *
	 * @param mixed[] $days Raw values.
	 * @return int[]
	 */
	private static function days( array $days ): array {
		$days = array_unique( array_filter( array_map( 'intval', $days ), static fn( int $d ): bool => $d >= 1 && $d <= 7 ) );
		sort( $days );
		return $days;
	}
}

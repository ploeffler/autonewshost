<?php
/**
 * Optional assignment of real users to newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * User meta `anh_newsrooms`: list of newsroom ids. Callers check capability
 * and nonce before writing.
 */
final class Membership {

	public const META = 'anh_newsrooms';

	/**
	 * Newsroom ids of a user.
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public static function get( int $user_id ): array {
		$ids = get_user_meta( $user_id, self::META, true );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Replaces the newsrooms of a real user. Unknown ids are dropped.
	 *
	 * @param int   $user_id User id.
	 * @param int[] $ids     Newsroom ids.
	 */
	public static function set( int $user_id, array $ids ): bool {
		if ( $user_id <= 0 || ServiceAccount::is_service_account( $user_id ) ) {
			return false;
		}
		$ids = array_values(
			array_unique(
				array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => null !== Repository::find( $id ) )
			)
		);
		update_user_meta( $user_id, self::META, $ids );
		return true;
	}

	/**
	 * Whether a user is assigned to a newsroom.
	 *
	 * @param int $user_id     User id.
	 * @param int $newsroom_id Newsroom id.
	 */
	public static function has( int $user_id, int $newsroom_id ): bool {
		return in_array( $newsroom_id, self::get( $user_id ), true );
	}
}

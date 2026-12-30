<?php
/**
 * Optional assignment of real users to newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

use Autonewshost\Roles\Assignments;

defined( 'ABSPATH' ) || exit;

/**
 * Reads which newsrooms a person is assigned to. Roles\Assignments holds them together with the
 * roles; people who are not converted yet have the user meta `anh_newsrooms` of version 1.3, a list
 * of newsroom ids. Nothing in the plugin adds to that list any more: after going back to 1.3 the
 * old WordPress roles would count in the added newsrooms. Callers check capability and nonce
 * before writing.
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
		$map = Assignments::get( $user_id );
		return null === $map ? self::before( $user_id ) : array_values( array_filter( array_keys( $map ) ) );
	}

	/**
	 * The list of version 1.3.
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public static function before( int $user_id ): array {
		$ids = get_user_meta( $user_id, self::META, true );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Takes a newsroom out of the list of version 1.3.
	 *
	 * @param int $user_id     User id.
	 * @param int $newsroom_id Newsroom id.
	 */
	public static function forget( int $user_id, int $newsroom_id ): void {
		$ids = self::before( $user_id );
		if ( in_array( $newsroom_id, $ids, true ) ) {
			update_user_meta( $user_id, self::META, array_values( array_diff( $ids, array( $newsroom_id ) ) ) );
		}
	}

	/**
	 * Replaces the newsrooms of a real user as version 1.3 did. Unknown ids are dropped. For a
	 * converted person roles stay in the newsrooms that are kept, and new ones come without a role.
	 * To assign somebody use Assignments::set().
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
		if ( null === Assignments::get( $user_id ) ) {
			update_user_meta( $user_id, self::META, $ids );
			return true;
		}
		$had = self::get( $user_id );
		foreach ( array_diff( $had, $ids ) as $id ) {
			Assignments::remove( $user_id, $id );
		}
		foreach ( array_diff( $ids, $had ) as $id ) {
			Assignments::set( $user_id, $id, array() );
		}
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

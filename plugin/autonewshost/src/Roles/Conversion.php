<?php
/**
 * Takes over the roles of version 1.3, which counted for the whole site, into the newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Membership;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once, a few people per request. Whoever has not had their turn keeps the rights of
 * version 1.3 until then, see Assignments. An interrupted run goes on with the next request.
 */
final class Conversion {

	/**
	 * Option: the highest user id that is done, or DONE.
	 */
	public const OPTION = 'anh_newsroom_roles_state';
	public const DONE   = 'done';

	private const PORTION = 200;

	/**
	 * Converts the next people.
	 *
	 * @param mixed $portion Highest number of people (tests).
	 */
	public static function run( $portion = self::PORTION ): void {
		$state = (string) get_option( self::OPTION, '0' );
		if ( self::DONE === $state ) {
			return;
		}
		global $wpdb;
		$portion = is_int( $portion ) ? $portion : self::PORTION; // The action `init` passes an empty text.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- runs once per site, the result is not used again.
		$ids = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE user_id > %d AND ( meta_key = %s OR ( meta_key = %s AND meta_value LIKE %s ) ) ORDER BY user_id LIMIT %d",
					(int) $state,
					Membership::META,
					$wpdb->get_blog_prefix() . 'capabilities',
					'%' . $wpdb->esc_like( '"' . Definitions::PREFIX ) . '%',
					$portion
				)
			)
		);
		cache_users( $ids );
		foreach ( $ids as $id ) {
			Assignments::convert( $id );
		}
		update_option( self::OPTION, count( $ids ) < $portion ? self::DONE : (string) end( $ids ) );
	}
}

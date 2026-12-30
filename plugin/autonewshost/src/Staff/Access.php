<?php
/**
 * Autonewshost roles of real users.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Newsroom\Membership;
use Autonewshost\Roles\Assignments;

defined( 'ABSPATH' ) || exit;

/**
 * The roles of the plugin that people hold in a newsroom. WordPress roles are never touched.
 * Callers check capability and nonce.
 */
final class Access {

	/**
	 * Role keys of a user in a newsroom.
	 *
	 * @param int $user_id  User id.
	 * @param int $newsroom Newsroom id.
	 * @return string[]
	 */
	public static function roles( int $user_id, int $newsroom ): array {
		return Assignments::roles( $user_id, $newsroom );
	}

	/**
	 * Gives a user exactly these roles in a newsroom. Unknown keys are ignored.
	 *
	 * @param int      $user_id  User id.
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $keys     Role keys.
	 */
	public static function set_roles( int $user_id, int $newsroom, array $keys ): bool {
		return Assignments::set( $user_id, $newsroom, $keys );
	}

	/**
	 * Real users assigned to a newsroom, by name.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return \WP_User[]
	 */
	public static function members( int $newsroom ): array {
		$users = get_users(
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one or two rows per person of the newsrooms.
					'relation' => 'OR',
					array(
						'key'     => Assignments::key(),
						'compare' => 'EXISTS',
					),
					// People who are not converted yet.
					array(
						'key'     => Membership::META,
						'compare' => 'EXISTS',
					),
				),
				'orderby'    => 'display_name',
			)
		);
		return array_values( array_filter( $users, static fn( $user ): bool => Membership::has( (int) $user->ID, $newsroom ) ) );
	}
}

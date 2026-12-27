<?php
/**
 * Autonewshost roles of real users.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Roles\Definitions;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and changes which of the roles of this plugin a user holds. Other roles
 * are never touched. Callers check capability and nonce.
 */
final class Access {

	/**
	 * Role keys of a user.
	 *
	 * @param int $user_id User id.
	 * @return string[]
	 */
	public static function roles( int $user_id ): array {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array();
		}
		return array_values(
			array_filter(
				array_keys( Definitions::all() ),
				static fn( string $key ): bool => in_array( Definitions::slug( $key ), (array) $user->roles, true )
			)
		);
	}

	/**
	 * Gives a user exactly these roles of the plugin. Unknown keys are ignored.
	 *
	 * @param int      $user_id User id.
	 * @param string[] $keys    Role keys.
	 */
	public static function set_roles( int $user_id, array $keys ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user || ServiceAccount::is_service_account( $user_id ) ) {
			return false;
		}
		$had = self::roles( $user_id );
		foreach ( array_keys( Definitions::all() ) as $key ) {
			if ( in_array( $key, $keys, true ) && ! in_array( $key, $had, true ) ) {
				$user->add_role( Definitions::slug( $key ) );
			} elseif ( ! in_array( $key, $keys, true ) && in_array( $key, $had, true ) ) {
				$user->remove_role( Definitions::slug( $key ) );
			}
		}
		return true;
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
				'meta_key' => Membership::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'  => 'display_name',
			)
		);
		return array_values( array_filter( $users, static fn( $user ): bool => Membership::has( (int) $user->ID, $newsroom ) ) );
	}
}

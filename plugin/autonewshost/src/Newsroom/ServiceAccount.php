<?php
/**
 * Internal service account of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * One WordPress user per newsroom on whose behalf virtual staff act. It has no
 * role, no usable password and cannot log in by any core path.
 */
final class ServiceAccount {

	/**
	 * User meta that marks a service account; its value is the newsroom id.
	 */
	public const META = 'anh_virtual_actor';

	public const LOGIN_PREFIX = 'anh_virtual_actor_';

	/**
	 * Blocks every login path for service accounts.
	 */
	public static function protect(): void {
		add_filter( 'authenticate', array( self::class, 'deny_authentication' ), PHP_INT_MAX );
		add_filter( 'determine_current_user', array( self::class, 'deny_current_user' ), PHP_INT_MAX );
		add_filter( 'allow_password_reset', array( self::class, 'deny_for_service_account' ), PHP_INT_MAX, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( self::class, 'deny_application_passwords' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Whether a user is a service account.
	 *
	 * @param int $user_id User id.
	 */
	public static function is_service_account( int $user_id ): bool {
		return $user_id > 0 && (int) get_user_meta( $user_id, self::META, true ) > 0;
	}

	/**
	 * User id of a newsroom's service account, 0 if there is none.
	 *
	 * @param int $newsroom_id Newsroom post id.
	 */
	public static function find( int $newsroom_id ): int {
		$users = get_users(
			array(
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => (string) $newsroom_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'     => 'ID',
				'number'     => 1,
				'blog_id'    => 0,
			)
		);
		return (int) ( $users[0] ?? 0 );
	}

	/**
	 * Returns the service account of a newsroom and creates it when missing.
	 * An existing user without the marker is never taken over.
	 *
	 * @param int $newsroom_id Newsroom post id.
	 * @return int User id, 0 on failure.
	 */
	public static function ensure( int $newsroom_id ): int {
		$user_id = self::find( $newsroom_id );
		if ( $user_id ) {
			return $user_id;
		}
		global $wpdb;
		$login = self::LOGIN_PREFIX . $newsroom_id;
		while ( username_exists( $login ) ) {
			$login = self::LOGIN_PREFIX . $newsroom_id . '_' . strtolower( wp_generate_password( 6, false ) );
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 64 ),
				// Reserved domain: no mail can ever reach it.
				'user_email'   => $login . '@autonewshost.invalid',
				'display_name' => __( 'Virtual newsroom account', 'autonewshost' ),
				'role'         => '',
				'meta_input'   => array( self::META => (string) $newsroom_id ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		// Not a hash of anything, so no password ever matches.
		$wpdb->update( $wpdb->users, array( 'user_pass' => '*' ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $user_id );
		return (int) $user_id;
	}

	/**
	 * Filter `authenticate`.
	 *
	 * @param mixed $user WP_User, WP_Error or null.
	 * @return mixed
	 */
	public static function deny_authentication( $user ) {
		if ( $user instanceof \WP_User && self::is_service_account( (int) $user->ID ) ) {
			return new \WP_Error( 'anh_virtual_actor', __( 'This account cannot log in.', 'autonewshost' ) );
		}
		return $user;
	}

	/**
	 * Filter `determine_current_user`: covers cookies and other plugins' logins.
	 *
	 * @param mixed $user_id User id or false.
	 * @return mixed
	 */
	public static function deny_current_user( $user_id ) {
		return $user_id && self::is_service_account( (int) $user_id ) ? 0 : $user_id;
	}

	/**
	 * Filter `allow_password_reset`.
	 *
	 * @param mixed $allow   Previous decision.
	 * @param int   $user_id User id.
	 * @return mixed
	 */
	public static function deny_for_service_account( $allow, $user_id ) {
		return self::is_service_account( (int) $user_id ) ? false : $allow;
	}

	/**
	 * Filter `wp_is_application_passwords_available_for_user`.
	 *
	 * @param bool           $available Previous decision.
	 * @param \WP_User|mixed $user      User.
	 */
	public static function deny_application_passwords( $available, $user ): bool {
		return $user instanceof \WP_User && self::is_service_account( (int) $user->ID ) ? false : (bool) $available;
	}
}

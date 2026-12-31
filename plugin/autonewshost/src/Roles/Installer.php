<?php
/**
 * Writes the roles into WordPress and removes them again.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the WordPress roles on `init` whenever their definition has changed,
 * which covers activation, updates and the filter `anh_roles`. Deactivating the
 * plugin keeps them. Also used by uninstall.php, so remove() must not depend on
 * other classes.
 */
final class Installer {

	/**
	 * Option: hash of the written definition and the role slugs.
	 */
	public const OPTION = 'anh_roles_synced';

	/**
	 * Syncs if the definition differs from what was written last.
	 */
	public static function maybe_sync(): void {
		$roles = Definitions::all();
		$caps  = array_combine( array_keys( $roles ), array_column( $roles, 'capabilities' ) );
		$hash  = md5( (string) wp_json_encode( array( $caps, Capabilities::all() ) ) );
		$state = get_option( self::OPTION );
		if ( is_array( $state ) && ( $state['hash'] ?? '' ) === $hash ) {
			return;
		}

		$slugs = array();
		foreach ( $roles as $key => $role ) {
			$slug    = Definitions::slug( $key );
			$slugs[] = $slug;
			$wp_role = get_role( $slug ) ?? add_role( $slug, $role['name'], array( 'read' => true ) );
			if ( ! $wp_role ) {
				continue;
			}
			foreach ( Capabilities::all() as $cap ) {
				if ( in_array( $cap, $role['capabilities'], true ) ) {
					$wp_role->add_cap( $cap );
				} else {
					$wp_role->remove_cap( $cap );
				}
			}
		}
		// Roles that the filter no longer defines.
		foreach ( array_diff( (array) ( $state['roles'] ?? array() ), $slugs ) as $slug ) {
			remove_role( (string) $slug );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( Capabilities::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
		if ( empty( $state['research'] ) ) {
			self::grant_research( $slugs );
		}
		update_option(
			self::OPTION,
			array(
				'hash'     => $hash,
				'roles'    => $slugs,
				'research' => true,
			)
		);
	}

	/**
	 * Once: whoever may check stories by a role of their own or directly at the account may
	 * start the counter research too.
	 *
	 * @param string[] $own Role slugs of the plugin; their definition decides.
	 */
	private static function grant_research( array $own ): void {
		foreach ( array_diff( array_keys( wp_roles()->roles ), $own ) as $slug ) {
			$role = get_role( (string) $slug );
			if ( $role && ! empty( $role->capabilities[ Capabilities::REVIEW_SCRIPTS ] ) ) {
				$role->add_cap( Capabilities::COUNTER_RESEARCH );
			}
		}
		foreach ( get_users( array( 'capability' => Capabilities::REVIEW_SCRIPTS ) ) as $user ) {
			if ( ! empty( $user->caps[ Capabilities::REVIEW_SCRIPTS ] ) && ! isset( $user->caps[ Capabilities::COUNTER_RESEARCH ] ) ) {
				$user->add_cap( Capabilities::COUNTER_RESEARCH );
			}
		}
	}

	/**
	 * Removes the roles and takes the capabilities away from all other roles.
	 */
	public static function remove(): void {
		$state = get_option( self::OPTION );
		foreach ( (array) ( is_array( $state ) ? ( $state['roles'] ?? array() ) : array() ) as $slug ) {
			remove_role( (string) $slug );
		}
		foreach ( array_keys( wp_roles()->roles ) as $slug ) {
			$role = get_role( (string) $slug );
			foreach ( array_keys( $role ? $role->capabilities : array() ) as $cap ) {
				if ( str_starts_with( (string) $cap, 'anh_' ) ) {
					$role->remove_cap( (string) $cap );
				}
			}
		}
		delete_option( self::OPTION );
	}
}

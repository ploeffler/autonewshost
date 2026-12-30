<?php
/**
 * Which roles a person holds in which newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\ServiceAccount;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that reads and writes the user meta with the roles per newsroom:
 * newsroom id => role keys. An empty list means "assigned, without a role of the plugin";
 * then only rights from other sources count there. Id 0 holds the roles of somebody who had a
 * role but no newsroom before 1.4; they count only where no newsroom is concerned.
 *
 * No meta at all means that the person has not been converted, see Conversion: the WordPress
 * roles and the list `anh_newsrooms` of version 1.3 apply. An empty map means that the person
 * has been converted and holds nothing.
 *
 * Callers check capability and nonce before writing.
 */
final class Assignments {

	/**
	 * Name of the user meta behind the prefix of the site: newsroom ids are only valid there.
	 * Maintenance\Uninstall knows the name too.
	 */
	private const META = 'anh_newsroom_roles';

	/**
	 * Meta key on this site.
	 */
	public static function key(): string {
		global $wpdb;
		return $wpdb->prefix . self::META;
	}

	/**
	 * Everything a person holds.
	 *
	 * @param int $user_id User id.
	 * @return array<int,string[]>|null Newsroom id => role keys; null for a person who is not converted.
	 */
	public static function get( int $user_id ): ?array {
		$stored = $user_id > 0 ? get_user_meta( $user_id, self::key(), true ) : '';
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$map = array();
		foreach ( $stored as $newsroom => $roles ) {
			$map[ (int) $newsroom ] = array_values( array_filter( (array) $roles, 'is_string' ) );
		}
		return $map;
	}

	/**
	 * Role keys of a person in one newsroom, in the order of Definitions.
	 *
	 * @param int $user_id  User id.
	 * @param int $newsroom Newsroom id.
	 * @return string[]
	 */
	public static function roles( int $user_id, int $newsroom ): array {
		$map  = self::get( $user_id );
		$held = null === $map
			? ( Membership::has( $user_id, $newsroom ) ? self::account_roles( $user_id ) : array() )
			: ( $map[ $newsroom ] ?? array() );
		return array_values( array_intersect( array_keys( Definitions::all() ), $held ) );
	}

	/**
	 * Gives a person exactly these roles in a newsroom and assigns them to it. An empty list
	 * takes all roles away, the assignment stays. Unknown keys are ignored.
	 *
	 * @param int      $user_id  User id.
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $roles    Role keys.
	 * @return bool False for no user, a service account or an unknown newsroom.
	 */
	public static function set( int $user_id, int $newsroom, array $roles ): bool {
		if ( $newsroom <= 0 || PostTypes::NEWSROOM !== get_post_type( $newsroom ) || ! self::convert( $user_id ) ) {
			return false;
		}
		$map   = (array) self::get( $user_id );
		$roles = array_values( array_intersect( array_keys( Definitions::all() ), $roles ) );
		if ( $roles ) {
			// From now on the person has a place; nobody could see or withdraw the old roles.
			unset( $map[0] );
		} elseif ( ! empty( $map[ $newsroom ] ) ) {
			Membership::forget( $user_id, $newsroom );
		}
		$map[ $newsroom ] = $roles;
		update_user_meta( $user_id, self::key(), $map );
		return true;
	}

	/**
	 * Takes a person out of a newsroom.
	 *
	 * @param int $user_id  User id.
	 * @param int $newsroom Newsroom id.
	 * @return bool False if the person was not assigned to it.
	 */
	public static function remove( int $user_id, int $newsroom ): bool {
		if ( $newsroom <= 0 || ! self::convert( $user_id ) ) {
			return false;
		}
		// Also from the list of version 1.3, or going back to it would return the access.
		Membership::forget( $user_id, $newsroom );
		$map = (array) self::get( $user_id );
		if ( ! isset( $map[ $newsroom ] ) ) {
			return false;
		}
		unset( $map[ $newsroom ] );
		update_user_meta( $user_id, self::key(), $map );
		return true;
	}

	/**
	 * Takes over what a person has under version 1.3. The WordPress roles stay as they are. A
	 * converted person is left alone, so this can be repeated.
	 *
	 * @param int $user_id User id.
	 * @return bool Whether the person is converted now.
	 */
	public static function convert( int $user_id ): bool {
		if ( null !== self::get( $user_id ) ) {
			return true;
		}
		if ( ! get_userdata( $user_id ) || ServiceAccount::is_service_account( $user_id ) ) {
			return false;
		}
		$roles = self::account_roles( $user_id );
		$rooms = array_filter( Membership::before( $user_id ), static fn( int $id ): bool => PostTypes::NEWSROOM === get_post_type( $id ) );
		$map   = $rooms ? array_fill_keys( $rooms, $roles ) : array();
		if ( ! $rooms && $roles ) {
			$map[0] = $roles;
		}
		// Unique: a request that runs at the same time may have converted and changed the person.
		add_user_meta( $user_id, self::key(), $map, true );
		return null !== self::get( $user_id );
	}

	/**
	 * Roles of a person, in any newsroom, that hold a capability.
	 *
	 * @param int    $user_id User id.
	 * @param string $cap     Capability.
	 * @return string[] Role keys.
	 */
	public static function roles_with( int $user_id, string $cap ): array {
		$map  = self::get( $user_id );
		$held = null === $map ? self::account_roles( $user_id ) : array_merge( array(), ...array_values( $map ) );
		return array_keys(
			array_filter(
				Definitions::all(),
				static fn( array $role, string $key ): bool => in_array( $key, $held, true ) && in_array( $cap, $role['capabilities'], true ),
				ARRAY_FILTER_USE_BOTH
			)
		);
	}

	/**
	 * The WordPress roles that count for a person: those of the account, but in place of the
	 * roles of the plugin the ones held in any newsroom.
	 *
	 * @param \WP_User $user User.
	 * @return string[] Role slugs.
	 */
	public static function wp_roles( \WP_User $user ): array {
		$map = self::get( (int) $user->ID );
		if ( null === $map ) {
			return array_values( (array) $user->roles );
		}
		$slugs = array_map( array( Definitions::class, 'slug' ), array_keys( Definitions::all() ) );
		$held  = array_map( array( Definitions::class, 'slug' ), array_merge( array(), ...array_values( $map ) ) );
		return array_values( array_unique( array_merge( array_diff( (array) $user->roles, $slugs ), array_intersect( $slugs, $held ) ) ) );
	}

	/**
	 * Everybody who is converted. WordPress finds nobody by a capability that comes from here.
	 *
	 * @return int[] User ids.
	 */
	public static function users(): array {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key' => self::key(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row per person of the newsrooms.
					'fields'   => 'ID',
				)
			)
		);
	}

	/**
	 * Action `remove_user_role`: whoever takes a role of the plugin away in WordPress expects
	 * that it is gone, so it ends in every newsroom.
	 *
	 * @param int    $user_id User id.
	 * @param string $slug    WordPress role.
	 */
	public static function role_removed( $user_id, $slug ): void {
		$map = self::get( (int) $user_id );
		$key = substr( (string) $slug, strlen( Definitions::PREFIX ) );
		if ( ! $map || Definitions::slug( $key ) !== $slug ) {
			return;
		}
		$left = array_map( static fn( array $roles ): array => array_values( array_diff( $roles, array( $key ) ) ), $map );
		if ( empty( $left[0] ) ) {
			unset( $left[0] );
		}
		if ( $left !== $map ) {
			update_user_meta( (int) $user_id, self::key(), $left );
		}
	}

	/**
	 * Action `deleted_post`: roles in a deleted newsroom end with it.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public static function newsroom_deleted( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || PostTypes::NEWSROOM !== $post->post_type ) {
			return;
		}
		foreach ( self::users() as $user_id ) {
			self::remove( $user_id, (int) $post_id );
		}
	}

	/**
	 * Role keys of the plugin on the account. Read from the stored names, so a role whose
	 * definition is missing for a moment (filter `anh_roles`) is not lost.
	 *
	 * @param int $user_id User id.
	 * @return string[]
	 */
	private static function account_roles( int $user_id ): array {
		$user = get_userdata( $user_id );
		$keys = array();
		foreach ( array_keys( array_filter( $user ? (array) $user->caps : array() ) ) as $name ) {
			$name = (string) $name;
			if ( str_starts_with( $name, Definitions::PREFIX ) && ! in_array( $name, Capabilities::all(), true ) ) {
				$keys[] = substr( $name, strlen( Definitions::PREFIX ) );
			}
		}
		return $keys;
	}
}

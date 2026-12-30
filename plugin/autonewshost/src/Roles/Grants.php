<?php
/**
 * Turns the roles per newsroom into WordPress capabilities.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Filter `user_has_cap` for the capabilities of the plugin. Without a newsroom a person may what
 * they may in any of theirs; within() limits the answer to one newsroom. The WordPress roles of
 * the plugin on the account no longer count for a converted person, everything else on the
 * account does: other roles and capabilities given directly.
 */
final class Grants {

	/**
	 * User and newsroom of the check in progress, set by within().
	 *
	 * @var array{0:int,1:int}|null
	 */
	private static ?array $scope = null;

	/**
	 * Whether WordPress grants a person a capability in one newsroom. The caller has checked
	 * that the person is assigned to it.
	 *
	 * @param int    $user_id  User id.
	 * @param int    $newsroom Newsroom id.
	 * @param string $cap      One of Capabilities::all().
	 */
	public static function within( int $user_id, int $newsroom, string $cap ): bool {
		$before      = self::$scope;
		self::$scope = array( $user_id, $newsroom );
		try {
			return user_can( $user_id, $cap );
		} finally {
			self::$scope = $before;
		}
	}

	/**
	 * Filter `user_has_cap`. Runs early, so capabilities that other plugins grant with the same
	 * filter are kept.
	 *
	 * @param mixed $allcaps Capabilities of the user.
	 * @param mixed $caps    Capabilities asked for.
	 * @param mixed $args    Not used.
	 * @param mixed $user    User.
	 * @return mixed
	 */
	public static function filter( $allcaps, $caps, $args, $user ) {
		$known = Capabilities::all();
		if ( ! $user instanceof \WP_User || ! is_array( $allcaps ) || ! array_intersect( $known, (array) $caps ) ) {
			return $allcaps;
		}
		$user_id = (int) $user->ID;
		$map     = Assignments::get( $user_id );
		if ( null === $map ) {
			return $allcaps;
		}
		$held = self::$scope && self::$scope[0] === $user_id
			? ( $map[ self::$scope[1] ] ?? array() )
			: array_merge( array(), ...array_values( $map ) );

		$granted = array(); // By the roles in the newsrooms.
		$frozen  = array(); // By the WordPress roles of the plugin, which count no longer.
		$own     = array(); // By the rest of the account.
		$slugs   = array();
		foreach ( Definitions::all() as $key => $role ) {
			$slugs[] = Definitions::slug( $key );
			if ( in_array( $key, $held, true ) ) {
				$granted = array_merge( $granted, $role['capabilities'] );
			}
		}
		foreach ( (array) $user->roles as $slug ) {
			$role = get_role( (string) $slug );
			$list = $role ? $role->capabilities : array();
			if ( in_array( $slug, $slugs, true ) ) {
				$frozen += array_filter( $list );
			} else {
				$own = array_merge( $own, $list );
			}
		}
		$own = array_merge( $own, (array) $user->caps );

		foreach ( $known as $cap ) {
			if ( isset( $own[ $cap ] ) ) {
				// A capability that is denied on the account stays denied.
				$allcaps[ $cap ] = (bool) $own[ $cap ];
			} elseif ( in_array( $cap, $granted, true ) ) {
				$allcaps[ $cap ] = true;
			} elseif ( isset( $frozen[ $cap ] ) ) {
				unset( $allcaps[ $cap ] );
			}
		}
		return $allcaps;
	}
}

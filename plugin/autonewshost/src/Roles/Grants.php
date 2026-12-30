<?php
/**
 * Turns the roles per newsroom into WordPress capabilities.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Filter `user_has_cap` for the capabilities of the plugin. Without a newsroom a person may what
 * they may in any of theirs; within() limits the answer to one newsroom. The WordPress roles of
 * the plugin on the account no longer count for a converted person, everything else on the
 * account does: other roles and capabilities given directly.
 *
 * refusal() is the only rule on who may hand out roles in a newsroom.
 */
final class Grants {

	/**
	 * Post meta of a newsroom: '1' if its editors-in-chief may hand out roles.
	 */
	private const META_DELEGATED = 'anh_roles_delegated';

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
	 * Whether an administrator has allowed those who manage a newsroom to hand out roles there.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function delegated( int $newsroom ): bool {
		return '1' === get_post_meta( $newsroom, self::META_DELEGATED, true );
	}

	/**
	 * Allows it or takes it back. Callers check that an administrator asks.
	 *
	 * @param int  $newsroom Newsroom id.
	 * @param bool $on       New state.
	 */
	public static function delegate( int $newsroom, bool $on ): void {
		if ( $on ) {
			update_post_meta( $newsroom, self::META_DELEGATED, '1' );
		} else {
			delete_post_meta( $newsroom, self::META_DELEGATED );
		}
	}

	/**
	 * Why somebody may not give these roles in a newsroom. Administrators may always, and so may
	 * those who manage the newsroom and may change user roles in WordPress. Others who manage it
	 * need the permission of an administrator and never go beyond their own rights there. The same
	 * applies to taking roles away and to removing a person: then $roles is empty.
	 *
	 * The answer can tell something about the person concerned; see StaffActions::save_access().
	 *
	 * @param Actor    $actor    Who acts.
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $roles    Role keys the person is to have.
	 * @param int      $user_id  Person concerned, 0 for somebody without an account.
	 * @return string Empty if it is allowed, else a sentence for the person who acts.
	 */
	public static function refusal( Actor $actor, int $newsroom, array $roles, int $user_id = 0 ): string {
		if ( $actor->is_virtual() ) {
			return __( 'Virtual staff cannot hand out roles.', 'autonewshost' );
		}
		if ( user_can( $actor->user_id, 'manage_options' ) ) {
			return '';
		}
		if ( ! Matrix::user_allowed( $actor->user_id, Capabilities::MANAGE_NEWSROOMS, $newsroom ) ) {
			return __( 'You are not allowed to do this.', 'autonewshost' );
		}
		if ( $user_id ? user_can( $actor->user_id, 'promote_user', $user_id ) : user_can( $actor->user_id, 'promote_users' ) ) {
			return '';
		}
		if ( ! self::delegated( $newsroom ) ) {
			return __( 'Only administrators hand out roles in this newsroom. They can allow the editors-in-chief to do it too.', 'autonewshost' );
		}
		if ( array_diff( $roles, array_keys( Definitions::all() ) ) ) {
			return __( 'Unknown role.', 'autonewshost' );
		}
		if ( self::exceeds( $actor->user_id, $newsroom, $roles ) ) {
			return __( 'You can only give roles whose rights you have in this newsroom yourself.', 'autonewshost' );
		}
		if ( ! $user_id ) {
			return '';
		}
		if ( $user_id === $actor->user_id ) {
			return __( 'You cannot change your own roles.', 'autonewshost' );
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return __( 'Only an administrator can change the roles of an administrator.', 'autonewshost' );
		}
		if ( ! Assignments::convert( $user_id ) ) {
			return __( 'No such user.', 'autonewshost' );
		}
		// Roles without a newsroom (id 0) end with the first role in one, so they count as well.
		$held = array_merge( Assignments::roles( $user_id, $newsroom ), Assignments::roles( $user_id, 0 ) );
		$more = array_filter(
			Capabilities::all(),
			static fn( string $cap ): bool => Matrix::user_allowed( $user_id, $cap, $newsroom ) && ! Matrix::user_allowed( $actor->user_id, $cap, $newsroom )
		);
		return $more || self::exceeds( $actor->user_id, $newsroom, $held )
			? __( 'This person has rights that you do not have in this newsroom. Only an administrator can change their roles.', 'autonewshost' )
			: '';
	}

	/**
	 * Whether roles hold a capability that a person does not have in a newsroom.
	 *
	 * @param int      $user_id  User id.
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $roles    Role keys.
	 */
	private static function exceeds( int $user_id, int $newsroom, array $roles ): bool {
		foreach ( $roles as $role ) {
			foreach ( Definitions::capabilities( $role ) as $cap ) {
				if ( ! Matrix::user_allowed( $user_id, $cap, $newsroom ) ) {
					return true;
				}
			}
		}
		return false;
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

<?php
/**
 * Permission check for real and virtual actors.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;

defined( 'ABSPATH' ) || exit;

/**
 * Role matrix. Virtual staff get the capabilities of their staff role in their
 * own newsroom; real users get what WordPress grants them, limited to the
 * newsrooms they are assigned to (administrators: all newsrooms).
 */
final class Matrix {

	/**
	 * Whether an actor may do something.
	 *
	 * @param Actor    $actor    Who acts.
	 * @param string   $cap      One of Capabilities::all().
	 * @param int|null $newsroom Newsroom of the object concerned; null only for actions
	 *                           that belong to no newsroom.
	 */
	public static function allowed( Actor $actor, string $cap, ?int $newsroom ): bool {
		if ( ! in_array( $cap, Capabilities::all(), true ) ) {
			return false;
		}
		if ( $actor->is_virtual() ) {
			return ( null === $newsroom || $newsroom === $actor->newsroom_id )
				&& in_array( $cap, Definitions::capabilities( $actor->role ), true );
		}
		return user_can( $actor->user_id, $cap )
			&& ( null === $newsroom || self::is_assigned( $actor->user_id, $newsroom ) );
	}

	/**
	 * Maps the meta capability `anh_edit_newsroom` (filter `map_meta_cap`).
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User id.
	 * @param mixed[]  $args    Arguments: the newsroom id.
	 * @return string[]
	 */
	public static function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		if ( Capabilities::EDIT_NEWSROOM !== $cap ) {
			return $caps;
		}
		$newsroom = (int) ( $args[0] ?? 0 );
		if ( $newsroom <= 0 || ! self::is_assigned( $user_id, $newsroom ) ) {
			return array( 'do_not_allow' );
		}
		return array( Capabilities::MANAGE_NEWSROOMS );
	}

	/**
	 * Whether a real user's rights apply in a newsroom.
	 *
	 * @param int $user_id  User id.
	 * @param int $newsroom Newsroom id.
	 */
	private static function is_assigned( int $user_id, int $newsroom ): bool {
		return user_can( $user_id, 'manage_options' ) || Membership::has( $user_id, $newsroom );
	}
}

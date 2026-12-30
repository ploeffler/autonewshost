<?php
/**
 * Permission check for real and virtual actors.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\ServiceAccount;

defined( 'ABSPATH' ) || exit;

/**
 * Role matrix. Virtual staff get the capabilities of their staff role in their
 * own newsroom; real users get what their roles in the newsroom concerned allow,
 * plus what WordPress grants the account otherwise (administrators: all newsrooms).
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
		return self::user_allowed( $actor->user_id, $cap, $newsroom );
	}

	/**
	 * The same for the id of a real user. Visitors and service accounts may nothing in a newsroom.
	 *
	 * @param int      $user_id  User id.
	 * @param string   $cap      One of Capabilities::all().
	 * @param int|null $newsroom Newsroom; null: whether the user may do it in any newsroom.
	 */
	public static function user_allowed( int $user_id, string $cap, ?int $newsroom ): bool {
		if ( null === $newsroom || user_can( $user_id, 'manage_options' ) ) {
			return user_can( $user_id, $cap );
		}
		return ! ServiceAccount::is_service_account( $user_id ) && Membership::has( $user_id, $newsroom ) && Grants::within( $user_id, $newsroom, $cap );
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
		// WordPress checks the returned capability without a newsroom, so it is decided here.
		if ( $newsroom <= 0 || ! self::user_allowed( $user_id, Capabilities::MANAGE_NEWSROOMS, $newsroom ) ) {
			return array( 'do_not_allow' );
		}
		return array( Capabilities::MANAGE_NEWSROOMS );
	}
}

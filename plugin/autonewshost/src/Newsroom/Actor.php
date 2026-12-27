<?php
/**
 * Who is acting: a virtual staff member or a real user.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Author of an action, for permission checks and the log. Acting as a staff
 * member never changes the WordPress current user.
 */
final class Actor {

	public const VIRTUAL = 'virtual';
	public const REAL    = 'real';

	/**
	 * Actor set by acting_as().
	 *
	 * @var Actor|null
	 */
	private static ?Actor $current = null;

	/**
	 * Use acting_as() or real().
	 *
	 * @param string   $type        VIRTUAL or REAL.
	 * @param int      $id          Staff id (virtual) or user id (real).
	 * @param int      $user_id     WordPress user: service account or the real user.
	 * @param string   $role        Staff role; empty for real users.
	 * @param int|null $newsroom_id Newsroom of the staff member; null for real users.
	 */
	private function __construct(
		public readonly string $type,
		public readonly int $id,
		public readonly int $user_id,
		public readonly string $role,
		public readonly ?int $newsroom_id
	) {}

	/**
	 * Makes a staff member the author of the following actions.
	 *
	 * @param StaffId $staff Staff member.
	 * @throws \InvalidArgumentException For an unknown or deactivated member.
	 * @throws \RuntimeException If the newsroom has no service account and none can be created.
	 */
	public static function acting_as( StaffId $staff ): self {
		$member = Repository::member( $staff->value );
		if ( ! $member || ! $member->active || ! Repository::find( $member->newsroom_id ) ) {
			throw new \InvalidArgumentException( 'Unknown or inactive staff member.' );
		}
		$user_id = ServiceAccount::ensure( $member->newsroom_id );
		if ( ! $user_id ) {
			throw new \RuntimeException( 'No service account for the newsroom.' );
		}
		self::$current = new self( self::VIRTUAL, $member->id, $user_id, $member->role, $member->newsroom_id );
		return self::$current;
	}

	/**
	 * A real user as actor.
	 *
	 * @param int $user_id User id.
	 * @throws \InvalidArgumentException For no user or a service account.
	 */
	public static function real( int $user_id ): self {
		if ( $user_id <= 0 || ServiceAccount::is_service_account( $user_id ) ) {
			throw new \InvalidArgumentException( 'Not a real user.' );
		}
		return new self( self::REAL, $user_id, $user_id, '', null );
	}

	/**
	 * The virtual actor if one is set, else the logged-in user, else null.
	 */
	public static function current(): ?self {
		if ( self::$current ) {
			return self::$current;
		}
		$user_id = (int) get_current_user_id();
		return $user_id ? self::real( $user_id ) : null;
	}

	/**
	 * Ends acting as a staff member.
	 */
	public static function reset(): void {
		self::$current = null;
	}

	/**
	 * Whether this is a virtual staff member.
	 */
	public function is_virtual(): bool {
		return self::VIRTUAL === $this->type;
	}
}

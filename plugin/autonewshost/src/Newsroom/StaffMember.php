<?php
/**
 * A virtual staff member.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Data of one post of type `anh_staff`. Staff members have no login.
 */
final class StaffMember {

	/**
	 * Sets all fields.
	 *
	 * @param int      $id          Post id.
	 * @param int      $newsroom_id Newsroom post id.
	 * @param string   $name        Name.
	 * @param string   $role        Role key, see Roles.
	 * @param string   $biography   Biography.
	 * @param string   $voice       Voice identifier of the speech output.
	 * @param int[]    $images      Attachment ids.
	 * @param string[] $duties      Responsibilities.
	 * @param bool     $active      Whether the member can be selected.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $newsroom_id,
		public readonly string $name,
		public readonly string $role,
		public readonly string $biography,
		public readonly string $voice,
		public readonly array $images,
		public readonly array $duties,
		public readonly bool $active
	) {}
}

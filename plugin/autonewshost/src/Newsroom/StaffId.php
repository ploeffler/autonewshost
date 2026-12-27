<?php
/**
 * Id of a staff member.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps staff ids apart from user and newsroom ids.
 */
final class StaffId {

	/**
	 * Sets the id.
	 *
	 * @param int $value Post id of the staff member.
	 */
	public function __construct( public readonly int $value ) {}
}

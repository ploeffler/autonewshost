<?php
/**
 * Status values of an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Data\Episodes;

defined( 'ABSPATH' ) || exit;

/**
 * Only "planned" can be approved by virtual staff, so a decision of a person stays.
 */
final class Status {

	public const PLANNED   = Episodes::PLANNED;
	public const APPROVED  = Episodes::APPROVED;
	public const DRAFT     = 'draft';
	public const PENDING   = 'pending';
	public const REJECTED  = 'rejected';
	public const DISCARDED = 'discarded';
	public const SKIPPED   = 'skipped';

	/**
	 * States in which a person may change the text.
	 */
	public const EDITABLE = array( self::DRAFT, self::PENDING, self::REJECTED );

	/**
	 * Translated names.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::PLANNED   => __( 'Planned', 'autonewshost' ),
			self::APPROVED  => __( 'Approved', 'autonewshost' ),
			self::DRAFT     => __( 'Draft', 'autonewshost' ),
			self::PENDING   => __( 'Waiting for approval', 'autonewshost' ),
			self::REJECTED  => __( 'Rejected', 'autonewshost' ),
			self::DISCARDED => __( 'Discarded', 'autonewshost' ),
			self::SKIPPED   => __( 'Skipped: nothing to report', 'autonewshost' ),
		);
	}
}

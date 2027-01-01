<?php
/**
 * The four limits of the counter research: their names, their fields and where the fields are.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\Connectors\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Named apart so the waiting message of a story can say which limit holds it back and where it is
 * changed. Records stored before these codes carry "limit" and keep the general name.
 */
final class ResearchLimits {

	/**
	 * The reason of records stored before the limits were named apart.
	 */
	public const LEGACY = 'limit';

	/**
	 * Place in the workspace where the newsroom limit is changed.
	 */
	public const WORKSPACE = 'redaktion/profil/grenze';

	/**
	 * Field of a limit in the backend, "" for a limit of the newsroom.
	 */
	private const BACKEND_FIELDS = array(
		Budget::BLOCK_STORY_SEARCHES => 'anh-evidence-searches',
		Budget::BLOCK_STORY_COST     => 'anh-evidence-cost',
		Budget::BLOCK_SITE_COST      => 'anh-evidence-daily-cost',
		self::LEGACY                 => 'anh-evidence-limits',
	);

	/**
	 * Codes of the limits that are changed in the backend, next to the connectors.
	 *
	 * @return string[]
	 */
	public static function codes(): array {
		return array( Budget::BLOCK_STORY_SEARCHES, Budget::BLOCK_STORY_COST, Budget::BLOCK_SITE_COST );
	}

	/**
	 * Name of the limit a reason stands for, "" for a reason that is no limit.
	 *
	 * @param string $reason Reason of a counter research.
	 */
	public static function name( string $reason ): string {
		switch ( $reason ) {
			case Budget::BLOCK_STORY_SEARCHES:
				return __( 'The limit of searches per story and day is used up.', 'autonewshost' );
			case Budget::BLOCK_STORY_COST:
				return __( 'The amount for search and article texts of one story per day is used up.', 'autonewshost' );
			case Budget::BLOCK_NEWSROOM_COST:
				return __( 'The amount for search and article texts of this newsroom per day is used up.', 'autonewshost' );
			case Budget::BLOCK_SITE_COST:
				return __( 'The amount for search and article texts of the whole website per day is used up.', 'autonewshost' );
			case self::LEGACY:
				return __( 'A limit for searches and article texts is used up.', 'autonewshost' );
		}
		return '';
	}

	/**
	 * Whether the limit is changed in the backend, where only administrators reach it.
	 *
	 * @param string $reason Reason of a counter research.
	 */
	public static function in_backend( string $reason ): bool {
		return isset( self::BACKEND_FIELDS[ $reason ] );
	}

	/**
	 * Id of the field of a limit in the backend, "" for a limit of the newsroom.
	 *
	 * @param string $reason Reason of a counter research.
	 */
	public static function field( string $reason ): string {
		return self::BACKEND_FIELDS[ $reason ] ?? '';
	}
}

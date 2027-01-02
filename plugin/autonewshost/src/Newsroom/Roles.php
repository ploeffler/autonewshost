<?php
/**
 * Role keys of newsroom staff.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Keys and labels of the roles a staff member can hold. Capabilities per role
 * are defined by the roles component, not here.
 */
final class Roles {

	public const EDITOR_IN_CHIEF = 'editor_in_chief';
	public const EDITOR          = 'editor';
	public const SCRIPT_EDITOR   = 'script_editor';
	public const PRODUCER        = 'producer';
	public const APPROVER        = 'approver';
	public const OBSERVER        = 'observer';
	public const OPERATOR        = 'operator';
	public const PRESENTER       = 'presenter';
	public const DEEP_SEARCH     = 'deep_search';
	public const SPECIAL_EDITOR  = 'special_editor';

	/**
	 * All roles.
	 *
	 * @return array<string,string> Role key => label.
	 */
	public static function all(): array {
		return array(
			self::EDITOR_IN_CHIEF => __( 'Editor-in-chief', 'autonewshost' ),
			self::EDITOR          => __( 'Editor', 'autonewshost' ),
			self::SCRIPT_EDITOR   => __( 'Script editor', 'autonewshost' ),
			self::PRODUCER        => __( 'Producer', 'autonewshost' ),
			self::APPROVER        => __( 'Approver', 'autonewshost' ),
			self::OBSERVER        => __( 'Observer', 'autonewshost' ),
			self::OPERATOR        => __( 'Operations', 'autonewshost' ),
			self::PRESENTER       => __( 'Presenter', 'autonewshost' ),
			self::DEEP_SEARCH     => 'Deep-Search',
			self::SPECIAL_EDITOR  => __( 'Specialist editor', 'autonewshost' ),
		);
	}

	/**
	 * The roles a new newsroom gets a virtual member for. Deep-Search joins a newsroom only
	 * when it switches the counter research on. A specialist editor comes when the newsroom adds
	 * one, because it needs a logic of its own.
	 *
	 * @return array<string,string> Role key => label.
	 */
	public static function standard(): array {
		return array_diff_key(
			self::all(),
			array(
				self::DEEP_SEARCH    => true,
				self::SPECIAL_EDITOR => true,
			)
		);
	}

	/**
	 * Whether a role key exists.
	 *
	 * @param string $role Role key.
	 */
	public static function exists( string $role ): bool {
		return array_key_exists( $role, self::all() );
	}
}

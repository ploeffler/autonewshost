<?php
/**
 * The standard roles and what each may do.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

use Autonewshost\Newsroom\Roles as StaffRoles;

defined( 'ABSPATH' ) || exit;

/**
 * One definition per role, used for real users (WordPress role `anh_<key>`)
 * and for virtual staff (their role key). Presenters appear on air and have no
 * permissions.
 */
final class Definitions {

	public const PREFIX = 'anh_';

	/**
	 * All roles, filtered by `anh_roles`. Unknown capabilities are dropped.
	 *
	 * @return array<string,array{name:string,capabilities:string[]}> Role key => definition.
	 */
	public static function all(): array {
		$roles    = self::defaults();
		$filtered = apply_filters( 'anh_roles', $roles );
		if ( ! is_array( $filtered ) ) {
			$filtered = $roles;
		}
		$result = array();
		foreach ( $filtered as $key => $role ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9_]+$/', $key ) || ! is_array( $role ) ) {
				continue;
			}
			$result[ $key ] = array(
				'name'         => (string) ( $role['name'] ?? $key ),
				'capabilities' => array_values( array_intersect( Capabilities::all(), (array) ( $role['capabilities'] ?? array() ) ) ),
			);
		}
		return $result;
	}

	/**
	 * Capabilities of one role; empty for an unknown role.
	 *
	 * @param string $key Role key, see Newsroom\Roles.
	 * @return string[]
	 */
	public static function capabilities( string $key ): array {
		return self::all()[ $key ]['capabilities'] ?? array();
	}

	/**
	 * WordPress role slug of a role key.
	 *
	 * @param string $key Role key.
	 */
	public static function slug( string $key ): string {
		return self::PREFIX . $key;
	}

	/**
	 * The fixed standard roles.
	 *
	 * @return array<string,array{name:string,capabilities:string[]}>
	 */
	private static function defaults(): array {
		$names = StaffRoles::all();
		$caps  = array(
			// Everything editorial; settings and distribution belong to operations.
			StaffRoles::EDITOR_IN_CHIEF => array(
				Capabilities::VIEW,
				Capabilities::MANAGE_NEWSROOMS,
				Capabilities::MANAGE_STAFF,
				Capabilities::MANAGE_SHOWS,
				Capabilities::EDIT_SCRIPTS,
				Capabilities::REVIEW_SCRIPTS,
				Capabilities::APPROVE_EPISODES,
				Capabilities::PUBLISH_EPISODES,
				Capabilities::DELETE_EPISODES,
				Capabilities::MANAGE_SCHEDULE,
				Capabilities::TRIGGER_BREAKING,
				Capabilities::RUN_JOBS,
				Capabilities::VIEW_COSTS,
				Capabilities::VIEW_LOG,
				Capabilities::MANAGE_STUDIO,
				Capabilities::MANAGE_MEDIA,
				Capabilities::COUNTER_RESEARCH,
				Capabilities::MANAGE_NEWSLETTER,
			),
			StaffRoles::EDITOR          => array(
				Capabilities::VIEW,
				Capabilities::MANAGE_SHOWS,
				Capabilities::EDIT_SCRIPTS,
				Capabilities::REVIEW_SCRIPTS,
				Capabilities::MANAGE_SCHEDULE,
				Capabilities::TRIGGER_BREAKING,
				Capabilities::VIEW_LOG,
				Capabilities::MANAGE_MEDIA,
				Capabilities::COUNTER_RESEARCH,
				Capabilities::MANAGE_NEWSLETTER,
			),
			StaffRoles::SCRIPT_EDITOR   => array(
				Capabilities::VIEW,
				Capabilities::EDIT_SCRIPTS,
				Capabilities::REVIEW_SCRIPTS,
				Capabilities::COUNTER_RESEARCH,
			),
			StaffRoles::PRODUCER        => array(
				Capabilities::VIEW,
				Capabilities::RUN_JOBS,
				Capabilities::VIEW_LOG,
				Capabilities::MANAGE_STUDIO,
				Capabilities::MANAGE_MEDIA,
			),
			StaffRoles::APPROVER        => array(
				Capabilities::VIEW,
				Capabilities::APPROVE_EPISODES,
			),
			StaffRoles::OBSERVER        => array(
				Capabilities::VIEW,
				Capabilities::VIEW_LOG,
			),
			// Operations and configuration; no editorial rights, no approval.
			StaffRoles::OPERATOR        => array(
				Capabilities::VIEW,
				Capabilities::MANAGE_SETTINGS,
				Capabilities::RUN_JOBS,
				Capabilities::VIEW_COSTS,
				Capabilities::MANAGE_DISTRIBUTION,
				Capabilities::VIEW_LOG,
			),
			// Searches for further reports; judges, edits and releases nothing.
			StaffRoles::DEEP_SEARCH     => array(
				Capabilities::VIEW,
				Capabilities::COUNTER_RESEARCH,
			),
			// Brings material and its words for one logic; approves and produces nothing.
			StaffRoles::SPECIAL_EDITOR  => array(
				Capabilities::VIEW,
			),
		);
		$roles = array();
		foreach ( $caps as $key => $list ) {
			$roles[ $key ] = array(
				'name'         => 'Autonewshost: ' . $names[ $key ],
				'capabilities' => $list,
			);
		}
		return $roles;
	}
}

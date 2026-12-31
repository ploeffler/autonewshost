<?php
/**
 * Creates the default newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the newsroom "allgemein" with a full virtual staff, once. Runs on
 * `init` until it has succeeded, so it covers activation and updates; a
 * newsroom changed or deleted later is left alone.
 */
final class Seeder {

	public const DEFAULT_KEY = 'allgemein';
	public const DONE_OPTION = 'anh_default_newsroom_seeded';
	private const LOCK       = 'anh_seed_newsroom';

	/**
	 * Seeds if that has not happened yet. A lock keeps parallel requests apart.
	 */
	public static function maybe_seed(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK, 300 ) ) {
			return;
		}
		try {
			if ( self::seed() ) {
				update_option( self::DONE_OPTION, '1' );
			}
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
	}

	/**
	 * Creates whatever of the default newsroom is missing.
	 *
	 * @return bool True when complete.
	 */
	private static function seed(): bool {
		$existing = Repository::find( self::DEFAULT_KEY );
		$defaults = self::definition();
		$id       = $existing ? $existing->id : Repository::save_newsroom( array( 'key' => self::DEFAULT_KEY ) + $defaults );
		if ( ! $id || ! ServiceAccount::ensure( $id ) ) {
			return false;
		}
		$complete = true;
		foreach ( array_keys( Roles::standard() ) as $role ) {
			if ( Repository::staff( $id, $role, false ) ) {
				continue;
			}
			$member   = (array) ( $defaults['staff'][ $role ] ?? array() );
			$complete = Repository::save_staff(
				array(
					'newsroom_id' => $id,
					'role'        => $role,
					'name'        => (string) ( $member['name'] ?? Roles::all()[ $role ] ),
				) + $member
			) && $complete;
		}
		return $complete;
	}

	/**
	 * Content of the default newsroom, filtered by `anh_default_newsroom`.
	 *
	 * @return array<string,mixed> Fields of Repository::save_newsroom() plus `staff`: role => fields.
	 */
	public static function definition(): array {
		$staff = array();
		foreach ( Roles::standard() as $role => $label ) {
			/* translators: %s: role, e.g. "Editor". */
			$staff[ $role ] = array( 'name' => sprintf( __( 'Virtual staff: %s', 'autonewshost' ), $label ) );
		}
		$definition = array(
			'name'        => __( 'General', 'autonewshost' ),
			'description' => __( 'Default newsroom with virtual staff.', 'autonewshost' ),
			'ressorts'    => array(),
			'language'    => substr( (string) get_locale(), 0, 2 ),
			'style'       => array(),
			'staff'       => $staff,
		);
		$filtered   = apply_filters( 'anh_default_newsroom', $definition );
		return is_array( $filtered ) ? array_merge( $definition, $filtered ) : $definition;
	}
}

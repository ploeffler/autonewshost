<?php
/**
 * Keeps the tables at the current schema version.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Installs and migrates the database.
 */
final class Installer {

	/**
	 * Checks the schema version on every request, so updates without re-activation work too.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 1 );
	}

	/**
	 * Data migrations by the schema version that needs them.
	 *
	 * Table and column additions are handled by dbDelta; add an entry here only
	 * when existing data has to be changed. Each step must be safe to repeat.
	 *
	 * @return array<int,callable>
	 */
	public static function migrations(): array {
		return array();
	}

	/**
	 * Installs or upgrades when the stored version is older than the code.
	 *
	 * The version is stored only after success, so a failed run is repeated.
	 *
	 * @param array<int,callable>|null $migrations Replaces the built-in steps (tests).
	 * @param int                      $target     Version to reach.
	 */
	public static function maybe_upgrade( $migrations = null, int $target = Schema::VERSION ): bool {
		$installed = (int) get_option( Schema::OPTION, 0 );
		$target    = $target > 0 ? $target : Schema::VERSION;
		if ( $installed >= $target ) {
			return true;
		}

		Schema::create_tables();
		if ( ! Schema::tables_exist() ) {
			return false;
		}

		$migrations = is_array( $migrations ) ? $migrations : self::migrations();
		ksort( $migrations );
		foreach ( $migrations as $version => $step ) {
			// A fresh installation has no data to migrate.
			if ( 0 === $installed || $version <= $installed || $version > $target ) {
				continue;
			}
			if ( false === $step() ) {
				return false;
			}
			update_option( Schema::OPTION, (string) $version );
		}

		update_option( Schema::OPTION, (string) $target );
		return true;
	}
}

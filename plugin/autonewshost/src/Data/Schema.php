<?php
/**
 * Own tables of the plugin and their definitions.
 *
 * This class is the single owner of the table schema. It is also loaded by
 * uninstall.php, so it must not depend on other plugin classes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, upgrades and drops the tables.
 */
final class Schema {

	/**
	 * Schema version. Raise it with every change to the tables.
	 */
	public const VERSION = 2;

	/**
	 * Option that holds the installed schema version.
	 */
	public const OPTION = 'anh_db_version';

	/**
	 * Short names of all tables.
	 */
	public const TABLES = array( 'jobs', 'episodes', 'episode_items', 'log', 'usage' );

	/**
	 * Full table name with prefix.
	 *
	 * @param string $name One of self::TABLES.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'anh_' . $name;
	}

	/**
	 * Creates missing tables and columns with dbDelta. Safe to run repeatedly.
	 *
	 * @return array<int|string,string> Changes reported by dbDelta.
	 */
	public static function create_tables(): array {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$jobs     = self::table( 'jobs' );
		$episodes = self::table( 'episodes' );
		$items    = self::table( 'episode_items' );
		$log      = self::table( 'log' );
		$usage    = self::table( 'usage' );

		// All times are Unix timestamps (UTC).
		return dbDelta(
			array(
				"CREATE TABLE {$jobs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(40) NOT NULL,
  episode_id bigint(20) unsigned NOT NULL DEFAULT 0,
  payload longtext NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'queued',
  attempts int(10) unsigned NOT NULL DEFAULT 0,
  max_attempts int(10) unsigned NOT NULL DEFAULT 3,
  dedupe_key varchar(190) DEFAULT NULL,
  claim_token char(32) NOT NULL DEFAULT '',
  renderer varchar(40) NOT NULL DEFAULT '',
  remote_id varchar(190) NOT NULL DEFAULT '',
  error text NOT NULL,
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  available_at bigint(20) unsigned NOT NULL DEFAULT 0,
  started_at bigint(20) unsigned NOT NULL DEFAULT 0,
  finished_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY dedupe_key (dedupe_key),
  KEY status_available (status,available_at),
  KEY episode_id (episode_id)
) {$charset};",
				"CREATE TABLE {$episodes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  show_id bigint(20) unsigned NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  planned_at bigint(20) unsigned DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'planned',
  version int(10) unsigned NOT NULL DEFAULT 1,
  script_hash varchar(64) NOT NULL DEFAULT '',
  media_ids text NOT NULL,
  approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
  approved_by_type varchar(10) NOT NULL DEFAULT '',
  approved_at bigint(20) unsigned NOT NULL DEFAULT 0,
  auto_approved tinyint(1) NOT NULL DEFAULT 0,
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY show_planned (show_id,planned_at),
  KEY status (status),
  KEY post_id (post_id)
) {$charset};",
				"CREATE TABLE {$items} (
  episode_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  event_updated_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (episode_id,event_id),
  KEY event_id (event_id)
) {$charset};",
				"CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object varchar(40) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(60) NOT NULL,
  actor_type varchar(10) NOT NULL,
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details longtext NOT NULL,
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY object_ref (object,object_id),
  KEY created_at (created_at)
) {$charset};",
				"CREATE TABLE {$usage} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  call_type varchar(40) NOT NULL,
  purpose varchar(60) NOT NULL DEFAULT '',
  connection varchar(100) NOT NULL DEFAULT '',
  cost_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT '',
  show_id bigint(20) unsigned NOT NULL DEFAULT 0,
  episode_id bigint(20) unsigned NOT NULL DEFAULT 0,
  job_id bigint(20) unsigned NOT NULL DEFAULT 0,
  newsroom_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY show_created (show_id,created_at),
  KEY episode_id (episode_id)
) {$charset};",
			)
		);
	}

	/**
	 * Whether every table exists.
	 */
	public static function tables_exist(): bool {
		global $wpdb;
		foreach ( self::TABLES as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Removes all tables and the version option (uninstall).
	 */
	public static function drop_tables(): void {
		global $wpdb;
		foreach ( self::TABLES as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- own table name.
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $name ) );
		}
		delete_option( self::OPTION );
	}
}

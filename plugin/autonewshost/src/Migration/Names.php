<?php
/**
 * Names of Cross-Source Fact Check and what they are called here.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * One rule for tables, fields, taxonomies, settings and widgets. It is the same rule the
 * newsdesk was copied with (bin/newsdesk-copy.py).
 */
final class Names {

	/**
	 * Option with the table version of Cross-Source Fact Check. Its uninstaller removes it.
	 */
	public const DB_VERSION = 'factchecker_db_version';

	public const SOURCE = 'fc_source';

	/**
	 * Tables, `fc_*` there and `anh_nd_*` here => columns of the primary key.
	 */
	public const TABLES = array(
		'articles'      => array( 'id' ),
		'events'        => array( 'id' ),
		'pairs'         => array( 'pair_key' ),
		'checks'        => array( 'id' ),
		'claims'        => array( 'id' ),
		'evidence'      => array( 'id' ),
		'claim_reviews' => array( 'claim_key' ),
		'claim_log'     => array( 'id' ),
		'stats'         => array( 'day', 'source_id', 'ressort' ),
		'stat_pairs'    => array( 'day', 'source_id', 'from_id' ),
		'stat_claims'   => array( 'id' ),
		'stat_clusters' => array( 'id' ),
		'stat_report'   => array( 'period', 'ressort', 'source_id' ),
	);

	/**
	 * Columns with a source id.
	 */
	public const SOURCE_COLUMNS = array( 'source_id', 'from_id' );

	/**
	 * Taxonomies of posts and, for the folders, of sources.
	 */
	public const TAXONOMIES = array(
		'fc_folder' => 'anh_folder',
		'fc_source' => 'anh_source_tag',
		'fc_focus'  => 'anh_focus',
		'fc_rating' => 'anh_rating',
		'fc_region' => 'anh_region',
	);

	/**
	 * Options in the list of connections and connectors. They hold keys and go through the
	 * repositories instead.
	 */
	public const CONNECTIONS          = 'factchecker_connections';
	public const CONNECTIONS_MIGRATED = 'factchecker_connections_migrated';
	public const CONNECTORS           = 'factchecker_connectors';
	public const CONNECTORS_MIGRATED  = 'factchecker_connectors_migrated';
	public const OAUTH                = 'factchecker_oauth';
	public const MIRROR_STATE         = 'factchecker_mirror_state';

	/**
	 * Theme settings of the home page and the single post.
	 */
	public const THEME_MODS = array( 'factchecker_home_layout', 'factchecker_home_auto', 'factchecker_post_layout' );

	/**
	 * State of a running process, or state each plugin has to find out by itself.
	 */
	private const NOT_COPIED = array(
		self::DB_VERSION,
		self::CONNECTIONS,
		self::CONNECTIONS_MIGRATED,
		self::CONNECTORS,
		self::CONNECTORS_MIGRATED,
		self::OAUTH,
		'factchecker_run_lock',
		'factchecker_run_stage',
		'factchecker_reset_job',
		'factchecker_focus_ai_run',
		'factchecker_focus_describe_run',
		'factchecker_source_base',
		'factchecker_focus_base',
		'factchecker_latest_release',
		'factchecker_update_check_last',
	);

	/**
	 * Name of a post or term field, null for a field of somebody else.
	 *
	 * @param string $key Field name there.
	 */
	public static function meta( string $key ): ?string {
		if ( str_starts_with( $key, '_fc_' ) ) {
			return '_anh_nd_' . substr( $key, 4 );
		}
		return str_starts_with( $key, 'fc_' ) ? 'anh_nd_' . substr( $key, 3 ) : null;
	}

	/**
	 * Name of an option, null if it is not copied as it is.
	 *
	 * Old settings with a key in clear text are left out: Cross-Source Fact Check has turned
	 * them into connections long ago, and those are taken over encrypted.
	 *
	 * @param string $name Option name there.
	 */
	public static function option( string $name ): ?string {
		if ( str_starts_with( $name, 'widget_factchecker_' ) ) {
			return 'widget_anh_nd_' . substr( $name, 19 );
		}
		if ( ! str_starts_with( $name, 'factchecker_' ) || in_array( $name, self::NOT_COPIED, true ) ) {
			return null;
		}
		if ( 'factchecker_cron_key' !== $name && preg_match( '/_(key|token|secret|password)$/', $name ) ) {
			return null;
		}
		if ( preg_match( '/^factchecker_(update_result_|job_.+_lock$)/', $name ) ) {
			return null;
		}
		return 'anh_nd_' . substr( $name, 12 );
	}

	/**
	 * Id of a widget in a sidebar, unchanged if it is not one of these widgets.
	 *
	 * @param string $id Widget id, e.g. "factchecker_rating-2".
	 */
	public static function widget( string $id ): string {
		return str_starts_with( $id, 'factchecker_' ) ? 'anh_nd_' . substr( $id, 12 ) : $id;
	}
}

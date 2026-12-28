<?php
/**
 * Removes the newsdesk's data when the plugin is uninstalled.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the taxonomies are not registered during uninstall.

/**
 * Loaded by uninstall.php, only if "Remove data when uninstalling" is on, so it must not depend
 * on other classes except Data\Schema. Published posts stay. Sources, options, transients and
 * planned runs start with `anh_` and are removed by Maintenance\Uninstall. Data of the plugin
 * Cross-Source Fact Check (`fc_`, `factchecker_`) is never touched.
 */
final class Uninstall {

	private const TAXONOMIES = array( 'anh_folder', 'anh_source_tag', 'anh_focus', 'anh_rating', 'anh_region' );

	/**
	 * Removes tables, terms, post fields, widgets and theme choices. There is no way back.
	 */
	public static function run(): void {
		global $wpdb;
		require_once __DIR__ . '/Data/Schema.php';
		Data\Schema::drop();

		$in = "IN ('" . implode( "','", self::TAXONOMIES ) . "')";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed taxonomy names.
		$wpdb->query( "DELETE r FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id WHERE x.taxonomy {$in}" );
		$wpdb->query( "DELETE m FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = m.term_id WHERE x.taxonomy {$in}" );
		$wpdb->query( "DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy {$in}" );
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy {$in}" );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( 'anh_nd_' ) . '%', $wpdb->esc_like( '_anh_nd_' ) . '%' ) );
		$widgets = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'widget_anh_nd_' ) . '%' ) );
		array_map( 'delete_option', $widgets );
		array_map( 'remove_theme_mod', array( 'anh_nd_home_layout', 'anh_nd_home_auto', 'anh_nd_post_layout' ) );
	}
}

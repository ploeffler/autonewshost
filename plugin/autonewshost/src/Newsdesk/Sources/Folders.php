<?php
/**
 * Folders for sources (for example by country, type or region). A folder can
 * carry filter rules and applies shared settings to all its sources.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomy anh_folder on anh_source.
 */
final class Folders {

	public const TAXONOMY = 'anh_folder';
	public const RULES    = 'anh_nd_folder_rules';

	/**
	 * Registers the taxonomy.
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			SourcePostType::NAME,
			array(
				'labels'            => array(
					'name'          => __( 'Folders', 'autonewshost' ),
					'singular_name' => __( 'Folder', 'autonewshost' ),
					'menu_name'     => __( 'Folders', 'autonewshost' ),
					'all_items'     => __( 'All folders', 'autonewshost' ),
					'edit_item'     => __( 'Edit folder', 'autonewshost' ),
					'add_new_item'  => __( 'Add new folder', 'autonewshost' ),
					'search_items'  => __( 'Search folders', 'autonewshost' ),
					'not_found'     => __( 'No folders found.', 'autonewshost' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_in_menu'      => false,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'edit_posts',
				),
			)
		);
		register_term_meta(
			self::TAXONOMY,
			self::RULES,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_textarea_field',
				'auth_callback'     => static fn(): bool => current_user_can( 'manage_options' ),
			)
		);
	}

	/**
	 * Finds or creates a folder by name and returns its term id, 0 on failure.
	 *
	 * @param string $name Folder name.
	 */
	public static function ensure( string $name ): int {
		$name = trim( mb_substr( $name, 0, 100 ) );
		if ( '' === $name ) {
			return 0;
		}
		$term = term_exists( $name, self::TAXONOMY );
		if ( ! $term ) {
			$term = wp_insert_term( $name, self::TAXONOMY );
		}
		return is_wp_error( $term ) ? 0 : (int) ( is_array( $term ) ? $term['term_id'] : $term );
	}

	/**
	 * Rule text valid for a source: global rules, the rules of its folders with
	 * their parent folders, and its own rules.
	 *
	 * @param int $source_id Source id.
	 */
	public static function rules_for( int $source_id ): string {
		$parts = array( (string) get_option( 'anh_nd_filter_rules', '' ) );
		$terms = wp_get_object_terms( $source_id, self::TAXONOMY );
		$seen  = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				foreach ( array_merge( array( $term->term_id ), get_ancestors( $term->term_id, self::TAXONOMY, 'taxonomy' ) ) as $id ) {
					if ( ! isset( $seen[ $id ] ) ) {
						$seen[ $id ] = true;
						$parts[]     = (string) get_term_meta( (int) $id, self::RULES, true );
					}
				}
			}
		}
		$parts[] = (string) get_post_meta( $source_id, 'anh_nd_filter_rules', true );
		return implode( "\n", array_filter( $parts ) );
	}

	/**
	 * Ids of all sources in a folder including its subfolders.
	 *
	 * @param int $term_id Folder id.
	 * @return int[]
	 */
	public static function source_ids( int $term_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => SourcePostType::NAME,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- admin action on a few hundred sources.
						array(
							'taxonomy'         => self::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => array( $term_id ),
							'include_children' => true,
						),
					),
				)
			)
		);
	}

	/**
	 * Sets shared values on sources. Keys: active, fulltext, clear_errors (bool), interval (int minutes);
	 * missing keys stay unchanged.
	 *
	 * @param int[]               $ids      Source ids.
	 * @param array<string,mixed> $settings Settings.
	 * @return int Sources changed.
	 */
	public static function apply( array $ids, array $settings ): int {
		foreach ( $ids as $id ) {
			if ( isset( $settings['active'] ) ) {
				update_post_meta( $id, 'anh_nd_active', (bool) $settings['active'] );
			}
			if ( isset( $settings['fulltext'] ) ) {
				update_post_meta( $id, 'anh_nd_fulltext', (bool) $settings['fulltext'] );
			}
			if ( ! empty( $settings['clear_errors'] ) ) {
				delete_post_meta( $id, 'anh_nd_last_error' );
				delete_post_meta( $id, FailCount::META );
			}
			if ( isset( $settings['interval'] ) ) {
				update_post_meta( $id, 'anh_nd_fetch_interval', min( 1440, max( 1, (int) $settings['interval'] ) ) );
			}
		}
		return count( $ids );
	}
}

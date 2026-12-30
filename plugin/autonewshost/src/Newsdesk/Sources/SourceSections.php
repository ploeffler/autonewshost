<?php
/**
 * Sections as the sources of a newsroom name them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Publish\Sections;

defined( 'ABSPATH' ) || exit;

/**
 * An import may bring a source with a section that the list of the website does not have. Its
 * stories get that section, so the profile of a newsroom has to offer it.
 */
final class SourceSections {

	/**
	 * Days back in which the stories of a newsroom count.
	 */
	public const DAYS = 30;

	/**
	 * A path with the names of the website where they differ only in case or spaces. Other names
	 * stay as they are.
	 *
	 * @param string $path Section such as "Politics > Domestic".
	 */
	public static function canonical( string $path ): string {
		$names = array_filter( array_map( 'trim', explode( '>', sanitize_text_field( $path ) ) ), static fn( string $name ): bool => '' !== $name );
		return implode( Categories::SEPARATOR, Sections::canonical( Categories::tree_with_fallback(), array_values( $names ) ) );
	}

	/**
	 * Main section of a path if the website does not have it, else an empty string.
	 *
	 * @param string $path Section path.
	 */
	public static function foreign( string $path ): string {
		$main = self::main( self::canonical( $path ) );
		return isset( Categories::tree_with_fallback()[ $main ] ) ? '' : $main;
	}

	/**
	 * Main sections that active sources of a newsroom are set to and that its published stories
	 * have, most sources first. Names the selection does not tell apart are one entry.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<int,array{name:string,known:bool,sources:int,stories:int}> `known`: the website has it.
	 */
	public static function used( int $newsroom ): array {
		$site = array();
		foreach ( array_keys( Categories::tree_with_fallback() ) as $name ) {
			$site[ sanitize_title( (string) $name ) ] = (string) $name;
		}
		$found = array();
		foreach ( array(
			'sources' => self::of_sources( $newsroom ),
			'stories' => self::of_stories( $newsroom ),
		) as $kind => $rows ) {
			foreach ( $rows as $row ) {
				$name = self::main( (string) $row->path );
				$slug = sanitize_title( $name );
				if ( '' === $slug ) {
					continue;
				}
				$found[ $slug ]         ??= array(
					'name'    => $site[ $slug ] ?? $name,
					'known'   => isset( $site[ $slug ] ),
					'sources' => 0,
					'stories' => 0,
				);
				$found[ $slug ][ $kind ] += (int) $row->number;
			}
		}
		$found = array_values( $found );
		usort( $found, static fn( array $a, array $b ): int => array( $b['sources'], $b['stories'], $a['name'] ) <=> array( $a['sources'], $a['stories'], $b['name'] ) );
		return $found;
	}

	/**
	 * First name of a path.
	 *
	 * @param string $path Section path.
	 */
	private static function main( string $path ): string {
		return trim( explode( '>', $path )[0] );
	}

	/**
	 * Fixed sections of the active sources. Alert feeds never become stories.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return object[] Rows with path and number.
	 */
	private static function of_sources( int $newsroom ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.meta_value AS path, COUNT(DISTINCT p.ID) AS number FROM %i f
				INNER JOIN {$wpdb->posts} p ON p.ID = f.source_id AND p.post_status = 'publish'
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = 'anh_nd_section' AND s.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = 'anh_nd_active'
				LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = 'anh_nd_role'
				WHERE f.newsroom_id = %d AND COALESCE(a.meta_value, '1') NOT IN ('', '0') AND COALESCE(r.meta_value, '') <> 'alert'
				GROUP BY s.meta_value ORDER BY s.meta_value",
				Schema::table( 'feeds' ),
				$newsroom
			)
		);
	}

	/**
	 * Sections of the published stories its sources report on.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return object[] Rows with path and number.
	 */
	private static function of_stories( int $newsroom ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.meta_value AS path, COUNT(DISTINCT e.id) AS number FROM %i e
				INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id AND p.post_status = 'publish'
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_anh_nd_section_path' AND s.meta_value <> ''
				WHERE e.last_at >= %d AND e.id IN (SELECT r.event_id FROM %i r INNER JOIN %i f ON f.source_id = r.source_id WHERE f.newsroom_id = %d)
				GROUP BY s.meta_value ORDER BY s.meta_value",
				Schema::table( 'events' ),
				time() - self::DAYS * DAY_IN_SECONDS,
				Schema::table( 'articles' ),
				Schema::table( 'feeds' ),
				$newsroom
			)
		);
	}
}

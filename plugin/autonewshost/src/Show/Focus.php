<?php
/**
 * Focus topic of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Newsdesk\Focus\Focus as Topics;

defined( 'ABSPATH' ) || exit;

/**
 * Shows name their focus topic by its slug, so that an export fits another site.
 */
final class Focus {

	/**
	 * All focus topics: slug => name.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		$terms = taxonomy_exists( Topics::TAXONOMY ) ? get_terms(
			array(
				'taxonomy'   => Topics::TAXONOMY,
				'hide_empty' => false,
			)
		) : array();
		$all   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$all[ $term->slug ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		}
		return $all;
	}

	/**
	 * Name of a focus topic, empty if there is none with this slug.
	 *
	 * @param string $slug Slug.
	 */
	public static function name( string $slug ): string {
		$term = self::term( $slug );
		return $term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * Whether a post belongs to a focus topic or to one below it.
	 *
	 * @param int    $post_id Post.
	 * @param string $slug    Slug of the topic.
	 */
	public static function has( int $post_id, string $slug ): bool {
		$term = self::term( $slug );
		if ( ! $term ) {
			return false;
		}
		$below = get_term_children( $term->term_id, Topics::TAXONOMY );
		return has_term( array_merge( array( $term->term_id ), is_array( $below ) ? $below : array() ), Topics::TAXONOMY, $post_id );
	}

	/**
	 * The term of a slug.
	 *
	 * @param string $slug Slug.
	 */
	private static function term( string $slug ): ?\WP_Term {
		$term = '' !== $slug && taxonomy_exists( Topics::TAXONOMY ) ? get_term_by( 'slug', $slug, Topics::TAXONOMY ) : null;
		return $term instanceof \WP_Term ? $term : null;
	}
}

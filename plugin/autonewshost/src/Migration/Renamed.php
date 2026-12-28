<?php
/**
 * Menus and sidebars saved while Cross-Source Fact Check was active.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * They name taxonomies and widgets of Cross-Source Fact Check. The names are translated when they
 * are read, so what is stored stays usable for the other plugin until somebody saves it again.
 */
final class Renamed {

	/**
	 * Hooks the filters. Call only while the newsdesk runs with copied data.
	 */
	public static function register(): void {
		add_filter( 'sidebars_widgets', array( self::class, 'sidebars' ) );
		add_filter( 'wp_setup_nav_menu_item', array( self::class, 'menu_item' ), 1 );
	}

	/**
	 * Filters sidebars_widgets.
	 *
	 * @param mixed $sidebars Sidebar => widget ids.
	 * @return mixed
	 */
	public static function sidebars( $sidebars ) {
		if ( ! is_array( $sidebars ) ) {
			return $sidebars;
		}
		foreach ( $sidebars as $name => $widgets ) {
			if ( is_array( $widgets ) ) {
				$sidebars[ $name ] = array_values( array_unique( array_map( static fn( $id ) => is_string( $id ) ? Names::widget( $id ) : $id, $widgets ) ) );
			}
		}
		return $sidebars;
	}

	/**
	 * Filters wp_setup_nav_menu_item: an entry for a focus topic or a source archive.
	 *
	 * @param mixed $item Menu item.
	 * @return mixed
	 */
	public static function menu_item( $item ) {
		if ( ! is_object( $item ) || 'taxonomy' !== ( $item->type ?? '' ) || ! isset( Names::TAXONOMIES[ (string) ( $item->object ?? '' ) ] ) ) {
			return $item;
		}
		$taxonomy = Names::TAXONOMIES[ (string) $item->object ];
		$found    = Copy::term_map( $taxonomy )[ (int) $item->object_id ]['id'] ?? 0;
		$term     = $found ? get_term( $found, $taxonomy ) : null;
		$link     = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		if ( ! is_string( $link ) || '' === $link ) {
			return $item;
		}
		$item->object     = $taxonomy;
		$item->object_id  = $term->term_id;
		$item->type_label = get_taxonomy( $taxonomy )->labels->singular_name;
		$item->url        = $link;
		$item->title      = '' === (string) ( $item->post_title ?? '' ) ? $term->name : $item->post_title;
		$item->_invalid   = false;
		return $item;
	}
}

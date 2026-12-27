<?php
/**
 * Post types of newsrooms and staff.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_newsroom` and `anh_staff`. Both have no public pages, no
 * default editor screens and no REST routes.
 */
final class PostTypes {

	public const NEWSROOM = 'anh_newsroom';
	public const STAFF    = 'anh_staff';

	/**
	 * Registers both post types.
	 */
	public static function register(): void {
		self::register_type( self::NEWSROOM, __( 'Newsrooms', 'autonewshost' ), __( 'Newsroom', 'autonewshost' ) );
		self::register_type( self::STAFF, __( 'Virtual staff', 'autonewshost' ), __( 'Virtual staff member', 'autonewshost' ) );
	}

	/**
	 * Registers one internal post type.
	 *
	 * @param string $type     Post type key.
	 * @param string $plural   Plural label.
	 * @param string $singular Singular label.
	 */
	private static function register_type( string $type, string $plural, string $singular ): void {
		register_post_type(
			$type,
			array(
				'labels'          => array(
					'name'          => $plural,
					'singular_name' => $singular,
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title', 'editor' ),
				// Own capability type that no role has: editing only through the plugin.
				'capability_type' => $type,
				'map_meta_cap'    => true,
			)
		);
	}
}

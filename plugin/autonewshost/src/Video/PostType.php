<?php
/**
 * Post type of the own videos.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_video`. It has no screen and no address; the workspace uses Library and Actions.
 */
final class PostType {

	public const NAME = 'anh_video';

	/**
	 * Registers the post type. Only administrators may touch it through WordPress itself.
	 */
	public static function register_post_type(): void {
		$caps = array();
		foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' ) as $cap ) {
			$caps[ $cap ] = 'manage_options';
		}
		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'          => __( 'Own videos', 'autonewshost' ),
					'singular_name' => __( 'Own video', 'autonewshost' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'supports'            => array( 'title' ),
				'capabilities'        => $caps,
				'map_meta_cap'        => true,
			)
		);
	}
}

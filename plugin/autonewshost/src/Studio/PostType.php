<?php
/**
 * Post type of the studios.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_studio`. It has no screen of its own; the wizard uses Repository.
 */
final class PostType {

	public const NAME = 'anh_studio';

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
				'labels'       => array(
					'name'          => __( 'Studios', 'autonewshost' ),
					'singular_name' => __( 'Studio', 'autonewshost' ),
				),
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'query_var'    => false,
				'supports'     => array( 'title' ),
				'capabilities' => $caps,
				'map_meta_cap' => true,
			)
		);
	}
}

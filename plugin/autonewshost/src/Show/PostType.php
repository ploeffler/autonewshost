<?php
/**
 * Post type of the show templates.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_show`. It has no screen of its own; the admin pages use Template.
 */
final class PostType {

	public const NAME = 'anh_show';

	/**
	 * Hooks the registration.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_post_type' ) );
	}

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
					'name'          => __( 'Shows', 'autonewshost' ),
					'singular_name' => __( 'Show', 'autonewshost' ),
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

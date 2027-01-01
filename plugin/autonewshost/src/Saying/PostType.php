<?php
/**
 * Post type of the saying collection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_saying`. It has no screen of its own; the collection is read and written through
 * Store and the routes of this component, a person releases sayings in the show they belong to.
 */
final class PostType {

	public const NAME = 'anh_saying';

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
					'name'          => __( 'Sayings', 'autonewshost' ),
					'singular_name' => __( 'Saying', 'autonewshost' ),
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

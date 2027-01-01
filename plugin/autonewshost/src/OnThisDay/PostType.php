<?php
/**
 * Post type of the collection of events.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_on_this_day`. It has no screen of its own; the collection is read and written
 * through Store and the routes of this component, and a person releases an event in the area of
 * the show type.
 */
final class PostType {

        public const NAME = 'anh_on_this_day';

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
                                        'name'          => __( 'On this day', 'autonewshost' ),
                                        'singular_name' => __( 'Event of the day', 'autonewshost' ),
                                ),
                                'public'       => false,
                                'show_ui'      => false,
                                'show_in_rest' => false,
                                'rewrite'      => false,
                                'query_var'    => false,
                                'supports'     => array( 'title', 'editor' ),
                                'capabilities' => $caps,
                                'map_meta_cap' => true,
                        )
                );
        }
}

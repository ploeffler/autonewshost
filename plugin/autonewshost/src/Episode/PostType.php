<?php
/**
 * Post type of the published episodes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Registers `anh_episode`, public. Posts are created by the plugin only; people with the
 * episode rights of the newsroom may edit or remove them.
 */
final class PostType {

	public const NAME = 'anh_episode';

	/**
	 * Meta of an episode post.
	 */
	public const RECORD   = '_anh_episode';
	public const KEY      = '_anh_key';
	public const NEWSROOM = '_anh_newsroom_id';

	/**
	 * Option that remembers that the permalinks know the post type.
	 */
	private const REWRITE = 'anh_ep_rewrite';
	private const VERSION = '1';

	/**
	 * Registers the post type.
	 */
	public static function register(): void {
		$caps = array( 'create_posts' => 'do_not_allow' );
		foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts' ) as $cap ) {
			$caps[ $cap ] = Capabilities::PUBLISH_EPISODES;
		}
		foreach ( array( 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' ) as $cap ) {
			$caps[ $cap ] = Capabilities::DELETE_EPISODES;
		}
		register_post_type(
			self::NAME,
			array(
				'labels'       => array(
					'name'          => __( 'Episodes', 'autonewshost' ),
					'singular_name' => __( 'Episode', 'autonewshost' ),
					'edit_item'     => __( 'Edit episode', 'autonewshost' ),
					'view_item'     => __( 'View episode', 'autonewshost' ),
					'not_found'     => __( 'No episodes found.', 'autonewshost' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'rewrite'      => array(
					'slug'       => 'episodes',
					'with_front' => false,
				),
				// Not in the menu: episodes are managed in the workspace. Their edit screen stays reachable.
				'show_in_menu' => false,
				'show_in_rest' => false,
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'capabilities' => $caps,
				'map_meta_cap' => true,
			)
		);
		if ( get_option( self::REWRITE ) !== self::VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE, self::VERSION );
		}
	}

	/**
	 * Limits editing and deleting of an episode to the newsroom it belongs to.
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User id.
	 * @param mixed[]  $args    Arguments: the post id.
	 * @return string[]
	 */
	public static function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		if ( ! in_array( $cap, array( 'edit_post', 'delete_post', 'publish_post' ), true ) || self::NAME !== get_post_type( (int) ( $args[0] ?? 0 ) ) ) {
			return $caps;
		}
		$newsroom = (int) get_post_meta( (int) $args[0], self::NEWSROOM, true );
		$needed   = 'delete_post' === $cap ? Capabilities::DELETE_EPISODES : Capabilities::PUBLISH_EPISODES;
		return $newsroom && Matrix::allowed( Actor::real( $user_id ), $needed, $newsroom ) ? $caps : array( 'do_not_allow' );
	}
}

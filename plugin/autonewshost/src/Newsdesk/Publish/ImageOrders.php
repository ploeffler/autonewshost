<?php
/**
 * Image orders that are still open: an image that takes long is fetched later, and an order whose fate
 * nobody knows is never placed again. Kept with the post.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

defined( 'ABSPATH' ) || exit;

/**
 * The open order of a post.
 */
final class ImageOrders {

	public const META  = '_anh_nd_image_order';
	public const HOOK  = 'anh_nd_image_collect';
	public const EVERY = 5 * MINUTE_IN_SECONDS;

	/**
	 * After this time the links of the service are gone.
	 */
	public const GIVE_UP = 2 * HOUR_IN_SECONDS;

	/**
	 * Hooks the fetching.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( Images::class, 'collect' ) );
	}

	/**
	 * The open order of a post: `pending` with its numbers, or `unclear`. Empty array if none.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed>
	 */
	public static function get( int $post_id ): array {
		$order = get_post_meta( $post_id, self::META, true );
		return is_array( $order ) ? $order : array();
	}

	/**
	 * Keeps a running order and plans the next look.
	 *
	 * @param int                 $post_id Post.
	 * @param array<string,mixed> $order   Order of the service.
	 */
	public static function pending( int $post_id, array $order ): void {
		update_post_meta( $post_id, self::META, array( 'state' => 'pending' ) + $order );
		self::again( $post_id );
	}

	/**
	 * Keeps that an order of this post may exist.
	 *
	 * @param int $post_id Post.
	 */
	public static function unclear( int $post_id ): void {
		update_post_meta(
			$post_id,
			self::META,
			array(
				'state' => 'unclear',
				'at'    => time(),
			)
		);
	}

	/**
	 * Plans the next look, once.
	 *
	 * @param int $post_id Post.
	 */
	public static function again( int $post_id ): void {
		if ( ! wp_next_scheduled( self::HOOK, array( $post_id ) ) ) {
			wp_schedule_single_event( time() + self::EVERY, self::HOOK, array( $post_id ) );
		}
	}

	/**
	 * Forgets the order.
	 *
	 * @param int $post_id Post.
	 */
	public static function clear( int $post_id ): void {
		delete_post_meta( $post_id, self::META );
	}
}

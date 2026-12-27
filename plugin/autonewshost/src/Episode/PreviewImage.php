<?php
/**
 * Preview image of episodes without their own.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * Episodes without a featured image show the default image of the plugin: as poster of the
 * video player, in the structured data and wherever the theme shows the featured image.
 * The media library and the post itself stay unchanged.
 */
final class PreviewImage {

	private const FILE   = 'assets/branding/beitragsbild-default.webp';
	private const WIDTH  = 1280;
	private const HEIGHT = 720;

	/**
	 * Hooks the theme's featured image.
	 */
	public static function register(): void {
		add_filter( 'has_post_thumbnail', array( self::class, 'filter_has' ), 10, 2 );
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_html' ), 10, 2 );
	}

	/**
	 * Address of the default image.
	 */
	public static function fallback_url(): string {
		return plugins_url( self::FILE, ANH_FILE );
	}

	/**
	 * Address of the featured image, or of the default image.
	 *
	 * @param int    $post_id Post.
	 * @param string $size    Image size.
	 */
	public static function url( int $post_id, string $size = 'large' ): string {
		$own = $post_id ? (string) get_the_post_thumbnail_url( $post_id, $size ) : '';
		return '' !== $own ? $own : self::fallback_url();
	}

	/**
	 * Filter `has_post_thumbnail`: on the site, every episode has an image.
	 *
	 * @param bool          $has  Whether there is one.
	 * @param \WP_Post|null $post Post.
	 */
	public static function filter_has( $has, $post = null ): bool {
		return $has || ( $post && self::applies( get_post( $post ) ) );
	}

	/**
	 * Filter `post_thumbnail_html`.
	 *
	 * @param string $html    Image element, empty without a featured image.
	 * @param int    $post_id Post.
	 */
	public static function filter_html( $html, $post_id = 0 ): string {
		if ( '' !== (string) $html || ! self::applies( get_post( (int) $post_id ) ) ) {
			return (string) $html;
		}
		return '<img src="' . esc_url( self::fallback_url() ) . '" width="' . self::WIDTH . '" height="' . self::HEIGHT
			. '" class="wp-post-image anh-preview-image" alt="" loading="lazy" />';
	}

	/**
	 * Whether the default image belongs to a post. Never in the admin, where the editor has to
	 * see that no image is set.
	 *
	 * @param \WP_Post|null $post Post.
	 */
	private static function applies( $post ): bool {
		return $post && PostType::NAME === $post->post_type && ! is_admin() && ! get_post_thumbnail_id( $post );
	}
}

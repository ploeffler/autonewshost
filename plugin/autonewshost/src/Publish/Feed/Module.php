<?php
/**
 * Wires feeds and archive into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

use Autonewshost\Episode\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Two feeds, the archive shortcode and the admin page. Episodes and the archive page are
 * public posts and pages, so the sitemap of WordPress lists them.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		if ( did_action( 'init' ) ) {
			self::init();
		} else {
			add_action( 'init', array( self::class, 'init' ) );
		}
		add_filter( 'feed_content_type', array( self::class, 'content_type' ), 10, 2 );
		add_action( 'parse_request', array( self::class, 'ignore_conditions' ) );
		add_filter( 'wp_headers', array( self::class, 'headers' ), 10, 2 );
		add_filter( 'the_posts', array( self::class, 'filter_feed_posts' ), 10, 2 );
		add_action( 'wp_head', array( self::class, 'discovery' ) );
		add_filter( 'anh_admin_pages', array( AdminPage::class, 'pages' ) );
		add_action( 'admin_post_' . AdminPage::SAVE, array( AdminPage::class, 'save' ) );
		add_action( 'admin_post_' . AdminPage::CREATE, array( AdminPage::class, 'create_archive' ) );
	}

	/**
	 * Feeds and shortcode.
	 */
	public static function init(): void {
		add_feed( Rss::PODCAST, array( self::class, 'output' ) );
		add_feed( Rss::VIDEO, array( self::class, 'output' ) );
		add_shortcode( Archive::SHORTCODE, array( Archive::class, 'render' ) );
	}

	/**
	 * Prints a feed.
	 *
	 * @param bool   $comments Unused.
	 * @param string $kind     Name of the feed.
	 */
	public static function output( $comments, $kind ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public feed.
		$show = isset( $_GET[ Rss::SHOW ] ) && is_scalar( $_GET[ Rss::SHOW ] ) ? absint( wp_unslash( $_GET[ Rss::SHOW ] ) ) : 0;
		$xml  = Rss::render( $show, (string) $kind );
		if ( '' === $xml ) {
			wp_die( esc_html__( 'There is no such feed.', 'autonewshost' ), '', array( 'response' => 404 ) );
		}
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped XML.
	}

	/**
	 * Filter `feed_content_type`.
	 *
	 * @param string $type Content type.
	 * @param string $feed Name of the feed.
	 */
	public static function content_type( $type, $feed ): string {
		return self::is_ours( $feed ) ? 'application/rss+xml' : (string) $type;
	}

	/**
	 * WordPress answers "304 not modified" from the date of the newest published post. A
	 * withdrawn episode does not change that date, so these feeds are always sent in full.
	 *
	 * @param \WP $wp Request.
	 */
	public static function ignore_conditions( $wp ): void {
		if ( self::is_ours( $wp->query_vars['feed'] ?? '' ) ) {
			unset( $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'] );
		}
	}

	/**
	 * Filter `wp_headers`.
	 *
	 * @param array<string,mixed> $headers Headers.
	 * @param \WP                 $wp      Request.
	 * @return array<string,mixed>
	 */
	public static function headers( array $headers, $wp ): array {
		if ( self::is_ours( $wp->query_vars['feed'] ?? '' ) ) {
			unset( $headers['ETag'] );
			$headers['Last-Modified'] = false;
			$headers['Cache-Control'] = 'no-cache, must-revalidate, max-age=0';
		}
		return $headers;
	}

	/**
	 * The feeds of WordPress itself (of the post type, of searches) list episodes too.
	 * Withdrawn ones leave them at once.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param \WP_Query  $query Query.
	 * @return \WP_Post[]
	 */
	public static function filter_feed_posts( $posts, $query ): array {
		if ( ! $query->is_feed() ) {
			return (array) $posts;
		}
		return array_values(
			array_filter(
				(array) $posts,
				static fn( $post ): bool => PostType::NAME !== $post->post_type || Listing::allows( $post )
			)
		);
	}

	/**
	 * Action `wp_head`: an episode page announces the feeds of its show.
	 */
	public static function discovery(): void {
		if ( ! is_singular( PostType::NAME ) ) {
			return;
		}
		$show = (int) get_post_meta( (int) get_queried_object_id(), '_anh_show_id', true );
		$data = Rss::show( $show );
		if ( ! $data ) {
			return;
		}
		printf(
			'<link rel="alternate" type="application/rss+xml" title="%s" href="%s">' . "\n",
			esc_attr( $data['title'] ),
			esc_url( Rss::url( $show, Rss::PODCAST ) )
		);
	}

	/**
	 * Whether a feed is one of the two.
	 *
	 * @param mixed $feed Name.
	 */
	private static function is_ours( $feed ): bool {
		return in_array( $feed, array( Rss::PODCAST, Rss::VIDEO ), true );
	}
}

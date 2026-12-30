<?php
/**
 * Breaking-news list in the frontend: block and shortcode. The automatic
 * display below the header is the ticker (see Ticker).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Breaking;

use Autonewshost\Newsdesk\Check\Rating;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Categories;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the banner.
 */
final class Banner {

	public const AUTO_OPTION = 'anh_nd_breaking_banner';
	private const MAX        = 3;

	/**
	 * Hooks block, shortcode and the automatic banner.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Registers block, shortcode and style.
	 */
	public static function init(): void {
		add_shortcode( 'factchecker_breaking', array( self::class, 'render' ) );
		wp_register_style( 'anh-nd-banner', false, array(), ANH_ND_VERSION );
		wp_add_inline_style( 'anh-nd-banner', self::css() );
		wp_register_script( 'anh-nd-banner-block', plugins_url( 'assets/newsdesk/banner-block.js', ANH_ND_FILE ), array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-server-side-render', 'wp-components', 'wp-block-editor' ), ANH_ND_VERSION, true );
		wp_set_script_translations( 'anh-nd-banner-block', 'autonewshost', ANH_ND_DIR . 'languages' );
		register_block_type(
			'factchecker/breaking',
			array(
				'attributes'      => array(
					'style' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'editor_script'   => 'anh-nd-banner-block',
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * Current breaking posts: in the category "Eilmeldung", mark not ended.
	 *
	 * @return \WP_Post[]
	 */
	public static function posts(): array {
		$term = Categories::breaking( false );
		if ( ! $term ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX,
				'cat'            => $term,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few posts in one category.
					array(
						'key'     => '_anh_nd_breaking_until',
						'value'   => time(),
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		// Honour the current display window, also for posts marked under an older, longer one.
		$limit  = time() - Detector::display_seconds();
		$events = array();
		foreach ( $posts as $post ) {
			$events[ $post->ID ] = (int) get_post_meta( $post->ID, '_anh_nd_event_id', true );
		}
		$expired = array_flip( Store::expired_event_ids( array_values( $events ), time() ) );
		return array_values(
			array_filter(
				$posts,
				static function ( \WP_Post $post ) use ( $limit, $events, $expired ): bool {
					if ( isset( $expired[ $events[ $post->ID ] ] ) ) {
						return false;
					}
					$event = Store::event( (int) get_post_meta( $post->ID, '_anh_nd_event_id', true ) );
					return ! $event || (int) $event->breaking_at > $limit;
				}
			)
		);
	}

	/**
	 * Banner markup (list, or the ticker with style="ticker"), empty when there is no current breaking news.
	 *
	 * @param array|string $atts Shortcode or block attributes.
	 */
	public static function render( $atts = array() ): string {
		if ( 'ticker' === ( is_array( $atts ) ? (string) ( $atts['style'] ?? '' ) : '' ) ) {
			return Ticker::render();
		}
		$posts = self::posts();
		if ( ! $posts ) {
			return '';
		}
		wp_enqueue_style( 'anh-nd-banner' );
		$items = '';
		foreach ( $posts as $post ) {
			$event  = Store::event( (int) get_post_meta( $post->ID, '_anh_nd_event_id', true ) );
			$status = __( 'Preliminary headline, check in progress', 'autonewshost' );
			if ( $event && 'checked' === $event->status && '' !== (string) $event->rating ) {
				$status = Rating::label( (string) $event->rating );
			}
			$items .= sprintf(
				'<li><a href="%1$s">%2$s</a> <span class="fc-breaking-meta">%3$s · %4$s</span></li>',
				esc_url( get_permalink( $post ) ),
				esc_html( get_the_title( $post ) ),
				esc_html( get_the_time( wp_date( 'Y-m-d' ) === get_the_time( 'Y-m-d', $post ) ? 'H:i' : 'j.n. H:i', $post ) ),
				esc_html( $status )
			);
		}
		return '<aside class="fc-breaking" role="region" aria-label="' . esc_attr__( 'Breaking news alerts', 'autonewshost' ) . '"><strong class="fc-breaking-label">' . esc_html__( 'Breaking news', 'autonewshost' ) . '</strong><ul>' . $items . '</ul></aside>';
	}

	/**
	 * Banner style.
	 */
	private static function css(): string {
		return '.fc-breaking{display:flex;gap:.75em;align-items:baseline;background:#b00020;color:#fff;padding:.6em 1em;border-radius:var(--anh-radius,0);font-family:var(--anh-font,inherit);font-size:1rem;line-height:1.4}'
			. '.fc-breaking-label{text-transform:uppercase;letter-spacing:.05em;white-space:nowrap}'
			. '.fc-breaking ul{list-style:none;margin:0;padding:0}'
			. '.fc-breaking a{color:#fff;font-weight:600}'
			. '.fc-breaking-meta{opacity:.85;font-size:.9em}';
	}
}

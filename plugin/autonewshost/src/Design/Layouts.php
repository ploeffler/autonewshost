<?php
/**
 * Layouts for episodes and for the page "Shows" in Blocksy.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

use Autonewshost\Episode\Blocks;
use Autonewshost\Episode\Broadcasts;
use Autonewshost\Episode\PostType;
use Autonewshost\Newsdesk\Frontend\BlocksyPost;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the single template of Blocksy, like BlocksyPost does for posts. Other themes do not
 * know the hook and keep their template.
 */
final class Layouts {

	/**
	 * Hooks the output.
	 */
	public static function register(): void {
		add_filter( BlocksyPost::FILTER, array( self::class, 'output' ) );
	}

	/**
	 * Filter `blocksy:single:canvas:custom-output`.
	 *
	 * @param string|null $output Output of an earlier filter, which wins.
	 * @return string|null
	 */
	public static function output( $output ) {
		if ( is_string( $output ) && '' !== trim( $output ) ) {
			return $output;
		}
		$kind = self::kind();
		if ( '' === $kind || Settings::AUTONEWSHOST !== Settings::get()[ $kind ] ) {
			return $output;
		}
		wp_enqueue_style( Blocks::STYLE );
		$meta = 'episode' === $kind
			? '<p class="anh-page-meta"><time datetime="' . esc_attr( (string) get_the_date( 'c' ) ) . '">' . esc_html( (string) get_the_date() ) . '</time></p>'
			: '';
		return '<div class="anh-page anh-page-' . $kind . ' ct-container"><article>'
			. '<header><h1 class="anh-page-title">' . esc_html( wp_strip_all_tags( get_the_title() ) ) . '</h1>' . $meta . '</header>'
			. '<div class="entry-content">' . apply_filters( 'the_content', get_the_content() ) . '</div></article></div>'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
	}

	/**
	 * The key of the setting for the shown page, empty if there is none.
	 */
	private static function kind(): string {
		if ( is_singular( PostType::NAME ) ) {
			return 'episode';
		}
		if ( is_page() && ( has_block( Broadcasts::BLOCK ) || has_shortcode( (string) get_post()?->post_content, Broadcasts::SHORTCODE ) ) ) {
			return 'shows';
		}
		return '';
	}
}

<?php
/**
 * Square brackets from feeds and AI answers are text, never shortcodes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress runs shortcodes in the whole post content, after the blocks. A headline such as
 * "[gallery]" would therefore start a shortcode of the site, with attributes chosen by a feed.
 */
final class Brackets {

	/**
	 * Our blocks: their output shows headlines and texts of others.
	 */
	private const BLOCKS = array( 'factchecker/', 'autonewshost/' );

	/**
	 * Hooks the protection for blocks and for posts from before this version.
	 */
	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'on_block' ), 10, 2 );
		// After the blocks (9), before the shortcodes (11).
		add_filter( 'the_content', array( self::class, 'on_content' ), 10 );
	}

	/**
	 * Escapes "[" outside of comments, scripts and styles. References such as "[Q1]" and "[1]"
	 * stay as they are, no shortcode is called like that.
	 *
	 * @param string $html HTML.
	 */
	public static function escape( string $html ): string {
		if ( ! str_contains( $html, '[' ) ) {
			return $html;
		}
		$parts = preg_split( '#(<!--.*?-->|<script\b.*?</script\s*>|<style\b.*?</style\s*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return str_replace( '[', '&#91;', $html );
		}
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$parts[ $i ] = (string) preg_replace( '/\[(?!Q?\d+\])/', '&#91;', $part );
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Filter `render_block`.
	 *
	 * @param mixed $html  Output of the block.
	 * @param mixed $block Parsed block.
	 * @return mixed
	 */
	public static function on_block( $html, $block = array() ) {
		$name = is_array( $block ) ? (string) ( $block['blockName'] ?? '' ) : '';
		foreach ( self::BLOCKS as $prefix ) {
			if ( is_string( $html ) && str_starts_with( $name, $prefix ) ) {
				return self::escape( $html );
			}
		}
		return $html;
	}

	/**
	 * Filter `the_content`: posts of events as the plugin saved them. A post that somebody edited
	 * may contain shortcodes on purpose.
	 *
	 * @param mixed $content Post content.
	 * @return mixed
	 */
	public static function on_content( $content ) {
		if ( ! is_string( $content ) || ! str_contains( $content, '[' ) ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || '' === (string) get_post_meta( $post->ID, '_anh_nd_content_hash', true ) || Repair::locked( $post ) ) {
			return $content;
		}
		return self::escape( $content );
	}
}

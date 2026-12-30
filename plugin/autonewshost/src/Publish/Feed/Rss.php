<?php
/**
 * Podcast and video feed of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\PreviewImage;
use Autonewshost\Episode\Record;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * RSS 2.0 with the iTunes tags. The podcast feed carries every episode of the show (audio
 * or video), the video feed only those with video. Every item passes Disclosure\Gate.
 */
final class Rss {

	public const PODCAST = 'anh-podcast';
	public const VIDEO   = 'anh-video';

	/**
	 * Query argument with the show.
	 */
	public const SHOW = 'anh_show_id';

	/**
	 * Newest episodes in a feed. The archive has all of them.
	 */
	public const MAX_ITEMS = 100;

	/**
	 * Address of a feed. Works without rewrite rules.
	 *
	 * @param int    $show_id Show.
	 * @param string $kind    PODCAST or VIDEO.
	 */
	public static function url( int $show_id, string $kind ): string {
		return add_query_arg(
			array(
				'feed'     => $kind,
				self::SHOW => $show_id,
			),
			home_url( '/' )
		);
	}

	/**
	 * The show of a feed: it exists and has the channel "feed".
	 *
	 * @param int $show_id Show.
	 * @return array<string,mixed> Empty if there is no such feed.
	 */
	public static function show( int $show_id ): array {
		$show = $show_id > 0 ? Template::get( $show_id ) : array();
		return $show && in_array( 'feed', (array) $show['channels'], true ) ? $show : array();
	}

	/**
	 * The document.
	 *
	 * @param int    $show_id Show.
	 * @param string $kind    PODCAST or VIDEO.
	 * @return string Empty if there is no such feed.
	 */
	public static function render( int $show_id, string $kind ): string {
		$show = self::show( $show_id );
		if ( ! $show || ! in_array( $kind, array( self::PODCAST, self::VIDEO ), true ) ) {
			return '';
		}
		$language = (string) $show['language'];
		if ( '' === $language ) {
			$newsroom = Repository::find( (int) $show['newsroom_id'] );
			$language = $newsroom && '' !== $newsroom->language ? $newsroom->language : get_locale();
		}
		$label       = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
		$title       = $show['title'] . ' – ' . get_bloginfo( 'name' );
		$title       = self::VIDEO === $kind ? $title . ' (Video)' : $title;
		$description = trim( get_bloginfo( 'description' ) . ' ' . $label['description'] );
		try {
			Gate::assert(
				array(
					'disclosure'  => $label,
					'description' => $description,
				)
			);
		} catch ( MissingDisclosure $error ) {
			return '';
		}

		$items = '';
		foreach ( self::posts( $show_id ) as $post ) {
			$items .= self::item( $post, $kind );
		}

		$image = (string) get_site_icon_url( 512 );
		$xml   = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n"
			. "<channel>\n"
			. self::tag( 'title', $title )
			. self::tag( 'link', home_url( '/' ) )
			. '<atom:link href="' . self::escape( self::url( $show_id, $kind ) ) . '" rel="self" type="application/rss+xml"/>' . "\n"
			. self::tag( 'description', $description )
			. self::tag( 'language', strtolower( str_replace( '_', '-', $language ) ) )
			. self::tag( 'itunes:author', get_bloginfo( 'name' ) )
			. self::tag( 'itunes:explicit', 'false' )
			. '<itunes:category text="News"/>' . "\n";
		if ( '' !== $image ) {
			$xml .= '<itunes:image href="' . self::escape( $image ) . '"/>' . "\n";
		}
		return $xml . $items . "</channel>\n</rss>\n";
	}

	/**
	 * Published episodes of the show, newest first.
	 *
	 * @param int $show_id Show.
	 * @return \WP_Post[]
	 */
	private static function posts( int $show_id ): array {
		$query = array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'numberposts' => self::MAX_ITEMS,
			'meta_key'    => '_anh_show_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => $show_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			'lang'        => '', // Polylang: the feed of a show is the same on every language path.
		);
		return get_posts( $query );
	}

	/**
	 * One episode, empty if it must not be listed.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $kind PODCAST or VIDEO.
	 */
	private static function item( \WP_Post $post, string $kind ): string {
		if ( ! Listing::allows( $post ) ) {
			return '';
		}
		$record = Record::get( $post->ID );
		if ( Record::is_text( $record ) ) {
			// Players need a file. The episode appears here as soon as its media are finished.
			return '';
		}
		$id   = (int) $record['media']['attachment_id'];
		$mime = (string) $record['media']['mime'];
		$url  = (string) wp_get_attachment_url( $id );
		if ( '' === $url || ( self::VIDEO === $kind && ! str_starts_with( $mime, 'video/' ) ) ) {
			return '';
		}
		$label = Record::disclosure( $record );
		$lines = array( $label['description'], '' );
		foreach ( (array) ( $record['stories'] ?? array() ) as $story ) {
			$lines[] = wp_strip_all_tags( (string) $story['title'] );
			foreach ( (array) $story['sources'] as $source ) {
				$lines[] = '- ' . trim( wp_strip_all_tags( (string) $source['publisher'] ) . ' ' . esc_url_raw( (string) $source['url'] ) );
			}
		}
		$description = trim( implode( "\n", $lines ) );
		$metadata    = array();
		foreach ( array_keys( $label['metadata'] ) as $key ) {
			$metadata[ $key ] = get_post_meta( $post->ID, $key, true );
		}
		try {
			Gate::assert(
				array(
					'disclosure'    => $label,
					'auto_approved' => ! empty( $record['auto_approved'] ),
					'description'   => $description,
					'metadata'      => $metadata,
				)
			);
		} catch ( MissingDisclosure $error ) {
			return '';
		}

		$link  = (string) get_permalink( $post );
		$bytes = (int) ( $record['media']['bytes'] ?? 0 );
		$meta  = wp_get_attachment_metadata( $id );
		$image = PreviewImage::url( $post->ID, 'full' );
		$xml   = "<item>\n"
			. self::tag( 'title', wp_specialchars_decode( $post->post_title, ENT_QUOTES ) )
			. self::tag( 'link', $link )
			. '<guid isPermaLink="false">anh-episode-' . (int) $record['episode_id'] . "</guid>\n"
			. self::tag( 'pubDate', (string) get_post_time( DATE_RSS, true, $post ) )
			. self::tag( 'description', $description )
			. self::tag( 'itunes:summary', $label['description'] )
			. '<enclosure url="' . self::escape( $url ) . '" length="' . $bytes . '" type="' . self::escape( $mime ) . '"/>' . "\n";
		if ( ! empty( $meta['length'] ) ) {
			$xml .= self::tag( 'itunes:duration', (string) (int) $meta['length'] );
		}
		$xml .= '<itunes:image href="' . self::escape( $image ) . '"/>' . "\n";
		return $xml . "</item>\n";
	}

	/**
	 * One element with text content.
	 *
	 * @param string $name  Element name, fixed in the code.
	 * @param string $value Text.
	 */
	private static function tag( string $name, string $value ): string {
		return '<' . $name . '>' . self::escape( $value ) . '</' . $name . ">\n";
	}

	/**
	 * Text for element content and attributes, without characters XML does not allow.
	 *
	 * @param string $value Text.
	 */
	private static function escape( string $value ): string {
		$value = wp_check_invalid_utf8( $value, true );
		$value = (string) preg_replace( '/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
		return htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}

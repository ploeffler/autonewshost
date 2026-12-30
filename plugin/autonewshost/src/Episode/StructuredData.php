<?php
/**
 * Schema.org data of an episode page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\I18n\Language;

defined( 'ABSPATH' ) || exit;

/**
 * VideoObject or AudioObject as JSON-LD, only with addresses of this site.
 */
final class StructuredData {

	/**
	 * Action `wp_head`.
	 */
	public static function output(): void {
		if ( ! is_singular( PostType::NAME ) || post_password_required() ) {
			return;
		}
		$data = self::of( (int) get_queried_object_id() );
		if ( $data ) {
			// JSON_HEX_TAG keeps titles from closing the script element.
			echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * The data of a post, empty if visitors cannot see the episode.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed>
	 */
	public static function of( int $post_id ): array {
		$record = Record::get( $post_id );
		if ( ! Record::is_current( $record ) ) {
			return array();
		}
		$label = Record::disclosure( $record );
		if ( Record::is_text( $record ) ) {
			return array(
				'@context'      => 'https://schema.org',
				'@type'         => 'NewsArticle',
				'headline'      => wp_strip_all_tags( get_the_title( $post_id ) ),
				'description'   => $label['description'],
				'articleBody'   => (string) $record['transcript'],
				'datePublished' => (string) get_post_time( 'c', false, $post_id ),
				'inLanguage'    => Language::of( (string) ( $record['language'] ?? '' ) ),
				'url'           => (string) get_permalink( $post_id ),
				'creditText'    => $label['short'],
				'image'         => PreviewImage::url( $post_id ),
			);
		}
		$id   = (int) $record['media']['attachment_id'];
		$data = array(
			'@context'       => 'https://schema.org',
			'@type'          => str_starts_with( (string) $record['media']['mime'], 'video/' ) ? 'VideoObject' : 'AudioObject',
			'name'           => wp_strip_all_tags( get_the_title( $post_id ) ),
			'description'    => $label['description'],
			'uploadDate'     => (string) get_post_time( 'c', false, $post_id ),
			'contentUrl'     => (string) wp_get_attachment_url( $id ),
			'encodingFormat' => (string) $record['media']['mime'],
			'inLanguage'     => Language::of( (string) ( $record['language'] ?? '' ) ),
			'url'            => (string) get_permalink( $post_id ),
			'creditText'     => $label['short'],
		);
		$meta = wp_get_attachment_metadata( $id );
		if ( ! empty( $meta['length'] ) ) {
			$data['duration'] = 'PT' . (int) $meta['length'] . 'S';
		}
		$data['thumbnailUrl'] = PreviewImage::url( $post_id );
		return $data;
	}
}

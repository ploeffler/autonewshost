<?php
/**
 * Which episodes may be listed.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Asked on every request, so a withdrawn episode is gone at once and not only after the
 * next background run has set its post back to draft.
 */
final class Listing {

	/**
	 * The event source, null without a usable Cross-Source Fact Check.
	 */
	public static function source(): ?EventSource {
		/**
		 * Filters the event source of feeds and archive.
		 *
		 * @param EventSource|null $source Source of this site.
		 */
		$source = apply_filters( 'anh_feed_source', Provider::get() );
		return $source instanceof EventSource ? $source : null;
	}

	/**
	 * Whether a post is a published episode whose approval stands, without a story the
	 * editors have judged false since. Without an event source nothing is listed.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function allows( \WP_Post $post ): bool {
		if ( PostType::NAME !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password
			|| (int) get_post_time( 'U', true, $post ) < Retention::since() ) {
			return false;
		}
		$record = Record::get( $post->ID );
		$source = self::source();
		if ( ! $source || ! Record::is_current( $record ) ) {
			return false;
		}
		foreach ( (array) ( $record['stories'] ?? array() ) as $story ) {
			foreach ( $source->claims( (int) $story['event_id'] ) as $claim ) {
				if ( 'falsch' === $claim->editorial_verdict ) {
					return false;
				}
			}
		}
		return true;
	}
}

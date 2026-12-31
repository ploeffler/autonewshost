<?php
/**
 * What a week has to tell.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\Episode\PostType as Episodes;
use Autonewshost\Newsdesk\Check\Rating;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Publish\Feed\Listing;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables, no object cache layer.

/**
 * Only checked stories with a published post. Title, summary and link are those of the post, so
 * what an editor has changed counts. Titles of ratings and headings follow the current locale.
 */
final class Content {

	/**
	 * Events looked through; more than any newsroom publishes in a week worth telling.
	 */
	private const CANDIDATES = 200;

	/**
	 * Words of a summary.
	 */
	private const WORDS = 60;

	/**
	 * Events of a newsroom whose post was published in a span, the most important first: more
	 * media, then breaking news, then the newer one.
	 *
	 * @param int                $newsroom Newsroom id.
	 * @param \DateTimeImmutable $from     Start, not included.
	 * @param \DateTimeImmutable $to       End, included.
	 * @param int                $most     Most stories.
	 * @return int[] Event ids.
	 */
	public static function events( int $newsroom, \DateTimeImmutable $from, \DateTimeImmutable $to, int $most ): array {
		global $wpdb;
		$utc = new \DateTimeZone( 'UTC' );
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT e.id FROM %i e INNER JOIN %i p ON p.ID = e.post_id
				WHERE e.status = 'checked' AND e.rating NOT IN ('', 'held') AND p.post_status = 'publish' AND p.post_password = ''
				AND p.post_date_gmt > %s AND p.post_date_gmt <= %s
				AND e.id IN (SELECT a.event_id FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE f.newsroom_id = %d)
				ORDER BY e.publisher_count DESC, (e.breaking_at > 0) DESC, p.post_date_gmt DESC, e.id DESC LIMIT %d",
				Schema::table( 'events' ),
				$wpdb->posts,
				$from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				$to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				Schema::table( 'articles' ),
				Schema::table( 'feeds' ),
				$newsroom,
				self::CANDIDATES
			)
		);
		return array_slice( array_values( array_filter( array_map( 'intval', $ids ), array( self::class, 'stands' ) ) ), 0, max( 0, $most ) );
	}

	/**
	 * Whether a story can be told: checked, its post still published, and no statement judged
	 * false by the editors.
	 *
	 * @param int $event_id Event.
	 */
	public static function stands( int $event_id ): bool {
		$event = Store::event( $event_id );
		if ( ! $event || 'checked' !== $event->status || in_array( $event->rating, array( '', 'held' ), true ) ) {
			return false;
		}
		$post = get_post( (int) $event->post_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		$source = Listing::source();
		foreach ( $source ? $source->claims( $event_id ) : array() as $claim ) {
			if ( 'falsch' === $claim->editorial_verdict ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Published episodes of the shows of a newsroom in a span, oldest first.
	 *
	 * @param int                $newsroom Newsroom id.
	 * @param \DateTimeImmutable $from     Start, not included.
	 * @param \DateTimeImmutable $to       End, included.
	 * @return int[] Post ids.
	 */
	public static function episodes( int $newsroom, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$shows = Repository::shows( $newsroom );
		if ( ! $shows ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'   => Episodes::NAME,
				'post_status' => 'publish',
				'numberposts' => 50,
				'orderby'     => 'date',
				'order'       => 'ASC',
				'date_query'  => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => gmdate( 'Y-m-d H:i:s', $from->getTimestamp() ),
						'before' => gmdate( 'Y-m-d H:i:s', $to->getTimestamp() + 1 ),
					),
				),
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a week.
					array(
						'key'     => '_anh_show_id',
						'value'   => $shows,
						'compare' => 'IN',
					),
				),
			)
		);
		return array_map( static fn( \WP_Post $post ): int => (int) $post->ID, array_values( array_filter( $posts, array( Listing::class, 'allows' ) ) ) );
	}

	/**
	 * The body of an edition, without the AI notice. Every story names its sources.
	 *
	 * @param int[] $events   Event ids, see events().
	 * @param int[] $episodes Post ids, see episodes().
	 */
	public static function html( array $events, array $episodes ): string {
		$articles = Store::articles_of( $events );
		$html     = '';
		foreach ( $events as $id ) {
			$event = Store::event( $id );
			$post  = get_post( (int) $event->post_id );
			$text  = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : (string) $event->summary;
			$link  = (string) get_permalink( $post );
			$html .= sprintf( "<h2><a href=\"%s\">%s</a></h2>\n", esc_url( $link ), esc_html( self::title( $post ) ) );
			$html .= sprintf( "<p><strong>%s</strong></p>\n", esc_html( Rating::label( (string) $event->rating ) ) );
			$html .= sprintf( "<p>%s</p>\n", esc_html( wp_trim_words( wp_strip_all_tags( strip_shortcodes( $text ) ), self::WORDS ) ) );

			$sources = array();
			foreach ( $articles[ $id ] ?? array() as $article ) {
				$name = (string) ( $article->publisher ?: wp_parse_url( $article->url, PHP_URL_HOST ) );
				if ( '' !== $name && ! isset( $sources[ $name ] ) ) {
					$sources[ $name ] = sprintf( '<a href="%s">%s</a>', esc_url( $article->url ), esc_html( $name ) );
				}
			}
			$html .= sprintf( "<p>%s %s</p>\n", esc_html__( 'Sources:', 'autonewshost' ), implode( ', ', $sources ) );
		}
		if ( $episodes ) {
			$items = '';
			foreach ( $episodes as $id ) {
				$items .= sprintf( '<li><a href="%s">%s</a></li>', esc_url( (string) get_permalink( $id ) ), esc_html( self::title( get_post( $id ) ) ) );
			}
			$html .= sprintf( "<h2>%s</h2>\n<ul>%s</ul>\n", esc_html__( 'Episodes of the week', 'autonewshost' ), $items );
		}
		return $html;
	}

	/**
	 * Title of a post as plain text.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function title( \WP_Post $post ): string {
		return trim( wp_strip_all_tags( $post->post_title ) );
	}
}

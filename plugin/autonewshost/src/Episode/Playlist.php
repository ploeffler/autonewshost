<?php
/**
 * What visitors can play: episodes and their short videos.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Data\Episodes;
use Autonewshost\Reel\Reels;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Ledger;

defined( 'ABSPATH' ) || exit;

/**
 * One list in order of time. Which posts and reels are in it is cached for a moment; whether
 * each may still be shown is checked every time.
 */
final class Playlist {

	public const MAX = 50;

	/**
	 * Seconds for which the list is cached.
	 */
	public const TTL = 30;

	/**
	 * Changes whenever an episode or a reel does, so that cached lists are not used any more.
	 */
	private const REVISION = 'anh_playlist_rev';

	/**
	 * Seconds after which a reel without a social post is not waiting for one any more.
	 */
	private const SOCIAL_WAIT = 900;

	/**
	 * Social states of a reel that nobody has refused.
	 */
	private const RELEASED = array( Ledger::QUEUED, Ledger::SENDING, Ledger::PUBLISHED, Ledger::FAILED, Ledger::UNKNOWN, Ledger::KEPT );

	/**
	 * Hooks what makes a cached list outdated.
	 */
	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 110, 3 );
		add_action( 'anh_reel_rendered', array( self::class, 'flush' ), 10, 0 );
		add_action( 'anh_episode_unapproved', array( self::class, 'flush' ), 10, 0 );
	}

	/**
	 * Action `transition_post_status`; it also fires when a post is saved without a new status.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Old status.
	 * @param \WP_Post $post   Post.
	 */
	public static function on_transition( $status, $old, $post ): void {
		if ( PostType::NAME === $post->post_type ) {
			self::flush();
		}
	}

	/**
	 * Forgets the cached lists.
	 */
	public static function flush(): void {
		update_option( self::REVISION, uniqid(), true );
	}

	/**
	 * Settings of a list from attributes of a block, a shortcode or a request.
	 *
	 * @param array<string,mixed> $input Keys newsroom, show, limit (episodes), reels, lang.
	 * @return array{newsroom:int,show:int,limit:int,reels:bool,lang:string}
	 */
	public static function settings( array $input ): array {
		$limit = (int) ( $input['limit'] ?? 10 );
		return array(
			'newsroom' => max( 0, (int) ( $input['newsroom'] ?? 0 ) ),
			'show'     => max( 0, (int) ( $input['show'] ?? 0 ) ),
			'limit'    => $limit < 1 ? 10 : min( self::MAX, $limit ),
			'reels'    => filter_var( $input['reels'] ?? true, FILTER_VALIDATE_BOOLEAN ),
			'lang'     => substr( sanitize_key( (string) ( $input['lang'] ?? '' ) ), 0, 12 ),
		);
	}

	/**
	 * The list, newest first.
	 *
	 * @param array{newsroom:int,show:int,limit:int,reels:bool,lang:string} $settings Result of settings().
	 * @return array<int,array<string,mixed>> Results of entry().
	 */
	public static function entries( array $settings ): array {
		$cache = 'anh_playlist_' . md5( wp_json_encode( $settings ) . get_option( self::REVISION, '' ) );
		$found = get_transient( $cache );
		if ( ! is_array( $found ) ) {
			$found = self::candidates( $settings );
			// An empty list costs one query; caching it would let made-up ids fill the table.
			if ( $found ) {
				set_transient( $cache, $found, self::TTL );
			}
		}
		$entries = array_values( array_filter( array_map( static fn( array $pair ): ?array => self::entry( ...$pair ), $found ) ) );
		usort( $entries, static fn( array $a, array $b ): int => array( $b['time'], $b['post_id'] ) <=> array( $a['time'], $a['post_id'] ) );
		return $entries;
	}

	/**
	 * Entry of a key such as "e12" (episode post) or "r12-5" (reel of its story).
	 *
	 * @param string $key Key.
	 * @return array<string,mixed>|null Null if visitors must not see it.
	 */
	public static function find( string $key ): ?array {
		if ( ! preg_match( '/^(?:e(\d{1,18})|r(\d{1,18})-(\d{1,18}))$/', $key, $match ) ) {
			return null;
		}
		return isset( $match[2] ) ? self::entry( (int) $match[2], (int) $match[3] ) : self::entry( (int) $match[1] );
	}

	/**
	 * One entry.
	 *
	 * @param int $post_id  Episode post.
	 * @param int $event_id Story of a reel, 0 for the episode itself.
	 * @return array<string,mixed>|null Keys key, reel, post_id, episode_id, record (for
	 *                                  View::player()), title, time (Unix), seconds, video, text, label.
	 *                                  Null if visitors must not see it.
	 */
	public static function entry( int $post_id, int $event_id = 0 ): ?array {
		$record = self::record( $post_id );
		if ( ! $record ) {
			return null;
		}
		$episode_id = (int) $record['episode_id'];
		$entry      = array(
			'key'        => 'e' . $post_id,
			'reel'       => false,
			'post_id'    => $post_id,
			'episode_id' => $episode_id,
			'title'      => wp_strip_all_tags( get_the_title( $post_id ) ),
			'time'       => self::time( $post_id, $episode_id ),
		);
		if ( $event_id ) {
			$record = self::reel_record( $record, $event_id );
			if ( ! $record ) {
				return null;
			}
			$entry = array(
				'key'   => "r$post_id-$event_id",
				'reel'  => true,
				'title' => (string) $record['stories'][0]['title'],
				'time'  => (int) ( Reels::state( $episode_id, $event_id )['done_at'] ?? 0 ) ?: $entry['time'],
			) + $entry;
		}
		$text = Record::is_text( $record );
		$meta = $text ? array() : wp_get_attachment_metadata( (int) $record['media']['attachment_id'] );
		return $entry + array(
			'record'  => $record,
			'seconds' => (int) ( $meta['length'] ?? 0 ),
			'video'   => ! $text && str_starts_with( (string) $record['media']['mime'], 'video/' ),
			'text'    => $text,
			'label'   => Record::disclosure( $record ),
		);
	}

	/**
	 * The record of an episode post visitors may see.
	 *
	 * @param int $post_id Post.
	 * @return array<string,mixed> Empty if they must not.
	 */
	public static function record( int $post_id ): array {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || PostType::NAME !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return array();
		}
		$record = Record::get( $post_id );
		return Record::is_current( $record ) ? $record : array();
	}

	/**
	 * When an episode is on: its planned time, else the time of its post.
	 *
	 * @param int $post_id    Episode post.
	 * @param int $episode_id Episode.
	 */
	public static function time( int $post_id, int $episode_id ): int {
		return (int) ( Episodes::get( $episode_id )['planned_at'] ?? get_post_timestamp( $post_id ) );
	}

	/**
	 * Posts and reels of a list.
	 *
	 * @param array{newsroom:int,show:int,limit:int,reels:bool,lang:string} $settings Settings.
	 * @return array<int,array{0:int,1:int}> Episode post and story, 0 for the episode itself.
	 */
	private static function candidates( array $settings ): array {
		$query = array(
			'post_type'        => PostType::NAME,
			'post_status'      => 'publish',
			'has_password'     => false,
			'numberposts'      => $settings['limit'],
			// So that Polylang and WPML show the episodes of the current language.
			'suppress_filters' => false,
			'meta_query'       => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( '' !== $settings['lang'] && function_exists( 'pll_current_language' ) ) {
			$query['lang'] = $settings['lang'];
		}
		foreach ( array(
			PostType::NEWSROOM => $settings['newsroom'],
			'_anh_show_id'     => $settings['show'],
		) as $key => $value ) {
			if ( $value ) {
				$query['meta_query'][] = array(
					'key'   => $key,
					'value' => (string) $value,
				);
			}
		}
		$found = array();
		$count = 0;
		// Posts that lost their approval stay published until the next run; look past them.
		for ( $page = 0; $page < 3 && $count < $settings['limit']; $page++ ) {
			$posts = get_posts( $query + array( 'offset' => $page * $settings['limit'] ) );
			foreach ( $posts as $post ) {
				$record = self::record( $post->ID );
				if ( ! $record || $count >= $settings['limit'] ) {
					continue;
				}
				++$count;
				$found[] = array( $post->ID, 0 );
				if ( ! $settings['reels'] ) {
					continue;
				}
				foreach ( array_unique( array_column( $record['stories'], 'event_id' ) ) as $event_id ) {
					if ( Reels::media( (int) $record['episode_id'], (int) $event_id ) ) {
						$found[] = array( $post->ID, (int) $event_id );
					}
				}
			}
			if ( count( $posts ) < $settings['limit'] ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * A record that View::player() can show, for one reel.
	 *
	 * @param array<string,mixed> $record   Current record of the episode.
	 * @param int                 $event_id Story.
	 * @return array<string,mixed> Empty if there is no released reel.
	 */
	private static function reel_record( array $record, int $event_id ): array {
		$episode_id = (int) $record['episode_id'];
		$story      = current( array_filter( $record['stories'], static fn( array $s ): bool => (int) $s['event_id'] === $event_id ) );
		$media      = $story ? Reels::media( $episode_id, $event_id ) : null;
		if ( ! $media || '' === (string) wp_get_attachment_url( (int) $media['attachment_id'] ) || ! self::released( $episode_id, $event_id ) ) {
			return array();
		}
		return array(
			'kind'       => 'reel',
			'media'      => $media + array( 'mime' => (string) get_post_mime_type( (int) $media['attachment_id'] ) ),
			'stories'    => array( array( 'start' => null ) + $story ),
			'transcript' => '',
			'speakers'   => array(),
		) + $record;
	}

	/**
	 * Whether nobody still has to release the reel for the social channels, or has refused it.
	 * Without such a channel the approval of the episode counts.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 */
	private static function released( int $episode_id, int $event_id ): bool {
		$state = Reels::state( $episode_id, $event_id );
		$posts = array_filter(
			Ledger::of_episode( $episode_id ),
			static fn( array $post ): bool => array( 'r' . $event_id, $state['key'] ) === array( $post['part'] ?? '', $post['key'] ?? '' )
		);
		if ( $posts ) {
			return (bool) array_intersect( array_column( $posts, 'state' ), self::RELEASED );
		}
		// The social posts are made in the background right after the video.
		$show = Template::get( (int) ( Episodes::get( $episode_id )['show_id'] ?? 0 ) );
		return ! in_array( 'social', (array) ( $show['channels'] ?? array() ), true ) || time() - (int) ( $state['done_at'] ?? 0 ) > self::SOCIAL_WAIT;
	}
}

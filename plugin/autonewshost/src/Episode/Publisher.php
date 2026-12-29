<?php
/**
 * Turns rendered episodes into posts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;
use Autonewshost\Staff\Speaker;

defined( 'ABSPATH' ) || exit;

/**
 * One post per episode, written once per approval. A post a person has deleted or put in
 * the trash is not brought back.
 */
final class Publisher {

	private const CATCH_UP_WINDOW = 7 * DAY_IN_SECONDS;

	/**
	 * Newest published posts that are compared with their approval.
	 */
	private const CHECKED = 100;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access of the approval engine.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway ) {}

	/**
	 * With the event source of this site; null without a usable one.
	 */
	public static function create(): ?self {
		$source  = Provider::get();
		$gateway = Ai::get();
		return $source && $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Writes the post of a rendered episode. It is published if the show has the channel
	 * "website", otherwise it stays a draft.
	 *
	 * @param int $episode_id Episode.
	 * @return int Post id, 0 if nothing was written.
	 */
	public function publish( int $episode_id ): int {
		$media   = Queue::media( $episode_id );
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $media || ! $row || ! $show || ! $episode->script ) {
			return 0;
		}
		$post_id = $row['post_id'];
		$key     = State::key( $row['script_hash'], $row['approved_at'] );
		if ( $post_id ) {
			$status = get_post_status( $post_id );
			if ( ! $status || 'trash' === $status || get_post_meta( $post_id, PostType::KEY, true ) === $key ) {
				return 0;
			}
		}
		if ( ! ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id ) ) {
			return 0;
		}
		$stories = $this->stories( $episode, $show, $media['subtitles_id'] );
		if ( null === $stories ) {
			return 0;
		}
		$record = array(
			'episode_id'    => $episode_id,
			'script_hash'   => $row['script_hash'],
			'auto_approved' => $row['auto_approved'] || $episode->script->auto_approved,
			'language'      => $episode->script->language,
			'media'         => $media,
			'stories'       => $stories,
			'transcript'    => $episode->script->text(),
			'speakers'      => self::speakers( $episode, $media['subtitles_id'] ),
		);
		$label  = Record::disclosure( $record );

		if ( ! $post_id ) {
			$time    = $row['planned_at'] ?? $row['approved_at'];
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => PostType::NAME,
						'post_status'  => 'draft',
						/* translators: 1: show, 2: date and time. */
						'post_title'   => sprintf( __( '%1$s of %2$s', 'autonewshost' ), $show['title'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ),
						'post_excerpt' => $label['short'],
					)
				),
				true
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				return 0;
			}
			Episodes::update( $episode_id, array( 'post_id' => $post_id ) );
		} else {
			// Never show the old state next to new media.
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
		}
		update_post_meta( $post_id, PostType::RECORD, wp_slash( $record ) );
		update_post_meta( $post_id, PostType::NEWSROOM, (int) $show['newsroom_id'] );
		update_post_meta( $post_id, '_anh_show_id', $episode->show_id );
		foreach ( $label['metadata'] as $name => $value ) {
			update_post_meta( $post_id, $name, $value );
		}

		if ( in_array( 'website', (array) $show['channels'], true ) ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'publish',
				)
			);
			if ( 'publish' !== get_post_status( $post_id ) ) {
				return 0;
			}
			Log::add( 'episode', $episode_id, 'published', Log::VIRTUAL, 0, array( 'post_id' => $post_id ) );
			/**
			 * Fires when an episode is public on the site.
			 *
			 * @param int $episode_id Episode.
			 * @param int $post_id    Its post.
			 */
			do_action( 'anh_episode_published', $episode_id, $post_id );
		}
		update_post_meta( $post_id, PostType::KEY, $key );
		return $post_id;
	}

	/**
	 * Writes posts whose render action did not arrive and takes published posts back whose
	 * approval is gone or whose story the editors have judged false since.
	 */
	public function sync(): void {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE approved_at >= %d ORDER BY id DESC LIMIT 50", time() - self::CATCH_UP_WINDOW )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			$this->publish( (int) $id );
		}

		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => self::CHECKED,
				'fields'      => 'ids',
			)
		);
		foreach ( $posts as $post_id ) {
			$record = Record::get( $post_id );
			if ( Record::is_current( $record ) && ! $this->judged_false( $record ) ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			Log::add( 'episode', (int) ( $record['episode_id'] ?? 0 ), 'unpublished', Log::VIRTUAL, 0, array( 'post_id' => $post_id ) );
		}
	}

	/**
	 * Whether the editors have judged a claim of a story false.
	 *
	 * @param array<string,mixed> $record Result of Record::get().
	 */
	private function judged_false( array $record ): bool {
		foreach ( (array) ( $record['stories'] ?? array() ) as $story ) {
			foreach ( $this->source->claims( (int) $story['event_id'] ) as $claim ) {
				if ( 'falsch' === $claim->editorial_verdict ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Who speaks each block of the script and when the block begins.
	 *
	 * @param Episode $episode      Episode with script.
	 * @param int     $subtitles_id Subtitle attachment, 0 if none.
	 * @return array<int,array{name:string,start:float|null}> One entry for each block; empty
	 *                                                         unless there are several speakers.
	 */
	private static function speakers( Episode $episode, int $subtitles_id ): array {
		$names = Speaker::names( $episode );
		if ( count( $names ) < 2 ) {
			return array();
		}
		$segments = $episode->script->segments;
		$starts   = Chapters::starts( Chapters::cues( View::subtitles( $subtitles_id ) ), array_column( $segments, 'text' ) );
		return array_map(
			static fn( Segment $s, ?float $start ): array => array(
				'name'  => $names[ $s->speaker ] ?? '',
				'start' => $start,
			),
			$segments,
			$starts
		);
	}

	/**
	 * The stories with their sources, without blocked ones, and their chapter marks.
	 *
	 * @param Episode             $episode      Episode with script.
	 * @param array<string,mixed> $show         Show.
	 * @param int                 $subtitles_id Subtitle attachment, 0 if none.
	 * @return array<int,array<string,mixed>>|null Null if an event cannot be read: the list
	 *                                             of sources has to be complete.
	 */
	private function stories( Episode $episode, array $show, int $subtitles_id ): ?array {
		$segments = array();
		foreach ( $episode->script->segments as $segment ) {
			// A story with several blocks begins with the first one.
			if ( 'story' === $segment->type ) {
				$segments[ $segment->event_id ] ??= $segment;
			}
		}
		$segments = array_values( $segments );
		$starts   = Chapters::starts(
			Chapters::cues( View::subtitles( $subtitles_id ) ),
			array_map( static fn( Segment $s ): string => $s->text, $segments )
		);
		$stories  = array();
		foreach ( $segments as $i => $segment ) {
			$event = $this->source->event( $segment->event_id );
			if ( ! $event ) {
				return null;
			}
			$reports = $this->source->sources( $event->id );
			$blocked = array_map( static fn( $s ): int => $s->id, Blocklist::blocked( (array) ( $show['blocked_sources'] ?? array() ), $reports ) );
			$sources = array();
			foreach ( $reports as $report ) {
				if ( ! in_array( $report->id, $blocked, true ) ) {
					$sources[] = array(
						'publisher' => $report->publisher,
						'title'     => $report->title,
						'url'       => $report->url,
					);
				}
			}
			$stories[] = array(
				'event_id' => $event->id,
				'title'    => $event->heading(),
				'rating'   => $event->rating,
				'post_id'  => (int) $this->source->post_for( $event->id ),
				'url'      => $event->url,
				'start'    => $starts[ $i ] ?? null,
				'sources'  => $sources,
			);
		}
		return $stories;
	}
}

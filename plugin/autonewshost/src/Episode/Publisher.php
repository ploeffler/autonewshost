<?php
/**
 * Turns rendered episodes, and breaking news without media, into posts.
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
use Autonewshost\Maintenance\Withdrawal;
use Autonewshost\Render\Core\Fallback;
use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Script\Commentary;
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
	 * Name of the lock for one breaking news episode, and seconds after which it is stale.
	 */
	private const LOCK  = 'anh_publish_';
	private const STALE = 5 * MINUTE_IN_SECONDS;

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
	 * Breaking news comes out as text if its media take too long (Render\Core\Fallback). Then the
	 * media go into the same post later, and nothing that waits for a publication hears of it.
	 *
	 * @param int $episode_id Episode.
	 * @return int Post id, 0 if nothing was written.
	 */
	public function publish( int $episode_id ): int {
		if ( ! Fallback::applies( $episode_id ) ) {
			return $this->write( $episode_id );
		}
		// Deadline and finished media can come at the same moment.
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK . $episode_id, self::STALE ) ) {
			return 0;
		}
		try {
			$post_id = (int) ( Episodes::get( $episode_id )['post_id'] ?? 0 );
			if ( $post_id ) {
				clean_post_cache( $post_id );
			}
			return $this->write( $episode_id );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK . $episode_id );
		}
	}

	/**
	 * Does what publish() says.
	 *
	 * @param int $episode_id Episode.
	 * @return int Post id, 0 if nothing was written.
	 */
	private function write( int $episode_id ): int {
		$media   = Queue::media( $episode_id );
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $row || ! $show || ! $episode->script || ( ! $media && ! Fallback::due( $episode_id ) ) ) {
			return 0;
		}
		$post_id = $row['post_id'];
		$add     = false;
		$key     = State::key( $row['script_hash'], $row['approved_at'] );
		if ( $post_id ) {
			$status  = get_post_status( $post_id );
			$written = get_post_meta( $post_id, PostType::KEY, true ) === $key;
			if ( ! $status || 'trash' === $status || ( $written && ( ! $media || empty( Record::get( $post_id )['text'] ) ) ) ) {
				return 0;
			}
			$add = $written;
		}
		if ( ! ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id ) ) {
			return 0;
		}
		$subtitles = (int) ( $media['subtitles_id'] ?? 0 );
		$shown     = (array) ( $media['videos'] ?? array() );
		$cues      = Chapters::spoken( Chapters::cues( View::subtitles( $subtitles ) ), $shown );
		$stories   = $this->stories( $episode, $show, $cues );
		if ( null === $stories ) {
			return 0;
		}
		$record = array(
			'episode_id'    => $episode_id,
			'script_hash'   => $row['script_hash'],
			'auto_approved' => $row['auto_approved'] || $episode->script->auto_approved,
			'language'      => $episode->script->language,
			'media'         => $media ?? array(),
			'stories'       => $stories,
			'partners'      => self::partners( $episode ),
			'transcript'    => $episode->script->text(),
			'speakers'      => self::speakers( $episode, $cues ),
		) + ( $media ? array() : array( 'text' => true ) ) + ( $shown ? array( 'videos' => self::videos( $episode, (int) $show['newsroom_id'], $shown ) ) : array() );
		if ( $add ) {
			$this->add_media( $post_id, $record, in_array( 'website', (array) $show['channels'], true ) );
			return $post_id;
		}
		$label = Record::disclosure( $record );

		if ( ! $post_id ) {
			$time    = $row['planned_at'] ?? $row['approved_at'];
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => PostType::NAME,
						'post_status'  => 'draft',
						/* translators: 1: show, 2: date and time. */
						'post_title'   => sprintf( __( '%1$s of %2$s', 'autonewshost' ), Commentary::title( $show['title'], $episode->script ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ),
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
			Log::add( 'episode', $episode_id, 'published', Log::VIRTUAL, 0, array( 'post_id' => $post_id ) + ( $media ? array() : array( 'as' => 'text' ) ) );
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
	 * Puts the finished media into the post of an episode that came out as text.
	 *
	 * @param int                 $post_id Post.
	 * @param array<string,mixed> $record  New record.
	 * @param bool                $website Whether the show has a page for each episode.
	 */
	private function add_media( int $post_id, array $record, bool $website ): void {
		$episode_id = (int) $record['episode_id'];
		update_post_meta( $post_id, PostType::RECORD, wp_slash( $record ) );
		clean_post_cache( $post_id );
		Playlist::flush();
		if ( $website && 'publish' !== get_post_status( $post_id ) ) {
			// Somebody has taken the text back in the meantime, which counts for the files as well.
			Withdrawal::withdraw( $post_id );
		}
		Log::add( 'episode', $episode_id, 'media_added', Log::VIRTUAL, 0, array( 'post_id' => $post_id ) );
		/** This action is documented in src/Render/Core/Delivery.php */
		do_action( 'anh_episode_media_replaced', $episode_id, $record['media'] );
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
	 * What the episode tells from partner newsrooms, for the list of sources: a block of a source
	 * outside the newsdesk that names a partner in its data. Without such a block the list is empty.
	 *
	 * @param Episode $episode Episode with script.
	 * @return array<int,array{name:string,title:string,url:string,site:string}>
	 */
	private static function partners( Episode $episode ): array {
		$partners = array();
		foreach ( $episode->script->segments as $segment ) {
			$name = (string) ( $segment->data['partner'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$partners[] = array(
				'name'  => $name,
				'title' => (string) ( $segment->data['title'] ?? '' ),
				'url'   => (string) ( $segment->data['url'] ?? '' ),
				'site'  => (string) ( $segment->data['site'] ?? '' ),
			);
		}
		return $partners;
	}

	/**
	 * Who speaks each block of the script and when the block begins.
	 *
	 * @param Episode                                   $episode Episode with script.
	 * @param array<int,array{start:float,text:string}> $cues    Subtitles of what is spoken.
	 * @return array<int,array{name:string,start:float|null}> One entry for each spoken block; empty
	 *                                                         unless there are several speakers.
	 */
	private static function speakers( Episode $episode, array $cues ): array {
		$names = Speaker::names( $episode );
		if ( count( $names ) < 2 ) {
			return array();
		}
		$segments = array_values( $episode->script->spoken() );
		$starts   = Chapters::starts( $cues, array_column( $segments, 'text' ) );
		$list     = array_map(
			static fn( Segment $s, ?float $start ): ?array => Segment::STATION === $s->role ? null : array(
				'name'  => $names[ $s->speaker ] ?? '',
				'start' => $start,
			),
			$segments,
			$starts
		);
		return array_values( array_filter( $list ) );
	}

	/**
	 * The own videos that are in the media: title and source, where they begin, and what is said
	 * in them if they came with subtitles.
	 *
	 * @param Episode                        $episode  Episode with script.
	 * @param int                            $newsroom Newsroom of the show.
	 * @param array<int,array<string,mixed>> $shown    What the media say, see Render\Core\OwnVideos.
	 * @return array<int,array{title:string,label:string,start:float,after:int,text:string}> `after`: number of spoken blocks before it.
	 */
	private static function videos( Episode $episode, int $newsroom, array $shown ): array {
		$videos = array();
		$spoken = array_keys( $episode->script->spoken() );
		foreach ( $shown as $entry ) {
			$segment = $episode->script->segments[ $entry['segment'] ] ?? null;
			if ( ! isset( $entry['start'] ) || ! $segment || ! $segment->is_video() ) {
				continue;
			}
			$data     = OwnVideos::data( $segment, $newsroom, $episode->script->language );
			$videos[] = array(
				'title' => $data['title'],
				'label' => $data['label'],
				'start' => $entry['start'],
				'after' => count( array_filter( $spoken, static fn( int $at ): bool => $at < $entry['segment'] ) ),
				'text'  => implode( ' ', array_column( $data['cues'], 'text' ) ),
			);
		}
		return $videos;
	}

	/**
	 * The stories with their sources, without blocked ones, and their chapter marks.
	 *
	 * @param Episode                                   $episode Episode with script.
	 * @param array<string,mixed>                       $show    Show.
	 * @param array<int,array{start:float,text:string}> $cues    Subtitles of what is spoken.
	 * @return array<int,array<string,mixed>>|null Null if an event cannot be read: the list
	 *                                             of sources has to be complete.
	 */
	private function stories( Episode $episode, array $show, array $cues ): ?array {
		$segments = array();
		foreach ( $episode->script->segments as $segment ) {
			// A story with several blocks begins with the first one.
			if ( 'story' === $segment->type ) {
				$segments[ $segment->event_id ] ??= $segment;
			}
		}
		$segments = array_values( $segments );
		$starts   = Chapters::starts(
			$cues,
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

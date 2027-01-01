<?php
/**
 * Works off the episode jobs of the schedule.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Script;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Length;
use Autonewshost\Selection\Selection;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Focus;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos as ShowVideos;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Speaker;
use Autonewshost\Studio\Station;

defined( 'ABSPATH' ) || exit;

/**
 * Selection, script and approval of one episode per job.
 */
final class Producer {

	public const HOOK = 'anh_produce';

	private const LOCK = 'anh_produce';

	/**
	 * A job that has been running this long has lost its worker.
	 */
	private const STALE = 6 * 3600;

	private const WAIT = 900;

	/**
	 * A job held back by a limit for longer than this is dropped: its news is old by then.
	 */
	private const EXPIRED = 2 * 86400;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway ) {}

	/**
	 * With the event source and AI access of this site; null without a usable event source.
	 */
	public static function create(): ?self {
		$source = Provider::get();
		if ( ! $source ) {
			return null;
		}
		$gateway = Ai::get();
		return $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Takes due jobs. Only one run at a time, so two episodes never pick the same events.
	 *
	 * @param int $max Most jobs in one run.
	 * @return int Jobs looked at.
	 */
	public function run( int $max = 3 ): int {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::STALE ) ) {
			return 0;
		}
		$done = 0;
		try {
			Jobs::release_stale( self::STALE );
			while ( $done < $max ) {
				$job = Jobs::claim( array( Schedule::JOB ) );
				if ( ! $job ) {
					break;
				}
				++$done;
				try {
					$this->process( $job );
				} catch ( \Throwable $error ) {
					Jobs::fail( $job['id'], $job['claim_token'], get_class( $error ) . ': ' . $error->getMessage(), self::WAIT );
				}
			}
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
		return $done;
	}

	/**
	 * One claimed job.
	 *
	 * @param array<string,mixed> $job Result of Jobs::claim().
	 */
	private function process( array $job ): void {
		$id      = (int) $job['id'];
		$token   = (string) $job['claim_token'];
		$payload = $job['payload'];
		$show    = Template::get( (int) ( $payload['show_id'] ?? 0 ) );

		// The show may have been deactivated after the job was created.
		if ( ! $show || ! Rules::is_active( $show ) ) {
			$episode = Episode::load( (int) $job['episode_id'] );
			if ( $episode && Store::transition( $episode->id, $episode->script_hash, array( Status::PLANNED ), Status::DISCARDED ) ) {
				Log::add( 'episode', $episode->id, Status::DISCARDED, Log::VIRTUAL, 0, array( 'rules' => array( 'active' ) ) );
			}
			Jobs::cancel( $id );
			return;
		}
		foreach ( Rules::limits( (int) $show['id'] ) as $limit ) {
			if ( ! $limit->ok ) {
				if ( self::expired( $job ) ) {
					$job['episode_id'] ? $this->skip( (int) $job['episode_id'], $id, $token, 'limit: ' . $limit->rule ) : Jobs::cancel( $id );
					return;
				}
				$tomorrow = ( new \DateTimeImmutable( 'tomorrow', wp_timezone() ) )->getTimestamp();
				Jobs::defer( $id, $token, $tomorrow, 'limit: ' . $limit->rule );
				return;
			}
		}

		$breaking   = 'breaking' === ( $payload['trigger'] ?? '' )
			|| 'breaking' === ( Formats::load()[ $show['format'] ]['kind'] ?? '' );
		$episode_id = $this->episode_of( $job, (int) $show['id'] );
		$row        = $episode_id ? Episodes::get( $episode_id ) : null;
		if ( ! $row ) {
			Jobs::fail( $id, $token, 'no episode', self::WAIT );
			return;
		}
		if ( Status::PLANNED !== $row['status'] ) {
			Jobs::complete( $id, $token );
			return;
		}
		$ready = Breaking::applies( $show );
		if ( $ready && ! in_array( 'triggered', array_column( Log::of( 'episode', $episode_id ), 'action' ), true ) ) {
			Log::add( 'episode', $episode_id, 'triggered', Log::VIRTUAL, 0, array( 'at' => (int) $job['created_at'] ) );
		}

		$format = Formats::load()[ $show['format'] ] ?? array();
		$cast   = Presenters::cast( (int) $show['id'], $show, $row['planned_at'] ?? time() );
		$needs  = Presenters::missing( $show, $cast );
		if ( '' !== $needs ) {
			// Somebody may still be added or activated.
			self::expired( $job )
				? $this->skip( $episode_id, $id, $token, 'missing: ' . $needs )
				: Jobs::defer( $id, $token, time() + self::WAIT, 'missing: ' . $needs );
			return;
		}
		$themed = Formats::has_focus( $format, (string) $show['focus'] );
		$focus  = $themed ? Focus::name( (string) $show['focus'] ) : '';
		if ( '' === $focus && $themed ) {
			$this->skip( $episode_id, $id, $token, 'no_focus' );
			return;
		}

		$wait = Videos::waiting( Videos::before( $show ) );
		if ( $wait ) {
			// Somebody may still approve or replace the video.
			self::expired( $job )
				? $this->skip( $episode_id, $id, $token, Videos::WAITS )
				: Jobs::defer( $id, $token, time() + self::WAIT, mb_substr( Videos::reason( $wait ), 0, 300 ) );
			return;
		}

		// A repeated attempt may choose the same events again.
		Episodes::set_items( $episode_id, array() );
		$until     = null === $row['planned_at'] ? (int) $job['created_at'] : $row['planned_at'];
		$selection = new Selection();
		if ( Formats::uses_stories( $format ) ) {
			$wanted    = (int) ( $payload['event_id'] ?? 0 );
			$source    = $wanted ? new OneEvent( $this->source, $wanted ) : $this->source;
			$selection = ( new Selector( $source ) )->select( $show, new \DateTimeImmutable( '@' . max( $until, 1 ) ), ShowVideos::seconds( ShowVideos::get( (int) $show['id'] ) ) );
		}
		/**
		 * Fires when the stories of an episode have been chosen, also if there are none.
		 *
		 * @param int                              $episode_id Episode.
		 * @param \Autonewshost\Selection\Selection $selection  Stories, and why others were left out.
		 * @param array<string,mixed>              $show       Show.
		 */
		do_action( 'anh_selection_made', $episode_id, $selection, $show );
		// A show type without news brings its material to the script on its own.
		if ( ! $selection->items && Formats::uses_stories( $format ) ) {
			$this->skip( $episode_id, $id, $token, self::without_story( $format ) );
			return;
		}

		// The disclosure follows the level that really counts.
		$level  = Policy::level( $show, $breaking );
		$cast   = array_column( $cast, 'id' );
		$extra  = array(
			'approval'     => $level,
			'episode_id'   => $episode_id,
			'station_name' => Station::name( $show ),
			'speakers'     => $cast,
			'focus_name'   => $focus,
			'at'           => (int) ( $row['planned_at'] ?? time() ),
		);
		$script = ( new Writer( $this->source, $this->gateway ) )->write( $selection, $extra + $show );
		if ( Script::WAITING === $script->status ) {
			if ( self::expired( $job ) ) {
				$this->skip( $episode_id, $id, $token, 'no_ai' );
				return;
			}
			$last = $script->notes[ count( $script->notes ) - 1 ] ?? array(); // The one that stopped the writing.
			$why  = (string) ( $last['note'] ?? '' );
			Jobs::defer( $id, $token, time() + self::WAIT, mb_substr( 'ai not available' . ( '' === $why ? '' : ': ' . sanitize_text_field( $why ) ), 0, 300 ) );
			return;
		}
		if ( Script::READY !== $script->status ) {
			$this->skip( $episode_id, $id, $token, in_array( 'type_language', array_column( $script->notes, 'note' ), true ) ? 'type_language' : 'no_text' );
			return;
		}

		$script   = Videos::add( $script, $show );
		$material = array();
		foreach ( $script->segments as $segment ) {
			$event = 'story' === $segment->type ? $this->source->event( $segment->event_id ) : null;
			if ( $event ) {
				$material[ $event->id ] = Rules::fingerprint( $event, $this->source->claims( $event->id ) );
			}
		}
		Episodes::set_items(
			$episode_id,
			array_values( array_filter( $selection->episode_items(), static fn( array $item ): bool => isset( $material[ $item['event_id'] ] ) ) )
		);
		Store::write(
			$episode_id,
			array(
				'script'   => $script->to_array(),
				'breaking' => $breaking,
				// The rounds of a discussion are much longer than its story.
				'seconds'  => $script->is_discussion() || ! Formats::uses_stories( $format ) ? Length::of_text( $script->text() ) : $selection->seconds,
				'material' => $material,
			)
		);
		Episodes::set_script( $episode_id, $script->hash() );
		if ( $script->speakers() ) {
			// A single presenter is chosen, and remembered, when the episode is produced.
			update_post_meta( (int) $show['id'], Presenters::META_LAST, $cast[0] );
		} elseif ( $ready && $cast ) {
			// Breaking news: whoever was ready when the text was written stays.
			Speaker::keep( Episode::load( $episode_id ), $cast[0] );
		}
		Log::add( 'episode', $episode_id, 'written', Log::VIRTUAL, 0, array( 'stories' => count( $material ) ) );

		$engine   = new Engine( $this->source, $this->gateway );
		$decision = $engine->decide( Episode::load( $episode_id ), (int) $job['attempts'] < (int) $job['max_attempts'] );
		if ( Decision::RETRY === $decision->status ) {
			Jobs::fail( $id, $token, 'rules: ' . implode( ', ', $decision->reasons ), self::WAIT );
		} elseif ( Decision::WAITING === $decision->status ) {
			Jobs::defer( $id, $token, time() + self::WAIT, 'review not available' );
		} else {
			Jobs::complete( $id, $token );
		}
	}

	/**
	 * Whether a job has been held back for too long.
	 *
	 * @param array<string,mixed> $job Job.
	 */
	private static function expired( array $job ): bool {
		return time() - (int) $job['created_at'] > self::EXPIRED;
	}

	/**
	 * Why there was no story, as the log names it.
	 *
	 * @param array<string,mixed> $format Format.
	 */
	private static function without_story( array $format ): string {
		if ( ! empty( $format['positions'] ) ) {
			return 'no_story_positions';
		}
		if ( 'analysis' === ( $format['id'] ?? '' ) ) {
			return 'no_story_corroborated';
		}
		if ( ! empty( $format['focus'] ) ) {
			return 'no_story_focus';
		}
		return ( $format['min_media'] ?? 1 ) > 1 ? 'no_story_media' : 'no_story';
	}

	/**
	 * The episode of a job. Breaking news jobs come without one.
	 *
	 * @param array<string,mixed> $job     Job.
	 * @param int                 $show_id Show.
	 */
	private function episode_of( array $job, int $show_id ): int {
		if ( $job['episode_id'] ) {
			return (int) $job['episode_id'];
		}
		$key        = Store::PREFIX . 'job_' . $job['id'];
		$episode_id = (int) get_option( $key, 0 );
		if ( ! $episode_id ) {
			$episode_id = Episodes::create( $show_id );
			if ( $episode_id ) {
				update_option( $key, $episode_id, false );
			}
		}
		return $episode_id;
	}

	/**
	 * Nothing to report: the episode ends here.
	 *
	 * @param int    $episode_id Episode.
	 * @param int    $job_id     Job.
	 * @param string $token      Claim token.
	 * @param string $reason     Why.
	 */
	private function skip( int $episode_id, int $job_id, string $token, string $reason ): void {
		$row = Episodes::get( $episode_id );
		if ( $row && Store::transition( $episode_id, (string) $row['script_hash'], array( Status::PLANNED ), Status::SKIPPED ) ) {
			Log::add( 'episode', $episode_id, Status::SKIPPED, Log::VIRTUAL, 0, array( 'reason' => $reason ) );
		}
		Jobs::complete( $job_id, $token );
	}
}

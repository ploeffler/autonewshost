<?php
/**
 * Works off the jobs of the clips.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Gate as DisclosureGate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip as Piece;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Refused;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Bundle;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner as EpisodeRunner;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Show\Scenes;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;
use Autonewshost\Startbild\Production as StartPictures;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the texts are masked and cleaned before they are stored.

/**
 * Like the runner of the reels: a job that is still being worked on goes back to the queue.
 * What has been paid is never ordered again; a failed clip waits for a person.
 */
final class Runner {

	public const HOOK = 'anh_clip';
	public const JOB  = 'clip';

	private const STALE       = 6 * HOUR_IN_SECONDS;
	private const MAX_WAITING = 7 * DAY_IN_SECONDS;
	private const POLL        = 60;
	private const WAIT        = 900;
	private const RETRY       = 300;
	private const MISSES      = 5;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Stories.
	 * @param Way         $way     Who makes the video.
	 * @param Host        $host    Programs.
	 * @param Process     $process Starts programs.
	 */
	public function __construct(
		private readonly EventSource $source,
		private readonly Way $way = new Way(),
		private readonly Host $host = new Host(),
		private readonly Process $process = new Process()
	) {}

	/**
	 * With the stories of this site; null without a usable source.
	 */
	public static function create(): ?self {
		$source = Provider::get();
		return $source ? new self( $source ) : null;
	}

	/**
	 * Takes due jobs, one run at a time.
	 *
	 * @param int $max Most jobs in one run.
	 * @return int Jobs looked at.
	 */
	public function run( int $max = 5 ): int {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::HOOK, self::STALE ) ) {
			return 0;
		}
		$done = 0;
		try {
			Jobs::release_stale( self::STALE );
			while ( $done < $max ) {
				$job = Jobs::claim( array( self::JOB ) );
				if ( ! $job ) {
					break;
				}
				++$done;
				$this->handle( $job );
			}
		} finally {
			\WP_Upgrader::release_lock( self::HOOK );
		}
		return $done;
	}

	/**
	 * One claimed job, with what can go wrong.
	 *
	 * @param array<string,mixed> $job Result of Jobs::claim().
	 */
	private function handle( array $job ): void {
		$newsroom = (int) ( $job['payload']['newsroom'] ?? 0 );
		$event    = (int) ( $job['payload']['event_id'] ?? 0 );
		$record   = Record::get( $newsroom, $event );
		if ( ! Record::busy( $record ) || (int) $record['job_id'] !== $job['id'] ) {
			Jobs::cancel( $job['id'] );
			return;
		}
		try {
			$this->process( $job, $newsroom, $event, $record );
		} catch ( RenderLimit $limit ) {
			$this->wait( $job, $newsroom, $event, $limit->getMessage() );
		} catch ( RenderException | MissingDisclosure $error ) {
			$this->failed( $job, $newsroom, $event, $error->getMessage(), true );
		} catch ( \Throwable $error ) {
			$this->failed( $job, $newsroom, $event, $error->getMessage() ? $error->getMessage() : get_class( $error ), false );
		}
	}

	/**
	 * One step.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $record   Record.
	 * @throws RenderException|RenderLimit If the attempt has failed or has to wait.
	 */
	private function process( array $job, int $newsroom, int $event, array $record ): void {
		$started = $record['paid'] || $record['sent'] || ! in_array( $record['piece']['step'] ?? Piece::NEW, array( Piece::NEW ), true );
		if ( ! $started ) {
			$story = Gate::story( $this->source, $newsroom, $event );
			if ( ! $story || '' !== Gate::locked( $story, $newsroom ) || ( new Text( $this->source ) )->basis( $story ) !== $record['basis'] ) {
				throw new RenderException( 'The story is locked or has changed since the text was written.' );
			}
		}
		if ( Way::AVATAR === $record['quote']['way'] ) {
			$this->avatar( $job, $newsroom, $event, $record );
		} else {
			$this->openhands( $job, $newsroom, $event, $record );
		}
	}

	/**
	 * Sound first, then the video, both paid once.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $record   Record.
	 * @throws RenderException|RenderLimit As process().
	 */
	private function avatar( array $job, int $newsroom, int $event, array $record ): void {
		if ( '' !== Config::missing() ) {
			throw new RenderLimit( Config::missing() );
		}
		$dir   = Files::path( $record['folder'] );
		$most  = (int) $record['quote']['most'];
		$piece = $record['piece'] ? $record['piece'] : $this->way->piece( $record, $record['quote']['voice'], $record['quote']['picture'] );
		$clips = $this->way->clip(
			static function ( int $cost ) use ( $newsroom, $event, $most ): void {
				if ( (int) Record::get( $newsroom, $event )['paid'] + $cost > $most ) {
					throw new RenderException( 'The clip would cost more than the offer that was confirmed.' );
				}
				$refusal = Budget::refusal( $newsroom, $cost, $event );
				if ( '' !== $refusal ) {
					throw new RenderLimit( $refusal );
				}
			},
			static function ( string $kind, int $cost ) use ( $newsroom, $event, $job ): void {
				Budget::count( $newsroom, $kind, $cost, $job['id'] );
				Record::update( $newsroom, $event, array( 'paid' => (int) Record::get( $newsroom, $event )['paid'] + $cost ) );
			},
			static function ( array $piece ) use ( $newsroom, $event ): void {
				Record::update( $newsroom, $event, array( 'piece' => $piece ) );
			},
			$piece
		);
		Record::update( $newsroom, $event, array( 'status' => Record::RUNNING ) );

		// An interrupted order of the video is for poll(), which counts it and gives up.
		if ( ! in_array( $piece['step'], array( Piece::FILMING, Piece::SENDING ), true ) ) {
			$piece = $clips->sound( $piece );
			if ( Piece::SPOKEN !== $piece['step'] ) {
				Record::update( $newsroom, $event, array( 'piece' => $piece ) );
				Jobs::defer( $job['id'], $job['claim_token'], time() + self::POLL, 'speaking' );
				return;
			}
			if ( $piece['seconds'] > Way::LONGEST ) {
				throw new RenderException( sprintf( 'The spoken text takes %d seconds, a clip has at most %d.', (int) ceil( $piece['seconds'] ), Settings::MAX_SECONDS ) );
			}
			// The sound stays with the clip: it outlives the temporary folder, and the subtitles need it.
			$kept = $dir . '/anh-avatar-sound-clip.wav';
			if ( $piece['file'] !== $kept ) {
				if ( ! copy( $piece['file'], $kept ) || ! copy( $piece['file'], $dir . '/sound.wav' ) ) {
					throw new RenderException( 'The sound cannot be stored.' );
				}
				Piece::clean( $piece );
				$piece['file'] = $kept;
				Record::update( $newsroom, $event, array( 'piece' => $piece ) );
			}
		}
		$status = $clips->poll( $piece );
		Record::update( $newsroom, $event, array( 'piece' => $piece ) );
		if ( Status::DONE === $status->state ) {
			try {
				Config::driver()->download( $piece['order'], Config::key(), $dir . '/raw.mp4' ); // @phpstan-ignore-line -- checked by missing().
				$vtt = ( new Cutter( $this->host, $this->process ) )->cut( $dir, $record, (float) $piece['seconds'], (array) $piece['times'] );
			} catch ( Refused $refused ) {
				throw new RenderException( $refused->getMessage() . ' ' . Refused::cost() );
			} catch ( \Throwable $error ) {
				// The video is paid, so getting it is tried again.
				$misses = (int) Record::get( $newsroom, $event )['misses'] + 1;
				if ( $misses >= self::MISSES ) {
					throw new RenderException( $error->getMessage() );
				}
				Record::update( $newsroom, $event, array( 'misses' => $misses ) );
				Jobs::defer( $job['id'], $job['claim_token'], time() + self::RETRY, 'fetching' );
				return;
			}
			$this->finish( $job, $newsroom, $event, $dir . '/media.mp4', $vtt, (float) $piece['seconds'] );
			return;
		}
		if ( Status::FAILED === $status->state ) {
			throw new RenderException( $status->message ? $status->message : 'The service reports a failure.' );
		}
		$since = (int) Record::get( $newsroom, $event )['submitted_at'];
		if ( ! $since ) {
			$since = time();
			Record::update( $newsroom, $event, array( 'submitted_at' => $since ) );
		}
		if ( time() - $since > EpisodeRunner::timeout() ) {
			$clips->cancel( $piece );
			throw new RenderException( 'The time limit is over.' );
		}
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::POLL, $status->message );
	}

	/**
	 * One job at OpenHands. It is marked as sent before it leaves, so it is never sent twice.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $record   Record.
	 * @throws RenderException|RenderLimit As process().
	 */
	private function openhands( array $job, int $newsroom, int $event, array $record ): void {
		$renderer = $this->way->renderer();
		if ( ! $renderer ) {
			throw new RenderLimit( 'No renderer for the clip is available.' );
		}
		$prepared = $this->job( $job['id'], $event, $record );
		$remote   = (string) $record['remote'];
		if ( '' === $remote ) {
			if ( $record['sent'] ) {
				throw new RenderException( 'The order was interrupted. It is not sent again.' );
			}
			Record::update( $newsroom, $event, array( 'sent' => true ) );
			try {
				$remote = $renderer->submit( $prepared );
			} catch ( RenderLimit $limit ) {
				Record::update( $newsroom, $event, array( 'sent' => false ) );
				throw $limit;
			}
			if ( '' === $remote ) {
				throw new RenderException( 'The renderer returned no id.' );
			}
			Record::update(
				$newsroom,
				$event,
				array(
					'remote'       => $remote,
					'status'       => Record::RUNNING,
					'submitted_at' => time(),
					'error'        => '',
				)
			);
			Jobs::set_remote( $job['id'], $job['claim_token'], $renderer->id(), $remote );
		}
		$status = $renderer->poll( $remote );
		if ( Status::DONE === $status->state ) {
			$this->take( $job, $newsroom, $event, $renderer->fetch( $remote ), $prepared );
			return;
		}
		if ( Status::FAILED === $status->state ) {
			throw new RenderException( $status->message ? $status->message : 'The renderer reports a failure.' );
		}
		$since = (int) Record::get( $newsroom, $event )['submitted_at'];
		if ( Status::WAITING === $status->state ) {
			Record::update( $newsroom, $event, array( 'submitted_at' => time() ) );
			if ( ! $this->wait( $job, $newsroom, $event, $status->message, false ) ) {
				$renderer->cancel( $remote );
			}
			return;
		}
		if ( time() - $since > EpisodeRunner::timeout() ) {
			$renderer->cancel( $remote );
			throw new RenderException( 'The time limit is over.' );
		}
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::POLL, $status->message );
	}

	/**
	 * The job of a renderer that runs the render scripts.
	 *
	 * @param int                 $job_id Job.
	 * @param int                 $event  Story.
	 * @param array<string,mixed> $record Record.
	 */
	public function job( int $job_id, int $event, array $record ): RenderJob {
		$portrait = Settings::PORTRAIT === $record['format'];
		$person   = (int) $record['person'];
		$picture  = $record['quote']['picture'];
		$choice   = Looks::get( $person );
		$member   = \Autonewshost\Newsroom\Repository::member( $person );
		$speaker  = array(
			'name'  => (string) ( $member->name ?? '' ),
			'voice' => (string) ( $member->voice ?? '' ),
		);
		if ( in_array( $choice['look'], Looks::FIGURES, true ) ) {
			$speaker['figure'] = $choice['look'];
		} elseif ( Looks::PICTURE === $choice['look'] && '' !== Looks::picture( (int) ( $member->images[0] ?? 0 ) ) ) {
			$speaker['image_attachment'] = (int) $member->images[0];
			$mouth                       = Looks::mouth_for_job( $person );
			if ( $mouth ) {
				$speaker['mouth'] = $mouth;
			}
		}
		$job     = new RenderJob(
			$job_id,
			0,
			(int) $picture['show'],
			md5( $record['text'] ),
			1,
			$record['language'],
			Availability::VIDEO,
			$record['title'],
			array(
				array(
					'type'     => 'story',
					'text'     => $record['text'],
					'event_id' => $event,
					'scene'    => Scenes::DESK,
				),
			),
			$speaker,
			RenderData::data( (int) $record['studio'] ),
			$record['sources'],
			true,
			Label::for( $portrait ? Label::KIND_REEL : Label::KIND_EPISODE, array( 'language' => $record['language'] ) )
		);
		$upright = $portrait ? StartPictures::upright( $job, $person, Scenes::DESK ) : null;
		if ( ! $upright ) {
			return $job;
		}
		// The start picture has the presenter in it already.
		$change              = $upright;
		$change['segments']  = $job->segments;
		$change['presenter'] = array_intersect_key( $speaker, array_flip( array( 'name', 'voice' ) ) );
		unset( $change['segments'][0]['scene'] );
		return new RenderJob( ...array_merge( get_object_vars( $job ), $change ) );
	}

	/**
	 * Takes the file of a renderer. The disclosure it states must be that of the job.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param Result              $result   Result; its files are consumed.
	 * @param RenderJob           $order    Job of the renderer.
	 * @throws RenderException|MissingDisclosure If it must not be kept.
	 */
	private function take( array $job, int $newsroom, int $event, Result $result, RenderJob $order ): void {
		Media::load_admin();
		$path  = $result->attachment_id ? (string) get_attached_file( $result->attachment_id ) : $result->path;
		$name  = $result->attachment_id ? basename( $path ) : $result->filename;
		$inner = null;
		try {
			if ( ! is_file( $path ) ) {
				throw new RenderException( 'The result does not exist.' );
			}
			if ( 'zip' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
				$inner = Bundle::open( $path, Media::max_bytes() );
			}
			$use  = $inner ?? $result;
			$file = $inner ? $inner->path : $path;
			if ( 'mp4' !== strtolower( pathinfo( $inner ? $inner->filename : $name, PATHINFO_EXTENSION ) ) || ! filesize( $file ) ) {
				throw new RenderException( 'A clip has to be an MP4 video.' );
			}
			$label = $order->disclosure;
			// JSON does not keep the order of keys.
			if ( null === $use->disclosure || $use->disclosure != $label ) { // phpcs:ignore Universal.Operators.StrictComparisons
				throw new MissingDisclosure( 'The renderer did not put the required AI disclosure into the video.' );
			}
			DisclosureGate::assert(
				array(
					'disclosure'    => $label,
					'auto_approved' => false,
					'spoken'        => $order->segments[0]['text'],
					'description'   => $label['description'],
					'metadata'      => $label['metadata'],
				)
			);
			$target = Files::path( Record::get( $newsroom, $event )['folder'] ) . '/media.mp4';
			if ( ! copy( $file, $target ) ) {
				throw new RenderException( 'The result cannot be stored.' );
			}
			$this->finish( $job, $newsroom, $event, $target, $use->subtitles, 0.0 );
		} finally {
			if ( $inner && is_file( $inner->path ) ) {
				wp_delete_file( $inner->path );
			}
			if ( $result->attachment_id ) {
				wp_delete_attachment( $result->attachment_id, true );
			} elseif ( is_file( $result->path ) ) {
				wp_delete_file( $result->path );
			}
		}
	}

	/**
	 * Keeps the finished video and forgets the parts and the clip it replaces.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param string              $video    Finished file in the folder of the order.
	 * @param string              $vtt      Subtitles, may be empty.
	 * @param float               $seconds  Length, 0 if unknown.
	 * @throws RenderException If it cannot be stored.
	 */
	private function finish( array $job, int $newsroom, int $event, string $video, string $vtt, float $seconds ): void {
		$record = Record::get( $newsroom, $event );
		$dir    = Files::path( $record['folder'] );
		if ( ! rename( $video, $dir . '/' . Files::VIDEO ) ) {
			throw new RenderException( 'The clip cannot be stored.' );
		}
		foreach ( (array) scandir( $dir ) as $file ) {
			if ( is_file( $dir . '/' . $file ) && Files::VIDEO !== $file ) {
				wp_delete_file( $dir . '/' . $file );
			}
		}
		if ( '' !== $vtt ) {
			file_put_contents( $dir . '/' . Files::SUBTITLES, $vtt );
		}
		if ( ! empty( $record['media']['folder'] ) && $record['media']['folder'] !== $record['folder'] ) {
			Files::remove( $record['media']['folder'] );
		}
		Record::update(
			$newsroom,
			$event,
			array(
				'status'        => Record::DONE,
				'error'         => '',
				'waiting_since' => 0,
				'piece'         => array(),
				'media'         => array(
					'folder'   => $record['folder'],
					'basis'    => $record['basis'],
					'done_at'  => time(),
					'duration' => round( $seconds, 1 ),
				),
			)
		);
		Jobs::complete( $job['id'], $job['claim_token'] );
		Log::add( 'newsroom', $newsroom, 'clip_rendered', Log::VIRTUAL, 0, array( 'event_id' => $event ) );
	}

	/**
	 * Waiting without an attempt, but not for ever.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param string              $reason   Why.
	 * @param bool                $queued   Whether nothing is being made at a service.
	 * @return bool False if it has waited too long and was given up.
	 */
	private function wait( array $job, int $newsroom, int $event, string $reason, bool $queued = true ): bool {
		$since  = (int) Record::get( $newsroom, $event )['waiting_since'];
		$reason = self::clean( $reason );
		if ( $since && time() - $since > self::MAX_WAITING ) {
			$this->failed( $job, $newsroom, $event, 'Waited too long. ' . $reason, true );
			return false;
		}
		Record::update(
			$newsroom,
			$event,
			array(
				'waiting_since' => $since ? $since : time(),
				'error'         => $reason,
			) + ( $queued ? array( 'status' => Record::QUEUED ) : array() )
		);
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::WAIT, $reason );
		return true;
	}

	/**
	 * A failed attempt.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param string              $reason   Why.
	 * @param bool                $give_up  No further attempt.
	 */
	private function failed( array $job, int $newsroom, int $event, string $reason, bool $give_up ): void {
		$reason  = self::clean( $reason );
		$give_up = $give_up || $job['attempts'] >= $job['max_attempts'];
		Jobs::fail( $job['id'], $job['claim_token'], $reason, self::RETRY, $give_up );
		Record::update(
			$newsroom,
			$event,
			array(
				'status' => $give_up ? Record::FAILED : Record::QUEUED,
				'error'  => $reason,
			)
		);
		if ( $give_up ) {
			$record = Record::get( $newsroom, $event );
			Piece::clean( (array) ( $record['piece'] ?? array() ) );
			if ( ( $record['media']['folder'] ?? '' ) !== $record['folder'] ) {
				Files::remove( $record['folder'] );
			}
			Log::add( 'newsroom', $newsroom, 'clip_failed', Log::VIRTUAL, 0, array( 'event_id' => $event, 'error' => $reason ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		}
	}

	/**
	 * A reason without secrets, short enough to show.
	 *
	 * @param string $reason Text.
	 */
	private static function clean( string $reason ): string {
		return mb_substr( sanitize_text_field( AvatarRenderer::mask( $reason, Config::key() ) ), 0, 300 );
	}
}

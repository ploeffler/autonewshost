<?php
/**
 * Renderer that orders the video from an external avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Episode;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderer as Contract;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text;
use Autonewshost\Render\Sandbox\Editor;
use Autonewshost\Show\Template;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

// Own table and local temporary files.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.WP.AlternativeFunctions

/**
 * The service delivers a video; this server then burns the disclosure into every frame,
 * whatever the service did. So it needs ffmpeg with drawtext, or for a SoundDriver a sandbox
 * that has it (class Editor), and nothing is ordered without one of both. The price is counted when the video is ordered, estimated from the length of
 * the text, so that the daily limit holds even if an order is lost.
 *
 * A SoundDriver goes another way (class Production): the episode is made of several clips, sound
 * first. What is ordered for an approval is ordered once. If it cannot be made here, submit()
 * refuses, and the next renderer takes the job.
 */
class AvatarRenderer implements Contract {

	public const ID = 'avatar';

	/**
	 * Usage records of this renderer.
	 */
	public const CALL = 'avatar';

	/**
	 * State of the order of an episode; uninstalling removes options with `anh_ep_`.
	 */
	public const PREFIX = 'anh_ep_avatar_';

	/**
	 * Why the job just refused by submit() is for another renderer, see give_way().
	 *
	 * @var string
	 */
	private string $gives_way = '';

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host = new Host(), private readonly Process $process = new Process() ) {}

	public function id(): string {
		return self::ID;
	}

	public function available(): Availability {
		$reason = '' === $this->gives_way ? Config::missing() : $this->gives_way;
		if ( '' === $reason && ! $this->can_cut() ) {
			$reason = 'ffmpeg with drawtext or a sandbox is needed to put the AI disclosure into the video.';
		}
		if ( '' === $reason && self::spent() >= Limits::daily() ) {
			$reason = 'The daily limit of the avatar service is reached.';
		}
		return new Availability( '' === $reason, $reason, '' === $reason ? array( Availability::VIDEO ) : array() );
	}

	public function submit( RenderJob $job ): string {
		if ( Availability::VIDEO !== $job->format ) {
			throw new RenderException( 'The avatar service makes videos only.' );
		}
		$reason = Config::missing();
		if ( '' !== $reason ) {
			throw new RenderException( esc_html( $reason ) );
		}
		if ( ! $this->can_cut() ) {
			throw new RenderException( 'ffmpeg with drawtext or a sandbox is needed.' );
		}
		$sentences = array();
		foreach ( $job->segments as $segment ) {
			array_push( $sentences, ...Text::sentences( (string) $segment['text'] ) );
		}
		$text = implode( ' ', $sentences );
		if ( '' === $text ) {
			throw new RenderException( 'There is nothing to speak.' );
		}
		if ( Config::driver() instanceof SoundDriver ) {
			return $this->submit_clips( $job );
		}
		$this->keep_reserve( $job );
		$cost                  = self::estimate( $text );
		list( $limit, $spent ) = Limits::day( $job->show_id );
		if ( $spent + $cost > $limit ) {
			throw new RenderLimit( 'The daily limit of the avatar service would be exceeded.' );
		}
		$driver = Config::driver();
		$key    = Config::key();
		Usage::add(
			self::CALL,
			array(
				'purpose'    => 'episode',
				'connection' => self::ID . ':' . $driver->id(),
				'cost_micro' => $cost,
				'currency'   => 'USD',
				'show_id'    => $job->show_id,
				'episode_id' => $job->episode_id,
				'job_id'     => $job->job_id,
			)
		);
		$request = new Request(
			$text,
			$job->language,
			$job->title,
			(string) ( $job->presenter['name'] ?? '' ),
			(string) ( $job->presenter['voice'] ?? '' ),
			Looks::picture( (int) ( $job->presenter['image_attachment'] ?? 0 ) ),
			(string) ( $job->disclosure['overlay'] ?? '' )
		);
		$order   = self::guarded( $key, static fn() => $driver->submit( $request, $key ) );
		if ( '' === $order ) {
			throw new RenderException( 'The avatar service returned no id.' );
		}
		$remote = $job->episode_id . ':' . wp_generate_password( 20, false );
		update_option(
			self::PREFIX . $job->episode_id,
			array(
				'remote'     => $remote,
				'driver'     => $driver->id(),
				'order'      => $order,
				'sentences'  => $sentences,
				'disclosure' => $job->disclosure,
				'title'      => $job->title,
				'breaking'   => $job->breaking,
			),
			false
		);
		return $remote;
	}

	public function poll( string $remote ): Status {
		$state = self::state( $remote );
		if ( ! $state ) {
			return new Status( Status::FAILED, 0, 'The order is not known any more.' );
		}
		if ( isset( $state['pieces'] ) ) {
			$production = $this->production( $state );
			$status     = $production->run();
			// Without FFmpeg here the cut runs in a sandbox, which takes its own time.
			return Status::DONE === $status->state ? $production->assemble() : $status;
		}
		list( $driver, $key ) = self::connection( $state );
		$status               = self::guarded( $key, static fn() => $driver->poll( $state['order'], $key ) );
		return new Status( $status->state, $status->progress, self::mask( $status->message, $key ) );
	}

	public function fetch( string $remote ): Result {
		$state = self::state( $remote );
		if ( ! $state ) {
			throw new RenderException( 'The order is not known any more.' );
		}
		if ( isset( $state['pieces'] ) ) {
			list( $video, $subtitles, $own ) = $this->production( $state )->cut();
			return self::result( $video, $subtitles, (array) $state['disclosure'], $own );
		}
		list( $driver, $key ) = self::connection( $state );
		$dir                  = get_temp_dir() . 'anh-avatar-' . wp_generate_password( 20, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RenderException( 'The temporary folder cannot be created.' );
		}
		try {
			$source = $dir . '/in.mp4';
			self::guarded( $key, static fn() => $driver->download( $state['order'], $key, $source ) );
			clearstatcache( true, $source );
			if ( ! is_file( $source ) || filesize( $source ) < 1 || filesize( $source ) > Media::max_bytes() ) {
				throw new RenderException( 'The video of the avatar service is missing or too large.' );
			}
			$seconds = $this->label( $dir, (array) $state['disclosure'], (string) $state['title'], (string) ( $state['breaking'] ?? '' ) );
			return self::result( $dir . '/media.mp4', self::subtitles( (array) $state['sentences'], $seconds, empty( $state['breaking'] ) ? 0.0 : Composer::OPENER_SECONDS ), (array) $state['disclosure'] );
		} finally {
			foreach ( (array) glob( $dir . '/*' ) as $file ) {
				wp_delete_file( $file );
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	public function cancel( string $remote ): void {
		$state = self::state( $remote );
		if ( ! $state ) {
			return;
		}
		if ( isset( $state['pieces'] ) ) {
			// Kept, so that the same job never orders again and a new approval finds what is paid.
			$this->production( $state )->cancel();
			return;
		}
		$driver = Config::drivers()[ (string) $state['driver'] ] ?? null;
		if ( $driver ) {
			$driver->cancel( (string) $state['order'], Config::key() );
		}
		delete_option( self::PREFIX . (int) $remote );
	}

	/**
	 * Starts an episode at a service that needs a finished sound. Asking again for the same
	 * approval goes on with what is there, or refuses if it cannot be made. A refusal before the
	 * first order is looked at again each time. If something is missing that somebody can add, and
	 * nobody else can make the episode, it waits.
	 *
	 * @param RenderJob $job Job.
	 * @return string Id.
	 * @throws RenderException|RenderLimit If it cannot be made here, or has to wait.
	 */
	private function submit_clips( RenderJob $job ): string {
		$driver = Config::driver();
		$state  = Production::read( $job->episode_id );
		if ( ( $state['once'] ?? '' ) !== Production::once( $job ) || ! empty( $state['finished'] ) || Production::open_again( $state ) ) {
			$this->keep_reserve( $job );
			$state = Production::plan( $job, $driver, $this->host, $this->process );
		}
		if ( ! empty( $state['missing'] ) && ! self::another( $job->episode_id, ! empty( $state['several'] ) ) ) {
			throw new RenderLimit( esc_html( Missing::WAITS . ': ' . $state['refused'] ) );
		}
		if ( '' !== $state['refused'] ) {
			$this->give_way( $job->episode_id, $state['refused'] );
		}
		if ( $driver->id() !== $state['driver'] ) {
			$this->give_way( $job->episode_id, 'The avatar service was changed after the order.' );
		}
		$production = $this->production( $state );
		$status     = $production->run();
		$refused    = $production->state()['refused'];
		if ( '' !== $refused ) {
			$this->give_way( $job->episode_id, $refused );
		}
		if ( Status::FAILED === $status->state ) {
			throw new RenderException( esc_html( $status->message ) );
		}
		if ( Status::WAITING === $status->state && ! $production->paid() ) {
			throw new RenderLimit( esc_html( $status->message ) );
		}
		return $state['remote'];
	}

	/**
	 * The episode of a state.
	 *
	 * @param array<string,mixed> $state State.
	 * @throws RenderException If the service is gone.
	 */
	public function production( array $state ): Production {
		list( $driver, $key ) = self::connection( $state );
		if ( ! $driver instanceof SoundDriver ) {
			throw new RenderException( 'The avatar service of this order is not set up any more.' );
		}
		return new Production( $state, $driver, $key, $this->host, $this->process );
	}

	/**
	 * Whether a video of this service can be put together.
	 */
	private function can_cut(): bool {
		return Config::driver() instanceof SoundDriver ? Editor::usable( $this->host ) : $this->host->features()['video'];
	}

	/**
	 * Copies a finished video out of its folder.
	 *
	 * @param string              $video      File.
	 * @param string              $subtitles  WebVTT.
	 * @param array<string,mixed> $disclosure Label of the episode.
	 * @param array<int,array<string,mixed>> $own Where the own videos are.
	 * @throws RenderException If that fails.
	 */
	public static function result( string $video, string $subtitles, array $disclosure, array $own = array() ): Result {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$result = wp_tempnam( 'episode.mp4' );
		if ( ! copy( $video, $result ) ) {
			wp_delete_file( $result );
			throw new RenderException( 'The result cannot be copied.' );
		}
		return Result::file( $result, 'episode.mp4', $subtitles, $disclosure, $own );
	}

	/**
	 * Hands a job on, or lets it wait, if nothing but the reserve for breaking news is left
	 * today. available() cannot know that, as it is not asked about a show.
	 *
	 * @param RenderJob $job Job.
	 * @throws RenderException|RenderLimit If nothing is left for it.
	 */
	private function keep_reserve( RenderJob $job ): void {
		list( $limit, $spent ) = Limits::day( $job->show_id );
		if ( $spent < $limit ) {
			return;
		}
		$reason = 'What is left of the daily limit of the avatar service is held back for breaking news.';
		if ( self::another( $job->episode_id, count( $job->people() ) > 1 ) ) {
			$this->gives_way = $reason;
			throw new RenderException( esc_html( $reason ) );
		}
		throw new RenderLimit( esc_html( $reason ) );
	}

	/**
	 * Refuses a job this renderer will not make. The runner hands it to the next renderer at
	 * once if available() says no after that; without another one the attempt has to fail, or
	 * the job would wait for days.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $reason     Why.
	 * @throws RenderException Always.
	 */
	private function give_way( int $episode_id, string $reason ): never {
		if ( self::another( $episode_id, ! empty( Production::read( $episode_id )['several'] ) ) ) {
			$this->gives_way = $reason;
		}
		throw new RenderException( esc_html( $reason ) );
	}

	/**
	 * Whether another renderer could take an episode right now, within the ways its show allows.
	 *
	 * @param int  $episode_id Episode.
	 * @param bool $several    Whether several people speak.
	 */
	public static function another( int $episode_id, bool $several ): bool {
		$episode = Episode::load( $episode_id );
		$tries   = (array) ( State::read( $episode_id )['tries'] ?? array() );
		// The show counts: what its newsroom left out must not come back as a stand-in.
		$show = $episode ? Template::get( $episode->show_id ) : array();
		foreach ( Renderers::all( $show ) as $id => $other ) {
			if ( self::ID !== $id && ( $tries[ $id ] ?? 0 ) < Runner::ATTEMPTS_PER_RENDERER
				&& ( ! $several || $other instanceof SeveralSpeakers )
				&& Runner::suits( $other, $episode ) && '' === Runner::refuses( $other, $episode ) && $other->available()->ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Price of a text in millionths of a US dollar.
	 *
	 * @param string $text Spoken text.
	 */
	public static function estimate( string $text ): int {
		return (int) ceil( mb_strlen( $text ) / Pieces::CHARS_PER_MINUTE * (float) Config::all()['usd_per_minute'] * 1000000 );
	}

	/**
	 * Costs of today, all drivers, in millionths of a US dollar.
	 */
	public static function spent(): int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT SUM(cost_micro) FROM {$table} WHERE call_type = %s AND created_at >= %d", self::CALL, Budget::day_start() )
		);
	}

	/**
	 * Burns the disclosure into the video and tags the file.
	 *
	 * @param string              $dir        Folder with in.mp4; media.mp4 is written there.
	 * @param array<string,mixed> $disclosure Label of the episode.
	 * @param string              $title      Title.
	 * @param string              $breaking   Words of the insert and the opener for breaking news, or empty.
	 * @return float Seconds of the video, without the opener.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function label( string $dir, array $disclosure, string $title, string $breaking ): float {
		$overlay = (string) ( $disclosure['overlay'] ?? '' );
		if ( '' === $overlay || ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The AI disclosure cannot be put into the video.' );
		}
		file_put_contents( $dir . '/overlay.txt', $overlay );
		$tags     = array_map( 'strval', (array) ( $disclosure['metadata'] ?? array() ) ) + array(
			'title'   => $title,
			'comment' => (string) ( $disclosure['description'] ?? '' ),
		);
		$metadata = array();
		foreach ( $tags as $name => $value ) {
			array_push( $metadata, '-metadata', $name . '=' . $value );
		}
		$composer = new Composer( $this->host, $this->process );
		$insert   = '';
		if ( '' !== $breaking ) {
			$size   = Composer::readable( $composer->size( $dir, 'in.mp4', 900 ) );
			$insert = ',' . Composer::corner( $dir, $breaking, $size );
		}
		$filter = Composer::READABLE . $insert . ',drawtext=fontfile=font.ttf:expansion=none:textfile=overlay.txt:fontcolor=white'
			. ':fontsize=h/28:box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-h/30:y=h-text_h-h/30,format=yuv420p';
		$output = $this->process->run(
			array_merge(
				// Only a local MP4 is read, so a file from outside cannot name other files or addresses.
				array( $this->host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-f', 'mov', '-i', 'in.mp4' ),
				array( '-vf', $filter, '-map', '0:v:0', '-map', '0:a:0', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23' ),
				array( '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart+use_metadata_tags', '-progress', 'pipe:1' ),
				$metadata,
				array( 'media.mp4' )
			),
			900,
			$dir
		);
		if ( '' !== $breaking ) {
			$composer->opener( $dir, 'opener.mp4', $size, $breaking, $title, $overlay, true, 900 );
			rename( $dir . '/media.mp4', $dir . '/main.mp4' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$composer->join( $dir, array( 'opener.mp4', 'main.mp4' ), $tags, 900 );
		}
		preg_match_all( '/^out_time_us=(\d+)/m', $output, $times );
		return $times[1] ? (int) end( $times[1] ) / 1000000 : 0.0;
	}

	/**
	 * WebVTT with each sentence's share of the time by its length; the service reports no timing.
	 *
	 * @param string[] $sentences Sentences.
	 * @param float    $seconds   Length of the video.
	 * @param float    $offset    Seconds before it.
	 */
	private static function subtitles( array $sentences, float $seconds, float $offset ): string {
		return Text::vtt(
			array_map(
				static fn( array $time, string $text ): array => array(
					'start' => $time['start'] + $offset,
					'end'   => $time['end'] + $offset,
					'text'  => $text,
				),
				Production::share( $sentences, $seconds ),
				$sentences
			)
		);
	}

	/**
	 * State of an order, empty if the id does not match.
	 *
	 * @param string $remote Result of submit().
	 * @return array<string,mixed>
	 */
	private static function state( string $remote ): array {
		$state = Production::read( (int) $remote );
		return ( $state['remote'] ?? '' ) === $remote ? $state : array();
	}

	/**
	 * Driver and key of an order.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array{0:Driver,1:string}
	 * @throws RenderException If one of them is gone.
	 */
	private static function connection( array $state ): array {
		$driver = Config::drivers()[ (string) $state['driver'] ] ?? null;
		$key    = Config::key();
		if ( ! $driver || '' === $key ) {
			throw new RenderException( 'The avatar service of this order is not set up any more.' );
		}
		return array( $driver, $key );
	}

	/**
	 * Calls a driver; its messages lose the key.
	 *
	 * @param string   $key  Key.
	 * @param callable $call Call.
	 * @return mixed
	 * @throws RenderLimit|RenderException As the driver.
	 */
	private static function guarded( string $key, callable $call ) {
		try {
			return $call();
		} catch ( RenderLimit $limit ) {
			throw new RenderLimit( esc_html( self::mask( $limit->getMessage(), $key ) ) );
		} catch ( \Throwable $error ) {
			throw new RenderException( esc_html( self::mask( $error->getMessage(), $key ) ) );
		}
	}

	/**
	 * A text without the key.
	 *
	 * @param string $text Text.
	 * @param string $key  Key.
	 */
	public static function mask( string $text, string $key ): string {
		return '' === $key ? $text : str_replace( $key, '***', $text );
	}
}

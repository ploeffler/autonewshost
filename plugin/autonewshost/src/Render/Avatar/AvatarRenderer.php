<?php
/**
 * Renderer that orders the video from an external avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderer as Contract;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text;
use Autonewshost\Staff\Speaker;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

// Own table and local temporary files.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.WP.AlternativeFunctions

/**
 * The service delivers a video; this server then burns the disclosure into every frame,
 * whatever the service did. So it needs ffmpeg with drawtext, and nothing is ordered
 * without it. The price is counted when the video is ordered, estimated from the length of
 * the text, so that the daily limit holds even if an order is lost.
 *
 * A SoundDriver goes another way (class Clip): the sound is made first and its length gives the
 * price. Such an episode is ordered once per approval. Whatever goes wrong after that, submit()
 * finds the order again or refuses, and the next renderer takes the job.
 */
final class AvatarRenderer implements Contract {

	public const ID = 'avatar';

	/**
	 * Usage records of this renderer.
	 */
	public const CALL = 'avatar';

	/**
	 * State of the order of an episode; uninstalling removes options with `anh_ep_`.
	 */
	public const PREFIX = 'anh_ep_avatar_';

	private const CHARS_PER_MINUTE = 800;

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
		if ( '' === $reason && ! $this->host->features()['video'] ) {
			$reason = 'ffmpeg with drawtext is needed to put the AI disclosure into the video.';
		}
		if ( '' === $reason && self::spent() >= self::limit() ) {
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
		if ( ! $this->host->features()['video'] ) {
			throw new RenderException( 'ffmpeg with drawtext is needed.' );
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
			return $this->submit_clip( $job, $sentences );
		}
		$cost = self::estimate( $text );
		if ( self::spent() + $cost > self::limit() ) {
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
		if ( isset( $state['clip'] ) ) {
			return $this->poll_clip( $state );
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
		list( $driver, $key ) = self::connection( $state );
		$dir                  = get_temp_dir() . 'anh-avatar-' . wp_generate_password( 20, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RenderException( 'The temporary folder cannot be created.' );
		}
		try {
			$source = $dir . '/in.mp4';
			$order  = isset( $state['clip'] ) ? $state['clip']['order'] : $state['order'];
			self::guarded( $key, static fn() => $driver->download( $order, $key, $source ) );
			clearstatcache( true, $source );
			if ( ! is_file( $source ) || filesize( $source ) < 1 || filesize( $source ) > Media::max_bytes() ) {
				throw new RenderException( 'The video of the avatar service is missing or too large.' );
			}
			$seconds = $this->label( $dir, (array) $state['disclosure'], (string) $state['title'] );
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$result = wp_tempnam( 'episode.mp4' );
			if ( ! copy( $dir . '/media.mp4', $result ) ) {
				wp_delete_file( $result );
				throw new RenderException( 'The result cannot be copied.' );
			}
			return Result::file( $result, 'episode.mp4', self::subtitles_of( $state, $seconds ), (array) $state['disclosure'] );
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
		$driver = Config::drivers()[ (string) $state['driver'] ] ?? null;
		if ( isset( $state['clip'] ) ) {
			// Kept, so that the same job never orders again; Module::forget() removes it.
			$this->refuse( $state, 'The order was cancelled.' );
			if ( $driver instanceof SoundDriver ) {
				$this->clip( $state, $driver, Config::key() )->cancel( $state['clip'] );
			}
			return;
		}
		if ( $driver ) {
			$driver->cancel( (string) $state['order'], Config::key() );
		}
		delete_option( self::PREFIX . (int) $remote );
	}

	/**
	 * Orders an episode at a service that needs a finished sound. Asking again for the same
	 * approval goes on with what is there, or refuses if it cannot be made.
	 *
	 * @param RenderJob $job       Job.
	 * @param string[]  $sentences Spoken text.
	 * @return string Id.
	 * @throws RenderException|RenderLimit If it cannot be made here, or has to wait.
	 */
	private function submit_clip( RenderJob $job, array $sentences ): string {
		$driver = Config::driver();
		$key    = Config::key();
		$once   = $job->job_id . ':' . $job->script_hash;
		$state  = get_option( self::PREFIX . $job->episode_id, array() );
		$state  = is_array( $state ) ? $state : array();
		if ( ( $state['once'] ?? '' ) !== $once ) {
			self::forget( $job->episode_id );
			$picture = Looks::picture( (int) ( $job->presenter['image_attachment'] ?? 0 ) );
			$speaker = (int) ( Speaker::stored( $job->episode_id )['id'] ?? 0 );
			$state   = array(
				'once'       => $once,
				'remote'     => $job->episode_id . ':' . wp_generate_password( 20, false ),
				'driver'     => $driver->id(),
				'show_id'    => $job->show_id,
				'job_id'     => $job->job_id,
				'refused'    => '' === $picture ? 'The presenter has no picture of their own.' : '',
				'disclosure' => $job->disclosure,
				'title'      => $job->title,
				'clip'       => Clip::create(
					array(
						'sentences'  => $sentences,
						'language'   => $job->language,
						'model'      => Config::model(),
						'picture'    => $picture,
						'presenter'  => (string) ( $job->presenter['name'] ?? '' ),
						'voice'      => (string) ( $job->presenter['voice'] ?? '' ),
						'paid_voice' => (string) ( Config::all()['voices'][ $speaker ] ?? '' ),
						'title'      => $job->title,
						'overlay'    => (string) ( $job->disclosure['overlay'] ?? '' ),
					)
				),
			);
			self::store( $state );
		}
		if ( '' !== $state['refused'] ) {
			$this->give_way( $job->episode_id, $state['refused'] );
		}
		if ( $driver->id() !== $state['driver'] ) {
			$this->give_way( $job->episode_id, 'The avatar service was changed after the order.' );
		}
		try {
			self::guarded( $key, fn() => $this->clip( $state, $driver, $key )->advance( $state['clip'] ) );
		} catch ( RenderLimit $limit ) {
			throw $limit;
		} catch ( RenderException $error ) {
			$this->refuse( $state, $error->getMessage() );
			$this->give_way( $job->episode_id, $error->getMessage() );
		}
		return $state['remote'];
	}

	/**
	 * Goes on with an episode and tells how far it is.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private function poll_clip( array $state ): Status {
		if ( '' !== $state['refused'] ) {
			return new Status( Status::FAILED, 0, $state['refused'] );
		}
		list( $driver, $key ) = self::connection( $state );
		try {
			$status = self::guarded(
				$key,
				function () use ( $state, $driver, $key ) {
					$clip = $state['clip'];
					return $this->clip( $state, $driver, $key )->poll( $clip );
				}
			);
		} catch ( RenderLimit $limit ) {
			return new Status( Status::WAITING, 0, $limit->getMessage() );
		} catch ( RenderException $error ) {
			$status = new Status( Status::FAILED, 0, $error->getMessage() );
		}
		$message = self::mask( $status->message, $key );
		if ( Status::FAILED === $status->state ) {
			$this->refuse( $state, $message );
		}
		return new Status( $status->state, $status->progress, $message );
	}

	/**
	 * The one piece an episode consists of, with the limits that apply to it.
	 *
	 * @param array<string,mixed> $state  State.
	 * @param SoundDriver         $driver Service.
	 * @param string              $key    Key.
	 */
	private function clip( array $state, SoundDriver $driver, string $key ): Clip {
		$show = (int) $state['show_id'];
		return new Clip(
			$driver,
			$key,
			array(
				'usd_per_minute' => Config::price( (string) $state['clip']['model'] ),
				'usd_per_1000'   => (float) Config::all()['usd_per_1000'],
			),
			static function ( int $cost ) use ( $show ): void {
				self::check( $cost, $show );
			},
			static function ( string $kind, int $cost ) use ( $state, $show ): void {
				Usage::add(
					self::CALL,
					array(
						'purpose'    => $kind,
						'connection' => self::ID . ':' . $state['driver'],
						'cost_micro' => $cost,
						'currency'   => 'USD',
						'show_id'    => $show,
						'episode_id' => (int) $state['remote'],
						'job_id'     => (int) $state['job_id'],
					)
				);
				$borrowed = Config::borrowed();
				if ( $borrowed ) {
					ConnectionUsage::record( $borrowed, $cost / 1000000 );
				}
			},
			static function ( array $clip ) use ( $state ): void {
				self::store( array( 'clip' => $clip ) + $state );
			},
			$this->host,
			$this->process
		);
	}

	/**
	 * Whether a cost fits into all limits: of the service, of the show, and of the fal connection
	 * if its key is used.
	 *
	 * @param int $cost Millionths of a US dollar.
	 * @param int $show Show.
	 * @throws RenderLimit     If it fits later.
	 * @throws RenderException If it never fits.
	 */
	private static function check( int $cost, int $show ): void {
		$micro   = static fn( float $usd ): int => (int) round( $usd * 1000000 );
		$monthly = Budget::monthly( $show );
		$limits  = array(
			array( 'daily limit of the avatar service', self::limit(), self::spent() ),
			array( 'daily limit of the show', $micro( (float) Policy::show( $show )['max_cost_usd'] ), Budget::spent( $show, Budget::day_start() ) ),
		);
		if ( null !== $monthly ) {
			$limits[] = array( 'monthly limit of the show', $micro( $monthly ), Budget::spent( $show, Budget::month_start() ) );
		}
		foreach ( $limits as list( $name, $limit, $spent ) ) {
			if ( $cost > $limit ) {
				throw new RenderException( esc_html( sprintf( 'This episode costs %.2f US dollars, more than the %s.', $cost / 1000000, $name ) ) );
			}
		}
		foreach ( $limits as list( $name, $limit, $spent ) ) {
			if ( $spent + $cost > $limit ) {
				throw new RenderLimit( esc_html( sprintf( 'The %s would be exceeded.', $name ) ) );
			}
		}
		$borrowed = Config::borrowed();
		$code     = $borrowed ? Gate::check( $borrowed, $cost / 1000000 ) : null;
		if ( null !== $code ) {
			throw new RenderException( esc_html( 'fal connection: ' . Gate::reason_text( $code, $borrowed ) ) );
		}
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
		$tries = (array) ( State::read( $episode_id )['tries'] ?? array() );
		foreach ( Renderers::all() as $id => $other ) {
			if ( self::ID !== $id && ( $tries[ $id ] ?? 0 ) < Runner::ATTEMPTS_PER_RENDERER && $other->available()->ok ) {
				$this->gives_way = $reason;
				break;
			}
		}
		throw new RenderException( esc_html( $reason ) );
	}

	/**
	 * Notes that this job is not made here any more.
	 *
	 * @param array<string,mixed> $state  State; the piece in it may be older than the stored one.
	 * @param string              $reason Why.
	 */
	private function refuse( array $state, string $reason ): void {
		$stored = self::state( $state['remote'] );
		$state  = $stored ? $stored : $state;
		Clip::clean( $state['clip'] );
		self::store( array( 'refused' => $reason ) + $state );
	}

	/**
	 * Stores the state of an episode.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function store( array $state ): void {
		update_option( self::PREFIX . (int) $state['remote'], $state, false );
	}

	/**
	 * Removes the state of an episode and its sound.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function forget( int $episode_id ): void {
		$state = get_option( self::PREFIX . $episode_id, array() );
		if ( is_array( $state ) && isset( $state['clip'] ) ) {
			Clip::clean( $state['clip'] );
		}
		delete_option( self::PREFIX . $episode_id );
	}

	/**
	 * Price of a text in millionths of a US dollar.
	 *
	 * @param string $text Spoken text.
	 */
	public static function estimate( string $text ): int {
		return (int) ceil( mb_strlen( $text ) / self::CHARS_PER_MINUTE * (float) Config::all()['usd_per_minute'] * 1000000 );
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
	 * Daily limit in millionths of a US dollar.
	 */
	private static function limit(): int {
		return (int) round( (float) Config::all()['max_day_usd'] * 1000000 );
	}

	/**
	 * Burns the disclosure into the video and tags the file.
	 *
	 * @param string              $dir        Folder with in.mp4; media.mp4 is written there.
	 * @param array<string,mixed> $disclosure Label of the episode.
	 * @param string              $title      Title.
	 * @return float Seconds of the video.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function label( string $dir, array $disclosure, string $title ): float {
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
		$filter = 'scale=trunc(iw/2)*2:trunc(ih/2)*2,drawtext=fontfile=font.ttf:expansion=none:textfile=overlay.txt:fontcolor=white'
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
		preg_match_all( '/^out_time_us=(\d+)/m', $output, $times );
		return $times[1] ? (int) end( $times[1] ) / 1000000 : 0.0;
	}

	/**
	 * WebVTT of an episode: with the times of the sound where they are known.
	 *
	 * @param array<string,mixed> $state   State.
	 * @param float               $seconds Length of the video.
	 */
	private static function subtitles_of( array $state, float $seconds ): string {
		$clip = $state['clip'] ?? null;
		if ( ! $clip ) {
			return self::subtitles( (array) $state['sentences'], $seconds );
		}
		if ( ! $clip['times'] ) {
			return self::subtitles( $clip['sentences'], min( $seconds, $clip['seconds'] ) );
		}
		return Text::vtt( array_map( static fn( array $time, string $text ): array => $time + array( 'text' => $text ), $clip['times'], $clip['sentences'] ) );
	}

	/**
	 * WebVTT with each sentence's share of the time by its length; the service reports no timing.
	 *
	 * @param string[] $sentences Sentences.
	 * @param float    $seconds   Length of the video.
	 */
	private static function subtitles( array $sentences, float $seconds ): string {
		$total  = max( 1, array_sum( array_map( 'mb_strlen', $sentences ) ) );
		$time   = 0.0;
		$spoken = array();
		foreach ( $sentences as $sentence ) {
			$end      = $time + $seconds * mb_strlen( $sentence ) / $total;
			$spoken[] = array(
				'start' => $time,
				'end'   => $end,
				'text'  => $sentence,
			);
			$time     = $end;
		}
		return Text::vtt( $spoken );
	}

	/**
	 * State of an order, empty if the id does not match.
	 *
	 * @param string $remote Result of submit().
	 * @return array<string,mixed>
	 */
	private static function state( string $remote ): array {
		$state = get_option( self::PREFIX . (int) $remote, array() );
		return is_array( $state ) && ( $state['remote'] ?? '' ) === $remote ? $state : array();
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
	private static function mask( string $text, string $key ): string {
		return '' === $key ? $text : str_replace( $key, '***', $text );
	}
}

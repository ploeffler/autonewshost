<?php
/**
 * The short test video of a draft.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Data\Usage;
use Autonewshost\Disclosure\Label;
use Autonewshost\I18n\Language;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Limits;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\Refused;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Text;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Sandbox\Driver as SandboxDriver;
use Autonewshost\Render\Sandbox\Editor;
use Autonewshost\Render\Sandbox\Proof;
use Autonewshost\Render\Sandbox\Recorder;
use Autonewshost\Render\Sandbox\RemoteHost;
use Autonewshost\Render\Sandbox\Sandbox;

defined( 'ABSPATH' ) || exit;

/**
 * Made by Render\Avatar\Clip in the background, as part of the avatar service: its key, model,
 * prices and daily limit count, and that of the fal connection if its key is borrowed. A video
 * is ordered once. It carries the AI disclosure in the picture, lies in a folder closed to
 * visitors under a random name, and is handed out only by a REST route that checks the rights.
 * Without FFmpeg on this server, the disclosure is put into it in a sandbox (class Editor);
 * `sandbox` in the state then holds handle and plan of that order.
 */
final class TestVideo {

	public const HOOK = 'anh_anchor_video';

	/**
	 * Records in the usage table.
	 */
	public const PURPOSE = 'anchor_test';

	public const PREFIX = 'anh_anchor_video_';

	/**
	 * Folder in the uploads; Maintenance\Uninstall removes it.
	 */
	public const FOLDER = 'anh-anchor';

	public const RUNNING = 'running';
	public const DONE    = 'done';
	public const FAILED  = 'failed';

	/**
	 * Length of the spoken text in characters; this takes about 5 to 10 seconds.
	 */
	public const MIN_TEXT = 60;
	public const MAX_TEXT = 140;

	/**
	 * Longest video in seconds. The highest price is worked out for it.
	 */
	public const SECONDS = 10;

	private const LOCK      = 'anh_anchor_video';
	private const STALE     = 960;  // Seconds after which a run counts as dead; Clip may take 900.
	private const PATIENCE  = 1800; // Seconds the service may take.
	private const TRIES     = 4;    // Attempts to fetch a finished video.
	private const LABELLING = 900; // Seconds the sandbox may take.

	private const TEXTS = array(
		'de' => 'Guten Abend und willkommen zu den Nachrichten. Das sind die wichtigsten Themen des Tages.',
		'en' => 'Good evening and welcome to the news. These are the most important stories of the day.',
		'fr' => 'Bonsoir et bienvenue au journal. Voici les informations les plus importantes du jour.',
		'es' => 'Buenas noches y bienvenidos a las noticias. Estos son los temas más importantes del día.',
		'it' => 'Buonasera e benvenuti al notiziario. Ecco le notizie più importanti della giornata.',
	);

	/**
	 * What the person says if nobody writes another text.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function text( array $draft ): string {
		return '' === $draft['text'] ? self::TEXTS[ self::language( $draft ) ] ?? self::TEXTS['en'] : $draft['text'];
	}

	/**
	 * Language of the newsroom.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function language( array $draft ): string {
		return Language::of( (string) Repository::find( $draft['newsroom_id'] )?->language );
	}

	/**
	 * Highest price of a test video, and why it cannot be ordered.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array{usd:float|null,refusal:string,note?:string}
	 */
	public static function price( array $draft ): array {
		$missing = self::missing( $draft );
		if ( '' !== $missing ) {
			return array(
				'usd'     => null,
				'refusal' => $missing,
			);
		}
		$micro   = self::highest( $draft );
		$refusal = self::over_limit( $micro );
		$driver  = Editor::driver( new Host() );
		$answer  = array();
		if ( $driver ) {
			if ( '' === $refusal ) {
				$refusal = self::sandbox_limit( $driver );
			}
			$micro += Editor::ceiling( $driver );
			$answer = array( 'note' => __( 'FFmpeg is missing on this server, so the sandbox of a provider puts the AI disclosure into the video. This way is still untested. The video also goes to that provider. The price includes the sandbox.', 'autonewshost' ) );
		}
		return array(
			'usd'     => $micro / 1000000,
			'refusal' => $refusal,
		) + $answer;
	}

	/**
	 * The limit of the sandbox a run would exceed, empty if it fits.
	 *
	 * @param SandboxDriver $driver Provider.
	 */
	private static function sandbox_limit( SandboxDriver $driver ): string {
		try {
			Editor::check( $driver, 0, 0 );
		} catch ( RenderException | RenderLimit $error ) {
			return html_entity_decode( $error->getMessage(), ENT_QUOTES );
		}
		return '';
	}

	/**
	 * What is not set up for a test video, empty if nothing is missing.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function missing( array $draft ): string {
		$reason = Config::missing();
		if ( '' !== $reason ) {
			/* translators: %s: reason. */
			return sprintf( __( 'The avatar service cannot be used: %s', 'autonewshost' ), $reason );
		}
		if ( ! Config::driver() instanceof SoundDriver ) {
			return __( 'The chosen avatar service cannot make a test video.', 'autonewshost' );
		}
		if ( ! Editor::usable( new Host() ) ) {
			return __( 'This server cannot put the AI disclosure into a video, because ffmpeg with drawtext is missing. Install FFmpeg, or set up and switch on a sandbox in the settings of the plugin.', 'autonewshost' );
		}
		if ( '' === self::picture( $draft ) ) {
			return __( 'Choose a picture first.', 'autonewshost' );
		}
		if ( ! self::speaks_here( $draft ) ) {
			$driver = Config::driver();
			if ( ! isset( $driver->speech()['voices'][ self::service_voice( $draft ) ] ) || (float) Config::all()['usd_per_1000'] <= 0 ) {
				return __( 'This server cannot speak by itself, and no voice of the avatar service with a price is set for this person.', 'autonewshost' );
			}
			// Before the speech is paid, as the video could not be made from it.
			if ( self::slowness( $draft ) > 1 && mb_strlen( self::text( $draft ) ) * 60 / Pieces::CHARS_PER_MINUTE * self::slowness( $draft ) > $driver->models()[ self::picked( $draft ) ]['max_seconds'] ) {
				return __( 'At this speed the text takes longer than the model allows. Shorten the text or raise the speed.', 'autonewshost' );
			}
		}
		return '';
	}

	/**
	 * Model that counts for a test video: the one its newsroom chose, else the one of the page
	 * "Connections". A test video belongs to no show, so the default of the newsroom counts
	 * (issue #589, open point).
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function picked( array $draft ): string {
		return Config::model_of( Models::for_newsroom( (int) $draft['newsroom_id'], AvatarRenderer::ID ) );
	}

	/**
	 * Picture size that counts for a test video, empty for the usual one.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function sized( array $draft ): string {
		return Config::size_of( Models::for_newsroom( (int) $draft['newsroom_id'], AvatarRenderer::ID ), self::picked( $draft ) );
	}

	/**
	 * Whether speech is made on this server, free of charge: only without a voice of a service
	 * that is set up.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function speaks_here( array $draft ): bool {
		// The voice chosen in the assistant counts before it is taken over.
		if ( Voiceover::ready() && isset( Config::driver()->speech()['voices'][ self::service_voice( $draft ) ] ) ) {
			return false;
		}
		$process = new Process();
		return PersonVoice::here( (int) $draft['member_id'], PersonVoice::server_speaks( new Host( $process ), $process ) );
	}

	/**
	 * Speed, pitch and mood of the voice of the service, empty if none was set.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed>
	 */
	private static function voice_settings( array $draft ): array {
		$driver = Config::driver();
		return $driver instanceof SoundDriver ? PersonVoice::for_order( (int) $draft['member_id'], $driver ) : array();
	}

	/**
	 * How many times longer than usual the service speaks, at least 1.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function slowness( array $draft ): float {
		return max( 1.0, 1 / ( self::voice_settings( $draft )['speed'] ?? 1.0 ) );
	}

	/**
	 * Voice of the avatar service: the one in the draft, else the stored one of the person.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function service_voice( array $draft ): string {
		return '' === $draft['service'] ? (string) ( Config::all()['voices'][ $draft['member_id'] ] ?? '' ) : $draft['service'];
	}

	/**
	 * File of the picture the video starts with, empty if there is none.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function picture( array $draft ): string {
		return Looks::picture( self::image( $draft ) );
	}

	/**
	 * The chosen picture, else the first one of the person.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function image( array $draft ): int {
		return $draft['picture'] ? $draft['picture'] : (int) ( Repository::member( $draft['member_id'] )->images[0] ?? 0 );
	}

	/**
	 * Highest price in millionths of a US dollar: a video of full length, and the speech if the
	 * service has to speak. A slow voice makes the video longer.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function highest( array $draft ): int {
		$here    = self::speaks_here( $draft );
		$speech  = $here ? 0.0 : mb_strlen( self::text( $draft ) ) * (float) Config::all()['usd_per_1000'] * 1000;
		$seconds = $here ? self::SECONDS : ceil( self::SECONDS * self::slowness( $draft ) );
		return (int) ceil( $seconds * Config::price( self::picked( $draft ), self::sized( $draft ) ) / 60 * 1000000 - 1e-6 ) + (int) ceil( $speech - 1e-6 );
	}

	/**
	 * The limit a cost would exceed, empty if it fits.
	 *
	 * @param int $micro Millionths of a US dollar.
	 */
	private static function over_limit( int $micro ): string {
		list( $limit, $spent ) = Limits::day( 0 );
		if ( $spent + $micro > $limit ) {
			return __( 'The daily limit of the avatar service would be exceeded.', 'autonewshost' );
		}
		$borrowed = Config::borrowed();
		$code     = $borrowed ? Gate::check( $borrowed, $micro / 1000000 ) : null;
		return null === $code ? '' : Gate::reason_text( $code, $borrowed );
	}

	/**
	 * Orders the test video. The same number again never orders a second one.
	 *
	 * @param Actor               $actor Who orders.
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input id (UUID) and usd (highest price that was shown).
	 * @return true|\WP_Error
	 */
	public static function order( Actor $actor, array $draft, array $input ) {
		$id = strtolower( NewsroomGuard::text( $input['id'] ?? '' ) );
		if ( ! wp_is_uuid( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This order has no valid number.', 'autonewshost' ) ) );
		}
		$old = self::state( $draft['id'] );
		if ( $old && $id === $old['order'] ) {
			return true;
		}
		if ( $old && self::RUNNING === $old['state'] ) {
			return NewsroomGuard::invalid( array( __( 'A test video is still being made. Wait until it is ready.', 'autonewshost' ) ) );
		}
		$price = self::price( $draft );
		if ( '' !== $price['refusal'] ) {
			return NewsroomGuard::invalid( array( $price['refusal'] ) );
		}
		if ( $price['usd'] > (float) NewsroomGuard::text( $input['usd'] ?? 0 ) + 1e-9 ) {
			return NewsroomGuard::invalid( array( __( 'The price has changed. Look at it again before you order.', 'autonewshost' ) ) );
		}
		$language = self::language( $draft );
		$label    = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
		$name     = trim( (string) ( $draft['fields']['name'] ?? '' ) );
		$here     = self::speaks_here( $draft );
		$settings = $here ? array() : self::voice_settings( $draft );
		$state    = array(
			'draft'    => $draft['id'],
			'order'    => $id,
			'state'    => self::RUNNING,
			'driver'   => Config::driver()->id(),
			'highest'  => self::highest( $draft ),
			'spent'    => 0,
			'since'    => time(),
			'tries'    => 0,
			'again'    => false,
			'error'    => '',
			'file'     => '',
			'made'     => self::made_from( $draft ),
			'language' => $language,
			'clip'     => Clip::create(
				array(
					'sentences'  => Text::sentences( self::text( $draft ) ),
					'language'   => $language,
					'model'      => self::picked( $draft ),
					'picture'    => self::picture( $draft ),
					'presenter'  => '' === $name ? 'Anchor' : $name,
					'voice'      => $draft['voice'],
					// Only what the shown price includes.
					'paid_voice' => $here ? '' : self::service_voice( $draft ),
					'title'      => 'Test',
					'overlay'    => $label['overlay'],
					'motion'     => $draft['motion'],
				)
				+ ( '' === self::sized( $draft ) ? array() : array( 'size' => self::sized( $draft ) ) )
				// The test is to hear this voice: this server does not stand in.
				+ ( $here ? array() : array(
					'local'    => false,
					'stand_in' => false,
				) )
				+ ( $settings ? array( 'voice_settings' => $settings ) : array() )
			),
		);
		if ( ! self::replace( $old, $state ) ) {
			return NewsroomGuard::invalid( array( __( 'A test video is still being made. Wait until it is ready.', 'autonewshost' ) ) );
		}
		self::remove_file( $old['file'] ?? '' );
		NewsroomGuard::log( $actor, 'newsroom', $draft['newsroom_id'], 'anchor_video_ordered', array( 'order' => $id ) );
		self::schedule( $draft['id'], 0 );
		return true;
	}

	/**
	 * Fetches a video again that is paid but could not be loaded. Free of charge.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return true|\WP_Error
	 */
	public static function again( array $draft ) {
		$old = self::state( $draft['id'] );
		if ( ! $old || self::FAILED !== $old['state'] || ! $old['again'] ) {
			return NewsroomGuard::invalid( array( __( 'There is no video to fetch.', 'autonewshost' ) ) );
		}
		$next                   = array(
			'state' => self::RUNNING,
			'since' => time(),
			'tries' => 0,
			'again' => false,
			'error' => '',
		) + $old;
		$next['clip']['misses'] = 0;
		self::replace( $old, $next );
		self::schedule( $draft['id'], 0 );
		return true;
	}

	/**
	 * State for the workspace; starts the background work again if it got lost.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array{order:string,state:string,error:string,again:bool,usd:float,via:array<string,string>,current:bool,refused:bool,unchanged:bool}|null
	 */
	public static function describe( array $draft ): ?array {
		$state = self::state( $draft['id'] );
		if ( ! $state ) {
			return null;
		}
		if ( self::RUNNING === $state['state'] ) {
			self::schedule( $draft['id'], 0 );
		}
		$current = self::made_from( $draft ) === $state['made'];
		$refused = ! empty( $state['refused'] );
		return array(
			'order'     => $state['order'],
			'state'     => $state['state'],
			'error'     => $state['error'],
			'again'     => $state['again'],
			'usd'       => ( $state['spent'] + (int) ( $state['sandbox_micro'] ?? 0 ) ) / 1000000,
			// How sound and video were ordered: speech/episode => mcp or queue.
			'via'       => $state['clip']['via'] ?? array(),
			// Whether it shows the draft as it is now.
			'current'   => $current,
			// Refused by a content check, and whether the next order would be the same.
			'refused'   => $refused,
			'unchanged' => $refused && $current && self::picked( $draft ) === ( $state['clip']['model'] ?? '' ) && self::sized( $draft ) === ( $state['clip']['size'] ?? '' ),
		);
	}

	/**
	 * Whether a video is being made for a draft.
	 *
	 * @param string $id Draft id.
	 */
	public static function running( string $id ): bool {
		return self::RUNNING === ( self::state( $id )['state'] ?? '' );
	}

	/**
	 * The finished video.
	 *
	 * @param string $id Draft id.
	 * @return array{type:string,data:string}|null `data` is base64; null if there is none.
	 */
	public static function video( string $id ): ?array {
		$file = self::path( self::state( $id )['file'] ?? '' );
		return '' === $file ? null : array(
			'type' => 'video/mp4',
			'data' => base64_encode( (string) file_get_contents( $file ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local video in a JSON answer.
		);
	}

	/**
	 * Removes the video of a draft. One that is being made is stopped by the next run.
	 *
	 * @param string $id Draft id.
	 */
	public static function forget( string $id ): void {
		$state = self::state( $id );
		if ( ! $state ) {
			return;
		}
		if ( self::RUNNING === $state['state'] ) {
			self::schedule( $id, 0 );
			return;
		}
		self::remove_file( $state['file'] );
		delete_option( self::PREFIX . $id );
	}

	// Background work.

	/**
	 * Cron callback: takes a video as far as it gets now. One run at a time, because a second
	 * one would take an order that is on its way for an interrupted one.
	 *
	 * @param mixed $id Draft id.
	 */
	public static function run( $id ): void {
		$id = is_string( $id ) ? $id : '';
		if ( ! self::state( $id ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::STALE ) ) {
			self::schedule( $id, 15 );
			return;
		}
		try {
			$wait = self::work( $id );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
		if ( $wait ) {
			self::schedule( $id, $wait );
		}
	}

	/**
	 * One step.
	 *
	 * @param string $id Draft id.
	 * @return int Seconds until the next one, 0 if it is finished.
	 */
	private static function work( string $id ): int {
		wp_cache_delete( self::PREFIX . $id, 'options' );
		$state = self::state( $id );
		if ( ! $state || self::RUNNING !== $state['state'] ) {
			return 0;
		}
		$driver = Config::drivers()[ $state['driver'] ] ?? null;
		$key    = Config::key();
		if ( ! Draft::get( $id ) ) {
			if ( ! empty( $state['sandbox'] ) ) {
				( new Sandbox() )->cancel( $state['sandbox']['handle'] );
			}
			if ( $driver instanceof SoundDriver ) {
				self::clip( $state, $driver, $key )->cancel( $state['clip'] );
			}
			Clip::clean( $state['clip'] );
			delete_option( self::PREFIX . $id );
			return 0;
		}
		// The video of the service is here and in the sandbox.
		if ( ! empty( $state['sandbox'] ) ) {
			return self::labelled( $state );
		}
		if ( ! $driver instanceof SoundDriver || '' === $key || Config::driver()?->id() !== $state['driver'] ) {
			return self::fail( $state, __( 'The avatar service was changed after the order.', 'autonewshost' ), true );
		}
		try {
			$status = self::clip( $state, $driver, $key )->poll( $state['clip'] );
			if ( Status::DONE === $status->state ) {
				return self::fetch( $state, $driver, $key );
			}
			if ( Status::FAILED === $status->state ) {
				return self::fail( $state, self::mask( $status->message, $key ), false );
			}
		} catch ( RenderLimit $limit ) {
			$status = null; // The speech of this server is busy.
		} catch ( \Throwable $error ) {
			if ( $error instanceof Refused || $error->getPrevious() instanceof Refused ) {
				return self::refused( $state, self::mask( $error->getMessage(), $key ) );
			}
			// Once the service works on it, a missing answer does not mean that there is no video.
			return self::fail( $state, self::mask( $error->getMessage(), $key ), Clip::FILMING === $state['clip']['step'] );
		}
		if ( $state['since'] < time() - self::PATIENCE ) {
			return self::fail( $state, __( 'The avatar service has not finished in time.', 'autonewshost' ), Clip::FILMING === $state['clip']['step'] );
		}
		return 10;
	}

	/**
	 * The piece with its limits. Costs and steps are written into $state and stored.
	 *
	 * @param array<string,mixed> $state  State; changed.
	 * @param SoundDriver         $driver Service.
	 * @param string              $key    Key.
	 */
	private static function clip( array &$state, SoundDriver $driver, string $key ): Clip {
		$host = new Host();
		return new Clip(
			$driver,
			$key,
			array(
				'usd_per_minute' => Config::price( (string) $state['clip']['model'], (string) ( $state['clip']['size'] ?? '' ) ),
				'usd_per_1000'   => (float) Config::all()['usd_per_1000'],
			),
			static function ( int $cost ) use ( &$state ): void {
				if ( $state['spent'] + $cost > $state['highest'] ) {
					throw new RenderException( esc_html__( 'It would cost more than the price shown. The text is too long or the price has gone up.', 'autonewshost' ) );
				}
				$over = self::over_limit( $cost );
				if ( '' !== $over ) {
					throw new RenderException( esc_html( $over ) );
				}
			},
			static function ( string $kind, int $cost ) use ( &$state ): void {
				$state['spent'] += $cost;
				Usage::add(
					AvatarRenderer::CALL,
					array(
						'purpose'    => self::PURPOSE,
						'connection' => AvatarRenderer::ID . ':' . $state['driver'],
						'cost_micro' => $cost,
						'currency'   => 'USD',
					)
				);
				$borrowed = Config::borrowed();
				if ( $borrowed ) {
					ConnectionUsage::record( $borrowed, $cost / 1000000 );
				}
				self::store( $state );
			},
			static function ( array $clip ) use ( &$state ): void {
				$state['clip'] = $clip;
				self::store( $state );
			},
			$host,
			new Process()
		);
	}

	/**
	 * Loads the finished video and puts the disclosure into it. It is paid, so this is tried again.
	 *
	 * @param array<string,mixed> $state  State.
	 * @param SoundDriver         $driver Service.
	 * @param string              $key    Key.
	 * @return int As work().
	 */
	private static function fetch( array $state, SoundDriver $driver, string $key ): int {
		$dir = get_temp_dir() . 'anh-anchor-' . wp_generate_password( 20, false );
		try {
			if ( ! wp_mkdir_p( $dir ) ) {
				throw new RenderException( 'The temporary folder cannot be created.' );
			}
			$driver->download( $state['clip']['order'], $key, $dir . '/in.mp4' );
			$sandbox = Editor::driver( new Host() );
			if ( $sandbox ) {
				$recorder = new Recorder();
				self::label( $dir, $state['language'], new RemoteHost(), $recorder );
				$state['sandbox'] = Editor::start( $sandbox, $recorder, 'out.mp4', 0, 0, 0, self::LABELLING, self::PURPOSE );
				// Shown with the price of the video; every run counts.
				$state['sandbox_micro'] = (int) ( $state['sandbox_micro'] ?? 0 ) + Editor::ceiling( $sandbox );
				$state['since']         = time();
				self::store( $state );
				return 10;
			}
			self::label( $dir, $state['language'], new Host(), new Process() );
			if ( ! is_file( $dir . '/out.mp4' ) ) {
				throw new RenderException( 'The AI disclosure cannot be put into the video.' );
			}
			$file = self::keep( $dir . '/out.mp4' );
		} catch ( RenderLimit $limit ) {
			// Another order or a limit of the sandbox; it is tried again until the time is over.
			return $state['since'] < time() - self::PATIENCE ? self::fail( $state, self::mask( $limit->getMessage(), $key ), true ) : 60;
		} catch ( Refused $refused ) {
			return self::refused( $state, self::mask( $refused->getMessage(), $key ) );
		} catch ( \Throwable $error ) {
			++$state['tries'];
			if ( $state['tries'] >= self::TRIES ) {
				return self::fail( $state, self::mask( $error->getMessage(), $key ), true );
			}
			self::store( $state );
			return 10;
		} finally {
			array_map( 'wp_delete_file', (array) glob( $dir . '/*' ) );
			if ( is_dir( $dir ) ) {
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- own temporary folder.
			}
		}
		$state['state'] = self::DONE;
		$state['file']  = $file;
		self::store( $state );
		return 0;
	}

	/**
	 * Follows the order in the sandbox and takes the video if it carries the disclosure.
	 *
	 * @param array<string,mixed> $state State.
	 * @return int As work().
	 */
	private static function labelled( array $state ): int {
		$sandbox = new Sandbox();
		$handle  = $state['sandbox']['handle'];
		$status  = $sandbox->state( $handle );
		if ( Status::DONE !== $status->state && Status::FAILED !== $status->state ) {
			if ( $state['since'] < time() - self::PATIENCE ) {
				$sandbox->cancel( $handle );
				unset( $state['sandbox'] );
				return self::fail( $state, __( 'The sandbox has not finished in time.', 'autonewshost' ), true );
			}
			return 10;
		}
		$error = $status->message;
		$dir   = get_temp_dir() . 'anh-anchor-' . wp_generate_password( 20, false );
		$zip   = '';
		try {
			if ( Status::DONE === $status->state ) {
				if ( ! wp_mkdir_p( $dir ) ) {
					throw new RenderException( 'The temporary folder cannot be created.' );
				}
				$label = Label::for( Label::KIND_EPISODE, array( 'language' => $state['language'] ) );
				$zip   = $sandbox->fetch( $handle );
				Proof::video( $zip, $state['sandbox']['plan'], $label['overlay'], $label['description'], $dir . '/out.mp4' );
				$state['file']  = self::keep( $dir . '/out.mp4' );
				$state['state'] = self::DONE;
			}
		} catch ( \Throwable $failed ) {
			$error = $failed->getMessage();
		} finally {
			array_map( 'wp_delete_file', array_filter( array( $zip, $dir . '/out.mp4' ), 'is_file' ) );
			if ( is_dir( $dir ) ) {
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- own temporary folder.
			}
		}
		$sandbox->close( $handle );
		unset( $state['sandbox'] );
		if ( self::DONE !== $state['state'] ) {
			// Fetching again labels again; nothing is ordered twice at the avatar service.
			return self::fail( $state, $error, true );
		}
		self::store( $state );
		return 0;
	}

	/**
	 * Moves a labelled video into the folder for test videos.
	 *
	 * @param string $path File.
	 * @return string Its name there.
	 * @throws RenderException If it cannot be stored.
	 */
	private static function keep( string $path ): string {
		$file = strtolower( wp_generate_password( 40, false ) ) . '.mp4';
		if ( ! copy( $path, self::folder() . $file ) ) {
			throw new RenderException( 'The video cannot be stored.' );
		}
		return $file;
	}

	/**
	 * Burns the AI disclosure into in.mp4 and writes out.mp4, as for episodes. Without the
	 * disclosure there is no video.
	 *
	 * @param string  $dir      Folder.
	 * @param string  $language Language code.
	 * @param Host    $host     Programs.
	 * @param Process $process  Starts programs, or notes the call for the sandbox.
	 * @throws RenderException If it cannot be done.
	 */
	private static function label( string $dir, string $language, Host $host, Process $process ): void {
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
		$font  = $host->font();
		if ( '' === $label['overlay'] || '' === $font || ! copy( $font, $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The AI disclosure cannot be put into the video.' );
		}
		file_put_contents( $dir . '/overlay.txt', $label['overlay'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own temporary folder.
		$metadata = array();
		foreach ( $label['metadata'] + array( 'comment' => $label['description'] ) as $name => $value ) {
			array_push( $metadata, '-metadata', $name . '=' . $value );
		}
		$process->run(
			array_merge(
				// Only a local MP4 is read, so a file from outside cannot name other files or addresses.
				array( $host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-f', 'mov', '-i', 'in.mp4' ),
				array( '-vf', Composer::READABLE . ',drawtext=fontfile=font.ttf:expansion=none:textfile=overlay.txt:fontcolor=white:fontsize=h/28:box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-h/30:y=h-text_h-h/30,format=yuv420p' ),
				array( '-map', '0:v:0', '-map', '0:a:0', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart+use_metadata_tags' ),
				$metadata,
				array( 'out.mp4' )
			),
			300,
			$dir
		);
	}

	/**
	 * Ends with an error.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $error Text without the key.
	 * @param bool                $again Whether the paid video can still be fetched.
	 * @return int Always 0.
	 */
	private static function fail( array $state, string $error, bool $again ): int {
		Clip::clean( $state['clip'] );
		$state['state'] = self::FAILED;
		$state['error'] = $error;
		$state['again'] = $again && Clip::FILMING === $state['clip']['step'];
		self::store( $state );
		return 0;
	}

	/**
	 * A content check has refused the order: it ends at once and is not fetched again.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $error Text without the key.
	 * @return int Always 0.
	 */
	private static function refused( array $state, string $error ): int {
		return self::fail( array( 'refused' => true ) + $state, $error, false );
	}

	// Storing.

	/**
	 * What a video depends on, to tell whether it still fits the draft.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function made_from( array $draft ): string {
		$parts = array( self::image( $draft ), $draft['motion'], $draft['voice'], self::service_voice( $draft ), self::text( $draft ) );
		$voice = array_filter( array( self::voice_settings( $draft ) ) );
		return md5( (string) wp_json_encode( $voice ? array( ...$parts, $voice ) : $parts ) );
	}

	/**
	 * Stored state.
	 *
	 * @param string $id Draft id.
	 * @return array<string,mixed>|null
	 */
	private static function state( string $id ): ?array {
		$state = wp_is_uuid( $id ) ? get_option( self::PREFIX . $id ) : null;
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Stores a state, from the run that holds the lock.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function store( array $state ): void {
		update_option( self::PREFIX . $state['draft'], $state, false );
	}

	/**
	 * Puts a new state in the place of an old one, unless another request was faster.
	 *
	 * @param array<string,mixed>|null $old  State as read, null if there was none.
	 * @param array<string,mixed>      $next New state.
	 */
	private static function replace( ?array $old, array $next ): bool {
		global $wpdb;
		$name = self::PREFIX . $next['draft'];
		if ( ! $old ) {
			return add_option( $name, $next, '', false );
		}
		$done = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => maybe_serialize( $next ) ),
			array(
				'option_name'  => $name,
				'option_value' => maybe_serialize( $old ),
			)
		);
		wp_cache_delete( $name, 'options' );
		return (bool) $done;
	}

	/**
	 * Plans the next background step.
	 *
	 * @param string $id    Draft id.
	 * @param int    $delay Seconds.
	 */
	private static function schedule( string $id, int $delay ): void {
		if ( ! wp_next_scheduled( self::HOOK, array( $id ) ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK, array( $id ) );
		}
	}

	/**
	 * The folder for test videos, with a slash at the end, closed to visitors.
	 */
	private static function folder(): string {
		$dir = wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER . '/';
		wp_mkdir_p( $dir );
		foreach ( array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		) as $name => $content ) {
			if ( ! is_file( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- fixed text into an own folder.
			}
		}
		return $dir;
	}

	/**
	 * Path of a stored video, empty if it is not there.
	 *
	 * @param string $file File name.
	 */
	private static function path( string $file ): string {
		$path = wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER . '/' . basename( $file );
		return '' !== $file && is_file( $path ) ? $path : '';
	}

	/**
	 * Removes a stored video.
	 *
	 * @param string $file File name.
	 */
	private static function remove_file( string $file ): void {
		$path = self::path( $file );
		if ( '' !== $path ) {
			wp_delete_file( $path );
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

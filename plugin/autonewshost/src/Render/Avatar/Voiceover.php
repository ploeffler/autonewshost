<?php
/**
 * The finished sound of an episode from the avatar service, for the ways that build the picture
 * themselves.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Data\Log;
use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Wav;
use Autonewshost\Staff\Speaker;
use Autonewshost\Style\Store;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local files.

/**
 * One WAV file for each block of the script. It is used by the renderer on this server and by
 * OpenHands, which get the files and never a key.
 *
 * The whole episode has one kind of speech: if the service gives no sound for one block, Piper
 * speaks all of them, and the episode says why. Every order leaves once. A sound that was paid is
 * kept under its words and voice and is used again, also by the other renderer. An order nobody
 * knows the end of counts as paid and is never sent again.
 */
final class Voiceover {

	public const NONE    = 'none';    // The service is not used: Piper speaks, as before.
	public const PIPER   = 'piper';   // It should speak and cannot: Piper does, with a note.
	public const WAITING = 'waiting'; // Call again.
	public const READY   = 'ready';

	public const LOG = 'render_piper';

	private const PREFIX = 'anh_ep_voice_';
	private const MISSES = 10;

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host = new Host(), private readonly Process $process = new Process() ) {}

	/**
	 * Whether the service can speak: switched on, with key, limit and the price of the speech.
	 */
	public static function ready(): bool {
		return '' === Config::missing() && Config::driver() instanceof SoundDriver && (float) Config::all()['usd_per_1000'] > 0;
	}

	/**
	 * The voice of the service chosen for a person, empty if there is none it has.
	 *
	 * @param int $id Staff id.
	 */
	public static function voice_of( int $id ): string {
		$driver = Config::driver();
		$voice  = (string) ( Config::all()['voices'][ $id ] ?? '' );
		return $driver instanceof SoundDriver && isset( $driver->speech()['voices'][ $voice ] ) ? $voice : '';
	}

	/**
	 * Name of the voice of the station as the service offers it, empty if the style has none
	 * or the service cannot speak it.
	 */
	public static function station_voice_name(): string {
		$driver = Config::driver();
		$voice  = (string) Store::active()['voice'];
		return self::ready() && $driver instanceof SoundDriver ? (string) ( $driver->speech()['voices'][ $voice ] ?? '' ) : '';
	}

	/**
	 * Takes the sound of a job as far as it gets now.
	 *
	 * @param array<string,mixed> $job job.json with "show_id".
	 * @return array{state:string,reason:string,files:array<int,string>} files: path by position of the block.
	 */
	public function of( array $job ): array {
		// A newsroom that lets Piper speak never orders speech, not even after an error (issue #563, part B).
		if ( Sound::SERVER === Sound::for_show( (int) ( $job['show_id'] ?? 0 ) ) ) {
			self::note( (int) ( $job['episode_id'] ?? 0 ), __( 'The newsroom lets Piper speak: no speech is ordered.', 'autonewshost' ) );
			return self::answer( self::NONE );
		}
		$driver = Config::driver();
		if ( ! Config::all()['enabled'] || ! $driver instanceof SoundDriver ) {
			return self::answer( self::NONE );
		}
		$episode = (int) ( $job['episode_id'] ?? 0 );
		$name    = self::PREFIX . ( $episode ? $episode : 'j' . (int) ( $job['job_id'] ?? 0 ) );
		$state   = (array) get_option( $name, array() ) + array(
			'for'    => '',
			'gone'   => '',
			'folder' => Folder::name(),
			'items'  => array(),
		);
		$once    = (int) ( $job['job_id'] ?? 0 ) . ':' . (string) ( $job['script_hash'] ?? '' );
		if ( $state['for'] !== $once ) {
			$state['for']  = $once;
			$state['gone'] = '';
		}
		if ( '' !== $state['gone'] ) {
			self::note( $episode, $state['gone'] );
			return self::answer( self::PIPER, $state['gone'] );
		}
		$give_up = static function ( string $reason ) use ( &$state, $name, $episode ): array {
			$state['gone'] = mb_substr( sanitize_text_field( $reason ), 0, 300 );
			update_option( $name, $state, false );
			self::note( $episode, $state['gone'] );
			return self::answer( self::PIPER, $state['gone'] );
		};
		if ( ! self::ready() ) {
			$missing = Config::missing();
			return $give_up( '' === $missing ? 'The price of the speech is missing.' : $missing );
		}

		$wanted = array();
		$blocks = array();
		$people = array_merge( array( (array) ( $job['presenter'] ?? array() ) ), array_values( (array) ( $job['co_presenters'] ?? array() ) ) );
		foreach ( (array) ( $job['segments'] ?? array() ) as $position => $segment ) {
			$text = trim( (string) ( $segment['text'] ?? '' ) );
			if ( '' === $text ) {
				continue;
			}
			$number  = (int) ( $segment['presenter'] ?? 0 );
			$station = (string) ( $segment['station_voice'] ?? '' );
			if ( '' !== $station ) {
				if ( ! isset( $driver->speech()['voices'][ $station ] ) ) {
					return $give_up( 'The service does not have the voice of the station.' );
				}
				$voice    = $station;
				$settings = array();
			} else {
				$person = self::person( $job, $people, $number );
				$voice  = self::voice_of( $person );
				if ( '' === $voice ) {
					return $give_up( 'No voice of the avatar service is chosen for ' . (string) ( $people[ $number ]['name'] ?? 'the presenter' ) . '.' );
				}
				$settings = PersonVoice::for_order( $person, $driver );
			}
			$hash                = sha1( $voice . '|' . wp_json_encode( $settings ) . '|' . $job['language'] . '|' . $text );
			$wanted[ $hash ]     = array(
				'text'     => $text,
				'voice'    => $voice,
				'settings' => $settings,
			);
			$blocks[ $position ] = $hash;
		}
		if ( ! $wanted ) {
			return self::answer( self::NONE );
		}
		try {
			$dir = Folder::path( $state['folder'] );
		} catch ( RenderException $error ) {
			return $give_up( $error->getMessage() );
		}

		$show  = (int) ( $job['show_id'] ?? 0 );
		$key   = Config::key();
		$price = (float) Config::all()['usd_per_1000'];
		$cost  = static fn( string $text ): int => (int) ceil( mb_strlen( $text ) * $price * 1000 - 1e-6 );
		$new   = array();
		$sum   = 0;
		foreach ( $wanted as $hash => $order ) {
			$item = $state['items'][ $hash ] ?? null;
			if ( $item && 'asking' === $item['step'] ) {
				// Interrupted: nobody knows whether the service has it.
				self::count( $job, $cost( $order['text'] ) );
				$state['items'][ $hash ] = array( 'step' => 'lost' );
				$item                    = $state['items'][ $hash ];
			}
			if ( $item && 'lost' === $item['step'] ) {
				return $give_up( 'It is not clear whether the service took an order of the speech. It counts as paid and is not repeated.' );
			}
			if ( ! $item || ( 'done' === $item['step'] && ! is_file( $dir . '/' . $item['file'] ) ) ) {
				$new[ $hash ] = $order;
				$sum         += $cost( $order['text'] );
			}
		}
		if ( $new ) {
			try {
				Limits::check( $sum, $show, count( $new ) );
			} catch ( RenderException $error ) {
				return $give_up( html_entity_decode( $error->getMessage(), ENT_QUOTES ) );
			}
		}
		foreach ( $new as $hash => $order ) {
			$state['items'][ $hash ] = array( 'step' => 'asking' );
			update_option( $name, $state, false );
			try {
				$id = $order['settings'] && $driver instanceof Expressive
					? $driver->speak_as( $order['text'], (string) $job['language'], $order['voice'], $order['settings'], $key )
					: $driver->speak( $order['text'], (string) $job['language'], $order['voice'], $key );
			} catch ( Rejected $error ) {
				unset( $state['items'][ $hash ] );
				return $give_up( AvatarRenderer::mask( $error->getMessage(), $key ) );
			} catch ( \Throwable $error ) {
				self::count( $job, $cost( $order['text'] ) );
				$state['items'][ $hash ] = array( 'step' => 'lost' );
				return $give_up( 'It is not clear whether the service took an order of the speech. It counts as paid and is not repeated. ' . AvatarRenderer::mask( $error->getMessage(), $key ) );
			}
			self::count( $job, $cost( $order['text'] ) );
			$state['items'][ $hash ] = '' === $id ? array( 'step' => 'lost' ) : array(
				'step'   => 'ordered',
				'order'  => $id,
				'misses' => 0,
			);
			update_option( $name, $state, false );
		}

		$files   = array();
		$pending = false;
		foreach ( $blocks as $position => $hash ) {
			$item = $state['items'][ $hash ];
			if ( 'lost' === $item['step'] ) {
				return $give_up( 'The service returned no id for the speech.' );
			}
			if ( 'ordered' === $item['step'] ) {
				try {
					$status = $driver->poll( $item['order'], $key );
					if ( Status::FAILED === $status->state ) {
						unset( $state['items'][ $hash ] );
						return $give_up( 'The speech has failed. ' . AvatarRenderer::mask( $status->message, $key ) );
					}
					if ( Status::DONE !== $status->state ) {
						$pending = true;
						continue;
					}
					$raw = $dir . '/' . $hash . '.in.mp3';
					$driver->download( $item['order'], $key, $raw );
					if ( $driver instanceof Gratis && $driver->was_free( $item['order'] ) ) {
						self::count( $job, -$cost( $wanted[ $hash ]['text'] ) );
					}
					self::to_wav( $raw, $dir . '/' . $hash . '.wav', $driver instanceof PcmSpeech, $this->host, $this->process );
					wp_delete_file( $raw );
					$item = array(
						'step' => 'done',
						'file' => $hash . '.wav',
					);
				} catch ( Refused $refused ) {
					// The item stays on order, so it is not ordered again.
					return $give_up( $refused->getMessage() . ' ' . Refused::cost() );
				} catch ( \Throwable $error ) {
					// It is paid, so fetching it is tried again.
					++$state['items'][ $hash ]['misses'];
					if ( $state['items'][ $hash ]['misses'] >= self::MISSES ) {
						return $give_up( 'The speech cannot be fetched. ' . AvatarRenderer::mask( $error->getMessage(), $key ) );
					}
					$pending = true;
					continue;
				}
				$state['items'][ $hash ] = $item;
			}
			$files[ $position ] = $dir . '/' . $item['file'];
		}
		update_option( $name, $state, false );
		return $pending ? self::answer( self::WAITING ) : array(
			'state'  => self::READY,
			'reason' => '',
			'files'  => $files,
		);
	}

	/**
	 * Puts the sound files next to job.json: each block gets "audio", the name of its file.
	 *
	 * @param array<string,mixed>                       $data  job.json.
	 * @param array<int,array{name:string,path:string}> $media Files that go with it so far.
	 * @param array<int,string>                         $files Result of of().
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Both.
	 */
	public static function attach( array $data, array $media, array $files ): array {
		foreach ( $files as $position => $path ) {
			$name                                   = sprintf( 'speech-%03d.wav', $position );
			$data['segments'][ $position ]['audio'] = $name;
			$media[]                                = array(
				'name' => $name,
				'path' => $path,
			);
		}
		return array( $data, $media );
	}

	/**
	 * Notes at the episode that Piper speaks instead of the service, once.
	 *
	 * @param int    $episode_id Episode, 0 for a clip without one.
	 * @param string $reason     Why.
	 */
	public static function note( int $episode_id, string $reason ): void {
		if ( ! $episode_id || '' !== (string) ( State::read( $episode_id )['piper'] ?? '' ) ) {
			return;
		}
		$reason = mb_substr( sanitize_text_field( $reason ), 0, 300 );
		State::update( $episode_id, array( 'piper' => $reason ) );
		Log::add( 'episode', $episode_id, self::LOG, Log::VIRTUAL, 0, array( 'reason' => $reason ) );
	}

	/**
	 * Makes a WAV file from what a service delivered.
	 *
	 * @param string  $source  File of the service.
	 * @param string  $target  WAV to write.
	 * @param bool    $pcm     Whether PCM was ordered (PcmSpeech).
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 * @throws RenderException If that fails.
	 */
	public static function to_wav( string $source, string $target, bool $pcm, Host $host, Process $process ): void {
		$head = (string) file_get_contents( $source, false, null, 0, 4 );
		if ( 'RIFF' === $head ) {
			Wav::info( $source );
			if ( ! copy( $source, $target ) ) {
				throw new RenderException( 'The sound cannot be stored.' );
			}
		} elseif ( $pcm && ! str_starts_with( $head, 'ID3' ) ) {
			Wav::from_pcm( $source, $target, PcmSpeech::RATE );
		} else {
			$dir = dirname( $source );
			$process->run(
				array( $host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-f', 'mp3', '-i', basename( $source ), '-vn', '-ac', '1', '-ar', (string) PcmSpeech::RATE, '-c:a', 'pcm_s16le', basename( $source ) . '.out.wav' ),
				300,
				$dir
			);
			if ( ! rename( $source . '.out.wav', $target ) ) {
				throw new RenderException( 'The sound cannot be stored.' );
			}
		}
		Wav::info( $target );
	}

	/**
	 * Staff id of a speaker, 0 if unknown.
	 *
	 * @param array<string,mixed>            $job    job.json.
	 * @param array<int,array<string,mixed>> $people Who speaks.
	 * @param int                            $number Position.
	 */
	private static function person( array $job, array $people, int $number ): int {
		$stored = Speaker::stored( (int) ( $job['episode_id'] ?? 0 ) );
		$ids    = array_keys( (array) ( $stored['speakers'] ?? array() ) );
		$id     = (int) ( $ids[ $number ] ?? ( count( $people ) < 2 ? $stored['id'] ?? 0 : 0 ) );
		if ( $id ) {
			return $id;
		}
		// A clip of a single story has no episode; its presenter is found by name.
		$show = (int) ( $job['show_id'] ?? 0 );
		$room = $show ? (int) ( \Autonewshost\Show\Template::get( $show )['newsroom_id'] ?? 0 ) : 0;
		foreach ( $room ? Repository::staff( $room, Roles::PRESENTER ) : array() as $member ) {
			if ( (string) ( $people[ $number ]['name'] ?? '' ) === $member->name ) {
				return $member->id;
			}
		}
		return 0;
	}

	/**
	 * Counts an order in the limits, or takes back one that was free.
	 *
	 * @param array<string,mixed> $job  job.json.
	 * @param int                 $cost Millionths of a US dollar.
	 */
	private static function count( array $job, int $cost ): void {
		$show = (int) ( $job['show_id'] ?? 0 );
		if ( $cost < 0 ) {
			Limits::release( -$cost, $show );
			return;
		}
		Usage::add(
			AvatarRenderer::CALL,
			array(
				'purpose'    => 'speech',
				'connection' => AvatarRenderer::ID . ':' . Config::driver()?->id(),
				'cost_micro' => $cost,
				'currency'   => 'USD',
				'show_id'    => $show,
				'episode_id' => (int) ( $job['episode_id'] ?? 0 ),
				'job_id'     => (int) ( $job['job_id'] ?? 0 ),
			)
		);
		$borrowed = Config::borrowed();
		if ( $borrowed ) {
			ConnectionUsage::record( $borrowed, $cost / 1000000 );
		}
	}

	/**
	 * A result without files.
	 *
	 * @param string $state  State.
	 * @param string $reason Why.
	 * @return array{state:string,reason:string,files:array<int,string>}
	 */
	private static function answer( string $state, string $reason = '' ): array {
		return array(
			'state'  => $state,
			'reason' => $reason,
			'files'  => array(),
		);
	}
}

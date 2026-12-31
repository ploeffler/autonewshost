<?php
/**
 * Renderer on this server.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\ShowsVideos;
use Autonewshost\Render\Core\Status;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * submit() only writes the job down. Every poll() speaks further sentences for a short
 * time and, when all are there, builds the file, so a long episode needs no long request.
 * Both run only in the background run of the render core, never in a page view.
 *
 * With ffmpeg, x264, drawtext and a font the result is a video with a still picture,
 * otherwise audio (MP3, or WAV without ffmpeg). The subtitles are a VTT file.
 *
 * A set up avatar service speaks each block (Avatar\Voiceover) before anything is built; Piper
 * stands in if it cannot.
 *
 * Of the studio it takes colours, station name, logo, background, jingle, the place of
 * the subtitles and, in a video, intro and outro. It draws neither presenter nor
 * sources, so the history of the episode says who is not in the picture (Avatar\Looks::note()).
 * A file that cannot be used is left out. Own videos of the script are different:
 * if one of them fails, the attempt fails.
 *
 * Where PHP may start programs and the render scripts of worker/ are installed, the job runs
 * through them once instead (Scripts); their failure is no end, the way above then takes over.
 */
final class LocalRenderer implements ShowsVideos {

	public const ID = 'local';

	private const SENTENCE_TIMEOUT = 120;

	private readonly Host $host;
	private readonly Speech $speech;
	private readonly Workspace $work;
	private readonly Composer $composer;
	private readonly Scripts $scripts;

	/**
	 * Constructor.
	 *
	 * @param Host|null    $host    Programs.
	 * @param Process|null $process Starts programs.
	 * @param Speech|null  $speech  Speech output, default Piper.
	 * @param Scripts|null $scripts Render scripts, default the ones of this installation.
	 */
	public function __construct( ?Host $host = null, ?Process $process = null, ?Speech $speech = null, ?Scripts $scripts = null ) {
		$process    = $process ?? new Process();
		$this->host = $host ?? new Host( $process );
		/**
		 * Filters the speech output of the renderer on this server.
		 *
		 * @param Speech $speech Default: Piper.
		 */
		$filtered       = $speech ?? apply_filters( 'anh_local_speech', new PiperSpeech( $this->host, $process ) );
		$this->speech   = $filtered instanceof Speech ? $filtered : new PiperSpeech( $this->host, $process );
		$this->work     = new Workspace();
		$this->composer = new Composer( $this->host, $process );
		$this->scripts  = $scripts ?? Scripts::locate( $process, $this->host );
	}

	public function id(): string {
		return self::ID;
	}

	public function available(): Availability {
		$reason = $this->speech->unavailable_reason();
		if ( '' !== $reason && ! Voiceover::ready() ) {
			return new Availability( false, $reason, array() );
		}
		$formats = $this->host->features()['video'] ? array( Availability::VIDEO, Availability::AUDIO ) : array( Availability::AUDIO );
		return new Availability( true, '', $formats );
	}

	public function refuses_videos( array $videos ): string {
		$waiting = array_filter( $videos, static fn( array $video ): bool => OwnVideo::WAIT === $video['missing'] );
		return $waiting && ! $this->reads_videos() ? 'this server has no FFmpeg that could read own videos' : '';
	}

	/**
	 * Whether ffmpeg can take anything from a video here.
	 */
	private function reads_videos(): bool {
		return in_array( true, $this->host->features(), true );
	}

	public function submit( RenderJob $job ): string {
		$root = $this->work->root();
		if ( ! wp_mkdir_p( $root ) || ! $this->host->has_space( $root ) ) {
			throw new RenderException( 'There is not enough space in the temporary folder.' );
		}
		// The show tells to which newsroom an own video has to belong.
		return $this->work->create( array( 'show_id' => $job->show_id ) + $job->to_array() );
	}

	public function poll( string $remote ): Status {
		$dir = $this->work->dir( $remote );
		if ( '' === $dir ) {
			return new Status( Status::FAILED, 0, 'The working files are gone.' );
		}
		if ( is_file( $dir . '/done.json' ) ) {
			return new Status( Status::DONE, 100 );
		}
		touch( $dir );
		$job = $this->work->job( $dir );
		// Once Piper has begun, the episode stays with it.
		if ( ! is_file( $dir . '/speech-00000.wav' ) ) {
			$voice = ( new Voiceover( $this->host ) )->of( $job );
			if ( Voiceover::WAITING === $voice['state'] ) {
				return new Status( Status::RUNNING, 1, 'speaking' );
			}
			foreach ( $voice['files'] as $segment => $file ) {
				$job['segments'][ $segment ]['audio'] = $file;
			}
		}
		// The render scripts get one attempt; whatever happens, the way of this server goes on below.
		$by_scripts = $this->through_scripts( $dir, $job );
		if ( $by_scripts instanceof Status ) {
			return $by_scripts;
		}
		$sentences = $this->sentences( $job );
		if ( ! $sentences ) {
			return new Status( Status::FAILED, 0, 'There is nothing to speak.' );
		}

		$budget = $this->budget();
		$mixing = $this->compose_timeout();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( $budget + self::SENTENCE_TIMEOUT + 8 * $mixing ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
		}
		$end    = microtime( true ) + $budget;
		$parts  = array();
		$groups = array();
		$new    = 0;
		foreach ( $this->units( $job ) as $number => $unit ) {
			$groups[] = $unit['sentences'];
			if ( '' !== $unit['audio'] ) {
				$parts[] = $unit['audio'];
				continue;
			}
			$sentence = $unit['sentences'][0];
			$part     = sprintf( '%s/speech-%05d.wav', $dir, $number );
			if ( ! is_file( $part ) ) {
				// At least one sentence per run, or it would never end.
				if ( $new && microtime( true ) >= $end ) {
					return new Status( Status::RUNNING, (int) ( 80 * $number / count( $sentences ) ), 'speaking' );
				}
				$this->speech->synthesize( $sentence, (string) ( $job['language'] ?? 'de' ), (string) ( $job['presenter']['voice'] ?? '' ), $part . '.tmp.wav', self::SENTENCE_TIMEOUT );
				// Only a complete file gets the final name.
				Wav::info( $part . '.tmp.wav' );
				rename( $part . '.tmp.wav', $part );
				++$new;
			}
			$parts[] = $part;
		}

		$videos = $this->videos( $job );
		foreach ( $videos['shown'] as $segment => $video ) {
			$name = 'own-' . $segment;
			if ( ! is_file( $dir . '/' . $name . '.json' ) ) {
				if ( $new && microtime( true ) >= $end ) {
					return new Status( Status::RUNNING, 85, 'videos' );
				}
				$this->excerpt( $dir, $job, $video, $name, $parts, $mixing );
				++$new;
			}
		}

		$this->compose( $dir, $job, $sentences, $parts, $groups, $mixing, $videos );
		return new Status( Status::DONE, 100 );
	}

	public function fetch( string $remote ): Result {
		$dir  = $this->work->dir( $remote );
		$done = '' === $dir || ! is_file( $dir . '/done.json' ) ? null : json_decode( (string) file_get_contents( $dir . '/done.json' ), true );
		$file = basename( (string) ( $done['file'] ?? '' ) );
		if ( '' === $file || ! is_file( $dir . '/' . $file ) ) {
			throw new RenderException( 'The result is gone.' );
		}
		// The core deletes what it gets; the original stays in case storing has to be repeated.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$copy = wp_tempnam( $file );
		if ( ! copy( $dir . '/' . $file, $copy ) ) {
			wp_delete_file( $copy );
			throw new RenderException( 'The result cannot be copied.' );
		}
		return Result::file(
			$copy,
			$file,
			(string) file_get_contents( $dir . '/subtitles.vtt' ),
			(array) ( $this->work->job( $dir )['disclosure'] ?? array() ),
			(array) ( $done['videos'] ?? array() )
		);
	}

	public function cancel( string $remote ): void {
		$this->work->remove( $remote );
	}

	/**
	 * Renders the job through the render scripts of worker/ once, when this server may start them.
	 *
	 * @param string              $dir Folder.
	 * @param array<string,mixed> $job job.json.
	 * @return Status|null Done, or null to go on with the speech of this server.
	 */
	private function through_scripts( string $dir, array $job ): ?Status {
		if ( is_file( $dir . '/scripts.json' ) ) {
			return null;
		}
		$reason = $this->scripts->usable();
		if ( '' === $reason ) {
			$timeout = $this->compose_timeout();
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( $timeout + self::SENTENCE_TIMEOUT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
			}
			try {
				$made = $this->scripts->render( $dir, $job, $timeout );
				$said = (array) $made['videos'];
				file_put_contents( $dir . '/done.json', (string) wp_json_encode( array( 'file' => $made['file'] ) + ( $said ? array( 'videos' => $said ) : array() ) ) );
				return new Status( Status::DONE, 100 );
			} catch ( RenderException $error ) {
				$reason = $error->getMessage();
			}
		}
		// Decided once per job, so that the speech below does not wait for the scripts again and again.
		file_put_contents( $dir . '/scripts.json', (string) wp_json_encode( array( 'left_out' => $reason ) ) );
		// The way below draws no presenter: the history of the episode says who is not in the picture.
		Looks::note( (int) ( $job['episode_id'] ?? 0 ), Looks::hidden( $job, false ) );
		return null;
	}

	/**
	 * All sentences of the script in order.
	 *
	 * @param array<string,mixed> $job job.json.
	 * @return string[]
	 */
	private function sentences( array $job ): array {
		$all = array();
		foreach ( (array) ( $job['segments'] ?? array() ) as $segment ) {
			array_push( $all, ...Text::sentences( (string) ( $segment['text'] ?? '' ) ) );
		}
		return $all;
	}

	/**
	 * What is spoken in one piece: a sentence, or a whole block with the sound of the service.
	 *
	 * @param array<string,mixed> $job job.json, blocks with "audio": path of their sound.
	 * @return array<int,array{sentences:string[],audio:string}>
	 */
	private function units( array $job ): array {
		$units = array();
		foreach ( (array) ( $job['segments'] ?? array() ) as $segment ) {
			$sentences = Text::sentences( (string) ( $segment['text'] ?? '' ) );
			$audio     = (string) ( $segment['audio'] ?? '' );
			if ( '' !== $audio && $sentences ) {
				$units[] = array(
					'sentences' => $sentences,
					'audio'     => $audio,
				);
				continue;
			}
			foreach ( $sentences as $sentence ) {
				$units[] = array(
					'sentences' => array( $sentence ),
					'audio'     => '',
				);
			}
		}
		return $units;
	}

	/**
	 * The own videos of the script that get into the media, and what the result says about the
	 * others: without a picture only sound counts, and without ffmpeg nothing can be read.
	 *
	 * @param array<string,mixed> $job job.json.
	 * @return array{shown:array<int,array<string,mixed>>,left_out:array<int,array<string,mixed>>} By position of the block.
	 */
	private function videos( array $job ): array {
		$videos  = array(
			'shown'    => array(),
			'left_out' => array(),
		);
		$picture = $this->makes_video( $job );
		foreach ( (array) ( $job['segments'] ?? array() ) as $segment => $block ) {
			if ( empty( $block['video'] ) ) {
				continue;
			}
			if ( ! $picture && ! $block['video']['sound'] ) {
				$videos['left_out'][ $segment ] = OwnVideos::left_out( $segment, OwnVideos::SILENT );
			} elseif ( ! $this->reads_videos() ) {
				$videos['left_out'][ $segment ] = OwnVideos::left_out( $segment, OwnVideos::NO_FFMPEG );
			} else {
				$videos['shown'][ $segment ] = $block['video'];
			}
		}
		return $videos;
	}

	/**
	 * Whether a job becomes a video here.
	 *
	 * @param array<string,mixed> $job job.json.
	 */
	private function makes_video( array $job ): bool {
		return Availability::VIDEO === ( $job['format'] ?? '' ) && $this->host->features()['video'];
	}

	/**
	 * Prepares the excerpt of one own video.
	 *
	 * @param string              $dir     Folder.
	 * @param array<string,mixed> $job     job.json.
	 * @param array<string,mixed> $video   Settings, see OwnVideos::data().
	 * @param string              $name    Name without ending in $dir.
	 * @param string[]            $parts   WAV files of the speech.
	 * @param int                 $timeout Seconds for ffmpeg.
	 */
	private function excerpt( string $dir, array $job, array $video, string $name, array $parts, int $timeout ): void {
		if ( ! is_file( $dir . '/speech.json' ) ) {
			Wav::join( $parts, $dir . '/speech.wav' );
			file_put_contents( $dir . '/speech.json', (string) wp_json_encode( $this->composer->speech_loudness( $dir, 'speech.wav', $timeout ) ) );
			wp_delete_file( $dir . '/speech.wav' );
		}
		$this->composer->excerpt(
			$dir,
			OwnVideos::file( $video, (int) ( $job['show_id'] ?? 0 ) )['path'],
			$video,
			$name,
			$this->makes_video( $job ) ? array( 1280, 720 ) : null,
			(string) ( $job['disclosure']['overlay'] ?? '' ),
			2,
			(float) json_decode( (string) file_get_contents( $dir . '/speech.json' ) ),
			$timeout
		);
		// Only a complete excerpt gets this.
		file_put_contents( $dir . '/' . $name . '.json', '{}' );
	}

	/**
	 * Where the own videos come into the speech: before the next sentence, at a frame.
	 *
	 * @param array<string,mixed>                       $job    job.json.
	 * @param array<int,array<string,mixed>>            $shown  Videos by position of the block.
	 * @param array<int,array{start:float,end:float}> $times  When each sentence is spoken.
	 * @param int                                       $frames Length of the speech.
	 * @return array{at:array<int,int>,moved:array<int,int>} Frame of the speech by block, and for each sentence how many frames of video come before it.
	 */
	private static function cuts( array $job, array $shown, array $times, int $frames ): array {
		$at       = array();
		$moved    = array();
		$sentence = 0;
		$before   = 0;
		foreach ( (array) $job['segments'] as $segment => $block ) {
			if ( isset( $shown[ $segment ] ) ) {
				$at[ $segment ] = isset( $times[ $sentence ] ) ? min( $frames, (int) floor( $times[ $sentence ]['start'] * Composer::FPS + 0.001 ) ) : $frames;
				$before        += OwnVideos::frames( $shown[ $segment ] );
			}
			foreach ( Text::sentences( (string) ( $block['text'] ?? '' ) ) as $text ) {
				$moved[ $sentence++ ] = $before;
			}
		}
		return array(
			'at'    => $at,
			'moved' => $moved,
		);
	}

	/**
	 * Joins the speech and builds subtitles and media.
	 *
	 * @param string              $dir       Folder.
	 * @param array<string,mixed> $job       job.json.
	 * @param string[]            $sentences Sentences.
	 * @param string[]            $parts     WAV files of the speech.
	 * @param array<int,string[]> $groups    Sentences in each of them.
	 * @param int                 $timeout   Seconds for ffmpeg.
	 * @param array{shown:array<int,array<string,mixed>>,left_out:array<int,array<string,mixed>>} $videos Result of videos().
	 */
	private function compose( string $dir, array $job, array $sentences, array $parts, array $groups, int $timeout, array $videos ): void {
		$studio   = (array) ( $job['studio'] ?? array() );
		$label    = (array) ( $job['disclosure'] ?? array() );
		$features = $this->host->features();
		$video    = $this->makes_video( $job );
		$jingle   = $features['video'] || $features['mp3'] ? $this->jingle( $dir, $studio, $parts[0], $timeout ) : '';
		$times    = Wav::join( $jingle ? array_merge( array( $jingle ), $parts ) : $parts, $dir . '/audio.wav' );
		if ( $jingle ) {
			array_shift( $times );
		}
		// A block spoken in one piece: each sentence gets its share of the time by its length.
		$each = array();
		foreach ( $times as $number => $time ) {
			foreach ( Production::share( $groups[ $number ], $time['end'] - $time['start'] ) as $share ) {
				$each[] = array(
					'start' => $time['start'] + $share['start'],
					'end'   => $time['start'] + $share['end'],
				);
			}
		}
		$times    = $each;
		$metadata = array_map( 'strval', (array) ( $label['metadata'] ?? array() ) ) + array(
			'title'   => (string) ( $job['title'] ?? '' ),
			'comment' => (string) ( $label['description'] ?? '' ),
		);
		$breaking = (string) ( $job['breaking'] ?? '' );
		$offset   = 0.0;
		$info     = Wav::info( $dir . '/audio.wav' );
		$seconds  = $info['bytes'] / ( $info['rate'] * $info['channels'] * 2 );
		$frames   = (int) ceil( $seconds * Composer::FPS );
		$cuts     = self::cuts( $job, $videos['shown'], $times, $frames );
		$pieces   = $videos['shown'] ? self::pieces( $cuts['at'], $videos['shown'], $frames, $video ) : array();
		if ( $video ) {
			$file = $this->composer->video( $dir, (string) ( $job['title'] ?? '' ), (string) ( $label['overlay'] ?? '' ), $metadata, $seconds, $timeout, $this->look( $dir, $studio ), $breaking );
			if ( '' !== $breaking ) {
				$this->composer->opener( $dir, 'opener.mp4', array( 1280, 720 ), $breaking, $metadata['title'], (string) ( $label['overlay'] ?? '' ), true, $timeout );
			}
			$offset = $this->frame( $dir, $studio, $metadata, $timeout, '' !== $breaking, $pieces );
		} elseif ( $pieces ) {
			$file = $this->composer->splice( $dir, $pieces, $metadata, $timeout );
		} elseif ( $features['mp3'] ) {
			$file = $this->composer->mp3( $dir, $metadata, $timeout );
		} else {
			$file = 'audio.wav';
		}
		$spoken = array();
		foreach ( $sentences as $number => $sentence ) {
			$later    = $offset + $cuts['moved'][ $number ] / Composer::FPS;
			$spoken[] = array(
				'start' => $times[ $number ]['start'] + $later,
				'end'   => $times[ $number ]['end'] + $later,
				'text'  => $sentence,
			);
		}
		$said   = $videos['left_out'];
		$before = 0;
		foreach ( $videos['shown'] as $segment => $own ) {
			$start            = $offset + ( $cuts['at'][ $segment ] + $before ) / Composer::FPS;
			$before          += OwnVideos::frames( $own );
			$said[ $segment ] = OwnVideos::shown( $segment, $own, $start );
			array_push( $spoken, ...OwnVideos::cues( $own, $start ) );
		}
		ksort( $said );
		if ( $videos['shown'] ) {
			usort( $spoken, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		}
		file_put_contents( $dir . '/subtitles.vtt', Text::vtt( $spoken, ( $studio['subtitle_position'] ?? '' ) === 'top' ) );
		file_put_contents( $dir . '/done.json', (string) wp_json_encode( array( 'file' => $file ) + ( $said ? array( 'videos' => array_values( $said ) ) : array() ) ) );
	}

	/**
	 * Speech and excerpts in the order of the episode, for Composer::splice().
	 *
	 * @param array<int,int>                 $cuts    Frame of the speech by block.
	 * @param array<int,array<string,mixed>> $shown   Videos by block.
	 * @param int                            $frames  Length of the speech.
	 * @param bool                           $picture Whether the episode is a video.
	 * @return array<int,array{video:string,audio:string,from:int,frames:int}>
	 */
	private static function pieces( array $cuts, array $shown, int $frames, bool $picture ): array {
		$pieces = array();
		$from   = 0;
		$speech = static function ( int $until ) use ( &$pieces, &$from, $picture ): void {
			if ( $until > $from ) {
				$pieces[] = array(
					'video'  => $picture ? 'main.mp4' : '',
					'audio'  => 'audio.wav',
					'from'   => $from,
					'frames' => $until - $from,
				);
				$from     = $until;
			}
		};
		foreach ( $shown as $segment => $video ) {
			$speech( $cuts[ $segment ] );
			$pieces[] = array(
				'video'  => $picture ? 'own-' . $segment . '.mp4' : '',
				'audio'  => 'own-' . $segment . '.wav',
				'from'   => 0,
				'frames' => OwnVideos::frames( $video ),
			);
		}
		$speech( $frames );
		return $pieces;
	}

	/**
	 * Copies the file of a studio slot into the folder, under a fixed name.
	 *
	 * @param string              $dir    Folder.
	 * @param array<string,mixed> $studio Studio of the job.
	 * @param string              $slot   Slot.
	 * @return string Name in $dir, empty if there is no usable file.
	 */
	private function take( string $dir, array $studio, string $slot ): string {
		$path = RenderData::media_file( $studio, $slot );
		if ( '' === $path ) {
			return '';
		}
		$name = 'studio-' . $slot . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return copy( $path, $dir . '/' . $name ) ? $name : '';
	}

	/**
	 * The jingle that plays before the first sentence.
	 *
	 * @param string              $dir     Folder.
	 * @param array<string,mixed> $studio  Studio of the job.
	 * @param string              $speech  A speech file, for the format.
	 * @param int                 $timeout Seconds for ffmpeg.
	 * @return string Path of the WAV, empty without a usable jingle.
	 */
	private function jingle( string $dir, array $studio, string $speech, int $timeout ): string {
		$name = $this->take( $dir, $studio, 'jingle' );
		if ( '' === $name ) {
			return '';
		}
		try {
			$info = Wav::info( $speech );
			$wav  = $this->composer->jingle( $dir, $name, $info['channels'], $info['rate'], $timeout );
			Wav::info( $wav );
			return $wav;
		} catch ( RenderException $error ) {
			return '';
		}
	}

	/**
	 * How the picture looks.
	 *
	 * @param string              $dir    Folder.
	 * @param array<string,mixed> $studio Studio of the job.
	 * @return array<string,string> See Composer::video().
	 */
	private function look( string $dir, array $studio ): array {
		if ( ! isset( $studio['logo_mode'] ) ) {
			return array();
		}
		$logo = '';
		if ( 'own' === $studio['logo_mode'] ) {
			$logo = $this->take( $dir, $studio, 'logo' );
		} elseif ( 'plugin' === $studio['logo_mode'] && copy( ANH_DIR . 'assets/studio/logo-on-dark.png', $dir . '/studio-logo.png' ) ) {
			$logo = 'studio-logo.png';
		}
		return array(
			'color'      => (string) ( $studio['background_color'] ?? '' ),
			'accent'     => (string) ( $studio['accent_color'] ?? '' ),
			'station'    => (string) ( $studio['station_name'] ?? '' ),
			'background' => $this->take( $dir, $studio, 'background' ),
			'logo'       => $logo,
		);
	}

	/**
	 * Puts intro and outro, and the opener of breaking news, around media.mp4, and own videos
	 * into it.
	 *
	 * @param string               $dir      Folder.
	 * @param array<string,mixed>  $studio   Studio of the job.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds for ffmpeg.
	 * @param bool                 $opener   Whether there is an opener.mp4.
	 * @param array<int,array<string,mixed>> $pieces Result of pieces(), empty without own videos.
	 * @return float Length of what comes before, which moves the subtitles.
	 */
	private function frame( string $dir, array $studio, array $metadata, int $timeout, bool $opener, array $pieces ): float {
		$videos  = $opener ? array( 'opener.mp4', 'main.mp4' ) : array( 'main.mp4' );
		$seconds = $opener ? Composer::OPENER_SECONDS : 0.0;
		foreach ( array( 'intro', 'outro' ) as $slot ) {
			$name = $this->take( $dir, $studio, $slot );
			if ( '' === $name ) {
				continue;
			}
			try {
				$length = $this->composer->clip( $dir, $name, $slot, $timeout );
			} catch ( RenderException $error ) {
				continue;
			}
			if ( 'intro' === $slot ) {
				array_unshift( $videos, $slot . '.mp4' );
				$seconds += $length;
			} else {
				$videos[] = $slot . '.mp4';
			}
		}
		if ( $pieces ) {
			rename( $dir . '/media.mp4', $dir . '/main.mp4' );
			$at     = (int) array_search( 'main.mp4', $videos, true );
			$around = array_map( static fn( string $name ): array => array( 'video' => $name ), $videos );
			array_splice( $around, $at, 1, $pieces );
			$this->composer->splice( $dir, $around, $metadata, $timeout );
		} elseif ( count( $videos ) > 1 ) {
			rename( $dir . '/media.mp4', $dir . '/main.mp4' );
			$this->composer->join( $dir, $videos, $metadata, $timeout );
		}
		return $seconds;
	}

	/**
	 * Seconds of speaking per background run.
	 */
	private function budget(): int {
		$limit = (int) ini_get( 'max_execution_time' );
		/**
		 * Filters the seconds one background run speaks before it gives way.
		 *
		 * @param int $seconds Default 40, less if PHP allows only short requests.
		 */
		return max( 0, (int) apply_filters( 'anh_local_render_budget', $limit > 0 ? min( 40, intdiv( $limit, 2 ) ) : 40 ) );
	}

	/**
	 * Longest run of ffmpeg.
	 */
	private function compose_timeout(): int {
		/**
		 * Filters the longest run of ffmpeg in seconds.
		 *
		 * @param int $seconds Default 900.
		 */
		return max( 1, (int) apply_filters( 'anh_local_compose_timeout', 900 ) );
	}
}

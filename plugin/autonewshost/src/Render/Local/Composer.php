<?php
/**
 * Makes the media file with ffmpeg.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Sandbox\Recorder;
use Autonewshost\Script\OwnVideo;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * Still picture with title and disclosure plus sound, or MP3. Texts reach ffmpeg only
 * through text files and all file names in the filter are fixed, so nothing from a show
 * or a report can change what ffmpeg does.
 */
final class Composer {

	private const BASE = array( '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe' );

	/**
	 * Longest part of a clip or jingle that is used.
	 */
	private const CLIP_SECONDS = 30;

	/**
	 * Reader of ffmpeg by ending: fixed, so that no file can pose as a playlist.
	 */
	private const READERS = array(
		'mp4'  => 'mp4',
		'webm' => 'matroska',
		'mp3'  => 'mp3',
		'm4a'  => 'mp4',
		'wav'  => 'wav',
		'ogg'  => 'ogg',
	);

	private const SOUND = 'aresample=48000,aformat=channel_layouts=stereo';

	/**
	 * Frames per second of an episode joined from the clips of an avatar service.
	 */
	/**
	 * Least shorter side of a finished video, so that the disclosure and other writing stay
	 * readable when a service delivers a small picture.
	 */
	public const SHORTER_SIDE = 720;

	/**
	 * Filter that makes both sides even and scales a smaller picture up to SHORTER_SIDE.
	 */
	public const READABLE = 'scale=trunc(iw*max(1\\,' . self::SHORTER_SIDE . '/min(iw\\,ih))/2)*2:trunc(ih*max(1\\,' . self::SHORTER_SIDE . '/min(iw\\,ih))/2)*2';

	public const FPS = 25;

	/**
	 * How loud everybody speaks there, in LUFS.
	 */
	private const LOUDNESS = -18.0;

	/**
	 * Length of the opener of breaking news, as in worker/anh_render/pipeline.py.
	 */
	public const OPENER_SECONDS = 1.6;

	/**
	 * Red of the insert and the opener, as in worker/anh_render/cards.py.
	 */
	private const ALERT = '0xb3121d';

	/**
	 * Width of a character of the font in shares of its size, with some reserve.
	 */
	private const CHARACTER = 0.72;

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host, private readonly Process $process ) {}

	/**
	 * MP4 with a still picture. The disclosure is visible in every frame.
	 *
	 * @param string               $dir      Folder with audio.wav; the video is written there.
	 * @param string               $title    Title of the show.
	 * @param string               $overlay  Disclosure in the picture.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param float                $seconds  Length of the audio.
	 * @param int                  $timeout  Seconds.
	 * @param array<string,string> $look     Studio: color, accent, station, and the names of
	 *                                       background and logo in $dir. Empty: plain picture.
	 * @param string               $breaking Words of the insert for breaking news, or empty.
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function video( string $dir, string $title, string $overlay, array $metadata, float $seconds, int $timeout, array $look = array(), string $breaking = '' ): string {
		if ( ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The font cannot be read.' );
		}
		file_put_contents( $dir . '/title.txt', implode( "\n", array_slice( Text::lines( $title, 40 ), 0, 3 ) ) );
		file_put_contents( $dir . '/overlay.txt', $overlay );
		$text   = 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white';
		$color  = self::color( $look['color'] ?? '', '0x0b1322' );
		$inputs = array( '-f', 'lavfi', '-i', 'color=c=' . $color . ':s=1280x720:r=5', '-protocol_whitelist', 'file,pipe', '-i', 'audio.wav' );
		$graph  = '';
		$last   = '0:v';
		$number = 2;
		$places = array(
			'background' => array( 'scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720', '0:0' ),
			'logo'       => array( 'scale=180:90:force_original_aspect_ratio=decrease', 'W-w-30:30' ),
		);
		foreach ( $places as $key => $place ) {
			if ( empty( $look[ $key ] ) ) {
				continue;
			}
			array_push( $inputs, '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-loop', '1', '-framerate', '5', '-i', $look[ $key ] );
			$graph .= '[' . $number . ':v]' . $place[0] . '[p' . $number . '];[' . $last . '][p' . $number . ']overlay=' . $place[1] . '[b' . $number . '];';
			$last   = 'b' . $number;
			++$number;
		}
		$draw = array();
		$left = 48;
		if ( '' !== $breaking ) {
			$draw[] = self::insert( $dir, $breaking, 28, 'x=48:y=40' );
			$left  += 30 + (int) ceil( 28 * self::CHARACTER * mb_strlen( $breaking ) );
		}
		if ( $look ) {
			$draw[] = 'drawbox=x=0:y=0:w=12:h=ih:color=' . self::color( $look['accent'] ?? '', '0x19b9b0' ) . ':t=fill';
			if ( '' !== (string) ( $look['station'] ?? '' ) ) {
				file_put_contents( $dir . '/station.txt', (string) ( Text::lines( $look['station'], 50 )[0] ?? '' ) );
				$draw[] = $text . ':textfile=station.txt:fontsize=28:x=' . $left . ':y=40';
			}
		}
		$draw[] = $text . ':textfile=title.txt:fontsize=48:line_spacing=16:x=(w-text_w)/2:y=(h-text_h)/2';
		$draw[] = $text . ':textfile=overlay.txt:fontsize=26:box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-36:y=h-text_h-36';
		$graph .= '[' . $last . ']' . implode( ',', $draw ) . ',format=yuv420p[v]';
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph, '-map', '[v]', '-map', '1:a' ),
				array( '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-crf', '23' ),
				array( '-c:a', 'aac', '-ar', '48000', '-b:a', '128k', '-t', sprintf( '%.3F', $seconds ) ),
				array( '-movflags', '+faststart+use_metadata_tags' ),
				$this->tags( $metadata ),
				array( 'media.mp4' )
			),
			$timeout
		);
		return 'media.mp4';
	}

	/**
	 * The insert of breaking news: white on red, away from subtitles and disclosure, which are
	 * at the bottom.
	 *
	 * @param string $dir   Folder.
	 * @param string $words Words.
	 * @param int    $size  Size of the letters.
	 * @param string $place Options x and y.
	 * @return string Filter.
	 */
	private static function insert( string $dir, string $words, int $size, string $place ): string {
		file_put_contents( $dir . '/breaking.txt', $words );
		return 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=breaking.txt:fontsize=' . $size
			. ':box=1:boxcolor=' . self::ALERT . ':boxborderw=' . (int) round( $size / 3 ) . ':' . $place;
	}

	/**
	 * The insert as a filter for a video of any size; font.ttf has to be in the folder.
	 *
	 * @param string             $dir   Folder.
	 * @param string             $words Words.
	 * @param array{0:int,1:int} $size  Width and height.
	 */
	public static function corner( string $dir, string $words, array $size ): string {
		$margin = intdiv( $size[1], 30 );
		$letter = (int) max( 8, min( min( $size ) / 24, ( $size[0] - 4 * $margin ) / ( self::CHARACTER * max( 1, mb_strlen( $words ) ) ) ) );
		return self::insert( $dir, $words, $letter, 'x=' . ( $margin + (int) round( $letter / 3 ) ) . ':y=' . ( $margin + (int) round( $letter / 3 ) ) );
	}

	/**
	 * The opener of breaking news: the words, the title and the disclosure, OPENER_SECONDS long.
	 *
	 * @param string             $dir     Folder.
	 * @param string             $target  MP4 to write in $dir, encoded as by part().
	 * @param array{0:int,1:int} $size    Even width and height.
	 * @param string             $words   Words.
	 * @param string             $title   Title of the show.
	 * @param string             $overlay Disclosure in the picture.
	 * @param bool               $sound   Whether the file gets a silent sound track.
	 * @param int                $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function opener( string $dir, string $target, array $size, string $words, string $title, string $overlay, bool $sound, int $timeout ): void {
		if ( '' === $overlay || ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The AI disclosure cannot be put into the video.' );
		}
		list( $width, $height ) = $size;
		$margin                 = intdiv( $height, 30 );
		$lines                  = array_slice( Text::lines( $title, 32 ), 0, 2 );
		file_put_contents( $dir . '/opener-words.txt', $words );
		file_put_contents( $dir . '/opener-title.txt', implode( "\n", $lines ) );
		file_put_contents( $dir . '/overlay.txt', $overlay );
		$letter = static fn( string $text, float $largest ): int => (int) max( 8, min( $largest, 0.86 * $width / ( self::CHARACTER * max( 1, mb_strlen( $text ) ) ) ) );
		$text   = 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:x=(w-text_w)/2';
		$small  = $letter( $overlay, min( $size ) / 28 );
		$draw   = array( $text . ':textfile=opener-words.txt:fontsize=' . $letter( $words, min( $size ) / 6 ) . ':y=h*0.45-text_h' );
		if ( $lines ) {
			$draw[] = $text . ':textfile=opener-title.txt:line_spacing=10:fontsize=' . $letter( str_repeat( 'n', max( array_map( 'mb_strlen', $lines ) ) ), min( $size ) / 18 ) . ':y=h*0.52';
		}
		$draw[] = "drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=overlay.txt:fontsize=$small:box=1:boxcolor=black@0.7:boxborderw=" . (int) round( $small / 3 )
			. ":x=w-text_w-$margin:y=h-text_h-$margin";
		$frames = (int) round( self::OPENER_SECONDS * self::FPS );
		$this->ffmpeg(
			$dir,
			array_merge(
				array( '-f', 'lavfi', '-i', 'color=c=' . self::ALERT . ":s={$width}x{$height}:r=" . self::FPS ),
				$sound ? array( '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo' ) : array(),
				array( '-filter_complex', '[0:v]' . implode( ',', $draw ) . ',setsar=1,format=yuv420p[v]', '-map', '[v]' ),
				$sound ? array( '-map', '1:a', '-c:a', 'aac', '-b:a', '128k', '-t', sprintf( '%.3F', self::OPENER_SECONDS ) ) : array( '-an' ),
				array( '-frames:v', (string) $frames, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21', '-bf', '0', '-profile:v', 'high', '-video_track_timescale', '12800', $target )
			),
			$timeout
		);
	}

	/**
	 * Silence as long as the opener, in the format of voice().
	 *
	 * @param string $dir     Folder.
	 * @param string $target  WAV to write in $dir.
	 * @param int    $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function silence( string $dir, string $target, int $timeout ): void {
		$this->ffmpeg( $dir, array( '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=mono', '-t', sprintf( '%.3F', self::OPENER_SECONDS ), '-c:a', 'pcm_s16le', $target ), $timeout );
	}

	/**
	 * The jingle as a WAV in the format of the speech.
	 *
	 * @param string $dir      Folder with the file.
	 * @param string $name     Name of the jingle in $dir.
	 * @param int    $channels Channels of the speech.
	 * @param int    $rate     Sample rate of the speech.
	 * @param int    $timeout  Seconds.
	 * @return string Path of the WAV.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function jingle( string $dir, string $name, int $channels, int $rate, int $timeout ): string {
		$this->ffmpeg(
			$dir,
			array_merge( $this->clip_input( $name ), array( '-vn', '-ac', (string) $channels, '-ar', (string) $rate, '-c:a', 'pcm_s16le', 'jingle.wav' ) ),
			$timeout
		);
		return $dir . '/jingle.wav';
	}

	/**
	 * An intro or outro at the size of the episode, with sound and the disclosure on every
	 * frame. video() must have written the font and the disclosure into $dir.
	 *
	 * @param string $dir     Folder with the file.
	 * @param string $name    Name of the clip in $dir.
	 * @param string $target  Name without ending, "intro" or "outro".
	 * @param int    $timeout Seconds.
	 * @return float Length in seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function clip( string $dir, string $name, string $target, int $timeout ): float {
		$this->ffmpeg(
			$dir,
			array_merge(
				$this->clip_input( $name ),
				array(
					'-filter_complex',
					'[0:v:0]scale=1280:720:force_original_aspect_ratio=decrease,pad=1280:720:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=25,'
						. 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=overlay.txt:fontsize=26:box=1:boxcolor=black@0.85:boxborderw=12:x=w-text_w-36:y=h-text_h-36,'
						. 'format=yuv420p[v]',
				),
				array( '-map', '[v]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', $target . '-picture.mp4' )
			),
			$timeout
		);
		// One line per frame gives the exact length; the sound is cut or filled to it.
		$this->ffmpeg( $dir, array( '-i', $target . '-picture.mp4', '-c', 'copy', '-f', 'framecrc', $target . '.frames' ), $timeout );
		$seconds = count( preg_grep( '/^[^#]/', (array) file( $dir . '/' . $target . '.frames' ) ) ) / 25;
		if ( ! $seconds ) {
			throw new RenderException( 'The clip has no picture.' );
		}
		$mux = function ( array $sound, string $stream ) use ( $dir, $target, $seconds, $timeout ): void {
			$this->ffmpeg(
				$dir,
				array_merge(
					array( '-i', $target . '-picture.mp4' ),
					$sound,
					array( '-map', '0:v', '-map', $stream, '-af', self::SOUND . ',apad' ),
					array( '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', sprintf( '%.3F', $seconds ), $target . '.mp4' )
				),
				$timeout
			);
		};
		try {
			$mux( array_merge( array( '-protocol_whitelist', 'file,pipe' ), $this->clip_input( $name ) ), '1:a:0' );
		} catch ( RenderException $error ) {
			// A clip without sound gets silence.
			$mux( array( '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo' ), '1:a' );
		}
		return $seconds;
	}

	/**
	 * Joins clips and episode into media.mp4.
	 *
	 * @param string               $dir      Folder.
	 * @param string[]             $videos   Names in $dir, in order.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function join( string $dir, array $videos, array $metadata, int $timeout ): void {
		$inputs = array();
		$graph  = '';
		$pads   = '';
		foreach ( $videos as $number => $video ) {
			array_push( $inputs, '-protocol_whitelist', 'file,pipe', '-i', $video );
			$graph .= "[$number:v]setsar=1,fps=25[v$number];[$number:a]" . self::SOUND . "[a$number];";
			$pads  .= "[v$number][a$number]";
		}
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph . $pads . 'concat=n=' . count( $videos ) . ':v=1:a=1[v][a]', '-map', '[v]', '-map', '[a]', '-map_metadata', '-1' ),
				array( '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-crf', '23' ),
				array( '-c:a', 'aac', '-ar', '48000', '-b:a', '128k', '-movflags', '+faststart+use_metadata_tags' ),
				$this->tags( $metadata ),
				array( 'media.mp4' )
			),
			$timeout
		);
	}

	/**
	 * Size of a video as it is shown. Fails if the video cannot be read.
	 *
	 * @param string $dir     Folder.
	 * @param string $name    MP4 in $dir.
	 * @param int    $timeout Seconds.
	 * @return array{0:int,1:int} Width and height.
	 * @throws RenderException If it is not a video.
	 */
	public function size( string $dir, string $name, int $timeout ): array {
		$frame = $this->ffmpeg( $dir, array( '-f', 'mov', '-i', $name, '-map', '0:v:0', '-frames:v', '1', '-f', 'framemd5', '-' ), $timeout );
		if ( ! preg_match( '/^#dimensions 0: (\d+)x(\d+)/m', $frame, $found ) || ! preg_match( '/^[^#]/m', $frame ) ) {
			throw new RenderException( 'The clip has no picture.' );
		}
		return array( (int) $found[1], (int) $found[2] );
	}

	/**
	 * The picture of one clip in the size and frame rate of the episode, without sound: name of
	 * the person, then pictures shown for a moment, then the disclosure on top of everything.
	 *
	 * @param string               $dir      Folder.
	 * @param string               $name     MP4 in $dir, or a picture that stands still.
	 * @param string               $target   MP4 to write in $dir.
	 * @param array{0:int,1:int}   $size     Even width and height.
	 * @param int                  $frames   Length; the last frame stays if the clip is shorter.
	 * @param string               $overlay  Disclosure in the picture.
	 * @param string               $person   Name in the picture, may be empty.
	 * @param array<int,array{path:string,from:int,frames:int,zoom:array{0:float,1:float}}> $pictures
	 *                                       Pictures over the whole frame: file, first frame,
	 *                                       number of frames, size at the start and at the end.
	 * @param int                  $timeout  Seconds.
	 * @param string               $breaking Words of the insert for breaking news, or empty.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function part( string $dir, string $name, string $target, array $size, int $frames, string $overlay, string $person, array $pictures, int $timeout, string $breaking = '' ): void {
		if ( '' === $overlay || ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The AI disclosure cannot be put into the video.' );
		}
		file_put_contents( $dir . '/overlay.txt', $overlay );
		file_put_contents( $dir . '/person.txt', $person );
		list( $width, $height ) = $size;
		$margin                 = intdiv( $height, 30 );
		$largest                = min( $height, $width ) / 28;
		$text                   = static function ( string $file, string $words, float $room, string $place ) use ( $largest ): string {
			$size = (int) max( 8, min( $largest, $room / ( self::CHARACTER * max( 1, mb_strlen( $words ) ) ) ) );
			return 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=' . $file . ':fontsize=' . $size
				. ':box=1:boxcolor=black@0.7:boxborderw=' . (int) round( $size / 3 ) . ':' . $place;
		};

		$inputs = preg_match( '/\.(png|jpe?g|webp)$/', $name )
			? array( '-f', 'image2', '-loop', '1', '-framerate', (string) self::FPS, '-i', $name )
			: array( '-f', 'mov', '-i', $name );
		$graph  = '[0:v:0]setpts=PTS-STARTPTS,fps=' . self::FPS . ",scale=$width:$height:force_original_aspect_ratio=decrease,"
			. "pad=$width:$height:(ow-iw)/2:(oh-ih)/2,setsar=1,tpad=stop_mode=clone:stop=-1,trim=end_frame=$frames";
		if ( '' !== $person ) {
			// One line above the disclosure, which may take the whole width.
			$graph .= ',' . $text( 'person.txt', $person, $width * 0.6, "x=$margin:y=h-text_h-" . ( $margin + (int) round( $largest * 2.2 ) ) );
		}
		$graph .= '[b0];';
		foreach ( array_values( $pictures ) as $number => $picture ) {
			$ending = strtolower( pathinfo( $picture['path'], PATHINFO_EXTENSION ) );
			$file   = 'picture-' . $number . '.' . $ending;
			if ( ! preg_match( '/^(png|jpe?g|webp)$/', $ending ) || ! copy( $picture['path'], $dir . '/' . $file ) ) {
				throw new RenderException( 'A picture cannot be read.' );
			}
			array_push( $inputs, '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-i', $file );
			$next                 = $number + 1;
			$until                = $picture['from'] + $picture['frames'] - 1;
			list( $start, $stop ) = $picture['zoom'];
			// Twice the size, or the slow movement would jump from pixel to pixel.
			$graph .= "[$next:v]scale=" . 2 * $width . ':' . 2 * $height . ':force_original_aspect_ratio=increase,crop=' . 2 * $width . ':' . 2 * $height . ',setsar=1,'
				. sprintf( "zoompan=z='%.4F+%.6F*on':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=%d:s=%dx%d:fps=%d,", $start, ( $stop - $start ) / max( 1, $picture['frames'] ), $picture['frames'], $width, $height, self::FPS )
				. sprintf( 'setpts=PTS+%.4F/TB[p%d];', $picture['from'] / self::FPS, $next )
				. "[b$number][p$next]overlay=eof_action=pass:enable='between(n," . $picture['from'] . ",$until)'[b$next];";
		}
		$graph .= '[b' . count( $pictures ) . ']' . ( '' === $breaking ? '' : self::corner( $dir, $breaking, $size ) . ',' ) . $text( 'overlay.txt', $overlay, $width - 4 * $margin, "x=w-text_w-$margin:y=h-text_h-$margin" ) . ',format=yuv420p[v]';
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph, '-map', '[v]', '-an', '-frames:v', (string) $frames, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21' ),
				// All clips of an episode are joined without encoding them again.
				array( '-bf', '0', '-profile:v', 'high', '-video_track_timescale', '12800', $target )
			),
			$timeout
		);
	}

	/**
	 * The speech of one clip as WAV: as loud as all others and exactly as long as wanted.
	 *
	 * @param string $dir     Folder.
	 * @param string $name    WAV, or MP4 with sound, in $dir.
	 * @param string $target  WAV to write in $dir.
	 * @param float  $seconds Length.
	 * @param int    $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function voice( string $dir, string $name, string $target, float $seconds, int $timeout ): void {
		$input = array( '-f', str_ends_with( $name, '.wav' ) ? 'wav' : 'mov', '-i', $name, '-map', '0:a:0' );
		$gain  = $this->volume( $dir, $input, self::LOUDNESS, 0.0, $timeout );
		$this->ffmpeg(
			$dir,
			array_merge(
				$input,
				array( '-af', sprintf( 'volume=%sdB,aresample=48000,aformat=channel_layouts=mono,alimiter=limit=0.9:level=disabled,apad,atrim=end_sample=%d', $gain, (int) round( $seconds * 48000 ) ) ),
				array( '-c:a', 'pcm_s16le', $target )
			),
			$timeout
		);
	}

	/**
	 * The change of volume in dB that makes a sound as loud as wanted. A Recorder cannot
	 * measure, so the script in the sandbox does it after the call that writes the values.
	 *
	 * @param string   $dir     Folder.
	 * @param string[] $input   Input arguments with the map of the sound.
	 * @param float    $target  Wanted loudness.
	 * @param float    $extra   dB on top.
	 * @param int      $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function volume( string $dir, array $input, float $target, float $extra, int $timeout ): string {
		if ( $this->process instanceof Recorder ) {
			$this->loudness( $dir, $input, $timeout );
			return sprintf( '{gain:%.2F:%.2F}', $target, $extra );
		}
		return sprintf( '%.2F', self::gain( $this->loudness( $dir, $input, $timeout ), $target ) + $extra );
	}

	/**
	 * How loud a sound is, in LUFS; -70 is silence.
	 *
	 * @param string   $dir     Folder.
	 * @param string[] $input   Input arguments with the map of the sound.
	 * @param int      $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function loudness( string $dir, array $input, int $timeout ): float {
		$this->ffmpeg( $dir, array_merge( $input, array( '-af', 'ebur128=metadata=1,ametadata=mode=print:key=lavfi.r128.I:file=loudness.txt', '-f', 'null', '-' ) ), $timeout );
		if ( $this->process instanceof Recorder ) {
			return -70.0;
		}
		preg_match_all( '/r128\.I=(-?[\d.]+)/', (string) file_get_contents( $dir . '/loudness.txt' ), $found );
		return $found[1] ? (float) end( $found[1] ) : -70.0;
	}

	/**
	 * What makes a sound as loud as wanted, in dB. Silence stays silent.
	 *
	 * @param float $loudness Measured.
	 * @param float $target   Wanted.
	 */
	private static function gain( float $loudness, float $target ): float {
		return $loudness > -60 ? max( -20.0, min( 20.0, $target - $loudness ) ) : 0.0;
	}

	/**
	 * How loud the speech of an episode is, for excerpt().
	 *
	 * @param string $dir     Folder.
	 * @param string $name    WAV in $dir.
	 * @param int    $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function speech_loudness( string $dir, string $name, int $timeout ): float {
		$loudness = $this->loudness( $dir, array( '-f', 'wav', '-i', $name, '-map', '0:a:0' ), $timeout );
		return $loudness > -60 ? $loudness : self::LOUDNESS;
	}

	/**
	 * The excerpt of an own video: the picture as by part() in $target.mp4, the sound as loud as
	 * the speech in $target.wav (48 kHz), both exactly OwnVideos::frames() long. A video that is
	 * muted or has no sound gets silence. The source and the disclosure are visible in every
	 * frame; with a border they stand below the video, so they cover nothing that is in it.
	 *
	 * @param string                  $dir      Folder.
	 * @param string                  $path     Whole path of the file, mp4 or webm.
	 * @param array<string,mixed>     $video    Settings, see OwnVideos::data().
	 * @param string                  $target   Name without ending in $dir.
	 * @param array{0:int,1:int}|null $size     Even width and height, or null for the sound alone.
	 * @param string                  $overlay  Disclosure in the picture.
	 * @param int                     $channels Channels of the sound.
	 * @param float|null              $speech   Result of speech_loudness(), or null for clips made by voice().
	 * @param int                     $timeout  Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function excerpt( string $dir, string $path, array $video, string $target, ?array $size, string $overlay, int $channels, ?float $speech, int $timeout ): void {
		$frames = OwnVideos::frames( $video );
		$input  = self::excerpt_input( $path, $video );

		if ( $size ) {
			$words = $this->captions( $dir, $target, $video, $size, $overlay );
			$shape = OwnVideo::CROP === $video['fit']
				? "scale={$size[0]}:{$size[1]}:force_original_aspect_ratio=increase,crop={$size[0]}:{$size[1]}"
				: 'scale=' . $size[0] . ':' . $words['above'] . ':force_original_aspect_ratio=decrease:force_divisible_by=2,'
					. "pad={$size[0]}:{$size[1]}:(ow-iw)/2:({$words['above']}-ih)/2";
			$this->ffmpeg(
				$dir,
				array_merge(
					$input,
					array( '-filter_complex', '[0:v:0]scale=trunc(iw*sar/2)*2:ih,setsar=1,fps=' . self::FPS . ":start_time=0,$shape,setsar=1,tpad=stop_mode=clone:stop=-1,trim=end_frame=$frames,{$words['filter']},format=yuv420p[v]" ),
					// As by part(), so that the clips of an episode can be joined without encoding them again.
					array( '-map', '[v]', '-an', '-map_metadata', '-1', '-frames:v', (string) $frames, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20' ),
					array( '-bf', '0', '-profile:v', 'high', '-video_track_timescale', '12800', $target . '.mp4' )
				),
				$timeout
			);
		}

		$layout = 1 === $channels ? 'mono' : 'stereo';
		$end    = array( '-map_metadata', '-1', '-c:a', 'pcm_s16le', $target . '.wav' );
		if ( ! $video['sound'] ) {
			$this->ffmpeg( $dir, array_merge( array( '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=' . $layout, '-t', sprintf( '%.3F', $frames / self::FPS ) ), $end ), $timeout );
			return;
		}
		$input = array_merge( $input, array( '-map', '0:a:0' ) );
		$gain  = $this->volume( $dir, $input, $speech ?? self::LOUDNESS, 20 * log10( $video['volume'] / 100 ), $timeout );
		$this->ffmpeg(
			$dir,
			array_merge(
				$input,
				// A sound that begins later than the picture stays where it is.
				array( '-af', sprintf( 'aresample=48000:async=1:first_pts=0,volume=%sdB,aformat=channel_layouts=%s,alimiter=limit=0.9:level=disabled,apad,atrim=end_sample=%d', $gain, $layout, intdiv( $frames * 48000, self::FPS ) ) ),
				$end
			),
			$timeout
		);
	}

	/**
	 * Only the excerpt of an own video, otherwise as it is, for a renderer elsewhere.
	 *
	 * @param string              $dir     Folder.
	 * @param string              $path    Whole path of the file, mp4 or webm.
	 * @param array<string,mixed> $video   Settings, see OwnVideos::data().
	 * @param string              $target  MP4 to write in $dir.
	 * @param int                 $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function trim( string $dir, string $path, array $video, string $target, int $timeout ): void {
		$this->ffmpeg(
			$dir,
			array_merge(
				self::excerpt_input( $path, $video ),
				array( '-map', '0:v:0', '-map_metadata', '-1', '-vf', "scale=trunc(iw*sar/2)*2:ih,setsar=1,scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,format=yuv420p" ),
				array( '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '18' ),
				$video['sound'] ? array( '-map', '0:a:0', '-af', 'aresample=48000:async=1:first_pts=0', '-ac', '2', '-c:a', 'aac', '-b:a', '192k' ) : array(),
				array( '-movflags', '+faststart', $target )
			),
			$timeout
		);
	}

	/**
	 * Input arguments of the excerpt of an own video.
	 *
	 * @param string              $path  Whole path of the file.
	 * @param array<string,mixed> $video Settings.
	 * @return string[]
	 */
	private static function excerpt_input( string $path, array $video ): array {
		return array(
			'-f',
			'webm' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ? 'matroska' : 'mov',
			'-ss',
			sprintf( '%.3F', $video['start'] ),
			'-t',
			sprintf( '%.3F', OwnVideos::frames( $video ) / self::FPS ),
			'-i',
			'file:' . $path,
		);
	}

	/**
	 * Source and disclosure of an own video as a filter. Next to each other if there is room,
	 * else the source above the disclosure.
	 *
	 * @param string              $dir     Folder; gets font and texts.
	 * @param string              $target  Name for the text file.
	 * @param array<string,mixed> $video   Settings.
	 * @param array{0:int,1:int}  $size    Width and height.
	 * @param string              $overlay Disclosure.
	 * @return array{filter:string,above:int} `above`: height that is free above them.
	 * @throws RenderException If a text cannot be put into the picture.
	 */
	private function captions( string $dir, string $target, array $video, array $size, string $overlay ): array {
		if ( '' === $overlay || '' === $video['label'] || ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The AI disclosure cannot be put into the video.' );
		}
		file_put_contents( $dir . '/overlay.txt', $overlay );
		list( $width, $height ) = $size;
		$margin                 = intdiv( $height, 30 );
		$room                   = $width - 4 * $margin;
		$largest                = min( $size ) / 28;
		$badge                  = (int) max( 8, min( $largest, $room / ( self::CHARACTER * mb_strlen( $overlay ) ) ) );
		$letter                 = (int) max( 8, $largest );
		$beside                 = (int) floor( ( $room - self::CHARACTER * $badge * mb_strlen( $overlay ) ) / ( self::CHARACTER * $letter ) );
		$stacked                = $beside < 24;
		$fits                   = $stacked ? (int) floor( $room / ( self::CHARACTER * $letter ) ) : $beside;
		$lines                  = Text::lines( $video['label'], $fits );
		if ( count( $lines ) > 2 ) {
			$lines = array( $lines[0], implode( ' ', array_slice( $lines, 1 ) ) );
		}
		foreach ( $lines as $number => $line ) {
			$lines[ $number ] = mb_strlen( $line ) > $fits ? mb_substr( $line, 0, max( 1, $fits - 1 ) ) . '…' : $line;
		}
		file_put_contents( $dir . '/' . $target . '.txt', implode( "\n", $lines ) );
		$row   = static fn( int $letters, int $count ): int => (int) ceil( $letters * 1.3 * $count );
		$lift  = $stacked ? $row( $badge, 1 ) + (int) ceil( $letter * 0.9 ) : 0;
		$band  = $margin + $lift + max( $row( $letter, count( $lines ) ), $stacked ? 0 : $row( $badge, 1 ) ) + (int) round( $letter / 3 ) + intdiv( $margin, 2 );
		$text  = static fn( string $file, int $letters, string $place ): string => 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=' . $file . ':fontsize=' . $letters
			. ':box=1:boxcolor=black@0.7:boxborderw=' . (int) round( $letters / 3 ) . ':' . $place;
		$above = $height - $band;
		return array(
			'filter' => $text( $target . '.txt', $letter, "x=$margin:y=h-text_h-" . ( $margin + $lift ) ) . ',' . $text( 'overlay.txt', $badge, "x=w-text_w-$margin:y=h-text_h-$margin" ),
			'above'  => $above - $above % 2,
		);
	}

	/**
	 * Joins an episode of this server with excerpts of own videos. The speech is cut at frames;
	 * each piece of it is read on its own, so nothing long has to be kept in memory.
	 *
	 * @param string $dir      Folder.
	 * @param array<int,array{video:string,audio?:string,from?:int,frames?:int}> $pieces
	 *                         In order. `video` in $dir, or empty for sound alone; `audio` is a
	 *                         file of its own; `from` and `frames` are the part that is used.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int    $timeout  Seconds.
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function splice( string $dir, array $pieces, array $metadata, int $timeout ): string {
		$inputs  = array();
		$graph   = '';
		$pads    = '';
		$number  = 0;
		$picture = '' !== $pieces[0]['video'];
		foreach ( $pieces as $at => $piece ) {
			$frames = $piece['frames'] ?? 0;
			$part   = $frames ? array( '-ss', sprintf( '%.3F', ( $piece['from'] ?? 0 ) / self::FPS ), '-t', sprintf( '%.3F', $frames / self::FPS ) ) : array();
			if ( $picture ) {
				array_push( $inputs, '-protocol_whitelist', 'file,pipe', ...$part );
				array_push( $inputs, '-i', $piece['video'] );
				$graph .= "[$number:v]setsar=1,fps=" . self::FPS . ( $frames ? ":start_time=0,tpad=stop_mode=clone:stop=-1,trim=end_frame=$frames" : '' ) . "[v$at];";
				$pads  .= "[v$at]";
			}
			if ( isset( $piece['audio'] ) ) {
				$number += $picture ? 1 : 0;
				array_push( $inputs, '-protocol_whitelist', 'file,pipe', ...$part );
				array_push( $inputs, '-f', 'wav', '-i', $piece['audio'] );
			}
			$graph .= "[$number:a]" . self::SOUND . ( $frames ? ',apad,atrim=end_sample=' . intdiv( $frames * 48000, self::FPS ) : '' ) . "[a$at];";
			$pads  .= "[a$at]";
			++$number;
		}
		$graph .= $pads . 'concat=n=' . count( $pieces ) . ':v=' . ( $picture ? '1:a=1[v][a]' : '0:a=1[a]' );
		$file   = $picture ? 'media.mp4' : 'media.mp3';
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph ),
				$picture ? array( '-map', '[v]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22' ) : array(),
				array( '-map', '[a]', '-map_metadata', '-1' ),
				$picture ? array( '-c:a', 'aac', '-ar', '48000', '-b:a', '160k', '-movflags', '+faststart+use_metadata_tags' ) : array( '-c:a', 'libmp3lame', '-b:a', '128k' ),
				$this->tags( $metadata ),
				array( $file )
			),
			$timeout
		);
		return $file;
	}

	/**
	 * Joins the results of part() with the sound of the whole episode into media.mp4.
	 *
	 * @param string               $dir      Folder.
	 * @param string[]             $parts    Names in $dir, in order.
	 * @param string               $audio    WAV in $dir.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function cut( string $dir, array $parts, string $audio, array $metadata, int $timeout ): void {
		file_put_contents( $dir . '/parts.txt', implode( '', array_map( static fn( string $part ): string => "file '$part'\n", $parts ) ) );
		$this->ffmpeg(
			$dir,
			array_merge(
				array( '-f', 'concat', '-i', 'parts.txt', '-protocol_whitelist', 'file,pipe', '-f', 'wav', '-i', $audio, '-map', '0:v', '-map', '1:a', '-map_metadata', '-1' ),
				array( '-c:v', 'copy', '-c:a', 'aac', '-ac', '2', '-b:a', '128k', '-movflags', '+faststart+use_metadata_tags' ),
				$this->tags( $metadata ),
				array( 'media.mp4' )
			),
			$timeout
		);
	}

	/**
	 * Joins WAV files of the same format without a gap. For the sandbox; on this server
	 * Wav::join() does it.
	 *
	 * @param string   $dir     Folder.
	 * @param string[] $parts   Names in $dir, in order.
	 * @param string   $target  WAV to write in $dir.
	 * @param int      $timeout Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function sounds( string $dir, array $parts, string $target, int $timeout ): void {
		file_put_contents( $dir . '/sounds.txt', implode( '', array_map( static fn( string $part ): string => "file '$part'\n", $parts ) ) );
		$this->ffmpeg( $dir, array( '-f', 'concat', '-i', 'sounds.txt', '-c', 'copy', $target ), $timeout );
	}

	/**
	 * Input arguments of a clip or jingle.
	 *
	 * @param string $name Name with a known ending.
	 * @return string[]
	 */
	private function clip_input( string $name ): array {
		$reader = self::READERS[ strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ] ?? 'mp4';
		return array( '-f', $reader, '-t', (string) self::CLIP_SECONDS, '-i', $name );
	}

	/**
	 * A colour as ffmpeg takes it; anything else gives the default.
	 *
	 * @param string $value    #rrggbb.
	 * @param string $fallback Default.
	 */
	private static function color( string $value, string $fallback ): string {
		return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? '0x' . substr( $value, 1 ) : $fallback;
	}

	/**
	 * MP3 of the audio.
	 *
	 * @param string               $dir      Folder with audio.wav.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds.
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function mp3( string $dir, array $metadata, int $timeout ): string {
		$this->ffmpeg(
			$dir,
			array_merge( array( '-i', 'audio.wav', '-c:a', 'libmp3lame', '-b:a', '128k' ), $this->tags( $metadata ), array( 'media.mp3' ) ),
			$timeout
		);
		return 'media.mp3';
	}

	/**
	 * Runs ffmpeg in the folder.
	 *
	 * @param string   $dir       Folder.
	 * @param string[] $arguments Arguments.
	 * @param int      $timeout   Seconds.
	 * @return string Standard output.
	 */
	private function ffmpeg( string $dir, array $arguments, int $timeout ): string {
		return $this->process->run( array_merge( array( $this->host->ffmpeg() ), self::BASE, $arguments ), $timeout, $dir );
	}

	/**
	 * One -metadata pair per tag.
	 *
	 * @param array<string,string> $metadata Tags.
	 * @return string[]
	 */
	private function tags( array $metadata ): array {
		$arguments = array();
		foreach ( $metadata as $key => $value ) {
			array_push( $arguments, '-metadata', $key . '=' . $value );
		}
		return $arguments;
	}

	/**
	 * A size as READABLE makes it.
	 *
	 * @param array{0:int,1:int} $size Width and height.
	 * @return array{0:int,1:int}
	 */
	public static function readable( array $size ): array {
		$scale = max( 1, self::SHORTER_SIDE / max( 1, min( $size ) ) );
		return array_map( static fn( int $side ): int => 2 * intdiv( (int) round( $side * $scale ), 2 ), $size );
	}
}

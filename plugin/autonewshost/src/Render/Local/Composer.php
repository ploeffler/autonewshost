<?php
/**
 * Makes the media file with ffmpeg.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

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
	public const FPS = 25;

	/**
	 * How loud everybody speaks there, in LUFS.
	 */
	private const LOUDNESS = -18.0;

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
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function video( string $dir, string $title, string $overlay, array $metadata, float $seconds, int $timeout, array $look = array() ): string {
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
		if ( $look ) {
			$draw[] = 'drawbox=x=0:y=0:w=12:h=ih:color=' . self::color( $look['accent'] ?? '', '0x19b9b0' ) . ':t=fill';
			if ( '' !== (string) ( $look['station'] ?? '' ) ) {
				file_put_contents( $dir . '/station.txt', (string) ( Text::lines( $look['station'], 50 )[0] ?? '' ) );
				$draw[] = $text . ':textfile=station.txt:fontsize=28:x=48:y=40';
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
	 * @throws RenderException If ffmpeg fails.
	 */
	public function part( string $dir, string $name, string $target, array $size, int $frames, string $overlay, string $person, array $pictures, int $timeout ): void {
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
		$graph .= '[b' . count( $pictures ) . ']' . $text( 'overlay.txt', $overlay, $width - 4 * $margin, "x=w-text_w-$margin:y=h-text_h-$margin" ) . ',format=yuv420p[v]';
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
		$this->ffmpeg( $dir, array_merge( $input, array( '-af', 'ebur128=metadata=1,ametadata=mode=print:key=lavfi.r128.I:file=loudness.txt', '-f', 'null', '-' ) ), $timeout );
		preg_match_all( '/r128\.I=(-?[\d.]+)/', (string) file_get_contents( $dir . '/loudness.txt' ), $found );
		$loudness = $found[1] ? (float) end( $found[1] ) : -70.0;
		// Silence stays silent.
		$gain = $loudness > -60 ? max( -20.0, min( 20.0, self::LOUDNESS - $loudness ) ) : 0.0;
		$this->ffmpeg(
			$dir,
			array_merge(
				$input,
				array( '-af', sprintf( 'volume=%.2FdB,aresample=48000,aformat=channel_layouts=mono,alimiter=limit=0.9:level=disabled,apad,atrim=end_sample=%d', $gain, (int) round( $seconds * 48000 ) ) ),
				array( '-c:a', 'pcm_s16le', $target )
			),
			$timeout
		);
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
}

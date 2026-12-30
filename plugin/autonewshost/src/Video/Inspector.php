<?php
/**
 * Checks whether a file is a video an episode can use.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- only the head of a large local file is read.

/**
 * First the signature must fit the ending, then the reader of WordPress (getID3) tells container,
 * codecs, length and size without running a program. Only what passes is decoded once by FFmpeg,
 * if there is one, with a fixed reader, without access to other files or the network, and with
 * limits for time and memory. What cannot be found out is called "unchecked", never "passed".
 */
final class Inspector {

	public const PASSED    = 'passed';
	public const UNCHECKED = 'unchecked';

	/**
	 * Why something is unchecked.
	 */
	public const UNKNOWN   = 'unknown';   // The file does not say it.
	public const NO_FFMPEG = 'no_ffmpeg'; // There is no FFmpeg that PHP may start.
	public const TOO_LONG  = 'too_long';  // The time or memory was not enough.

	/**
	 * Endings with the media type and FFmpeg's reader.
	 */
	public const TYPES = array(
		'mp4'  => array( 'video/mp4', 'mov' ),
		'webm' => array( 'video/webm', 'matroska' ),
	);

	/**
	 * Codecs by ending, as getID3 names them, with the name people know.
	 */
	private const PICTURE = array(
		'mp4'  => array(
			'avc1' => 'H.264',
			'avc3' => 'H.264',
		),
		'webm' => array(
			'vp8' => 'VP8',
			'vp9' => 'VP9',
		),
	);
	private const SOUND   = array(
		'mp4'  => array(
			'mp4a' => 'AAC',
			'.mp3' => 'MP3',
		),
		'webm' => array(
			'opus'   => 'Opus',
			'vorbis' => 'Vorbis',
		),
	);

	private const DECODE_SECONDS = 45;
	private const DECODE_BYTES   = 2147483648; // Address space of FFmpeg.

	/**
	 * Constructor.
	 *
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Process $process = new Process() ) {}

	/**
	 * Checks a file. Nothing is changed.
	 *
	 * @param string $path File.
	 * @param string $name Name it was sent with.
	 * @return array{type:string,mime:string,bytes:int,seconds:float,width:int,height:int,rate:float|null,picture:string,sound:string,checks:array<int,array{feature:string,result:string,reason:string}>}|\WP_Error
	 */
	public function check( string $path, string $name ) {
		$bytes = is_file( $path ) ? (int) filesize( $path ) : 0;
		if ( ! $bytes ) {
			return self::refuse( __( 'The file is empty.', 'autonewshost' ) );
		}
		if ( $bytes > Limits::bytes() ) {
			/* translators: %d: size in megabytes. */
			return self::refuse( sprintf( __( 'The video must not be larger than %d MB.', 'autonewshost' ), Limits::bytes() >> 20 ) );
		}
		$type = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! isset( self::TYPES[ $type ] ) ) {
			return self::refuse( __( 'Choose a video in the format MP4 or WebM.', 'autonewshost' ) );
		}
		if ( ! self::signature( $path, $type ) ) {
			return self::refuse( __( 'The content of the file does not fit its ending. Save the video as MP4 or WebM; renaming is not enough.', 'autonewshost' ) );
		}
		$facts = self::read( $path, $type );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$facts  = array(
			'type'  => $type,
			'mime'  => self::TYPES[ $type ][0],
			'bytes' => $bytes,
		) + $facts;
		$decode = $this->decode( $path, $facts );
		if ( is_wp_error( $decode ) ) {
			return $decode;
		}
		$facts['checks'] = array(
			self::result( 'container' ),
			self::result( 'codec' ),
			self::result( 'length' ),
			self::result( 'size' ),
			self::result( 'rate', null === $facts['rate'] ? self::UNKNOWN : '' ),
			self::result( 'sound' ),
			self::result( 'decode', $decode ),
		);
		return $facts;
	}

	/**
	 * Whether the first bytes are those of the container. A playlist, a QuickTime film, a
	 * Matroska file or a picture under another name does not get any further.
	 *
	 * @param string $path File.
	 * @param string $type Ending.
	 */
	private static function signature( string $path, string $type ): bool {
		$head = (string) file_get_contents( $path, false, null, 0, 4096 );
		if ( 'webm' === $type ) {
			// EBML header with the document type "webm" (element 4282, length 4).
			return str_starts_with( $head, "\x1A\x45\xDF\xA3" ) && str_contains( substr( $head, 0, 128 ), "\x42\x82\x84webm" );
		}
		return 'ftyp' === substr( $head, 4, 4 ) && ! in_array( substr( $head, 8, 4 ), array( 'qt  ', 'M4A ', 'M4B ', 'heic', 'mif1', 'avif' ), true );
	}

	/**
	 * What the file says about itself, read by WordPress.
	 *
	 * @param string $path File.
	 * @param string $type Ending.
	 * @return array{seconds:float,width:int,height:int,rate:float|null,picture:string,sound:string}|\WP_Error
	 */
	private static function read( string $path, string $type ) {
		$raw  = array();
		$keep = static function ( $metadata, $file, $format, $data ) use ( &$raw ) {
			$raw = is_array( $data ) ? $data : array();
			return $metadata;
		};
		require_once ABSPATH . 'wp-admin/includes/media.php';
		add_filter( 'wp_read_video_metadata', $keep, 10, 4 );
		try {
			wp_read_video_metadata( $path );
		} catch ( \Throwable $error ) {
			$raw = array();
		} finally {
			remove_filter( 'wp_read_video_metadata', $keep, 10 );
		}
		$video = is_array( $raw['video'] ?? null ) ? $raw['video'] : array();
		if ( ( $raw['fileformat'] ?? '' ) !== $type || ! empty( $raw['error'] ) ) {
			return self::refuse( __( 'The video is damaged or incomplete, or it was saved as a live recording (fragmented). Save it again as an ordinary MP4 file.', 'autonewshost' ) );
		}

		$tracks  = 'mp4' === $type ? self::mp4_codecs( $raw ) : array(
			'picture' => array_filter( array( self::plain( $video['dataformat'] ?? '' ) ) ),
			'sound'   => array_filter( array( self::plain( $raw['audio']['dataformat'] ?? '' ) ) ),
			'outside' => false,
		);
		$picture = self::known( $tracks['picture'], self::PICTURE[ $type ] );
		$sound   = self::known( $tracks['sound'], self::SOUND[ $type ] );
		if ( $tracks['outside'] ) {
			return self::refuse( __( 'The video refers to other files. Save it again as a complete MP4 file.', 'autonewshost' ) );
		}
		if ( ! $tracks['picture'] ) {
			return self::refuse( __( 'The file has no picture, only sound.', 'autonewshost' ) );
		}
		if ( '' === $picture || ( $tracks['sound'] && '' === $sound ) ) {
			/* translators: %s: names of codecs, such as "hvc1, ac-3". */
			return self::refuse( sprintf( __( 'This kind of video cannot be used (%s). Possible are MP4 with H.264 and AAC or MP3, and WebM with VP8 or VP9 and Opus or Vorbis.', 'autonewshost' ), implode( ', ', array_merge( $tracks['picture'], $tracks['sound'] ) ) ) );
		}

		$seconds = (float) ( $raw['playtime_seconds'] ?? 0 );
		$width   = (int) ( $video['resolution_x'] ?? 0 );
		$height  = (int) ( $video['resolution_y'] ?? 0 );
		if ( $seconds <= 0 || ! $width || ! $height ) {
			return self::refuse( __( 'The length or size of the video cannot be read. Save it again as an ordinary MP4 file.', 'autonewshost' ) );
		}
		if ( $seconds < Limits::MIN_SECONDS ) {
			return self::refuse( __( 'The video is shorter than one second.', 'autonewshost' ) );
		}
		if ( $seconds > Limits::seconds() ) {
			/* translators: %s: number of minutes. */
			return self::refuse( sprintf( __( 'The video must not be longer than %s minutes.', 'autonewshost' ), number_format_i18n( Limits::seconds() / 60, Limits::seconds() % 60 ? 1 : 0 ) ) );
		}
		if ( max( $width, $height ) > Limits::MAX_SIDE || min( $width, $height ) < Limits::MIN_SIDE ) {
			/* translators: 1: smallest number of pixels, 2: largest number of pixels, 3: width, 4: height. */
			return self::refuse( sprintf( __( 'Each side of the picture must have %1$d to %2$d pixels; this video has %3$d × %4$d.', 'autonewshost' ), Limits::MIN_SIDE, Limits::MAX_SIDE, $width, $height ) );
		}
		$rate = (float) ( $video['frame_rate'] ?? 0 );
		if ( $rate > Limits::MAX_RATE + 0.5 ) {
			/* translators: %d: number of pictures per second. */
			return self::refuse( sprintf( __( 'The video must not have more than %d pictures per second.', 'autonewshost' ), Limits::MAX_RATE ) );
		}
		// Phones often store an upright video lying, with a note to turn it.
		$turned = in_array( abs( (int) ( $video['rotate'] ?? 0 ) ) % 360, array( 90, 270 ), true );
		return array(
			'seconds' => round( $seconds, 3 ),
			'width'   => $turned ? $height : $width,
			'height'  => $turned ? $width : $height,
			'rate'    => $rate > 0 ? round( $rate, 3 ) : null,
			'picture' => $picture,
			'sound'   => $sound,
		);
	}

	/**
	 * Codecs of all picture and sound tracks of an MP4 file, and whether a track lies in another
	 * file or at an address.
	 *
	 * @param array<string,mixed> $raw Result of getID3.
	 * @return array{picture:string[],sound:string[],outside:bool}
	 */
	private static function mp4_codecs( array $raw ): array {
		$found = array(
			'picture' => array(),
			'sound'   => array(),
			'outside' => false,
		);
		foreach ( self::atoms( $raw['quicktime']['moov'] ?? array(), 'trak' ) as $track ) {
			$kind = '';
			foreach ( self::atoms( $track, 'hdlr' ) as $handler ) {
				$kind = array(
					'vide' => 'picture',
					'soun' => 'sound',
				)[ $handler['component_subtype'] ?? '' ] ?? $kind;
			}
			foreach ( self::atoms( $track, 'dref' ) as $references ) {
				foreach ( (array) ( $references['data_references'] ?? array() ) as $reference ) {
					$found['outside'] = $found['outside'] || empty( $reference['flags']['self_reference'] );
				}
			}
			if ( '' === $kind ) {
				continue;
			}
			foreach ( self::atoms( $track, 'stsd' ) as $descriptions ) {
				foreach ( (array) ( $descriptions['sample_description_table'] ?? array() ) as $description ) {
					$found[ $kind ][] = self::plain( $description['data_format'] ?? '' );
				}
			}
		}
		return $found;
	}

	/**
	 * All atoms of a name, at any depth.
	 *
	 * @param mixed  $atom Atom of getID3.
	 * @param string $name Name.
	 * @return array<int,array<string,mixed>>
	 */
	private static function atoms( $atom, string $name ): array {
		$found = array();
		foreach ( is_array( $atom ) && is_array( $atom['subatoms'] ?? null ) ? $atom['subatoms'] : array() as $child ) {
			if ( is_array( $child ) ) {
				$found = array_merge( $found, ( $child['name'] ?? '' ) === $name ? array( $child ) : self::atoms( $child, $name ) );
			}
		}
		return $found;
	}

	/**
	 * Name of a codec without what getID3 puts before it, printable.
	 *
	 * @param mixed $codec Such as "V_VP9" or "avc1".
	 */
	private static function plain( $codec ): string {
		return (string) preg_replace( '/^[av]_|[^a-z0-9._ -]/', '', strtolower( NewsroomGuard::text( $codec ) ) );
	}

	/**
	 * Name of the codec, empty if there is none or one of them is not known.
	 *
	 * @param string[]             $codecs Codecs of all tracks.
	 * @param array<string,string> $names  Known ones.
	 */
	private static function known( array $codecs, array $names ): string {
		return $codecs && ! array_diff( $codecs, array_keys( $names ) ) ? $names[ reset( $codecs ) ] : '';
	}

	/**
	 * Plays the whole file once into nothing.
	 *
	 * @param string              $path  File.
	 * @param array<string,mixed> $facts Result of read() with type.
	 * @return string|\WP_Error Empty if it went well, else the reason why it is unchecked; an error for a broken file.
	 */
	private function decode( string $path, array $facts ) {
		$ffmpeg = ( new Host( $this->process ) )->ffmpeg();
		if ( '' === $ffmpeg || ! $this->process->allowed() ) {
			return self::NO_FFMPEG;
		}
		/**
		 * Filters how many seconds FFmpeg may take to play an uploaded video once.
		 *
		 * @param int $seconds Default 45.
		 */
		$timeout = max( 1, (int) apply_filters( 'anh_video_decode_seconds', self::DECODE_SECONDS ) );
		$command = array_merge(
			self::memory_limit(),
			array( $ffmpeg, '-hide_banner', '-nostdin', '-v', 'error', '-xerror', '-max_alloc', '536870912' ),
			// Only this file, read by a fixed reader, so it cannot name other files or addresses.
			array( '-threads', '2', '-max_pixels', (string) ( Limits::MAX_SIDE * Limits::MAX_SIDE ), '-protocol_whitelist', 'file', '-f', self::TYPES[ $facts['type'] ][1], '-i', $path ),
			array( '-map', '0:v:0', '-map', '0:a:0?', '-progress', 'pipe:1', '-f', 'null', '-' )
		);
		$start = microtime( true );
		try {
			$output = $this->process->run( $command, $timeout );
		} catch ( RenderException $error ) {
			if ( microtime( true ) - $start >= $timeout || preg_match( '/allocate memory|allocation|resource temporarily/i', $error->getMessage() ) ) {
				return self::TOO_LONG;
			}
			if ( ! preg_match( '/failed: .*\S/s', $error->getMessage() ) || preg_match( '/could not be started|decoder .*not found|shared libraries|unrecognized option|option not found|failed to (?:set|execute)/i', $error->getMessage() ) ) {
				return self::UNKNOWN; // The program has a problem, which says nothing about the file.
			}
			return self::damaged();
		}
		preg_match_all( '/^out_time_us=(\d+)$/m', $output, $times );
		$played = $times[1] ? (int) end( $times[1] ) / 1000000 : 0.0;
		return abs( $played - $facts['seconds'] ) > max( 1.0, $facts['seconds'] * 0.02 ) ? self::damaged() : '';
	}

	/**
	 * Start of a command that limits the memory of a program, empty where that is not possible.
	 *
	 * @return string[]
	 */
	private static function memory_limit(): array {
		$prlimit = '/usr/bin/prlimit';
		return @is_executable( $prlimit ) ? array( $prlimit, '--as=' . self::DECODE_BYTES ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- open_basedir would warn.
	}

	/**
	 * One line of the result.
	 *
	 * @param string $feature What was checked.
	 * @param string $reason  Why it is unchecked, empty if it passed.
	 * @return array{feature:string,result:string,reason:string}
	 */
	private static function result( string $feature, string $reason = '' ): array {
		return array(
			'feature' => $feature,
			'result'  => '' === $reason ? self::PASSED : self::UNCHECKED,
			'reason'  => $reason,
		);
	}

	/**
	 * Error for a file that cannot be played to its end.
	 */
	private static function damaged(): \WP_Error {
		return self::refuse( __( 'The video cannot be played to its end, so it is damaged. Save it again and upload the new file.', 'autonewshost' ) );
	}

	/**
	 * Error with a text for people.
	 *
	 * @param string $text Text.
	 */
	private static function refuse( string $text ): \WP_Error {
		return NewsroomGuard::invalid( array( $text ) );
	}
}

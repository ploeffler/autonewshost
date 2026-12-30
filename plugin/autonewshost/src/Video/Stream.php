<?php
/**
 * Hands out a file of the closed folder, also in parts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- files that are too large for the memory.

/**
 * The caller has checked the rights. A player asks for parts (header Range) to jump in a video.
 */
final class Stream {

	private const CHUNK = 262144;

	/**
	 * Answer with a file. Its content is sent when WordPress would print the answer.
	 *
	 * @param string $path  File.
	 * @param string $mime  Media type.
	 * @param string $range Header Range, empty for the whole file.
	 */
	public static function answer( string $path, string $mime, string $range ): \WP_REST_Response {
		$size = (int) filesize( $path );
		$part = self::part( $range, $size );
		$head = array(
			'Content-Type'            => $mime,
			'Accept-Ranges'           => 'bytes',
			'Content-Disposition'     => 'inline',
			'X-Content-Type-Options'  => 'nosniff',
			// Even if the address is opened by itself, nothing in the file can run.
			'Content-Security-Policy' => "default-src 'none'; media-src 'self'; style-src 'unsafe-inline'; sandbox",
		);
		if ( ! $part ) {
			return new \WP_REST_Response( null, 416, array( 'Content-Range' => 'bytes */' . $size ) );
		}
		list( $first, $last ) = $part;
		$partial              = self::readable( $range );
		$head                += array( 'Content-Length' => (string) ( $last - $first + 1 ) );
		if ( $partial ) {
			$head += array( 'Content-Range' => "bytes $first-$last/$size" );
		}
		$response = new \WP_REST_Response( null, $partial ? 206 : 200, $head );
		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $request ) use ( $response, $path, $first, $last ) {
				if ( $served || $result !== $response ) {
					return $served;
				}
				if ( 'HEAD' !== $request->get_method() ) {
					self::prepare_output();
					self::send( $path, $first, $last );
				}
				return true;
			},
			10,
			3
		);
		return $response;
	}

	/**
	 * First and last byte that are asked for.
	 *
	 * @param string $range Header Range.
	 * @param int    $size  Bytes of the file.
	 * @return array{0:int,1:int}|null Null if the file does not have this part. The whole file for a header that is not understood, as HTTP wants it.
	 */
	public static function part( string $range, int $size ): ?array {
		if ( ! self::readable( $range ) ) {
			return array( 0, $size - 1 );
		}
		preg_match( '/^bytes=(\d*)-(\d*)$/', $range, $m );
		if ( '' === $m[1] ) {
			// The last bytes.
			return (int) $m[2] > 0 ? array( max( 0, $size - (int) $m[2] ), $size - 1 ) : null;
		}
		return (int) $m[1] < $size ? array( (int) $m[1], '' === $m[2] ? $size - 1 : min( $size - 1, (int) $m[2] ) ) : null;
	}

	/**
	 * Whether a header names exactly one part.
	 *
	 * @param string $range Header Range.
	 */
	private static function readable( string $range ): bool {
		return preg_match( '/^bytes=(\d{0,18})-(\d{0,18})$/D', $range, $m ) && '' !== $m[1] . $m[2] && ( '' === $m[1] || '' === $m[2] || (int) $m[1] <= (int) $m[2] );
	}

	/**
	 * Lets the file go out as it is read: no time limit, no compression, no buffer.
	 */
	private static function prepare_output(): void {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged -- a slow connection may take long.
		}
		if ( ! headers_sent() ) {
			@ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.IniSet.Risky -- the length is announced.
		}
		while ( ob_get_level() > 0 && ob_end_clean() ) {
			continue;
		}
	}

	/**
	 * Prints a part of a file.
	 *
	 * @param string $path  File.
	 * @param int    $first First byte.
	 * @param int    $last  Last byte.
	 */
	public static function send( string $path, int $first, int $last ): void {
		$file = fopen( $path, 'rb' );
		if ( ! $file ) {
			return;
		}
		fseek( $file, $first );
		$left = $last - $first + 1;
		while ( $left > 0 && ! feof( $file ) && ! connection_aborted() ) {
			$bytes = (string) fread( $file, min( self::CHUNK, $left ) );
			$left -= strlen( $bytes );
			echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput -- a video, sent with its own media type.
			flush();
		}
		fclose( $file );
	}
}

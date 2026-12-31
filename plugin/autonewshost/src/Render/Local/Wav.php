<?php
/**
 * Joins WAV files without any program.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- streaming local temporary files.

/**
 * 16 bit PCM only. One part after the other is read, so memory stays small.
 */
final class Wav {

	/**
	 * Format and place of the samples.
	 *
	 * @param string $path File.
	 * @return array{channels:int,rate:int,offset:int,bytes:int}
	 * @throws RenderException If it is not a 16 bit PCM WAV file.
	 */
	public static function info( string $path ): array {
		clearstatcache( true, $path );
		$size = is_file( $path ) ? (int) filesize( $path ) : 0;
		$file = $size > 44 ? fopen( $path, 'rb' ) : false;
		if ( $file ) {
			try {
				$head   = (string) fread( $file, 12 );
				$format = null;
				if ( 'RIFF' === substr( $head, 0, 4 ) && 'WAVE' === substr( $head, 8, 4 ) ) {
					while ( ! feof( $file ) ) {
						$chunk = (string) fread( $file, 8 );
						if ( ! preg_match( '/^.{8}$/s', $chunk ) ) {
							break;
						}
						$length = unpack( 'V', substr( $chunk, 4 ) )[1];
						if ( 'fmt ' === substr( $chunk, 0, 4 ) && $length >= 16 ) {
							$format = unpack( 'vtype/vchannels/Vrate/Vbytes/valign/vbits', (string) fread( $file, 16 ) );
							fseek( $file, $length - 16 + ( $length & 1 ), SEEK_CUR );
						} elseif ( 'data' === substr( $chunk, 0, 4 ) ) {
							$offset = (int) ftell( $file );
							// A writer that streams may leave the length open.
							$bytes = min( $length, $size - $offset );
							if ( $format && 1 === $format['type'] && 16 === $format['bits'] && $format['channels'] > 0 && $format['rate'] > 0 && $bytes > 0 ) {
								return array(
									'channels' => $format['channels'],
									'rate'     => $format['rate'],
									'offset'   => $offset,
									'bytes'    => $bytes,
								);
							}
							break;
						} else {
							fseek( $file, $length + ( $length & 1 ), SEEK_CUR );
						}
					}
				}
			} finally {
				fclose( $file );
			}
		}
		throw new RenderException( 'The speech output is not a 16 bit PCM WAV file.' );
	}

	/**
	 * Makes a WAV file from raw 16 bit PCM of one channel.
	 *
	 * @param string $source Raw samples.
	 * @param string $target File to write.
	 * @param int    $rate   Samples per second.
	 * @throws RenderException If there are none or the file cannot be written.
	 */
	public static function from_pcm( string $source, string $target, int $rate ): void {
		clearstatcache( true, $source );
		$length = is_file( $source ) ? (int) filesize( $source ) & ~1 : 0;
		$in     = $length ? fopen( $source, 'rb' ) : false;
		$out    = $in ? fopen( $target, 'wb' ) : false;
		$copied = false;
		if ( $out ) {
			fwrite( $out, 'RIFF' . pack( 'V', 36 + $length ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . 'data' . pack( 'V', $length ) );
			$copied = stream_copy_to_stream( $in, $out, $length );
			fclose( $out );
		}
		if ( $in ) {
			fclose( $in );
		}
		if ( $copied !== $length || ! $length ) {
			throw new RenderException( 'The speech of the service cannot be read.' );
		}
	}

	/**
	 * Writes all parts into one file, each followed by a pause.
	 *
	 * @param string[] $parts  Files.
	 * @param string   $target File to write.
	 * @param float    $pause  Seconds of silence after each part.
	 * @return array<int,array{start:float,end:float}> When each part is spoken.
	 * @throws RenderException If the formats differ or the file cannot be written.
	 */
	public static function join( array $parts, string $target, float $pause = 0.35 ): array {
		$out = fopen( $target, 'wb' );
		if ( ! $out ) {
			throw new RenderException( 'The audio file cannot be written.' );
		}
		$times  = array();
		$shape  = null;
		$length = 0;
		try {
			fwrite( $out, str_repeat( "\0", 44 ) );
			foreach ( $parts as $part ) {
				$info    = self::info( $part );
				$shape ??= array( $info['channels'], $info['rate'] );
				if ( array( $info['channels'], $info['rate'] ) !== $shape ) {
					throw new RenderException( 'The speech parts have different audio formats.' );
				}
				$per_second = $shape[0] * $shape[1] * 2;
				$silence    = (int) round( $pause * $shape[1] ) * $shape[0] * 2;
				$in         = fopen( $part, 'rb' );
				$copied     = $in ? stream_copy_to_stream( $in, $out, $info['bytes'], $info['offset'] ) : false;
				if ( $in ) {
					fclose( $in );
				}
				if ( $copied !== $info['bytes'] || fwrite( $out, str_repeat( "\0", $silence ) ) !== $silence ) {
					throw new RenderException( 'The audio file cannot be written.' );
				}
				$times[] = array(
					'start' => $length / $per_second,
					'end'   => ( $length + $copied ) / $per_second,
				);
				$length += $copied + $silence;
			}
			if ( ! $shape ) {
				throw new RenderException( 'There is nothing to speak.' );
			}
			list( $channels, $rate ) = $shape;
			fseek( $out, 0 );
			fwrite( $out, 'RIFF' . pack( 'V', 36 + $length ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, $channels, $rate, $rate * $channels * 2, $channels * 2, 16 ) . 'data' . pack( 'V', $length ) );
		} finally {
			fclose( $out );
		}
		return $times;
	}
}

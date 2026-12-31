<?php
/**
 * Checks what the sandbox has made, without FFmpeg.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own temporary files.

/**
 * No video leaves this class unless the receipt names exactly what was sent, the file carries
 * the disclosure in its metadata, and every still picture of it shows the box with the words
 * at the bottom right. This server cannot read the video itself, so the still pictures are
 * trusted to be taken from it.
 */
final class Proof {

	private const STILLS = 5;

	/**
	 * Takes the video out of a result.
	 *
	 * @param string $zip         Result of Sandbox::fetch(); the caller deletes it.
	 * @param string $plan        Checksum of the plan that was sent.
	 * @param string $overlay     Words of the disclosure in the picture.
	 * @param string $description Words of the disclosure in the metadata.
	 * @param string $target      MP4 to write; only there if everything holds.
	 * @throws RenderException If something does not hold.
	 */
	public static function video( string $zip, string $plan, string $overlay, string $description, string $target ): void {
		$archive = new \ZipArchive();
		if ( true !== $archive->open( $zip ) ) {
			throw new RenderException( 'The result of the sandbox cannot be read.' );
		}
		$part = $target . '.part';
		try {
			$receipt = json_decode( (string) $archive->getFromName( 'receipt.json', 100000 ), true );
			if ( '' === $plan || ( $receipt['plan'] ?? '' ) !== $plan ) {
				throw new RenderException( 'The result of the sandbox does not belong to this order.' );
			}
			for ( $number = 1; $number <= self::STILLS; $number++ ) {
				$still = $archive->getFromName( 'still-' . $number . '.png', 20 * MB_IN_BYTES );
				if ( '' === $overlay || false === $still || ! self::labelled( $still, $overlay ) ) {
					throw new RenderException( 'The AI disclosure is not in the picture of the video from the sandbox.' );
				}
			}
			$entry = $archive->statName( 'media.mp4' );
			$from  = $entry && $entry['size'] > 0 && $entry['size'] <= Media::max_bytes() ? $archive->getStream( 'media.mp4' ) : false;
			$to    = $from ? fopen( $part, 'wb' ) : false;
			if ( ! $to || stream_copy_to_stream( $from, $to ) !== $entry['size'] ) {
				throw new RenderException( 'The video of the sandbox is missing or too large.' );
			}
			fclose( $from );
			fclose( $to );
			if ( '' === $description || ! self::contains( $part, $description ) ) {
				throw new RenderException( 'The AI disclosure is not in the metadata of the video from the sandbox.' );
			}
			if ( ! rename( $part, $target ) ) {
				throw new RenderException( 'The video cannot be stored.' );
			}
		} finally {
			$archive->close();
			if ( is_file( $part ) ) {
				wp_delete_file( $part );
			}
		}
	}

	/**
	 * Whether a picture shows a dark box with light letters where the disclosure stands: at the
	 * bottom right, a thirtieth of the height away from the edges.
	 *
	 * @param string $png     Picture.
	 * @param string $overlay Words, for the size of the letters.
	 */
	public static function labelled( string $png, string $overlay ): bool {
		$image = @imagecreatefromstring( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a broken picture is no proof.
		if ( ! $image ) {
			return false;
		}
		$width  = imagesx( $image );
		$height = imagesy( $image );
		$margin = intdiv( $height, 30 );
		// The smallest size any of the filters uses, so the area never leaves the box.
		$letter = (int) max( 8, min( min( $width, $height ) / 28, ( $width - 4 * $margin ) / ( 0.72 * max( 1, mb_strlen( $overlay ) ) ) ) );
		$left   = max( 0, $width - $margin - 3 * $letter );
		$top    = max( 0, $height - $margin - (int) ( 0.8 * $letter ) );
		$dark   = 0;
		$light  = 0;
		$count  = 0;
		for ( $y = $top; $y < $height - $margin; $y++ ) {
			for ( $x = $left; $x < $width - $margin; $x++ ) {
				$color  = imagecolorsforindex( $image, imagecolorat( $image, $x, $y ) );
				$value  = 0.299 * $color['red'] + 0.587 * $color['green'] + 0.114 * $color['blue'];
				$dark  += $value < 110 ? 1 : 0;
				$light += $value > 160 ? 1 : 0;
				++$count;
			}
		}
		imagedestroy( $image );
		return $count > 0 && $dark / $count >= 0.3 && $light / $count >= 0.05;
	}

	/**
	 * Whether a file holds these words, without reading all of it into memory.
	 *
	 * @param string $path  File.
	 * @param string $words Words.
	 */
	private static function contains( string $path, string $words ): bool {
		$file = fopen( $path, 'rb' );
		$kept = '';
		while ( $file && ! feof( $file ) ) {
			$kept .= (string) fread( $file, MB_IN_BYTES );
			if ( str_contains( $kept, $words ) ) {
				fclose( $file );
				return true;
			}
			$kept = substr( $kept, -strlen( $words ) );
		}
		if ( $file ) {
			fclose( $file );
		}
		return false;
	}
}

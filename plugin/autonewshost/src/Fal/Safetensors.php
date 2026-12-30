<?php
/**
 * Looks into the head of a .safetensors file.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

defined( 'ABSPATH' ) || exit;

/**
 * Such a file starts with the length of its head in 8 bytes and the head as JSON; the rest are
 * plain numbers. Only the head is read, and nothing in the file is ever run or unpacked. Other
 * formats can hold program code, so everything that does not fit exactly is refused.
 */
final class Safetensors {

	/**
	 * Largest file: 1 GB. Files that teach a face usually have 20 to 700 MB.
	 */
	public const MAX_BYTES = 1073741824;

	/**
	 * Bytes that are read first; nearly every head fits.
	 */
	public const FIRST = 262144;

	private const MAX_HEAD = 4194304;

	/**
	 * Entries of the head that can name the base model.
	 */
	private const HINTS = array( 'modelspec.architecture', 'ss_base_model_version', 'base_model', 'baseModel', 'ss_sd_model_name' );

	/**
	 * Checks a file.
	 *
	 * @param callable $read Gets a number of bytes and returns the file up to there, or a WP_Error.
	 * @param int      $size Size of the whole file.
	 * @return array{print:string,hint:string}|\WP_Error `print` tells files apart, `hint` is what the head says
	 *                                                  about the base model.
	 */
	public static function inspect( callable $read, int $size ) {
		if ( $size > self::MAX_BYTES ) {
			/* translators: %d: size in megabytes. */
			return self::error( sprintf( __( 'The file must not be larger than %d MB.', 'autonewshost' ), self::MAX_BYTES >> 20 ) );
		}
		$start = $size > 10 ? $read( min( $size, self::FIRST ) ) : '';
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$length = strlen( $start ) > 10 ? (int) unpack( 'P', $start )[1] : 0;
		if ( $length < 2 || $length > self::MAX_HEAD || $length + 8 > $size || '{' !== $start[8] ) {
			return self::error( __( 'This is no .safetensors file. Files of the kinds .ckpt, .pt and .bin can hold program code and are not accepted, not even renamed.', 'autonewshost' ) );
		}
		if ( strlen( $start ) < $length + 8 ) {
			$start = $read( $length + 8 );
			if ( is_wp_error( $start ) ) {
				return $start;
			}
		}
		$json = substr( $start, 8, $length );
		$head = strlen( $json ) === $length ? json_decode( $json, true, 8 ) : null;
		if ( ! is_array( $head ) || self::end( $head ) + $length + 8 !== $size ) {
			return self::error( __( 'The .safetensors file is damaged or incomplete.', 'autonewshost' ) );
		}
		return array(
			'print' => hash( 'sha256', $size . '|' . $json ),
			'hint'  => self::hint( $head['__metadata__'] ?? null ),
		);
	}

	/**
	 * Where the last block of numbers ends, counted from the end of the head.
	 *
	 * @param array<mixed> $head Head.
	 * @return int -9 if the head is not as it should be, which fits no file.
	 */
	private static function end( array $head ): int {
		unset( $head['__metadata__'] );
		$end = 0;
		foreach ( $head as $block ) {
			$place = is_array( $block ) && is_string( $block['dtype'] ?? null ) && is_array( $block['shape'] ?? null ) ? ( $block['data_offsets'] ?? null ) : null;
			if ( ! is_array( $place ) || ! is_int( $place[0] ?? null ) || ! is_int( $place[1] ?? null ) || $place[0] < 0 || $place[1] < $place[0] ) {
				return -9;
			}
			$end = max( $end, $place[1] );
		}
		return $end > 0 ? $end : -9;
	}

	/**
	 * What the head says about the base model.
	 *
	 * @param mixed $about Free entries of the head.
	 */
	private static function hint( $about ): string {
		foreach ( self::HINTS as $key ) {
			$text = is_array( $about ) && is_string( $about[ $key ] ?? null ) ? trim( sanitize_text_field( $about[ $key ] ) ) : '';
			if ( '' !== $text ) {
				return mb_substr( $text, 0, 100 );
			}
		}
		return '';
	}

	/**
	 * Error for people.
	 *
	 * @param string $text Message.
	 */
	private static function error( string $text ): \WP_Error {
		return new \WP_Error( 'anh_lora', $text );
	}
}

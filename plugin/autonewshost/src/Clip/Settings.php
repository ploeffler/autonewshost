<?php
/**
 * What a newsroom chooses for the clips of single stories.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_clip_settings_{newsroom}`: presenter, studio, format, length and a daily limit in
 * US dollars. Without a limit clips are locked.
 */
final class Settings {

	public const PORTRAIT  = '9:16';
	public const LANDSCAPE = '16:9';
	public const FORMATS   = array( self::PORTRAIT, self::LANDSCAPE );

	public const SECONDS     = 15;
	public const MIN_SECONDS = 10;
	public const MAX_SECONDS = 20;

	private const PREFIX = 'anh_clip_settings_';

	/**
	 * Stored values over defaults.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array{person:int,studio:int,format:string,seconds:int,daily_usd:float}
	 */
	public static function get( int $newsroom ): array {
		$saved = get_option( self::PREFIX . $newsroom, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$data  = array(
			'person'    => (int) ( $saved['person'] ?? 0 ),
			'studio'    => (int) ( $saved['studio'] ?? 0 ),
			'format'    => in_array( $saved['format'] ?? '', self::FORMATS, true ) ? $saved['format'] : self::PORTRAIT,
			'seconds'   => min( self::MAX_SECONDS, max( self::MIN_SECONDS, (int) ( $saved['seconds'] ?? self::SECONDS ) ) ),
			'daily_usd' => max( 0.0, (float) ( $saved['daily_usd'] ?? 0 ) ),
		);
		if ( ! isset( self::people( $newsroom )[ $data['person'] ] ) ) {
			$data['person'] = (int) array_key_first( self::people( $newsroom ) );
		}
		return $data;
	}

	/**
	 * Stores checked values; what is missing stays.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $input    Fields of get().
	 * @return true|string[] Errors.
	 */
	public static function save( int $newsroom, array $input ) {
		$data   = self::get( $newsroom );
		$choice = self::choice( $newsroom, $input + $data );
		$errors = is_string( $choice ) ? array( $choice ) : array();
		$daily  = $input['daily_usd'] ?? $data['daily_usd'];
		if ( ! is_numeric( $daily ) || (float) $daily < 0 || (float) $daily > 10000 ) {
			$errors[] = __( 'The daily limit must be a number of US dollars.', 'autonewshost' );
		}
		if ( $errors ) {
			return $errors;
		}
		update_option( self::PREFIX . $newsroom, $choice + array( 'daily_usd' => round( (float) $daily, 2 ) ), false );
		return true;
	}

	/**
	 * Checks a choice of presenter, studio, format and length.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $input    person, studio, format, seconds.
	 * @return array{person:int,studio:int,format:string,seconds:int}|string The choice, or what is wrong.
	 */
	public static function choice( int $newsroom, array $input ) {
		$person  = is_numeric( $input['person'] ?? null ) ? (int) $input['person'] : 0;
		$studio  = is_numeric( $input['studio'] ?? null ) ? (int) $input['studio'] : 0;
		$format  = is_string( $input['format'] ?? null ) ? $input['format'] : '';
		$seconds = is_numeric( $input['seconds'] ?? null ) ? (int) $input['seconds'] : 0;
		if ( $person && ! isset( self::people( $newsroom )[ $person ] ) ) {
			return __( 'This presenter does not work in this newsroom.', 'autonewshost' );
		}
		if ( $studio && ! isset( Studios::all()[ $studio ] ) ) {
			return __( 'This studio does not exist.', 'autonewshost' );
		}
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			return __( 'Choose the format 9:16 or 16:9.', 'autonewshost' );
		}
		if ( $seconds < self::MIN_SECONDS || $seconds > self::MAX_SECONDS ) {
			return __( 'A clip is 10 to 20 seconds long.', 'autonewshost' );
		}
		return compact( 'person', 'studio', 'format', 'seconds' );
	}

	/**
	 * Presenters of a newsroom.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array<int,string> Name by staff id.
	 */
	public static function people( int $newsroom ): array {
		$people = array();
		foreach ( Repository::staff( $newsroom, Roles::PRESENTER ) as $member ) {
			$people[ $member->id ] = $member->name;
		}
		return $people;
	}
}

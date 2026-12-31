<?php
/**
 * The newsletter settings of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\I18n\Language;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stored at the newsroom; off until somebody switches it on. Callers check the rights.
 */
final class Settings {

	public const META = 'anh_newsletter';

	/**
	 * Highest number of stories of one edition.
	 */
	public const MOST = 30;

	/**
	 * Values of a newsroom that has stored none. `weekday` is 1 (Monday) to 7, `since` the time
	 * the newsletter was switched on: no edition is made for a time before it.
	 *
	 * @return array{enabled:bool,weekday:int,time:string,language:string,max_stories:int,min_stories:int,virtual:bool,since:int}
	 */
	public static function defaults(): array {
		return array(
			'enabled'     => false,
			'weekday'     => 5,
			'time'        => '16:00',
			'language'    => '',
			'max_stories' => 10,
			'min_stories' => 3,
			'virtual'     => false,
			'since'       => 0,
		);
	}

	/**
	 * Settings of one newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{enabled:bool,weekday:int,time:string,language:string,max_stories:int,min_stories:int,virtual:bool,since:int}
	 */
	public static function get( int $newsroom ): array {
		$stored = get_post_meta( $newsroom, self::META, true );
		return array_merge( self::defaults(), array_intersect_key( is_array( $stored ) ? $stored : array(), self::defaults() ) );
	}

	/**
	 * Changes the fields that are given; wrong values are replaced by the nearest right one.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    Fields.
	 */
	public static function save( int $newsroom, array $input ): void {
		$old   = self::get( $newsroom );
		$value = array_merge( $old, array_intersect_key( $input, self::defaults() ) );

		$value['enabled']     = filter_var( $value['enabled'], FILTER_VALIDATE_BOOLEAN );
		$value['virtual']     = filter_var( $value['virtual'], FILTER_VALIDATE_BOOLEAN );
		$value['weekday']     = min( 7, max( 1, (int) $value['weekday'] ) );
		$value['time']        = is_string( $value['time'] ) && preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value['time'] ) ? $value['time'] : $old['time'];
		$value['language']    = is_string( $value['language'] ) && isset( Target::locales()[ $value['language'] ] ) ? $value['language'] : '';
		$value['max_stories'] = min( self::MOST, max( 1, (int) $value['max_stories'] ) );
		$value['min_stories'] = min( $value['max_stories'], max( 1, (int) $value['min_stories'] ) );
		$value['since']       = $value['enabled'] && ! $old['enabled'] ? time() : (int) $old['since'];

		update_post_meta( $newsroom, self::META, $value );
	}

	/**
	 * Language of the editions: the one chosen, else that of the newsroom, else of the website.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function language( int $newsroom ): string {
		$chosen = self::get( $newsroom )['language'];
		if ( '' !== $chosen ) {
			return $chosen;
		}
		$own = (string) Repository::find( $newsroom )?->language;
		return Language::of( '' !== $own ? $own : get_locale() );
	}
}

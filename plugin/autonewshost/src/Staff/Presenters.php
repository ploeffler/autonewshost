<?php
/**
 * Presenters of newsrooms and shows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Script\Script;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Readiness;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Presenters are virtual staff with the role "presenter". Name, images, voice
 * and state belong to the staff member; appearance, visual style, way of speaking, days on air
 * and the choice per show are stored here. Callers check capability and nonce before writing.
 */
final class Presenters {

	public const META_APPEARANCE = 'anh_appearance';
	public const META_WEEKDAYS   = 'anh_weekdays';
	public const META_SPEAKING   = 'anh_speaking_style';
	public const META_STYLE      = 'anh_visual_style';
	public const META_SHOW       = '_anh_presenters';
	public const META_LAST       = '_anh_last_presenter';

	/**
	 * Highest number of characters of the way of speaking.
	 */
	public const MAX_SPEAKING = 300;

	/**
	 * Description of the looks of a presenter.
	 *
	 * @param int $id Staff id.
	 */
	public static function appearance( int $id ): string {
		return (string) get_post_meta( $id, self::META_APPEARANCE, true );
	}

	/**
	 * Days on air, 1 (Monday) to 7; empty means every day.
	 *
	 * @param int $id Staff id.
	 * @return int[]
	 */
	public static function weekdays( int $id ): array {
		$days = get_post_meta( $id, self::META_WEEKDAYS, true );
		return is_array( $days ) ? self::days( $days ) : array();
	}

	/**
	 * How a presenter speaks, for the wording of the stories this one reads.
	 *
	 * @param int $id Staff id.
	 */
	public static function speaking_style( int $id ): string {
		return (string) get_post_meta( $id, self::META_SPEAKING, true );
	}

	/**
	 * Stores the way of speaking.
	 *
	 * @param int    $id    Staff id.
	 * @param string $style Description.
	 */
	public static function save_speaking_style( int $id, string $style ): void {
		update_post_meta( $id, self::META_SPEAKING, wp_slash( trim( mb_substr( sanitize_text_field( $style ), 0, self::MAX_SPEAKING ) ) ) );
	}

	/**
	 * The own visual style of a presenter. It goes along into every show and counts for the
	 * person only, not for the scene.
	 *
	 * @param int $id Staff id.
	 * @return array{style:string,style_text:string} As from Styles::sanitize(), empty for none.
	 */
	public static function style( int $id ): array {
		$meta = $id > 0 ? get_post_meta( $id, self::META_STYLE, true ) : array();
		return Styles::sanitize( $meta['style'] ?? '', $meta['style_text'] ?? '' );
	}

	/**
	 * Stores the own visual style.
	 *
	 * @param int    $id    Staff id.
	 * @param string $style Id, Styles::OWN or empty for none; an unknown one counts as none.
	 * @param string $text  Text of an own style.
	 */
	public static function save_style( int $id, string $style, string $text = '' ): void {
		$look = Styles::sanitize( $style, $text );
		if ( '' === $look['style'] ) {
			delete_post_meta( $id, self::META_STYLE );
			return;
		}
		update_post_meta( $id, self::META_STYLE, wp_slash( $look ) );
	}

	/**
	 * Stores looks and days on air.
	 *
	 * @param int    $id         Staff id.
	 * @param string $appearance Description.
	 * @param int[]  $weekdays   Days.
	 */
	public static function save( int $id, string $appearance, array $weekdays ): void {
		update_post_meta( $id, self::META_APPEARANCE, wp_slash( sanitize_textarea_field( $appearance ) ) );
		update_post_meta( $id, self::META_WEEKDAYS, self::days( $weekdays ) );
	}

	/**
	 * Presenters of a show, how they alternate and how many speak in one episode.
	 *
	 * @param int $show_id Show.
	 * @return array{ids:int[],mode:string,count:int}
	 */
	public static function of_show( int $show_id ): array {
		$meta = get_post_meta( $show_id, self::META_SHOW, true );
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'ids'   => array_values( array_map( 'intval', (array) ( $meta['ids'] ?? array() ) ) ),
			'mode'  => Rotation::ROTATE === ( $meta['mode'] ?? '' ) ? Rotation::ROTATE : Rotation::FIXED,
			'count' => max( 1, (int) ( $meta['count'] ?? 1 ) ),
		);
	}

	/**
	 * Stores the presenters of a show.
	 *
	 * @param int    $show_id Show.
	 * @param int[]  $ids     Staff ids; empty means all presenters of the newsroom.
	 * @param string $mode    Rotation::FIXED or Rotation::ROTATE.
	 * @param int    $count   Presenters in one episode.
	 */
	public static function save_show( int $show_id, array $ids, string $mode, int $count = 1 ): void {
		update_post_meta(
			$show_id,
			self::META_SHOW,
			array(
				'ids'   => array_values( array_unique( array_map( 'intval', $ids ) ) ),
				'mode'  => Rotation::ROTATE === $mode ? Rotation::ROTATE : Rotation::FIXED,
				'count' => max( 1, $count ),
			)
		);
	}

	/**
	 * The presenter of the next episode of a show. Deactivated ones are replaced.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @param int                 $time    Time of the broadcast.
	 */
	public static function choose( int $show_id, array $show, int $time ): ?StaffMember {
		return self::pick( $show_id, $show, $time, 1 )[0] ?? null;
	}

	/**
	 * Everybody who speaks in the next episode of a show: as many as the show asks for and
	 * its format allows, fewer if the newsroom does not have enough.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @param int                 $time    Time of the broadcast.
	 * @return StaffMember[]
	 */
	public static function cast( int $show_id, array $show, int $time ): array {
		$range = self::range( $show );
		return self::pick( $show_id, $show, $time, min( max( self::of_show( $show_id )['count'], $range['min'] ), $range['max'] ), $range['min'] );
	}

	/**
	 * What an episode lacks before it can be made: enough presenters, or a voice of their own
	 * for each of them. Only formats that need several presenters wait for that.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 * @param StaffMember[]       $cast Result of cast().
	 * @return string presenters, voices or empty.
	 */
	public static function missing( array $show, array $cast ): string {
		$least = self::range( $show )['min'];
		if ( $least < 2 ) {
			return '';
		}
		if ( count( $cast ) < $least ) {
			return 'presenters';
		}
		$language = Language::of( (string) ( $show['language'] ?? '' ) ?: (string) Repository::find( (int) $show['newsroom_id'] )?->language );
		$voices   = Voices::cast( $language, array_map( static fn( StaffMember $member ): string => $member->voice, $cast ) );
		return count( array_unique( $voices ) ) < count( $cast ) ? 'voices' : '';
	}

	/**
	 * How many people an episode cannot do without, for the texts that say why it waits.
	 *
	 * @param array<string,mixed> $show   Result of Show\Template::get().
	 * @param Script|null         $script Its script, if there is one.
	 */
	public static function needed( array $show, ?Script $script ): int {
		return max( self::range( $show )['min'], $script ? Speaker::needed( $script ) : 1 );
	}

	/**
	 * How many presenters the format of a show can have.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 * @return array{min:int,max:int}
	 */
	private static function range( array $show ): array {
		return Formats::presenters( Formats::load()[ $show['format'] ?? '' ] ?? array() );
	}

	/**
	 * Presenters of the next episode.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @param int                 $time    Time of the broadcast.
	 * @param int                 $count   How many are wanted.
	 * @param int                 $least   How many the episode cannot do without.
	 * @return StaffMember[]
	 */
	private static function pick( int $show_id, array $show, int $time, int $count, int $least = 1 ): array {
		$members = array();
		$days    = array();
		foreach ( Repository::staff( (int) ( $show['newsroom_id'] ?? 0 ), Roles::PRESENTER ) as $member ) {
			$members[ $member->id ] = $member;
			$days[ $member->id ]    = self::weekdays( $member->id );
		}
		$choice = self::of_show( $show_id );
		if ( Breaking::applies( $show ) ) {
			// Breaking news: whoever lacks a picture or a voice gives way to the deputy, before the text is written.
			$chosen = $choice['ids'] ? array_intersect_key( $days, array_flip( $choice['ids'] ) ) : $days;
			$ready  = array_filter( $chosen, static fn( int $id ): bool => ! Readiness::lacks( $id, $show ), ARRAY_FILTER_USE_KEY );
			$days   = $ready ? $ready : $days;
		}
		$ids = Rotation::pick_several(
			$days,
			$choice['ids'],
			$choice['mode'],
			(int) wp_date( 'N', $time ),
			(int) get_post_meta( $show_id, self::META_LAST, true ),
			$count,
			$least
		);
		return array_map( static fn( int $id ): StaffMember => $members[ $id ], $ids );
	}

	/**
	 * Valid, unique weekdays in order.
	 *
	 * @param mixed[] $days Raw values.
	 * @return int[]
	 */
	private static function days( array $days ): array {
		$days = array_unique( array_filter( array_map( 'intval', $days ), static fn( int $d ): bool => $d >= 1 && $d <= 7 ) );
		sort( $days );
		return $days;
	}
}

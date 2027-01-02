<?php
/**
 * Export of the configuration.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\ScheduleActions;
use Autonewshost\Approval\Policy;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Publish\ImageService;
use Autonewshost\Newsletter\Settings as Newsletter;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Publish\Feed\Retention as Archive;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Roles\Assignments;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\Videos;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Style\Store;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Retention settings (cleanup and archive), the station style, newsrooms with their virtual staff, studios without
 * their files, schedules, shows and the
 * newsdesk (see NewsdeskData) as one array for a JSON file. The own videos of a show are named, but not in the file. Only the fields named here are written: no keys, tokens or other
 * secrets, no media, no episodes. Of the people only e-mail address and roles in a newsroom are in it,
 * and only if an administrator exports.
 */
final class Export {

	public const FORMAT  = 'autonewshost-export';
	public const VERSION = 1;

	public const SHOW_FIELDS = array( 'title', 'format', 'length', 'max_items', 'sections', 'blocked_sources', 'blocked_terms', 'min_rating', 'include_contradictory', 'include_unverifiable', 'language', 'approval', 'channels', 'focus', 'style', 'style_text' );

	public const SCHEDULE_FIELDS = array( 'title', 'enabled', 'times', 'interval', 'from', 'to', 'weekdays', 'exceptions' );

	public const STUDIO_FIELDS = array( 'title', 'background_color', 'accent_color', 'station_name', 'logo_mode', 'presenter_position', 'source_position', 'subtitle_position', 'environment', 'style_text' );

	/**
	 * The whole configuration. Callers check the rights.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$newsrooms = array();
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			$newsrooms[] = self::newsroom( $id, $newsroom['active'] );
		}

		$schedules = array();
		foreach ( get_posts(
			array(
				'post_type'   => Schedules::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		) as $id ) {
			$schedules[] = array( 'ref' => (int) $id ) + array_intersect_key( Schedules::get( (int) $id ), array_flip( self::SCHEDULE_FIELDS ) );
		}

		$studios = array();
		foreach ( Studios::all() as $id => $studio ) {
			$studios[] = array( 'ref' => $id ) + array_intersect_key( $studio, array_flip( self::STUDIO_FIELDS ) ) + array(
				'scenes' => array_filter( array_map( static fn( array $scene ): array => array_filter( array( 'prompt' => $scene['prompt'] ) ), $studio['scenes'] ) ),
			);
		}

		$shows = array();
		foreach ( ScheduleActions::shows() as $id => $show ) {
			$shows[] = array_intersect_key( $show, array_flip( self::SHOW_FIELDS ) ) + array(
				'newsroom'      => (int) $show['newsroom_id'],
				'schedule'      => (int) $show['schedule_id'],
				'studio'        => (int) $show['studio_id'],
				'active'        => 'publish' === get_post_status( $id ),
				'policy'        => Policy::show( $id ),
				'max_month_usd' => Budget::monthly( $id ),
				'sound'         => Sound::of_show( (int) $id ),
				'picture'       => ImageService::of_show( (int) $id ),
				'videos'        => array_map( static fn( array $video ): array => array_diff_key( $video, array( 'id' => 0 ) ), Videos::get( $id ) ),
			);
		}

		return array(
			'format'         => self::FORMAT,
			'version'        => self::VERSION,
			'plugin_version' => ANH_VERSION,
			'exported_at'    => gmdate( 'c' ),
			'retention'      => Retention::all(),
			'archive_days'   => Archive::days(),
			'station_style'  => Store::active_version() ? array_diff_key( Store::active(), array_fill_keys( array( 'logo', 'images' ), 0 ) ) : null,
			'newsrooms'      => $newsrooms,
			'studios'        => $studios,
			'schedules'      => $schedules,
			'shows'          => $shows,
			'newsdesk'       => NewsdeskData::data(),
		);
	}

	/**
	 * One newsroom with its staff.
	 *
	 * @param int  $id     Newsroom.
	 * @param bool $active Whether it is active.
	 * @return array<string,mixed>
	 */
	private static function newsroom( int $id, bool $active ): array {
		$list  = static function ( string $meta ) use ( $id ): array {
			$value = get_post_meta( $id, $meta, true );
			return is_array( $value ) ? $value : array();
		};
		$staff = array();
		foreach ( Repository::staff( $id, null, false ) as $member ) {
			$staff[] = array(
				'name'           => $member->name,
				'role'           => $member->role,
				'biography'      => (string) get_post_field( 'post_content', $member->id ),
				'voice'          => (string) get_post_meta( $member->id, Repository::META_VOICE, true ),
				'speaking_style' => Presenters::speaking_style( $member->id ),
				'motion_prompt'  => Repository::motion_prompt( $member->id ),
				'duties'         => (array) ( get_post_meta( $member->id, Repository::META_DUTIES, true ) ?: array() ),
				'active'         => $member->active,
			) + Presenters::style( $member->id );
		}
		return array(
			'ref'         => $id,
			'key'         => (string) get_post_meta( $id, Repository::META_KEY, true ),
			'name'        => (string) get_post_field( 'post_title', $id ),
			'description' => (string) get_post_field( 'post_content', $id ),
			'ressorts'    => $list( Repository::META_RESSORTS ),
			'language'    => (string) get_post_meta( $id, Repository::META_LANGUAGE, true ),
			'style'       => array_intersect_key( $list( Repository::META_STYLE ), Repository::STYLE_FIELDS ),
			'active'      => $active,
			'policy'      => Policy::newsroom( $id ),
			'research'    => ResearchSettings::get( $id ),
			'newsletter'  => array_diff_key( Newsletter::get( $id ), array( 'since' => 0 ) ),
			'sound'       => Sound::of_newsroom( $id ),
			'picture'     => ImageService::of_newsroom( $id ),
			'staff'       => $staff,
		) + ( current_user_can( 'manage_options' ) ? array( 'people' => self::people( $id ) ) : array() );
	}

	/**
	 * E-mail address and roles of the people with a role in a newsroom.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array<int,array{email:string,roles:string[]}>
	 */
	private static function people( int $newsroom ): array {
		$people = array();
		foreach ( Access::members( $newsroom ) as $user ) {
			$roles = Assignments::roles( (int) $user->ID, $newsroom );
			if ( $roles && '' !== $user->user_email ) {
				$people[] = array(
					'email' => $user->user_email,
					'roles' => $roles,
				);
			}
		}
		return $people;
	}
}

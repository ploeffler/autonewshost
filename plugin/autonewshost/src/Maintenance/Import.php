<?php
/**
 * Import of an exported configuration.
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
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Publish\Feed\Retention as Archive;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\PostType as StudioType;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Style\Store;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and updates, never removes. Existing entries are recognised by key or name
 * (newsrooms), role and name (staff), and title (schedules, studios, shows). The whole file is
 * checked before anything is written. Callers check the rights, except for the roles of people:
 * they are only taken over if an administrator asks for it, and only for accounts that exist.
 */
final class Import {

	public const MAX_BYTES = 2097152;

	/**
	 * Imports the content of an export file.
	 *
	 * @param string $json   File content.
	 * @param bool   $people Whether to take over the roles of people.
	 * @return array{newsrooms:int,people:int,people_unknown:int,people_left_out:int,staff:int,schedules:int,studios:int,shows:int,style:bool,newsdesk:array{sources:int,topics:int,settings:int}|null}|\WP_Error Newsdesk is null if it is off or not in the file.
	 */
	public static function from_json( string $json, bool $people = false ) {
		$data = strlen( $json ) <= self::MAX_BYTES ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || Export::FORMAT !== ( $data['format'] ?? '' ) ) {
			return NewsroomGuard::invalid( array( __( 'This is not an Autonewshost export file.', 'autonewshost' ) ) );
		}
		if ( Export::VERSION !== ( $data['version'] ?? null ) ) {
			return NewsroomGuard::invalid( array( __( 'This export file has a version that this plugin cannot read. Update Autonewshost and try again.', 'autonewshost' ) ) );
		}
		$errors = self::check( $data );
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}

		$people    = $people && current_user_can( 'manage_options' );
		$unknown   = array();
		$count     = array(
			'newsrooms'       => 0,
			'staff'           => 0,
			'people'          => 0,
			'people_unknown'  => 0,
			'people_left_out' => 0,
			'schedules'       => 0,
			'studios'         => 0,
			'shows'           => 0,
			'style'           => false,
		);
		$rooms     = array();
		$inactive  = array();
		$schedules = array();
		$studios   = array( 0 => 0 );
		foreach ( self::entries( $data, 'newsrooms' ) as $entry ) {
			$id = self::newsroom( $entry );
			if ( ! $id ) {
				return self::failed();
			}
			$rooms[ (int) $entry['ref'] ] = $id;
			++$count['newsrooms'];
			foreach ( self::entries( $entry, 'staff' ) as $member ) {
				$count['staff'] += self::member( $id, $member ) ? 1 : 0;
			}
			// After the team: switching the research on may add a member who is missing.
			self::research( $id, $entry );
			self::media( $id, 0, $entry );
			// Switched on here: no edition is made for a time before the import.
			if ( is_array( $entry['newsletter'] ?? null ) ) {
				Newsletter::save( $id, array_diff_key( $entry['newsletter'], array( 'since' => 0 ) ) );
			}
			foreach ( self::entries( $entry, 'people' ) as $person ) {
				$email = sanitize_email( self::text( $person['email'] ?? '' ) );
				$user  = $people && '' !== $email ? get_user_by( 'email', $email ) : false;
				if ( ! $people ) {
					++$count['people_left_out'];
				} elseif ( ! $user ) {
					$unknown[ strtolower( $email ) ] = true;
				} else {
					$count['people'] += self::roles( $id, (int) $user->ID, $person ) ? 1 : 0;
				}
			}
			if ( empty( $entry['active'] ) && Seeder::DEFAULT_KEY !== ( $entry['key'] ?? '' ) ) {
				$inactive[] = $id;
			}
		}
		foreach ( self::entries( $data, 'schedules' ) as $entry ) {
			$title    = sanitize_text_field( self::text( $entry['title'] ?? '' ) );
			$existing = self::by_title( Schedules::POST_TYPE, $title );
			$saved    = Schedules::save( array_intersect_key( $entry, array_flip( Export::SCHEDULE_FIELDS ) ), $existing );
			if ( is_wp_error( $saved ) ) {
				return self::failed();
			}
			$schedules[ (int) $entry['ref'] ] = (int) $saved;
			++$count['schedules'];
		}
		if ( is_array( $data['station_style'] ?? null ) ) {
			$draft = Store::draft();
			if ( is_wp_error( Store::publish( self::style( $data['station_style'] ) ) ) ) {
				return self::failed();
			}
			if ( $draft ) {
				Store::save_draft( $draft ); // Publishing drops it.
			}
			$count['style'] = true;
		}
		foreach ( self::entries( $data, 'studios' ) as $entry ) {
			$studio = self::studio( $entry );
			$saved  = Studios::save( $studio, (int) ( $studio['id'] ?? 0 ) );
			if ( is_wp_error( $saved ) ) {
				return self::failed();
			}
			$studios[ (int) $entry['ref'] ] = $saved;
			++$count['studios'];
		}
		foreach ( self::entries( $data, 'shows' ) as $entry ) {
			// Files of older versions do not have it.
			$studio = isset( $entry['studio'] ) ? $studios[ (int) self::text( $entry['studio'] ) ] ?? null : null;
			if ( ! self::show( $entry, $rooms[ (int) $entry['newsroom'] ], $schedules[ (int) ( $entry['schedule'] ?? 0 ) ] ?? 0, $studio ) ) {
				return self::failed();
			}
			++$count['shows'];
		}
		$count['people_unknown'] = count( $unknown );

		$count['newsdesk'] = empty( $data['newsdesk'] ) ? null : NewsdeskData::import( $data['newsdesk'], $rooms );
		// Last, so that staff and shows could still be added to them.
		foreach ( $inactive as $id ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
		}
		if ( is_array( $data['retention'] ?? null ) ) {
			Retention::save( $data['retention'] );
		}
		if ( is_int( $data['archive_days'] ?? null ) ) {
			Archive::save( $data['archive_days'] );
		}
		return $count;
	}

	/**
	 * Problems of the file.
	 *
	 * @param array<string,mixed> $data Decoded file.
	 * @return string[]
	 */
	private static function check( array $data ): array {
		$errors = array();
		$rooms  = array();
		foreach ( self::entries( $data, 'newsrooms' ) as $entry ) {
			if ( '' === sanitize_text_field( self::text( $entry['name'] ?? '' ) ) || ! is_int( $entry['ref'] ?? null ) ) {
				$errors[] = __( 'A newsroom has no name or reference.', 'autonewshost' );
				continue;
			}
			$rooms[ $entry['ref'] ] = true;
			foreach ( self::entries( $entry, 'staff' ) as $member ) {
				if ( '' === sanitize_text_field( self::text( $member['name'] ?? '' ) ) || ! Roles::exists( self::text( $member['role'] ?? '' ) ) ) {
					$errors[] = __( 'A staff member has no name or an unknown role.', 'autonewshost' );
				}
			}
		}
		foreach ( self::entries( $data, 'schedules' ) as $entry ) {
			$plan          = Plan::sanitize( $entry );
			$plan['title'] = sanitize_text_field( self::text( $entry['title'] ?? '' ) );
			if ( ! is_int( $entry['ref'] ?? null ) ) {
				$errors[] = __( 'A schedule has no reference.', 'autonewshost' );
			}
			$errors = array_merge( $errors, Plan::validate( $plan ) );
		}
		if ( is_array( $data['station_style'] ?? null ) ) {
			$wrong  = Store::check( Store::sanitize( self::style( $data['station_style'] ) ) );
			$errors = $wrong ? array_merge( $errors, $wrong->get_error_data() ) : $errors;
		}
		foreach ( self::entries( $data, 'studios' ) as $entry ) {
			if ( ! is_int( $entry['ref'] ?? null ) || $entry['ref'] < 1 ) {
				$errors[] = __( 'A studio has no reference.', 'autonewshost' );
			}
			$errors = array_merge( $errors, Studios::validate( Studios::sanitize( self::studio( $entry ) ) ) );
		}
		foreach ( self::entries( $data, 'shows' ) as $entry ) {
			if ( ! isset( $rooms[ (int) ( $entry['newsroom'] ?? 0 ) ] ) ) {
				$errors[] = __( 'A show belongs to a newsroom that is not in the file.', 'autonewshost' );
			}
			$errors = array_merge( $errors, Template::validate( Template::sanitize( array( 'newsroom_id' => 1 ) + $entry ) ) );
		}
		return array_values( array_unique( $errors ) );
	}

	/**
	 * Creates or updates a newsroom. It is active afterwards.
	 *
	 * @param array<string,mixed> $entry Entry of the file.
	 * @return int Id, 0 on failure.
	 */
	private static function newsroom( array $entry ): int {
		$key  = sanitize_key( self::text( $entry['key'] ?? '' ) );
		$name = sanitize_text_field( self::text( $entry['name'] ) );
		$id   = 0;
		foreach ( NewsroomGuard::newsrooms() as $existing => $room ) {
			if ( '' !== $key && get_post_meta( $existing, Repository::META_KEY, true ) === $key ) {
				$id = $existing;
				break;
			}
			if ( ! $id && $room['name'] === $name ) {
				$id = $existing;
			}
		}
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
		}
		$fields = array_intersect_key( $entry, array_flip( array( 'name', 'description', 'ressorts', 'language', 'style' ) ) );
		if ( '' !== $key ) {
			$fields['key'] = $key;
		}
		$saved = Repository::save_newsroom( $id ? array( 'id' => $id ) + $fields : $fields );
		if ( ! $saved || ! ServiceAccount::ensure( $saved ) ) {
			return 0;
		}
		Policy::save_newsroom( $saved, (array) ( $entry['policy'] ?? array() ) );
		return $saved;
	}

	/**
	 * Takes over the settings of the counter-research.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $entry    Entry of the newsroom in the file.
	 */
	private static function research( int $newsroom, array $entry ): void {
		if ( ! is_array( $entry['research'] ?? null ) ) {
			return;
		}
		// Without the connections the switch stays off; the rest is taken over.
		if ( is_wp_error( ResearchSettings::save( $newsroom, $entry['research'] ) ) ) {
			ResearchSettings::save( $newsroom, array_diff_key( $entry['research'], array( 'enabled' => 0 ) ) );
		}
	}

	/**
	 * Takes over the sound and picture choice of a newsroom or of a show.
	 *
	 * A service that costs money is only switched on with the right to manage the site; a value the
	 * plugin does not know is left out, so an older file cannot break the choice.
	 *
	 * @param int                 $newsroom Newsroom of the entry.
	 * @param int                 $show     Show, 0 for the newsroom itself.
	 * @param array<string,mixed> $entry    Entry of the file.
	 */
	private static function media( int $newsroom, int $show, array $entry ): void {
		$may_pay = current_user_can( 'manage_options' );
		if ( is_string( $entry['sound'] ?? null ) ) {
			$show > 0 ? Sound::save_show( $show, $entry['sound'], $may_pay ) : Sound::save_newsroom( $newsroom, $entry['sound'], $may_pay );
		}
		if ( is_string( $entry['picture'] ?? null ) ) {
			$show > 0 ? ImageService::save_show_choice( $show, $entry['picture'], $may_pay ) : ImageService::save_newsroom_choice( $newsroom, $entry['picture'], $may_pay );
		}
	}

	/**
	 * Creates or updates a virtual staff member.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $entry    Entry of the file.
	 */
	private static function member( int $newsroom, array $entry ): bool {
		$fields = array_intersect_key( $entry, array_flip( array( 'name', 'role', 'biography', 'voice', 'duties' ) ) );
		$name   = sanitize_text_field( self::text( $entry['name'] ) );
		foreach ( Repository::staff( $newsroom, self::text( $entry['role'] ), false ) as $member ) {
			if ( $member->name === $name ) {
				$fields['id'] = $member->id;
				break;
			}
		}
		$saved = Repository::save_staff(
			$fields + array(
				'newsroom_id' => $newsroom,
				'active'      => ! empty( $entry['active'] ),
			)
		);
		// Files of older versions do not have it.
		if ( $saved && isset( $entry['speaking_style'] ) ) {
			Presenters::save_speaking_style( $saved, self::text( $entry['speaking_style'] ) );
		}
		if ( $saved && isset( $entry['motion_prompt'] ) ) {
			Repository::save_motion_prompt( $saved, self::text( $entry['motion_prompt'] ) );
		}
		if ( $saved && isset( $entry['style'] ) ) {
			Presenters::save_style( $saved, self::text( $entry['style'] ), self::text( $entry['style_text'] ?? '' ) );
		}
		return (bool) $saved;
	}

	/**
	 * Gives a person the roles of the file in a newsroom, in place of the ones held there.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $user_id  User.
	 * @param array<string,mixed> $entry    Entry of the file.
	 */
	private static function roles( int $newsroom, int $user_id, array $entry ): bool {
		$actor = Actor::real( get_current_user_id() );
		$roles = array_values( array_intersect( array_keys( Definitions::all() ), array_filter( (array) ( $entry['roles'] ?? array() ), 'is_string' ) ) );
		if ( ! $roles || '' !== Grants::refusal( $actor, $newsroom, $roles, $user_id ) || ! Assignments::set( $user_id, $newsroom, $roles ) ) {
			return false;
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'roles_changed', compact( 'user_id', 'roles' ) );
		return true;
	}

	/**
	 * The station style of the file with the logo that is here, because the file has no media.
	 *
	 * @param array<string,mixed> $entry Entry of the file.
	 * @return array<string,mixed> For Store::publish().
	 */
	private static function style( array $entry ): array {
		return array(
			'logo'   => Store::active()['logo'],
			'images' => array(),
		) + $entry;
	}

	/**
	 * A studio of the file, laid over the one with the same name. Its files stay.
	 *
	 * @param array<string,mixed> $entry Entry of the file.
	 * @return array<string,mixed> For Studios::save(); `id` if it exists.
	 */
	private static function studio( array $entry ): array {
		$stored = Studios::get( self::by_title( StudioType::NAME, sanitize_text_field( self::text( $entry['title'] ?? '' ) ) ) );
		$studio = array_intersect_key( $entry, array_flip( Export::STUDIO_FIELDS ) ) + ( $stored ? $stored : Studios::defaults() );

		if ( 'own' === $studio['logo_mode'] && ! $studio['media']['logo']['id'] ) {
			$studio['logo_mode'] = 'plugin'; // The file has no logo.
		}
		foreach ( Studios::SCENES as $scene ) {
			if ( isset( $entry['scenes'][ $scene ]['prompt'] ) ) {
				$studio['scenes'][ $scene ]['prompt'] = $entry['scenes'][ $scene ]['prompt'];
			}
		}
		return $studio;
	}

	/**
	 * Creates or updates a show.
	 *
	 * @param array<string,mixed> $entry    Entry of the file.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $schedule Schedule, 0 for none.
	 * @param int|null            $studio   Studio, 0 for the standard studio, null to leave it as it is.
	 */
	private static function show( array $entry, int $newsroom, int $schedule, ?int $studio ): bool {
		$title = sanitize_text_field( self::text( $entry['title'] ?? '' ) );
		$id    = 0;
		foreach ( ScheduleActions::shows() as $existing => $show ) {
			if ( (int) $show['newsroom_id'] === $newsroom && $show['title'] === $title ) {
				$id = $existing;
				break;
			}
		}
		$stored = $id ? Template::get( $id ) : Template::defaults();
		$fields = array_intersect_key( $entry, array_flip( Export::SHOW_FIELDS ) ) + array(
			'newsroom_id' => $newsroom,
			'schedule_id' => $schedule,
			'studio_id'   => $studio ?? (int) $stored['studio_id'],
		);
		if ( ! isset( $entry['style'] ) ) {
			// Files of older versions do not have it.
			$fields = array_intersect_key( $stored, array_flip( array( 'style', 'style_text' ) ) ) + $fields;
		}
		$saved = Template::save( $fields, $id );
		if ( is_wp_error( $saved ) ) {
			return false;
		}
		if ( isset( $entry['videos'] ) ) {
			Videos::save( $saved, self::videos( self::entries( $entry, 'videos' ), Videos::get( $id ), (array) Template::get( $saved ) ) );
		}
		Policy::save_show( $saved, (array) ( $entry['policy'] ?? array() ) );
		// The daily limit is part of the policy; this adds the monthly one.
		Budget::save( $saved, (string) Policy::show( $saved )['max_cost_usd'], self::text( $entry['max_month_usd'] ?? '' ) );
		self::media( $newsroom, $saved, $entry );
		if ( empty( $entry['active'] ) ) {
			wp_update_post(
				array(
					'ID'          => $saved,
					'post_status' => 'draft',
				)
			);
		}
		return true;
	}

	/**
	 * Own videos of a show. The files are not in the export: a video the show has already is
	 * recognized by its title, any other one stays as a gap that the show names until somebody fills it.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries of the file.
	 * @param array<int,array<string,mixed>> $present Videos of the show up to now.
	 * @param array<string,mixed>            $show    Show.
	 * @return array<int,array<string,mixed>>
	 */
	private static function videos( array $entries, array $present, array $show ): array {
		$ids  = array_column( $present, 'id', 'title' );
		$list = array();
		foreach ( array_slice( $entries, 0, Videos::MOST ) as $entry ) {
			$name    = array( 'title' => sanitize_text_field( self::text( $entry['title'] ?? '' ) ) );
			$name    = array( 'id' => $ids[ $name['title'] ] ?? 0 ) + $name;
			$checked = Videos::check( $name + $entry, $show, $name + $entry );
			// With impossible values, at least the gap stays.
			$list[] = is_wp_error( $checked ) ? $name : $checked;
		}
		return $list;
	}

	/**
	 * Id of a published post with exactly this title, 0 if none.
	 *
	 * @param string $type  Post type.
	 * @param string $title Title.
	 */
	private static function by_title( string $type, string $title ): int {
		$ids = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'title'       => $title,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}

	/**
	 * The arrays of a list in the file.
	 *
	 * @param array<string,mixed> $data Data.
	 * @param string              $key  List.
	 * @return array<int,array<string,mixed>>
	 */
	private static function entries( array $data, string $key ): array {
		return array_values( array_filter( (array) ( $data[ $key ] ?? array() ), 'is_array' ) );
	}

	/**
	 * A scalar as string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Writing failed half way.
	 */
	private static function failed(): \WP_Error {
		return NewsroomGuard::invalid( array( __( 'The import stopped because an entry could not be saved. Entries before it were imported.', 'autonewshost' ) ) );
	}
}

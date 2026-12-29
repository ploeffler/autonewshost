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
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Publish\Feed\Retention as Archive;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and updates, never removes. Existing entries are recognised by key or name
 * (newsrooms), role and name (staff), and title (schedules, shows). The whole file is
 * checked before anything is written. Callers check the rights.
 */
final class Import {

	public const MAX_BYTES = 2097152;

	/**
	 * Imports the content of an export file.
	 *
	 * @param string $json File content.
	 * @return array{newsrooms:int,staff:int,schedules:int,shows:int,newsdesk:array{sources:int,topics:int,settings:int}|null}|\WP_Error Newsdesk is null if it is off or not in the file.
	 */
	public static function from_json( string $json ) {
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

		$count     = array(
			'newsrooms' => 0,
			'staff'     => 0,
			'schedules' => 0,
			'shows'     => 0,
		);
		$rooms     = array();
		$inactive  = array();
		$schedules = array();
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
		foreach ( self::entries( $data, 'shows' ) as $entry ) {
			if ( ! self::show( $entry, $rooms[ (int) $entry['newsroom'] ], $schedules[ (int) ( $entry['schedule'] ?? 0 ) ] ?? 0 ) ) {
				return self::failed();
			}
			++$count['shows'];
		}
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
		return (bool) $saved;
	}

	/**
	 * Creates or updates a show.
	 *
	 * @param array<string,mixed> $entry    Entry of the file.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $schedule Schedule, 0 for none.
	 */
	private static function show( array $entry, int $newsroom, int $schedule ): bool {
		$title = sanitize_text_field( self::text( $entry['title'] ?? '' ) );
		$id    = 0;
		foreach ( ScheduleActions::shows() as $existing => $show ) {
			if ( (int) $show['newsroom_id'] === $newsroom && $show['title'] === $title ) {
				$id = $existing;
				break;
			}
		}
		$fields = array_intersect_key( $entry, array_flip( Export::SHOW_FIELDS ) ) + array(
			'newsroom_id' => $newsroom,
			'schedule_id' => $schedule,
			// Studios are not part of the file.
			'studio_id'   => $id ? (int) Template::get( $id )['studio_id'] : 0,
		);
		$saved  = Template::save( $fields, $id );
		if ( is_wp_error( $saved ) ) {
			return false;
		}
		Policy::save_show( $saved, (array) ( $entry['policy'] ?? array() ) );
		// The daily limit is part of the policy; this adds the monthly one.
		Budget::save( $saved, (string) Policy::show( $saved )['max_cost_usd'], self::text( $entry['max_month_usd'] ?? '' ) );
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

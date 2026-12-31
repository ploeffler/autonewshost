<?php
/**
 * Imports the configuration of the former Python version.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\ScheduleActions;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

defined( 'ABSPATH' ) || exit;

/**
 * Only adds. A newsroom with the same name, a staff member with the same name and role,
 * and a show or schedule with the same title stay as they are. A dry run writes nothing.
 * Callers check the rights.
 */
final class Migrator {

	public const MAX_BYTES = 1048576;

	/**
	 * Runs the import.
	 *
	 * @param string $json  Content of `config.json`.
	 * @param bool   $apply False for a dry run.
	 * @return array{applied:bool,items:array<int,array{type:string,name:string,status:string}>,notes:string[],not_imported:string[]}|\WP_Error
	 *         Status of an item is "create" (dry run), "created", "exists" or "failed".
	 */
	public static function run( string $json, bool $apply = false ) {
		$config = strlen( $json ) <= self::MAX_BYTES ? json_decode( $json, true ) : null;
		if ( ! is_array( $config ) || ( ! isset( $config['title'] ) && ! isset( $config['shows'] ) ) ) {
			return NewsroomGuard::invalid( array( __( 'This is not a configuration file of the Python version (config.json).', 'autonewshost' ) ) );
		}
		$source = Config::read( $config );
		$report = array(
			'applied'      => $apply,
			'items'        => array(),
			'notes'        => $source['notes'],
			'not_imported' => $source['not_imported'],
		);

		$name     = $source['newsroom']['name'];
		$newsroom = 0;
		$active   = true;
		foreach ( NewsroomGuard::newsrooms() as $id => $existing ) {
			if ( $existing['name'] === $name ) {
				$newsroom = $id;
				$active   = $existing['active'];
				break;
			}
		}
		$is_new = ! $newsroom;
		if ( $is_new && $apply ) {
			$newsroom = Repository::save_newsroom( $source['newsroom'] );
			if ( ! $newsroom || ! ServiceAccount::ensure( $newsroom ) ) {
				self::add( $report, 'newsroom', $name, 'failed' );
				return $report;
			}
		}
		self::add( $report, 'newsroom', $name, self::status( $is_new, $apply ) );
		if ( ! $active ) {
			/* translators: %s: name of a newsroom. */
			$report['notes'][] = sprintf( __( 'The newsroom "%s" is deactivated. Nothing was added to it.', 'autonewshost' ), $name );
			return $report;
		}

		$staff = self::staff( $report, $source['presenters'], $newsroom, $is_new, $apply );
		foreach ( $source['shows'] as $show ) {
			self::show( $report, $show, $newsroom, $name, $staff, $apply );
		}
		return $report;
	}

	/**
	 * Adds the presenters; a new newsroom also gets a virtual member for every other role.
	 *
	 * @param array<string,mixed>                            $report     Report, extended.
	 * @param array<string,array{name:string,voice:string}>  $presenters Presenters of the file.
	 * @param int                                            $newsroom   Newsroom, 0 in a dry run of a new one.
	 * @param bool                                           $is_new     Whether the newsroom is new.
	 * @param bool                                           $apply      Whether to write.
	 * @return array<string,int> Staff id by key of the presenter.
	 */
	private static function staff( array &$report, array $presenters, int $newsroom, bool $is_new, bool $apply ): array {
		$existing = array();
		foreach ( Repository::staff( $newsroom, Roles::PRESENTER, false ) as $member ) {
			$existing[ $member->name ] = $member->id;
		}
		$ids   = array();
		$added = array();
		foreach ( $presenters as $key => $presenter ) {
			$name = $presenter['name'];
			if ( isset( $added[ $name ] ) ) {
				$ids[ $key ] = $added[ $name ];
				continue;
			}
			$id     = $existing[ $name ] ?? 0;
			$status = self::status( ! $id, $apply );
			if ( ! $id && $apply ) {
				$id     = Repository::save_staff(
					array(
						'newsroom_id' => $newsroom,
						'role'        => Roles::PRESENTER,
					) + $presenter
				);
				$status = $id ? $status : 'failed';
			}
			$ids[ $key ]    = $id;
			$added[ $name ] = $id;
			self::add( $report, 'presenter', $name, $status );
		}
		if ( $is_new ) {
			foreach ( Roles::standard() as $role => $label ) {
				if ( Roles::PRESENTER === $role && $presenters ) {
					continue;
				}
				/* translators: %s: role, e.g. "Editor". */
				$name   = sprintf( __( 'Virtual staff: %s', 'autonewshost' ), $label );
				$status = self::status( true, $apply );
				if ( $apply && ! Repository::save_staff(
					array(
						'newsroom_id' => $newsroom,
						'role'        => $role,
						'name'        => $name,
					)
				) ) {
					$status = 'failed';
				}
				self::add( $report, 'staff', $name, $status );
			}
		}
		return $ids;
	}

	/**
	 * Adds one show with its schedule and presenters.
	 *
	 * @param array<string,mixed> $report   Report, extended.
	 * @param array<string,mixed> $show     Entry of Config::read().
	 * @param int                 $newsroom Newsroom, 0 in a dry run of a new one.
	 * @param string              $room     Name of the newsroom.
	 * @param array<string,int>   $staff    Staff ids of the presenters.
	 * @param bool                $apply    Whether to write.
	 */
	private static function show( array &$report, array $show, int $newsroom, string $room, array $staff, bool $apply ): void {
		$title = $show['data']['title'];
		if ( $newsroom ) {
			foreach ( ScheduleActions::shows() as $existing ) {
				if ( (int) $existing['newsroom_id'] === $newsroom && $existing['title'] === $title ) {
					self::add( $report, 'show', $title, 'exists' );
					return;
				}
			}
		}

		$schedule = 0;
		if ( $show['schedule'] ) {
			$name     = sanitize_text_field( $room . ': ' . $title );
			$schedule = self::schedule_id( $name );
			$status   = self::status( ! $schedule, $apply );
			if ( ! $schedule && $apply ) {
				$saved    = Schedules::save( array( 'title' => $name ) + $show['schedule'] );
				$schedule = is_wp_error( $saved ) ? 0 : (int) $saved;
				$status   = $schedule ? $status : 'failed';
			}
			self::add( $report, 'schedule', $name, $status );
		}

		$status = self::status( true, $apply );
		if ( $apply ) {
			$saved = Template::save(
				array(
					'newsroom_id' => $newsroom,
					'schedule_id' => $schedule,
				) + $show['data']
			);
			if ( is_wp_error( $saved ) ) {
				$status            = 'failed';
				$report['notes'][] = $title . ': ' . $saved->get_error_message();
			} elseif ( $show['presenters'] ) {
				$ids = array_filter( array_map( static fn( string $key ): int => $staff[ $key ] ?? 0, $show['presenters'] ) );
				Presenters::save_show( (int) $saved, $ids, count( $ids ) > 1 ? Rotation::ROTATE : Rotation::FIXED );
			}
		}
		self::add( $report, 'show', $title, $status );
	}

	/**
	 * Id of the schedule with this title, 0 if none.
	 *
	 * @param string $title Title.
	 */
	private static function schedule_id( string $title ): int {
		$ids = get_posts(
			array(
				'post_type'   => Schedules::POST_TYPE,
				'post_status' => 'publish',
				'title'       => $title,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}

	/**
	 * Status of an item.
	 *
	 * @param bool $missing Whether it does not exist yet.
	 * @param bool $apply   Whether this run writes.
	 */
	private static function status( bool $missing, bool $apply ): string {
		if ( ! $missing ) {
			return 'exists';
		}
		return $apply ? 'created' : 'create';
	}

	/**
	 * Adds a line to the report.
	 *
	 * @param array<string,mixed> $report Report.
	 * @param string              $type   Kind of entry.
	 * @param string              $name   Name or title.
	 * @param string              $status Status.
	 */
	private static function add( array &$report, string $type, string $name, string $status ): void {
		$report['items'][] = array(
			'type'   => $type,
			'name'   => $name,
			'status' => $status,
		);
	}
}

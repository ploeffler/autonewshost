<?php
/**
 * Changes to schedules and to the shows that follow them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Like ShowActions: rights and input are checked here, the nonce by the caller.
 *
 * A schedule belongs to no newsroom, but changing it changes when its shows run.
 * So the actor needs `anh_manage_schedule` in the newsroom of every show that
 * follows the schedule or is added to it.
 */
final class ScheduleActions {

	/**
	 * Creates a schedule ($id 0) or changes it, and sets which published shows follow it.
	 * Deactivated shows keep their assignment.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input Form fields; times and dates as text, `shows` as list of ids.
	 * @param int                 $id    Schedule id, 0 for a new one.
	 * @return int|\WP_Error Schedule id.
	 */
	public static function save( Actor $actor, array $input, int $id = 0 ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SCHEDULE, null );
		if ( $denied ) {
			return $denied;
		}
		if ( $id && ! Schedules::get( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This schedule does not exist.', 'autonewshost' ) ) );
		}
		$errors   = array();
		$selected = array();
		foreach ( array_unique( array_map( 'absint', (array) ( $input['shows'] ?? array() ) ) ) as $show_id ) {
			$show = Template::get( $show_id );
			if ( ! $show || 'publish' !== get_post_status( $show_id ) ) {
				$errors[] = __( 'Only active shows can be assigned to a schedule.', 'autonewshost' );
				continue;
			}
			$selected[ $show_id ] = $show;
		}
		$assigned = $id ? self::assigned( $id ) : array();
		foreach ( $assigned + $selected as $show ) {
			$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SCHEDULE, (int) $show['newsroom_id'] );
			if ( $denied ) {
				return $denied;
			}
		}

		$interval = trim( NewsroomGuard::text( $input['interval'] ?? '' ) );
		if ( '' !== $interval && ! ctype_digit( $interval ) ) {
			$errors[] = __( 'The interval must be a whole number of minutes.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( array_values( array_unique( $errors ) ) );
		}
		$from  = self::time( NewsroomGuard::text( $input['from'] ?? '' ) );
		$to    = self::time( NewsroomGuard::text( $input['to'] ?? '' ) );
		$saved = Schedules::save(
			array(
				'title'      => NewsroomGuard::text( $input['title'] ?? '' ),
				'enabled'    => ! empty( $input['enabled'] ),
				'times'      => array_map( array( self::class, 'time' ), self::words( $input['times'] ?? '' ) ),
				'interval'   => (int) $interval,
				'from'       => '' === $from ? '00:00' : $from,
				'to'         => '' === $to ? '23:59' : $to,
				'weekdays'   => (array) ( $input['weekdays'] ?? array() ),
				'exceptions' => self::words( $input['exceptions'] ?? '' ),
			),
			$id
		);
		if ( is_wp_error( $saved ) ) {
			return NewsroomGuard::invalid( (array) $saved->get_error_data() );
		}
		NewsroomGuard::log( $actor, 'schedule', (int) $saved, $id ? 'updated' : 'created' );

		foreach ( $assigned as $show_id => $show ) {
			if ( ! isset( $selected[ $show_id ] ) && 'publish' === get_post_status( $show_id ) ) {
				self::assign( $actor, $show_id, 0 );
			}
		}
		foreach ( $selected as $show_id => $show ) {
			if ( (int) $show['schedule_id'] !== (int) $saved ) {
				self::assign( $actor, $show_id, (int) $saved );
			}
		}
		return (int) $saved;
	}

	/**
	 * Sets the schedule of one show.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $show     Show id.
	 * @param int   $schedule Schedule id, 0 for none.
	 * @return int|\WP_Error Show id.
	 */
	public static function follow( Actor $actor, int $show, int $schedule ) {
		$template = Template::get( $show );
		if ( ! $template ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SCHEDULE, (int) $template['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		if ( $schedule && ! Schedules::get( $schedule ) ) {
			return NewsroomGuard::invalid( array( __( 'This schedule does not exist.', 'autonewshost' ) ) );
		}
		if ( $schedule && 'publish' !== get_post_status( $show ) ) {
			return NewsroomGuard::invalid( array( __( 'Only active shows can be assigned to a schedule.', 'autonewshost' ) ) );
		}
		self::assign( $actor, $show, $schedule );
		return $show;
	}

	/**
	 * Shows that follow a schedule, deactivated ones included.
	 *
	 * @param int $schedule Schedule id.
	 * @return array<int,array<string,mixed>> Show id => template.
	 */
	public static function assigned( int $schedule ): array {
		return array_filter( self::shows(), static fn( array $show ): bool => (int) $show['schedule_id'] === $schedule );
	}

	/**
	 * All shows, deactivated ones included.
	 *
	 * @return array<int,array<string,mixed>> Show id => template.
	 */
	public static function shows(): array {
		$shows = array();
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		) as $show_id ) {
			$show = Template::get( (int) $show_id );
			if ( $show ) {
				$shows[ (int) $show_id ] = $show;
			}
		}
		return $shows;
	}

	/**
	 * Changes the schedule of one show.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $show     Show id.
	 * @param int   $schedule Schedule id, 0 for none.
	 */
	private static function assign( Actor $actor, int $show, int $schedule ): void {
		Template::set_schedule( $show, $schedule );
		NewsroomGuard::log( $actor, 'show', $show, 'scheduled', array( 'schedule_id' => $schedule ) );
	}

	/**
	 * Entries separated by spaces, commas, semicolons or line breaks.
	 *
	 * @param mixed $input Text.
	 * @return string[]
	 */
	private static function words( mixed $input ): array {
		return (array) preg_split( '/[\s,;]+/', NewsroomGuard::text( $input ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * "7:00" as "07:00"; anything else unchanged, for the validation.
	 *
	 * @param string $time Entered time.
	 */
	private static function time( string $time ): string {
		$time = trim( $time );
		return preg_match( '/^\d:\d\d$/', $time ) ? "0$time" : $time;
	}
}

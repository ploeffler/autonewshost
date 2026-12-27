<?php
/**
 * Screens of the schedules.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Health;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;

defined( 'ABSPATH' ) || exit;

/**
 * List and editor of the schedules, shown on the page "Schedule" above the health check.
 */
final class SchedulePages {

	/**
	 * Address of a screen.
	 *
	 * @param array<string,int|string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => Health::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Prints the screen the query asks for.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::MANAGE_SCHEDULE, null ) ) {
			return;
		}
		$schedule = isset( $_GET['schedule'] ) ? sanitize_key( wp_unslash( $_GET['schedule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		if ( '' !== $schedule ) {
			self::edit( $actor, (int) $schedule );
		} else {
			self::index( $actor );
		}
		NewsroomForm::end();
	}

	/**
	 * Translated weekdays, Monday first.
	 *
	 * @return array<int,string>
	 */
	private static function weekdays(): array {
		global $wp_locale;
		$days = array();
		foreach ( range( 1, 7 ) as $day ) {
			$days[ $day ] = $wp_locale->get_weekday( $day % 7 );
		}
		return $days;
	}

	/**
	 * All schedules and the health of the tick.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function index( Actor $actor ): void {
		NewsroomForm::start( __( 'Schedules', 'autonewshost' ), self::url( array( 'schedule' => 'new' ) ), __( 'Add schedule', 'autonewshost' ) );
		$shows = ScheduleActions::shows();
		$posts = get_posts(
			array(
				'post_type'   => Schedules::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Title', 'autonewshost' ), __( 'Shows', 'autonewshost' ), __( 'Next time', 'autonewshost' ), __( 'State', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$now = time();
		foreach ( $posts as $post ) {
			$plan  = Schedules::get( (int) $post->ID );
			$names = array();
			foreach ( $shows as $show_id => $show ) {
				if ( (int) $show['schedule_id'] === (int) $post->ID && NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) ) {
					$names[] = 'publish' === get_post_status( $show_id )
						? $show['title']
						/* translators: %s: title of a show. */
						: sprintf( __( '%s (deactivated)', 'autonewshost' ), $show['title'] );
				}
			}
			$next = Plan::slots( $plan, wp_timezone(), $now, $now + 8 * DAY_IN_SECONDS );
			echo '<tr><td><strong><a href="' . esc_url( self::url( array( 'schedule' => (int) $post->ID ) ) ) . '">' . esc_html( $plan['title'] ) . '</a></strong></td>';
			echo '<td>' . esc_html( $names ? implode( ', ', $names ) : '–' ) . '</td>';
			echo '<td>' . esc_html( $next ? wp_date( 'Y-m-d H:i T', $next[0] ) : '–' ) . '</td>';
			echo '<td>' . esc_html( $plan['enabled'] ? __( 'Active', 'autonewshost' ) : __( 'Paused', 'autonewshost' ) ) . '</td></tr>';
		}
		if ( ! $posts ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No schedules yet.', 'autonewshost' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Health check', 'autonewshost' ) . '</h2>';
		Health::panel();
	}

	/**
	 * Editor of one schedule, new ($id 0) or existing.
	 *
	 * @param Actor $actor Who looks.
	 * @param int   $id    Schedule id.
	 */
	private static function edit( Actor $actor, int $id ): void {
		$plan = $id ? Schedules::get( $id ) : Plan::defaults();
		NewsroomForm::start( $plan && $id ? $plan['title'] : __( 'Schedule', 'autonewshost' ) );
		if ( ! $plan ) {
			echo '<p>' . esc_html__( 'This schedule does not exist.', 'autonewshost' ) . '</p>';
			return;
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All schedules', 'autonewshost' ) . '</a></p>';

		$newsrooms = NewsroomGuard::newsrooms();
		$options   = array();
		$checked   = array();
		$paused    = array();
		$editable  = true;
		foreach ( ScheduleActions::shows() as $show_id => $show ) {
			$newsroom = (int) $show['newsroom_id'];
			$allowed  = Matrix::allowed( $actor, Capabilities::MANAGE_SCHEDULE, $newsroom );
			$follows  = $id && (int) $show['schedule_id'] === $id;
			$editable = $editable && ( ! $follows || $allowed );
			$active   = 'publish' === get_post_status( $show_id );
			if ( $follows && ! $active && NewsroomGuard::sees( $actor, $newsroom ) ) {
				$paused[] = $show['title'];
			}
			if ( ! $active || ! $allowed ) {
				continue;
			}
			$label = $show['title'] . ' (' . ( $newsrooms[ $newsroom ]['name'] ?? '–' ) . ')';
			$other = $follows ? array() : Schedules::get( (int) $show['schedule_id'] );
			if ( $other ) {
				/* translators: 1: show, 2: title of its current schedule. */
				$label = sprintf( __( '%1$s, now follows "%2$s"', 'autonewshost' ), $label, $other['title'] );
			}
			$options[ $show_id ] = $label;
			if ( $follows ) {
				$checked[] = $show_id;
			}
		}
		if ( ! $editable ) {
			echo '<p class="description">' . esc_html__( 'Shows of other newsrooms follow this schedule, so you cannot change it.', 'autonewshost' ) . '</p>';
		}

		$values = NewsroomForm::values( 'anh_save_schedule_' . $id, $plan + array( 'shows' => $checked ), array( 'enabled', 'weekdays', 'shows' ) );
		$join   = static fn( $value ): string => is_array( $value ) ? implode( ' ', $value ) : NewsroomGuard::text( $value );

		NewsroomForm::open( 'anh_save_schedule', $id, $editable );
		NewsroomForm::input( 'title', __( 'Title', 'autonewshost' ), $values['title'] );
		NewsroomForm::checkbox( 'enabled', __( 'State', 'autonewshost' ), $values['enabled'], __( 'Active', 'autonewshost' ) );
		NewsroomForm::input(
			'times',
			__( 'Fixed times', 'autonewshost' ),
			$join( $values['times'] ),
			/* translators: %s: time zone of the site. */
			sprintf( __( 'HH:MM, separated by spaces, in the time zone of the site (%s).', 'autonewshost' ), wp_timezone_string() )
		);
		NewsroomForm::input( 'interval', __( 'Every … minutes', 'autonewshost' ), $values['interval'], __( 'Additional times at this interval; 0 switches it off.', 'autonewshost' ), 'number' );
		NewsroomForm::input( 'from', __( 'Interval from', 'autonewshost' ), $values['from'] );
		NewsroomForm::input( 'to', __( 'Interval to', 'autonewshost' ), $values['to'] );
		NewsroomForm::checkboxes( 'weekdays', __( 'Weekdays', 'autonewshost' ), array_map( 'intval', (array) $values['weekdays'] ), self::weekdays() );
		NewsroomForm::input( 'exceptions', __( 'Days without a show', 'autonewshost' ), $join( $values['exceptions'] ), __( 'YYYY-MM-DD, separated by spaces.', 'autonewshost' ) );
		if ( $options ) {
			NewsroomForm::checkboxes( 'shows', __( 'Shows', 'autonewshost' ), array_map( 'intval', (array) $values['shows'] ), $options );
		}
		NewsroomForm::close( $editable, __( 'Save', 'autonewshost' ) );
		if ( $paused ) {
			/* translators: %s: titles of shows. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Deactivated and therefore not produced: %s', 'autonewshost' ), implode( ', ', $paused ) ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Only active shows are planned. Times before the last change are not made up.', 'autonewshost' ) . '</p>';
	}
}

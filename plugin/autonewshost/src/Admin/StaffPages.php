<?php
/**
 * Screen of presenters and of the people of newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Matrix;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

defined( 'ABSPATH' ) || exit;

/**
 * One block per newsroom the actor sees: presenters, the choice per show and
 * the roles of people. What may not be changed is shown read-only.
 */
final class StaffPages {

	public const SLUG = 'anh-staff';

	/**
	 * Address of the screen.
	 */
	public static function url(): string {
		return add_query_arg( array( 'page' => self::SLUG ), admin_url( 'admin.php' ) );
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW, null ) ) {
			return;
		}
		NewsroomForm::start( __( 'Presenters and people', 'autonewshost' ) );
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( ! $newsroom['active'] || ! NewsroomGuard::sees( $actor, $id ) ) {
				continue;
			}
			echo '<h2>' . esc_html( $newsroom['name'] ) . '</h2>';
			self::presenters( $actor, $id );
			self::shows( $actor, $id );
			self::people( $actor, $id );
		}
		NewsroomForm::end();
	}

	/**
	 * One form per presenter.
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $newsroom Newsroom id.
	 */
	private static function presenters( Actor $actor, int $newsroom ): void {
		$editable = Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		echo '<h3>' . esc_html__( 'Presenters', 'autonewshost' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Add, rename or deactivate presenters on the newsroom screen. A deactivated presenter is replaced by another one.', 'autonewshost' ) . ' <a href="' . esc_url( NewsroomPages::url( array( 'newsroom' => $newsroom ) ) ) . '">' . esc_html__( 'Open the newsroom', 'autonewshost' ) . '</a></p>';
		$members = Repository::staff( $newsroom, Roles::PRESENTER, false );
		if ( ! $members ) {
			echo '<p>' . esc_html__( 'This newsroom has no presenter.', 'autonewshost' ) . '</p>';
		}
		foreach ( $members as $member ) {
			echo '<h4><a href="' . esc_url( NewsroomPages::url( array( 'staff' => $member->id ) ) ) . '">' . esc_html( $member->name ) . '</a>';
			if ( ! $member->active ) {
				echo ' <em>(' . esc_html__( 'Deactivated', 'autonewshost' ) . ')</em>';
			}
			echo '</h4>';
			foreach ( $member->images as $image ) {
				echo wp_get_attachment_image( $image, array( 80, 80 ) );
			}
			NewsroomForm::open( 'anh_save_presenter', $member->id, $editable );
			NewsroomForm::input( 'voice', __( 'Voice identifier', 'autonewshost' ), $member->voice );
			NewsroomForm::textarea( 'appearance', __( 'Appearance', 'autonewshost' ), Presenters::appearance( $member->id ) );
			NewsroomForm::checkboxes( 'weekdays', __( 'Days on air', 'autonewshost' ), array_map( 'strval', Presenters::weekdays( $member->id ) ), self::weekdays() );
			NewsroomForm::close( $editable, __( 'Save presenter', 'autonewshost' ) );
		}
	}

	/**
	 * One form per show of the newsroom.
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $newsroom Newsroom id.
	 */
	private static function shows( Actor $actor, int $newsroom ): void {
		$editable = Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom );
		$options  = array();
		foreach ( Repository::staff( $newsroom, Roles::PRESENTER ) as $member ) {
			$options[ (string) $member->id ] = $member->name;
		}
		echo '<h3>' . esc_html__( 'Presenters of the shows', 'autonewshost' ) . '</h3>';
		$rows = 0;
		foreach ( ScheduleActions::shows() as $id => $show ) {
			if ( (int) $show['newsroom_id'] !== $newsroom ) {
				continue;
			}
			++$rows;
			$choice = Presenters::of_show( $id );
			echo '<h4>' . esc_html( $show['title'] ) . '</h4>';
			NewsroomForm::open( 'anh_save_show_presenters', $id, $editable );
			NewsroomForm::checkboxes( 'presenters', __( 'Presenters', 'autonewshost' ), array_map( 'strval', $choice['ids'] ), $options );
			NewsroomForm::select(
				'mode',
				__( 'Change', 'autonewshost' ),
				$choice['mode'],
				array(
					Rotation::FIXED  => __( 'Always the first one', 'autonewshost' ),
					Rotation::ROTATE => __( 'Take turns, episode by episode', 'autonewshost' ),
				),
				__( 'Nobody ticked means all presenters of the newsroom. If none of the ticked ones can appear, another presenter steps in.', 'autonewshost' )
			);
			NewsroomForm::close( $editable, __( 'Save choice', 'autonewshost' ) );
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'This newsroom has no show.', 'autonewshost' ) . '</p>';
		}
	}

	/**
	 * Roles of the people of the newsroom (optional).
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $newsroom Newsroom id.
	 */
	private static function people( Actor $actor, int $newsroom ): void {
		if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom ) ) {
			return;
		}
		$editable = current_user_can( 'promote_users' );
		$options  = array();
		foreach ( Definitions::all() as $key => $role ) {
			$options[ $key ] = Roles::all()[ $key ] ?? $role['name'];
		}
		echo '<h3>' . esc_html__( 'Roles of people (optional)', 'autonewshost' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'A role counts in every newsroom the person is assigned to. Changing roles needs the WordPress right to change user roles. People are removed from a newsroom on the newsroom screen.', 'autonewshost' ) . '</p>';
		foreach ( Access::members( $newsroom ) as $user ) {
			echo '<h4>' . esc_html( $user->display_name ) . '</h4>';
			NewsroomForm::open( 'anh_save_access', $newsroom, $editable && current_user_can( 'promote_user', $user->ID ) );
			printf( '<input type="hidden" name="user_id" value="%d">', (int) $user->ID );
			NewsroomForm::checkboxes( 'roles', __( 'Roles', 'autonewshost' ), Access::roles( (int) $user->ID ), $options );
			NewsroomForm::close( $editable && current_user_can( 'promote_user', $user->ID ), __( 'Save roles', 'autonewshost' ) );
		}
		if ( $editable ) {
			echo '<h4>' . esc_html__( 'Add a person', 'autonewshost' ) . '</h4>';
			NewsroomForm::open( 'anh_save_access', $newsroom );
			NewsroomForm::input( 'login', __( 'User name or e-mail address', 'autonewshost' ), '' );
			NewsroomForm::checkboxes( 'roles', __( 'Roles', 'autonewshost' ), array(), $options );
			NewsroomForm::close( true, __( 'Assign user', 'autonewshost' ) );
		}
	}

	/**
	 * Names of the weekdays, Monday first.
	 *
	 * @return array<string,string>
	 */
	private static function weekdays(): array {
		global $wp_locale;
		$names = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$names[ (string) $day ] = $wp_locale->get_weekday( $day % 7 );
		}
		return $names;
	}
}

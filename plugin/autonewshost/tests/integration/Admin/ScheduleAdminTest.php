<?php
/**
 * Schedule form inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Menu;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomModule;
use Autonewshost\Admin\ScheduleActions;
use Autonewshost\Admin\SchedulePages;
use Autonewshost\Admin\ShowActions;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Health;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

/**
 * Creating schedules and assigning shows to them.
 */
class ScheduleAdminTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		Schedules::register_post_type();
		Schema::create_tables();
		update_option( Schema::OPTION, (string) Schema::VERSION );
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->other    = Repository::save_newsroom( array( 'name' => 'Other' ) );
	}

	public function tear_down(): void {
		Actor::reset();
		$_GET = array();
		parent::tear_down();
	}

	private function person( string $role ): Actor {
		$user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
		Membership::set( $user_id, array( $this->newsroom ) );
		wp_set_current_user( $user_id );
		return Actor::real( $user_id );
	}

	private function show( ?int $newsroom = null, string $title = 'Evening' ): int {
		return Template::save(
			array(
				'title'       => $title,
				'newsroom_id' => $newsroom ?? $this->newsroom,
			)
		);
	}

	private function input( array $change = array() ): array {
		return $change + array(
			'title'   => 'Daily',
			'enabled' => '1',
			'times'   => '18:00, 7:00',
			'from'    => '',
			'to'      => '',
		);
	}

	private function render( array $query = array() ): string {
		$_GET = $query;
		ob_start();
		SchedulePages::render();
		return (string) ob_get_clean();
	}

	public function test_editor_creates_assigns_and_removes(): void {
		$editor = $this->person( 'editor' );
		$show   = $this->show();
		$date   = get_post( $show )->post_date_gmt;

		$id = NewsroomModule::run(
			$editor,
			'anh_save_schedule',
			0,
			$this->input(
				array(
					'weekdays'   => array( '1', '5' ),
					'exceptions' => "2027-01-01\n2027-05-01",
					'shows'      => array( (string) $show ),
				)
			)
		);
		$this->assertIsInt( $id );
		$plan = Schedules::get( $id );
		$this->assertSame( array( '07:00', '18:00' ), $plan['times'] );
		$this->assertSame( array( 1, 5 ), $plan['weekdays'] );
		$this->assertSame( array( '2027-01-01', '2027-05-01' ), $plan['exceptions'] );
		$this->assertSame( $id, Template::get( $show )['schedule_id'] );
		$this->assertSame( $date, get_post( $show )->post_date_gmt );

		$this->assertSame( $id, ScheduleActions::save( $editor, $this->input( array( 'enabled' => '' ) ), $id ) );
		$this->assertFalse( Schedules::get( $id )['enabled'] );
		$this->assertSame( 0, Template::get( $show )['schedule_id'] );
	}

	public function test_assigned_show_is_planned_by_the_tick(): void {
		$editor = $this->person( 'editor' );
		$show   = $this->show();
		$id     = ScheduleActions::save(
			$editor,
			$this->input(
				array(
					'times'    => '',
					'interval' => '5',
					'shows'    => array( $show ),
				)
			)
		);
		$result = Schedule::tick( 'cli', time() + 600 );
		$this->assertCount( 1, $result['jobs'] );
		$this->assertSame( $show, (int) Jobs::get( $result['jobs'][0] )['payload']['show_id'] );
		$this->assertIsInt( $id );
	}

	public function test_deactivated_shows_cannot_be_added_and_keep_their_schedule(): void {
		$editor = $this->person( 'editor_in_chief' );
		$show   = $this->show();
		$id     = ScheduleActions::save( $editor, $this->input( array( 'shows' => array( $show ) ) ) );
		ShowActions::set_active( $editor, $show, false );

		$result = ScheduleActions::save( $editor, $this->input( array( 'shows' => array( $show ) ) ), $id );
		$this->assertWPError( $result );
		$this->assertSame( NewsroomGuard::INVALID, $result->get_error_code() );

		$this->assertSame( $id, ScheduleActions::save( $editor, $this->input(), $id ) );
		$this->assertSame( $id, Template::get( $show )['schedule_id'] );
		$this->assertSame( 'draft', get_post_status( $show ) );
		$this->assertStringContainsString( 'Deactivated and therefore not produced: Evening', $this->render( array( 'schedule' => (string) $id ) ) );
	}

	public function test_rights_are_checked_per_newsroom(): void {
		$editor  = $this->person( 'editor' );
		$foreign = $this->show( $this->other, 'Foreign' );

		$result = ScheduleActions::save( $editor, $this->input( array( 'shows' => array( $foreign ) ) ) );
		$this->assertWPError( $result );
		$this->assertSame( NewsroomGuard::FORBIDDEN, $result->get_error_code() );

		$id = ScheduleActions::save( $editor, $this->input() );
		Template::set_schedule( $foreign, $id );
		$result = ScheduleActions::save( $editor, $this->input( array( 'times' => '09:00' ) ), $id );
		$this->assertSame( NewsroomGuard::FORBIDDEN, $result->get_error_code() );
		$this->assertSame( array( '07:00', '18:00' ), Schedules::get( $id )['times'] );
		$html = $this->render( array( 'schedule' => (string) $id ) );
		$this->assertStringNotContainsString( 'Foreign', $html );
		$this->assertStringContainsString( '<fieldset disabled>', $html );

		$observer = $this->person( 'observer' );
		$this->assertSame( NewsroomGuard::FORBIDDEN, ScheduleActions::save( $observer, $this->input() )->get_error_code() );
		$this->assertSame( '', $this->render() );
	}

	public function test_invalid_input_is_reported(): void {
		$editor = $this->person( 'editor' );
		foreach (
			array(
				array( 'title' => '' ),
				array( 'times' => '25:00' ),
				array( 'interval' => 'often' ),
				array( 'interval' => '1' ),
				array( 'exceptions' => '01.01.2027' ),
			) as $change
		) {
			$result = ScheduleActions::save( $editor, $this->input( $change ) );
			$this->assertWPError( $result, (string) wp_json_encode( $change ) );
			$this->assertSame( NewsroomGuard::INVALID, $result->get_error_code() );
		}
	}

	public function test_page_lists_schedules_form_and_health_check(): void {
		$editor = $this->person( 'editor' );
		$show   = $this->show();
		NewsroomModule::register();
		Health::register();
		$this->assertSame( array( SchedulePages::class, 'render' ), Menu::pages()[ Health::SLUG ]['callback'] );

		$id   = ScheduleActions::save( $editor, $this->input( array( 'shows' => array( $show ) ) ) );
		$list = $this->render();
		$this->assertStringContainsString( 'Daily', $list );
		$this->assertStringContainsString( 'Evening', $list );
		$this->assertStringContainsString( 'Health check', $list );
		$form = $this->render( array( 'schedule' => (string) $id ) );
		$this->assertStringContainsString( 'value="07:00 18:00"', $form );
		$this->assertMatchesRegularExpression( '/name="shows\[\]" value="' . $show . '" checked/', $form );
		$this->assertStringContainsString( 'anh_save_schedule', $form );
	}
}

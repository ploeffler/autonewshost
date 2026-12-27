<?php
/**
 * Cost limits, numbers and the overview inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\CostsActions;
use Autonewshost\Admin\CostsModule;
use Autonewshost\Admin\CostsPages;
use Autonewshost\Admin\Menu;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Usage\Budget;
use Autonewshost\Usage\Forecast;
use Autonewshost\Usage\Report;

/**
 * Limits hold, sums match the records, and only those allowed see or change them.
 */
class UsageTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		Schedules::register_post_type();
		DataInstaller::maybe_upgrade();
		global $wpdb;
		foreach ( array( 'jobs', 'episodes', 'usage' ) as $table ) {
			$wpdb->query( 'DELETE FROM ' . Schema::table( $table ) ); // phpcs:ignore WordPress.DB
		}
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

	private function show( string $title = 'Kurz', ?int $newsroom = null ): int {
		return (int) Template::save(
			array(
				'title'       => $title,
				'newsroom_id' => $newsroom ?? $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
	}

	private function cost( int $show_id, float $usd, int $episode_id = 0, string $purpose = 'script_story', string $currency = 'USD' ): void {
		Usage::add(
			'ai',
			array(
				'purpose'    => $purpose,
				'cost_micro' => (int) round( $usd * 1000000 ),
				'currency'   => $currency,
				'show_id'    => $show_id,
				'episode_id' => $episode_id,
			)
		);
	}

	private function person( string $role, ?int $newsroom = null ): Actor {
		$user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
		Membership::set( $user_id, array( $newsroom ?? $this->newsroom ) );
		return Actor::real( $user_id );
	}

	/**
	 * An episode job of the schedule, as the tick creates it.
	 */
	private function job( int $show_id ): int {
		$episode_id = Episodes::create( $show_id, time() );
		return Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show_id ), array( 'episode_id' => $episode_id ) );
	}

	private function produce(): int {
		return ( new Producer( new ArrayEventSource( array(), array(), array() ), new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->run();
	}

	public function test_daily_limit_lets_jobs_wait(): void {
		$show = $this->show();
		$this->assertTrue( Budget::save( $show, '1', '' ) );
		$this->cost( $show, 0.99 );
		$this->assertTrue( Budget::check( $show )->ok );
		$this->cost( $show, 0.01 );
		$this->assertFalse( Budget::check( $show )->ok, 'a reached limit is closed' );

		$job = $this->job( $show );
		$this->produce();
		$row = Jobs::get( $job );
		$this->assertSame( Jobs::QUEUED, $row['status'] );
		$this->assertSame( 'limit: cost', $row['error'] );
		$this->assertSame( 0, $row['attempts'] );
		$this->assertGreaterThan( time(), $row['available_at'] );
	}

	public function test_without_a_limit_nothing_paid_starts(): void {
		$show = $this->show();
		$this->assertTrue( Budget::save( $show, '0', '' ) );
		$this->assertFalse( Budget::check( $show )->ok );
		$this->assertFalse( Rules::limits( $show )[1]->ok );

		$job = $this->job( $show );
		$this->produce();
		$this->assertSame( 'limit: cost', Jobs::get( $job )['error'] );
	}

	public function test_monthly_limit(): void {
		$show = $this->show();
		$this->assertTrue( Budget::save( $show, '5', '2,50' ) );
		$this->assertSame( 2.5, Budget::monthly( $show ) );
		$this->assertSame( 5.0, (float) Policy::show( $show )['max_cost_usd'] );
		$this->cost( $show, 2.5 );
		$check = Budget::check( $show );
		$this->assertFalse( $check->ok );
		$this->assertStringContainsString( '2.50 / 2.50 USD', $check->detail );

		$this->assertTrue( Budget::save( $show, '5', '' ) );
		$this->assertNull( Budget::monthly( $show ) );
		$this->assertTrue( Budget::check( $show )->ok );
	}

	public function test_last_month_does_not_count(): void {
		$show = $this->show();
		Budget::save( $show, '5', '1' );
		$this->cost( $show, 1.0 );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'usage' ) . ' SET created_at = %d', Budget::month_start() - 1 ) ); // phpcs:ignore WordPress.DB
		$this->assertTrue( Budget::check( $show )->ok );
	}

	public function test_saving_limits_keeps_the_other_release_settings(): void {
		$show = $this->show();
		Policy::save_show(
			$show,
			array(
				'on_failure'    => 'discard',
				'second_review' => '1',
				'max_per_day'   => '3',
			)
		);
		$this->assertTrue( Budget::save( $show, '1.5', '10' ) );
		$this->assertSame( 'discard', Policy::show( $show )['on_failure'] );
		$this->assertTrue( Policy::show( $show )['second_review'] );
		$this->assertSame( 3, Policy::show( $show )['max_per_day'] );
		$this->assertFalse( Budget::save( $show, '-1', '10' ) );
		$this->assertFalse( Budget::save( $show, '1', 'viel' ) );
		$this->assertSame( 10.0, Budget::monthly( $show ) );
		$this->assertSame( 1.5, (float) Policy::show( $show )['max_cost_usd'] );
	}

	public function test_a_job_held_back_too_long_is_dropped(): void {
		$show = $this->show();
		Budget::save( $show, '0', '' );
		$job = $this->job( $show );
		global $wpdb;
		$wpdb->update( Schema::table( 'jobs' ), array( 'created_at' => time() - 3 * DAY_IN_SECONDS ), array( 'id' => $job ) ); // phpcs:ignore WordPress.DB
		$this->produce();
		$row = Jobs::get( $job );
		$this->assertSame( Jobs::DONE, $row['status'] );
		$this->assertSame( 'skipped', Episodes::get( $row['episode_id'] )['status'] );
	}

	public function test_sums_match_the_records(): void {
		$a       = $this->show( 'A' );
		$b       = $this->show( 'B', $this->other );
		$episode = Episodes::create( $a );
		$this->cost( $a, 0.20, $episode );
		$this->cost( $a, 0.30, $episode, 'approval_review' );
		$this->cost( $b, 1.00 );
		$this->cost( $a, 0, $episode, 'episode', '' );

		$rows = Report::usage( 'show_id', 0 );
		$this->assertSame( array( (string) $b, (string) $a, (string) $a ), array_column( $rows, 'key' ) );
		$this->assertSame( array( 1000000, 500000, 0 ), array_column( $rows, 'cost_micro' ) );
		$this->assertSame( array( 1, 2, 1 ), array_column( $rows, 'calls' ) );
		$this->assertSame( array( 'USD', 'USD', '' ), array_column( $rows, 'currency' ) );

		$purposes = Report::usage( 'purpose', 0, array( $a ) );
		$this->assertSame( array( 'approval_review', 'script_story', 'episode' ), array_column( $purposes, 'key' ) );
		$episodes = Report::usage( 'episode_id', 0, array( $a ) );
		$this->assertSame( (string) $episode, $episodes[0]['key'] );
		$this->assertSame( 500000, $episodes[0]['cost_micro'] );
		$this->assertSame( $a, $episodes[0]['show_id'] );
		$this->assertSame( array(), Report::usage( 'show_id', 0, array() ) );
		$this->assertSame( array(), Report::usage( 'created_at; DROP', 0 ) );
	}

	public function test_jobs_and_problems_stay_within_the_shows(): void {
		$a = $this->show( 'A' );
		$b = $this->show( 'B', $this->other );
		Budget::save( $a, '0', '' );
		$waiting = $this->job( $a );
		$this->produce();
		$failed = $this->job( $b );
		$claim  = Jobs::claim( array( Schedule::JOB ) );
		Jobs::fail( $failed, $claim['claim_token'], 'kaputt', 0, true );

		$this->assertSame( 1, Report::job_counts()['failed'] );
		$this->assertSame( 1, Report::job_counts( array( $a ) )['queued'] );
		$this->assertSame( 0, Report::job_counts( array( $a ) )['failed'] );
		$this->assertSame( array( $failed, $waiting ), array_column( Report::problems(), 'id' ) );
		$this->assertSame( array( $waiting ), array_column( Report::problems( array( $a ) ), 'id' ) );
		$this->assertSame( 'kaputt', Report::problems( array( $b ) )[0]['error'] );
	}

	public function test_preview_from_schedule_and_history(): void {
		$show = $this->show();
		$this->assertNull( Forecast::of( Template::get( $show ) )['average_micro'] );

		$this->cost( $show, 0.20, Episodes::create( $show ) );
		$second = Episodes::create( $show );
		$this->cost( $show, 0.30, $second );
		$this->cost( $show, 0.10, $second );
		$plan = (int) Schedules::save(
			array(
				'title' => 'Daily',
				'times' => array( '06:00', '18:00' ),
				'days'  => array( 1, 2, 3, 4, 5, 6, 7 ),
			)
		);
		Template::set_schedule( $show, $plan );

		$forecast = Forecast::of( Template::get( $show ) );
		$this->assertSame( 300000, $forecast['average_micro'] );
		$this->assertSame( 2, $forecast['runs_day'] );
		$this->assertFalse( $forecast['paused'] );
		$this->assertFalse( $forecast['exceeds'] );
		$this->assertGreaterThan( time(), $forecast['next'] );

		Budget::save( $show, '1', '' );
		$this->assertTrue( Forecast::of( Template::get( $show ) )['exceeds'] );
	}

	public function test_who_may_set_limits(): void {
		$show = $this->show();
		foreach ( array( 'operator', 'editor_in_chief' ) as $role ) {
			$this->assertTrue( CostsActions::save_limits( $this->person( $role ), $show, array( 'max_cost_usd' => '2' ) ), $role );
		}
		foreach ( array( 'editor', 'observer', 'approver', 'producer' ) as $role ) {
			$result = CostsActions::save_limits( $this->person( $role ), $show, array( 'max_cost_usd' => '9' ) );
			$this->assertSame( NewsroomGuard::FORBIDDEN, $result->get_error_code(), $role );
		}
		$stranger = CostsActions::save_limits( $this->person( 'operator', $this->other ), $show, array( 'max_cost_usd' => '9' ) );
		$this->assertSame( NewsroomGuard::FORBIDDEN, $stranger->get_error_code() );
		$this->assertSame( 2.0, (float) Policy::show( $show )['max_cost_usd'] );
		$invalid = CostsActions::save_limits( $this->person( 'operator' ), $show, array( 'max_cost_usd' => 'x' ) );
		$this->assertSame( NewsroomGuard::INVALID, $invalid->get_error_code() );
	}

	public function test_page_shows_own_newsroom_only(): void {
		$mine  = $this->show( 'Meine Sendung' );
		$other = $this->show( 'Fremde Sendung', $this->other );
		$this->cost( $mine, 0.5, Episodes::create( $mine ) );
		$this->cost( $other, 7.0 );

		CostsModule::register();
		$this->assertArrayHasKey( CostsPages::SLUG, Menu::pages() );
		wp_set_current_user( $this->person( 'operator' )->user_id );
		ob_start();
		CostsPages::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Meine Sendung', $html );
		$this->assertStringNotContainsString( 'Fremde', $html );
		$this->assertStringNotContainsString( '7.00', $html );
		$this->assertStringContainsString( 'name="max_month_usd"', $html );
		$this->assertStringContainsString( '_wpnonce', $html );

		wp_set_current_user( $this->person( 'observer' )->user_id );
		ob_start();
		CostsPages::render();
		$this->assertSame( '', ob_get_clean() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		CostsPages::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Fremde Sendung', $html );
	}
}

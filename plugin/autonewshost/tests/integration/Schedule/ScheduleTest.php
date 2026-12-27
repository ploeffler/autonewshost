<?php
/**
 * Integration tests of the tick.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Schedule\Health;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Schedule\Triggers;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;

// phpcs:disable Squiz.Commenting.FunctionComment.Missing

/**
 * Cross-Source Fact Check is not installed, so post types and tables are set up by hand.
 */
class ScheduleTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		PostType::register_post_type();
		Schedules::register_post_type();
		Schema::create_tables();
		update_option( Schema::OPTION, (string) Schema::VERSION );
		update_option( 'timezone_string', 'Europe/Vienna' );
	}

	/**
	 * A show and its schedule, both active since a week.
	 */
	private function show( array $plan = array(), string $format = 'main' ): int {
		$schedule = 0;
		if ( $plan ) {
			$schedule = Schedules::save( array_merge( array( 'title' => 'Plan' ), $plan ) );
			$meta     = get_post_meta( $schedule, Schedules::META, true );
			update_post_meta( $schedule, Schedules::META, array_merge( $meta, array( 'active_from' => 0 ) ) );
		}
		$id = Template::save(
			array(
				'title'       => 'Show',
				'newsroom_id' => 1,
				'format'      => $format,
				'schedule_id' => $schedule,
			)
		);
		wp_update_post(
			array(
				'ID'            => $id,
				'post_date'     => '2020-01-01 00:00:00',
				'post_date_gmt' => '2020-01-01 00:00:00',
			)
		);
		return $id;
	}

	private function local_time( string $local ): int {
		return ( new DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp();
	}

	public function test_editing_a_show_keeps_its_date_and_missed_times(): void {
		$show = $this->show( array( 'times' => array( '07:00' ) ) );
		Template::save( array_merge( Template::get( $show ), array( 'title' => 'Renamed' ) ), $show );
		$this->assertSame( 'Renamed', get_post( $show )->post_title );
		$this->assertSame( '2020-01-01 00:00:00', get_post( $show )->post_date_gmt );
		$result = Schedule::tick( 'cli', $this->local_time( '2027-01-04 08:00' ), new ArrayEventSource() );
		$this->assertCount( 1, $result['jobs'] );
	}

	public function test_repeated_ticks_create_one_job_per_time(): void {
		$show   = $this->show( array( 'times' => array( '07:00' ) ) );
		$source = new ArrayEventSource();
		$first  = Schedule::tick( 'cli', $this->local_time( '2027-01-04 07:00' ), $source );
		$again  = Schedule::tick( 'cron', $this->local_time( '2027-01-04 07:01' ), $source );
		$this->assertCount( 1, $first['jobs'] );
		$this->assertSame( $first['jobs'], $again['jobs'] );
		$job = Jobs::get( $first['jobs'][0] );
		$this->assertSame( Schedule::JOB, $job['type'] );
		$this->assertSame( $show, $job['payload']['show_id'] );
		$this->assertSame( $this->local_time( '2027-01-04 07:00' ), Episodes::get( $job['episode_id'] )['planned_at'] );
	}

	public function test_only_the_newest_missed_time_is_made_up(): void {
		$this->show( array( 'times' => array( '06:00', '07:00', '08:00' ) ) );
		$result = Schedule::tick( 'cron', $this->local_time( '2027-01-04 12:00' ), new ArrayEventSource() );
		$this->assertCount( 1, $result['jobs'] );
		$this->assertSame( $this->local_time( '2027-01-04 08:00' ), Jobs::get( $result['jobs'][0] )['payload']['planned_at'] );
	}

	public function test_a_new_schedule_does_not_fill_the_past(): void {
		$schedule = Schedules::save(
			array(
				'title'    => 'Plan',
				'interval' => 60,
			)
		);
		$id       = $this->show();
		Template::save( array_merge( Template::get( $id ), array( 'schedule_id' => $schedule ) ), $id );
		$this->assertSame( array(), Schedule::tick( 'cron', time() - 3600, new ArrayEventSource() )['jobs'] );
	}

	public function test_episode_with_a_script_gets_no_new_job(): void {
		$this->show( array( 'times' => array( '07:00' ) ) );
		$now = $this->local_time( '2027-01-04 07:00' );
		$job = Jobs::get( Schedule::tick( 'cron', $now, new ArrayEventSource() )['jobs'][0] );
		Episodes::set_script( $job['episode_id'], 'abc' );
		$this->assertSame( array(), Schedule::tick( 'cron', $now, new ArrayEventSource() )['jobs'] );
	}

	public function test_breaking_action_and_catch_up_share_one_job(): void {
		$this->show( array(), 'breaking' );
		$this->show( array( 'times' => array( '07:00' ) ) );
		Triggers::register();
		do_action( 'anh_breaking', 42, 'severe' );
		$jobs = Schedule::breaking( 42 );
		$this->assertCount( 1, $jobs );
		$this->assertSame( 42, Jobs::get( $jobs[0] )['payload']['event_id'] );

		$now    = time();
		$source = new ArrayEventSource(
			array(
				new Event( id: 42, breaking: true, breaking_at: $now ),
				new Event( id: 43, breaking: true, breaking_at: $now ),
			)
		);
		$result = Schedule::tick( 'cron', $now, $source );
		$events = array();
		foreach ( $result['jobs'] as $id ) {
			$events[] = Jobs::get( $id )['payload']['event_id'] ?? 0;
		}
		$this->assertContains( $jobs[0], $result['jobs'] );
		$this->assertContains( 43, $events );
	}

	public function test_tick_stops_at_its_time_limit(): void {
		$this->show( array( 'times' => array( '07:00' ) ) );
		$result = Schedule::tick( 'cron', $this->local_time( '2027-01-04 07:00' ), new ArrayEventSource(), 0.0 );
		$this->assertFalse( $result['complete'] );
		$this->assertSame( array(), $result['jobs'] );
	}

	public function test_health_names_the_last_tick(): void {
		delete_option( Health::OPTION );
		$this->assertTrue( Health::status()['stale'] );
		Schedule::tick( 'cli', 1000, new ArrayEventSource() );
		$this->assertSame( 'cli', Health::status( 1001 )['via'] );
		$this->assertFalse( Health::status( 1001 )['stale'] );
		$this->assertTrue( Health::status( 1000 + Health::STALE_AFTER + 1 )['stale'] );
	}

	public function test_rest_route_needs_the_key(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		add_action( 'rest_api_init', array( Triggers::class, 'register_route' ) );
		$key     = Triggers::key();
		$request = new WP_REST_Request( 'GET', '/autonewshost/v1/tick' );
		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );
		$request->set_query_params( array( 'key' => 'wrong' ) );
		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );
		$request->set_query_params( array( 'key' => $key ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( 'rest', Health::status()['via'] );
	}

	public function test_cron_runs_every_minute(): void {
		add_filter( 'cron_schedules', array( Triggers::class, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval -- one minute is intended.
		Triggers::ensure_cron();
		$this->assertSame( Triggers::INTERVAL, wp_get_schedule( Triggers::CRON_HOOK ) );
		Triggers::unschedule();
		$this->assertFalse( wp_next_scheduled( Triggers::CRON_HOOK ) );
	}
}

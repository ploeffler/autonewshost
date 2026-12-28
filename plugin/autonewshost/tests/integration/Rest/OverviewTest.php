<?php
/**
 * Numbers of the areas "Heute" and "Auswertung" of the newsroom workspace.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\CostsPages;
use Autonewshost\Admin\StatsPages;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Schedule\Health;
use Autonewshost\Stats\Report as Episodes;
use Autonewshost\Usage\Budget;
use Autonewshost\Usage\Report;

require_once __DIR__ . '/RestCase.php';

/**
 * They have to be the same as on the admin pages.
 */
final class OverviewTest extends RestCase {

	private const DAY = 86400;

	public function test_costs_are_the_same_as_on_the_admin_pages(): void {
		$this->calls();
		$this->administrator();
		foreach ( array_keys( CostsPages::periods() ) as $period ) {
			$costs = $this->get( '/auswertung/kosten?period=' . $period );
			$since = CostsPages::since( $period );
			$this->assertSame( array( $period, $since ), array( $costs['period'], $costs['since'] ) );
			foreach ( array(
				'by_show'    => 'show_id',
				'by_episode' => 'episode_id',
				'by_purpose' => 'purpose',
			) as $list => $group ) {
				$this->assertSame( Report::usage( $group, $since ), $costs[ $list ], $period . ' ' . $list );
			}
			$this->assertSame( array_sum( array_column( Report::usage( 'purpose', $since ), 'cost_micro' ) ), array_sum( array_column( $costs['total'], 'cost_micro' ) ), $period );
		}
	}

	public function test_costs_and_episodes_share_their_periods(): void {
		$this->calls();
		$this->administrator();
		$starts = array(
			'today' => Budget::day_start(),
			'7d'    => Budget::day_start( time() - 6 * self::DAY ),
			'month' => Budget::month_start(),
			'30d'   => CostsPages::since( '30d' ),
			'90d'   => Budget::day_start( time() - 89 * self::DAY ),
			'365d'  => StatsPages::since( '365d' ),
		);
		foreach ( $starts as $period => $since ) {
			$this->assertSame( $since, $this->get( '/auswertung/kosten?period=' . $period )['since'], $period );
			$episodes = $this->get( '/auswertung/folgen?period=' . $period );
			$this->assertSame( $period, $episodes['period'] );
			$this->assertSame( Episodes::episodes( $since ), $episodes['episodes'], $period );
		}
		$this->assertSame( 1000000, $this->usd( '7d' ) );
		$this->assertSame( 3000000, $this->usd( '30d' ) );
		$this->assertSame( 7000000, $this->usd( '90d' ) );
		$this->assertSame( 15000000, $this->usd( '365d' ) );
		$this->assertSame( 'month', $this->get( '/auswertung/kosten?period=never' )['period'] );
		$this->assertSame( '30d', $this->get( '/auswertung/folgen?period=never' )['period'] );
	}

	public function test_calls_come_with_the_names_of_the_connections_only(): void {
		Connections::save( new Connection( 'openai-1', 'openai', 'Main AI', settings: array( 'api_key' => 'sk-geheim' ) ) );
		Connections::save( new Connection( 'yep-1', 'yep' ) );
		$this->administrator();
		$this->assertTrue( $this->get( '/auswertung/kosten' )['site_calls'] );
		$calls = $this->get( '/auswertung/abrufe' );
		$this->assertSame( 'Main AI', $calls['names']['openai-1'] );
		$this->assertSame( 'yep', $calls['names']['yep-1'] );
		$this->assertStringNotContainsString( 'sk-geheim', (string) wp_json_encode( $calls ) );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertFalse( $this->get( '/auswertung/kosten' )['site_calls'] );
		$this->assertSame( 403, $this->call( 'GET', '/auswertung/abrufe' )->get_status() );
	}

	public function test_today_names_the_show_of_a_problem_and_tells_whether_the_automation_runs(): void {
		$job = Jobs::enqueue( 'render', array(), array( 'episode_id' => $this->ids['episode'] ) );
		$GLOBALS['wpdb']->update(
			Tables::table( 'jobs' ),
			array(
				'status' => Jobs::FAILED,
				'error'  => 'No renderer',
			),
			array( 'id' => $job )
		);
		delete_option( Health::OPTION );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$today = $this->get( '/heute' );
		$this->assertSame( array( 'Geheim Show', 'No renderer' ), array( $today['problems'][0]['show'], $today['problems'][0]['error'] ) );
		$this->assertTrue( $today['tick']['stale'] );
		$this->assertSame( wp_timezone_string(), $today['timezone'] );
		$this->assertCount( 1, $today['next'] );
		$this->assertGreaterThan( 20, $today['next'][0]['runs'] );
		$this->assertLessThanOrEqual( time() + HOUR_IN_SECONDS, $today['next'][0]['at'] );

		self::login( 'anh_approver', $this->ids['home'] );
		$today = $this->get( '/heute' );
		$this->assertNull( $today['problems'] );
		$this->assertNull( $today['tick'] );

		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( array(), $this->get( '/heute' )['problems'] );
	}

	/**
	 * Costs of 1, 2, 4 and 8 dollars, older each time, one of them without a show, and a call without a price.
	 */
	private function calls(): void {
		foreach ( array(
			array( 0, 1000000, 'USD', $this->ids['show'] ),
			array( 20, 2000000, 'USD', 0 ),
			array( 60, 4000000, 'USD', $this->ids['other'] ),
			array( 200, 8000000, 'USD', $this->ids['show'] ),
			array( 0, 0, '', $this->ids['show'] ),
		) as list( $age, $cost, $currency, $show ) ) {
			$GLOBALS['wpdb']->insert(
				Tables::table( 'usage' ),
				array(
					'show_id'    => $show,
					'episode_id' => 0,
					'purpose'    => $currency ? 'script_story' : 'episode',
					'currency'   => $currency,
					'cost_micro' => $cost,
					'created_at' => time() - $age * self::DAY,
				)
			);
		}
	}

	private function usd( string $period ): int {
		return array_column( $this->get( '/auswertung/kosten?period=' . $period )['total'], 'cost_micro', 'currency' )['USD'];
	}

	private function administrator(): void {
		self::login( 'administrator' );
		Actor::reset();
	}

	/**
	 * Answer of a route as the workspace gets it.
	 *
	 * @param string $path Path.
	 * @return array<string,mixed>
	 */
	private function get( string $path ): array {
		$response = $this->call( 'GET', $path );
		$this->assertSame( 200, $response->get_status(), $path );
		return json_decode( (string) wp_json_encode( $response->get_data() ), true );
	}
}

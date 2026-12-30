<?php
/**
 * Integration tests of the plugin's tables.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;

// phpcs:disable WordPress.DB, Squiz.Commenting.FunctionComment.Missing, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open

/**
 * Uses real tables: the suite's temporary tables are invisible to SHOW TABLES and to other connections.
 */
class DataTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Schema::drop_tables();
		$this->assertTrue( Installer::maybe_upgrade() );
	}

	public function tear_down(): void {
		// The plugin made its tables when the test site started; the other tests need them.
		Schema::drop_tables();
		Installer::maybe_upgrade();
		self::commit_transaction();
		parent::tear_down();
	}

	public function test_install_creates_all_tables_and_stores_the_version(): void {
		$this->assertTrue( Schema::tables_exist() );
		$this->assertSame( (string) Schema::VERSION, get_option( Schema::OPTION ) );
		// A second run has nothing left to change.
		$this->assertSame( array(), Schema::create_tables() );
	}

	public function test_upgrade_repairs_and_runs_each_migration_once(): void {
		global $wpdb;
		$id = Jobs::enqueue( 'render' );
		$wpdb->query( 'ALTER TABLE ' . Schema::table( 'jobs' ) . ' DROP COLUMN remote_id' );
		$next  = Schema::VERSION + 1;
		$runs  = array();
		$steps = array(
			$next           => static function () use ( &$runs ) {
				$runs[] = 'next';
			},
			Schema::VERSION => static function () use ( &$runs ) {
				$runs[] = 'installed';
			},
		);
		$this->assertTrue( Installer::maybe_upgrade( $steps, $next ) );
		$this->assertTrue( Installer::maybe_upgrade( $steps, $next ) );
		$this->assertSame( array( 'next' ), $runs );
		$this->assertSame( '', Jobs::get( $id )['remote_id'] );
	}

	public function test_failed_migration_is_repeated(): void {
		$next = Schema::VERSION + 1;
		$this->assertFalse( Installer::maybe_upgrade( array( $next => '__return_false' ), $next ) );
		$this->assertSame( (string) Schema::VERSION, get_option( Schema::OPTION ) );
	}

	/**
	 * Version 1.1 had schema 1, without the newsroom of a call.
	 */
	public function test_the_usage_of_1_1_stays_and_belongs_to_no_newsroom(): void {
		global $wpdb;
		$table = Schema::table( 'usage' );
		$wpdb->query( "ALTER TABLE {$table} DROP COLUMN newsroom_id" );
		update_option( Schema::OPTION, '1' );
		$old = array(
			'call_type'  => 'ai',
			'purpose'    => 'script_story',
			'connection' => 'anthropic-1',
			'cost_micro' => 1234,
			'currency'   => 'USD',
			'show_id'    => 5,
			'episode_id' => 6,
			'job_id'     => 7,
			'created_at' => time() - 60,
		);
		$wpdb->insert( $table, $old );
		$id = $wpdb->insert_id;

		$this->assertTrue( Installer::maybe_upgrade() );
		$this->assertSame( (string) Schema::VERSION, get_option( Schema::OPTION ) );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$this->assertEquals( $old + array( 'newsroom_id' => 0 ), array_diff_key( $row, array( 'id' => 0 ) ) );
		$new = Usage::add( 'ai', array( 'newsroom_id' => 3 ) );
		$this->assertSame( '3', $wpdb->get_var( $wpdb->prepare( "SELECT newsroom_id FROM {$table} WHERE id = %d", $new ) ) );
		$this->assertSame( array(), Schema::create_tables() );
	}

	public function test_job_life_cycle(): void {
		$id  = Jobs::enqueue( 'render', array( 'text' => 'Ö "quoted" \\ back' ), array( 'episode_id' => 7 ) );
		$job = Jobs::claim();
		$this->assertSame( $id, $job['id'] );
		$this->assertSame( Jobs::RUNNING, $job['status'] );
		$this->assertSame( 1, $job['attempts'] );
		$this->assertSame( array( 'text' => 'Ö "quoted" \\ back' ), $job['payload'] );
		$this->assertNull( Jobs::claim() );
		$this->assertFalse( Jobs::complete( $id, 'wrong' ) );
		$this->assertTrue( Jobs::set_remote( $id, $job['claim_token'], 'mock', 'r1' ) );
		$this->assertTrue( Jobs::set_remote( $id, $job['claim_token'], 'mock', 'r1' ) );
		$this->assertTrue( Jobs::complete( $id, $job['claim_token'] ) );
		$this->assertFalse( Jobs::complete( $id, $job['claim_token'] ) );
		$this->assertSame( Jobs::DONE, Jobs::get( $id )['status'] );
		$this->assertFalse( Jobs::cancel( $id ) );
	}

	public function test_failed_job_is_retried_until_attempts_are_used_up(): void {
		$id = Jobs::enqueue( 'render', array(), array( 'max_attempts' => 2 ) );
		foreach ( array( Jobs::QUEUED, Jobs::FAILED ) as $expected ) {
			$job = Jobs::claim();
			$this->assertTrue( Jobs::fail( $id, $job['claim_token'], 'broken', 0 ) );
			$this->assertSame( $expected, Jobs::get( $id )['status'] );
		}
		$this->assertSame( 'broken', Jobs::get( $id )['error'] );
		$this->assertNull( Jobs::claim() );
	}

	public function test_permanent_failure_and_cancel(): void {
		$id  = Jobs::enqueue( 'render' );
		$job = Jobs::claim();
		$this->assertTrue( Jobs::fail( $id, $job['claim_token'], 'no', 0, true ) );
		$this->assertSame( Jobs::FAILED, Jobs::get( $id )['status'] );
		$other = Jobs::enqueue( 'render' );
		$this->assertTrue( Jobs::cancel( $other ) );
		$this->assertNull( Jobs::claim() );
	}

	public function test_due_time_type_filter_and_defer(): void {
		Jobs::enqueue( 'render', array(), array( 'available_at' => time() + 3600 ) );
		$this->assertNull( Jobs::claim() );
		$id = Jobs::enqueue( 'script' );
		$this->assertNull( Jobs::claim( array( 'render' ) ) );
		$job = Jobs::claim( array( 'script' ) );
		$this->assertTrue( Jobs::defer( $id, $job['claim_token'], time() + 60, 'limit' ) );
		$this->assertSame( 0, Jobs::get( $id )['attempts'] );
		$this->assertNull( Jobs::claim() );
	}

	public function test_dedupe_key_adds_only_one_job(): void {
		$first = Jobs::enqueue( 'render', array(), array( 'dedupe_key' => 'show-1-800' ) );
		$this->assertGreaterThan( 0, $first );
		Jobs::enqueue( 'render' );
		$this->assertSame( $first, Jobs::enqueue( 'render', array(), array( 'dedupe_key' => 'show-1-800' ) ) );
		$job = Jobs::claim();
		Jobs::complete( $job['id'], $job['claim_token'] );
		$this->assertSame( $first, Jobs::enqueue( 'render', array(), array( 'dedupe_key' => 'show-1-800' ) ) );
		$this->assertSame( 1, Jobs::purge_finished_before( time() + 1 ) );
		$this->assertNotSame( $first, Jobs::enqueue( 'render', array(), array( 'dedupe_key' => 'show-1-800' ) ) );
	}

	public function test_stale_jobs_are_released_and_the_old_worker_is_locked_out(): void {
		$retry = Jobs::enqueue( 'render' );
		$last  = Jobs::enqueue( 'render', array(), array( 'max_attempts' => 1 ) );
		$old   = Jobs::claim();
		Jobs::claim();
		$this->assertSame( 0, Jobs::release_stale( 3600 ) );
		$this->assertSame( 2, Jobs::release_stale( 0 ) );
		$this->assertSame( Jobs::QUEUED, Jobs::get( $retry )['status'] );
		$this->assertSame( Jobs::FAILED, Jobs::get( $last )['status'] );
		$new = Jobs::claim();
		$this->assertFalse( Jobs::complete( $retry, $old['claim_token'] ) );
		$this->assertTrue( Jobs::complete( $retry, $new['claim_token'] ) );
	}

	/**
	 * A second claim that runs between the first one's selection and its update must win alone.
	 */
	public function test_claim_survives_a_competing_claim_in_between(): void {
		$first  = Jobs::enqueue( 'render' );
		$second = Jobs::enqueue( 'render' );
		$other  = null;
		$racer  = static function ( $query ) use ( &$other, &$racer ) {
			if ( str_starts_with( ltrim( $query ), 'UPDATE' ) ) {
				remove_filter( 'query', $racer );
				$other = Jobs::claim();
			}
			return $query;
		};
		add_filter( 'query', $racer );
		$mine = Jobs::claim();
		$this->assertSame( $first, $other['id'] );
		$this->assertSame( $second, $mine['id'] );
	}

	/**
	 * Several PHP processes with their own database connections empty one queue.
	 */
	public function test_parallel_processes_never_claim_the_same_job(): void {
		$ids = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$ids[] = Jobs::enqueue( 'render' );
		}
		self::commit_transaction();

		$tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/tmp/wordpress-tests-lib';
		$start     = microtime( true ) + 3;
		$workers   = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$pipes     = array();
			$process   = proc_open(
				array( PHP_BINARY, dirname( __DIR__ ) . '/claim-worker.php', $tests_dir, (string) $start ),
				array( 1 => array( 'pipe', 'w' ) ),
				$pipes
			);
			$workers[] = array( $process, $pipes[1] );
		}

		$claimed = array();
		$busy    = 0;
		foreach ( $workers as $worker ) {
			$got = json_decode( (string) stream_get_contents( $worker[1] ), true );
			$this->assertSame( 0, proc_close( $worker[0] ) );
			$this->assertIsArray( $got );
			$busy   += $got ? 1 : 0;
			$claimed = array_merge( $claimed, $got );
		}
		sort( $claimed );
		$this->assertSame( $ids, $claimed );
		$this->assertGreaterThan( 1, $busy, 'The workers did not run in parallel.' );
	}

	public function test_episode_is_unique_per_show_and_time(): void {
		$id = Episodes::create( 5, 1000 );
		$this->assertSame( $id, Episodes::create( 5, 1000 ) );
		$this->assertNotSame( $id, Episodes::create( 6, 1000 ) );
		$this->assertNotSame( Episodes::create( 5 ), Episodes::create( 5 ) );
		$this->assertNull( Episodes::get( Episodes::create( 5 ) )['planned_at'] );
	}

	public function test_approval_is_bound_to_the_script_version(): void {
		$id = Episodes::create( 5, 1000 );
		$this->assertFalse( Episodes::approve( $id, '', Log::VIRTUAL, 1, true ) );
		Episodes::set_script( $id, 'aaa' );
		$this->assertSame( 1, Episodes::get( $id )['version'] );
		$this->assertFalse( Episodes::approve( $id, 'bbb', Log::VIRTUAL, 1, true ) );
		$this->assertTrue( Episodes::approve( $id, 'aaa', Log::VIRTUAL, 1, true ) );
		$this->assertFalse( Episodes::approve( $id, 'aaa', Log::REAL, 2, false ) );
		Episodes::set_script( $id, 'aaa' );
		$this->assertTrue( Episodes::get( $id )['auto_approved'] );
		Episodes::set_script( $id, 'bbb' );
		$episode = Episodes::get( $id );
		$this->assertSame( 2, $episode['version'] );
		$this->assertSame( Episodes::PLANNED, $episode['status'] );
		$this->assertSame( 0, $episode['approved_at'] );
		$this->assertFalse( $episode['auto_approved'] );
	}

	public function test_episode_media_and_used_events(): void {
		$id = Episodes::create( 5, 1000 );
		$this->assertTrue(
			Episodes::update(
				$id,
				array(
					'media_ids' => array( '3', 4 ),
					'post_id'   => 9,
				)
			)
		);
		$this->assertSame( array( 3, 4 ), Episodes::get( $id )['media_ids'] );
		$this->assertFalse( Episodes::update( $id, array( 'approved_by' => 1 ) ) );
		$this->assertTrue(
			Episodes::set_items(
				$id,
				array(
					array(
						'event_id'   => 11,
						'updated_at' => 50,
					),
					array( 'event_id' => 12 ),
				)
			)
		);
		$this->assertSame(
			array(
				11 => 50,
				12 => 0,
			),
			Episodes::used_events( 5, array( 11, 12, 13 ) )
		);
		$this->assertSame( array(), Episodes::used_events( 6, array( 11 ) ) );
	}

	public function test_log_records_the_actor_type(): void {
		$this->assertSame( 0, Log::add( 'episode', 1, 'approved', 'robot' ) );
		$this->assertGreaterThan( 0, Log::add( 'episode', 1, 'approved', Log::VIRTUAL, 3, array( 'rule' => 'x' ) ) );
		$entries = Log::of( 'episode', 1 );
		$this->assertSame( 'virtual', $entries[0]['actor_type'] );
		$this->assertSame( array( 'rule' => 'x' ), $entries[0]['details'] );
		$this->assertSame( 1, Log::purge_before( time() + 1 ) );
	}

	public function test_usage_is_summed_per_currency_and_show(): void {
		Usage::add(
			'ai',
			array(
				'cost_micro' => 1500,
				'currency'   => 'EUR',
				'show_id'    => 1,
			)
		);
		Usage::add(
			'tts',
			array(
				'cost_micro' => 500,
				'currency'   => 'EUR',
				'show_id'    => 2,
			)
		);
		$this->assertSame( 2000, Usage::totals( 0 )['EUR']['cost_micro'] );
		$this->assertSame( 1, Usage::totals( 0, 1 )['EUR']['calls'] );
		$this->assertSame( 2, Usage::purge_before( time() + 1 ) );
	}
}

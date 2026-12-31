<?php
/**
 * The sandbox layer inside a real WordPress, with a simulated provider.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB, WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Usage;
use Autonewshost\Render\Avatar\Config as ServiceConfig;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\Module as Core;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Limits;
use Autonewshost\Render\Sandbox\Module;
use Autonewshost\Render\Sandbox\Sandbox;
use Autonewshost\Render\Sandbox\Task;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;

require_once __DIR__ . '/ApprovedEpisode.php';
require_once __DIR__ . '/MockSandboxDriver.php';
require_once __DIR__ . '/MockSoundDriver.php';

/**
 * Order, state, result, cancel, clean-up and limits.
 */
class SandboxTest extends WP_UnitTestCase {

	use ApprovedEpisode;

	private MockSandboxDriver $driver;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->driver   = new MockSandboxDriver();
		remove_all_filters( 'anh_renderers' );
		remove_all_filters( 'anh_sandbox_drivers' );
		add_filter( 'anh_sandbox_drivers', fn(): array => array( $this->driver ) );
		Module::register();
		Core::register();
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function task( int $episode = 0, int $show = 0 ): Task {
		return new Task( array( array( 'name' => 'in/a.txt', 'text' => 'a' ) ), 'true', 'out/a.zip', 1000000, 60, array(), '', $show, $episode ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	private function orders(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'anh\\_sandbox\\_order\\_%'" );
	}

	public function test_without_a_driver_nothing_is_added(): void {
		remove_all_filters( 'anh_sandbox_drivers' );
		$this->assertSame( array(), Renderers::all() );
	}

	public function test_an_episode_is_rendered_and_removed_at_the_provider(): void {
		$this->driver->costs = 30000;
		$episode             = $this->approved();
		$this->runner()->run();

		$this->assertCount( 1, $this->driver->sessions );
		$task = $this->driver->sessions['s1']['task'];
		$this->assertSame( 400000, $this->driver->sessions['s1']['budget'] );
		$this->assertSame(
			'base64 -d setup/anh-render-pyz.b64 > setup/anh-render.pyz && python3 setup/install.py && python3 setup/anh-render.py in/job.json --out work --zip out/episode.zip --progress out/progress.json',
			$task->command
		);
		$this->assertSame( array( 'in/job.json', 'in/studio-logo.png', 'setup/install.py', 'setup/anh-render.py', 'setup/anh-render-pyz.b64' ), array_column( $task->files, 'name' ) );
		$this->assertSame( 400000, Limits::spent_on( $episode->id ), 'The ceiling counts while it runs.' );

		$this->driver->sessions['s1']['status'] = new Status( Status::DONE, 100 );
		$this->later();
		$this->runner()->run();

		$this->assertSame( State::DONE, State::read( $episode->id )['status'] );
		$this->assertTrue( $this->driver->sessions['s1']['removed'] );
		$this->assertSame( 0, $this->orders() );
		$this->assertSame( 30000, Limits::spent_on( $episode->id ) );
		$this->assertSame( 30000, Usage::totals( 0 )['USD']['cost_micro'], 'It counts into the limits of the show.' );
	}

	public function test_the_voice_of_the_service_goes_into_the_sandbox(): void {
		// Delivers a WAV file, so that the test needs no ffmpeg.
		$service = new class() extends MockSoundDriver {
			public function download( string $remote, string $key, string $path ): void {
				file_put_contents( $path, 'RIFF' . pack( 'V', 16036 ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', 16000 ) . str_repeat( "\0", 16000 ) );
			}
		};
		add_filter( 'anh_avatar_drivers', static fn(): array => array( $service ) );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
		$episode = $this->approved();
		// The staff member the virtual presenter of the show stands for.
		$person = Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id;
		ServiceConfig::save(
			true,
			'mock-sound',
			'secret-key',
			50.0,
			1.0,
			false,
			array(
				'model'        => MockSoundDriver::MODEL,
				'prices'       => array( MockSoundDriver::MODEL => 6.0 ),
				'usd_per_1000' => 0.1,
				'voices'       => array( $person => 'Paid_A' ),
			)
		);

		for ( $i = 0; $i < 3 && ! $this->driver->sessions; $i++ ) {
			$this->runner()->run();
			$this->later();
		}

		$this->assertCount( 1, $this->driver->sessions );
		$audio = array_filter( array_column( $this->driver->job( 's1' )['segments'], 'audio' ) );
		$this->assertNotEmpty( $audio );
		$this->assertContains( 'in/' . reset( $audio ), array_column( $this->driver->sessions['s1']['task']->files, 'name' ) );
		foreach ( (array) glob( Folder::root() . '/*', GLOB_ONLYDIR ) as $folder ) {
			Folder::remove( basename( $folder ) );
		}
	}

	public function test_a_failed_session_is_removed(): void {
		$this->approved();
		$this->runner()->run();
		$this->driver->sessions['s1']['status'] = new Status( Status::FAILED, 10, 'anh-render: broken' );
		$this->later();
		$this->runner()->run();

		$this->assertTrue( $this->driver->sessions['s1']['removed'] );
		$this->assertSame( 0, $this->orders() );
	}

	public function test_a_withdrawn_episode_stops_the_session(): void {
		$episode = $this->approved();
		$this->runner()->run();
		wp_trash_post( $episode->show_id );
		$this->later();
		$this->runner()->run();

		$this->assertSame( Jobs::CANCELLED, $this->job_status( $episode->id ) );
		$this->assertTrue( $this->driver->sessions['s1']['stopped'] );
		$this->assertTrue( $this->driver->sessions['s1']['removed'] );
	}

	private function job_status( int $episode_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . Autonewshost\Data\Schema::table( 'jobs' ) . ' WHERE episode_id = %d', $episode_id ) );
	}

	public function test_no_answer_is_no_failure(): void {
		$sandbox = new Sandbox();
		$handle  = $sandbox->start( $this->driver, $this->task() );

		$this->driver->silent = true;
		$this->assertSame( Status::RUNNING, $sandbox->state( $handle )->state );
		$this->assertSame( 1, $this->orders() );
	}

	public function test_a_refused_start_counts_nothing(): void {
		$this->driver->refuses = new RenderLimit( 'No credit.' );
		try {
			( new Sandbox() )->start( $this->driver, $this->task( 7 ) );
			$this->fail();
		} catch ( RenderLimit $limit ) {
			$this->assertSame( 0, Limits::spent_on( 7 ) );
			$this->assertSame( 0, $this->orders() );
		}
	}

	public function test_an_unclear_start_keeps_the_ceiling(): void {
		$this->driver->refuses = new \RuntimeException( 'Timeout.' );
		try {
			( new Sandbox() )->start( $this->driver, $this->task( 7 ) );
			$this->fail();
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 400000, Limits::spent_on( 7 ) );
		}
	}

	public function test_limits_per_episode_and_per_day(): void {
		update_option( Limits::OPTION, array( 'max_episode_usd' => 1.0, 'max_day_usd' => 1.3 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$sandbox = new Sandbox();
		$sandbox->start( $this->driver, $this->task( 1 ) );
		$sandbox->start( $this->driver, $this->task( 1 ) );
		try {
			$sandbox->start( $this->driver, $this->task( 1 ) );
			$this->fail( 'The episode has no room left.' );
		} catch ( RenderException $error ) {
			$this->assertNotInstanceOf( RenderLimit::class, $error );
		}
		$sandbox->start( $this->driver, $this->task( 2 ) );
		try {
			$sandbox->start( $this->driver, $this->task( 3 ) );
			$this->fail( 'The day has no room left.' );
		} catch ( RenderLimit $limit ) {
			$this->assertStringContainsString( 'daily sandbox limit', $limit->getMessage() );
		}
		$this->assertCount( 3, $this->driver->sessions );
	}

	public function test_the_sweep_retries_and_ends_abandoned_orders(): void {
		$sandbox             = new Sandbox();
		$handle              = $sandbox->start( $this->driver, $this->task() );
		$this->driver->keeps = true;
		$sandbox->cancel( $handle );
		$this->assertSame( 1, $this->orders() );
		$this->assertSame( Status::FAILED, $sandbox->state( $handle )->state );

		$this->driver->keeps = false;
		$sandbox->sweep();
		$this->assertTrue( $this->driver->sessions['s1']['removed'] );
		$this->assertSame( 0, $this->orders() );

		$handle = $sandbox->start( $this->driver, $this->task() );
		$sandbox->sweep();
		$this->assertFalse( $this->driver->sessions['s2']['stopped'] );
		$order = get_option( 'anh_sandbox_order_' . $handle );
		update_option( 'anh_sandbox_order_' . $handle, array( 'seen' => time() - 2 * DAY_IN_SECONDS ) + $order );
		$sandbox->sweep();
		$this->assertTrue( $this->driver->sessions['s2']['stopped'] );
		$this->assertTrue( $this->driver->sessions['s2']['removed'] );
	}

	public function test_file_names_stay_in_their_folders(): void {
		$this->expectException( RenderException::class );
		new Task( array( array( 'name' => 'in/../wp-config.php', 'text' => '' ) ), 'true', 'out/a.zip', 1, 1 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}
}

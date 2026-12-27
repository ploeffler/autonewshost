<?php
/**
 * Statistics inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Menu;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StatsModule;
use Autonewshost\Admin\StatsPages;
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
use Autonewshost\Publish\Telegram\Ledger as Telegram;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Ledger as Social;
use Autonewshost\Stats\Report;

/**
 * Sums match the records, and only those allowed see them.
 */
class StatsTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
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
		remove_all_filters( 'anh_stats_views' );
		$_GET = array();
		parent::tear_down();
	}

	private function show( string $title, ?int $newsroom = null ): int {
		return (int) Template::save(
			array(
				'title'       => $title,
				'newsroom_id' => $newsroom ?? $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
	}

	private function failed_job( int $episode ): void {
		Jobs::enqueue( 'render', array(), array( 'episode_id' => $episode ) );
		$job = Jobs::claim( array( 'render' ) );
		Jobs::fail( $job['id'], $job['claim_token'], 'broken', 0, true );
	}

	public function test_numbers_match_the_records(): void {
		$show    = $this->show( 'Kurz' );
		$episode = Episodes::create( $show, time() - HOUR_IN_SECONDS );
		$old     = Episodes::create( $show, time() - 40 * DAY_IN_SECONDS );
		$future  = Episodes::create( $show, time() + DAY_IN_SECONDS );
		$post    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Episodes::update( $episode, array( 'post_id' => $post ) );

		foreach ( array( array( 'USD', 120000 ), array( 'USD', 30000 ), array( '', 0 ) ) as $call ) {
			Usage::add(
				'ai',
				array(
					'currency'   => $call[0],
					'cost_micro' => $call[1],
					'show_id'    => $show,
					'episode_id' => $episode,
				)
			);
		}
		$this->failed_job( $episode );
		Telegram::save( $episode, array( 'state' => Telegram::SENT ) );
		Social::create( Social::name( $episode, 'mastodon' ), array( 'state' => Social::PUBLISHED ) );
		Social::create( Social::name( $episode, 'youtube', 'video' ), array( 'state' => Social::UNKNOWN ) );
		Social::create( Social::name( $old, 'mastodon' ), array( 'state' => Social::FAILED ) );

		$rows = Report::episodes( time() - 30 * DAY_IN_SECONDS );
		$this->assertSame( array( $episode ), array_column( $rows, 'id' ) );
		$this->assertTrue( $rows[0]['published'] );
		$this->assertNull( $rows[0]['views'] );
		$this->assertSame( array( 'USD' => 150000 ), $rows[0]['costs'] );
		$this->assertSame( 1, $rows[0]['unpriced'] );
		$this->assertSame( 1, $rows[0]['failed_jobs'] );
		$this->assertSame( 2, $rows[0]['posts'] );
		$this->assertSame( 1, $rows[0]['failed_posts'] );

		$all = Report::episodes( 0 );
		$this->assertSame( array( $episode, $old ), array_column( $all, 'id' ) );
		$this->assertNotContains( $future, array_column( $all, 'id' ) );
		$this->assertSame( 1, $all[1]['failed_posts'] );
		$this->assertSame( array(), Report::episodes( 0, array() ) );
	}

	public function test_views_come_only_from_the_filter(): void {
		$episode = Episodes::create( $this->show( 'Kurz' ), time() - 60 );
		$post    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Episodes::update( $episode, array( 'post_id' => $post ) );
		add_filter( 'anh_stats_views', static fn( $views, int $id ) => $id === $post ? 12 : $views, 10, 2 );

		$this->assertSame( 12, Report::episodes( 0 )[0]['views'] );
	}

	public function test_only_own_shows_and_no_personal_data(): void {
		$own     = $this->show( 'Own show' );
		$foreign = $this->show( 'Foreign show', $this->other );
		Episodes::create( $own, time() - 60 );
		$episode = Episodes::create( $foreign, time() - 60 );
		Episodes::set_script( $episode, 'abc' );

		$user = self::factory()->user->create(
			array(
				'role'         => 'anh_editor_in_chief',
				'user_login'   => 'chief_person',
				'display_name' => 'Chief Person',
			)
		);
		Membership::set( $user, array( $this->newsroom ) );
		wp_set_current_user( $user );
		Episodes::approve( $episode, 'abc', 'real', $user, false );

		$csv = StatsModule::export( Actor::current(), '30d' );
		$this->assertStringContainsString( 'Own show', $csv );
		$this->assertStringNotContainsString( 'Foreign show', $csv );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Actor::reset();
		$csv = StatsModule::export( Actor::current(), '30d' );
		$this->assertStringContainsString( 'Foreign show', $csv );
		$this->assertStringNotContainsString( 'Chief Person', $csv );
		$this->assertStringNotContainsString( 'chief_person', $csv );

		ob_start();
		StatsPages::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Foreign show', $html );
		$this->assertStringContainsString( 'not available', $html );
		$this->assertStringContainsString( '_wpnonce', $html );
	}

	public function test_without_the_right_nothing_is_given_out(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = StatsModule::export( Actor::current(), '30d' );
		$this->assertSame( NewsroomGuard::FORBIDDEN, $result->get_error_code() );
		ob_start();
		StatsPages::render();
		$this->assertSame( '', ob_get_clean() );
		StatsModule::register();
		$this->assertArrayHasKey( StatsPages::SLUG, Menu::pages() );
	}
}

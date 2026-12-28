<?php
/**
 * Import of the Python configuration inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Migration\Migrator;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;

/**
 * Migration component.
 */
class MigrationTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		Schedules::register_post_type();
		DataInstaller::maybe_upgrade();
	}

	private function example( string $name ): string {
		return file_get_contents( dirname( __DIR__, 5 ) . '/' . $name );
	}

	private function count_posts(): int {
		return count( get_posts( array( 'post_type' => array( PostTypes::NEWSROOM, PostTypes::STAFF, PostType::NAME, Schedules::POST_TYPE ), 'post_status' => 'any', 'numberposts' => -1 ) ) ); // phpcs:ignore WordPress.Arrays
	}

	public function test_dry_run_writes_nothing_and_matches_the_import(): void {
		$json  = $this->example( 'config.shows.example.json' );
		$users = count( get_users() );
		$dry   = Migrator::run( $json );
		$this->assertSame( 0, $this->count_posts() );
		$this->assertCount( $users, get_users() );

		$done = Migrator::run( $json, true );
		$this->assertSame( array_column( $dry['items'], 'name' ), array_column( $done['items'], 'name' ) );
		$this->assertSame( array( 'created' ), array_unique( array_column( $done['items'], 'status' ) ) );
	}

	public function test_import_creates_shows_with_presenters(): void {
		Migrator::run( $this->example( 'config.shows.example.json' ), true );

		$room = null;
		foreach ( Repository::all() as $newsroom ) {
			$room = 'PersonalNewsHost' === $newsroom->name ? $newsroom : $room;
		}
		$this->assertNotNull( $room );
		$this->assertCount( 2, Repository::staff( $room->id, Roles::PRESENTER ) );
		$this->assertCount( 1, Repository::staff( $room->id, Roles::APPROVER ) );

		$shows = get_posts( array( 'post_type' => PostType::NAME, 'numberposts' => -1, 'title' => 'Technik kompakt' ) ); // phpcs:ignore WordPress.Arrays
		$show  = Template::get( $shows[0]->ID );
		$this->assertSame( $room->id, $show['newsroom_id'] );
		$this->assertSame( 90, $show['length'] );
		$this->assertSame( 'rotate', Presenters::of_show( $shows[0]->ID )['mode'] );
	}

	public function test_second_import_changes_nothing(): void {
		$json = $this->example( 'config.json' );
		Migrator::run( $json, true );
		$count = $this->count_posts();

		$shows = get_posts( array( 'post_type' => PostType::NAME, 'numberposts' => -1 ) ); // phpcs:ignore WordPress.Arrays
		$id    = $shows[0]->ID;
		Template::save( array( 'max_items' => 9 ) + Template::get( $id ), $id );

		$again = Migrator::run( $json, true );
		$this->assertSame( array( 'exists' ), array_values( array_unique( array_column( $again['items'], 'status' ) ) ) );
		$this->assertSame( $count, $this->count_posts() );
		$this->assertSame( 9, Template::get( $id )['max_items'] );

		$schedule = Schedules::get( Template::get( $id )['schedule_id'] );
		$this->assertFalse( $schedule['enabled'] );
	}

	public function test_other_files_are_refused(): void {
		$this->assertWPError( Migrator::run( '{"format":"autonewshost-export"}', true ) );
		$this->assertWPError( Migrator::run( 'no json', true ) );
		$this->assertSame( 0, $this->count_posts() );
	}
}

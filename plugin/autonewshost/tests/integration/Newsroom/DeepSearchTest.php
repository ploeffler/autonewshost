<?php
/**
 * Integration test: the virtual role Deep-Search, its rights and the REST view of the counter
 * research (#451, row D-B).
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\DeepSearch;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Installer;
use Autonewshost\Roles\Matrix;

/**
 * Nothing here reaches another server: the switch is set in the database.
 */
class DeepSearchTest extends WP_UnitTestCase {

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	private function switch_on(): void {
		update_post_meta( $this->newsroom, ResearchSettings::META, array( 'enabled' => true ) );
	}

	public function test_the_switch_brings_one_virtual_member(): void {
		$this->assertNull( DeepSearch::member( $this->newsroom ) );

		$this->switch_on();
		update_post_meta(
			$this->newsroom,
			ResearchSettings::META,
			array(
				'enabled' => true,
				'drafts'  => true,
			)
		);

		$this->assertCount( 1, Repository::staff( $this->newsroom, Roles::DEEP_SEARCH, false ) );
		$member = DeepSearch::member( $this->newsroom );
		$actor  = apply_filters( 'anh_research_actor', array(), $this->newsroom );
		$this->assertSame( $member->id, $actor['id'] );
		$this->assertSame( $member->name, $actor['name'] );
	}

	public function test_a_deactivated_member_stops_the_research(): void {
		$this->switch_on();
		Repository::set_active( DeepSearch::member( $this->newsroom )->id, false );
		$this->switch_on();

		$this->assertCount( 1, Repository::staff( $this->newsroom, Roles::DEEP_SEARCH, false ) );
		$actor = apply_filters( 'anh_research_actor', array(), $this->newsroom );
		$this->assertSame( DeepSearch::MISSING, $actor->get_error_code() );
	}

	public function test_the_member_may_search_and_view_only(): void {
		$this->switch_on();
		$actor = Actor::acting_as( new StaffId( DeepSearch::member( $this->newsroom )->id ) );
		foreach ( Capabilities::all() as $cap ) {
			$may = in_array( $cap, array( Capabilities::VIEW, Capabilities::COUNTER_RESEARCH ), true );
			$this->assertSame( $may, Matrix::allowed( $actor, $cap, $this->newsroom ), $cap );
		}
	}

	public function test_who_may_check_may_search_after_the_update(): void {
		add_role( 'own_checker', 'Own checker', array( Capabilities::REVIEW_SCRIPTS => true ) );
		$user = self::factory()->user->create_and_get();
		$user->add_cap( Capabilities::REVIEW_SCRIPTS );
		$other = self::factory()->user->create_and_get();
		update_option( Installer::OPTION, array( 'hash' => 'old' ) );

		Installer::maybe_sync();

		$this->assertTrue( get_role( 'own_checker' )->has_cap( Capabilities::COUNTER_RESEARCH ) );
		$this->assertTrue( user_can( $user->ID, Capabilities::COUNTER_RESEARCH ) );
		$this->assertFalse( user_can( $other->ID, Capabilities::COUNTER_RESEARCH ) );
		foreach ( array( 'editor_in_chief', 'editor', 'script_editor', 'deep_search' ) as $key ) {
			$this->assertTrue( get_role( "anh_$key" )->has_cap( Capabilities::COUNTER_RESEARCH ), $key );
		}
		foreach ( array( 'producer', 'approver', 'observer', 'operator' ) as $key ) {
			$this->assertFalse( get_role( "anh_$key" )->has_cap( Capabilities::COUNTER_RESEARCH ), $key );
		}

		// Only once: taken away, it stays away.
		get_role( 'own_checker' )->remove_cap( Capabilities::COUNTER_RESEARCH );
		$state         = get_option( Installer::OPTION );
		$state['hash'] = 'old';
		update_option( Installer::OPTION, $state );
		Installer::maybe_sync();
		$this->assertFalse( get_role( 'own_checker' )->has_cap( Capabilities::COUNTER_RESEARCH ) );
		remove_role( 'own_checker' );
	}

	public function test_the_log_names_the_virtual_searcher(): void {
		$record = array(
			'actor'  => array(
				'id'   => 7,
				'name' => 'Ada',
			),
			'query'  => 'Talheim bridge',
			'manual' => false,
		);

		do_action( 'anh_research_done', 5, $this->newsroom, CounterResearch::NONE, $record );
		// Nothing went out: nothing to report.
		do_action( 'anh_research_done', 5, $this->newsroom, CounterResearch::WAITING, array( 'query' => '' ) + $record );

		$rows = Log::of( 'event', 5 );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'counter_research', $rows[0]['action'] );
		$this->assertSame( Log::VIRTUAL, $rows[0]['actor_type'] );
		$this->assertSame( '7', (string) $rows[0]['actor_id'] );
	}

	public function test_no_virtual_member_releases_a_post_nobody_else_reports(): void {
		global $wpdb;
		$this->switch_on();
		$post = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'publisher_count' => 1,
				'post_id'         => $post,
			)
		);
		$event = (int) $wpdb->insert_id;
		Store::save_research(
			array(
				'event_id'    => $event,
				'newsroom_id' => $this->newsroom,
				'status'      => CounterResearch::NONE,
				'reason'      => '',
				'fingerprint' => '',
				'attempts'    => 0,
				'updated_at'  => time(),
				'details'     => '{}',
			)
		);
		$approver = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::APPROVER,
				'name'        => 'Virtual approver',
			)
		);

		$result = Desk::release( Actor::acting_as( new StaffId( $approver ) ), $event );

		$this->assertWPError( $result );
		$this->assertSame( 'draft', get_post_status( $post ) );
	}
}

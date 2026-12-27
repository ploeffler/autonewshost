<?php
/**
 * Newsrooms, staff and service accounts inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Newsroom\StaffId;

/**
 * The plugin is paused here (no Cross-Source Fact Check), so the test registers
 * the post types itself. The login guards are active either way.
 */
class NewsroomTest extends WP_UnitTestCase {

	/**
	 * Post types and a fresh default newsroom.
	 */
	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
	}

	/**
	 * Drops the virtual actor.
	 */
	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	/**
	 * The default newsroom exists exactly once, also after repeated seeding.
	 */
	public function test_default_newsroom_is_created_once(): void {
		Seeder::maybe_seed();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		$this->assertCount( 1, Repository::all() );
		$newsroom = Repository::find( 'allgemein' );
		$this->assertNotNull( $newsroom );
		$this->assertCount( count( Roles::all() ), Repository::staff( $newsroom->id, null, false ) );
	}

	/**
	 * A deleted default newsroom is not recreated.
	 */
	public function test_deleted_default_newsroom_stays_deleted(): void {
		wp_delete_post( Repository::find( 'allgemein' )->id, true );
		Seeder::maybe_seed();
		$this->assertCount( 0, Repository::all() );
	}

	/**
	 * Every role is filled by an active virtual member.
	 */
	public function test_every_role_has_a_virtual_member(): void {
		$id = Repository::find( 'allgemein' )->id;
		foreach ( array_keys( Roles::all() ) as $role ) {
			$this->assertNotEmpty( Repository::staff( $id, $role ), $role );
		}
	}

	/**
	 * The service account has no role, no password and cannot authenticate.
	 */
	public function test_service_account_cannot_log_in(): void {
		$user_id = ServiceAccount::find( Repository::find( 'allgemein' )->id );
		$user    = get_userdata( $user_id );
		$this->assertSame( array(), $user->roles );
		$this->assertSame( '*', $user->user_pass );

		// Even with a password set by someone, the login is refused.
		wp_set_password( 'Secret-123456', $user_id );
		$result = wp_authenticate( $user->user_login, 'Secret-123456' );
		$this->assertWPError( $result );
		$this->assertSame( 'anh_virtual_actor', $result->get_error_code() );
		// As if another login method had accepted the account.
		add_filter( 'determine_current_user', static fn() => $user_id, 50 );
		$this->assertSame( 0, apply_filters( 'determine_current_user', false ) );
		$this->assertWPError( get_password_reset_key( get_userdata( $user_id ) ) );
		$this->assertFalse( wp_is_application_passwords_available_for_user( $user_id ) );
	}

	/**
	 * A foreign user with the same login is not taken over.
	 */
	public function test_existing_user_is_not_adopted(): void {
		$id      = Repository::save_newsroom( array( 'name' => 'Lokal' ) );
		$foreign = self::factory()->user->create( array( 'user_login' => ServiceAccount::LOGIN_PREFIX . $id ) );
		$account = ServiceAccount::ensure( $id );
		$this->assertNotSame( $foreign, $account );
		$this->assertFalse( ServiceAccount::is_service_account( $foreign ) );
		$this->assertSame( $account, ServiceAccount::ensure( $id ) );
	}

	/**
	 * Staff are posts, not users, and have no password fields.
	 */
	public function test_staff_have_no_login_data(): void {
		$member = Repository::staff( Repository::find( 'allgemein' )->id )[0];
		$this->assertSame( PostTypes::STAFF, get_post_type( $member->id ) );
		$this->assertSame( '', get_post( $member->id )->post_password );
		foreach ( array_keys( get_post_meta( $member->id ) ) as $key ) {
			$this->assertStringNotContainsString( 'pass', $key );
		}
	}

	/**
	 * Deactivating removes a member from selections and deletes nothing.
	 */
	public function test_deactivated_member_is_not_selectable(): void {
		$id     = Repository::find( 'allgemein' )->id;
		$member = Repository::staff( $id, Roles::PRESENTER )[0];
		$this->assertTrue( Repository::set_active( $member->id, false ) );
		$this->assertSame( array(), Repository::staff( $id, Roles::PRESENTER ) );
		$this->assertCount( 1, Repository::staff( $id, Roles::PRESENTER, false ) );
		$this->expectException( InvalidArgumentException::class );
		Actor::acting_as( new StaffId( $member->id ) );
	}

	/**
	 * Acting as a staff member sets the author without logging anyone in.
	 */
	public function test_acting_as_sets_the_author(): void {
		$id     = Repository::find( 'allgemein' )->id;
		$member = Repository::staff( $id, Roles::APPROVER )[0];
		$actor  = Actor::acting_as( new StaffId( $member->id ) );
		$this->assertTrue( $actor->is_virtual() );
		$this->assertSame( $member->id, $actor->id );
		$this->assertSame( Roles::APPROVER, $actor->role );
		$this->assertSame( $id, $actor->newsroom_id );
		$this->assertSame( ServiceAccount::find( $id ), $actor->user_id );
		$this->assertSame( $actor, Actor::current() );
		$this->assertSame( 0, get_current_user_id() );
		Actor::reset();
		$this->assertNull( Actor::current() );
	}

	/**
	 * Fields are stored sanitised; partial updates keep the rest.
	 */
	public function test_fields_round_trip(): void {
		$id = Repository::save_newsroom(
			array(
				'name'     => 'Sport <script>x</script>',
				'ressorts' => array( 'Sports', 'Sports', '' ),
				'language' => 'de',
				'style'    => array( 'greeting' => 'Grüß Gott \\ Servus' ),
			)
		);
		Repository::save_newsroom(
			array(
				'id'          => $id,
				'description' => 'Neu',
			)
		);
		$newsroom = Repository::find( $id );
		$this->assertSame( 'Sport', $newsroom->name );
		$this->assertSame( array( 'Sports' ), $newsroom->ressorts );
		$this->assertSame( 'Grüß Gott \\ Servus', $newsroom->style['greeting'] );
		$this->assertSame(
			0,
			Repository::save_staff(
				array(
					'newsroom_id' => $id,
					'name'        => 'X',
					'role'        => 'king',
				)
			)
		);
	}

	/**
	 * Real users can be assigned; service accounts and unknown ids cannot.
	 */
	public function test_membership(): void {
		$id   = Repository::find( 'allgemein' )->id;
		$user = self::factory()->user->create();
		$this->assertTrue( Membership::set( $user, array( $id, $id, 999999 ) ) );
		$this->assertSame( array( $id ), Membership::get( $user ) );
		$this->assertTrue( Membership::has( $user, $id ) );
		$this->assertFalse( Membership::set( ServiceAccount::find( $id ), array( $id ) ) );
	}
}

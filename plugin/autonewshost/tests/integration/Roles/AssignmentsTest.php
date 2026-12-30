<?php
/**
 * Roles per newsroom: rights, conversion of version 1.3, going back.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Episode\PostType as Episodes;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Redaktion\Areas;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Conversion;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;
use Autonewshost\Roles\Installer;
use Autonewshost\Roles\Matrix;
use Autonewshost\Staff\Access;

/**
 * Newsrooms A and B, and C which is deactivated.
 */
class AssignmentsTest extends WP_UnitTestCase {

	private const KEYS = array( 'editor_in_chief', 'editor', 'script_editor', 'producer', 'approver', 'observer', 'operator' );

	private int $a;

	private int $b;

	private int $c;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->a = Repository::save_newsroom( array( 'name' => 'A' ) );
		$this->b = Repository::save_newsroom( array( 'name' => 'B' ) );
		$this->c = Repository::save_newsroom( array( 'name' => 'C' ) );
		Repository::set_active( $this->c, false );
	}

	public function tear_down(): void {
		remove_all_filters( 'anh_roles' );
		remove_role( 'desk_chief' );
		parent::tear_down();
	}

	/**
	 * A person as version 1.3 stored them.
	 *
	 * @param string[] $roles WordPress roles.
	 * @param int[]    $rooms Newsroom ids.
	 */
	private function person( array $roles, array $rooms ): int {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		foreach ( $roles as $role ) {
			get_userdata( $user )->add_role( $role );
		}
		if ( $rooms ) {
			update_user_meta( $user, Membership::META, $rooms );
		}
		return $user;
	}

	/**
	 * Everything a person may do, by newsroom; 0 stands for "no newsroom".
	 *
	 * @return array<int,string[]>
	 */
	private function rights( int $user ): array {
		$rights = array();
		foreach ( array( 0, $this->a, $this->b, $this->c ) as $room ) {
			$rights[ $room ] = array_values( array_filter( Capabilities::all(), static fn( string $cap ): bool => Matrix::allowed( Actor::real( $user ), $cap, $room ? $room : null ) ) );
		}
		return $rights;
	}

	/**
	 * The same with the rules of version 1.3, which knows neither the new meta nor the filter.
	 *
	 * @return array<int,string[]>
	 */
	private function rights_1_3( int $user ): array {
		remove_filter( 'user_has_cap', array( Grants::class, 'filter' ), 1 );
		$rights = array();
		$rooms  = (array) get_user_meta( $user, 'anh_newsrooms', true );
		foreach ( array( 0, $this->a, $this->b, $this->c ) as $room ) {
			$here            = ! $room || user_can( $user, 'manage_options' ) || in_array( $room, $rooms, true );
			$rights[ $room ] = $here ? array_values( array_filter( Capabilities::all(), static fn( string $cap ): bool => user_can( $user, $cap ) ) ) : array();
		}
		add_filter( 'user_has_cap', array( Grants::class, 'filter' ), 1, 4 );
		return $rights;
	}

	/**
	 * People of version 1.3: WordPress roles, newsrooms (a, b, c, or "gone").
	 *
	 * @return array<string,array{0:string[],1:string[]}>
	 */
	public static function people(): array {
		$people = array(
			// First of all: rights that do not come from a role of the plugin.
			'own role'                      => array( array( 'desk_chief' ), array( 'a' ) ),
			'own role, no newsroom'         => array( array( 'desk_chief' ), array() ),
			'own role and one of ours'      => array( array( 'desk_chief', 'anh_editor' ), array( 'a' ) ),
			'capability at the account'     => array( array( 'direct' ), array( 'b' ) ),
			'denied at the account'         => array( array( 'anh_editor', 'denied' ), array( 'a' ) ),
			'filter anh_roles'              => array( array( 'anh_camera' ), array( 'a', 'c' ) ),
			'two roles'                     => array( array( 'anh_approver', 'anh_producer' ), array( 'a', 'b' ) ),
			'role without newsroom'         => array( array( 'anh_editor' ), array() ),
			'only a deactivated newsroom'   => array( array( 'anh_editor' ), array( 'c' ) ),
			'only a deleted newsroom'       => array( array( 'anh_editor' ), array( 'gone' ) ),
			'newsroom without a role'       => array( array(), array( 'a' ) ),
			'nothing'                       => array( array(), array() ),
			'administrator'                 => array( array( 'administrator' ), array() ),
			'administrator with a newsroom' => array( array( 'administrator', 'anh_observer' ), array( 'a' ) ),
		);
		foreach ( self::KEYS as $key ) {
			$people[ $key ] = array( array( "anh_$key" ), array( 'a', 'c' ) );
		}
		return $people;
	}

	/**
	 * @dataProvider people
	 *
	 * @param string[] $roles WordPress roles; "direct" and "denied" stand for capabilities at the account.
	 * @param string[] $names Newsrooms.
	 */
	public function test_the_conversion_changes_no_rights( array $roles, array $names ): void {
		add_role(
			'desk_chief',
			'Desk chief',
			array(
				'read'                         => true,
				Capabilities::VIEW             => true,
				Capabilities::APPROVE_EPISODES => true,
				Capabilities::MANAGE_NEWSROOMS => true,
			)
		);
		add_filter(
			'anh_roles',
			static fn( array $all ): array => $all + array(
				'camera' => array(
					'name'         => 'Camera',
					'capabilities' => array( Capabilities::VIEW, Capabilities::MANAGE_MEDIA ),
				),
			)
		);
		Installer::maybe_sync();
		$rooms = array_map( fn( string $name ): int => 'gone' === $name ? 999999 : $this->$name, $names );
		$user  = $this->person( array_diff( $roles, array( 'direct', 'denied' ) ), $rooms );
		if ( in_array( 'direct', $roles, true ) ) {
			get_userdata( $user )->add_cap( Capabilities::VIEW );
			get_userdata( $user )->add_cap( Capabilities::VIEW_COSTS );
		}
		if ( in_array( 'denied', $roles, true ) ) {
			get_userdata( $user )->add_cap( Capabilities::EDIT_SCRIPTS, false );
		}

		$before = $this->rights( $user );
		$this->assertSame( $this->rights_1_3( $user ), $before );
		$this->assertTrue( Assignments::convert( $user ) );
		$this->assertSame( $before, $this->rights( $user ) );
		$this->assertSame( $before, $this->rights_1_3( $user ), 'Going back right after the update.' );

		$stored = Assignments::get( $user );
		$this->assertIsArray( $stored );
		delete_option( Conversion::OPTION );
		Conversion::run();
		$this->assertSame( $stored, Assignments::get( $user ) );
		$this->assertSame( $before, $this->rights( $user ) );
	}

	public function test_each_role_counts_only_in_its_newsroom(): void {
		foreach ( self::KEYS as $here ) {
			foreach ( self::KEYS as $there ) {
				$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
				$this->assertTrue( Assignments::set( $user, $this->a, array( $here ) ) );
				$this->assertTrue( Assignments::set( $user, $this->b, array( $there ) ) );
				$rights = $this->rights( $user );
				$caps   = array( Definitions::capabilities( $here ), Definitions::capabilities( $there ) );
				$this->assertEqualSets( $caps[0], $rights[ $this->a ], "$here here, $there there" );
				$this->assertEqualSets( $caps[1], $rights[ $this->b ], "$here here, $there there" );
				$this->assertSame( array(), $rights[ $this->c ] );
				$this->assertEqualSets( array_unique( array_merge( ...$caps ) ), $rights[0] );
			}
		}
	}

	public function test_meta_capabilities_ask_for_the_newsroom(): void {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Assignments::set( $user, $this->a, array( 'editor_in_chief' ) );
		Assignments::set( $user, $this->b, array( 'observer' ) );
		$this->assertTrue( user_can( $user, Capabilities::EDIT_NEWSROOM, $this->a ) );
		$this->assertFalse( user_can( $user, Capabilities::EDIT_NEWSROOM, $this->b ) );
		foreach ( array( $this->a, $this->b ) as $room ) {
			$post = self::factory()->post->create( array( 'post_type' => Episodes::NAME ) );
			update_post_meta( $post, Episodes::NEWSROOM, $room );
			$this->assertSame( $room === $this->a, user_can( $user, 'edit_post', $post ) );
			$this->assertSame( $room === $this->a, user_can( $user, 'delete_post', $post ) );
			$this->assertFalse( user_can( 0, 'edit_post', $post ), 'Visitors are refused without an error.' );
		}
		$this->assertArrayHasKey( 'auswertung', Areas::of_user( $user ) );
		Assignments::set( $user, $this->a, array( 'observer' ) );
		$this->assertArrayNotHasKey( 'auswertung', Areas::of_user( $user ) );
	}

	public function test_a_check_inside_a_check_keeps_its_newsroom(): void {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Assignments::set( $user, $this->a, array( 'approver' ) );
		Assignments::set( $user, $this->b, array( 'observer' ) );
		$asked  = array();
		$filter = function ( $all ) use ( &$filter, &$asked, $user ) {
			remove_filter( 'user_has_cap', $filter, 0 );
			$asked[] = Matrix::user_allowed( $user, Capabilities::APPROVE_EPISODES, $this->a );
			add_filter( 'user_has_cap', $filter, 0, 4 );
			return $all;
		};
		add_filter( 'user_has_cap', $filter, 0, 4 );
		$this->assertFalse( Matrix::user_allowed( $user, Capabilities::APPROVE_EPISODES, $this->b ) );
		remove_filter( 'user_has_cap', $filter, 0 );
		$this->assertContains( true, $asked );
		$this->assertNotContains( false, $asked );
		$this->assertTrue( user_can( $user, Capabilities::APPROVE_EPISODES ), 'No newsroom is left over from the check before.' );
	}

	public function test_capabilities_that_another_plugin_grants_stay(): void {
		$user = $this->person( array( 'anh_observer' ), array( $this->a ) );
		add_filter(
			'user_has_cap',
			static function ( array $all, ...$rest ) use ( $user ): array {
				return $user === $rest[2]->ID ? array( Capabilities::MANAGE_MEDIA => true ) + $all : $all;
			},
			10,
			4
		);
		$before = $this->rights( $user );
		$this->assertContains( Capabilities::MANAGE_MEDIA, $before[ $this->a ] );
		Assignments::convert( $user );
		$this->assertSame( $before, $this->rights( $user ) );
	}

	public function test_going_back_to_1_3_gives_nobody_more(): void {
		foreach ( self::KEYS as $key ) {
			$user   = $this->person( array( "anh_$key" ), array( $this->a, $this->c ) );
			$before = $this->rights( $user );
			$within = function ( string $step ) use ( $user, $before ): void {
				foreach ( $this->rights_1_3( $user ) as $room => $caps ) {
					$this->assertSame( array(), array_diff( $caps, $before[ $room ] ), $step );
				}
			};
			Assignments::set( $user, $this->b, array( 'observer' ) );
			$within( 'lower role in another newsroom' );
			Assignments::set( $user, $this->a, array( 'editor_in_chief' ) );
			$within( 'higher role' );
			Assignments::set( $user, $this->a, array( 'observer' ) );
			$within( 'lower role' );
			Assignments::remove( $user, $this->a );
			$this->assertSame( array(), $this->rights_1_3( $user )[ $this->a ], 'What was taken away stays away.' );
			Assignments::set( $user, $this->a, array( 'observer' ) );
			$this->assertSame( array(), $this->rights_1_3( $user )[ $this->a ] );
			Assignments::set( $user, $this->c, array() );
			$this->assertSame( array(), $this->rights_1_3( $user )[ $this->c ] );
		}
	}

	public function test_the_last_role_ends_the_access_at_once(): void {
		foreach ( array( 'set', 'remove' ) as $way ) {
			$user = $this->person( array( 'anh_editor_in_chief' ), array( $this->a ) );
			Assignments::convert( $user );
			$this->assertTrue( user_can( $user, Capabilities::VIEW ) );
			'set' === $way ? Assignments::set( $user, $this->a, array() ) : Assignments::remove( $user, $this->a );
			$this->assertSame(
				array(
					0        => array(),
					$this->a => array(),
					$this->b => array(),
					$this->c => array(),
				),
				$this->rights( $user )
			);
			$this->assertSame( array(), Areas::of_user( $user ) );
		}
	}

	public function test_the_conversion_goes_in_portions_and_skips_nobody(): void {
		delete_option( Conversion::OPTION );
		$users = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$users[] = $this->person( $i % 2 ? array( 'anh_editor' ) : array(), $i % 2 ? array() : array( $this->a ) );
		}
		$other = $this->person( array(), array() );
		Conversion::run( 2 );
		$this->assertNotSame( Conversion::DONE, get_option( Conversion::OPTION ) );
		$this->assertNotNull( Assignments::get( $users[0] ) );
		$this->assertNull( Assignments::get( $users[4] ) );
		$this->assertTrue( Membership::has( $users[4], $this->a ), 'The old list counts until then.' );
		// Somebody changed before their turn keeps the change.
		Assignments::set( $users[4], $this->a, array( 'approver' ) );
		for ( $i = 0; $i < 5; $i++ ) {
			Conversion::run( 2 );
		}
		$this->assertSame( Conversion::DONE, get_option( Conversion::OPTION ) );
		$this->assertSame( array( 0 => array( 'editor' ) ), Assignments::get( $users[1] ) );
		$this->assertSame( array( 'approver' ), Assignments::roles( $users[4], $this->a ) );
		$this->assertNull( Assignments::get( $other ) );
	}

	public function test_a_role_taken_away_in_wordpress_ends_everywhere(): void {
		$user = $this->person( array( 'anh_editor', 'anh_approver' ), array( $this->a, $this->b ) );
		Assignments::convert( $user );
		get_userdata( $user )->remove_role( 'anh_editor' );
		$this->assertSame( array( 'approver' ), Assignments::roles( $user, $this->a ) );
		$orphan = $this->person( array( 'anh_operator' ), array() );
		Assignments::convert( $orphan );
		get_userdata( $orphan )->set_role( 'subscriber' );
		$this->assertSame( array(), Assignments::get( $orphan ) );
		$this->assertFalse( user_can( $orphan, Capabilities::MANAGE_SETTINGS ) );
	}

	public function test_a_deleted_newsroom_takes_its_roles_along(): void {
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Assignments::set( $user, $this->a, array( 'editor_in_chief' ) );
		Assignments::set( $user, $this->b, array( 'observer' ) );
		wp_delete_post( $this->a, true );
		$this->assertSame( array( $this->b => array( 'observer' ) ), Assignments::get( $user ) );
		$this->assertFalse( user_can( $user, Capabilities::MANAGE_NEWSROOMS ) );
	}

	public function test_what_can_be_stored(): void {
		$user = $this->person( array( 'anh_operator' ), array() );
		$this->assertFalse( Assignments::set( $user, 999999, array( 'editor' ) ) );
		$this->assertFalse( Assignments::set( 999999, $this->a, array( 'editor' ) ) );
		$this->assertFalse( Assignments::set( ServiceAccount::ensure( $this->a ), $this->a, array( 'editor' ) ) );
		$this->assertTrue( Assignments::set( $user, $this->a, array( 'editor', 'administrator', 'presenter' ) ) );
		$this->assertSame( array( $this->a => array( 'editor' ) ), Assignments::get( $user ), 'The role without a newsroom ends with the first one in a newsroom.' );
	}

	public function test_actions_of_a_newsroom_leave_the_others_alone(): void {
		$chief = $this->person( array( 'anh_editor_in_chief' ), array( $this->a ) );
		$user  = $this->person( array( 'anh_editor' ), array( $this->a, $this->b ) );
		$admin = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$login = get_userdata( $user )->user_login;

		StaffActions::save_access( $admin, $this->a, array( 'user_id' => $user, 'roles' => array( 'approver' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( array( 'approver' ), Access::roles( $user, $this->a ) );
		$this->assertSame( array( 'editor' ), Access::roles( $user, $this->b ) );

		$this->assertSame( $user, NewsroomActions::add_user( Actor::real( $chief ), $this->a, $login ) );
		$this->assertSame( array( 'approver' ), Access::roles( $user, $this->a ), 'Adding somebody again changes nothing.' );
		NewsroomActions::remove_user( Actor::real( $chief ), $this->a, $user );
		$this->assertSame( array( $this->b ), Membership::get( $user ) );
		NewsroomActions::add_user( Actor::real( $chief ), $this->a, $login );
		$this->assertSame( array(), Access::roles( $user, $this->a ), 'A newsroom role hands out no rights.' );

		Assignments::set( $chief, $this->b, array( 'observer', 'producer' ) );
		$new = NewsroomActions::save_newsroom( Actor::real( $chief ), array( 'name' => 'New' ) );
		$this->assertSame( array( 'editor_in_chief' ), Access::roles( $chief, $new ) );
	}

	public function test_section_rights_follow_the_roles_in_the_newsrooms(): void {
		update_option( Rights::OPTION, array( 'Politik' => array( 'view' => array( 'anh_approver', 'desk_chief' ) ) ) );
		$user = $this->person( array( 'anh_approver' ), array( $this->a ) );
		$sees = static fn( int $id ): bool => Desk::section_allows( Actor::real( $id ), 'view', 'Politik' );
		$this->assertTrue( $sees( $user ) );
		Assignments::convert( $user );
		$this->assertTrue( $sees( $user ) );
		Assignments::set( $user, $this->a, array( 'editor' ) );
		$this->assertFalse( $sees( $user ), 'The WordPress role no longer counts.' );
		Assignments::set( $user, $this->b, array( 'approver' ) );
		$this->assertTrue( $sees( $user ), 'Any newsroom is enough, sections know none.' );
		wp_set_current_user( $user );
		$this->assertTrue( Rights::can( 'view', 'Politik' ) );
		add_role( 'desk_chief', 'Desk chief', array( 'read' => true ) );
		$own = $this->person( array( 'desk_chief' ), array( $this->a ) );
		Assignments::convert( $own );
		$this->assertTrue( $sees( $own ), 'Other roles count as before.' );
	}
}

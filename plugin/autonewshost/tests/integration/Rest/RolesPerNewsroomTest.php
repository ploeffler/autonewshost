<?php
/**
 * Who may hand out roles in a newsroom: the rule itself and the routes that use it.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Grants;

require_once __DIR__ . '/RestCase.php';

/**
 * `colleague` is an editor in the newsroom "home".
 */
class RolesPerNewsroomTest extends RestCase {

	public function tear_down(): void {
		remove_role( 'desk_chief' );
		remove_role( 'host' );
		parent::tear_down();
	}

	/**
	 * An editor-in-chief of "home", logged in.
	 *
	 * @param bool $delegated Whether an administrator has allowed them to hand out roles.
	 */
	private function chief( bool $delegated ): Actor {
		Grants::delegate( $this->ids['home'], $delegated );
		return Actor::real( self::login( 'anh_editor_in_chief', $this->ids['home'] ) );
	}

	/**
	 * A person with roles in "home".
	 *
	 * @param string   $account WordPress role.
	 * @param string[] $roles   Roles in the newsroom.
	 */
	private function person( string $account, array $roles ): int {
		$user = self::factory()->user->create( array( 'role' => $account ) );
		if ( $roles ) {
			Assignments::set( $user, $this->ids['home'], $roles );
		}
		return $user;
	}

	/**
	 * Tries to change and to remove a person by REST, which must fail and change nothing.
	 */
	private function assert_locked( int $user, string $why ): void {
		$before = Assignments::get( $user );
		$body   = array(
			'user_id' => $user,
			'roles'   => array( 'observer' ),
		);
		$this->assertSame( 403, $this->call( 'POST', '/redaktion/{home}/personen', $body )->get_status(), $why );
		$this->assertSame( 403, $this->call( 'DELETE', '/redaktion/{home}/personen/' . $user )->get_status(), $why );
		$this->assertSame( $before, Assignments::get( $user ), $why );
	}

	private function assign( string $login, array $roles, string $room = '{home}' ): int {
		return $this->call( 'POST', "/redaktion/$room/personen", compact( 'login', 'roles' ) )->get_status();
	}

	public function test_without_the_switch_editors_in_chief_change_nobody(): void {
		$this->chief( false );
		$data = $this->call( 'GET', '/redaktion/{home}/personen' )->get_data();
		$this->assertSame( array(), $data['roles'] );
		$this->assertNotSame( '', $data['refusal'] );
		$this->assertNull( $data['delegated'], 'Only administrators see the switch.' );
		$this->assertNotContains( true, array_column( $data['people'], 'can_edit_roles' ) );
		$this->assert_locked( $this->ids['colleague'], 'Switched off.' );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'observer' ) ) );
		$this->assertSame( 403, $this->assign( 'nobody', array( 'observer' ) ), 'The same answer whether or not the account exists.' );
	}

	public function test_with_the_switch_they_assign_change_and_remove(): void {
		$chief = $this->chief( true );
		$data  = $this->call( 'GET', '/redaktion/{home}/personen' )->get_data();
		$this->assertSame( array( 'editor_in_chief', 'editor', 'script_editor', 'producer', 'approver', 'observer', 'deep_search', 'special_editor' ), $data['roles'], 'Operations has rights that an editor-in-chief has not.' );
		$this->assertSame( '', $data['refusal'] );
		$people = array_column( $data['people'], null, 'id' );
		$this->assertTrue( $people[ $this->ids['colleague'] ]['can_edit_roles'] );
		$this->assertFalse( $people[ $chief->user_id ]['can_edit_roles'] );

		$stranger = get_user_by( 'login', $this->ids['stranger_login'] )->ID;
		$this->assertSame( 200, $this->assign( $this->ids['stranger_login'], array( 'observer', 'approver' ) ) );
		$this->assertSame( array( 'approver', 'observer' ), Assignments::roles( $stranger, $this->ids['home'] ) );
		$this->assertSame( array( $this->ids['home'] ), Membership::get( $stranger ) );
		$this->assertSame( 200, $this->assign( $this->ids['stranger_login'], array( 'editor' ) ) );
		$this->assertSame( array( 'editor' ), Assignments::roles( $stranger, $this->ids['home'] ) );
		$this->assertSame( 200, $this->call( 'DELETE', '/redaktion/{home}/personen/' . $stranger )->get_status() );
		$this->assertSame( array(), Membership::get( $stranger ) );
	}

	public function test_never_more_rights_than_their_own(): void {
		$this->chief( true );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'operator' ) ) );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'observer', 'operator' ) ) );
		$this->assertSame( array(), Membership::get( get_user_by( 'login', $this->ids['stranger_login'] )->ID ) );
	}

	public function test_a_role_is_required(): void {
		$this->chief( true );
		foreach ( array( array(), array( 'administrator' ), array( 'presenter' ) ) as $roles ) {
			$this->assertSame( 400, $this->assign( $this->ids['stranger_login'], $roles ) );
		}
		self::login( 'administrator' );
		$this->assertSame( 400, $this->call( 'POST', '/redaktion/{home}/personen', array( 'login' => '{stranger_login}' ) )->get_status() );
		$this->assertSame( array(), Membership::get( get_user_by( 'login', $this->ids['stranger_login'] )->ID ) );
		$this->assertSame(
			400,
			$this->call(
				'POST',
				'/redaktion/{home}/personen',
				array(
					'user_id' => '{colleague}',
					'roles'   => array(),
				)
			)->get_status()
		);
		$this->assertSame( array( 'editor' ), Assignments::roles( $this->ids['colleague'], $this->ids['home'] ) );
	}

	public function test_who_is_out_of_their_reach(): void {
		add_role( 'desk_chief', 'Desk chief', array( Capabilities::MANAGE_SETTINGS => true ) );
		$chief = $this->chief( true );
		$this->assert_locked( $chief->user_id, 'Their own roles.' );
		$this->assert_locked( $this->person( 'administrator', array( 'observer' ) ), 'An administrator.' );
		$this->assert_locked( $this->person( 'subscriber', array( 'operator' ) ), 'A role with other rights.' );
		$this->assert_locked( $this->person( 'desk_chief', array( 'observer' ) ), 'Rights from the account.' );
		$this->assertSame( '', Grants::refusal( $chief, $this->ids['home'], array( 'observer' ), $this->person( 'subscriber', array( 'editor_in_chief' ) ) ), 'Equals are within reach.' );
	}

	public function test_adding_somebody_reveals_nothing_about_other_accounts(): void {
		$this->chief( true );
		$admin    = get_userdata( $this->person( 'administrator', array() ) )->user_login;
		$operator = $this->person( 'anh_operator', array() ); // Has the role without a newsroom.
		$answers  = array();
		foreach ( array( 'nobody', $admin, get_userdata( $operator )->user_login ) as $login ) {
			$answers[] = $this->call(
				'POST',
				'/redaktion/{home}/personen',
				array(
					'login' => $login,
					'roles' => array( 'observer' ),
				)
			);
		}
		$this->assertSame( 400, $answers[0]->get_status() );
		$this->assertEquals( $answers[0]->get_data(), $answers[1]->get_data() );
		$this->assertEquals( $answers[0]->get_data(), $answers[2]->get_data() );
		$this->assertSame( array( 'operator' ), Assignments::roles( $operator, 0 ), 'The first role in a newsroom would have ended this one.' );
	}

	public function test_the_switch_counts_for_one_newsroom_and_one_role_there(): void {
		$chief = $this->chief( true );
		Assignments::set( $chief->user_id, $this->ids['general'], array( 'editor_in_chief' ) );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'observer' ), '{general}' ), 'Not switched on there.' );
		Grants::delegate( $this->ids['general'], true );
		Assignments::set( $chief->user_id, $this->ids['general'], array( 'editor' ) );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'observer' ), '{general}' ), 'Does not manage it.' );
		$this->assertNotSame( '', Grants::refusal( $chief, $this->ids['general'], array( 'observer' ) ) );
		$this->assertSame( 403, $this->assign( $this->ids['stranger_login'], array( 'observer' ), '{empty}' ), 'Not assigned to it.' );
	}

	public function test_only_administrators_turn_the_switch(): void {
		$this->chief( true );
		$this->assertSame( 403, $this->call( 'POST', '/redaktion/{home}/rollenvergabe', array( 'active' => false ) )->get_status() );
		$this->chief( false );
		$this->assertSame( 403, $this->call( 'POST', '/redaktion/{home}/rollenvergabe', array( 'active' => true ) )->get_status() );
		$this->call( 'POST', '/redaktion/{home}', array( 'anh_roles_delegated' => '1', 'delegated' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertFalse( Grants::delegated( $this->ids['home'] ) );

		self::login( 'administrator' );
		$this->assertFalse( $this->call( 'GET', '/redaktion/{home}/personen' )->get_data()['delegated'] );
		$this->assertTrue( $this->call( 'POST', '/redaktion/{home}/rollenvergabe', array( 'active' => true ) )->get_data()['delegated'] );
		$this->assertTrue( Grants::delegated( $this->ids['home'] ) );
		$this->assertFalse( Grants::delegated( $this->ids['general'] ) );
		$this->assertSame( 400, $this->call( 'POST', '/redaktion/{home}/rollenvergabe', array() )->get_status() );
		$this->assertFalse( $this->call( 'POST', '/redaktion/{home}/rollenvergabe', array( 'active' => false ) )->get_data()['delegated'] );
	}

	public function test_administrators_and_people_who_may_change_user_roles_need_no_switch(): void {
		self::login( 'administrator' );
		$this->assertSame( 200, $this->assign( $this->ids['stranger_login'], array( 'operator' ) ) );
		if ( is_multisite() ) {
			return; // There only administrators of the network change user roles.
		}
		add_role( 'host', 'Host', array( 'promote_users' => true ) );
		$host = $this->person( 'host', array( 'editor_in_chief' ) );
		wp_set_current_user( $host );
		$stranger = get_user_by( 'login', $this->ids['stranger_login'] )->ID;
		$this->assertSame( 200, $this->assign( $this->ids['stranger_login'], array( 'editor' ) ) );
		$this->assertSame( array( 'editor' ), Assignments::roles( $stranger, $this->ids['home'] ) );
		$this->assertSame( '', Grants::refusal( Actor::real( $host ), $this->ids['home'], array( 'operator' ) ) );
		$this->assertNotSame( '', Grants::refusal( Actor::real( $host ), $this->ids['general'], array( 'observer' ) ), 'Only where they manage the newsroom.' );
	}

	public function test_virtual_staff_hand_out_nothing(): void {
		Grants::delegate( $this->ids['home'], true );
		$member = Autonewshost\Newsroom\Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'editor_in_chief',
				'name'        => 'Virtual',
			)
		);
		$actor  = Actor::acting_as( new StaffId( $member ) );
		$input  = array(
			'user_id' => $this->ids['colleague'],
			'roles'   => array( 'observer' ),
		);
		$this->assertWPError( StaffActions::save_access( $actor, $this->ids['home'], $input ) );
		$this->assertWPError( NewsroomActions::remove_user( $actor, $this->ids['home'], $this->ids['colleague'] ) );
		$this->assertWPError( StaffActions::delegate_roles( $actor, $this->ids['home'], false ) );
	}

	public function test_somebody_without_a_role_stays_visible_and_can_get_one(): void {
		$this->chief( true );
		$user = $this->person( 'subscriber', array() );
		Assignments::set( $user, $this->ids['home'], array() );
		$find = fn(): array => array_column( $this->call( 'GET', '/redaktion/{home}/personen' )->get_data()['people'], null, 'id' )[ $user ];
		$this->assertSame( array( array(), false, true ), array( $find()['roles'], $find()['access'], $find()['can_edit_roles'] ) );
		$this->assertSame( 200, $this->assign( get_userdata( $user )->user_login, array( 'observer' ) ) );
		$this->assertSame( array( array( 'observer' ), true ), array( $find()['roles'], $find()['access'] ) );
	}
}

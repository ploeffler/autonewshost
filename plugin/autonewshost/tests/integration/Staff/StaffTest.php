<?php
/**
 * Presenters and people inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Admin\StaffModule;
use Autonewshost\Admin\StaffPages;
use Autonewshost\Approval\Episode;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Module;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Staff\Speaker;

/**
 * Choice per show, replacement, speaker line and role assignment.
 */
class StaffTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $show;

	/**
	 * The two presenters.
	 *
	 * @var int[]
	 */
	private array $presenters;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom     = Repository::find( 'allgemein' )->id;
		$this->show         = Template::save(
			array(
				'title'       => 'Hauptausgabe',
				'newsroom_id' => $this->newsroom,
			)
		);
		$this->presenters   = array( Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id );
		$this->presenters[] = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite Stimme',
				'voice'       => 'voice-b',
			)
		);
		// Tests of single parts may run without the boot of the plugin.
		Module::register();
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	private function episode( string $text ): Episode {
		$id     = Episodes::create( $this->show );
		$script = new Script( Script::READY, 'de', true, array( new Segment( 'intro', $text ) ), array(), array() );
		return new Episode( $id, $this->show, null, 'planned', 1, $script->hash(), $script );
	}

	private function user( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		Membership::set( $id, array( $this->newsroom ) );
		return $id;
	}

	public function test_presenters_take_turns_and_keep_their_episode(): void {
		Presenters::save_show( $this->show, $this->presenters, Rotation::ROTATE );
		$show  = Template::get( $this->show );
		$first = $this->episode( 'eins' );

		$a = apply_filters( 'anh_render_presenter', array(), $show, $first );
		$b = apply_filters( 'anh_render_presenter', array(), $show, $this->episode( 'zwei' ) );

		$this->assertSame( Repository::member( $this->presenters[0] )->name, $a['name'] );
		$this->assertSame( array( 'name' => 'Zweite Stimme', 'voice' => 'voice-b' ), $b ); // phpcs:ignore WordPress.Arrays
		// A second attempt names the same one.
		$this->assertSame( $a, Speaker::assign( $first, $show ) );
	}

	public function test_a_deactivated_presenter_is_replaced_and_the_page_names_the_speaker(): void {
		Presenters::save_show( $this->show, array( $this->presenters[1] ), Rotation::FIXED );
		$show    = Template::get( $this->show );
		$episode = $this->episode( 'eins' );
		$this->assertSame( 'Zweite Stimme', Speaker::assign( $episode, $show )['name'] );

		Repository::set_active( $this->presenters[1], false );
		$name = Speaker::assign( $episode, $show )['name'];
		$this->assertSame( Repository::member( $this->presenters[0] )->name, $name );

		$record = array(
			'episode_id'  => $episode->id,
			'script_hash' => $episode->script_hash,
		);
		$html   = Module::player( '<div><p class="anh-disclosure">KI</p><video></video></div>', $record );
		$this->assertStringContainsString( '</p><p class="anh-speaker">Presenter: ' . esc_html( $name ), $html );
		$this->assertSame( '', Speaker::line( array( 'script_hash' => 'other' ) + $record ) );
	}

	public function test_without_a_presenter_the_episode_names_nobody(): void {
		array_map( static fn( int $id ) => Repository::set_active( $id, false ), $this->presenters );
		$episode = $this->episode( 'eins' );
		$this->assertSame( array( 'name' => '', 'voice' => '' ), Speaker::assign( $episode, Template::get( $this->show ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array(), Speaker::stored( $episode->id ) );
	}

	public function test_number_of_presenters_follows_the_format(): void {
		$chief = Actor::real( $this->user( 'anh_editor_in_chief' ) );
		update_post_meta( $this->show, Presenters::META_SHOW, array( 'ids' => $this->presenters, 'mode' => 'fixed' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 1, Presenters::of_show( $this->show )['count'] );

		foreach ( array( '0', '3', '-1', 'zwei', array( 2 ) ) as $wrong ) {
			$this->assertWPError( StaffActions::save_show( $chief, $this->show, array( 'count' => $wrong ) ) );
		}
		$this->assertSame( $this->show, StaffActions::save_show( $chief, $this->show, array( 'count' => 2 ) ) );
		$this->assertSame( 2, Presenters::of_show( $this->show )['count'] );
		$cast = fn(): array => array_column( Presenters::cast( $this->show, Template::get( $this->show ), time() ), 'id' );
		$this->assertSame( $this->presenters, $cast() );

		Repository::set_active( $this->presenters[1], false );
		$this->assertSame( array( $this->presenters[0] ), $cast() );
		Repository::set_active( $this->presenters[1], true );

		// Another format allows one only; the number no longer fits and does not get in the way.
		Template::save( array( 'format' => 'short' ) + Template::get( $this->show ), $this->show );
		$this->assertCount( 1, $cast() );
		$this->assertSame( $this->show, StaffActions::save_show( $chief, $this->show, array() ) );
		$this->assertSame( 1, Presenters::of_show( $this->show )['count'] );
	}

	public function test_only_presenters_of_the_own_newsroom_can_be_chosen(): void {
		$other  = Repository::save_newsroom( array( 'name' => 'Andere' ) );
		$member = Repository::save_staff(
			array(
				'newsroom_id' => $other,
				'role'        => Roles::PRESENTER,
				'name'        => 'Fremd',
			)
		);
		$input  = array(
			'presenters' => array( $this->presenters[0], $member ),
			'count'      => 2,
		);
		$this->assertWPError( StaffActions::save_show( Actor::real( $this->user( 'anh_editor_in_chief' ) ), $this->show, $input ) );
		$this->assertSame( 1, Presenters::of_show( $this->show )['count'] );
	}

	/**
	 * An episode in which both presenters speak.
	 */
	private function shared_episode(): Episode {
		$script = new Script(
			Script::READY,
			'de',
			true,
			array(
				new Segment( 'intro', 'eins', speaker: $this->presenters[1] ),
				new Segment( 'story', 'zwei', 1, speaker: $this->presenters[0] ),
			)
		);
		return new Episode( Episodes::create( $this->show ), $this->show, null, 'approved', 1, $script->hash(), $script );
	}

	public function test_all_speakers_are_kept_and_named(): void {
		$episode = $this->shared_episode();
		$show    = Template::get( $this->show );
		$first   = Repository::member( $this->presenters[0] )->name;
		$this->assertSame( array( 'name' => 'Zweite Stimme', 'voice' => 'voice-b' ), Speaker::assign( $episode, $show ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( $this->presenters[1], Speaker::stored( $episode->id )['id'] );

		$record = array(
			'episode_id'  => $episode->id,
			'script_hash' => $episode->script_hash,
		);
		$this->assertStringContainsString( esc_html( "Presenters: Zweite Stimme (virtual), $first (virtual). Newsroom: " ), Speaker::line( $record ) );

		// Once handed over, a later change does not matter any more.
		Repository::set_active( $this->presenters[1], false );
		$this->assertSame( 'Zweite Stimme', Speaker::assign( $episode, $show )['name'] );

		// An entry of version 1.1.
		$stored = Speaker::stored( $episode->id );
		unset( $stored['speakers'] );
		update_option( Speaker::PREFIX . $episode->id, $stored );
		$this->assertStringContainsString( 'Presenter: Zweite Stimme (virtual). Newsroom: ', Speaker::line( $record ) );
	}

	public function test_a_script_with_a_deactivated_speaker_is_not_handed_over(): void {
		$episode = $this->shared_episode();
		Repository::set_active( $this->presenters[0], false );
		$this->expectException( RuntimeException::class );
		Speaker::assign( $episode, Template::get( $this->show ) );
	}

	public function test_presenter_changes_follow_the_matrix(): void {
		$input = array(
			'voice'      => 'neu',
			'appearance' => 'Blaues Sakko',
			'weekdays'   => array( '5', '1', '9' ),
		);
		$this->assertWPError( StaffActions::save_presenter( Actor::real( $this->user( 'anh_observer' ) ), $this->presenters[0], $input ) );

		$chief = Actor::real( $this->user( 'anh_editor_in_chief' ) );
		$this->assertSame( $this->presenters[0], StaffActions::save_presenter( $chief, $this->presenters[0], $input ) );
		$this->assertSame( 'neu', Repository::member( $this->presenters[0] )->voice );
		$this->assertSame( array( 1, 5 ), Presenters::weekdays( $this->presenters[0] ) );
		$this->assertSame( 'Blaues Sakko', Presenters::appearance( $this->presenters[0] ) );

		// Editors manage shows, not staff; virtual staff pass the same checks.
		$editor = Actor::acting_as( new StaffId( Repository::staff( $this->newsroom, Roles::EDITOR )[0]->id ) );
		$this->assertWPError( StaffActions::save_presenter( $editor, $this->presenters[0], $input ) );
		$this->assertSame( $this->show, StaffActions::save_show( $editor, $this->show, array( 'presenters' => array( (string) $this->presenters[1] ) ) ) );
		$this->assertWPError( StaffActions::save_show( $editor, $this->show, array( 'presenters' => array( '999999' ) ) ) );
	}

	public function test_only_people_who_may_promote_users_hand_out_roles(): void {
		$person = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$input  = array(
			'user_id' => (string) $person,
			'roles'   => array( 'editor', 'administrator' ),
		);
		$chief  = Actor::real( $this->user( 'anh_editor_in_chief' ) );
		$this->assertWPError( StaffActions::save_access( $chief, $this->newsroom, $input ) );
		$this->assertSame( array(), Access::roles( $person, $this->newsroom ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->assertSame( $person, StaffActions::save_access( Actor::real( $admin ), $this->newsroom, $input ) );
		$this->assertTrue( Membership::has( $person, $this->newsroom ) );
		$this->assertSame( array( 'editor' ), Access::roles( $person, $this->newsroom ) );
		$this->assertContains( $person, wp_list_pluck( Access::members( $this->newsroom ), 'ID' ) );
		$this->assertTrue( user_can( $person, Capabilities::EDIT_SCRIPTS ) );
		// Nothing changes at the account, so going back to 1.3 gives nobody a role.
		$this->assertSame( array( 'subscriber' ), array_values( get_userdata( $person )->roles ) );

		$input['roles'] = array( 'administrator' );
		$this->assertWPError( StaffActions::save_access( Actor::real( $admin ), $this->newsroom, $input ), 'Nobody is assigned without a role.' );
		$this->assertSame( array( 'editor' ), Access::roles( $person, $this->newsroom ) );
		NewsroomActions::remove_user( Actor::real( $admin ), $this->newsroom, $person );
		$this->assertFalse( user_can( $person, Capabilities::VIEW ) );
	}
}

<?php
/**
 * Presenters and people inside a real WordPress.
 *
 * @package Autonewshost
 */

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
		// Without Factchecker the plugin stays paused, so the test wires the component.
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
		$this->assertSame( array(), Access::roles( $person ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->assertSame( $person, StaffActions::save_access( Actor::real( $admin ), $this->newsroom, $input ) );
		$this->assertTrue( Membership::has( $person, $this->newsroom ) );
		$this->assertSame( array( 'editor' ), Access::roles( $person ) );
		$this->assertSame( array( 'subscriber', 'anh_editor' ), array_values( get_userdata( $person )->roles ) );

		$input['roles'] = array();
		StaffActions::save_access( Actor::real( $admin ), $this->newsroom, $input );
		$this->assertSame( array( 'subscriber' ), array_values( get_userdata( $person )->roles ) );
	}

	public function test_page_and_menu(): void {
		$this->assertArrayHasKey( StaffPages::SLUG, StaffModule::pages( array() ) );
		wp_set_current_user( $this->user( 'anh_observer' ) );
		ob_start();
		StaffPages::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Hauptausgabe', $html );
		$this->assertStringContainsString( '<fieldset disabled>', $html );
		$this->assertStringNotContainsString( 'name="action"', $html );
	}
}

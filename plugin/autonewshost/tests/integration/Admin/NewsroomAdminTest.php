<?php
/**
 * Newsroom and show administration inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.Security.NonceVerification.Missing -- The tests fill the request themselves.

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomModule;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Admin\NewsroomPages;
use Autonewshost\Admin\ShowActions;
use Autonewshost\Admin\ShowPages;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

/**
 * Editor-in-chief, restricted editor, observer and virtual staff.
 */
class NewsroomAdminTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $other;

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
		$this->other    = Repository::save_newsroom( array( 'name' => 'Other' ) );
	}

	public function tear_down(): void {
		Actor::reset();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function person( string $role ): Actor {
		$user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
		Membership::set( $user_id, array( $this->newsroom ) );
		wp_set_current_user( $user_id );
		return Actor::real( $user_id );
	}

	private function virtual( string $role ): Actor {
		return Actor::acting_as( new StaffId( Repository::staff( $this->newsroom, $role )[0]->id ) );
	}

	private function show_input( array $change = array() ): array {
		return $change + array(
			'title'       => 'Evening',
			'newsroom_id' => (string) $this->newsroom,
			'format'      => 'main',
			'min_rating'  => 'multiple',
			'approval'    => 'auto_rules',
			'channels'    => array( 'website' ),
		);
	}

	private function assert_code( string $code, $result ): void {
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code(), $result->get_error_message() );
	}

	private function render( callable $page, array $query = array() ): string {
		$_GET = $query;
		ob_start();
		$page();
		return (string) ob_get_clean();
	}

	public function test_editor_in_chief_manages_newsroom_staff_users_and_shows(): void {
		$chief = $this->person( 'editor_in_chief' );

		$this->assertSame(
			$this->newsroom,
			NewsroomActions::save_newsroom(
				$chief,
				array(
					'name'     => 'Allgemein',
					'ressorts' => "Politik\r\nSport\n",
					'language' => 'DE',
					'style'    => array( 'tone' => 'calm' ),
				),
				$this->newsroom
			)
		);
		$newsroom = Repository::find( $this->newsroom );
		$this->assertSame( array( 'Politik', 'Sport' ), $newsroom->ressorts );
		$this->assertSame( 'de', $newsroom->language );
		$this->assertSame( 'calm', $newsroom->style['tone'] );
		$this->assertSame( 'allgemein', $newsroom->key );

		$staff = NewsroomActions::save_staff(
			$chief,
			array(
				'newsroom_id' => $this->newsroom,
				'name'        => 'Anna',
				'role'        => 'editor',
				'duties'      => 'Sport',
			)
		);
		$this->assertIsInt( $staff );
		NewsroomActions::set_staff_active( $chief, $staff, false );
		$this->assertFalse( Repository::member( $staff )->active );

		$user = self::factory()->user->create(
			array(
				'user_login' => 'bea',
				'role'       => 'anh_editor',
			)
		);
		$this->assertSame( $user, NewsroomActions::add_user( $chief, $this->newsroom, 'bea' ) );
		$this->assertTrue( Membership::has( $user, $this->newsroom ) );
		NewsroomActions::remove_user( $chief, $this->newsroom, $user );
		$this->assertFalse( Membership::has( $user, $this->newsroom ) );

		$new = NewsroomActions::save_newsroom(
			$chief,
			array(
				'name'          => 'Local',
				'virtual_staff' => '1',
			)
		);
		$this->assertTrue( Membership::has( $chief->user_id, $new ) );
		$this->assertCount( 8, Repository::staff( $new ) );
		$this->assertSame( $new, NewsroomActions::set_newsroom_active( $chief, $new, false ) );
		$this->assertNull( Repository::find( $new ) );
		NewsroomActions::set_newsroom_active( $chief, $new, true );
		$this->assertNotNull( Repository::find( $new ) );

		$show = ShowActions::save(
			$chief,
			$this->show_input(
				array(
					'approval' => 'human_required',
					'sections' => "politik:5\nsport",
				)
			)
		);
		$this->assertIsInt( $show );
		$this->assertSame( 'human_required', Template::get( $show )['approval'] );
		$this->assertSame( 5, Template::get( $show )['sections'][0]['weight'] );

		$log = Log::of( 'show', $show );
		$this->assertSame( 'created', $log[0]['action'] );
		$this->assertSame( 'real', $log[0]['actor_type'] );
	}

	public function test_editor_is_restricted_to_shows_without_release_rules(): void {
		$editor = $this->person( 'editor' );
		$member = Repository::staff( $this->newsroom, 'editor' )[0];

		$this->assert_code( NewsroomGuard::FORBIDDEN, NewsroomActions::save_newsroom( $editor, array( 'name' => 'X' ), $this->newsroom ) );
		$this->assert_code(
			NewsroomGuard::FORBIDDEN,
			NewsroomActions::save_staff(
				$editor,
				array(
					'name' => 'X',
					'role' => 'editor',
				),
				$member->id
			)
		);
		$this->assert_code( NewsroomGuard::FORBIDDEN, NewsroomActions::add_user( $editor, $this->newsroom, 'admin' ) );

		$show = ShowActions::save( $editor, $this->show_input() );
		$this->assertIsInt( $show );
		$this->assertSame( $show, ShowActions::save( $editor, $this->show_input( array( 'title' => 'Night' ) ), $show ) );
		foreach ( array( array( 'approval' => 'auto' ), array( 'min_rating' => 'single' ), array( 'include_contradictory' => '1' ), array( 'include_unverifiable' => '1' ) ) as $change ) {
			$this->assert_code( NewsroomGuard::FORBIDDEN, ShowActions::save( $editor, $this->show_input( $change ), $show ) );
		}
		$this->assertSame( 'auto_rules', Template::get( $show )['approval'] );
		$this->assert_code( NewsroomGuard::FORBIDDEN, ShowActions::save( $editor, $this->show_input( array( 'newsroom_id' => $this->other ) ), $show ) );
		$this->assert_code( NewsroomGuard::FORBIDDEN, ShowActions::save( $editor, $this->show_input( array( 'newsroom_id' => $this->other ) ) ) );
	}

	public function test_observer_sees_but_changes_nothing(): void {
		$show     = ShowActions::save( $this->person( 'editor_in_chief' ), $this->show_input() );
		$observer = $this->person( 'observer' );
		$member   = Repository::staff( $this->newsroom, 'editor' )[0];
		$forms    = array(
			'anh_save_newsroom'   => $this->newsroom,
			'anh_newsroom_state'  => $this->newsroom,
			'anh_delete_newsroom' => $this->newsroom,
			'anh_add_user'        => $this->newsroom,
			'anh_remove_user'     => $this->newsroom,
			'anh_save_staff'      => $member->id,
			'anh_staff_state'     => $member->id,
			'anh_save_show'       => $show,
			'anh_show_state'      => $show,
			'anh_save_schedule'   => 0,
		);
		$this->assertSame( NewsroomModule::ACTIONS, array_keys( $forms ) );
		foreach ( $forms as $action => $id ) {
			$input = $this->show_input(
				array(
					'name'  => 'Changed',
					'role'  => 'editor',
					'login' => 'admin',
					'title' => 'Changed',
				)
			);
			$this->assert_code( NewsroomGuard::FORBIDDEN, NewsroomModule::run( $observer, $action, $id, $input ) );
		}
		$this->assertSame( 'Evening', Template::get( $show )['title'] );

		$screens = array(
			$this->render( array( NewsroomPages::class, 'render' ) ),
			$this->render( array( NewsroomPages::class, 'render' ), array( 'newsroom' => (string) $this->newsroom ) ),
			$this->render( array( NewsroomPages::class, 'render' ), array( 'staff' => (string) $member->id ) ),
			$this->render( array( ShowPages::class, 'render' ) ),
			$this->render( array( ShowPages::class, 'render' ), array( 'show' => (string) $show ) ),
		);
		foreach ( $screens as $html ) {
			$this->assertStringNotContainsString( 'method="post"', $html );
			$this->assertStringNotContainsString( 'type="submit"', $html );
			$this->assertStringNotContainsString( 'Not found', $html );
		}
		$this->assertStringContainsString( 'Evening', $screens[3] );
		$this->assertStringContainsString( '<fieldset disabled>', $screens[4] );
		$this->assertStringNotContainsString( 'Other', $screens[0] );
		$this->assertStringContainsString( 'Not found', $this->render( array( NewsroomPages::class, 'render' ), array( 'newsroom' => (string) $this->other ) ) );
		$this->assertStringContainsString( 'Not found', $this->render( array( ShowPages::class, 'render' ), array( 'show' => 'new' ) ) );
	}

	public function test_virtual_staff_act_in_their_own_newsroom_only(): void {
		$chief = $this->virtual( 'editor_in_chief' );
		$show  = ShowActions::save( $chief, $this->show_input( array( 'approval' => 'auto' ) ) );
		$this->assertIsInt( $show );
		$this->assertIsInt(
			NewsroomActions::save_staff(
				$chief,
				array(
					'newsroom_id' => $this->newsroom,
					'name'        => 'Max',
					'role'        => 'presenter',
				)
			)
		);
		$this->assertSame( $this->newsroom, NewsroomActions::save_newsroom( $chief, array( 'name' => 'Allgemein' ), $this->newsroom ) );
		$this->assert_code( NewsroomGuard::FORBIDDEN, NewsroomActions::save_newsroom( $chief, array( 'name' => 'X' ), $this->other ) );
		$this->assert_code( NewsroomGuard::FORBIDDEN, ShowActions::save( $chief, $this->show_input( array( 'newsroom_id' => $this->other ) ) ) );
		$this->assertSame( 'virtual', Log::of( 'show', $show )[0]['actor_type'] );

		$this->assert_code( NewsroomGuard::FORBIDDEN, ShowActions::save( $this->virtual( 'observer' ), $this->show_input() ) );

		// The service account itself never reaches a screen or a form.
		$account = ServiceAccount::ensure( $this->newsroom );
		$this->assertSame( 0, ServiceAccount::deny_current_user( $account ) );
		$this->assert_code( NewsroomGuard::INVALID, NewsroomActions::add_user( $chief, $this->newsroom, get_userdata( $account )->user_login ) );
	}

	public function test_input_is_validated(): void {
		$chief = $this->person( 'editor_in_chief' );
		$this->assert_code( NewsroomGuard::INVALID, NewsroomActions::save_newsroom( $chief, array( 'name' => ' ' ), $this->newsroom ) );
		$this->assert_code(
			NewsroomGuard::INVALID,
			NewsroomActions::save_newsroom(
				$chief,
				array(
					'name'     => 'A',
					'language' => 'german',
				)
			)
		);
		$this->assert_code( NewsroomGuard::INVALID, NewsroomActions::set_newsroom_active( $chief, $this->newsroom, false ) );
		$this->assert_code(
			NewsroomGuard::INVALID,
			NewsroomActions::save_staff(
				$chief,
				array(
					'newsroom_id' => $this->newsroom,
					'name'        => 'A',
					'role'        => 'king',
				)
			)
		);
		$this->assert_code(
			NewsroomGuard::INVALID,
			NewsroomActions::save_staff(
				$chief,
				array(
					'newsroom_id' => $this->newsroom,
					'name'        => 'A',
					'role'        => 'editor',
					'images'      => '999999',
				)
			)
		);
		$this->assert_code( NewsroomGuard::INVALID, NewsroomActions::add_user( $chief, $this->newsroom, 'nobody' ) );
		foreach ( array(
			array( 'title' => '' ),
			array( 'format' => 'nope' ),
			array( 'length' => '5' ),
			array( 'sections' => 'politik:200' ),
			array( 'blocked_sources' => 'not a domain' ),
			array( 'language' => 'deutsch' ),
		) as $change ) {
			$this->assert_code( NewsroomGuard::INVALID, ShowActions::save( $chief, $this->show_input( $change ) ) );
		}
		$this->assert_code( NewsroomGuard::INVALID, ShowActions::save( $chief, $this->show_input(), 999999 ) );
	}

	public function test_deactivated_show_stays_deactivated_after_editing(): void {
		$chief = $this->person( 'editor_in_chief' );
		$show  = ShowActions::save( $chief, $this->show_input() );
		ShowActions::set_active( $chief, $show, false );
		$this->assertSame( 'draft', get_post_status( $show ) );
		ShowActions::save( $chief, $this->show_input( array( 'title' => 'Night' ) ), $show );
		$this->assertSame( 'draft', get_post_status( $show ) );
		$this->assertSame( 'Night', Template::get( $show )['title'] );
		ShowActions::set_active( $chief, $show, true );
		$this->assertSame( 'publish', get_post_status( $show ) );
	}

	public function test_form_needs_a_valid_nonce(): void {
		$this->person( 'editor_in_chief' );
		$_POST    = array(
			'action' => 'anh_save_newsroom',
			'id'     => (string) $this->newsroom,
			'name'   => 'Changed',
		);
		$_REQUEST = $_POST + array( '_wpnonce' => 'wrong' );
		try {
			NewsroomModule::handle();
			$this->fail( 'Accepted a wrong nonce.' );
		} catch ( WPDieException $e ) {
			$this->assertNotSame( 'Changed', Repository::find( $this->newsroom )->name );
		}
	}

	public function test_form_saves_redirects_and_keeps_rejected_input(): void {
		$this->person( 'editor_in_chief' );
		$stop = static function ( string $location ): void {
			throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
		add_filter( 'wp_redirect', $stop );
		$send = function ( string $name ): string {
			$_POST    = array(
				'action' => 'anh_save_newsroom',
				'id'     => (string) $this->newsroom,
				'name'   => $name,
			);
			$_REQUEST = $_POST + array( '_wpnonce' => wp_create_nonce( 'anh_save_newsroom_' . $this->newsroom ) );
			try {
				NewsroomModule::handle();
			} catch ( RuntimeException $e ) {
				return $e->getMessage();
			}
			return '';
		};

		$this->assertNotSame( '', $send( addslashes( "Peter's desk" ) ) );
		$this->assertSame( "Peter's desk", Repository::find( $this->newsroom )->name );
		$this->assertSame( array(), NewsroomNotice::take()['errors'] );

		$send( '' );
		$html = $this->render( array( NewsroomPages::class, 'render' ), array( 'newsroom' => (string) $this->newsroom ) );
		$this->assertStringContainsString( 'notice-error', $html );
		remove_filter( 'wp_redirect', $stop );
	}
}

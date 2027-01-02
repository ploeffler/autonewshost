<?php
/**
 * Role matrix, WordPress roles and uninstall inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Installer;
use Autonewshost\Roles\Matrix;
use Autonewshost\Roles\Module;

/**
 * The expected matrix is written out here on purpose: a change of rights has to
 * show up in this test too.
 */
class RolesTest extends WP_UnitTestCase {

	private const ROLES = array( 'editor_in_chief', 'editor', 'script_editor', 'producer', 'approver', 'observer', 'operator', 'presenter', 'deep_search', 'special_editor' );

	// One column per role, in the order of ROLES.
	private const EXPECTED = array(
		'anh_view'                => '1111111011',
		'anh_manage_settings'     => '0000001000',
		'anh_manage_newsrooms'    => '1000000000',
		'anh_manage_staff'        => '1000000000',
		'anh_manage_shows'        => '1100000000',
		'anh_edit_scripts'        => '1110000000',
		'anh_review_scripts'      => '1110000000',
		'anh_approve_episodes'    => '1000100000',
		'anh_publish_episodes'    => '1000000000',
		'anh_delete_episodes'     => '1000000000',
		'anh_manage_schedule'     => '1100000000',
		'anh_trigger_breaking'    => '1100000000',
		'anh_run_jobs'            => '1001001000',
		'anh_view_costs'          => '1000001000',
		'anh_manage_distribution' => '0000001000',
		'anh_view_log'            => '1101011000',
		'anh_manage_studio'       => '1001000000',
		'anh_manage_media'        => '1101000000',
		'anh_counter_research'    => '1110000010',
		'anh_manage_newsletter'   => '1100000000',
	);

	private int $newsroom;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		// Joins only with the counter research, so the seeded newsroom has none.
		Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => 'deep_search',
				'name'        => 'Deep-Search',
			)
		);
		// Comes per newsroom and not with the standard roles, so it is missing too.
		Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => 'special_editor',
				'name'        => 'Spezialredakteur',
			)
		);
		$this->other = Repository::save_newsroom( array( 'name' => 'Other' ) );
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	public function test_matrix_covers_every_capability(): void {
		$this->assertSame( Capabilities::all(), array_keys( self::EXPECTED ) );
	}

	public function test_matrix_for_virtual_actors(): void {
		foreach ( self::ROLES as $column => $role ) {
			$member = Repository::staff( $this->newsroom, $role )[0];
			$actor  = Actor::acting_as( new StaffId( $member->id ) );
			foreach ( self::EXPECTED as $cap => $row ) {
				$may = '1' === $row[ $column ];
				$this->assertSame( $may, Matrix::allowed( $actor, $cap, $this->newsroom ), "virtual $role $cap" );
				$this->assertSame( $may, Matrix::allowed( $actor, $cap, null ), "virtual $role $cap, no newsroom" );
				$this->assertFalse( Matrix::allowed( $actor, $cap, $this->other ), "virtual $role $cap, other newsroom" );
			}
		}
	}

	public function test_matrix_for_real_users(): void {
		foreach ( self::ROLES as $column => $role ) {
			// Presenters have no WordPress role.
			$wp_role = 'presenter' === $role ? 'subscriber' : "anh_$role";
			$user_id = self::factory()->user->create( array( 'role' => $wp_role ) );
			Membership::set( $user_id, array( $this->newsroom ) );
			$actor = Actor::real( $user_id );
			foreach ( self::EXPECTED as $cap => $row ) {
				$may = '1' === $row[ $column ];
				$this->assertSame( $may, Matrix::allowed( $actor, $cap, $this->newsroom ), "real $role $cap" );
				$this->assertSame( $may, Matrix::allowed( $actor, $cap, null ), "real $role $cap, no newsroom" );
				$this->assertFalse( Matrix::allowed( $actor, $cap, $this->other ), "real $role $cap, other newsroom" );
			}
		}
	}

	public function test_administrators_may_do_everything_in_every_newsroom(): void {
		$actor = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( Capabilities::all() as $cap ) {
			$this->assertTrue( Matrix::allowed( $actor, $cap, $this->other ), $cap );
		}
		$this->assertFalse( Matrix::allowed( $actor, 'manage_options', null ) );
	}

	public function test_newsroom_meta_capability(): void {
		Module::register();
		$chief = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		Membership::set( $chief, array( $this->newsroom ) );
		$this->assertTrue( user_can( $chief, Capabilities::EDIT_NEWSROOM, $this->newsroom ) );
		$this->assertFalse( user_can( $chief, Capabilities::EDIT_NEWSROOM, $this->other ) );
		$this->assertFalse( user_can( $chief, Capabilities::EDIT_NEWSROOM ) );
		$editor = self::factory()->user->create( array( 'role' => 'anh_editor' ) );
		Membership::set( $editor, array( $this->newsroom ) );
		$this->assertFalse( user_can( $editor, Capabilities::EDIT_NEWSROOM, $this->newsroom ) );
	}

	public function test_filter_change_is_written_to_the_roles(): void {
		$filter = static function ( array $roles ): array {
			$roles['editor']['capabilities'] = array( Capabilities::VIEW );
			unset( $roles['observer'] );
			return $roles;
		};
		add_filter( 'anh_roles', $filter );
		Installer::maybe_sync();
		$this->assertFalse( get_role( 'anh_editor' )->has_cap( Capabilities::EDIT_SCRIPTS ) );
		$this->assertNull( get_role( 'anh_observer' ) );
		remove_filter( 'anh_roles', $filter );
		Installer::maybe_sync();
		$this->assertTrue( get_role( 'anh_editor' )->has_cap( Capabilities::EDIT_SCRIPTS ) );
		$this->assertNotNull( get_role( 'anh_observer' ) );
	}

	public function test_deactivation_keeps_the_roles(): void {
		do_action( 'deactivate_' . plugin_basename( ANH_FILE ), false );
		$this->assertNotNull( get_role( 'anh_editor' ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( Capabilities::MANAGE_SETTINGS ) );
	}

	public function test_uninstall_keeps_roles_unless_requested(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( ANH_FILE ) );
		}
		update_option( 'anh_settings', array( 'delete_data_on_uninstall' => false ) );
		require ANH_DIR . 'uninstall.php';
		$this->assertNotNull( get_role( 'anh_editor' ) );

		update_option( 'anh_settings', array( 'delete_data_on_uninstall' => true ) );
		require ANH_DIR . 'uninstall.php';
		$this->assertNull( get_role( 'anh_editor' ) );
		$this->assertFalse( get_role( 'administrator' )->has_cap( Capabilities::MANAGE_SETTINGS ) );
		$this->assertFalse( get_option( Installer::OPTION ) );
	}
}

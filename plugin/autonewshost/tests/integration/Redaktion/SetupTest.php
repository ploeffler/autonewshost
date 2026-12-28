<?php
/**
 * The setup: who may use it, when the site offers it and what it reports.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Redaktion\Setup;
use Autonewshost\Redaktion\SetupRest;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';

/**
 * Routes and offers of the setup.
 */
class SetupTest extends RestCase {

	private const SECRET = 'sk-klartext-0123456789';

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private static function connect( int $calls ): string {
		return Connections::save( new Connection( '', 'anthropic', settings: array( 'api_key' => self::SECRET ), limit_calls: $calls ) )->id;
	}

	/**
	 * A site as after activation: no show.
	 */
	private function fresh_site(): void {
		wp_delete_post( $this->ids['show'], true );
		wp_delete_post( $this->ids['other'], true );
	}

	private static function notice( string $screen = 'dashboard' ): string {
		set_current_screen( $screen );
		ob_start();
		Setup::notice();
		unset( $GLOBALS['current_screen'] );
		return (string) ob_get_clean();
	}

	public function test_only_administrators_may_use_the_routes(): void {
		foreach ( array( 'anh_chief', 'anh_editor', 'editor', 'subscriber', '' ) as $role ) {
			if ( '' === $role ) {
				wp_set_current_user( 0 );
			} else {
				self::login( $role, $this->ids['home'] );
			}
			foreach ( SetupRest::ROUTES as list( $path, $method ) ) {
				$this->assertContains( $this->call( $method, $path )->get_status(), array( 401, 403 ), "$role $method $path" );
			}
		}
		$this->assertFalse( get_option( Setup::CLOSED ) );
	}

	public function test_a_new_site_offers_the_setup_until_it_is_closed(): void {
		$areas = array( 'heute' => array( 'title' => 'Today' ) );
		$this->admin();
		$this->assertFalse( Setup::pending(), 'There are shows.' );
		$this->assertSame( array( 'heute', Setup::AREA ), array_keys( Setup::add_area( $areas ) ) );

		$this->fresh_site();
		$this->assertTrue( Setup::pending() );
		$this->assertSame( array( Setup::AREA, 'heute' ), array_keys( Setup::add_area( $areas ) ) );
		$this->assertStringContainsString( esc_url( Setup::url() ), self::notice() );
		$this->assertSame( '', self::notice( 'edit-post' ) );

		$this->assertSame( 200, $this->call( 'POST', '/einrichtung/ende' )->get_status() );
		$this->assertFalse( Setup::pending() );
		$this->assertSame( '', self::notice() );
		$this->assertStringContainsString( esc_url( Setup::url() ), Setup::add_link( array(), plugin_basename( ANH_FILE ) )[0], 'The way back stays.' );
		$this->assertSame( array(), Setup::add_link( array(), 'other/other.php' ) );
	}

	public function test_others_see_neither_notice_nor_link(): void {
		$this->fresh_site();
		self::login( 'anh_chief', $this->ids['home'] );
		$this->assertTrue( Setup::pending() );
		$this->assertSame( '', self::notice() );
		$this->assertSame( array(), Setup::add_link( array(), plugin_basename( ANH_FILE ) ) );
	}

	public function test_state_follows_the_data(): void {
		$this->admin();
		$state = $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data();
		$this->assertSame(
			array(
				'id'      => '',
				'ready'   => false,
				'problem' => '',
			),
			$state['connection']
		);
		$this->assertSame( 1, $state['sources'] );
		$this->assertTrue( $state['presenter'] );
		$this->assertSame( $this->ids['show'], $state['show']['id'] );
		$this->assertSame( $this->ids['episode'], $state['episode']['id'] );
		$this->assertNull( $state['progress'] );
		$this->assertNotContains( 'weekly', array_column( $state['choices']['formats'], 'id' ) );
		$this->assertNotContains( 'breaking', array_column( $state['choices']['formats'], 'id' ) );

		$empty = $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data();
		$this->assertSame( array( 0, false, null, null ), array( $empty['sources'], $empty['presenter'], $empty['show'], $empty['episode'] ) );
	}

	public function test_the_presenter_of_a_new_site_does_not_count(): void {
		$this->admin();
		$seeded = array(
			'newsroom_id' => $this->ids['empty'],
			'role'        => Roles::PRESENTER,
			'name'        => Seeder::definition()['staff'][ Roles::PRESENTER ]['name'],
		);
		$id     = Repository::save_staff( $seeded );
		$this->assertFalse( $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['presenter'] );
		Repository::save_staff( array( 'name' => 'Nora Beispiel' ) + $seeded, $id );
		$this->assertTrue( $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['presenter'] );
	}

	public function test_a_paid_connection_without_a_limit_is_not_ready(): void {
		$this->admin();
		$open = self::connect( 0 );
		$this->assertSame( $open, $this->call( 'POST', '/einrichtung/ki', array( 'id' => $open ) )->get_data()['id'] );
		$state = $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data()['connection'];
		$this->assertFalse( $state['ready'] );
		$this->assertNotSame( '', $state['problem'] );

		$limited = self::connect( 50 );
		$answer  = $this->call( 'POST', '/einrichtung/ki', array( 'id' => $limited ) );
		$this->assertSame(
			array(
				'id'      => $limited,
				'ready'   => true,
				'problem' => '',
			),
			$answer->get_data()
		);
		$this->assertStringNotContainsString( self::SECRET, (string) wp_json_encode( $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data() ) );
		$this->assertSame( 404, $this->call( 'POST', '/einrichtung/ki', array( 'id' => 'gibtsnicht' ) )->get_status() );
	}

	public function test_progress_belongs_to_a_show_of_the_newsroom(): void {
		$this->admin();
		$progress = $this->call( 'GET', '/einrichtung?newsroom={home}&show={show}' )->get_data()['progress'];
		$this->assertSame( 1, $progress['suitable'] );
		$this->assertSame( '', $progress['running'] );
		foreach ( array( '?newsroom={home}&show={other}', '?newsroom=999999', '' ) as $query ) {
			$this->assertSame( 404, $this->call( 'GET', '/einrichtung' . $query )->get_status(), $query );
		}
	}
}

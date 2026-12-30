<?php
/**
 * The setup: who may use it, when the site offers it and what it reports.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Redaktion\Setup;
use Autonewshost\Redaktion\SetupRest;
use Autonewshost\Redaktion\SetupSteps;
use Autonewshost\Webauftritt\Module as Webauftritt;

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
		Setup::way_back();
		unset( $GLOBALS['current_screen'] );
		return (string) ob_get_clean();
	}

	public function test_only_administrators_may_use_the_routes(): void {
		foreach ( array( 'anh_editor_in_chief', 'anh_editor', 'editor', 'subscriber', '' ) as $role ) {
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
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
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
				'url'     => Setup::connections_url(),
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
		$this->assertNotContains( 'theme', array_column( $state['choices']['formats'], 'id' ), 'Needs a focus topic.' );
		$this->assertContains( 'talk', array_column( $state['choices']['formats'], 'id' ) );
		$this->assertSame( array( 1, array() ), array_values( $state['choices']['cast'] ) );

		add_filter( 'gettext_autonewshost', static fn( string $now, string $text ): string => 'Main edition' === $text ? 'Hauptausgabe' : $now, 10, 2 );
		$formats = $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data()['choices']['formats'];
		$this->assertSame( 'Hauptausgabe', array_column( $formats, 'title', 'id' )['main'] );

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

	/**
	 * What each show type lacks in the newsroom "empty".
	 *
	 * @return array<string,string>
	 */
	private function lacks(): array {
		return array_column( $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['choices']['formats'], 'missing', 'id' );
	}

	public function test_a_show_type_says_beforehand_which_presenters_or_voices_it_lacks(): void {
		$this->admin();
		$add    = fn( string $name, string $voice ): int => Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['empty'],
				'role'        => Roles::PRESENTER,
				'name'        => $name,
				'voice'       => $voice,
			)
		);
		$this->assertSame( array( '', 'presenters', 'presenters' ), array( $this->lacks()['main'], $this->lacks()['talk'], $this->lacks()['discussion'] ) );
		$voices = array_values( Autonewshost\I18n\Voices::all()['de'] );
		Repository::save_newsroom( array( 'id' => $this->ids['empty'], 'language' => 'de' ) ); // phpcs:ignore WordPress.Arrays
		$add( 'Nora Beispiel', $voices[0] );
		$second = $add( 'Tom Beispiel', $voices[0] );
		$this->assertSame( array( '', 'presenters' ), array( $this->lacks()['talk'], $this->lacks()['discussion'] ), 'The second one gets another voice by itself.' );
		$this->assertGreaterThan( 0, $second );
	}

	public function test_the_presenter_of_a_new_site_steps_back_for_others(): void {
		$this->admin();
		$cast   = fn(): array => $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['choices']['cast'];
		$member = array(
			'newsroom_id' => $this->ids['empty'],
			'role'        => Roles::PRESENTER,
			'name'        => Seeder::definition()['staff'][ Roles::PRESENTER ]['name'],
		);
		Repository::save_staff( $member );
		$this->assertSame( array( 1, array() ), array_values( $cast() ) );
		$nora = Repository::save_staff( array( 'name' => 'Nora Beispiel' ) + $member );
		$this->assertSame( array( 1, array( $nora ) ), array_values( $cast() ) );
	}

	public function test_the_country_chooses_source_lists_beforehand(): void {
		$this->admin();
		update_option( 'timezone_string', 'Europe/Vienna' );
		$state = $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data();
		$this->assertSame( 'AT', $state['newsroom']['country'], 'Proposed by the time zone.' );
		$this->assertContains( 'DE', $state['newsroom']['countries'] );
		$this->assertNotContains( 'EU', $state['newsroom']['countries'] );

		$sources = function ( string $country ): array {
			$this->assertSame( 200, $this->call( 'POST', '/einrichtung/land', array( 'newsroom' => '{empty}', 'country' => $country ) )->get_status() ); // phpcs:ignore WordPress.Arrays
			return $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['choices']['sources'];
		};
		$this->assertSame( array( array( 'official-core', 'broadcasters' ), array( 'Österreich' ) ), array_values( $sources( 'AT' ) ) );
		$this->assertContains( 'official-more', $sources( 'CH' )['lists'], 'There is little else.' );
		$this->assertSame( array( array(), array() ), array_values( $sources( '' ) ) );
		$this->assertSame( '', $this->call( 'GET', '/einrichtung?newsroom={empty}' )->get_data()['newsroom']['country'], 'Another country stays chosen.' );

		Repository::save_newsroom( array( 'id' => $this->ids['empty'], 'style' => array( 'topics_first' => "Wirtschaft\nBörse" ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertContains( 'official-more', $sources( 'AT' )['lists'], 'The orientation counts.' );
		$this->assertSame( array(), Autonewshost\Newsdesk\Sources\Feeds::sources_of( $this->ids['empty'] ), 'Nothing is imported without a click.' );

		foreach ( array( 'EU', 'XX', "AT' OR 1", array( 'AT' ) ) as $wrong ) {
			$status = $this->call( 'POST', '/einrichtung/land', array( 'newsroom' => '{empty}', 'country' => $wrong ) )->get_status(); // phpcs:ignore WordPress.Arrays
			$this->assertSame( is_array( $wrong ) ? 200 : 400, $status );
		}
		$this->assertSame( 404, $this->call( 'POST', '/einrichtung/land', array( 'newsroom' => 999999 ) )->get_status() );
	}

	public function test_a_described_newsroom_is_done(): void {
		$this->admin();
		$id   = Repository::save_newsroom( array( 'name' => Seeder::definition()['name'] ) );
		$done = fn(): bool => $this->call( 'GET', '/einrichtung?newsroom=' . $id )->get_data()['newsroom']['done'];
		$this->assertFalse( $done() );
		Repository::save_newsroom( array( 'id' => $id, 'style' => array( 'tone' => 'Calm' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertTrue( $done() );
	}

	public function test_the_state_of_the_videos_needs_no_request_and_no_key(): void {
		$this->admin();
		add_filter( 'anh_openhands_request', static fn() => self::fail( 'No job is made.' ) );
		$video = $this->call( 'GET', '/einrichtung/video?newsroom={home}' )->get_data();
		$this->assertContains( $video['way'], array( '', 'local' ), 'There is no connection.' );
		$this->assertSame( array( false, false ), array( $video['figure'], $video['avatar'] ) );
		$this->assertStringContainsString( 'section=ai', $video['urls']['openhands'] );

		Connections::save( new Connection( '', 'openhands', settings: array( 'base_url' => 'https://openhands.example.org', 'api_key' => self::SECRET ), limit_calls: 5 ) ); // phpcs:ignore WordPress.Arrays
		update_post_meta( $this->ids['member'], Autonewshost\Render\Avatar\Looks::META, array( 'look' => 'kim' ) );
		$video = $this->call( 'GET', '/einrichtung/video?newsroom={home}' )->get_data();
		$this->assertSame( array( 'openhands', true ), array( $video['way'], $video['figure'] ) );
		$this->assertStringNotContainsString( self::SECRET, (string) wp_json_encode( $video ) );
		$this->assertSame( 404, $this->call( 'GET', '/einrichtung/video' )->get_status() );
	}

	public function test_the_website_is_offered_only_to_those_who_may_read_it(): void {
		$this->admin();
		$website = fn(): array => $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data()['website'];
		$last    = array(
			'time'     => time(),
			'url'      => 'https://alt.example.org/',
			'newsroom' => $this->ids['general'],
			'fields'   => array( 'name', 'tone' ),
		);
		$this->assertNull( $website()['last'] );
		update_option( Webauftritt::OPTION, $last );
		$this->assertNull( $website()['last'], 'It belongs to another newsroom.' );
		update_option( Webauftritt::OPTION, array( 'newsroom' => $this->ids['home'] ) + $last );
		$this->assertSame( array( 'https://alt.example.org/', array( 'Name of the newsroom', 'Tone' ) ), array( $website()['last']['url'], $website()['last']['fields'] ) );
		$this->assertStringContainsString( 'newsroom=' . $this->ids['home'], $website()['url'] );
		update_option( Webauftritt::OPTION, array( 'newsroom' => 0 ) + $last );
		$this->assertNotNull( $website()['last'], 'The whole station concerns every newsroom.' );

		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user->ID );
		$this->assertSame( array( '', null ), array_values( SetupSteps::website( $this->ids['home'] ) ) );
		$this->assertSame( array( '', '' ), array_values( SetupSteps::video( $this->ids['home'] )['urls'] ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- no form.
	public function test_the_takeover_from_a_website_leads_back_to_the_newsroom(): void {
		$this->admin();
		$_GET = array( 'page' => Backend::SLUG, 'tab' => Backend::WEBSITE, 'section' => Webauftritt::SECTION ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( '', self::notice() );
		wp_parse_str( (string) wp_parse_url( SetupSteps::website( $this->ids['home'] )['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( $_GET, array_slice( $query, 0, 3 ) );
		$plain = $_GET;
		$_GET  = $query;
		$this->assertStringContainsString( '#/einrichtung/redaktion', self::notice() );
		$_GET = $plain; // The forms of that page open it without the argument.
		$this->assertStringContainsString( '#/einrichtung/redaktion', self::notice() );
		$_GET = array( 'section' => 'style' ) + $plain;
		$this->assertSame( '', self::notice() );

		wp_parse_str( (string) wp_parse_url( Setup::connections_url( 'avatar-service', 'video' ), PHP_URL_QUERY ), $_GET );
		$this->assertStringContainsString( '#/einrichtung/video', self::notice() );
		$_GET[ array_key_last( $_GET ) ] = '"><script>';
		$this->assertStringNotContainsString( 'script', self::notice() );
		$_GET = array();
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	public function test_today_offers_to_go_on_until_there_is_an_episode_or_somebody_closes_it(): void {
		$setup = fn() => $this->call( 'GET', '/heute' )->get_data()['setup'];
		$this->admin();
		$this->assertNull( $setup(), 'There is an episode.' );
		$this->fresh_site();
		$this->assertSame( array( 'ki', 'sendung', 'folge' ), $setup() );
		self::connect( 50 );
		wp_delete_post( $this->ids['source'], true );
		$this->assertSame( array( 'quellen', 'sendung', 'folge' ), $setup() );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertNull( $setup() );
		$this->admin();
		$this->assertSame( 200, $this->call( 'POST', '/einrichtung/ende', array( 'later' => true ) )->get_status() );
		$this->assertFalse( Setup::pending(), 'It does not open by itself any more.' );
		$this->assertNotNull( $setup() );
		$this->call( 'POST', '/einrichtung/ende' );
		$this->assertNull( $setup() );
		$this->call( 'POST', '/einrichtung/ende', array( 'later' => true ) );
		$this->assertNull( $setup(), 'Closed stays closed.' );
	}

	public function test_a_paid_connection_without_a_limit_is_not_ready(): void {
		$this->admin();
		$id    = self::connect( 0 );
		$state = $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data()['connection'];
		$this->assertSame( array( $id, false ), array( $state['id'], $state['ready'] ) );
		$this->assertNotSame( '', $state['problem'] );

		Connections::delete( $id );
		self::connect( 50 );
		$data = $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data();
		$this->assertSame( array( true, '' ), array( $data['connection']['ready'], $data['connection']['problem'] ) );
		$this->assertStringNotContainsString( self::SECRET, (string) wp_json_encode( $data ) );
	}

	public function test_the_page_of_the_connections_leads_back_to_the_setup(): void {
		$_GET = array( 'page' => Backend::SLUG, 'tab' => Backend::CONNECTIONS ); // phpcs:ignore WordPress.Arrays
		$this->admin();
		$this->assertSame( '', self::notice(), 'Not for those who came another way.' );

		wp_parse_str( (string) wp_parse_url( Setup::connections_url(), PHP_URL_QUERY ), $query );
		$this->assertSame( array( Backend::SLUG, Backend::CONNECTIONS ), array( $query['page'], $query['tab'] ) );
		$_GET = $query;
		$this->assertStringContainsString( 'Back to the setup', self::notice() );
		unset( $_GET[ array_key_last( $query ) ] ); // Saving a connection opens the page without the argument.
		self::connect( 50 );
		$notice = self::notice();
		$this->assertStringContainsString( 'Continue the setup', $notice );
		$this->assertStringContainsString( esc_url( Setup::url() ), $notice );

		$_GET = array();
		$this->assertStringNotContainsString( 'the setup', self::notice( 'edit-post' ) );
		$_GET = $query;
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( '', self::notice() );
		$_GET = array();
	}

	public function test_no_script_of_the_workspace_touches_connections(): void {
		$scripts = glob( ANH_DIR . 'assets/redaktion/*.js' );
		$this->assertNotEmpty( $scripts );
		foreach ( $scripts as $script ) {
			$this->assertStringNotContainsString( 'newsdesk/connections', (string) file_get_contents( $script ), basename( $script ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		}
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

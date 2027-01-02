<?php
/**
 * The newsroom workspace inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Redaktion\Address;
use Autonewshost\Redaktion\Areas;
use Autonewshost\Redaktion\Module;
use Autonewshost\Redaktion\Page;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Installer;
use Autonewshost\Style\Store;

/**
 * Address, login, the way out of wp-admin and what each role gets to see.
 */
class RedaktionTest extends WP_UnitTestCase {

	/**
	 * Request address before the test.
	 *
	 * @var string
	 */
	private string $uri = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri = $_SERVER['REQUEST_URI'] ?? ''; // phpcs:ignore WordPress.Security -- restored below.
		$this->set_permalink_structure( '/%postname%/' );
		Autonewshost\Newsroom\PostTypes::register();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		Module::register();
		// wp_redirect() cannot send headers here; the target becomes the message.
		add_filter(
			'wp_redirect',
			static function ( $target ) {
				throw new RuntimeException( esc_url_raw( $target ) );
			}
		);
	}

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri;
		$_GET                   = array();
		unset( $GLOBALS['current_screen'] );
		delete_option( Store::OPTION );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		parent::tear_down();
	}

	private function user( string $role ): WP_User {
		return self::factory()->user->create_and_get( array( 'role' => $role ) );
	}

	private function html( ?WP_User $user = null ): string {
		wp_set_current_user( $user ? $user->ID : 0 );
		ob_start();
		Page::render( wp_get_current_user() );
		return (string) ob_get_clean();
	}

	/**
	 * Where wp-admin sends the current user, '' if they may stay.
	 *
	 * @param string $file File of wp-admin.
	 */
	private function leaves_to( string $file ): string {
		set_current_screen( 'dashboard' );
		$before             = $GLOBALS['pagenow'] ?? '';
		$GLOBALS['pagenow'] = $file; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		try {
			Module::leave_admin();
			return '';
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			$GLOBALS['pagenow'] = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	public function test_address(): void {
		$this->assertSame( home_url( '/redaktion/' ), Address::url() );
		foreach ( array( '/redaktion/', '/redaktion', '/redaktion/?x=1' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$this->assertTrue( Address::requested(), $uri );
		}
		foreach ( array( '/', '/redaktion-intern/', '/en/redaktion/', '/redaktion/team/' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$this->assertFalse( Address::requested(), $uri );
			$this->assertTrue( Module::serve( true ), $uri );
		}
	}

	public function test_a_page_of_the_site_keeps_its_address(): void {
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_name'  => 'redaktion',
				'post_title' => 'Impressum',
			)
		);
		$_SERVER['REQUEST_URI'] = '/redaktion/';
		$this->assertFalse( Address::requested() );
		$this->assertSame( home_url( '/?anh_redaktion=1' ), Address::url() );
		$_GET['anh_redaktion'] = '1';
		$this->assertTrue( Address::requested() );
	}

	public function test_address_without_pretty_permalinks(): void {
		$this->set_permalink_structure( '' );
		$this->assertSame( home_url( '/?anh_redaktion=1' ), Address::url() );
	}

	public function test_newsroom_roles_land_in_the_workspace(): void {
		$url = Address::url();
		foreach ( array( 'editor_in_chief', 'editor', 'script_editor', 'producer', 'approver', 'observer' ) as $role ) {
			$user = $this->user( 'anh_' . $role );
			$this->assertSame( $url, apply_filters( 'login_redirect', admin_url(), '', $user ), $role );
			$this->assertSame( $url, apply_filters( 'login_redirect', admin_url( 'users.php' ), admin_url( 'users.php' ), $user ), $role );
			$this->assertSame( home_url( '/post/' ), apply_filters( 'login_redirect', home_url( '/post/' ), home_url( '/post/' ), $user ), $role );
			wp_set_current_user( $user->ID );
			$this->assertSame( $url, $this->leaves_to( 'index.php' ), $role );
			$this->assertSame( $url, $this->leaves_to( 'profile.php' ), $role );
			$this->assertFalse( apply_filters( 'show_admin_bar', true ), $role );
		}
	}

	public function test_requests_of_other_pages_still_reach_wp_admin(): void {
		wp_set_current_user( $this->user( 'anh_editor' )->ID );
		foreach ( array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php' ) as $file ) {
			$this->assertSame( '', $this->leaves_to( $file ), $file );
		}
	}

	public function test_others_keep_wp_admin(): void {
		$both = $this->user( 'author' );
		$both->add_role( 'anh_editor' );
		foreach ( array( $this->user( 'administrator' ), $this->user( 'anh_operator' ), $this->user( 'subscriber' ), $both ) as $user ) {
			$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', $user ) );
			wp_set_current_user( $user->ID );
			$this->assertSame( '', $this->leaves_to( 'index.php' ) );
			$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
		}
		$error = new WP_Error( 'x' );
		$this->assertSame( admin_url(), apply_filters( 'login_redirect', admin_url(), '', $error ) );
	}

	public function test_visitors_see_only_the_login_form(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'id="loginform"', $html );
		$this->assertStringContainsString( 'value="' . Address::url() . '"', $html );
		$this->assertStringNotContainsString( 'anhRedaktionSettings', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_accounts_without_a_newsroom_role_are_refused(): void {
		$html = $this->html( $this->user( 'subscriber' ) );
		$this->assertStringContainsString( 'has no access', $html );
		$this->assertStringNotContainsString( 'anhRedaktionSettings', $html );
	}

	public function test_the_application_stands_alone(): void {
		add_action( 'wp_head', static fn() => print 'FROM-THE-THEME' );
		add_action( 'wp_footer', static fn() => print 'FROM-THE-THEME' );
		$html = $this->html( $this->user( 'anh_editor_in_chief' ) );
		$this->assertStringNotContainsString( 'FROM-THE-THEME', $html );
		$this->assertStringNotContainsString( 'wpadminbar', $html );
		$last = 0;
		foreach ( array( 'api-fetch', 'bausteine', 'stile', 'einladungen', 'stimme', 'heute', 'meldungen', 'sendungen', 'redaktion', 'auswertung', 'app' ) as $file ) {
			$found = preg_match( '~src=[\'"][^\'"]*/' . $file . '(\.min)?\.js~', $html, $match, PREG_OFFSET_CAPTURE );
			$this->assertSame( 1, $found, $file );
			$this->assertGreaterThan( $last, $match[0][1], $file );
			$last = $match[0][1];
		}
		preg_match_all( '~(?:src|href)=[\'"](https?:)?//([^/\'"]+)~', $html, $hosts );
		$this->assertSame( array( WP_TESTS_DOMAIN ), array_values( array_unique( $hosts[2] ) ), 'No other servers.' );
	}

	public function test_ai_notice_is_always_there(): void {
		add_filter( 'gettext', '__return_empty_string' );
		$html = $this->html( $this->user( 'anh_observer' ) );
		remove_filter( 'gettext', '__return_empty_string' );
		$this->assertStringContainsString( 'Created automatically with AI assistance.', $html );
	}

	public function test_areas_without_the_right_are_hidden(): void {
		$chief    = $this->user( 'anh_editor_in_chief' );
		$observer = $this->user( 'anh_observer' );
		$this->assertSame( array( 'heute', 'meldungen', 'sendungen', 'redaktion', 'auswertung', 'schreibhilfe', 'anchor', 'szenen', 'clips', 'startbilder', 'videos', 'spruch', 'wetter', 'heute-vor', 'spezial', 'partner' ), array_keys( Areas::of_user( $chief->ID ) ) );
		$this->assertSame( array( 'heute', 'meldungen', 'sendungen', 'redaktion', 'clips', 'videos', 'spruch', 'wetter', 'heute-vor', 'spezial', 'partner' ), array_keys( Areas::of_user( $observer->ID ) ) );
		$this->assertStringNotContainsString( 'auswertung.js', $this->html( $observer ) );
		$this->assertSame( array( Capabilities::VIEW, Capabilities::VIEW_LOG ), Page::settings( $observer )['can'] );
	}

	public function test_only_the_own_newsrooms_are_offered(): void {
		$one  = Repository::save_newsroom( array( 'name' => 'Sport </script>' ) );
		$two  = Repository::save_newsroom( array( 'name' => 'Kultur' ) );
		$user = $this->user( 'anh_editor' );
		$this->assertSame( array(), Page::settings( $user )['newsrooms'] );
		Membership::set( $user->ID, array( $one ) );
		$this->assertSame( array( $one ), array_column( Page::settings( $user )['newsrooms'], 'id' ) );
		$this->assertStringNotContainsString( 'Sport </script>', $this->html( $user ) );
		$admin = Page::settings( $this->user( 'administrator' ) );
		$this->assertContains( $two, array_column( $admin['newsrooms'], 'id' ) );
		$this->assertSame( admin_url(), $admin['links']['admin'] );
		$this->assertSame( '', Page::settings( $user )['links']['admin'] );
	}

	/**
	 * Name of the station as the script gets it, the browser title and the login page.
	 *
	 * @param string $name Expected name.
	 */
	private function assert_station( string $name ): void {
		$user = $this->user( 'anh_observer' );
		$this->assertSame( $name, Page::settings( $user )['station'] );
		$this->assertSame( 'Newsroom of ' . $name, Page::settings( $user )['title'] );
		$title = '<title>' . esc_html( 'Newsroom of ' . $name ) . '</title>';
		$this->assertStringContainsString( $title, $this->html( $user ) );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$login                 = $this->html();
		$this->assertStringContainsString( $title, $login );
		$this->assertStringContainsString( '<h1>' . esc_html( 'Newsroom of ' . $name ) . '</h1>', $login );
	}

	public function test_name_of_the_station_style_is_shown(): void {
		update_option( 'blogname', 'Website' );
		Store::publish( array( 'name' => 'Radio Kostbar' ) );
		$this->assert_station( 'Radio Kostbar' );
	}

	public function test_without_a_name_the_title_of_the_website_is_shown(): void {
		update_option( 'blogname', 'Tom & Jerry' );
		$this->assert_station( 'Tom & Jerry' );
		update_option( 'blogname', '' );
		$this->assert_station( 'autonewshost' );
	}

	public function test_a_draft_of_the_style_changes_nothing(): void {
		update_option( 'blogname', 'Website' );
		Store::save_draft( array( 'name' => 'Entwurf' ) );
		$this->assert_station( 'Website' );
		Store::publish( (array) Store::draft() );
		$this->assert_station( 'Entwurf' );
	}

	public function test_special_characters_stay_text(): void {
		$name = 'A & B "C" \'D\' </script><b>fett</b>';
		Store::publish( array( 'name' => $name ) );
		$user = $this->user( 'anh_observer' );
		$this->assertSame( 'A & B "C" \'D\' fett', Page::settings( $user )['station'] );
		$html = $this->html( $user );
		$this->assertStringNotContainsString( '<b>fett', $html );
		$this->assertStringContainsString( 'A &amp; B &quot;C&quot; &#039;D&#039; fett</title>', $html );
	}
}

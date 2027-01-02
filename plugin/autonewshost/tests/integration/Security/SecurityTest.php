<?php
/**
 * Security checks across all components (W7-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Admin;
use Autonewshost\Design;
use Autonewshost\Maintenance\Withdrawal;
use Autonewshost\Newsdesk;
use Autonewshost\Redaktion;
use Autonewshost\Render;
use Autonewshost\Rest;
use Autonewshost\Publish;
use Autonewshost\Schedule;
use Autonewshost\Social;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Drivers\Mastodon;
use Autonewshost\Newsroom\Actor;

/**
 * Every form and route asks for a proof, stored secrets stay with their server and the
 * files of unapproved episodes leave the web.
 */
class SecurityTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Autonewshost\Data\Installer::maybe_upgrade();
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	private function register_all(): void {
		foreach ( array(
			Autonewshost\Studio\Module::class,
			Render\Avatar\Module::class,
			Publish\Feed\Module::class,
			Publish\Telegram\Module::class,
			Autonewshost\Maintenance\Module::class,
			Autonewshost\Reel\Module::class,
			Social\Core\Module::class,
		) as $module ) {
			$module::register();
		}
		Schedule\Health::register();
		foreach ( array(
			Newsdesk\Run\Triggers::class,
			Newsdesk\Admin\ConnectionsPage::class,
			Newsdesk\Admin\ResetPage::class,
			Newsdesk\Admin\HelpPage::class,
			Newsdesk\Connectors\Admin::class,
			Newsdesk\OAuth\Admin::class,
			Newsdesk\Publish\ImageButton::class,
			Newsdesk\Publish\Rights::class,
			Newsdesk\Publish\Repair::class,
			Autonewshost\Migration\Module::class,
			Autonewshost\Migration\TakeoverPage::class,
		) as $page ) {
			$page::register();
		}
	}

	public function test_every_form_handler_stops_without_a_nonce(): void {
		global $wp_filter;
		$this->register_all();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST    = array();
		$_REQUEST = array();
		$hooks    = preg_grep( '/^admin_post_anh_/', array_keys( $wp_filter ) );
		$this->assertGreaterThan( 30, count( $hooks ) );
		// The provider sends the browser back; its proof is the stored state of the sign-in, see OAuthLinkTest and OpenRouterSignInTest.
		$hooks = array_diff( $hooks, array( 'admin_post_anh_nd_oauth_return', 'admin_post_anh_nd_openrouter_return' ) );
		foreach ( $hooks as $hook ) {
			$stopped = false;
			try {
				do_action( $hook );
			} catch ( WPDieException $die ) {
				$stopped = true;
			}
			$this->assertTrue( $stopped, $hook );
		}
		$this->assertEmpty( preg_grep( '/^admin_post_nopriv_anh_/', array_keys( $wp_filter ) ) );
		$this->assertEmpty( preg_grep( '/^wp_ajax_nopriv_anh_/', array_keys( $wp_filter ) ) );
	}

	/**
	 * The background requests of the backend, the only ones of the plugin.
	 */
	public function test_every_ajax_handler_stops_without_a_nonce(): void {
		global $wp_filter;
		Newsdesk\Admin\ConnectionsPage::register();
		Newsdesk\Admin\ResetPage::register();
		Newsdesk\Publish\Repair::register();
		Design\Customizer::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$source   = self::factory()->post->create( array( 'post_type' => 'anh_source' ) );
		$request  = array( 'id' => (string) $source );
		$_POST    = $request;
		$_GET     = array();
		$_REQUEST = $request;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', fn(): array => array( $this, 'wp_die_handler' ) );
		$hooks = preg_grep( '/^wp_ajax_anh_/', array_keys( $wp_filter ) );
		$this->assertCount( 6, $hooks );
		foreach ( $hooks as $hook ) {
			$stopped = false;
			ob_start();
			try {
				do_action( $hook );
			} catch ( WPDieException $die ) {
				$stopped = true;
			}
			$answer = json_decode( (string) ob_get_clean(), true );
			$this->assertTrue( $stopped, $hook );
			$this->assertFalse( $answer['success'] ?? false, $hook );
		}
	}

	public function test_no_route_is_open(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		add_action( 'rest_api_init', array( Schedule\Triggers::class, 'register_route' ) );
		add_action( 'rest_api_init', array( Render\Core\Upload::class, 'register_route' ) );
		$found = 0;
		$open  = 0;
		// What the public page "Shows" displays anyway, read-only; see BroadcastsTest for what stays hidden.
		$public = array( '/autonewshost/v1/public/sendungen', '/autonewshost/v1/public/sendungen/(?P<key>[er][0-9-]+)' );
		// The files of a released clip in a published post, see tests/integration/Clip/ReleaseTest.
		$clips = array( '/autonewshost/v1/meldungsclip/(?P<newsroom>\d+)/(?P<id>\d+)/video', '/autonewshost/v1/meldungsclip/(?P<newsroom>\d+)/(?P<id>\d+)/untertitel' );
		// The sign-in file that a provider reads without an account: public addresses only, see Newsdesk\OAuth\ClientFile.
		$public = array_merge( $public, $clips, array( '/autonewshost/v1/oauth/client' ) );
		// For an invited person without an account: the secret of the link is the proof, see tests/integration/Einladung.
		$invited = array( '/autonewshost/v1/einladung/ansehen', '/autonewshost/v1/einladung/code', '/autonewshost/v1/einladung/annehmen' );
		$links   = 0;
		foreach ( rest_get_server()->get_routes( 'autonewshost/v1' ) as $route => $handlers ) {
			// The index of the namespace is WordPress' own.
			if ( '/autonewshost/v1' === $route ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				++$found;
				$this->assertNotEmpty( $handler['permission_callback'], $route );
				if ( in_array( $route, $public, true ) ) {
					$this->assertSame( '__return_true', $handler['permission_callback'], $route );
					$this->assertSame( array( 'GET' => true ), $handler['methods'], $route );
					++$open;
					continue;
				}
				if ( in_array( $route, $invited, true ) ) {
					$this->assertSame( '__return_true', $handler['permission_callback'], $route );
					$this->assertSame( array( 'POST' => true ), $handler['methods'], $route );
					++$links;
					continue;
				}
				$this->assertNotSame( '__return_true', $handler['permission_callback'], $route );
			}
		}
		$this->assertSame( count( $public ), $open );
		$this->assertSame( count( $invited ), $links );
		$this->assertSame( 2 + $open + $links + count( Rest\Module::routes() ) + count( Redaktion\SetupRest::ROUTES ) + count( Autonewshost\Import\Api::routes() ) + count( Autonewshost\Saying\Api::routes() ) + count( Autonewshost\OnThisDay\Api::routes() ) + count( Autonewshost\Weather\Api::routes() ), $found );
	}

	/**
	 * The result of a job comes from the worker, with the one-time token of the job.
	 */
	public function test_only_the_upload_of_a_job_has_its_own_proof(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		$open  = array();
		$found = 0;
		foreach ( rest_get_server()->get_routes( 'autonewshost/v1/newsdesk' ) as $route => $handlers ) {
			if ( '/autonewshost/v1/newsdesk' === $route ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				++$found;
				$this->assertNotEmpty( $handler['permission_callback'], $route );
				if ( '__return_true' === $handler['permission_callback'] ) {
					$open[] = $route;
					continue;
				}
				$request = new WP_REST_Request( (string) array_key_first( $handler['methods'] ), $route );
				$this->assertNotTrue( call_user_func( $handler['permission_callback'], $request ), $route );
			}
		}
		$this->assertGreaterThan( 10, $found );
		$this->assertSame( array( '/autonewshost/v1/newsdesk/jobs/(?P<id>[a-z0-9]+)/result' ), $open );
		$this->assertWPError( Newsdesk\Api\Jobs::receive( 'unknown', '', array() ) );
	}

	public function test_a_headline_never_starts_a_shortcode(): void {
		$ran = 0;
		add_shortcode(
			'anh_probe',
			static function () use ( &$ran ): string {
				++$ran;
				return 'RAN';
			}
		);
		register_block_type( 'autonewshost/probe', array( 'render_callback' => static fn(): string => '<a title="[anh_probe]">[anh_probe]</a>' ) );
		Newsdesk\Publish\Brackets::register();
		$evil = 'Storm [anh_probe] [anh_probe]x[/anh_probe] [Q1]';
		$html = Newsdesk\Publish\Renderer::render(
			array(
				'headline_long' => $evil,
				'body'          => "## $evil\n\n$evil",
			)
		);
		$show = static function ( string $content, array $meta = array() ): string {
			$id = self::factory()->post->create( array( 'post_content' => $content ) );
			foreach ( $meta as $key => $value ) {
				update_post_meta( $id, $key, $value );
			}
			$GLOBALS['post'] = get_post( $id );
			setup_postdata( $GLOBALS['post'] );
			return (string) apply_filters( 'the_content', $GLOBALS['post']->post_content );
		};

		$this->assertStringContainsString( 'Storm [anh_probe]', html_entity_decode( $show( $html ) ) );
		$show( '<!-- wp:autonewshost/probe /-->' );
		// A post from before this version, as the plugin saved it.
		$old = '<p>Storm [anh_probe]</p>';
		$show(
			$old,
			array(
				'_anh_nd_content_hash' => 'x',
				'_anh_nd_saved_hash'   => md5( $old ),
			)
		);
		$this->assertSame( 0, $ran );

		// What an editor writes still works.
		$show( $old );
		$show(
			$old,
			array(
				'_anh_nd_content_hash' => 'x',
				'_anh_nd_saved_hash'   => 'before the edit',
			)
		);
		$this->assertSame( 2, $ran );

		unregister_block_type( 'autonewshost/probe' );
		remove_shortcode( 'anh_probe' );
		wp_reset_postdata();
	}

	public function test_rest_tick_is_rate_limited(): void {
		delete_transient( Schedule\Triggers::REST_LOCK );
		$this->assertIsArray( Schedule\Triggers::rest() );
		$again = Schedule\Triggers::rest();
		$this->assertWPError( $again );
		$this->assertSame( 429, $again->get_error_data()['status'] );
	}

	public function test_a_stored_token_does_not_follow_a_new_server(): void {
		$driver = new Mastodon( 0 );
		add_filter( 'anh_social_channels', static fn(): array => array( $driver ) );
		delete_option( Autonewshost\Roles\Installer::OPTION ); // Other tests change the roles in memory.
		Autonewshost\Roles\Installer::maybe_sync();
		$admin = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$save  = static fn( array $input ) => Social\Core\Actions::save( $admin, Mastodon::ID, $input + array( 'level' => Config::MANUAL ) );
		$token = static fn(): string => Config::credentials( $driver )->get( 'token' );

		$this->assertTrue(
			$save(
				array(
					'fields' => array(
						'server' => 'https://one.example',
						'token'  => 'first-token',
					),
				)
			)
		);
		// Same server, empty secret: kept.
		$same = array(
			'fields' => array(
				'server' => 'https://one.example',
				'token'  => '',
			),
		);
		$this->assertTrue( $save( $same ) );
		$this->assertSame( 'first-token', $token() );

		$moved = $same;

		$moved['fields']['server'] = 'https://two.example';
		$this->assertWPError( $save( $moved ) );
		$this->assertSame( '', $token() );

		$moved['fields']['server'] = 'https://three.example';
		$moved['fields']['token']  = 'second-token';
		$this->assertTrue( $save( $moved ) );
		$this->assertSame( 'second-token', $token() );
	}

	public function test_files_of_an_unapproved_episode_leave_the_web(): void {
		add_action( 'anh_episode_unapproved', array( Withdrawal::class, 'hide_episode' ) );
		$upload = wp_upload_bits( 'anh-episode-7-abc.mp3', null, 'ID3 test' );
		$file   = self::factory()->attachment->create_object(
			array(
				'file'           => $upload['file'],
				'post_mime_type' => 'audio/mpeg',
				'post_status'    => 'inherit',
			)
		);
		update_post_meta( $file, '_anh_episode_id', 7 );

		do_action( 'anh_episode_unapproved', 7 );

		$this->assertSame( 'private', get_post_status( $file ) );
		$this->assertFileDoesNotExist( $upload['file'] );
		$this->assertStringStartsWith( 'anh-withdrawn-', basename( get_attached_file( $file ) ) );
		wp_delete_attachment( $file, true );
	}
}

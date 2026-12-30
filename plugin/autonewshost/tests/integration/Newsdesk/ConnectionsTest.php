<?php
/**
 * One place for all credentials: storage, takeover from 1.0.0, pages and REST.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Publish\Telegram;
use Autonewshost\Render\Avatar;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;
use Autonewshost\Social\Core as Social;
use Autonewshost\Social\Drivers\Mastodon;
use Autonewshost\Social\Drivers\YouTube;

require_once dirname( __DIR__ ) . '/LegacyCredentials.php';
require_once dirname( __DIR__ ) . '/Render/MockAvatarDriver.php';

/**
 * Secrets are encrypted at rest and never leave through HTML or REST.
 */
class ConnectionsTest extends WP_UnitTestCase {

	private const SECRET = 'sk-klartext-0123456789';

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		add_filter( 'anh_avatar_drivers', static fn(): array => array( new MockAvatarDriver() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		Actor::reset();
		$GLOBALS['wp_rest_server'] = null; // Later tests register routes of their own.
		parent::tear_down();
	}

	/**
	 * Sends a REST request.
	 *
	 * @param string              $method Method.
	 * @param string              $path   Path behind the namespace.
	 * @param array<string,mixed> $body   JSON body.
	 */
	private function rest( string $method, string $path, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/autonewshost/v1/newsdesk' . $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $body ) );
		return rest_do_request( $request );
	}

	/**
	 * Prints the page "Connections".
	 *
	 * @param string $query Section or tab.
	 * @param string $value Its value.
	 */
	private function page( string $query = 'section', string $value = 'overview' ): string {
		$_GET = array( $query => $value );
		ob_start();
		ConnectionsPage::render();
		$_GET = array();
		return (string) ob_get_clean();
	}

	private function assert_no_secret( string $text, array $secrets = LegacyCredentials::SECRETS ): void {
		foreach ( $secrets as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
			$this->assertStringNotContainsString( base64_encode( $secret ), $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
	}

	public function test_credentials_of_1_0_work_after_the_update_without_new_input(): void {
		LegacyCredentials::store();
		$this->assertSame( LegacyCredentials::TELEGRAM, Telegram\Config::token() );
		$this->assertSame( '@standard', Telegram\Config::chat( 0 ) );
		$this->assertSame( '@sendung', Telegram\Config::chat( 7 ) );
		$this->assertSame( 5, Telegram\Config::hours() );

		$mastodon = Social\Config::credentials( new Mastodon() );
		$this->assertSame( LegacyCredentials::MASTODON, $mastodon->get( 'token' ) );
		$this->assertSame( 'https://social.example', $mastodon->get( 'server' ) );
		$this->assertTrue( Social\Config::complete( new Mastodon() ) );
		$this->assertSame(
			array(
				'enabled' => true,
				'level'   => 'auto',
			),
			Social\Config::of( 'mastodon' )
		);
		$this->assertSame( LegacyCredentials::YOUTUBE, Social\Config::credentials( new YouTube() )->get( 'refresh_token' ) );

		$this->assertSame( LegacyCredentials::AVATAR, Avatar\Config::key() );
		$this->assertSame( '', Avatar\Config::missing() );
		$this->assertSame( 4.0, Avatar\Config::all()['max_day_usd'] );
	}

	public function test_the_takeover_runs_once_and_leaves_no_copy_behind(): void {
		LegacyCredentials::store();
		Services::adopt();
		$connections = get_option( Repository::OPTION );
		$this->assertCount( 5, $connections );
		foreach ( array( 'anh_telegram', 'anh_social', 'anh_avatar' ) as $option ) {
			$this->assertStringNotContainsString( 'v1:', (string) wp_json_encode( get_option( $option ) ), $option );
		}
		$this->assert_no_secret( LegacyCredentials::database() );
		Services::adopt();
		$this->assertSame( $connections, get_option( Repository::OPTION ) );
		$this->assertSame( LegacyCredentials::EXTRA, Services::settings( Services::channel( 'extra' ) )['pin'], 'Channel of an extension' );
	}

	public function test_an_unreadable_credential_stays_where_it_is(): void {
		update_option( 'anh_telegram', array( 'token' => 'v1:' . str_repeat( 'QUJD', 20 ) ) );
		$this->assertSame( '', Telegram\Config::token() );
		Telegram\Config::set_chat( '@neuerkanal' );
		$this->assertStringStartsWith( 'v1:', get_option( 'anh_telegram' )['token'] );
		$this->assertNull( Services::find( Services::TELEGRAM ) );
		Telegram\Config::set_token( LegacyCredentials::TELEGRAM );
		$this->assertArrayNotHasKey( 'token', get_option( 'anh_telegram' ) );
		$this->assertSame( '@neuerkanal', Telegram\Config::chat( 0 ) );
	}

	public function test_connections_and_connectors_in_clear_text_are_encrypted_once(): void {
		$plain = new Connection(
			'anthropic-1',
			'anthropic',
			'KI',
			true,
			array( 'check' ),
			array(
				'api_key' => self::SECRET,
				'model'   => 'modell-x',
			)
		);
		update_option( Repository::OPTION, array( $plain->to_array() ) );
		update_option( Connectors::OPTION, array( ( new Connector( 'apify-1', 'apify', token: self::SECRET ) )->to_array() ) );
		delete_option( Repository::MIGRATED_OPTION );
		delete_option( Connectors::MIGRATED_OPTION );
		Repository::seal_stored();
		Connectors::seal_stored();

		$database = LegacyCredentials::database();
		$this->assert_no_secret( $database, array( self::SECRET ) );
		$this->assertStringContainsString( 'modell-x', $database, 'Other settings stay readable' );
		$this->assertSame( self::SECRET, Repository::get( 'anthropic-1' )->get( 'api_key' ) );
		$this->assertSame( self::SECRET, Connectors::get( 'apify-1' )->token );
	}

	public function test_a_key_that_cannot_be_read_survives_changes_to_other_connections(): void {
		$broken = 'fcv1:' . str_repeat( 'QUJD', 20 );
		$row    = ( new Connection( 'anthropic-1', 'anthropic', 'KI', true, array( 'check' ), array( 'api_key' => $broken ) ) )->to_array();
		update_option( Repository::OPTION, array( $row ) );
		$this->assertSame( '', Repository::get( 'anthropic-1' )->get( 'api_key' ) );
		Services::store( Services::TELEGRAM, array( 'token' => LegacyCredentials::TELEGRAM ) );
		$this->assertSame( $broken, get_option( Repository::OPTION )[0]['settings']['api_key'] );
	}

	public function test_a_connection_that_is_switched_off_is_not_used(): void {
		LegacyCredentials::store();
		Services::adopt();
		Repository::save( Services::find( Services::TELEGRAM )->with_enabled( false ) );
		$this->assertSame( '', Telegram\Config::token() );
	}

	public function test_no_page_prints_a_secret(): void {
		LegacyCredentials::store();
		Services::adopt();
		$this->assertStringNotContainsString( 'Limit missing', $this->page(), 'Also for the channel of an extension' );
		$html = $this->page() . $this->page( 'section', 'channel' ) . $this->page( 'section', 'avatar' );
		foreach ( array( Telegram\Page::class, Social\Page::class, Avatar\Page::class ) as $page ) {
			ob_start();
			$page::render();
			$html .= ob_get_clean();
		}
		$this->assert_no_secret( $html );
		$this->assertStringNotContainsString( 'fcv1:', $html );
		$this->assertStringContainsString( 'https://social.example', $html );
		$this->assertStringContainsString( 'Enter the credentials under Connections', $html );
		$this->assertStringNotContainsString( 'anh-av-key', $html );
	}

	public function test_a_service_has_one_connection_and_no_limit_fields(): void {
		$this->assertStringContainsString( 'value="telegram"', $this->page( 'section', 'channel' ) );
		LegacyCredentials::store();
		Services::adopt();
		$html = $this->page( 'section', 'channel' );
		$this->assertStringContainsString( 'value="social-mastodon"', $html, 'Another newsroom can have an account of its own' );
		$this->assertStringNotContainsString( 'value="avatar"', $this->page( 'section', 'avatar' ) );
		$this->assertStringNotContainsString( 'name="limit_calls"', $html );
		$this->assertStringContainsString( 'name="f[token]"', $html );
	}

	public function test_a_secret_never_moves_to_another_server(): void {
		LegacyCredentials::store();
		Services::adopt();
		$c     = Services::find( Services::channel( 'mastodon' ) );
		$post  = array(
			'enabled' => 1,
			'f'       => array( 'server' => 'https://fremd.example' ),
		);
		$moved = Editor::apply( $c, $post );
		$this->assertSame( '', $moved->get( 'token' ) );
		$this->assertCount( 1, Editor::problems( $c, $moved, $post ) );
		$post['f']['token'] = 'neu-fuer-fremd';
		$moved              = Editor::apply( $c, $post );
		$this->assertSame( 'neu-fuer-fremd', $moved->get( 'token' ) );
		$this->assertSame( array(), Editor::problems( $c, $moved, $post ) );
		$post['f'] = array( 'server' => 'https://social.example' );
		$this->assertSame( LegacyCredentials::MASTODON, Editor::apply( $c, $post )->get( 'token' ), 'Same server' );
	}

	public function test_another_avatar_provider_needs_a_new_key_and_confirmation(): void {
		LegacyCredentials::store();
		Services::adopt();
		$c = Services::find( Services::AVATAR );
		Repository::save(
			$c->with_settings(
				array(
					'provider' => 'anderer',
					'key'      => 'key-des-anderen',
				)
			)
		);
		$this->assertSame( '', Avatar\Config::key(), 'The confirmed provider does not get the other key' );
		$this->assertStringContainsString( 'provider of the avatar service has changed', Avatar\Config::missing() );
	}

	public function test_avatar_settings_without_provider_leave_the_connection_alone(): void {
		LegacyCredentials::store();
		$input = array(
			'enabled'        => 1,
			'privacy'        => 1,
			'max_day_usd'    => '9',
			'usd_per_minute' => '2',
		);
		$this->assertTrue( Avatar\Page::save_service( Actor::current(), $input ) );
		$this->assertSame( LegacyCredentials::AVATAR, Avatar\Config::key() );
		$this->assertSame( 9.0, Avatar\Config::all()['max_day_usd'] );
		$this->assertTrue( Avatar\Page::save_service( Actor::current(), array() ) );
		$this->assertSame( LegacyCredentials::AVATAR, Services::settings( Services::AVATAR )['key'] );
		$this->assertStringContainsString( 'switched off', Avatar\Config::missing() );
	}

	public function test_the_telegram_check_reports_the_bot_and_hides_the_token(): void {
		LegacyCredentials::store();
		Services::adopt();
		$c  = Services::find( Services::TELEGRAM );
		$ok = true;
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$ok ) {
				return array(
					'response' => array( 'code' => $ok ? 200 : 401 ),
					'body'     => wp_json_encode(
						$ok ? array(
							'ok'     => true,
							'result' => array( 'username' => 'testbot' ),
						) : array(
							'ok'          => false,
							'description' => 'bad ' . $url,
						)
					),
				);
			},
			10,
			3
		);
		$this->assertSame( '@testbot', Editor::check( $c )->account );
		$ok     = false;
		$status = Editor::check( $c, true );
		$this->assertSame( Status::ERROR, $status->state );
		$this->assert_no_secret( $status->error . LegacyCredentials::database() );
	}

	public function test_rest_is_for_administrators_only(): void {
		$c = Repository::save( new Connection( '', 'anthropic' ) );
		$k = Connectors::save( new Connector( '', 'apify' ) );
		add_filter( 'anh_nd_api_capability', static fn(): string => 'read' );
		foreach ( array( 'editor', 'subscriber', '' ) as $role ) {
			wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
			foreach ( array(
				array( 'GET', '/connections' ),
				array( 'POST', '/connections' ),
				array( 'GET', '/connections/' . $c->id ),
				array( 'PATCH', '/connections/' . $c->id ),
				array( 'DELETE', '/connections/' . $c->id ),
				array( 'POST', '/connections/' . $c->id . '/check' ),
				array( 'GET', '/connectors' ),
				array( 'POST', '/connectors' ),
				array( 'GET', '/connectors/' . $k->id ),
				array( 'PATCH', '/connectors/' . $k->id ),
				array( 'DELETE', '/connectors/' . $k->id ),
			) as $route ) {
				$this->assertContains( $this->rest( $route[0], $route[1] )->get_status(), array( 401, 403 ), $role . ' ' . implode( ' ', $route ) );
			}
		}
		$this->assertNotNull( Repository::get( $c->id ) );
	}

	public function test_rest_changes_connections_without_showing_keys(): void {
		$body   = array(
			'driver'   => 'anthropic',
			'label'    => 'Haupt-KI',
			'settings' => array( 'api_key' => self::SECRET ),
			'limit'    => array( 'calls' => 50 ),
		);
		$answer = $this->rest( 'POST', '/connections', $body );
		$this->assertSame( 201, $answer->get_status() );
		$id = $answer->get_data()['id'];
		$this->assertSame( self::SECRET, Repository::get( $id )->get( 'api_key' ) );

		$model  = $this->rest( 'PATCH', '/connections/' . $id, array( 'settings' => array( 'model' => 'modell-x' ) ) )->get_data();
		$stored = Repository::get( $id );
		$this->assertSame( 'modell-x', ( (array) $model['settings'] )['model'] );
		$this->assertTrue( ( (array) $model['secrets'] )['api_key'] );
		$this->assertSame( array( 'Haupt-KI', 50, true, self::SECRET ), array( $stored->label, $stored->limit_calls, $stored->enabled, $stored->get( 'api_key' ) ) );

		$all = $this->rest( 'GET', '/connections' )->get_data();
		$this->assert_no_secret( (string) wp_json_encode( array( $answer->get_data(), $model, $all ) ), array( self::SECRET ) );
		$this->assertStringNotContainsString( 'fcv1:', (string) wp_json_encode( $all ) );
		$this->assert_no_secret( LegacyCredentials::database(), array( self::SECRET ) );

		$this->assertSame( 400, $this->rest( 'PATCH', '/connections/' . $id, array( 'settings' => array( 'gibtsnicht' => 'x' ) ) )->get_status() );
		$this->assertSame( 400, $this->rest( 'POST', '/connections', array( 'driver' => 'gibtsnicht' ) )->get_status() );
		$this->rest( 'PATCH', '/connections/' . $id, array( 'settings' => array( 'api_key' => null ) ) );
		$this->assertSame( '', Repository::get( $id )->get( 'api_key' ) );
		$this->assertSame( 200, $this->rest( 'DELETE', '/connections/' . $id )->get_status() );
		$this->assertSame( 404, $this->rest( 'GET', '/connections/' . $id )->get_status() );
	}

	public function test_rest_refuses_a_wrong_token_and_a_second_connection_of_a_service(): void {
		$answer = $this->rest(
			'POST',
			'/connections',
			array(
				'driver'   => 'telegram',
				'settings' => array( 'token' => 'kein token' ),
			)
		);
		$this->assertCount( 1, $answer->get_data()['messages'] );
		$this->assertSame( '', Telegram\Config::token() );
		$this->assertSame( 409, $this->rest( 'POST', '/connections', array( 'driver' => 'telegram' ) )->get_status() );
		$this->rest( 'PATCH', '/connections/' . $answer->get_data()['id'], array( 'settings' => array( 'token' => LegacyCredentials::TELEGRAM ) ) );
		$this->assertSame( LegacyCredentials::TELEGRAM, Telegram\Config::token() );
	}

	public function test_rest_changes_connectors_without_showing_tokens(): void {
		$answer = $this->rest(
			'POST',
			'/connectors',
			array(
				'service' => 'apify',
				'token'   => self::SECRET,
				'per_day' => 3,
			)
		);
		$this->assertSame( 201, $answer->get_status() );
		$id     = $answer->get_data()['id'];
		$change = $this->rest(
			'PATCH',
			'/connectors/' . $id,
			array(
				'max_calls' => 2,
				'url'       => 'https://fremd.example',
			)
		)->get_data();
		$this->assertTrue( $change['token_set'] );
		$this->assertSame( 'https://mcp.apify.com', $change['url'], 'The address of a catalog service is fixed' );
		$k = Connectors::get( $id );
		$this->assertSame( array( self::SECRET, 3, 2 ), array( $k->token, $k->per_day, $k->max_calls ) );
		$all = $this->rest( 'GET', '/connectors' )->get_data();
		$this->assert_no_secret( (string) wp_json_encode( array( $answer->get_data(), $change, $all ) ) . LegacyCredentials::database(), array( self::SECRET ) );
		$this->rest( 'PATCH', '/connectors/' . $id, array( 'token' => null ) );
		$this->assertSame( '', Connectors::get( $id )->token );
		$this->assertSame( 200, $this->rest( 'DELETE', '/connectors/' . $id )->get_status() );
	}

	public function test_a_newsroom_has_at_most_one_telegram_connection(): void {
		$sport = Newsrooms::save_newsroom( array( 'name' => 'Sport & Spiel' ) );
		$home  = Newsrooms::save_newsroom( array( 'name' => 'Heimat' ) );
		$add   = fn( array $body ): WP_REST_Response => $this->rest( 'POST', '/connections', $body + array( 'driver' => 'telegram' ) );
		$first = $add( array( 'label' => 'Allgemein' ) )->get_data();
		$this->assertNull( $first['newsrooms'], 'For all by default' );

		$this->assertSame( 409, $add( array() )->get_status() );
		$own = $add(
			array(
				'label'     => 'Sportbot',
				'newsrooms' => array( $sport ),
			)
		);
		$this->assertSame( 201, $own->get_status() );
		$own = $own->get_data();
		$this->assertSame( array( $sport ), $own['newsrooms'] );
		$refused = $add( array( 'newsrooms' => array( $home, $sport ) ) );
		$this->assertSame( 409, $refused->get_status() );
		$this->assertStringContainsString( '"Sportbot" already applies to: Sport & Spiel', $refused->get_data()['message'] );
		$this->assertSame( 409, $this->rest( 'PATCH', '/connections/' . $own['id'], array( 'newsrooms' => null ) )->get_status() );
		$this->assertSame( 400, $this->rest( 'PATCH', '/connections/' . $own['id'], array( 'newsrooms' => array( 999999 ) ) )->get_status() );
		$this->assertSame( 400, $this->rest( 'PATCH', '/connections/' . $own['id'], array( 'newsrooms' => 'all' ) )->get_status() );
		$this->assertSame( 400, $this->rest( 'POST', '/connections', array( 'driver' => 'avatar', 'newsrooms' => array( $sport ) ) )->get_status() ); // phpcs:ignore WordPress.Arrays
		$this->assertCount( 2, Repository::all() );

		$this->rest( 'PATCH', '/connections/' . $own['id'], array( 'label' => 'Neu' ) );
		$this->assertSame( array( $sport ), Repository::get( $own['id'] )->newsrooms, 'What is missing stays' );
		$this->assertSame( $own['id'], Services::for_newsroom( 'telegram', $sport )->id );
		$this->assertSame( $first['id'], Services::for_newsroom( 'telegram', $home )->id );
		$this->assertSame( $first['id'], Services::find( 'telegram' )->id );

		$html = $this->page( 'section', 'channel' );
		$this->assertStringContainsString( 'has &quot;Neu&quot;', $html );
		$this->assertStringContainsString( 'has &quot;Allgemein&quot;', $html );
		$this->assertStringContainsString( 'Applies to: Sport &amp; Spiel', $this->page() );
	}

	public function test_social_channels_can_have_an_account_per_newsroom(): void {
		$sport  = Newsrooms::save_newsroom( array( 'name' => 'Sport' ) );
		$home   = Newsrooms::save_newsroom( array( 'name' => 'Heimat' ) );
		$add    = fn( string $driver, ?array $newsrooms ): WP_REST_Response => $this->rest( 'POST', '/connections', array( 'driver' => $driver, 'newsrooms' => $newsrooms ) ); // phpcs:ignore WordPress.Arrays
		$shared = $add( 'social-mastodon', null )->get_data()['id'];
		$own    = $add( 'social-mastodon', array( $sport ) );
		$this->assertSame( 201, $own->get_status() );
		$this->assertSame( 409, $add( 'social-mastodon', array( $sport ) )->get_status() );
		$this->assertSame( 201, $add( 'social-bluesky', array( $sport ) )->get_status() );
		$this->assertSame( $own->get_data()['id'], Services::for_newsroom( 'social-mastodon', $sport )->id );
		$this->assertSame( $shared, Services::for_newsroom( 'social-mastodon', $home )->id );
		$this->assertNull( Services::for_newsroom( 'social-bluesky', $home ) );
		$this->assertStringContainsString( 'all newsrooms except Sport', $this->page() );
		$this->assertTrue( Services::per_newsroom( 'social-extension' ) );
		$this->assertFalse( Services::per_newsroom( 'avatar' ) );

		wp_delete_post( $sport, true );
		$this->assertSame( array(), Repository::get( $own->get_data()['id'] )->newsrooms, 'For none, not for all' );
	}

	public function test_old_data_applies_to_all_newsrooms(): void {
		$row = ( new Connection( 'telegram-1', 'telegram', 'Bot' ) )->to_array();
		unset( $row['newsrooms'] );
		$this->assertNull( Connection::from_array( $row )->newsrooms );
		$this->assertSame( array(), Connection::from_array( array( 'newsrooms' => array() ) + $row )->newsrooms );
	}

	public function test_the_form_chooses_newsrooms(): void {
		$sport = Newsrooms::save_newsroom( array( 'name' => 'Sport' ) );
		$c     = Repository::save( new Connection( '', 'telegram', 'Bot' ) );
		$some  = Editor::apply( $c, array( 'scope' => 'some', 'newsrooms' => array( (string) $sport, '999999', array( 'x' ) ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( $sport ), $some->newsrooms );
		$this->assertSame( array(), Editor::apply( $some, array( 'scope' => 'some' ) )->newsrooms );
		$this->assertNull( Editor::apply( $some, array( 'scope' => 'all' ) )->newsrooms );
		$this->assertSame( array( $sport ), Editor::apply( $some, array() )->newsrooms );
		foreach ( array( 'anthropic' => array( $sport ), 'openhands' => null, 'avatar' => null ) as $driver => $expected ) { // phpcs:ignore WordPress.Arrays
			$this->assertSame( $expected, Editor::apply( new Connection( '', $driver ), array( 'scope' => 'some', 'newsrooms' => array( $sport ) ) )->newsrooms, $driver ); // phpcs:ignore WordPress.Arrays
		}
	}

	public function test_the_page_says_how_many_posts_cannot_be_deleted_afterwards(): void {
		LegacyCredentials::store();
		Services::adopt();
		$this->assertStringNotContainsString( 'can no longer be deleted', $this->page( 'section', 'channel' ) );
		foreach ( array( 5, 6, 7 ) as $episode ) {
			Telegram\Ledger::save(
				$episode,
				array(
					'state'   => Telegram\Ledger::SENT,
					'sent_at' => 7 === $episode ? time() - 3 * DAY_IN_SECONDS : time(),
				)
			);
		}
		$this->assertStringContainsString( '2 posts it has sent can no longer be deleted', $this->page( 'section', 'channel' ) );
	}
}

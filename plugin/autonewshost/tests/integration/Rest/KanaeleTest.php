<?php
/**
 * The area "Social channels": what a newsroom sees and sets.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Page;

require_once __DIR__ . '/RestCase.php';

/**
 * Values, limits and secrets.
 */
class KanaeleTest extends RestCase {

	private const TOKENS = array( 'SECRET-shared-token', 'SECRET-own-token' );

	public function set_up(): void {
		parent::set_up();
		Config::set( 'mastodon', true, Config::AUTO );
		$this->connection( 'Shared account', self::TOKENS[0], null );
	}

	private function connection( string $label, string $token, ?array $newsrooms, bool $enabled = true ): Connection {
		return Connections::save(
			new Connection(
				'',
				'social-mastodon',
				$label,
				$enabled,
				settings: array(
					'server' => 'https://social.example',
					'token'  => $token,
				),
				newsrooms: $newsrooms
			)
		);
	}

	private function mastodon( string $newsroom = '{home}' ): array {
		$answer = $this->call( 'GET', '/kanaele/' . $newsroom );
		$this->assertSame( 200, $answer->get_status() );
		return array_column( $answer->get_data()['channels'], null, 'id' )['mastodon'];
	}

	public function test_a_newsroom_sees_its_connection_without_credentials(): void {
		$own = $this->connection( 'Own account', self::TOKENS[1], array( $this->ids['home'] ) );
		StatusStore::put( $own->id, new Status( Status::ERROR, error: 'Refused token ' . self::TOKENS[1] ) );
		self::login( 'anh_operator', $this->ids['home'], $this->ids['general'] );

		$channel = $this->mastodon();
		$this->assertSame( array( 'Own account', true, 'error' ), array( $channel['connection']['name'], $channel['connection']['own'], $channel['connection']['state'] ) );
		$this->assertSame( 'Refused token ***', $channel['problem'] );
		$this->assertSame( array( 'Shared account', false ), array_slice( array_values( $this->mastodon( '{general}' )['connection'] ), 0, 2 ) );

		$answer = $this->call( 'GET', '/kanaele/{home}' )->get_data();
		$this->assertSame( array( 'mastodon', 'youtube', 'bluesky' ), array_column( $answer['channels'], 'id' ) );
		$this->assertSame( '', $answer['setup'], 'Only administrators get to the credentials' );
		foreach ( self::TOKENS as $token ) {
			$this->assertStringNotContainsString( $token, (string) wp_json_encode( $answer ) );
		}
	}

	public function test_an_own_account_that_is_off_is_shown_and_not_replaced(): void {
		$this->connection( 'Own account', self::TOKENS[1], array( $this->ids['home'] ), false );
		self::login( 'anh_operator', $this->ids['home'] );
		$channel = $this->mastodon();
		$this->assertSame( array( 'Own account', 'off' ), array( $channel['connection']['name'], $channel['connection']['state'] ) );
		$this->assertStringContainsString( 'switched off', $channel['problem'] );
	}

	public function test_own_values_count_for_this_newsroom_only(): void {
		self::login( 'anh_operator', $this->ids['home'] );
		$answer = $this->call(
			'POST',
			'/kanaele/{home}/mastodon',
			array(
				'enabled' => false,
				'level'   => Config::MANUAL,
			)
		)->get_data();
		$this->assertSame(
			array(
				'enabled' => false,
				'level'   => Config::MANUAL,
			),
			$answer['own']
		);
		$this->assertTrue( $answer['shared']['enabled'] );
		$this->assertFalse( Config::of( 'mastodon', $this->ids['home'] )['enabled'] );
		$this->assertTrue( Config::of( 'mastodon', $this->ids['general'] )['enabled'] );

		$this->call( 'POST', '/kanaele/{home}/mastodon', array( 'enabled' => null ) );
		$this->assertTrue( Config::of( 'mastodon', $this->ids['home'] )['enabled'] );
		$this->assertSame( Config::MANUAL, Config::own( 'mastodon', $this->ids['home'] )['level'], 'What is missing stays' );
	}

	public function test_wrong_input_changes_nothing(): void {
		self::login( 'anh_operator', $this->ids['home'] );
		$before = get_option( Config::OPTION );
		foreach ( array( array( 'enabled' => 'yes' ), array( 'level' => 'never' ), array( 'level' => array( 'auto' ) ) ) as $body ) {
			$this->assertSame( 400, $this->call( 'POST', '/kanaele/{home}/mastodon', $body )->get_status() );
		}
		$this->assertSame( 404, $this->call( 'POST', '/kanaele/{home}/unknown', array( 'enabled' => true ) )->get_status() );
		$this->assertSame( 404, $this->call( 'GET', '/kanaele/{show}' )->get_status() );
		$this->assertSame( 403, $this->call( 'GET', '/kanaele/{general}' )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/kanaele/{general}/mastodon', array( 'enabled' => false ) )->get_status() );
		$this->assertSame( $before, get_option( Config::OPTION ) );
	}

	public function test_the_backend_shows_which_newsroom_uses_which_account(): void {
		$this->connection( 'Own account', self::TOKENS[1], array( $this->ids['home'] ) );
		Config::set_own( 'mastodon', $this->ids['home'], false, null );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotSame( '', $this->call( 'GET', '/kanaele/{home}' )->get_data()['setup'] );
		ob_start();
		Page::render();
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#Geheim Newsroom</th><td>Own account</td><td>Off \(own setting\)</td>#', $html );
		$this->assertMatchesRegularExpression( '#General</th><td>Shared account \(for all newsrooms\)</td><td>On</td>#', $html );
		foreach ( self::TOKENS as $token ) {
			$this->assertStringNotContainsString( $token, $html );
		}
	}
}

<?php
/**
 * Button "Test Telegram" against a mocked Bot API. Nothing leaves the test process.
 *
 * @package Autonewshost
 */

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- test file.

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Publish\Telegram\ChatTest;
use Autonewshost\Publish\Telegram\Config;
use Autonewshost\Publish\Telegram\Ledger;

require_once __DIR__ . '/RestCase.php';

/**
 * The three fields, what Telegram may answer, rights and limits.
 */
class TelegramTestsTest extends RestCase {

	private const SHARED = '987654321:CdCdCdCdCdCdCdCdCdCdCdCdCdCdCd';
	private const OWN    = '123456789:AbAbAbAbAbAbAbAbAbAbAbAbAbAbAb';

	private const FIELDS = array( '/telegram/test', '/redaktion/{home}/telegram/test', '/sendungen/{show}/telegram/test' );

	/**
	 * Requests the mock has seen.
	 *
	 * @var array<int,array{bot:string,method:string,body:array<string,mixed>}>
	 */
	private array $calls = array();

	/**
	 * Answers by method: array( status, body ) or a WP_Error.
	 *
	 * @var array<string,mixed>
	 */
	private array $answers = array();

	public function set_up(): void {
		parent::set_up();
		$this->calls   = array();
		$this->answers = array(
			'getMe'         => self::good( array( 'username' => 'anh_bot' ) ),
			'getChat'       => self::good(
				array(
					'type'  => 'supergroup',
					'title' => 'Testgruppe',
				)
			),
			'sendMessage'   => self::good(
				array(
					'message_id' => 77,
					'chat'       => array( 'id' => -1001234567890 ),
				)
			),
			'deleteMessage' => self::good( true ),
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( ! preg_match( '~^https://api\.telegram\.org/bot(\d+):[^/]+/(\w+)$~', $url, $found ) ) {
					return $pre;
				}
				$this->calls[] = array(
					'bot'    => $found[1],
					'method' => $found[2],
					'body'   => $args['body'],
				);
				$answer        = $this->answers[ $found[2] ];
				return $answer instanceof WP_Error ? $answer : array(
					'response' => array( 'code' => $answer[0] ),
					'body'     => wp_json_encode( $answer[1] ),
					'headers'  => array(),
				);
			},
			20,
			3
		);
		Config::set_token( self::SHARED );
	}

	private static function good( mixed $result ): array {
		return array(
			200,
			array(
				'ok'     => true,
				'result' => $result,
			),
		);
	}

	private static function bad( int $status, string $error, array $parameters = array() ): array {
		return array(
			$status,
			array(
				'ok'          => false,
				'description' => $error,
				'parameters'  => $parameters,
			),
		);
	}

	/**
	 * Sends a request that must work.
	 *
	 * @param array<string,mixed>|null $body Body.
	 * @return array<string,mixed>
	 */
	private function ok( string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Sends a request that must fail with a status.
	 *
	 * @param array<string,mixed>|null $body Body.
	 */
	private function refused( int $status, string $method, string $path, ?array $body = null ): void {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	private function operator(): int {
		return self::login( 'anh_operator', $this->ids['home'] );
	}

	/**
	 * Methods called so far.
	 *
	 * @return string[]
	 */
	private function methods(): array {
		return array_column( $this->calls, 'method' );
	}

	/**
	 * Tests `@chat` at the show with one method answering differently.
	 *
	 * @param string $method Method of the Bot API.
	 * @param mixed  $answer Answer.
	 * @return array<string,mixed>
	 */
	private function with( string $method, mixed $answer ): array {
		$this->answers[ $method ] = $answer;
		return $this->ok( 'POST', self::FIELDS[2], array( 'chat' => '@test_chat' ) );
	}

	public function test_every_field_sends_what_is_entered_without_saving_it(): void {
		$this->operator();
		$before = get_option( Config::OPTION );
		foreach ( self::FIELDS as $url ) {
			$this->calls = array();
			$answer      = $this->ok( 'POST', $url, array( 'chat' => ' @noch_nicht_gespeichert ' ) );
			$this->assertSame( 'sent', $answer['state'], $url );
			$this->assertStringContainsString( 'Testgruppe', $answer['message'] );
			$this->assertStringContainsString( '@anh_bot', $answer['message'] );
			$this->assertSame( array( 'getMe', 'getChat', 'sendMessage' ), $this->methods() );
			$sent = $this->calls[2]['body'];
			$this->assertSame( array( '@noch_nicht_gespeichert', 'true' ), array( $sent['chat_id'], $sent['disable_notification'] ) );
			$this->assertStringContainsString( self::FIELDS[0] === $url ? get_bloginfo( 'name' ) : 'Geheim', $sent['text'] );
		}
		$this->assertSame( $before, get_option( Config::OPTION ) );
		$this->assertSame( array(), Ledger::recent() );
	}

	public function test_an_empty_field_tests_the_chat_that_applies_and_names_it(): void {
		$this->operator();
		$this->assertSame( 'no_chat', $this->ok( 'POST', self::FIELDS[0], array( 'chat' => '' ) )['state'] );
		$this->assertSame( 'no_chat', $this->ok( 'POST', self::FIELDS[2], array( 'chat' => '' ) )['state'] );
		$this->assertSame( array(), $this->calls );

		Config::set_chat( '@alle_chat' );
		Config::set_chat( '@sendung_chat', $this->ids['show'] );
		$answer = $this->ok( 'POST', self::FIELDS[2], array( 'chat' => '' ) );
		$this->assertStringContainsString( '@alle_chat', $answer['message'] );
		Config::set_newsroom_chat( '@raum_chat', $this->ids['home'] );
		$answer = $this->ok( 'POST', self::FIELDS[2], array( 'chat' => '' ) );
		$this->assertStringContainsString( '@raum_chat', $answer['message'] );
		$answer = $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '' ) );
		$this->assertStringContainsString( '@alle_chat', $answer['message'] );
		$this->assertSame( array( '@alle_chat', '@raum_chat', '@alle_chat' ), array_column( array_column( array_filter( $this->calls, static fn( $call ) => 'sendMessage' === $call['method'] ), 'body' ), 'chat_id' ) );
	}

	public function test_the_bot_of_the_newsroom_sends_and_never_with_the_chat_for_all(): void {
		$own = Connections::save( new Connection( '', 'telegram', 'Eigener', true, array( 'channel' ), array( 'token' => self::OWN ), newsrooms: array( $this->ids['home'] ) ) );
		Config::set_chat( '@alle_chat' );
		$this->operator();
		$this->ok( 'POST', self::FIELDS[2], array( 'chat' => '@test_chat' ) );
		$this->ok( 'POST', self::FIELDS[0], array( 'chat' => '@test_chat' ) );
		$this->assertSame( array( '123456789', '987654321' ), array_values( array_unique( array_column( $this->calls, 'bot' ) ) ) );
		$this->assertSame( 'no_chat', $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '' ) )['state'] );

		$this->calls = array();
		Connections::save( $own->with_enabled( false ) );
		$this->assertSame( 'token', $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '@test_chat' ) )['state'] );
		$this->assertSame( array(), $this->calls );
	}

	public function test_a_channel_is_asked_about_first(): void {
		$this->operator();
		$this->answers['getChat'] = self::good(
			array(
				'type'  => 'channel',
				'title' => 'Mein Kanal',
			)
		);
		$answer                   = $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '@mein_kanal' ) );
		$this->assertSame( 'confirm', $answer['state'] );
		$this->assertStringContainsString( 'Mein Kanal', $answer['message'] );
		$this->assertNotContains( 'sendMessage', $this->methods() );
		$sent = array(
			'chat'      => '@mein_kanal',
			'confirmed' => true,
		);
		$this->assertSame( 'sent', $this->ok( 'POST', self::FIELDS[1], $sent )['state'] );
	}

	/**
	 * Answers of Telegram and what they mean.
	 *
	 * @return array<string,array{0:string,1:mixed,2:string}>
	 */
	public static function refusals(): array {
		return array(
			'no such chat'          => array( 'getChat', self::bad( 400, 'Bad Request: chat not found' ), 'not_found' ),
			'not in the chat'       => array( 'getChat', self::bad( 403, 'Forbidden: bot is not a member of the channel chat' ), 'forbidden' ),
			'thrown out'            => array( 'sendMessage', self::bad( 403, 'Forbidden: bot was kicked from the supergroup chat' ), 'forbidden' ),
			'may not write'         => array( 'sendMessage', self::bad( 400, 'Bad Request: not enough rights to send text messages to the chat' ), 'forbidden' ),
			'not an administrator'  => array( 'sendMessage', self::bad( 400, 'Bad Request: need administrator rights in the channel chat' ), 'forbidden' ),
			'blocked by the person' => array( 'sendMessage', self::bad( 403, 'Forbidden: bot was blocked by the user' ), 'forbidden' ),
			'wrong token'           => array( 'getMe', self::bad( 401, 'Unauthorized' ), 'token' ),
			'token of nobody'       => array( 'getMe', self::bad( 404, 'Not Found' ), 'token' ),
			'too many requests'     => array( 'sendMessage', self::bad( 429, 'Too Many Requests: retry after 7', array( 'retry_after' => 7 ) ), 'later' ),
			'too many at the start' => array( 'getMe', self::bad( 429, 'Too Many Requests: retry after 7', array( 'retry_after' => 7 ) ), 'later' ),
			'down'                  => array( 'getChat', self::bad( 502, 'Bad Gateway' ), 'later' ),
			'unreachable'           => array( 'getMe', new WP_Error( 'http', 'Timeout at bot' . self::SHARED ), 'later' ),
			'lost while sending'    => array( 'sendMessage', new WP_Error( 'http', 'Timeout at bot' . self::SHARED ), 'unclear' ),
			'something else'        => array( 'sendMessage', self::bad( 400, 'Bad Request: ' . self::SHARED ), 'refused' ),
		);
	}

	/**
	 * @dataProvider refusals
	 */
	public function test_each_refusal_has_its_message( string $method, mixed $refusal, string $state ): void {
		$this->operator();
		$answer = $this->with( $method, $refusal );
		$this->assertSame( $state, $answer['state'] );
		$this->assertNotSame( '', $answer['message'] );
		$this->assertArrayNotHasKey( 'key', $answer );
		$this->assertStringNotContainsString( self::SHARED, (string) wp_json_encode( $answer ) );
	}

	public function test_a_group_with_a_new_number_offers_it_only_for_the_field_itself(): void {
		$this->operator();
		$moved  = self::bad( 400, 'Bad Request: group chat was upgraded to a supergroup chat', array( 'migrate_to_chat_id' => -1009876543210 ) );
		$answer = $this->with( 'sendMessage', $moved );
		$this->assertSame( array( 'moved', '-1009876543210' ), array( $answer['state'], $answer['new_chat'] ) );
		Config::set_chat( '-4711' );
		$answer = $this->ok( 'POST', self::FIELDS[2], array( 'chat' => '' ) );
		$this->assertArrayNotHasKey( 'new_chat', $answer );
		$this->assertStringContainsString( '-1009876543210', $answer['message'] );
	}

	public function test_only_administrators_get_the_way_to_the_connections(): void {
		Config::set_token( '' );
		$this->operator();
		$this->assertArrayNotHasKey( 'link', $this->ok( 'POST', self::FIELDS[0], array( 'chat' => '@test_chat' ) ) );
		self::login( 'administrator' );
		foreach ( self::FIELDS as $url ) {
			$answer = $this->ok( 'POST', $url, array( 'chat' => '@test_chat' ) );
			$this->assertSame( 'token', $answer['state'] );
			$this->assertStringContainsString( 'page=', $answer['link'] );
		}
		$this->assertSame( array(), $this->calls );
	}

	public function test_nothing_is_sent_without_the_right_or_for_another_newsroom(): void {
		foreach ( array( 'anh_editor_in_chief', 'anh_editor', 'anh_observer' ) as $role ) {
			self::login( $role, $this->ids['home'] );
			foreach ( self::FIELDS as $url ) {
				$this->refused( 403, 'POST', $url, array( 'chat' => '@test_chat' ) );
			}
		}
		self::login( 'anh_operator', $this->ids['general'] );
		$this->refused( 403, 'POST', self::FIELDS[1], array( 'chat' => '@test_chat' ) );
		$this->refused( 403, 'POST', self::FIELDS[2], array( 'chat' => '@test_chat' ) );
		$this->operator();
		$this->refused( 400, 'POST', self::FIELDS[1], array( 'chat' => 'not a chat' ) );
		$this->refused( 400, 'POST', self::FIELDS[1], array() );
		$this->refused( 404, 'POST', '/redaktion/999999/telegram/test', array( 'chat' => '@test_chat' ) );
		$this->refused( 404, 'POST', '/sendungen/999999/telegram/test', array( 'chat' => '@test_chat' ) );
		$this->assertSame( array(), $this->calls );
	}

	public function test_a_person_has_few_tests_per_minute(): void {
		$this->operator();
		for ( $i = 0; $i < ChatTest::PER_MINUTE; $i++ ) {
			$this->ok( 'POST', self::FIELDS[ $i % 3 ], array( 'chat' => '@test_chat' ) );
		}
		$this->calls = array();
		foreach ( self::FIELDS as $url ) {
			$this->refused( 429, 'POST', $url, array( 'chat' => '@test_chat' ) );
		}
		$this->assertSame( array(), $this->calls );
		$this->operator();
		$this->assertSame( 'sent', $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '@test_chat' ) )['state'] );
	}

	public function test_only_the_sender_deletes_only_the_test_message(): void {
		$user = $this->operator();
		$key  = $this->ok( 'POST', self::FIELDS[1], array( 'chat' => '@test_chat' ) )['key'];
		$this->assertSame( 'gone', $this->ok( 'DELETE', self::FIELDS[2], array( 'key' => $key ) )['state'] );
		$this->operator();
		$this->assertSame( 'gone', $this->ok( 'DELETE', self::FIELDS[1], array( 'key' => $key ) )['state'] );
		$this->assertNotContains( 'deleteMessage', $this->methods() );

		wp_set_current_user( $user );
		$this->answers['deleteMessage'] = self::bad( 400, 'Bad Request: message can\'t be deleted' );
		$this->assertSame( 'refused', $this->ok( 'DELETE', self::FIELDS[1], array( 'key' => $key ) )['state'] );
		$this->answers['deleteMessage'] = self::good( true );
		$this->assertSame( 'deleted', $this->ok( 'DELETE', self::FIELDS[1], array( 'key' => $key ) )['state'] );
		$last = end( $this->calls );
		$this->assertSame( array( '-1001234567890', 77 ), array( $last['body']['chat_id'], $last['body']['message_id'] ) );
		$this->assertSame( 'gone', $this->ok( 'DELETE', self::FIELDS[1], array( 'key' => $key ) )['state'] );
	}
}

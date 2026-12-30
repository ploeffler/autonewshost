<?php
/**
 * From a card of the setup to a working AI connection and back.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\Providers;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\KeyCheck;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\OpenHandsStart;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\AI\Verdict;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Redaktion\ProviderCards;
use Autonewshost\Redaktion\Setup;
use Autonewshost\Redaktion\SetupRest;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';

/**
 * No request leaves the test; $answer decides what the provider says.
 */
class ProviderCardsTest extends RestCase {

	private const KEYS = array(
		'openhands'  => 'oh-geheim0123456789',
		'anthropic'  => 'sk-ant-api03-geheim0123456789',
		'openai'     => 'sk-proj-geheim0123456789',
		'gemini'     => 'AIzageheim0123456789',
		'openrouter' => 'sk-or-v1-geheim0123456789',
	);

	/**
	 * Requests as "METHOD address".
	 *
	 * @var string[]
	 */
	private array $asked = array();

	/**
	 * Answer of the provider: fn( string $method, string $url ): array{0:int,1:mixed}|WP_Error|null, null for the usual one.
	 *
	 * @var callable|null
	 */
	private $answer = null;

	/**
	 * Events of the base session.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $events = array();

	/**
	 * Clock of OpenHands.
	 *
	 * @var int
	 */
	private int $now = 1000000;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->events       = array( self::reply() );
		OpenHands::$clock   = fn(): int => $this->now;
		OpenHands::$sleeper = function ( int $seconds ): void {
			$this->now += $seconds;
		};
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) {
				$method        = $args['method'] ?? 'GET';
				$this->asked[] = $method . ' ' . $url;
				$answer        = $this->answer ? ( $this->answer )( $method, $url ) : null;
				if ( $answer instanceof WP_Error ) {
					return $answer;
				}
				$answer ??= array( 200, $this->usual( $method, $url ) );
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $answer[1] ),
					'response' => array( 'code' => $answer[0] ),
				);
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		OpenHands::$clock   = null;
		OpenHands::$sleeper = null;
		$_GET               = array();
		$_POST              = array();
		$_REQUEST           = array();
		parent::tear_down();
	}

	private static function reply(): array {
		return array(
			'id'          => '2',
			'kind'        => 'MessageEvent',
			'source'      => 'agent',
			'timestamp'   => '2026-12-30T10:00:01',
			'llm_message' => array( 'content' => array( array( 'text' => 'Ready.' ) ) ),
		);
	}

	private function usual( string $method, string $url ): array {
		if ( 'POST' === $method && str_ends_with( $url, '/sandboxes' ) ) {
			return array( 'id' => 'sandbox-1' );
		}
		if ( 'POST' === $method && str_ends_with( $url, '/app-conversations' ) ) {
			return array(
				'id'     => 'task-1',
				'status' => 'WORKING',
			);
		}
		if ( str_contains( $url, '/start-tasks' ) ) {
			return array(
				array(
					'id'                  => 'task-1',
					'status'              => 'READY',
					'app_conversation_id' => 'talk-1',
				),
			);
		}
		if ( str_contains( $url, '/events/search' ) ) {
			return array( 'items' => $this->events );
		}
		return str_contains( $url, 'openrouter.ai' ) ? array( 'data' => array( 'label' => 'x' ) ) : array( 'id' => 'x' );
	}

	/**
	 * How often an address was asked for.
	 *
	 * @param string $what Part of "METHOD address".
	 */
	private function count_asked( string $what ): int {
		return count( array_filter( $this->asked, static fn( string $request ): bool => str_ends_with( $request, $what ) ) );
	}

	/**
	 * Runs a form action and returns where it leads.
	 *
	 * @param callable            $action Action.
	 * @param string              $nonce  Its nonce.
	 * @param array<string,mixed> $post   Form.
	 */
	private function submit( callable $action, string $nonce, array $post ): string {
		$_POST    = $post + array( '_wpnonce' => wp_create_nonce( $nonce ) );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$stop     = static function ( string $url ): string {
			throw new RuntimeException( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
		add_filter( 'wp_redirect', $stop );
		try {
			$action();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
		return '';
	}

	private function save( string $id, string $key, array $fields = array() ): string {
		return $this->submit(
			array( ConnectionsPage::class, 'action_save' ),
			'anh_nd_connection_save',
			array(
				'id'          => $id,
				'enabled'     => '1',
				'limit_calls' => '200',
				'f'           => $fields + array( 'api_key' => $key ) + Repository::get( $id )->settings,
			)
		);
	}

	private function page( string $id ): string {
		$_GET = array(
			'section'    => 'ai',
			'connection' => $id,
		);
		ob_start();
		ConnectionsPage::render();
		$_GET = array();
		return (string) ob_get_clean();
	}

	private function state(): array {
		return $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data();
	}

	private function card( string $id ): array {
		foreach ( $this->state()['providers']['groups'] as $group ) {
			foreach ( $group['cards'] as $card ) {
				if ( $card['id'] === $id ) {
					return $card;
				}
			}
		}
		$this->fail( $id );
	}

	/**
	 * Presses the button of a card and returns the id of the connection it opens.
	 *
	 * @param string $id Provider.
	 */
	private function open( string $id ): string {
		$url = $this->call( 'POST', '/einrichtung/ki', array( 'provider' => $id ) )->get_data()['url'];
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( 'fc-panel-' . $query['connection'], wp_parse_url( $url, PHP_URL_FRAGMENT ) );
		return $query['connection'];
	}

	private function finish_openhands(): void {
		$running = OpenHandsStart::view()['running'];
		for ( $i = 0; $running && $i < 10; $i++ ) {
			$running = OpenHandsStart::advance()['running'];
		}
	}

	public function test_cards_show_every_provider_in_two_groups(): void {
		$data   = $this->state();
		$groups = $data['providers']['groups'];
		$this->assertSame( array( 'openhands' ), array_column( $groups[0]['cards'], 'id' ) );
		$this->assertSame( array( 'anthropic', 'openai', 'gemini', 'openrouter' ), array_column( $groups[1]['cards'], 'id' ) );
		foreach ( array_merge( $groups[0]['cards'], $groups[1]['cards'] ) as $card ) {
			$facts = Providers::get( $card['id'] )['facts'];
			$this->assertSame( 'none', $card['state'] );
			$this->assertCount( 5, $card['steps'] );
			$this->assertSame( array( $facts['key_url']['value'], $facts['credit_url']['value'], $facts['key_url']['value'], '', '' ), array_column( $card['steps'], 'link' ) );
			$this->assertStringContainsString( 'AutoNewsHost', implode( ' ', $card['steps'][2]['texts'] ) );
			foreach ( $card['steps'] as $number => $step ) {
				$this->assertFileExists( ANH_DIR . 'assets/redaktion/ki-schritt-' . ( $number + 1 ) . '.svg' );
				$this->assertStringContainsString( 'ki-schritt-' . ( $number + 1 ) . '.svg', $step['image'] );
			}
			foreach ( $card['facts'] as $key => $fact ) {
				$this->assertSame( Providers::CONFIRMED === $facts[ $key ]['status'], $fact['confirmed'], $card['id'] . ' ' . $key );
				$this->assertNotSame( $facts[ $key ]['text'], $fact['text'], 'The German text is only for the documentation.' );
			}
		}
		$this->assertFalse( $groups[0]['cards'][0]['facts']['minimum']['confirmed'] );
		$this->assertStringContainsString( 'not certain', $groups[0]['cards'][0]['facts']['minimum']['text'] );
		$this->assertStringContainsString( 'paid tier', $this->card( 'gemini' )['notes'][0] );
		$this->assertStringContainsString( 'one more company', $this->card( 'openrouter' )['notes'][0] );
		foreach ( array( 'anthropic', 'openai' ) as $id ) {
			$this->assertStringContainsString( 'standard seat: 20 USD', $this->card( $id )['facts']['subscription']['text'] );
			$this->assertStringNotContainsString( 'Platz', $this->card( $id )['facts']['subscription']['text'] );
		}
		$this->assertSame( array(), $this->asked, 'The cards ask nobody.' );
	}

	public function test_each_card_leads_to_a_working_connection_and_back(): void {
		foreach ( self::KEYS as $provider => $key ) {
			foreach ( Repository::all() as $old ) {
				Repository::delete( $old->id );
			}
			$id = $this->open( $provider );
			$this->assertSame( $id, $this->open( $provider ), 'Only one connection.' );
			$this->assertSame( 200, Repository::get( $id )->limit_calls );
			$this->assertSame( 'key', $this->card( $provider )['state'] );
			$this->assertFalse( $this->state()['connection']['ready'] );

			$this->assertStringContainsString( 'connection=' . $id, $this->save( $id, $key ) );
			$verdict = Verdict::of( Repository::get( $id ) );
			$this->assertTrue( $verdict['ok'], $provider . ': ' . $verdict['text'] );
			$page = $this->page( $id );
			$this->assertStringContainsString( esc_html( $verdict['text'] ), $page );
			if ( 'openhands' === $provider ) {
				$this->assertSame( 'wait', $this->card( $provider )['state'] );
				$this->finish_openhands();
			}
			$card = $this->card( $provider );
			$this->assertSame( array( 'done', '' ), array( $card['state'], $card['problem'] ), $provider );
			$this->assertTrue( $this->state()['connection']['ready'] );

			wp_parse_str( (string) wp_parse_url( Setup::connection_url( $id ), PHP_URL_QUERY ), $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			set_current_screen( 'dashboard' );
			ob_start();
			Setup::way_back();
			$notice = (string) ob_get_clean();
			unset( $GLOBALS['current_screen'] );
			$_GET = array();
			$this->assertStringContainsString( 'einrichtung/ki', $notice );
			$this->assertStringContainsString( 'Continue the setup', $notice );

			foreach ( array( $page, $this->page( $id ), $notice, wp_json_encode( $this->state() ), wp_json_encode( get_option( 'anh_nd_provider_checks' ) ), implode( ' ', $this->asked ) ) as $output ) {
				$this->assertStringNotContainsString( 'geheim0123', (string) $output, $provider );
			}
		}
	}

	public function test_every_reason_reaches_the_page_and_the_card(): void {
		$id      = $this->open( 'openai' );
		$reasons = array(
			KeyCheck::REJECTED    => array( 401, array( 'error' => array( 'message' => 'no' ) ) ),
			KeyCheck::NO_CREDIT   => array( 429, array( 'error' => array( 'code' => 'insufficient_quota' ) ) ),
			KeyCheck::NO_MODEL    => array( 404, array( 'error' => array( 'message' => 'no' ) ) ),
			KeyCheck::UNREACHABLE => new WP_Error( 'http', 'timeout' ),
			KeyCheck::WRONG_KIND  => null,
			KeyCheck::OK          => null,
		);
		foreach ( $reasons as $code => $answer ) {
			$this->answer = $answer ? static fn() => $answer : null;
			$this->save( $id, KeyCheck::WRONG_KIND === $code ? self::KEYS['openrouter'] : self::KEYS['openai'] );
			$verdict = Verdict::of( Repository::get( $id ) );
			$this->assertSame( $code, $verdict['code'] );
			$this->assertStringContainsString( esc_html( $verdict['text'] ), $this->page( $id ) );
			$this->assertSame( KeyCheck::OK === $code ? '' : $verdict['text'], $this->card( 'openai' )['problem'] );
		}
		$this->submit(
			array( ConnectionsPage::class, 'action_save' ),
			'anh_nd_connection_save',
			array(
				'id'          => $id,
				'enabled'     => '1',
				'limit_calls' => '200',
				'clear'       => array( 'api_key' => '1' ),
			)
		);
		$this->assertNull( Verdict::of( Repository::get( $id ) ), 'The old sentence belongs to the old key.' );
		$this->assertSame( 'Key missing', $this->card( 'openai' )['state_label'] );
	}

	public function test_an_accepted_key_replaces_a_connection_that_never_got_one(): void {
		$first  = $this->open( 'openai' );
		$second = $this->open( 'gemini' );
		$this->assertSame( $first, Registry::active_connection_id() );
		$this->save( $second, self::KEYS['gemini'] );
		$this->assertSame( $second, Registry::active_connection_id() );
		$this->save( $first, self::KEYS['openai'] );
		$this->assertSame( $second, Registry::active_connection_id(), 'The choice stays.' );
	}

	public function test_openhands_starts_once_and_survives_reloading(): void {
		$id = $this->open( 'openhands' );
		$this->assertSame( OpenHands::FREE_MODEL, Repository::get( $id )->get( 'llm_model' ) );
		$this->assertStringContainsString( 'Free of charge at the moment', $this->page( $id ) );
		$this->save( $id, self::KEYS['openhands'] );
		$this->save( $id, '' );
		$this->assertSame( 1, OpenHandsStart::view()['step'] );
		OpenHandsStart::advance();
		$this->assertSame( 2, OpenHandsStart::view()['step'] );
		OpenHandsStart::begin( Repository::get( $id ) );
		$this->assertStringContainsString( 'data-fc-start="running"', $this->page( $id ) );
		$this->finish_openhands();
		$this->assertSame( array( 1, 1 ), array( $this->count_asked( '/sandboxes' ), $this->count_asked( '/app-conversations' ) ) );
		$this->assertSame( 'talk-1', get_option( OpenHands::OPT_CONVERSATION ) );
		$this->assertFalse( get_option( OpenHandsStart::OPTION ) );

		$this->save( $id, self::KEYS['openhands'] );
		OpenHandsStart::begin( Repository::get( $id ) );
		OpenHandsStart::advance();
		$this->submit( array( ConnectionsPage::class, 'action_openhands_init' ), 'anh_nd_connection_openhands_init', array( 'id' => $id ) );
		$this->assertSame( 1, $this->count_asked( '/sandboxes' ), 'Never while there is a session.' );
	}

	public function test_nobody_works_on_the_start_twice_at_the_same_time(): void {
		$id = $this->open( 'openhands' );
		$this->save( $id, self::KEYS['openhands'] );
		$inside       = null;
		$this->answer = function ( string $method, string $url ) use ( &$inside, $id ) {
			if ( 'POST' === $method && str_ends_with( $url, '/sandboxes' ) && null === $inside ) {
				$inside = OpenHandsStart::advance(); // A second window at the same moment.
				OpenHandsStart::begin( Repository::get( $id ) );
			}
			return null;
		};
		OpenHandsStart::advance();
		$this->assertTrue( $inside['running'] );
		$this->assertSame( 1, $this->count_asked( '/sandboxes' ) );
		$this->expectException( AiException::class );
		$this->answer = static function ( string $method, string $url ) use ( $id ) {
			if ( str_ends_with( $url, '/app-conversations' ) ) {
				OpenHandsStart::rebuild( Repository::get( $id ) );
			}
			return null;
		};
		OpenHandsStart::rebuild( Repository::get( $id ) );
	}

	public function test_a_failed_start_can_be_repeated(): void {
		$id           = $this->open( 'openhands' );
		$broken       = true;
		$this->answer = static function ( string $method, string $url ) use ( &$broken ) {
			return $broken && 'POST' === $method && str_ends_with( $url, '/app-conversations' ) ? new WP_Error( 'http', 'timeout' ) : null;
		};
		$this->save( $id, self::KEYS['openhands'] );
		$this->finish_openhands();
		$this->assertTrue( OpenHandsStart::view()['failed'] );
		$this->assertSame( 'open', $this->card( 'openhands' )['state'] );
		$this->assertStringContainsString( 'Try again', $this->page( $id ) );

		$broken = false;
		$this->submit( array( ConnectionsPage::class, 'action_openhands_init' ), 'anh_nd_connection_openhands_init', array( 'id' => $id ) );
		$this->assertSame( 'talk-1', get_option( OpenHands::OPT_CONVERSATION ) );
		$this->assertSame( 1, $this->count_asked( '/sandboxes' ), 'The first new try uses the sandbox that is there.' );
	}

	public function test_the_page_asks_for_the_steps_with_right_and_nonce(): void {
		$id = $this->open( 'openhands' );
		$this->save( $id, self::KEYS['openhands'] );
		$ask = function ( string $nonce ): string {
			$_POST    = array( 'nonce' => $nonce );
			$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$stop     = static function ( $message ): void {
				throw new RuntimeException( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			};
			$die      = static fn(): callable => $stop;
			add_filter( 'wp_doing_ajax', '__return_true' );
			add_filter( 'wp_die_ajax_handler', $die, 99 );
			ob_start();
			try {
				ConnectionsPage::ajax_openhands_start();
			} catch ( RuntimeException $e ) {
				return ob_get_contents() . $e->getMessage();
			} finally {
				ob_end_clean();
				remove_filter( 'wp_doing_ajax', '__return_true' );
				remove_filter( 'wp_die_ajax_handler', $die, 99 );
			}
			return '';
		};
		$this->assertSame( '-1', $ask( 'wrong' ) );
		$this->assertSame( 0, $this->count_asked( '/sandboxes' ) );
		$answer = json_decode( $ask( wp_create_nonce( 'anh_nd_openhands_start' ) ), true );
		$this->assertSame( array( true, 2 ), array( $answer['data']['running'], $answer['data']['step'] ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertStringContainsString( 'false', $ask( wp_create_nonce( 'anh_nd_openhands_start' ) ) );
		$this->assertSame( 0, $this->count_asked( '/app-conversations' ) );
	}

	public function test_an_interrupted_request_is_not_repeated_by_itself(): void {
		$id = $this->open( 'openhands' );
		$this->save( $id, self::KEYS['openhands'] );
		update_option( OpenHandsStart::OPTION, array( 'busy' => true ) + get_option( OpenHandsStart::OPTION ) );
		$this->assertStringContainsString( 'interrupted', OpenHandsStart::advance()['text'] );
		OpenHandsStart::advance();
		$this->assertSame( 0, $this->count_asked( '/sandboxes' ) );
	}

	public function test_a_model_that_is_gone_or_costs_money_is_reported_and_never_changed(): void {
		$errors = array(
			'no longer available' => array( 'code' => 'LLMBadRequestError', 'detail' => 'litellm.NotFoundError: model does not exist' ), // phpcs:ignore WordPress.Arrays
			'costs credit'        => array( 'code' => 'LLMBudgetError', 'detail' => 'Insufficient credits, HTTP 402' ), // phpcs:ignore WordPress.Arrays
		);
		foreach ( $errors as $expected => $event ) {
			delete_option( OpenHands::OPT_CONVERSATION );
			$this->events = array( $event + array( 'kind' => 'ConversationErrorEvent' ) );
			$id           = $this->open( 'openhands' );
			$this->save( $id, self::KEYS['openhands'] );
			$this->finish_openhands();
			$card = $this->card( 'openhands' );
			$this->assertStringContainsString( $expected, $card['problem'] );
			$this->assertStringContainsString( OpenHands::FREE_MODEL, $card['problem'] );
			$this->assertStringContainsString( 'Choose another model', $card['problem'] );
			$this->assertStringContainsString( $expected, $this->page( $id ) );
			$this->assertSame( OpenHands::FREE_MODEL, Repository::get( $id )->get( 'llm_model' ) );
		}
		$this->events = array( self::reply() );
		OpenHandsStart::rebuild( Repository::get( $id ) );
		$this->assertSame( 'done', $this->card( 'openhands' )['state'] );
	}

	public function test_an_own_server_does_not_keep_the_free_model(): void {
		$id = $this->open( 'openhands' );
		$this->save( $id, self::KEYS['openhands'], array( 'base_url' => 'https://openhands.example.org' ) );
		$this->assertSame( '', Repository::get( $id )->get( 'llm_model' ) );
		$this->assertStringContainsString( '<details class="fc-advanced" open>', $this->page( $id ) );
	}

	public function test_without_the_right_there_is_no_way_to_the_connections(): void {
		$this->assertSame( 404, $this->call( 'POST', '/einrichtung/ki', array( 'provider' => 'ollama' ) )->get_status() );
		$this->assertFalse( ProviderCards::all( false )['manage'] );
		$this->assertStringNotContainsString( 'wp-admin', (string) wp_json_encode( ProviderCards::all( false ), JSON_UNESCAPED_SLASHES ) );
		foreach ( array( 'anh_editor_in_chief', 'anh_editor' ) as $role ) {
			self::login( $role, $this->ids['home'] );
			$this->assertSame( 403, $this->call( 'POST', '/einrichtung/ki', array( 'provider' => 'openai' ) )->get_status() );
			$this->assertFalse( Setup::manages_connections() );
		}
		$this->assertSame( array(), Repository::all() );
		$this->assertContains( array( '/einrichtung/ki', 'POST', 'open_provider' ), SetupRest::ROUTES );
	}

	public function test_signing_in_is_the_main_way_at_openrouter(): void {
		$_SERVER['HTTPS'] = 'on';
		$id               = $this->open( 'openrouter' );
		$page             = $this->page( $id );
		unset( $_SERVER['HTTPS'] );
		$this->assertLessThan( strpos( $page, 'value="anh_nd_connection_save"' ), strpos( $page, 'Sign in at OpenRouter"' ) );
		$this->assertMatchesRegularExpression( '/class="button button-primary" value="Sign in at OpenRouter"/', $page );
	}
}

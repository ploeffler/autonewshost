<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Gemini;
use Autonewshost\Newsdesk\AI\KeyCheck;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\OpenRouter;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Pricing;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

/**
 * One sentence and one reason for every problem of a key, for all five providers; Gemini and OpenRouter.
 */
final class KeyCheckTest extends TestCase {

	private const KEYS = array(
		'openhands'  => 'oh-secret-0123456789',
		'anthropic'  => 'sk-ant-api03-secret-0123456789',
		'openai'     => 'sk-proj-secret-0123456789',
		'gemini'     => 'AIzaSecret0123456789',
		'openrouter' => 'sk-or-v1-secret-0123456789',
	);

	protected function setUp(): void {
		anh_nd_test_reset();
		$GLOBALS['anh_nd_ai_calls'] = array();
		Registry::register();
	}

	/** @param array<string,string> $settings */
	private function connection( string $driver, array $settings = array() ): Connection {
		return new Connection( $driver . '-1', $driver, $driver, true, array( 'check' ), $settings + array( 'api_key' => self::KEYS[ $driver ] ), 10 );
	}

	/** @param array<string,array{0:int,1:mixed}> $routes End of the address => answer; anything else is fine. */
	private function server( array $routes ): void {
		$GLOBALS['anh_nd_ai_http'] = static function ( string $url ) use ( $routes ): array {
			foreach ( $routes as $part => $reply ) {
				if ( str_contains( $url, $part ) ) {
					return $reply;
				}
			}
			return array( 200, array( 'data' => array() ) );
		};
	}

	/** @param array<string,string> $settings */
	private function provider( string $driver, array $settings = array() ): Base {
		$class = Registry::providers()[ $driver ];
		return new $class( $this->connection( $driver, $settings ) );
	}

	/** @param array<string,string> $settings */
	private function verify( string $driver, array $settings = array() ): array {
		$result = $this->provider( $driver, $settings )->verify();
		$this->assertNotSame( '', $result['text'] );
		$this->assertStringNotContainsString( 'ecret', $result['text'], 'No key in the sentence.' );
		$this->assertSame( 'ok' === $result['code'], $result['ok'] );
		return $result;
	}

	/** @return array<string,array{0:string,1:string,2:array<string,array{0:int,1:mixed}>,3?:array<string,string>}> */
	public static function reasons(): array {
		$error = static fn( int $status, string $message, string $code = '' ): array => array( $status, array( 'error' => array( 'message' => $message, 'code' => $code ) ) );
		$out   = array();
		foreach ( array_keys( self::KEYS ) as $driver ) {
			$out[ "$driver ok" ]          = array( $driver, 'ok', array() );
			$out[ "$driver no key" ]      = array( $driver, 'no_key', array(), array( 'api_key' => '' ) );
			$out[ "$driver rejected" ]    = array( $driver, 'rejected', array( 'http' => $error( 401, 'invalid key' ) ) );
			$out[ "$driver no credit" ]   = array( $driver, 'no_credit', array( 'http' => $error( 402, 'Payment required' ) ) );
			$out[ "$driver down" ]        = array( $driver, 'unreachable', array( 'http' => array( 503, null ) ) );
			$out[ "$driver busy" ]        = array( $driver, 'unreachable', array( 'http' => $error( 429, 'Rate limit reached' ) ) );
			$out[ "$driver foreign key" ] = array( $driver, 'wrong_kind', array(), array( 'api_key' => 'anthropic' === $driver ? 'sk-or-v1-secret' : 'sk-ant-api03-secret' ) );
		}
		return $out + array(
			'anthropic admin key'     => array( 'anthropic', 'wrong_kind', array(), array( 'api_key' => 'sk-ant-admin01-secret' ) ),
			'anthropic subscription'  => array( 'anthropic', 'wrong_kind', array(), array( 'api_key' => 'sk-ant-oat01-secret' ) ),
			'anthropic credit 400'    => array( 'anthropic', 'no_credit', array( 'http' => $error( 400, 'Your credit balance is too low to access the API.' ) ) ),
			'anthropic model'         => array( 'anthropic', 'no_model', array( '/models/' => $error( 404, 'model: gone' ) ) ),
			'openai quota'            => array( 'openai', 'no_credit', array( 'http' => $error( 429, 'You exceeded your current quota.', 'insufficient_quota' ) ) ),
			'openai admin key'        => array( 'openai', 'wrong_kind', array( 'http' => $error( 403, 'no' ) ), array( 'api_key' => 'sk-admin-secret' ) ),
			'openai model'            => array( 'openai', 'no_model', array( '/models/' => $error( 404, 'gone' ) ) ),
			'gemini rejects with 400' => array( 'gemini', 'rejected', array( 'http' => $error( 400, 'Please pass a valid API key' ) ) ),
			'gemini auth key'         => array( 'gemini', 'rejected', array( 'http' => $error( 400, 'Invalid Auth key.' ) ) ),
			'gemini in a list'        => array( 'gemini', 'rejected', array( 'http' => array( 400, array( array( 'error' => array( 'message' => 'API key not valid.' ) ) ) ) ) ),
			'gemini plain sk key'     => array( 'gemini', 'wrong_kind', array(), array( 'api_key' => 'sk-secret' ) ),
			'gemini model'            => array( 'gemini', 'no_model', array( '/models/gemini-4-neon' => $error( 404, 'gone' ) ) ),
			'openrouter management'   => array( 'openrouter', 'wrong_kind', array( '/key' => array( 200, array( 'data' => array( 'is_management_key' => true ) ) ) ) ),
			'openrouter key limit'    => array( 'openrouter', 'no_credit', array( '/key' => array( 200, array( 'data' => array( 'limit_remaining' => 0 ) ) ) ) ),
			'openrouter never paid'   => array( 'openrouter', 'no_credit', array( '/key' => array( 200, array( 'data' => array( 'is_free_tier' => true ) ) ) ) ),
			'openrouter free models'  => array( 'openrouter', 'ok', array( '/key' => array( 200, array( 'data' => array( 'is_free_tier' => true, 'limit_remaining' => null ) ) ) ), array( 'model' => 'x/y:free', 'model_routine' => 'x/y:free', 'model_hard' => 'x/y:free' ) ),
			'openrouter model'        => array( 'openrouter', 'no_model', array( '/endpoints' => $error( 404, 'Not Found' ) ) ),
			'openhands no credit'     => array( 'openhands', 'no_credit', array( '/billing/credits' => array( 200, array( 'credits' => '0.00' ) ) ), array( 'llm_model' => 'openhands/claude-sonnet-5' ) ),
			'openhands free model'    => array( 'openhands', 'ok', array( '/billing/credits' => array( 200, array( 'credits' => '0.00' ) ) ), array( 'llm_model' => OpenHands::FREE_MODELS[0] ) ),
			'openhands own model key' => array( 'openhands', 'ok', array( '/billing/credits' => array( 200, array( 'credits' => '0.00' ) ) ), array( 'llm_model' => 'anthropic/claude-sonnet-5' ) ),
		);
	}

	/**
	 * @param array<string,array{0:int,1:mixed}> $routes
	 * @param array<string,string>               $settings
	 */
	#[DataProvider( 'reasons' )]
	public function test_every_reason( string $driver, string $code, array $routes, array $settings = array() ): void {
		$this->server( $routes );
		$this->assertSame( $code, $this->verify( $driver, $settings )['code'] );
		foreach ( $GLOBALS['anh_nd_ai_calls'] as $call ) {
			$this->assertSame( 'GET', $call['args']['method'], 'Reads only.' );
		}
		if ( 'no_key' === $code || str_contains( $settings['api_key'] ?? '', 'sk-ant-api03' ) || 'sk-or-v1-secret' === ( $settings['api_key'] ?? '' ) ) {
			$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'], 'The key of another provider is not sent.' );
		}
	}

	public function test_a_network_error_is_unreachable(): void {
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http', 'cURL error 28: timed out' ) );
		foreach ( array_keys( self::KEYS ) as $driver ) {
			$this->assertSame( KeyCheck::UNREACHABLE, $this->verify( $driver )['code'], $driver );
		}
	}

	public function test_openrouter_sends_the_key_only_with_the_question_about_the_key(): void {
		$this->server( array() );
		$this->verify( 'openrouter' );
		$this->assertCount( 4, $GLOBALS['anh_nd_ai_calls'] );
		foreach ( $GLOBALS['anh_nd_ai_calls'] as $call ) {
			$this->assertSame( str_ends_with( $call['url'], '/key' ), isset( $call['args']['headers']['Authorization'] ) );
		}
		$this->assertStringEndsWith( '/models/openai/gpt-6.1-terra/endpoints', $GLOBALS['anh_nd_ai_calls'][1]['url'] );
	}

	public function test_status_and_rights_show_the_sentence(): void {
		$this->server( array( 'http' => array( 400, array( 'error' => array( 'message' => 'Please pass a valid API key' ) ) ) ) );
		$c      = $this->connection( 'gemini' );
		$status = ( new Gemini( $c ) )->status( $c );
		$this->assertSame( array( Status::ERROR, true, false ), array( $status->state, $status->reachable, $status->key_valid ) );
		$verdict = ( new Gemini( $c ) )->verify();
		$this->assertSame( $verdict['text'], $status->error );
		$this->assertSame( array( array( 'bad', $verdict['text'] ) ), ConnectionsPage::rights_lines( ( new Gemini( $c ) )->inspect() + array( 'verdict' => $verdict ) ) );
		$this->server( array() );
		$this->assertSame( Status::OK, ( new Gemini( $c ) )->status( $c )->state );
		$none = $c->with_settings( array() );
		$this->assertSame( Status::NOT_CONFIGURED, ( new Gemini( $none ) )->status( $none )->state );
	}

	public function test_a_refused_answer_format_falls_back_to_plain_json(): void {
		foreach ( array( Gemini::class, OpenRouter::class ) as $class ) {
			$GLOBALS['anh_nd_ai_calls'] = array();
			$GLOBALS['anh_nd_ai_http']  = static fn( string $url, array $args ): array => str_contains( $args['body'], 'json_schema' )
				? array( 400, array( 'error' => array( 'message' => 'Invalid JSON payload: response_format' ) ) )
				: array( 200, array( 'choices' => array( array( 'message' => array( 'content' => '{"a":1}' ) ) ), 'usage' => array( 'prompt_tokens' => 10, 'completion_tokens' => 5 ) ) );
			$c = $this->connection( $class::id() );
			$this->assertSame( array( 'a' => 1 ), ( new $class( $c ) )->complete( 's', 'u', array( 'type' => 'object' ) ) );
			$this->assertCount( 2, $GLOBALS['anh_nd_ai_calls'] );
			$this->assertSame( $class::BASE . '/chat/completions', $GLOBALS['anh_nd_ai_calls'][1]['url'] );
			$body = json_decode( $GLOBALS['anh_nd_ai_calls'][1]['args']['body'], true );
			$this->assertSame( array( $class::MODEL, 'json_object' ), array( $body['model'], $body['response_format']['type'] ) );
		}
	}

	public function test_a_failure_with_status_200_names_its_code(): void {
		$GLOBALS['anh_nd_ai_http'] = static fn(): array => array( 200, array( 'error' => array( 'code' => 502, 'message' => 'Provider returned error' ) ) );
		$this->expectException( AiException::class );
		$this->expectExceptionMessage( 'HTTP 502' );
		$this->provider( 'openrouter' )->complete( 's', 'u', array( 'type' => 'object' ) );
	}

	public function test_new_connections_are_prefilled_and_limited(): void {
		foreach ( array( Gemini::class, OpenRouter::class ) as $class ) {
			$c = Editor::create( $class::id() );
			$this->assertSame( Repository::ADOPTED_CALL_LIMIT, $c->limit_calls );
			$this->assertArrayNotHasKey( 'base_url', $class::fields() );
			$this->assertNull( $class::legacy() );
			foreach ( Base::TIERS as $tier ) {
				$this->assertNotNull( Pricing::price( ( new $class( $c ) )->for_tier( $tier )->model() ), $tier );
			}
		}
		foreach ( array( 'openai', 'anthropic', 'openhands' ) as $driver ) {
			$this->assertSame( Repository::ADOPTED_CALL_LIMIT, Editor::create( $driver )->limit_calls, $driver );
		}
		$this->assertNull( Editor::create( 'openai_compatible' )->limit_calls );
	}

	public function test_prices_of_names_at_openrouter(): void {
		$this->assertSame( Pricing::price( 'gpt-6-luna' ), Pricing::price( 'openai/gpt-6-luna' ) );
		$this->assertSame( Pricing::price( 'claude-opus-5-6' ), Pricing::price( '~anthropic/claude-opus-5.6' ) );
		$this->assertSame( array( 0.0, 0.0 ), Pricing::price( 'liquid/lfm:free' ) );
		$this->assertNull( Pricing::price( 'someone/gpt-6-luna' ) );
	}
}

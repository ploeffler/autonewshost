<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\OAuth\OpenRouter;
use Autonewshost\Newsdesk\OAuth\Pkce;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

final class OpenRouterSignInTest extends TestCase {

	private const KEY = 'sk-or-v1-0123456789abcdef';

	/** @var array<int,array{0:string,1:array<string,mixed>}> */
	private array $sent = array();

	private Connection $c;

	protected function setUp(): void {
		anh_nd_test_reset();
		Registry::register();
		$this->sent = array();
		$this->c    = Repository::save( new Connection( '', 'openrouter', 'OpenRouter', true, array( 'check' ), array( 'api_key' => 'sk-or-v1-old-key', 'model' => 'x/y' ), 50 ) );
	}

	/** @param array<string,mixed>|null $data */
	private function flow( int $status = 200, ?array $data = array( 'key' => self::KEY, 'user_id' => 'u' ) ): OpenRouter {
		return new OpenRouter(
			function ( string $url, array $body ) use ( $status, $data ): array {
				$this->sent[] = array( $url, $body );
				return array( 'status' => $status, 'data' => $data );
			}
		);
	}

	/** @return array<string,string> */
	private function begin( OpenRouter $flow, int $user = 7 ): array {
		$url = $flow->begin( $this->c, $user )['url'];
		$this->assertStringStartsWith( 'https://openrouter.ai/auth?', $url );
		$this->assertStringNotContainsString( 'old-key', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		return $q;
	}

	private function key(): string {
		return Repository::get( $this->c->id )->get( 'api_key' );
	}

	public function test_a_sign_in_stores_the_key_and_leaves_the_rest(): void {
		$flow = $this->flow();
		$q    = $this->begin( $flow );
		$this->assertSame( OpenRouter::redirect_uri(), $q['callback_url'] );
		$result = $flow->finish( array( 'state' => $q['state'], 'code' => 'abc' ), 7, time() );
		$this->assertSame( array( 'id' => $this->c->id ), $result, 'The key is not in the answer.' );
		$this->assertSame( self::KEY, $this->key() );
		$after = Repository::get( $this->c->id );
		$this->assertSame( array( 'x/y', 50 ), array( $after->get( 'model' ), $after->limit_calls ) );
		$this->assertStringNotContainsString( self::KEY, serialize( get_option( Repository::OPTION ) ), 'Encrypted.' );
		$this->assertSame( 'https://openrouter.ai/api/v1/auth/keys', $this->sent[0][0] );
		$this->assertSame( 'S256', $this->sent[0][1]['code_challenge_method'] );
		$this->assertSame( $q['code_challenge'], Pkce::challenge( $this->sent[0][1]['code_verifier'] ) );
	}

	public function test_forged_foreign_expired_and_repeated_returns_store_nothing(): void {
		$flow = $this->flow();
		$q    = $this->begin( $flow );
		$good = array( 'state' => $q['state'], 'code' => 'abc' );
		$this->assertSame( 'state', $flow->finish( array( 'state' => 'forged', 'code' => 'abc' ), 7, time() )['error'] );
		$this->assertSame( 'state', $flow->finish( array( 'code' => 'abc' ), 7, time() )['error'] );
		$this->assertSame( 'state', $flow->finish( array( 'state' => array( $q['state'] ), 'code' => 'abc' ), 7, time() )['error'] );
		$this->assertSame( 'state', $flow->finish( $good, 8, time() )['error'], 'Another user.' );
		$this->assertSame( 'state', $flow->finish( $good, 7, time() + 601 )['error'], 'Expired.' );
		$this->assertSame( array(), $this->sent );
		$this->assertSame( 'sk-or-v1-old-key', $this->key() );

		$flow->finish( $good, 7, time() );
		Repository::save( $this->c );
		$this->assertSame( 'state', $flow->finish( $good, 7, time() )['error'], 'Works once.' );
		$this->assertCount( 1, $this->sent );
		$this->assertSame( 'sk-or-v1-old-key', $this->key() );
	}

	public function test_a_cancelled_or_failed_sign_in_stores_nothing(): void {
		$flow = $this->flow();
		$this->assertSame( 'access_denied', $flow->finish( array(), 7, time() )['error'] );
		$q = $this->begin( $flow );
		$this->assertSame( 'access_denied', $flow->finish( array( 'state' => $q['state'], 'error' => 'access_denied' ), 7, time() )['error'] );
		$this->assertSame( array(), $this->sent );
		foreach ( array( array( 403, array( 'error' => array( 'message' => self::KEY ) ) ), array( 200, array( 'key' => '' ) ), array( 200, array( 'key' => "bad key\n" ) ), array( 0, null ) ) as $answer ) {
			$flow   = $this->flow( ...$answer );
			$q      = $this->begin( $flow );
			$result = $flow->finish( array( 'state' => $q['state'], 'code' => 'abc' ), 7, time() );
			$this->assertSame( array( 'error' => 'key', 'id' => $this->c->id ), $result );
		}
		$this->assertSame( 'sk-or-v1-old-key', $this->key() );
	}

	public function test_only_connections_of_openrouter_that_still_exist(): void {
		$other = new Connection( 'openai-1', 'openai', 'OpenAI' );
		$this->assertSame( array( 'error' => 'connection' ), $this->flow()->begin( $other, 7 ) );
		$flow = $this->flow();
		$q    = $this->begin( $flow );
		Repository::delete( $this->c->id );
		$this->assertSame( 'connection', $flow->finish( array( 'state' => $q['state'], 'code' => 'abc' ), 7, time() )['error'] );
		$this->assertSame( array(), Repository::all() );
	}
}

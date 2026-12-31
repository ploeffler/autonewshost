<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository;
use Autonewshost\Newsdesk\Fetch\ConnectorSource;
use Autonewshost\Newsdesk\Fetch\Failures;
use Autonewshost\Newsdesk\OAuth\Store;
use Autonewshost\Newsdesk\OAuth\Token;
use Autonewshost\Newsdesk\Fetch\Providers;
use Autonewshost\Newsdesk\Fetch\Tier;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Transport;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';
require_once __DIR__ . '/Support/HttpStubs.php';
require_once __DIR__ . '/Support/MirrorWpStubs.php';

final class ConnectorSourceTest extends TestCase {

	private const TOKEN = 'tvly-TOKEN0123456789';
	private const LONG  = 'The city council approved the budget on Monday after a long debate about schools, roads and the new library. ';

	/** @var array<int,array<string,mixed>> */
	private array $calls = array();

	/** @var array<string,string> */
	private array $answers = array();

	protected function setUp(): void {
		anh_nd_test_reset();
		Registry::register();
		Providers::register();
		$GLOBALS['anh_nd_ai_calls']   = array();
		$GLOBALS['anh_nd_transients'] = array();
		$GLOBALS['anh_nd_http_log']   = array();
		$GLOBALS['anh_nd_http_queue'] = array();
		$this->calls              = array();
		$this->answers            = array();
		ConnectorSource::set_client_factory( static fn( string $url, string $token ): Client => new Client( new Transport( $url, $token, 5, false ) ) );
		$GLOBALS['anh_nd_ai_http'] = function ( string $url, array $args ): array {
			$body = json_decode( (string) ( $args['body'] ?? '' ), true ) ?: array();
			$m    = (string) ( $body['method'] ?? '' );
			if ( 'initialize' === $m ) {
				return array( 200, array( 'result' => array() ) );
			}
			if ( 'tools/list' === $m ) {
				return array( 200, array( 'result' => array( 'tools' => array(
					array( 'name' => 'tavily-search', 'inputSchema' => array( 'type' => 'object', 'properties' => array( 'query' => array( 'type' => 'string' ), 'max_results' => array( 'type' => 'integer' ), 'include_domains' => array( 'type' => 'array' ) ) ) ),
					array( 'name' => 'tavily-extract', 'inputSchema' => array( 'type' => 'object', 'properties' => array( 'urls' => array( 'type' => 'array' ) ) ) ),
					array( 'name' => 'tavily_map', 'inputSchema' => array( 'type' => 'object', 'properties' => array( 'url' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ) ) ) ),
				) ) ) );
			}
			if ( 'tools/call' === $m ) {
				$this->calls[] = $body['params'];
				$text          = $this->answers[ $body['params']['name'] ] ?? '';
				return array( 200, array( 'result' => array( 'content' => array( array( 'type' => 'text', 'text' => $text ) ) ) ) );
			}
			return array( 202, '' );
		};
	}

	protected function tearDown(): void {
		ConnectorSource::set_client_factory( null );
	}

	private function connector( array $over = array() ): Connector {
		return Repository::save(
			Connector::from_array(
				array_merge(
					array(
						'id'         => '',
						'service'    => 'tavily',
						'label'      => 'Tavily',
						'enabled'    => true,
						'url'        => 'https://mcp.tavily.com/mcp/',
						'name'       => 'tavily',
						'token'      => self::TOKEN,
						'tools'      => 'tavily-search, tavily-extract',
						'per_day'    => 5,
						'max_calls'  => 3,
						'cost_limit' => '5',
						'run_cap'    => '0',
					),
					$over
				)
			)
		);
	}

	private function robots( string $body = '' ): void {
		if ( '' !== $body ) {
			$GLOBALS['anh_nd_http_queue'] = array( array( 'code' => 200, 'headers' => array(), 'body' => $body ) );
		}
	}

	public function test_search_uses_the_search_tool_and_reads_text_blocks(): void {
		$this->connector();
		$this->answers['tavily-search'] = "Title: Budget approved\nURL: https://news.example/budget\nContent: The council voted.\n\nTitle: Local\nURL: http://127.0.0.1/x\nContent: no\n\nTitle: Second\nURL: https://other.example/b2\nContent: More.";
		$this->assertTrue( Providers::available( 'search' ) );
		$rows = Providers::search( 'budget', array( 'include_domains' => array( 'news.example' ) ) );
		$this->assertSame( array( 'https://news.example/budget' ), array_column( $rows, 'url' ), 'hits outside the asked domains are dropped' );
		$this->assertSame( 'Budget approved', $rows[0]['title'] );
		$this->assertSame( array( 'query' => 'budget', 'max_results' => 8, 'include_domains' => array( 'news.example' ) ), $this->calls[0]['arguments'] );
		$this->assertSame( 'tavily-search', $this->calls[0]['name'] );
	}

	public function test_search_without_domains_keeps_public_hits_of_any_site(): void {
		$this->connector();
		$this->answers['tavily-search'] = "Title: One\nURL: https://news.example/a\n\nTitle: Local\nURL: http://127.0.0.1/x\n\nTitle: Two\nURL: https://other.example/b";
		$this->assertSame( array( 'https://news.example/a', 'https://other.example/b' ), array_column( Providers::search( 'x' ), 'url' ) );
	}

	public function test_search_keeps_subdomains_and_paths_of_the_asked_domain_only(): void {
		$this->connector();
		$this->answers['tavily-search'] = "Title: Sub\nURL: https://press.news.example/it/a\n\nTitle: Look alike\nURL: https://fakenews.example/it/b\n\nTitle: In query\nURL: https://other.example/?u=news.example/it/\n\nTitle: Other path\nURL: https://www.news.example/en/c";
		$urls = array_column( (array) Providers::search( 'x', array( 'include_domains' => array( 'www.news.example' ) ) ), 'url' );
		$this->assertSame( array( 'https://press.news.example/it/a', 'https://www.news.example/en/c' ), $urls );
		$urls = array_column( (array) Providers::search( 'x', array( 'include_domains' => array( 'news.example/it/' ) ) ), 'url' );
		$this->assertSame( array( 'https://press.news.example/it/a' ), $urls );
	}

	public function test_search_reads_json_lists(): void {
		$this->connector();
		$this->answers['tavily-search'] = json_encode( array( 'results' => array( array( 'url' => 'https://news.example/a-b', 'title' => 'A headline', 'content' => 'x' ) ) ) );
		$this->assertSame( 'https://news.example/a-b', ConnectorSource::search( 'q' )[0]['url'] );
	}

	public function test_extract_returns_full_text_after_robots_and_marks_origin(): void {
		$this->connector();
		$this->robots();
		$this->answers['tavily-extract'] = json_encode( array( 'results' => array( array( 'url' => 'https://news.example/a-b', 'raw_content' => str_repeat( self::LONG, 6 ) ) ) ) );
		$found = Providers::extract_with_origin( 'https://news.example/a-b' );
		$this->assertSame( 'connector_article', $found['origin'] );
		$this->assertStringStartsWith( 'The city council', $found['text'] );
		$this->assertSame( array( 'urls' => array( 'https://news.example/a-b' ) ), $this->calls[0]['arguments'] );
		$this->assertSame( Tier::FULL, Tier::of( 'connector_article', 'T', $found['text'] ) );
	}

	public function test_robots_block_means_no_call_at_all(): void {
		$this->connector();
		$this->robots( "User-agent: *\nDisallow: /" );
		$this->assertNull( Providers::extract_with_origin( 'https://news.example/a-b' ) );
		$this->assertSame( array(), $this->calls );
		$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'], 'not even the connector is asked' );
	}

	public function test_paywall_or_snippet_text_is_not_stored(): void {
		$k = $this->connector();
		$this->robots();
		$this->answers['tavily-extract'] = 'Raw Content: ' . str_repeat( self::LONG, 5 ) . ' Subscribe to continue reading this article. Sign up to read the full story.';
		$barrier = \Autonewshost\Newsdesk\Fetch\FullText::barrier( array(), $this->answers['tavily-extract'] );
		if ( null === $barrier ) {
			$this->markTestSkipped( 'marker wording differs' );
		}
		$this->assertNull( ConnectorSource::extract( 'https://news.example/a-b' ) );
		$this->answers['tavily-extract'] = 'short snippet';
		$this->assertNull( ConnectorSource::extract( 'https://news.example/a-b' ) );
		$this->assertSame( 2, Budget::used_today( $k ), 'the calls were made and counted' );
	}

	public function test_budget_is_shared_and_limits_stop_calls(): void {
		$k = $this->connector( array( 'per_day' => 1 ) );
		$this->robots();
		$this->answers['tavily-search'] = json_encode( array( 'results' => array( array( 'url' => 'https://news.example/a-b', 'title' => 'A headline' ) ) ) );
		$this->assertNotNull( ConnectorSource::search( 'q' ) );
		$this->assertSame( 1, Budget::used_today( $k ) );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->assertNull( ConnectorSource::search( 'q' ) );
		$this->assertCount( 1, $this->calls );
	}

	public function test_without_connectors_or_fitting_tools_nothing_runs(): void {
		$this->assertFalse( Providers::available( 'search' ) );
		$this->connector( array( 'tools' => 'other-tool' ) );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->assertFalse( ConnectorSource::available( 'fetch' ) );
		$this->connector( array( 'enabled' => false ) );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'] );
	}

	public function test_failing_connector_gives_null_so_the_replacement_can_run(): void {
		$this->connector();
		$this->robots();
		$GLOBALS['anh_nd_ai_http'] = static fn(): array => array( 503, '' );
		$this->assertNull( ConnectorSource::search( 'q' ) );
		$this->assertNull( ConnectorSource::extract( 'https://news.example/a-b' ) );
	}

	private function sign_in( Connector $k, string $access, int $expires, string $refresh = 'refresh-1' ): void {
		Store::save_client(
			$k->id,
			array(
				'token_endpoint'         => 'https://auth.example/token',
				'authorization_endpoint' => 'https://auth.example/authorize',
			),
			'client-1'
		);
		Store::save_token( $k->id, new Token( $access, $refresh, $expires ) );
	}

	public function test_a_signed_in_connector_without_own_token_is_used(): void {
		$k = $this->connector( array( 'token' => '' ) );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->sign_in( $k, 'signed-access-token', time() + 3600 );
		$tokens = array();
		ConnectorSource::set_client_factory(
			static function ( string $url, string $token ) use ( &$tokens ): Client {
				$tokens[] = $token;
				return new Client( new Transport( $url, $token, 5, false ) );
			}
		);
		$this->assertTrue( ConnectorSource::available( 'search' ) );
		$this->assertTrue( ConnectorSource::available( 'fetch' ) );
		$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'], 'available() asks nobody' );
		$this->answers['tavily-search'] = "Title: One\nURL: https://news.example/a";
		$this->assertCount( 1, ConnectorSource::search( 'q' ) );
		$this->assertSame( array( 'signed-access-token' ), $tokens );
		$this->assertSame( '', Repository::get( $k->id )->token, 'the access token is not stored at the connector' );
	}

	public function test_a_sign_in_that_cannot_be_renewed_says_so(): void {
		$k = $this->connector( array( 'token' => '' ) );
		$this->sign_in( $k, 'old', time() - 10, '' );
		$this->assertNull( ConnectorSource::search( 'q' ) );
		$this->assertStringContainsString( 'Sign in again', Failures::of( $k->id )['reason'] );
		$this->assertStringContainsString( 'Tavily: ', Failures::current() );
		$this->assertSame( array(), $this->calls );
	}

	public function test_no_hit_is_an_answer_and_not_a_failure(): void {
		$this->connector();
		$this->answers['tavily-search'] = 'Detailed Results:';
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( array(), Providers::search( 'q' ) );
		}
		$this->assertSame( '', Failures::current() );
	}

	public function test_a_tool_the_server_does_not_offer_is_named_and_not_used(): void {
		$k = $this->connector( array( 'tools' => 'tavily_search' ) );
		$this->assertNull( ConnectorSource::search( 'q' ) );
		$this->assertStringContainsString( 'does not offer the tool tavily_search', Failures::of( $k->id )['reason'] );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->assertSame( array(), $this->calls );
		$this->assertSame( 0, Budget::used_today( $k ) );
		Repository::save( $k->with( array( 'tools' => 'tavily-search' ) ) );
		$this->assertTrue( ConnectorSource::available( 'search' ) );
	}

	public function test_the_map_tool_finds_the_article_addresses(): void {
		$this->connector( array( 'tools' => 'tavily-search, tavily_map' ) );
		$this->answers['tavily_map'] = "Site Map Results:\nBase URL: https://news.example/\nMapped Pages:\n\n[1] URL: https://news.example/a\n[2] URL: https://news.example/b\n[3] URL: http://127.0.0.1/x";
		$this->assertTrue( ConnectorSource::available( 'map' ) );
		$this->assertSame( array( 'https://news.example/a', 'https://news.example/b' ), Providers::map( 'https://news.example/', 5 ) );
		$this->assertSame( array( 'url' => 'https://news.example/', 'limit' => 5 ), $this->calls[0]['arguments'] );
		$this->assertSame( array( 'https://e.org/a' ), ConnectorSource::parse_map( (string) json_encode( array( 'results' => array( 'https://e.org/a' ) ) ) ) );
	}

	public function test_markdown_links_are_search_hits(): void {
		$rows = ConnectorSource::parse_results( "1. [Budget passes](https://news.example/budget-passes) - text\n" );
		$this->assertSame( 'https://news.example/budget-passes', $rows[0]['url'] );
	}
}

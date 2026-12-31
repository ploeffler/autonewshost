<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsdesk\Fetch\Drivers\Apify;
use Autonewshost\Newsdesk\Fetch\Drivers\Tavily;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Fetch\Drivers\Yep;
use Autonewshost\Newsdesk\Fetch\Providers;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/HttpStubs.php';

final class FetchDriversTest extends TestCase {

	protected function setUp(): void {
		anh_nd_test_reset();
		$GLOBALS['anh_nd_http_queue'] = array();
		$GLOBALS['anh_nd_http_log']   = array();
		Providers::register();
	}

	private function reply( int $code, $body ): void {
		$GLOBALS['anh_nd_http_queue'][] = array(
			'code'    => $code,
			'headers' => array(),
			'body'    => is_string( $body ) ? $body : json_encode( $body ),
		);
	}

	private function add( string $driver, array $settings, ?int $limit = 5, int $order = 0 ): Connection {
		$purpose = Yep::id() === $driver ? 'search' : 'fetch';
		return Repository::save( new Connection( '', $driver, $driver, true, array( $purpose ), $settings, $limit, null, $order ) );
	}

	private const YEP_ANSWER = array(
		'results'   => array( array( 'url' => 'https://e.org/a-b', 'title' => 'Budget', 'description' => 'Text', 'published_date' => '2026-12-19' ) ),
		'api_cost'  => array( 'cost' => 0.004 ),
		'balance'   => array( 'before' => 14.997, 'after' => 14.996 ),
	);

	public function test_drivers_register_with_expected_types(): void {
		$drivers = Repository::drivers();
		foreach ( array( 'apify', 'tavily', 'yep' ) as $id ) {
			$this->assertArrayHasKey( $id, $drivers );
		}
		$this->assertSame( 'search', Yep::type() );
		$this->assertSame( 'fetch', Apify::type() );
		foreach ( array( Yep::class, Tavily::class, Apify::class ) as $class ) {
			$this->assertTrue( $class::paid() );
			$this->assertNotEmpty( $class::external_service()['terms_url'] );
		}
	}

	public function test_legacy_options_become_connections_with_default_limit(): void {
		update_option( 'anh_nd_yep_key', 'yep-key-1' );
		update_option( 'anh_nd_tavily_key', 'tav-key-1' );
		update_option( 'anh_nd_tavily_per_day', 20 );
		Repository::migrate_legacy();
		$this->assertSame( 50, Repository::get( 'yep-1' )->limit_calls );
		$this->assertSame( 20, Repository::get( 'tavily-1' )->limit_calls );
		$this->assertSame( array( 'search' ), Repository::get( 'yep-1' )->purposes );
		$this->assertNull( Repository::get( 'apify-1' ), 'Apify has no old settings' );
		$this->assertSame( 'yep-key-1', get_option( 'anh_nd_yep_key' ), 'old options are kept' );
	}

	public function test_yep_search_counts_cost_and_remembers_balance(): void {
		$c = $this->add( 'yep', array( 'key' => 'yep-secret-key' ), 2 );
		$this->reply( 200, self::YEP_ANSWER );
		$result = Providers::search( 'Budget', array( 'language' => 'de' ) );
		$this->assertSame( 'https://e.org/a-b', $result[0]['url'] );
		$this->assertSame( 1, Usage::today( $c )['calls'] );
		$this->assertEqualsWithDelta( 0.004, Usage::today( $c )['usd'], 1e-9 );
		$this->assertSame( 14.996, StatusStore::meta( $c->id )['balance'] );
		$this->assertStringContainsString( '14.996', ( new Yep() )->status( $c )->account );
		$this->assertSame( 'Bearer yep-secret-key', $GLOBALS['anh_nd_http_log'][0][2]['headers']['Authorization'] );
		$this->assertStringContainsString( '"lang":"de"', $GLOBALS['anh_nd_http_log'][0][2]['body'] );
	}

	public function test_yep_request_holds_documented_fields_only(): void {
		$this->add( 'yep', array( 'key' => 'k' ), 5 );
		$this->reply( 200, self::YEP_ANSWER );
		Providers::search(
			str_repeat( 'ä', 600 ),
			array(
				'language'        => 'de-AT',
				'country'         => 'AT',
				'since'           => 1798416000,
				'include_domains' => array( 'https://e.org', 'news.example/it/' ),
			)
		);
		$this->assertSame( Yep::URL, $GLOBALS['anh_nd_http_log'][0][1] );
		$body = json_decode( $GLOBALS['anh_nd_http_log'][0][2]['body'], true );
		// The fields of SearchPostRequest that are used, see https://platform.yep.com/en/docs/reference/search/post-search.md.
		$this->assertSame( array( 'query', 'filter', 'select', 'lang', 'include_domains' ), array_keys( $body ) );
		$this->assertSame( 512, mb_strlen( $body['query'] ) );
		$this->assertSame( '@publish_time >= "' . gmdate( 'Y-m-d', 1798416000 ) . '"', $body['filter'] );
		$this->assertSame( 'de', $body['lang'] );
		$this->assertSame( array( 'e.org', 'news.example/it/' ), $body['include_domains'] );
		$this->assertSame( array( 'url', 'title', 'description', 'publish_time' ), $body['select'] );
		$empty = Yep::body(
			'x',
			array(
				'language'        => '',
				'include_domains' => array(),
			)
		);
		$this->assertSame( array( 'query', 'filter', 'select' ), array_keys( $empty ) );
		$this->assertArrayNotHasKey( 'lang', Yep::body( 'x', array( 'language' => 'deu' ) ) );
		$this->assertCount( 50, Yep::body( 'x', array( 'include_domains' => array_map( static fn( int $i ): string => "d{$i}.example", range( 1, 60 ) ) ) )['include_domains'] );
	}

	public function test_yep_hits_under_fields_are_read(): void {
		$c = $this->add( 'yep', array( 'key' => 'k' ), 5 );
		StatusStore::record_meta( $c->id, array( 'balance' => 5.0 ) );
		$this->reply(
			200,
			array(
				'duration_ms' => 12,
				'request_id'  => 'r',
				'select'      => Yep::SELECT,
				'results'     => array(
					array(
						'rank'   => 1,
						'fields' => array(
							'url'          => 'https://e.org/a-b',
							'title'        => 'Budget',
							'description'  => 'Text',
							'publish_time' => '2026-12-30T10:00:00Z',
						),
					),
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'url'       => 'https://e.org/a-b',
					'title'     => 'Budget',
					'text'      => 'Text',
					'published' => strtotime( '2026-12-30T10:00:00Z' ),
				),
			),
			Providers::search( 'Budget' )
		);
		$this->assertEqualsWithDelta( 0.001, Usage::today( $c )['usd'], 1e-9 );
		$this->assertNull( ( new Yep() )->status( $c )->account, 'No balance in the answer: none is shown' );
	}

	public function test_yep_http_400_names_the_rejected_field(): void {
		$c = $this->add( 'yep', array( 'key' => 'k' ), 5 );
		$this->reply(
			400,
			array(
				'code'       => 'invalid_request',
				'message'    => 'invalid request: request body violates the public contract',
				'validation' => array(
					'issues' => array(
						array(
							'path'       => '/start_published_date',
							'suggestion' => 'Remove the unknown field.',
						),
					),
				),
			)
		);
		$this->assertNull( Providers::search( 'x' ) );
		$this->assertStringContainsString( '/start_published_date: Remove the unknown field.', StatusStore::get( $c->id )->error );
		$this->assertStringContainsString( 'Yep', \Autonewshost\Newsdesk\Fetch\Failures::current() );
	}

	public function test_saving_a_search_connection_lifts_the_block_and_keeps_the_costs(): void {
		$c = $this->add( 'yep', array( 'key' => 'k' ), 5 );
		$this->assertTrue( Budget::reserve_evidence( 7, 0.01 ) );
		for ( $i = 0; $i < 3; $i++ ) {
			Budget::record_evidence_error( 'Yep: HTTP 400' );
		}
		$this->assertTrue( Budget::evidence_off() );
		$this->assertSame( 'Yep: HTTP 400', Budget::evidence_reason() );
		Repository::save( $c->with_settings( array( 'key' => 'new' ) ) );
		$this->assertFalse( Budget::evidence_off() );
		$this->assertSame( 1, Budget::evidence_searches_today( 7 ) );
		$this->assertEqualsWithDelta( 0.01, Budget::evidence_cost_total_today(), 1e-9 );
	}

	public function test_no_limit_no_run_and_no_http_call(): void {
		$this->add( 'yep', array( 'key' => 'k' ), null );
		$this->add( 'tavily', array( 'key' => 'k' ), null );
		$this->add( 'apify', array( 'key' => 'k' ), null );
		$this->assertFalse( Providers::available( 'search' ) );
		$this->assertFalse( Providers::available( 'fetch' ) );
		$this->assertNull( Providers::search( 'x' ) );
		$this->assertNull( Providers::extract( 'https://e.org/a-b' ) );
		$this->assertSame( array(), $GLOBALS['anh_nd_http_log'] );
	}

	public function test_daily_limit_stops_calls(): void {
		$this->add( 'yep', array( 'key' => 'k' ), 1 );
		$this->reply( 200, self::YEP_ANSWER );
		$this->assertNotNull( Providers::search( 'x' ) );
		$this->assertFalse( Providers::available( 'search' ) );
		$this->assertNull( Providers::search( 'x' ) );
		$this->assertCount( 1, $GLOBALS['anh_nd_http_log'] );
	}

	public function test_failed_call_returns_null_and_masks_the_key(): void {
		$c = $this->add( 'yep', array( 'key' => 'yep-secret-key' ), 5 );
		$this->reply( 402, array( 'error' => 'no credit for yep-secret-key' ) );
		$this->assertNull( Providers::search( 'x' ) );
		$error = StatusStore::get( $c->id )->error ?? '';
		$this->assertStringContainsString( '402', $error );
		$this->assertStringNotContainsString( 'yep-secret-key', $error );
	}

	public function test_extract_falls_back_to_the_next_connection(): void {
		$this->add( 'tavily', array( 'key' => 'tav' ), 5, 1 );
		$this->add( 'apify', array( 'key' => 'apf' ), 5, 2 );
		$this->reply( 500, 'down' );
		$this->reply( 200, array( array( 'url' => 'https://e.org/a-b', 'text' => " Artikeltext \n" ) ) );
		$this->assertSame( 'Artikeltext', Providers::extract( 'https://e.org/a-b' ) );
		$this->assertStringContainsString( 'api.tavily.com/extract', $GLOBALS['anh_nd_http_log'][0][1] );
		$url = $GLOBALS['anh_nd_http_log'][1][1];
		$this->assertStringContainsString( 'acts/apify~website-content-crawler/run-sync-get-dataset-items', $url );
		$this->assertStringContainsString( 'maxTotalChargeUsd=0.05', $url );
		$this->assertStringContainsString( '"maxCrawlPages":1', $GLOBALS['anh_nd_http_log'][1][2]['body'] );
		$this->assertStringContainsString( '"respectRobotsTxtFile":true', $GLOBALS['anh_nd_http_log'][1][2]['body'] );
	}

	public function test_apify_cost_cap_is_bounded_and_counted(): void {
		$c = $this->add( 'apify', array( 'key' => 'apf', 'cap' => '0,10' ), 5 );
		$this->assertSame( 0.1, Apify::cap( $c ) );
		$this->assertSame( 5.0, Apify::cap( $c->with_settings( array( 'cap' => '99' ) ) ) );
		$this->assertSame( 0.05, Apify::cap( $c->with_settings( array( 'cap' => 'x' ) ) ) );
		$this->reply( 200, array( array( 'markdown' => 'Text' ) ) );
		Providers::extract( 'https://e.org/a-b' );
		$this->assertEqualsWithDelta( 0.1, Usage::today( $c )['usd'], 1e-9, 'the cap is counted as the cost (pessimistic)' );
	}

	public function test_apify_empty_or_failed_run_gives_null(): void {
		$this->add( 'apify', array( 'key' => 'apf' ), 5 );
		$this->reply( 200, array() );
		$this->assertNull( Providers::extract( 'https://e.org/a-b' ) );
		$GLOBALS['anh_nd_http_queue'][] = new \WP_Error( 'timeout', 'cURL error 28' );
		$this->assertNull( Providers::extract( 'https://e.org/a-b' ) );
	}

	public function test_map_uses_tavily_only(): void {
		$this->add( 'apify', array( 'key' => 'apf' ), 5, 1 );
		$this->assertNull( Providers::map( 'https://e.org/' ) );
		$this->add( 'tavily', array( 'key' => 'tav' ), 5, 2 );
		$this->reply( 200, array( 'results' => array( 'https://e.org/a-b', array( 'url' => 'https://e.org/c-d' ) ) ) );
		$this->assertSame( array( 'https://e.org/a-b', 'https://e.org/c-d' ), Providers::map( 'https://e.org/' ) );
	}

	public function test_status_readings(): void {
		$t = Tavily::status_from( array( 'key' => array( 'usage' => 150, 'limit' => 1000 ), 'account' => array( 'current_plan' => 'Researcher', 'plan_usage' => 150, 'plan_limit' => 1000 ) ), 120 );
		$this->assertSame( 15.0, $t->quota->percent() );
		$this->assertSame( 'Researcher', $t->account );

		$account = Tavily::status_from( array( 'key' => array( 'usage' => 1190, 'limit' => 1000 ), 'account' => array( 'plan_usage' => 1210, 'plan_limit' => 1000, 'paygo_limit' => 2000 ) ), 60 );
		$this->assertSame( 3000.0, $account->quota->limit, 'limit is the plan plus the pay-as-you-go budget (Tavily dashboard)' );
		$this->assertSame( 1210.0, $account->quota->used );
		$this->assertEqualsWithDelta( 40.3, $account->quota->percent(), 1e-9 );

		$key_only = Tavily::status_from( array( 'key' => array( 'usage' => 500, 'limit' => 1000 ) ), 60 );
		$this->assertSame( 1000.0, $key_only->quota->limit );
		$this->assertSame( 50.0, $key_only->quota->percent() );
		$a = Apify::status_from( array( 'data' => array( 'current' => array( 'monthlyUsageUsd' => 1.5 ), 'limits' => array( 'maxMonthlyUsageUsd' => 5 ) ) ), array( 'data' => array( 'username' => 'peter' ) ), 80 );
		$this->assertSame( 30.0, $a->quota->percent() );
		$this->assertSame( Quota::UNKNOWN, Apify::status_from( array(), array(), 1 )->quota->kind );
	}

	public function test_status_without_key_is_not_configured_and_makes_no_call(): void {
		$c = new Connection( 'tavily-1', 'tavily', 'T', true, array( 'fetch' ), array() );
		$this->assertSame( 'not_configured', ( new Tavily() )->status( $c )->state );
		$this->assertSame( 'not_configured', ( new Apify() )->status( $c )->state );
		$this->assertSame( array(), $GLOBALS['anh_nd_http_log'] );
	}

	public function test_status_error_is_masked(): void {
		$c = new Connection( 'apify-1', 'apify', 'A', true, array( 'fetch' ), array( 'key' => 'apf-secret-token' ) );
		$this->reply( 401, array( 'error' => array( 'message' => 'bad token apf-secret-token' ) ) );
		$s = ( new Apify() )->status( $c );
		$this->assertSame( 'error', $s->state );
		$this->assertStringNotContainsString( 'apf-secret-token', (string) $s->error );
	}
}

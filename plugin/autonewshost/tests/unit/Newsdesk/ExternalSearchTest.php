<?php
use Autonewshost\Newsdesk\Check\ExternalSearch;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Connectors\Budget;
use PHPUnit\Framework\TestCase;

final class ExternalSearchTest extends TestCase {

	private const ARTICLE  = 17;
	private const NEWSROOM = 7;

	private array $searches = array();
	private array $fetches  = array();
	private array $robots   = array();

	protected function setUp(): void {
		$this->reset_harness();
	}

	private function reset_harness(): void {
		anh_nd_test_reset();
		ExternalSearch::reset_services();
		$this->searches = array();
		$this->fetches  = array();
		$this->robots   = array();
	}

	protected function tearDown(): void {
		ExternalSearch::reset_services();
	}

	private function services( $hits = array(), ?string $text = null, bool $robots = true ): void {
		ExternalSearch::set_services(
			array(
				'search' => function ( string $query, array $options ) use ( $hits ) {
					$this->searches[] = array( $query, $options );
					return $hits;
				},
				'fetch'  => function ( string $url ) use ( $text ) {
					$this->fetches[] = $url;
					return $text;
				},
				'robots' => function ( string $url ) use ( $robots ) {
					$this->robots[] = $url;
					return $robots;
				},
			)
		);
	}

	private static function article_text( string $sentence = 'Der Zug entgleiste am Bahnhof.' ): string {
		return str_repeat( 'Die Feuerwehr rückte mit mehreren Fahrzeugen an und sperrte die Straße für zwei Stunden. ', 6 ) . $sentence;
	}

	private static function hit( string $url = 'https://news.example/artikel', string $quote = 'Der Zug entgleiste am Bahnhof.', int $published = 1700000000 ): array {
		return array(
			'url'       => $url,
			'title'     => 'Zug entgleist',
			'text'      => $quote,
			'published' => $published,
		);
	}

	public function test_empty_claim_does_not_search(): void {
		$this->services();
		$result = ExternalSearch::find( self::ARTICLE, '   ' );

		$this->assertSame( ExternalSearch::NONE, $result['status'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 0, Budget::evidence_searches_today( self::ARTICLE ) );
	}

	public function test_missing_article_returns_the_article_code_without_a_request(): void {
		$this->services();
		$result = ExternalSearch::find( 0, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( 'article', $result['status'] );
		$this->assertSame( 'article', $result['block'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
	}

	public function test_without_a_usable_connection_the_search_is_unavailable(): void {
		ExternalSearch::set_services( array( 'robots' => static fn( string $url ): bool => true ) );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( ExternalSearch::UNAVAILABLE, $result['status'] );
		$this->assertSame( '', $result['block'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
	}

	public function test_exhausted_daily_limit_falls_back_without_a_search(): void {
		Budget::set_evidence_limit( 1, '' );
		Budget::reserve_evidence( self::ARTICLE );
		$this->services( array( self::hit() ), self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( Budget::BLOCK_STORY_SEARCHES, $result['status'] );
		$this->assertSame( Budget::BLOCK_STORY_SEARCHES, $result['block'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 1, Budget::evidence_searches_today( self::ARTICLE ), 'the blocked search counts nothing' );
	}

	public function test_cost_cap_falls_back_without_a_search(): void {
		Budget::set_evidence_limit( 0, '0.01' );
		$this->services( array( self::hit() ), self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( Budget::BLOCK_STORY_COST, $result['status'] );
		$this->assertSame( Budget::BLOCK_STORY_COST, $result['block'] );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 0, Budget::evidence_searches_today( self::ARTICLE ) );
	}

	public function test_default_daily_cost_cap_is_one_euro(): void {
		$this->assertSame( '1.00', Budget::evidence_daily_limit()['cost'] );
		$this->assertEqualsWithDelta( Currency::to_usd( 1.0, 'EUR', Currency::rate( 'EUR' ) ), Budget::evidence_daily_cost_limit_usd(), 0.000001 );
		$this->assertSame( 0.0, Budget::evidence_cost_total_today() );
	}

	public function test_exhausted_daily_cost_cap_falls_back_without_a_search(): void {
		Budget::set_evidence_limit( 0, '' );
		Budget::set_evidence_daily_limit( '0.001' );
		$this->services( array( self::hit() ), self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( Budget::BLOCK_SITE_COST, $result['status'] );
		$this->assertSame( Budget::BLOCK_SITE_COST, $result['block'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 0, Budget::evidence_searches_today( self::ARTICLE ) );
		$this->assertSame( 0.0, Budget::evidence_cost_total_today() );
	}

	public function test_daily_cost_cap_accumulates_across_articles(): void {
		Budget::set_evidence_limit( 0, '' );
		Budget::set_evidence_daily_limit( '0.01' );
		$cap = Budget::evidence_daily_cost_limit_usd();

		$this->assertTrue( Budget::reserve_evidence( 1, $cap ) );
		Budget::commit_evidence( 1, $cap, $cap );
		$this->assertEqualsWithDelta( $cap, Budget::evidence_cost_total_today(), 0.000001 );
		$this->assertSame( Budget::BLOCK_SITE_COST, Budget::evidence_block( 2 ) );
		$this->assertFalse( Budget::reserve_evidence( 2, 0.001 ), 'the daily cap is used up for every article' );
	}

	public function test_repeated_failures_switch_the_search_off_for_the_day(): void {
		Budget::record_evidence_error();
		Budget::record_evidence_error();
		Budget::record_evidence_error();
		$this->services( array( self::hit() ), self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( 'errors', $result['status'] );
		$this->assertSame( 'errors', $result['block'] );
		$this->assertFalse( $result['searched'] );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 3, Budget::evidence_errors() );
	}

	public function test_a_hit_with_its_whole_text_is_a_candidate(): void {
		$this->services( array( self::hit() ), self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Zug entgleist Bahnhof', array( 'language' => 'de', 'limit' => 3 ) );

		$this->assertSame( ExternalSearch::FOUND, $result['status'] );
		$this->assertTrue( $result['searched'] );
		$this->assertSame( 1, $result['hits'] );
		$this->assertSame( 1, $result['fetches'] );
		$this->assertSame(
			array(
				array(
					'url'       => 'https://news.example/artikel',
					'title'     => 'Zug entgleist',
					'text'      => self::article_text(),
					'published' => 1700000000,
				),
			),
			$result['candidates']
		);
		$this->assertSame( 'Zug entgleist Bahnhof', $this->searches[0][0] );
		$this->assertArrayNotHasKey( 'limit', $this->searches[0][1] );
		$this->assertSame( 'de', $this->searches[0][1]['language'] );
		$this->assertSame( array( 'https://news.example/artikel' ), $this->fetches );
		$this->assertSame( 1, Budget::evidence_searches_today( self::ARTICLE ) );
		$this->assertEqualsWithDelta( $result['cost'], Budget::evidence_cost_today( self::ARTICLE ), 0.000001 );
		$this->assertGreaterThan( 0, Budget::evidence_cost_total_today() );
	}

	public function test_skipped_hits_are_not_fetched_and_do_not_use_up_the_limit(): void {
		$hits = array(
			self::hit( 'https://skip.example/1' ),
			self::hit( 'https://news.example/2' ),
		);
		$this->services( $hits, self::article_text() );

		$result = ExternalSearch::find(
			self::ARTICLE,
			'Zug',
			array(
				'limit' => 1,
				'skip'  => static fn( string $url ): string => str_contains( $url, 'skip' ) ? 'same_medium' : '',
			)
		);

		$this->assertSame( array( 'https://news.example/2' ), $this->fetches );
		$this->assertSame( 'same_medium', $result['protocol'][0]['result'] );
		$this->assertCount( 1, $result['candidates'] );
	}

	public function test_robots_block_stops_before_the_fetch(): void {
		$this->services( array( self::hit() ), self::article_text(), false );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( ExternalSearch::NONE, $result['status'] );
		$this->assertTrue( $result['searched'] );
		$this->assertSame( 'robots', $result['protocol'][0]['result'] );
		$this->assertSame( array(), $this->fetches );
		$this->assertSame( array(), $result['candidates'] );
	}

	public function test_private_or_invalid_address_is_skipped_before_robots(): void {
		foreach ( array( 'http://127.0.0.1/artikel', 'javascript:alert(1)' ) as $url ) {
			$this->reset_harness();
			$this->services( array( self::hit( $url ) ), self::article_text() );

			$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

			$this->assertSame( ExternalSearch::NONE, $result['status'] );
			$this->assertSame( 'address', $result['protocol'][0]['result'], $url );
			$this->assertSame( array(), $this->robots, $url );
			$this->assertSame( array(), $this->fetches, $url );
		}
	}

	public function test_text_guards_yield_no_finding(): void {
		$cases = array(
			'no_text'          => array( null, 'no_text' ),
			'short'            => array( str_repeat( 'x', ExternalSearch::MIN_CHARS - 1 ), 'short' ),
			'paywall'          => array( self::article_text( 'Jetzt abonnieren und weiterlesen.' ), 'paywall' ),
			'consent_or_login' => array( self::article_text( 'Bitte stimmen Sie der Einwilligung zu.' ), 'consent_or_login' ),
		);
		$article = self::ARTICLE;

		foreach ( $cases as $label => $case ) {
			$this->reset_harness();
			++$article;
			$this->services( array( self::hit() ), $case[0] );

			$result = ExternalSearch::find( $article, 'Der Zug entgleiste am Bahnhof.' );

			$this->assertSame( ExternalSearch::NONE, $result['status'], $label );
			$this->assertTrue( $result['searched'], $label );
			$this->assertSame( $case[1], $result['protocol'][0]['result'], $label );
			$this->assertSame( array(), $result['candidates'], $label );
		}
	}

	public function test_failed_search_counts_an_error_and_returns_the_error_code(): void {
		$this->services( null, self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( ExternalSearch::FAILED, $result['status'] );
		$this->assertTrue( $result['searched'], 'a request went out and costs' );
		$this->assertSame( 0, $result['hits'] );
		$this->assertSame( array(), $this->fetches );
		$this->assertSame( 1, Budget::evidence_errors() );
	}

	public function test_at_most_three_texts_are_fetched(): void {
		$hits = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$hits[] = self::hit( 'https://news.example/' . $i );
		}
		$this->services( $hits, self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( 5, $result['hits'] );
		$this->assertCount( ExternalSearch::MAX_RESULTS, $result['candidates'] );
		$this->assertCount( ExternalSearch::MAX_RESULTS, $this->fetches );
		$this->assertSame( 'not_fetched', $result['protocol'][0]['result'] );
	}

	public function test_option_limit_lowers_the_number_of_hits(): void {
		$hits = array(
			self::hit( 'https://news.example/1' ),
			self::hit( 'https://news.example/2' ),
			self::hit( 'https://news.example/3' ),
		);
		$this->services( $hits, self::article_text() );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.', array( 'limit' => 2 ) );

		$this->assertSame( 3, $result['hits'] );
		$this->assertCount( 2, $result['candidates'] );
		$this->assertCount( 2, $this->fetches );
	}

	public function test_allowlist_skips_hits_from_other_domains(): void {
		Budget::set_evidence_domains( array( 'news.example' ) );
		$this->services(
			array(
				self::hit( 'https://news.example/artikel' ),
				self::hit( 'https://other.example/artikel' ),
			),
			self::article_text()
		);

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( ExternalSearch::FOUND, $result['status'] );
		$this->assertSame( array( 'https://news.example/artikel' ), $this->fetches );
		$this->assertSame( 'domain', $result['protocol'][0]['result'] );
		$this->assertSame( 'https://other.example/artikel', $result['protocol'][0]['url'] );
	}

	public function test_allowlist_accepts_subdomains_but_not_lookalikes(): void {
		Budget::set_evidence_domains( array( 'example.com' ) );
		$this->services(
			array(
				self::hit( 'https://news.example.com/artikel' ),
				self::hit( 'https://example.com.evil/artikel' ),
			),
			self::article_text()
		);

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( array( 'https://news.example.com/artikel' ), $this->fetches );
		$this->assertSame( 'domain', $result['protocol'][0]['result'] );
	}

	public function test_wildcard_allowlist_matches_subdomains_only(): void {
		Budget::set_evidence_domains( array( '*.example.org' ) );
		$this->services(
			array(
				self::hit( 'https://news.example.org/artikel' ),
				self::hit( 'https://example.org/artikel' ),
			),
			self::article_text()
		);

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( array( 'https://news.example.org/artikel' ), $this->fetches );
		$this->assertSame( 'domain', $result['protocol'][0]['result'] );
	}

	public function test_include_domains_of_the_search_limit_the_checked_hits(): void {
		$this->services(
			array(
				self::hit( 'https://news.example/artikel' ),
				self::hit( 'https://other.example/artikel' ),
			),
			self::article_text()
		);

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.', array( 'include_domains' => array( 'news.example' ) ) );

		$this->assertSame( array( 'https://news.example/artikel' ), $this->fetches );
		$this->assertSame( 'domain', $result['protocol'][0]['result'] );
		$this->assertSame( array( 'news.example' ), $this->searches[0][1]['include_domains'] );
	}

	public function test_allowlist_is_normalized_and_deduplicated(): void {
		Budget::set_evidence_domains( array( ' HTTPS://WWW.News.Example/path?x=1 ', 'news.example', '*.example.org', 'not a host!' ) );

		$this->assertSame( array( 'news.example', '*.example.org' ), Budget::evidence_domains() );

		Budget::set_evidence_domains( 'orf.at, kurier.at; salzburg.com' );

		$this->assertSame( array( 'orf.at', 'kurier.at', 'salzburg.com' ), Budget::evidence_domains() );

		Budget::set_evidence_domains( array() );

		$this->assertSame( array(), Budget::evidence_domains(), 'an empty allowlist allows every public site' );
	}

	public function test_daily_search_limit_is_per_article(): void {
		Budget::set_evidence_limit( 1, '' );

		$this->assertTrue( Budget::reserve_evidence( 1 ) );
		$this->assertSame( Budget::BLOCK_STORY_SEARCHES, Budget::evidence_block( 1 ) );
		$this->assertSame( '', Budget::evidence_block( 2 ), 'another article keeps its own limit' );
		$this->assertTrue( Budget::reserve_evidence( 2 ) );
	}

	public function test_the_newsroom_limit_names_itself(): void {
		Budget::set_evidence_limit( 0, '' );
		$this->assertTrue( ResearchSettings::save( self::NEWSROOM, array( 'daily_cost' => '0' ) ) );

		$this->assertSame( Budget::BLOCK_NEWSROOM_COST, Budget::evidence_block( self::ARTICLE, self::NEWSROOM ) );
		$this->assertSame( '', Budget::evidence_block( self::ARTICLE ), 'without a newsroom its limit does not count' );
		$this->assertSame( '', Budget::evidence_block( self::ARTICLE, self::NEWSROOM + 1 ), 'another newsroom has its own card' );
		$this->assertFalse( Budget::reserve_evidence( self::ARTICLE, 0.0, self::NEWSROOM ) );
	}

	public function test_the_search_that_would_pass_a_limit_names_it(): void {
		Budget::set_evidence_limit( 0, '0.001' );
		$this->services( array( self::hit() ), self::article_text() );

		$this->assertSame( '', Budget::evidence_block( self::ARTICLE ), 'nothing spent yet' );
		$this->assertSame( Budget::BLOCK_STORY_COST, Budget::evidence_block( self::ARTICLE, 0, 0.10 ) );

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( Budget::BLOCK_STORY_COST, $result['status'], 'the estimate of the search alone passes the cap' );
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 0, Budget::evidence_searches_today( self::ARTICLE ) );
	}

	public function test_the_estimate_also_names_the_newsroom_and_the_site_limit(): void {
		Budget::set_evidence_limit( 0, '' );

		$this->assertSame( Budget::BLOCK_NEWSROOM_COST, Budget::evidence_block( self::ARTICLE, self::NEWSROOM, 100.0 ) );
		$this->assertSame( Budget::BLOCK_SITE_COST, Budget::evidence_block( self::ARTICLE, 0, 100.0 ) );
	}

	public function test_price_cap_accumulates_per_article(): void {
		Budget::set_evidence_limit( 0, '0.01' );
		$cap = Budget::evidence_cost_limit_usd();
		$this->assertGreaterThan( 0, $cap );

		$part = $cap * 0.6;
		$this->assertTrue( Budget::reserve_evidence( 1, $part ) );
		Budget::commit_evidence( 1, $part, $part );
		$this->assertFalse( Budget::reserve_evidence( 1, $part ), 'the second search would pass the cap of this article' );
		$this->assertTrue( Budget::reserve_evidence( 2, $part ), 'another article has its own cap' );
	}

	public function test_a_failing_fetch_counts_as_an_error(): void {
		ExternalSearch::set_services(
			array(
				'search' => static fn( string $query, array $options ): array => array( self::hit() ),
				'fetch'  => static function ( string $url ): string {
					throw new \RuntimeException( 'service down' );
				},
				'robots' => static fn( string $url ): bool => true,
			)
		);

		$result = ExternalSearch::find( self::ARTICLE, 'Der Zug entgleiste am Bahnhof.' );

		$this->assertSame( ExternalSearch::NONE, $result['status'] );
		$this->assertTrue( $result['searched'] );
		$this->assertSame( 'fetch_error', $result['protocol'][0]['result'] );
		$this->assertSame( 1, Budget::evidence_errors() );
		$this->assertSame( array(), $result['candidates'] );
	}
}

<?php
/**
 * Integration test: counter research of stories only one medium reports (#451, row D-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Check\ExternalSearch;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Grouping\Grouper;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\DeepSearch;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Seeder;

/**
 * Search, article texts and AI answers are fixed; every other request fails.
 */
class CounterResearchTest extends WP_UnitTestCase {

	private const OWN   = 'The harbour bridge in Talheim was closed on Monday after inspectors found a crack in pillar 12. Repairs will take six weeks.';
	private const OTHER = 'Traffic has to take a long detour in Talheim: since Monday nobody may cross at the port. Engineers discovered damage to pillar 12, and the mayor expects work for six weeks.';

	/**
	 * Hits of the search.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $hits = array();

	/**
	 * Article texts by address.
	 *
	 * @var array<string,string>
	 */
	private array $texts = array();

	/**
	 * Search terms that went out.
	 *
	 * @var string[]
	 */
	private array $searches = array();

	private bool $same       = true;
	private string $stance   = 'supports';
	private int $newsroom    = 0;
	private int $source      = 0;
	private int $event       = 0;
	private int $own_article = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		CounterResearch::reset();
		$this->newsroom = Newsrooms::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		ExternalSearch::set_services(
			array(
				'search' => function ( string $query ): array {
					$this->searches[] = $query;
					return $this->hits;
				},
				'fetch'  => fn( string $url ): ?string => $this->texts[ $url ] ?? null,
				'robots' => static fn(): bool => true,
			)
		);
		$this->source      = $this->source( 'https://own-paper.de/feed', 'Own paper' );
		$this->own_article = $this->article( 'https://own-paper.de/bridge', 'Harbour bridge in Talheim closed', self::OWN, $this->source );
		$this->event       = Store::save_event(
			0,
			array(
				'headline'        => 'Harbour bridge in Talheim closed',
				'first_at'        => time() - 2 * HOUR_IN_SECONDS,
				'last_at'         => time() - 2 * HOUR_IN_SECONDS,
				'article_count'   => 1,
				'publisher_count' => 1,
				'updated_at'      => time(),
			)
		);
		Store::assign( array( $this->own_article ), $this->event );
		$c = Repository::save(
			new Connection(
				'',
				'openai_compatible',
				'Test AI',
				true,
				array( 'check', 'group' ),
				array(
					'base_url' => 'https://ai.example.org/v1',
					'api_key'  => 'test',
					'model'    => 'test',
				),
				50
			)
		);
		Registry::set_active( $c->id );
	}

	public function tear_down(): void {
		ExternalSearch::reset_services();
		parent::tear_down();
	}

	public function answer( $response, $args, $url ) {
		if ( 'https://ai.example.org/v1/chat/completions' !== $url ) {
			return new WP_Error( 'offline', 'No request leaves this test: ' . $url );
		}
		$body   = json_decode( (string) $args['body'], true );
		$fields = array_keys( $body['response_format']['json_schema']['schema']['properties'] );
		$answer = array();
		if ( in_array( 'same', $fields, true ) ) {
			$answer = array( 'same' => $this->same );
		} elseif ( in_array( 'findings', $fields, true ) ) {
			$answer = array( 'findings' => array() );
		} elseif ( in_array( 'claims', $fields, true ) ) {
			$prompt   = (string) end( $body['messages'] )['content'];
			$evidence = array(
				array(
					'source' => 'Q1',
					'stance' => 'supports',
					'quote'  => str_contains( strstr( $prompt, 'Q2 (', true ) ?: $prompt, 'Repairs will take six weeks' ) ? 'Repairs will take six weeks' : 'work for six weeks',
				),
			);
			if ( str_contains( $prompt, 'Q2 (' ) ) {
				$evidence[] = array(
					'source' => 'Q2',
					'stance' => $this->stance,
					'quote'  => str_contains( strstr( $prompt, 'Q2 (' ), 'work for six weeks' ) ? 'work for six weeks' : 'Repairs will take six weeks',
				);
			}
			$answer = array(
				'title'         => 'Harbour bridge in Talheim closed',
				'headline_long' => 'The harbour bridge in Talheim is closed because of a crack.',
				'summary'       => 'The bridge was closed.',
				'claims'        => array(
					array(
						'claim'    => 'Repairs will take six weeks.',
						'kind'     => 'fact',
						'evidence' => $evidence,
					),
				),
				'body'          => 'The bridge was closed. [Q1]',
				'place'         => 'Talheim',
				'image_ok'      => false,
				'image_reason'  => 'Test',
			);
		}
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $answer ) ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 10,
						'completion_tokens' => 10,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function source( string $feed, string $title ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'anh_source',
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array( 'anh_nd_language' => 'en' ),
			)
		);
		update_post_meta( $id, Feeds::URL_META, $feed );
		return $id;
	}

	private function article( string $url, string $title, string $text, int $source, int $event = 0 ): int {
		$then = time() - 2 * HOUR_IN_SECONDS;
		return Store::insert_article(
			array(
				'uid'           => Url::identity( $url, $title ),
				'source_id'     => $source,
				'publisher'     => Url::host( $url ),
				'url'           => $url,
				'title'         => $title,
				'rss_text'      => '',
				'text'          => str_repeat( $text . ' ', 4 ),
				'text_origin'   => 'linked_article',
				'image_url'     => '',
				'categories'    => '[]',
				'published_at'  => $then,
				'first_seen_at' => $then,
				'updated_at'    => $then,
				'event_id'      => $event,
			)
		);
	}

	private function hit( string $url, string $text, string $title = 'Talheim bridge shut' ): void {
		$this->hits[]        = array(
			'url'       => $url,
			'title'     => $title,
			'text'      => 'Short description.',
			'published' => time() - HOUR_IN_SECONDS,
		);
		$this->texts[ $url ] = str_repeat( $text . ' ', 4 );
	}

	private function switch_on( bool $drafts = false ): void {
		$this->assertTrue(
			ResearchSettings::save(
				$this->newsroom,
				array(
					'enabled' => true,
					'drafts'  => $drafts,
				)
			)
		);
	}

	private function event(): object {
		return Store::event( $this->event );
	}

	/**
	 * Results of the protocol by address.
	 *
	 * @return array<string,string>
	 */
	private function results(): array {
		return array_column( (array) CounterResearch::record( $this->event )['protocol'], 'result', 'url' );
	}

	public function test_without_the_switch_nothing_is_searched_and_nothing_costs(): void {
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( array(), $this->searches );
		$this->assertSame( 0.0, Budget::evidence_cost_total_today() );
		$this->assertNull( CounterResearch::record( $this->event ) );
		$this->assertSame( 1, (int) $this->event()->publisher_count );
		$this->assertSame( 0, (int) $this->event()->checked_at );
	}

	public function test_an_independent_find_counts_is_checked_and_gets_a_post(): void {
		$this->switch_on();
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$event = $this->event();
		$this->assertSame( 2, (int) $event->publisher_count );
		$this->assertSame( 'multiple', $event->rating );
		$post = get_post( (int) $event->post_id );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertStringContainsString( 'other.example.net/bridge', $post->post_content );
		$this->assertStringContainsString( 'found by web search', $post->post_content );
		$record = CounterResearch::record( $this->event );
		$this->assertSame( CounterResearch::FOUND, $record['status'] );
		$this->assertNotSame( '', $record['query'] );
		$this->assertGreaterThan( 0, $record['cost'] );
		$this->assertSame( 'found', $this->results()['https://other.example.net/bridge'] );

		// The grouping neither takes the find away nor makes a story of it.
		Grouper::run();
		$this->assertSame( 2, (int) $this->event()->publisher_count );
		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'events' ) ) ) );

		// Not searched again while the source stays as it is.
		$searches = count( $this->searches );
		CounterResearch::run();
		$this->assertCount( $searches, $this->searches );
	}

	public function test_a_contradicting_find_makes_the_story_disputed(): void {
		$this->switch_on();
		$this->stance = 'contradicts';
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( 'contradictory', $this->event()->rating );
	}

	public function test_what_does_not_count(): void {
		$this->switch_on();
		update_post_meta( $this->source, 'anh_nd_owner', 'Big Media' );
		update_post_meta( $this->source( 'https://sister.example.de/feed', 'Sister' ), 'anh_nd_owner', 'Big Media' );
		$this->hit( 'https://news.own-paper.de/again', self::OTHER );
		$this->hit( 'https://sister.example.de/bridge', self::OTHER );
		$this->hit( home_url( '/bridge' ), self::OTHER );
		$this->hit( 'https://www.facebook.com/talheim/posts/1', self::OTHER );
		$this->hit( 'https://www.ots.at/presseaussendung/1', self::OTHER );
		$this->hit( 'https://opinion.example.com/kommentar/bridge', self::OTHER );
		$this->hit( 'https://copy.example.com/bridge', self::OWN );

		do_action( 'anh_nd_stage_check' );

		$results = $this->results();
		$this->assertSame( 'same_medium', $results['https://news.own-paper.de/again'] );
		$this->assertSame( 'same_owner', $results['https://sister.example.de/bridge'] );
		$this->assertSame( 'own_site', $results[ home_url( '/bridge' ) ] );
		$this->assertSame( 'social', $results['https://www.facebook.com/talheim/posts/1'] );
		$this->assertSame( 'press_portal', $results['https://www.ots.at/presseaussendung/1'] );
		$this->assertSame( 'opinion', $results['https://opinion.example.com/kommentar/bridge'] );
		$this->assertSame( 'same_report', $results['https://copy.example.com/bridge'] );
		$this->assertSame( CounterResearch::NONE, CounterResearch::record( $this->event )['status'] );
		$this->assertSame( 1, (int) $this->event()->publisher_count );
		$this->assertSame( 0, (int) $this->event()->post_id );
	}

	public function test_a_report_of_another_event_is_discarded(): void {
		$this->switch_on();
		$this->same = false;
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( 'other_event', $this->results()['https://other.example.net/bridge'] );
		$this->assertCount( 1, Store::event_articles( $this->event ) );
		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'articles' ) ) ) );
	}

	public function test_a_find_already_in_stock_is_used(): void {
		$this->switch_on();
		$other = $this->article( 'https://other.example.net/bridge', 'Talheim bridge shut', self::OTHER, $this->source( 'https://other.example.net/feed', 'Other' ) );
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( 2, (int) $this->event()->publisher_count );
		$this->assertContains( $other, array_map( 'intval', array_column( Store::event_articles( $this->event ), 'id' ) ) );
	}

	public function test_without_a_find_and_the_second_switch_off_there_is_no_post(): void {
		$this->switch_on();

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( CounterResearch::NONE, CounterResearch::record( $this->event )['status'] );
		$this->assertSame( 0, (int) $this->event()->checked_at );
		$this->assertSame( 0, (int) $this->event()->post_id );
	}

	public function test_without_a_find_the_second_switch_gives_a_marked_draft(): void {
		$this->switch_on( true );

		do_action( 'anh_nd_stage_check' );

		$event = $this->event();
		$this->assertSame( 'single', $event->rating );
		$post = get_post( (int) $event->post_id );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertStringContainsString( 'Single source.', $post->post_content );
	}

	public function test_at_the_limit_no_request_goes_out_and_the_reason_is_kept(): void {
		$this->switch_on();
		$this->assertTrue( ResearchSettings::save( $this->newsroom, array( 'daily_cost' => '0' ) ) );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( array(), $this->searches );
		$record = CounterResearch::record( $this->event );
		$this->assertSame( CounterResearch::WAITING, $record['status'] );
		$this->assertSame( Budget::BLOCK_NEWSROOM_COST, $record['reason'], 'the reason names the newsroom limit' );
	}

	public function test_a_fresh_story_waits_and_an_actor_can_hold_the_search(): void {
		$this->switch_on();
		Store::save_event( $this->event, array( 'first_at' => time() - 60 ) );
		CounterResearch::run();
		$this->assertSame( array(), $this->searches );

		add_filter( 'anh_research_actor', static fn() => new WP_Error( 'actor', 'Nobody' ) );
		Store::save_event( $this->event, array( 'first_at' => time() - 2 * HOUR_IN_SECONDS ) );
		CounterResearch::run();
		$this->assertSame( array(), $this->searches );
		$this->assertSame( 'actor', CounterResearch::record( $this->event )['reason'] );
	}

	public function test_the_search_runs_and_is_logged_under_the_virtual_member(): void {
		$this->switch_on();
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$member = DeepSearch::member( $this->newsroom );
		$this->assertSame(
			array(
				'id'   => $member->id,
				'name' => $member->name,
			),
			CounterResearch::record( $this->event )['actor']
		);
		$rows = array_values( array_filter( Log::of( 'event', $this->event ), static fn( array $row ): bool => 'counter_research' === $row['action'] ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( Log::VIRTUAL, $rows[0]['actor_type'] );
		$this->assertSame( $member->id, (int) $rows[0]['actor_id'] );
	}

	public function test_without_an_active_member_nothing_is_searched(): void {
		$this->switch_on();
		Newsrooms::set_active( DeepSearch::member( $this->newsroom )->id, false );
		$this->hit( 'https://other.example.net/bridge', self::OTHER );

		do_action( 'anh_nd_stage_check' );

		$this->assertSame( array(), $this->searches );
		$this->assertSame( DeepSearch::MISSING, CounterResearch::record( $this->event )['reason'] );
	}

	public function test_a_person_starts_it_by_hand_and_sees_terms_hits_and_cost(): void {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$this->switch_on();
		$this->hit( 'https://other.example.net/bridge', self::OTHER );
		$this->hit( 'https://www.facebook.com/talheim', self::OTHER );

		$request = new WP_REST_Request( 'GET', "/autonewshost/v1/meldungen/{$this->event}" );
		$before  = rest_do_request( $request )->get_data()['research'];
		$this->assertTrue( $before['can'] );
		$this->assertSame( '', $before['status'] );
		$this->assertStringContainsString( '≈', $before['estimate'] );

		$data = rest_do_request( new WP_REST_Request( 'POST', "/autonewshost/v1/meldungen/{$this->event}/gegenrecherche" ) )->get_data();

		$research = $data['research'];
		$this->assertSame( CounterResearch::FOUND, $research['status'] );
		$this->assertTrue( $research['manual'] );
		$this->assertSame( DeepSearch::member( $this->newsroom )->name, $research['searcher'] );
		$this->assertNotSame( '', $research['query'] );
		$this->assertNotSame( '', $research['cost'] );
		$this->assertSame( 'social', array_column( $research['protocol'], 'result', 'url' )['https://www.facebook.com/talheim'] );
		$this->assertSame( array( false, true ), array_column( $data['reports'], 'found' ) );
		$this->assertSame( 'multiple', $data['rating'] );
		$this->assertContains( 'counter_research_started', array_column( Log::of( 'event', $this->event ), 'action' ) );
	}

	public function test_without_the_switch_the_story_shows_nothing_and_nobody_starts_it(): void {
		$editor = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertFalse( Desk::may_research( $editor, $this->event() ) );
		$this->assertWPError( Desk::research( $editor, $this->event ) );
		$this->assertSame( array(), $this->searches );
	}

	public function test_the_settings_keep_clean_lists(): void {
		$this->assertTrue(
			ResearchSettings::save(
				$this->newsroom,
				array(
					'allow' => "HTTPS://www.Example.com/path\nnot a host",
					'block' => array( 'bad.example' ),
				)
			)
		);
		$settings = ResearchSettings::get( $this->newsroom );
		$this->assertFalse( $settings['enabled'] );
		$this->assertSame( array( 'example.com' ), $settings['allow'] );
		$this->assertSame( array( 'bad.example' ), $settings['block'] );
		$this->assertInstanceOf( WP_Error::class, ResearchSettings::save( $this->newsroom, array( 'daily_cost' => '-1' ) ) );
	}

	public function test_the_search_cannot_be_switched_on_without_connections(): void {
		ExternalSearch::reset_services();

		$this->assertInstanceOf( WP_Error::class, ResearchSettings::save( $this->newsroom, array( 'enabled' => true ) ) );
		$this->assertFalse( ResearchSettings::get( $this->newsroom )['enabled'] );
	}
}

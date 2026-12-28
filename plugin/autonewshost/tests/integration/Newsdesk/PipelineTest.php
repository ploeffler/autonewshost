<?php
/**
 * Integration test: from the source to the post, without Cross-Source Fact Check (W8-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Menu;
use Autonewshost\Newsdesk\Admin;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Newsdesk\Run\Runner;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Selection\Selection;
use Autonewshost\Selection\Selector;
use Autonewshost\Source\FactcheckerApi;

/**
 * Feeds and AI answers are fixed; every other request fails.
 */
class PipelineTest extends WP_UnitTestCase {

	private const FEEDS = array(
		'https://one.example.org/feed' => array( 'Harbour bridge in Talheim closed after crack in pillar', 'The harbour bridge in Talheim was closed on Monday after inspectors found a crack in a pillar. Repairs will take six weeks.' ),
		'https://two.example.net/feed' => array( 'Talheim harbour bridge closed after crack found in pillar', 'Inspectors found a crack in a pillar, and the harbour bridge in Talheim was closed on Monday. Repairs will take six weeks.' ),
	);

	/**
	 * Requests to the test AI.
	 *
	 * @var string[]
	 */
	private array $asked = array();

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		// The test suite removes all posts after the installation, the default newsroom included.
		Newsrooms::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Answers feeds and AI calls.
	 *
	 * @param mixed               $response Response.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return array<string,mixed>|WP_Error
	 */
	public function answer( $response, $args, $url ) {
		if ( isset( self::FEEDS[ $url ] ) ) {
			list( $title, $text ) = self::FEEDS[ $url ];
			$link                 = str_replace( '/feed', '/bridge', $url );
			$date                 = gmdate( DATE_RSS, time() - HOUR_IN_SECONDS );
			return self::response(
				"<?xml version='1.0' encoding='UTF-8'?><rss version='2.0'><channel><title>Feed</title><link>{$link}</link><description>News</description><language>en</language>"
					. "<item><title>{$title}</title><link>{$link}</link><guid>{$link}</guid><pubDate>{$date}</pubDate><description>{$text}</description></item></channel></rss>",
				'application/rss+xml'
			);
		}
		if ( 'https://ai.example.org/v1/chat/completions' === $url ) {
			$body          = json_decode( (string) $args['body'], true );
			$fields        = array_keys( $body['response_format']['json_schema']['schema']['properties'] );
			$this->asked[] = implode( ',', $fields );
			return self::response(
				wp_json_encode(
					array(
						'choices' => array( array( 'message' => array( 'content' => wp_json_encode( self::ai( $fields ) ) ) ) ),
						'usage'   => array(
							'prompt_tokens'     => 100,
							'completion_tokens' => 50,
						),
					)
				),
				'application/json'
			);
		}
		return new WP_Error( 'offline', 'No request leaves this test: ' . $url );
	}

	/**
	 * Fixed answer of the test AI.
	 *
	 * @param string[] $fields Fields of the asked schema.
	 * @return array<string,mixed>
	 */
	private static function ai( array $fields ): array {
		if ( in_array( 'same', $fields, true ) ) {
			return array( 'same' => true );
		}
		if ( in_array( 'findings', $fields, true ) ) {
			return array( 'findings' => array() );
		}
		if ( ! in_array( 'claims', $fields, true ) ) {
			return array();
		}
		$claim = static fn( string $text, string $quote ): array => array(
			'claim'    => $text,
			'kind'     => 'fact',
			'evidence' => array(
				array(
					'source' => 'Q1',
					'stance' => 'supports',
					'quote'  => $quote,
				),
				array(
					'source' => 'Q2',
					'stance' => 'supports',
					'quote'  => $quote,
				),
			),
		);
		return array(
			'title'         => 'Harbour bridge in Talheim closed',
			'headline_long' => 'The harbour bridge in Talheim is closed because inspectors found a crack in a pillar.',
			'summary'       => 'The harbour bridge in Talheim was closed on Monday. Repairs will take six weeks.',
			'claims'        => array(
				$claim( 'Repairs of the bridge will take six weeks.', 'Repairs will take six weeks' ),
				$claim( 'There is a crack in a pillar.', 'crack in a pillar' ),
			),
			'body'          => 'The harbour bridge in Talheim was closed on Monday. [Q1][Q2]',
			'place'         => 'Talheim',
			'image_ok'      => false,
			'image_reason'  => 'Test',
		);
	}

	/**
	 * A successful response.
	 *
	 * @param string $body Body.
	 * @param string $type Content type.
	 * @return array<string,mixed>
	 */
	private static function response( string $body, string $type ): array {
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'content-type' => $type ) ),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function create_sources(): void {
		foreach ( array_keys( self::FEEDS ) as $i => $feed ) {
			self::factory()->post->create(
				array(
					'post_type'   => 'anh_source',
					'post_status' => 'publish',
					'post_title'  => 'Paper ' . ( $i + 1 ),
					'meta_input'  => array(
						'anh_nd_feed_url' => $feed,
						'anh_nd_site_url' => str_replace( '/feed', '', $feed ),
						'anh_nd_language' => 'en',
						'anh_nd_active'   => true,
					),
				)
			);
		}
	}

	private function connect_ai( ?int $limit ): void {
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
				$limit
			)
		);
		Registry::set_active( $c->id );
	}

	/**
	 * All events.
	 *
	 * @return object[]
	 */
	private static function events(): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', Schema::table( 'events' ) ) );
	}

	public function test_the_newsdesk_runs_without_factchecker(): void {
		$this->assertFalse( Module::blocked() );
		$this->assertFalse( defined( 'FACTCHECKER_VERSION' ) );
		$this->assertTrue( post_type_exists( 'anh_source' ) );
		$this->assertTrue( shortcode_exists( 'factchecker_events' ) );
		foreach ( array( 'anh_folder', 'anh_source_tag', 'anh_focus', 'anh_rating', 'anh_region' ) as $taxonomy ) {
			$this->assertTrue( taxonomy_exists( $taxonomy ), $taxonomy );
		}
		foreach ( Runner::STAGES as $stage ) {
			$this->assertNotFalse( has_action( 'anh_nd_stage_' . $stage ), $stage );
		}
	}

	public function test_the_pages_hang_under_the_menu_of_autonewshost(): void {
		global $menu, $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- built anew for this test.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- built anew for this test.
		foreach ( array( Admin\EventsPage::class, Admin\StatsPage::class, Admin\ConnectionsPage::class, Admin\SettingsPage::class, Admin\HelpPage::class ) as $page ) {
			$page::register();
		}
		do_action( 'admin_menu' );
		$this->assertCount( 1, array_keys( array_column( $menu, 2 ), Menu::SLUG, true ) );
		$slugs = array_column( $submenu[ Menu::SLUG ], 2 );
		$this->assertContains( 'anh-nd-events', $slugs );
		$this->assertContains( 'edit.php?post_type=anh_source', $slugs );
		$this->assertGreaterThan( 5, count( $slugs ), implode( ' ', $slugs ) );
		$this->assertSame( array( Menu::SLUG ), array_values( array_intersect( array_keys( $submenu ), preg_grep( '/^(anh|autonewshost|factchecker)/', array_keys( $submenu ) ) ) ) );
	}

	public function test_a_new_installation_has_no_ai_and_no_limit(): void {
		$this->assertSame( array(), Repository::all() );
		$this->assertSame( '', (string) get_option( Registry::ACTIVE_OPTION, '' ) );
		$this->assertFalse( Registry::active_connection()->enabled );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'anh_source',
					'post_status' => 'any',
				)
			)
		);
	}

	public function test_a_run_leads_from_the_source_to_the_post(): void {
		$this->create_sources();
		$this->connect_ai( 50 );
		$this->assertTrue( Runner::run( 'manual' ) );

		$events = self::events();
		$this->assertCount( 1, $events, wp_json_encode( get_option( 'anh_nd_last_fetch_summary' ) ) );
		$this->assertSame( 2, (int) $events[0]->publisher_count );
		$this->assertSame( 'checked', $events[0]->status, wp_json_encode( get_option( 'anh_nd_last_check_summary' ) ) );
		$this->assertNotSame( '', (string) $events[0]->rating );
		$this->assertNotEmpty( $this->asked );

		$post = get_post( (int) $events[0]->post_id );
		$this->assertInstanceOf( WP_Post::class, $post );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertSame( 'Harbour bridge in Talheim closed', $post->post_title );
		$this->assertStringContainsString( 'one.example.org/bridge', $post->post_content . wp_json_encode( get_post_meta( $post->ID ), JSON_UNESCAPED_SLASHES ) );
		$this->assertNotEmpty( wp_get_object_terms( $post->ID, 'anh_rating' ) );
		$this->assertSame( array(), preg_grep( '/^_?(fc|factchecker)_/', array_keys( get_post_meta( $post->ID ) ) ) );
	}

	/**
	 * Selection for a show of a newsroom, from the real events.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function select( int $newsroom ): Selection {
		$api      = 'Autonewshost\Newsdesk\Api';
		$selector = new Selector( new FactcheckerApi( array( $api, 'events' ), array( $api, 'event' ) ) );
		return $selector->select(
			array(
				'newsroom_id'      => $newsroom,
				'format'           => 'main',
				'min_rating'       => 'single',
				'allowed_statuses' => array(),
			),
			new DateTimeImmutable( '+1 minute' )
		);
	}

	public function test_newsrooms_share_an_event_with_one_post_and_one_check(): void {
		global $wpdb;
		$first  = Feeds::default_newsroom();
		$second = Newsrooms::save_newsroom( array( 'name' => 'Local' ) );
		$third  = Newsrooms::save_newsroom( array( 'name' => 'Sport' ) );
		$ids    = array();
		foreach ( array_combine( array_keys( self::FEEDS ), array( $first, $second ) ) as $feed => $newsroom ) {
			$id = Admin\SourcesAdmin::create(
				array(
					'feed_url' => $feed,
					'title'    => $feed,
					'site_url' => '',
				),
				false,
				$newsroom
			);
			$this->assertIsInt( $id );
			update_post_meta( $id, 'anh_nd_language', 'en' );
			$ids[] = $id;
		}
		$this->connect_ai( 50 );
		$this->assertTrue( Runner::run( 'manual' ) );

		$events = self::events();
		$this->assertCount( 1, $events );
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'checks' ) ) ) );
		$this->assertCount( 1, get_posts( array( 'numberposts' => -1 ) ) );
		$this->assertSame( array( $first, $second ), Autonewshost\Newsdesk\Api::event( (int) $events[0]->id )['newsrooms'] );

		$api = new FactcheckerApi( array( 'Autonewshost\Newsdesk\Api', 'events' ), array( 'Autonewshost\Newsdesk\Api', 'event' ) );
		foreach ( array( $first, $second ) as $newsroom ) {
			$items = self::select( $newsroom )->items;
			$this->assertCount( 1, $items );
			$this->assertSame( (int) $events[0]->post_id, $items[0]->event->post_id );
			// The report of the other newsroom still counts as evidence.
			$this->assertSame( 2, $items[0]->event->publisher_count );
			$this->assertCount( 2, $api->sources( (int) $events[0]->id ) );
		}
		$this->assertSame( array(), self::select( $third )->items );
		$this->assertSame( array(), self::select( $third )->skipped );

		$this->assertTrue( Feeds::move( $ids[1], $third ) );
		$this->assertCount( 1, self::select( $first )->items );
		$this->assertSame( array(), self::select( $second )->items );
		$this->assertCount( 1, self::select( $third )->items );
	}

	public function test_paid_ai_without_a_limit_is_never_asked(): void {
		$this->create_sources();
		$this->connect_ai( null );
		Runner::run( 'manual' );
		$this->assertSame( array(), $this->asked );
		foreach ( self::events() as $event ) {
			$this->assertNotSame( 'checked', $event->status );
			$this->assertSame( 0, (int) $event->post_id );
		}
	}

	public function test_uninstall_removes_the_newsdesk_and_leaves_factchecker(): void {
		global $wpdb;
		$this->create_sources();
		$post = self::factory()->post->create();
		update_post_meta( $post, '_anh_nd_event_id', 1 );
		update_post_meta( $post, '_fc_event_id', 1 );
		update_option( 'factchecker_connections', array( 'keep' ) );
		update_option( 'fc_keep', 'keep' );
		$focus = self::factory()->term->create( array( 'taxonomy' => 'anh_focus' ) );

		// The test suite makes temporary tables, which DROP TABLE removes and SHOW TABLES does not list.
		$queries = array();
		$log     = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $log );
		Autonewshost\Newsdesk\Uninstall::run();
		remove_filter( 'query', $log );
		clean_post_cache( $post );
		wp_cache_flush();

		$drops = preg_grep( '/^DROP /', $queries );
		$this->assertNotEmpty( $drops );
		$this->assertCount( count( $drops ), preg_grep( '/' . preg_quote( $wpdb->prefix, '/' ) . 'anh_nd_/', $drops ) );
		$this->assertSame( '', get_post_meta( $post, '_anh_nd_event_id', true ) );
		$this->assertSame( '1', get_post_meta( $post, '_fc_event_id', true ) );
		$this->assertSame( array( 'keep' ), get_option( 'factchecker_connections' ) );
		$this->assertSame( 'keep', get_option( 'fc_keep' ) );
		$this->assertNull( get_term( $focus ) );
	}
}

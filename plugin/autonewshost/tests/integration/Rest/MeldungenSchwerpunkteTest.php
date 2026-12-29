<?php
/**
 * AI help with focus topics in the workspace: each newsroom for itself.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Provider;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Focus\DescribeNow;
use Autonewshost\Newsdesk\Focus\Description;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Focus\Proposals;
use Autonewshost\Newsdesk\Focus\Reassign;
use Autonewshost\Newsdesk\Focus\Suggest;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Sources\Importer;

require_once __DIR__ . '/RestCase.php';
require_once __DIR__ . '/CheckAi.php';

/**
 * Rights of the routes are covered by RouteRightsTest.
 */
final class MeldungenSchwerpunkteTest extends RestCase {

	use CheckAi;

	private const BASE = '/meldungen/schwerpunkte';

	/**
	 * Prompts the AI got.
	 *
	 * @var string[]
	 */
	private array $prompts = array();

	/**
	 * What the test AI answers.
	 *
	 * @var array<string,mixed>
	 */
	private array $answer = array();

	public function set_up(): void {
		parent::set_up();
		update_option( Proposals::OPTION, true );
		$this->ids['foreign_source'] = (int) Importer::create(
			array(
				'feed_url' => 'https://general.example.org/feed',
				'title'    => 'General Paper',
				'site_url' => 'https://general.example.org/',
			),
			false,
			$this->ids['general']
		);
	}

	/**
	 * Connects the test AI and lets it give $this->answer.
	 */
	private function connect(): void {
		$this->connect_ai();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				if ( ! str_contains( $url, 'ai.example.org' ) || is_wp_error( $response ) ) {
					return $response;
				}
				$messages         = json_decode( (string) $args['body'], true )['messages'];
				$this->prompts[]  = (string) end( $messages )['content'];
				$response['body'] = wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $this->answer ) ) ) ) ) );
				return $response;
			},
			30,
			3
		);
	}

	/**
	 * A published post whose event has reports of some sources.
	 *
	 * @param string $title      Title.
	 * @param int    ...$sources Source ids.
	 */
	private function post( string $title, int ...$sources ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'title'         => $title,
				'last_at'       => time() - 60,
				'article_count' => 5,
				'status'        => 'checked',
			)
		);
		$event = (int) $wpdb->insert_id;
		foreach ( $sources as $source ) {
			$wpdb->insert(
				Schema::table( 'articles' ),
				array(
					'uid'       => $event . '-' . $source,
					'source_id' => $source,
					'title'     => $title,
					'event_id'  => $event,
				)
			);
		}
		$post = self::factory()->post->create(
			array(
				'post_title' => $title,
				'post_date'  => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
			)
		);
		update_post_meta( $post, '_anh_nd_event_id', $event );
		$wpdb->update( Schema::table( 'events' ), array( 'post_id' => $post ), array( 'id' => $event ) );
		wp_set_object_terms( $post, 'Austria', Categories::REGION_TAX );
		return $post;
	}

	/**
	 * Sends a request, compares the status and makes sure that the connection stays unnamed.
	 *
	 * @param int                      $status Status.
	 * @param string                   $method Method.
	 * @param string                   $path   Path after BASE.
	 * @param array<string,mixed>|null $body   Body.
	 * @return array<string,mixed>
	 */
	private function expect( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, self::BASE . $path, $body );
		$text     = (string) wp_json_encode( $response->get_data() );
		$this->assertSame( $status, $response->get_status(), $text );
		foreach ( array( 'geheimer-schluessel-123', 'secret-model', 'Secret connection' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
		}
		return $response->get_data();
	}

	/**
	 * A model that says yes to everything, or runs $on_ask first.
	 */
	private function model( ?callable $on_ask = null ): Provider {
		return new class( $on_ask ) implements Provider {
			/**
			 * Questions.
			 *
			 * @var string[]
			 */
			public array $asked = array();
			/**
			 * Runs before each answer.
			 *
			 * @var callable|null
			 */
			private $on_ask;
			public function __construct( ?callable $on_ask ) {
				$this->on_ask = $on_ask;
			}
			public static function id(): string {
				return 'fake';
			}
			public static function label(): string {
				return 'Fake';
			}
			public static function fields(): array {
				return array();
			}
			public function complete( string $system, string $user, array $schema ): array {
				$this->asked[] = $user;
				if ( $this->on_ask ) {
					( $this->on_ask )();
				}
				return array( 'belongs' => true );
			}
			public function test(): string {
				return 'ok';
			}
		};
	}

	private function proposal( string $name ): array {
		return array(
			'proposals' => array(
				array(
					'country' => 'Austria',
					'name'    => $name,
					'reason'  => 'Because',
					'rules'   => array( 'Bridge', 'Salzburg' ),
				),
			),
		);
	}

	public function test_proposals_of_two_newsrooms_do_not_affect_each_other(): void {
		$this->connect();
		$this->post( 'Bridge at home', $this->ids['source'] );
		$this->post( 'Strike elsewhere', $this->ids['foreign_source'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );

		$this->answer = $this->proposal( 'Traffic' );
		$home         = $this->expect( 200, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) )['proposals'];
		$this->assertSame( array( 'Traffic' ), array_column( $home['items'], 'name' ) );
		$this->assertSame( array( 'Bridge at home' ), array_column( $home['items'][0]['examples'], 'title' ) );
		$this->assertStringContainsString( 'Bridge at home', $this->prompts[0] );
		$this->assertStringNotContainsString( 'Strike elsewhere', $this->prompts[0] );
		$this->assertSame( array(), $this->expect( 200, 'GET', '/ki?newsroom={general}' )['proposals']['items'] );

		$general = $this->expect( 200, 'POST', '/vorschlaege', array( 'newsroom' => '{general}' ) )['proposals'];
		$this->assertStringNotContainsString( 'Bridge at home', $this->prompts[1] );
		$this->assertSame( array( 'Traffic' ), array_column( $general['items'], 'name' ) );

		// Rejected at home: still open in the other newsroom, and only home does not get it again.
		$key  = $home['items'][0]['key'];
		$left = $this->expect( 200, 'POST', '/vorschlaege/' . $key, array( 'newsroom' => '{home}', 'action' => 'reject' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( array(), $left['proposals']['items'] );
		$this->assertSame( array( 'Traffic' ), array_column( $this->expect( 200, 'GET', '/ki?newsroom={general}' )['proposals']['items'], 'name' ) );
		$this->assertSame( array(), $this->expect( 200, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) )['proposals']['items'] );
		$this->assertStringContainsString( 'Rejected before (never propose these again): Traffic.', $this->prompts[2] );
		$this->assertSame( array(), get_option( Proposals::REJECTED_OPTION, array() ) );
		$this->expect( 409, 'POST', '/vorschlaege/' . $key, array( 'newsroom' => '{home}', 'action' => 'accept' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$this->expect( 200, 'POST', '/vorschlaege/' . $key, array( 'newsroom' => '{general}', 'action' => 'accept' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$term = get_term_by( 'name', 'Traffic', Focus::TAXONOMY );
		$this->assertSame( "Bridge\nSalzburg", get_term_meta( $term->term_id, 'anh_nd_rules', true ) );
		$this->assertSame( 'Austria', get_term( $term->parent )->name );
	}

	public function test_a_failed_proposal_keeps_the_last_one_and_names_no_connection(): void {
		$this->post( 'Bridge at home', $this->ids['source'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertFalse( $this->expect( 200, 'GET', '/ki?newsroom={home}' )['ready'] );
		$this->expect( 503, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) );
		$this->connect();
		$this->answer = $this->proposal( 'Traffic' );
		$this->expect( 200, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) );
		$this->post( 'Another one', $this->ids['source'] );
		$this->broken = true;
		$this->expect( 503, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) );
		$this->assertCount( 1, $this->expect( 200, 'GET', '/ki?newsroom={home}' )['proposals']['items'] );
		update_option( Proposals::OPTION, false );
		$this->expect( 409, 'POST', '/vorschlaege', array( 'newsroom' => '{home}' ) );
	}

	public function test_newsrooms_switch_proposals_for_themselves(): void {
		update_option( Proposals::OPTION, false );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$body = array( 'newsroom' => '{home}' );
		$this->assertFalse( $this->expect( 200, 'GET', '/ki?newsroom={home}' )['proposals']['enabled'] );
		$state = $this->expect( 200, 'POST', '/schalter', $body + array( 'proposals' => true ) );
		$this->assertTrue( $state['proposals']['enabled'] );
		$this->assertTrue( $state['descriptions']['enabled'], 'A missing field stays.' );
		$this->assertFalse( Proposals::enabled( $this->ids['general'] ), 'Another newsroom keeps the setting of the website.' );
		$this->assertFalse( (bool) get_option( Proposals::OPTION ) );
		$this->expect( 403, 'POST', '/schalter', array( 'newsroom' => '{general}' ) + array( 'proposals' => true ) );

		update_option( Proposals::OPTION, true );
		$this->assertFalse( $this->expect( 200, 'POST', '/schalter', $body + array( 'proposals' => false ) )['proposals']['enabled'] );
		$this->assertTrue( Proposals::enabled( $this->ids['general'] ) );

		$this->assertFalse( $this->expect( 200, 'POST', '/schalter', $body + array( 'descriptions' => false ) )['descriptions']['enabled'] );
		$this->assertFalse( Description::enabled() );
		$this->expect( 400, 'POST', '/schalter', $body );
		$this->expect( 400, 'POST', '/schalter', $body + array( 'proposals' => 'yes' ) );
	}

	public function test_suggested_posts_are_those_of_the_newsroom(): void {
		$slug   = get_term( $this->ids['topic'] )->slug;
		$own    = $this->post( 'Bridge at home', $this->ids['source'] );
		$shared = $this->post( 'Everywhere', $this->ids['source'], $this->ids['foreign_source'] );
		$other  = $this->post( 'Strike elsewhere', $this->ids['foreign_source'] );
		foreach ( array( $own, $shared, $other ) as $post ) {
			Suggest::handle( $post, array( $slug ) );
		}
		update_post_meta( $own, Suggest::META, array( $slug, 'deleted-topic' ) );
		$decide = fn( int $status, int $post, string $action ): array => $this->expect(
			$status,
			'POST',
			'/beitraege/' . $post,
			array(
				'newsroom' => '{home}',
				'topic'    => '{topic}',
				'action'   => $action,
			)
		);
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertEqualsCanonicalizing( array( $own, $shared ), array_column( $this->expect( 200, 'GET', '/beitraege?newsroom={home}' ), 'post' ) );
		$decide( 403, $other, 'confirm' );
		$this->assertFalse( has_term( $this->ids['topic'], Focus::TAXONOMY, $other ) );
		$decide( 400, $own, 'delete' );
		$decide( 200, $own, 'confirm' );
		$this->assertTrue( has_term( $this->ids['topic'], Focus::TAXONOMY, $own ) );
		$decide( 409, $own, 'reject' );
		$decide( 200, $shared, 'reject' );
		$this->assertFalse( has_term( $this->ids['topic'], Focus::TAXONOMY, $shared ) );
		$this->assertSame( array( $slug ), get_post_meta( $shared, Reassign::REJECTED_META, true ) );
		$this->assertSame( array(), $this->expect( 200, 'GET', '/beitraege?newsroom={home}' ) );
		$this->assertSame( array( $slug ), get_post_meta( $other, Suggest::META, true ) );
	}

	public function test_section_rights_hide_suggested_posts(): void {
		wp_update_post(
			array(
				'ID'          => $this->ids['post'],
				'post_status' => 'publish',
			)
		);
		update_post_meta( $this->ids['post'], '_anh_nd_event_id', $this->ids['story'] );
		Suggest::handle( $this->ids['post'], array( get_term( $this->ids['topic'] )->slug ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertCount( 1, $this->expect( 200, 'GET', '/beitraege?newsroom={home}' ) );
		update_option( Rights::OPTION, array( 'Politik' => array( 'view' => array( 'anh_producer' ) ) ) );
		$this->assertSame( array(), $this->expect( 200, 'GET', '/beitraege?newsroom={home}' ) );
		$this->expect(
			403,
			'POST',
			'/beitraege/{post}',
			array(
				'newsroom' => '{home}',
				'topic'    => '{topic}',
				'action'   => 'confirm',
			)
		);
	}

	public function test_a_run_touches_no_post_of_another_newsroom(): void {
		$this->connect();
		$own   = $this->post( 'Bridge at home', $this->ids['source'] );
		$moved = $this->post( 'Moved away', $this->ids['source'] );
		$other = $this->post( 'Strike elsewhere', $this->ids['foreign_source'] );
		$path  = '/{topic}/zuordnung';
		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );

		$preview = $this->expect( 200, 'GET', $path . '?newsroom={home}&limit=1' );
		$this->assertSame( array( 1, 2, null ), array( $preview['posts'], $preview['total'], $preview['cost_usd'] ) );
		$this->expect( 400, 'GET', $path . '?newsroom={home}&from=2026-02-31' );
		$this->expect( 400, 'GET', $path . '?newsroom={home}&from=2026-02-02&to=2026-02-01' );
		$this->expect( 400, 'GET', $path . '?newsroom={home}&limit=5000' );

		$run = $this->expect( 200, 'POST', $path, array( 'newsroom' => '{home}' ) )['run'];
		$this->assertSame( array( 'running', 'Bridges', 0, 2 ), array( $run['status'], $run['topic'], $run['done'], $run['total'] ) );
		$this->assertNotFalse( wp_next_scheduled( Reassign::HOOK ) );

		// One run for the website; the other newsroom learns nothing about it.
		$this->assertSame( array( 'status' => 'elsewhere' ), $this->expect( 200, 'GET', '/ki?newsroom={general}' )['run'] );
		$this->expect( 409, 'POST', $path, array( 'newsroom' => '{general}' ) );
		$this->expect( 409, 'POST', '/zuordnung', array( 'newsroom' => '{general}', 'action' => 'cancel' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// The report of one post now belongs to a source of the other newsroom.
		$GLOBALS['wpdb']->update( Schema::table( 'articles' ), array( 'source_id' => $this->ids['foreign_source'] ), array( 'event_id' => get_post_meta( $moved, '_anh_nd_event_id', true ) ) );
		$model = $this->model();
		$this->assertSame( 1, Reassign::step( $model ) );
		$this->assertStringContainsString( 'Bridge at home', $model->asked[0] );
		$run = $this->expect( 200, 'GET', '/ki?newsroom={home}' )['run'];
		$this->assertSame( array( 'done', 2, 1 ), array( $run['status'], $run['done'], $run['hits'] ) );
		$this->assertNotEmpty( get_post_meta( $own, Suggest::META, true ) );
		foreach ( array( $moved, $other ) as $post ) {
			$this->assertSame( array( '', '' ), array( get_post_meta( $post, Suggest::META, true ), get_post_meta( $post, Reassign::CHECKED_META, true ) ) );
		}
		$this->assertSame( array( 'status' => '' ), $this->expect( 200, 'GET', '/ki?newsroom={general}' )['run'] );
		$this->expect( 409, 'POST', $path, array( 'newsroom' => '{home}' ) ); // Nothing left.
	}

	public function test_cancel_takes_effect_within_a_batch_and_the_run_can_go_on(): void {
		$this->connect();
		foreach ( array( 'One', 'Two', 'Three' ) as $title ) {
			$this->post( $title, $this->ids['source'] );
		}
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->expect( 200, 'POST', '/{topic}/zuordnung', array( 'newsroom' => '{home}' ) );
		$control = fn( int $status, string $action ): array => $this->expect(
			$status,
			'POST',
			'/zuordnung',
			array(
				'newsroom' => '{home}',
				'action'   => $action,
			)
		);
		$this->assertSame( 1, Reassign::step( $this->model( fn() => $control( 200, 'cancel' ) ) ) );
		$run     = $this->expect( 200, 'GET', '/ki?newsroom={home}' )['run'];
		$this->assertSame( array( 'cancelled', 1, 1 ), array( $run['status'], $run['done'], $run['hits'] ) );
		$this->assertSame( 0, Reassign::step( $this->model() ) );
		$control( 409, 'cancel' );
		$this->assertSame( 'running', $control( 200, 'resume' )['run']['status'] );
		$this->assertSame( 2, Reassign::step( $this->model() ) );
		$this->assertSame( 'done', $this->expect( 200, 'GET', '/ki?newsroom={home}' )['run']['status'] );
	}

	public function test_a_paused_run_names_no_connection_and_does_not_block_others(): void {
		$this->connect();
		$this->post( 'Bridge at home', $this->ids['source'] );
		$this->post( 'Strike elsewhere', $this->ids['foreign_source'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
		$this->expect( 200, 'POST', '/{topic}/zuordnung', array( 'newsroom' => '{home}' ) );
		Reassign::step(
			$this->model(
				static function (): void {
					throw new AiException( 'Secret connection: limit of secret-model reached' );
				}
			)
		);
		$run = $this->expect( 200, 'GET', '/ki?newsroom={home}' )['run'];
		$this->assertSame( 'paused', $run['status'] );
		$this->assertNotSame( '', $run['note'] );
		$this->expect( 409, 'POST', '/{topic}/zuordnung', array( 'newsroom' => '{home}' ) );
		$this->assertSame( 'running', $this->expect( 200, 'POST', '/{topic}/zuordnung', array( 'newsroom' => '{general}' ) )['run']['status'] );
		$this->assertSame( array( 'status' => 'elsewhere' ), $this->expect( 200, 'GET', '/ki?newsroom={home}' )['run'] );
	}

	public function test_no_run_without_the_ai(): void {
		$this->post( 'Bridge at home', $this->ids['source'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->expect( 503, 'POST', '/{topic}/zuordnung', array( 'newsroom' => '{home}' ) );
		$this->expect( 503, 'POST', '/beschreibungen', array( 'newsroom' => '{home}' ) );
		$this->assertSame( array(), Reassign::state() );
	}

	public function test_a_new_suggestion_keeps_the_waiting_ones(): void {
		$second = self::factory()->term->create_and_get( array( 'taxonomy' => Focus::TAXONOMY ) );
		$first  = get_term( $this->ids['topic'] );
		$post   = $this->post( 'Bridge at home', $this->ids['source'] );
		Suggest::handle( $post, array( $first->slug ) );
		Suggest::handle( $post, array( $second->slug ) );
		$this->assertSame( array( $first->slug, $second->slug ), get_post_meta( $post, Suggest::META, true ) );
	}

	public function test_descriptions_are_written_for_topics_of_the_newsroom(): void {
		$this->connect();
		$second = self::factory()->term->create( array( 'taxonomy' => Focus::TAXONOMY ) );
		wp_set_object_terms( $this->post( 'Bridge at home', $this->ids['source'] ), array( $this->ids['topic'] ), Focus::TAXONOMY );
		wp_set_object_terms( $this->post( 'Strike elsewhere', $this->ids['foreign_source'] ), array( $second ), Focus::TAXONOMY );
		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
		$this->assertSame( 1, $this->expect( 200, 'GET', '/ki?newsroom={home}' )['descriptions']['waiting'] );
		$state = $this->expect( 200, 'POST', '/beschreibungen', array( 'newsroom' => '{home}' ) )['descriptions'];
		$this->assertSame( array( 'running', 1 ), array( $state['status'], $state['total'] ) );
		$this->assertSame( array( $this->ids['topic'] ), DescribeNow::state()['queue'] );
		$other = $this->expect( 200, 'GET', '/ki?newsroom={general}' )['descriptions'];
		$this->assertSame( 'elsewhere', $other['status'] );
		$this->assertArrayNotHasKey( 'total', $other );
		$this->expect( 409, 'POST', '/beschreibungen', array( 'newsroom' => '{general}' ) );
		update_option( Description::OPTION, 0 );
		$this->expect( 409, 'POST', '/beschreibungen', array( 'newsroom' => '{general}' ) );
	}

	public function test_a_newsroom_must_be_named(): void {
		self::login( 'administrator' );
		$this->expect( 400, 'GET', '/ki' );
		$this->expect( 400, 'GET', '/ki?newsroom=999999' );
		$this->expect( 200, 'GET', '/ki?newsroom={home}' );
	}
}

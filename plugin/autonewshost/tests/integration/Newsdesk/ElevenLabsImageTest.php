<?php
/**
 * ElevenLabs as the image service, with made-up answers of the connector: nothing is ordered anywhere.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\OAuth\Store;
use Autonewshost\Newsdesk\OAuth\Token;
use Autonewshost\Newsdesk\Publish\Image\ElevenLabs;
use Autonewshost\Newsdesk\Publish\ImageOrders;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsdesk\Publish\ImageService;

/**
 * Choice of the service, credits, the daily limit, open and unclear orders.
 */
class ElevenLabsImageTest extends WP_UnitTestCase {

	/** @var array<int,string> Tools called, in order; "estimate" for a price question. */
	private array $calls = array();

	/** @var array<string,mixed> Answer per tool: array = JSON result, string = error text, null = no answer. */
	private array $answers = array();

	/** @var string[] Addresses of requests that were not the connector. */
	private array $others = array();

	public function set_up(): void {
		parent::set_up();
		$this->calls   = array();
		$this->others  = array();
		$this->answers = array(
			'account_get_usage'            => array(
				'tier'                            => 'free',
				'character_count'                 => 1000,
				'character_limit'                 => 10000,
				'next_character_count_reset_unix' => time() + DAY_IN_SECONDS,
			),
			'estimate'                     => array(
				'estimated_credits' => 40,
				'flow_id'           => 'flow1',
			),
			'creative_generate_image'      => array(
				'flow_id'     => 'flow1',
				'session_ids' => array( 's1' ),
			),
			'creative_get_flow_run_status' => array(
				'all_completed' => false,
				'has_failures'  => false,
			),
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 20, 3 );
		add_filter( 'anh_nd_elevenlabs_wait', '__return_zero' );
	}

	public function answer( $response, $args, $url ) {
		if ( str_ends_with( $url, '/made.png' ) ) {
			return $response; // picture() answers.
		}
		if ( ! str_contains( $url, 'elevenlabs.io' ) ) {
			$this->others[] = $url;
			return new WP_Error( 'blocked', 'no network in this test' );
		}
		$in = json_decode( $args['body'], true );
		if ( 'initialize' === $in['method'] ) {
			return $this->json( array( 'result' => array() ) );
		}
		if ( 'tools/call' !== $in['method'] ) {
			return $this->json( array( 'result' => array() ) );
		}
		$name = $in['params']['name'];
		if ( ! empty( $in['params']['arguments']['estimate_only'] ) ) {
			$name = 'estimate';
		}
		$this->calls[] = $name;
		$answer        = $this->answers[ $name ];
		if ( null === $answer ) {
			return new WP_Error( 'timeout', 'Operation timed out' );
		}
		return $this->json(
			array(
				'result' => array(
					'isError' => is_string( $answer ),
					'content' => array(
						array(
							'type' => 'text',
							'text' => is_string( $answer ) ? $answer : wp_json_encode( $answer ),
						),
					),
				),
			)
		);
	}

	private function json( array $body ): array {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $body ),
			'headers'  => array(),
		);
	}

	private function sign_in( int $expires = 0 ): void {
		$k = Connectors::save( new Connector( '', 'elevenlabs', 'ElevenLabs', false, 'https://api.elevenlabs.io/v1/mcp-creative' ) );
		Store::save_client( $k->id, array( 'token_endpoint' => '' ), 'client' );
		Store::save_token( $k->id, new Token( 'access-SECRET-123', '', $expires ) );
	}

	private function connection( string $driver, array $settings = array(), ?int $limit = 5, int $order = 1 ): Connection {
		return Repository::save( new Connection( '', $driver, $driver, true, array( 'image' ), $settings, $limit, null, $order ) );
	}

	private function order( int $post ): ?array {
		$method = new ReflectionMethod( Images::class, 'generate' );
		$method->setAccessible( true );
		return $method->invoke( null, $post, 'Empty street in the rain', 'Wien' );
	}

	/** A published post of an event whose check allows an AI image. */
	private function story(): array {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'checks' ),
			array(
				'details' => wp_json_encode(
					array(
						'image_ok'    => true,
						'image_scene' => 'empty town hall in daylight',
					)
				),
			)
		);
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'headline' => 'Budget approved',
				'title'    => 'Budget approved',
				'check_id' => (int) $wpdb->insert_id,
			)
		);
		$event = (int) $wpdb->insert_id;
		$post  = self::factory()->post->create( array( 'post_title' => 'Budget approved' ) );
		update_post_meta( $post, '_anh_nd_event_id', $event );
		update_option(
			Images::STAGES_OPTION,
			array(
				'ai'      => true,
				'source'  => false,
				'commons' => false,
				'focus'   => false,
			)
		);
		return array( $post, $event );
	}

	public function picture( $response, $args, $url ) {
		if ( ! str_ends_with( $url, '/made.png' ) ) {
			return $response;
		}
		$img = imagecreatetruecolor( 1280, 720 );
		imagepng( $img, $args['filename'] );
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '',
			'headers'  => array(),
		);
	}

	public function test_a_slow_image_is_fetched_later_and_marked(): void {
		$this->sign_in();
		$this->connection( ElevenLabs::id() );
		list( $post, $event ) = $this->story();
		Images::ensure( $post, $event );
		$this->assertSame( 'pending', ImageOrders::get( $post )['state'] );
		$this->assertTrue( Images::is_default( (int) get_post_thumbnail_id( $post ) ), 'the post has the default image meanwhile' );
		Images::ensure( $post, $event, true );
		$this->assertCount( 1, array_keys( $this->calls, 'creative_generate_image', true ), 'not ordered again' );

		Images::collect( $post ); // Still being made.
		$this->assertSame( 'pending', ImageOrders::get( $post )['state'] );

		$this->answers['creative_get_flow_run_status'] = array(
			'all_completed'    => true,
			'generation_links' => array( array( 'url' => 'https://api.elevenlabs.io/made.png' ) ),
		);
		add_filter( 'pre_http_request', array( $this, 'picture' ), 30, 3 );
		Images::collect( $post );
		$image = (int) get_post_thumbnail_id( $post );
		$this->assertSame( 'ai', get_post_meta( $image, Images::META, true ) );
		$this->assertSame( ElevenLabs::id(), get_post_meta( $image, '_anh_nd_image_provider', true ) );
		$this->assertSame( array(), ImageOrders::get( $post ) );
	}

	public function test_without_a_usable_service_the_post_stays_and_the_reason_is_noted(): void {
		$this->connection( ElevenLabs::id() ); // Not signed in.
		list( $post, $event ) = $this->story();
		Images::ensure( $post, $event );
		$this->assertTrue( Images::is_default( (int) get_post_thumbnail_id( $post ) ) );
		$this->assertStringContainsString( 'Not signed in', $this->error() );
	}

	private function error(): string {
		return (string) ( get_option( Images::ERROR_OPTION )['message'] ?? '' );
	}

	public function test_only_the_chosen_service_gets_the_order_even_when_it_fails(): void {
		$this->sign_in();
		$eleven = $this->connection( ElevenLabs::id(), array(), 5, 1 );
		$this->connection( 'fal', array( 'key' => 'fal-key' ), 5, 2 );
		ImageService::adopt();
		$this->assertSame( $eleven->id, get_option( ImageService::OPTION ), 'the first in turn is chosen' );
		$this->answers['creative_generate_image'] = 'something went wrong';
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertStringContainsString( 'something went wrong', $this->error() );
		$this->assertSame( array(), $this->others, 'fal is not asked' );
		$this->assertSame( array( $eleven->id ), array_map( static fn( Connection $c ): string => $c->id, Images::usable() ) );
	}

	public function test_a_deleted_choice_is_not_replaced(): void {
		$this->sign_in();
		$eleven = $this->connection( ElevenLabs::id() );
		$this->connection( 'fal', array( 'key' => 'fal-key' ), 5, 2 );
		$this->assertTrue( ImageService::choose( $eleven->id ) );
		Repository::delete( $eleven->id );
		$this->assertSame( array(), Images::usable() );
		$this->assertStringContainsString( 'does not exist', ImageService::blocker() );
	}

	public function test_too_few_credits_order_nothing_and_count_nothing(): void {
		$this->sign_in();
		$c = $this->connection( ElevenLabs::id() );
		$this->answers['account_get_usage']['character_count'] = 9990;
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertSame( array( 'account_get_usage', 'estimate' ), $this->calls );
		$this->assertStringContainsString( 'Not enough credits', $this->error() );
		$this->assertSame( 0, Usage::today( $c )['calls'] );
	}

	public function test_unknown_credits_or_price_order_nothing(): void {
		$this->sign_in();
		$this->connection( ElevenLabs::id() );
		$this->answers['account_get_usage'] = array( 'tier' => 'free' );
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->answers['account_get_usage'] = array(
			'character_count' => 0,
			'character_limit' => 10000,
		);
		$this->answers['estimate']          = array( 'needs_confirmation' => false );
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertNotContains( 'creative_generate_image', $this->calls );
		$this->assertStringContainsString( 'price', $this->error() );
	}

	public function test_the_daily_limit_of_the_connection_stops_further_orders(): void {
		$this->sign_in();
		$this->connection( ElevenLabs::id(), array(), 1 );
		$this->order( self::factory()->post->create() );
		$this->assertSame( array(), Images::usable() );
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertCount( 1, array_keys( $this->calls, 'creative_generate_image', true ) );
	}

	public function test_the_daily_limit_of_elevenlabs_pauses_the_service(): void {
		$this->sign_in();
		$c                                        = $this->connection( ElevenLabs::id() );
		$this->answers['creative_generate_image'] = 'daily_generation_limit_reached';
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertGreaterThan( time(), StatusStore::meta( $c->id )['paused_until'] );
		$this->assertSame( array(), Images::usable() );
		$this->assertStringContainsString( 'daily limit', ImageService::blocker() );
	}

	public function test_an_expired_sign_in_is_named(): void {
		$this->sign_in( time() - 10 );
		$this->connection( ElevenLabs::id() );
		$this->assertNull( $this->order( self::factory()->post->create() ) );
		$this->assertStringContainsString( 'sign-in has expired', $this->error() . ImageService::blocker() );
		$this->assertNotContains( 'creative_generate_image', $this->calls );
	}

	public function test_a_slow_image_is_kept_for_later_and_not_ordered_again(): void {
		$this->sign_in();
		$c    = $this->connection( ElevenLabs::id() );
		$post = self::factory()->post->create();
		$made = $this->order( $post );
		$this->assertSame( array( 's1' ), $made['pending']['session_ids'] );
		ImageOrders::pending( $post, $made['pending'] );
		$this->assertNotFalse( wp_next_scheduled( ImageOrders::HOOK, array( $post ) ) );
		$this->assertSame( 'pending', ImageOrders::get( $post )['state'] );
		$this->assertSame( $c->id, ImageOrders::get( $post )['connection'] );
	}

	public function test_an_unclear_order_is_marked_and_never_sent_again(): void {
		$this->sign_in();
		$this->connection( ElevenLabs::id() );
		$post                                     = self::factory()->post->create();
		$this->answers['creative_generate_image'] = null;
		$this->assertNull( $this->order( $post ) );
		$this->assertSame( 'unclear', ImageOrders::get( $post )['state'] );
		$this->assertStringContainsString( 'not placed again', $this->error() );
	}

	public function test_the_status_costs_nothing_and_shows_the_credits(): void {
		$this->sign_in();
		$c = $this->connection( ElevenLabs::id() );
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 20 );
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				$in = json_decode( $args['body'], true );
				if ( 'tools/list' === $in['method'] ) {
					return $this->json( array( 'result' => array( 'tools' => array( array( 'name' => 'account_get_usage' ), array( 'name' => 'creative_generate_image' ), array( 'name' => 'creative_get_flow_run_status' ) ) ) ) );
				}
				return $this->answer( $response, $args, $url );
			},
			20,
			3
		);
		$status = ( new ElevenLabs() )->status( $c );
		$this->assertSame( 'ok', $status->state );
		$this->assertSame( 10000.0, $status->quota->limit );
		$this->assertStringContainsString( 'free', $status->account );
		$this->assertSame( array( 'account_get_usage' ), $this->calls );
	}
}

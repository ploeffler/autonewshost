<?php
/**
 * Credit of the OpenHands account and the switch "Use for videos", with simulated answers.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB -- test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs as Queued;
use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Api;
use Autonewshost\Newsdesk\Api\Jobs;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Module;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\OpenHands\NewsdeskJobs;
use Autonewshost\Render\OpenHands\Renderer;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;
use Autonewshost\Approval\Episode;

require_once __DIR__ . '/ApprovedEpisode.php';
require_once __DIR__ . '/MockRenderer.php';

/**
 * The real newsdesk jobs and the real renderer; only OpenHands itself and this server are played.
 */
class OpenHandsCreditTest extends WP_UnitTestCase {

	use ApprovedEpisode;

	private const PAID = 'openhands/claude-sonnet-5';

	/** Credit of the account. */
	private float $usd = 0.0;

	/** Sessions that are running. */
	private int $sessions = 0;

	/** Answer to the start of a conversation. */
	private int $start = 200;

	/** @var array<int,array<string,mixed>> Bodies of started conversations. */
	private array $started = array();

	/** @var string[] Keys the conversation of a job was asked with. */
	private array $asked = array();

	/** @var array<int,array<string,mixed>> Events after the message of the job. */
	private array $events = array();

	/** @var callable|null Called when the credit is read. */
	private $on_credit = null;

	private MockRenderer $local;

	/** @var Autonewshost\Render\Core\Renderer[] */
	private array $renderers;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		delete_transient( Renderer::UNAVAILABLE );
		$this->newsroom  = Repository::find( 'allgemein' )->id;
		$this->local     = new MockRenderer( 'local' );
		$this->renderers = array( new Renderer( new NewsdeskJobs() ), $this->local );
		add_filter( 'anh_renderers', fn(): array => $this->renderers, 99 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		update_option( OpenHands::OPT_CONVERSATION, 'anchor' );
		Module::register();
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	/** OpenHands Cloud and its sandbox. */
	public function answer( $pre, $args, $url ): array {
		$post = 'POST' === $args['method'];
		$code = 200;
		$data = array();
		if ( str_contains( $url, '/api/billing/credits' ) ) {
			$data = array( 'credits' => $this->usd );
			if ( $this->on_credit ) {
				( $this->on_credit )();
			}
		} elseif ( str_contains( $url, '/users/me' ) ) {
			$data = array( 'email' => 'a@example.org' );
		} elseif ( str_contains( $url, '/app-conversations/search' ) ) {
			$data = array( 'items' => array_fill( 0, $this->sessions, array( 'execution_status' => 'running' ) ) );
		} elseif ( str_contains( $url, '/events/search' ) ) {
			$text = $this->started ? end( $this->started )['initial_message']['content'][0]['text'] : '';
			$data = array(
				'items' => array_merge(
					array(
						array(
							'id'          => 'e0',
							'timestamp'   => '1',
							'source'      => 'user',
							'kind'        => 'MessageEvent',
							'llm_message' => array( 'content' => array( array( 'type' => 'text', 'text' => $text ) ) ), // phpcs:ignore WordPress.Arrays
						),
					),
					$this->events
				),
			);
		} elseif ( str_contains( $url, '/send-message' ) ) {
			// Since #557 the job message is a message in the fixed conversation "Video", not the
			// first message of a conversation of its own.
			$body           = json_decode( $args['body'], true );
			$this->events[] = array(
				'id'          => 'm' . count( $this->events ),
				'timestamp'   => '1.5',
				'source'      => 'user',
				'kind'        => 'MessageEvent',
				'llm_message' => array( 'content' => array( array( 'type' => 'text', 'text' => (string) ( $body['content'][0]['text'] ?? '' ) ) ) ), // phpcs:ignore WordPress.Arrays
			);
			$data           = array( 'success' => true );
		} elseif ( $post && str_ends_with( $url, '/api/v1/app-conversations' ) ) {
			$code = $this->start;
			$data = 200 === $code ? array( 'app_conversation_id' => 'job-conversation' ) : array( 'detail' => 'Payment required' );
			if ( 200 === $code ) {
				$this->started[] = json_decode( $args['body'], true );
			}
		} elseif ( str_contains( $url, '/app-conversations?ids=' ) ) {
			if ( str_contains( $url, 'job-conversation' ) ) {
				$this->asked[] = $args['headers']['Authorization'];
			}
			$data = array(
				array(
					'sandbox_id'       => 'box',
					'sandbox_status'   => 'RUNNING',
					'conversation_url' => 'https://box.example.org/api/conversations/x',
					'session_api_key'  => 'session',
				),
			);
		} elseif ( str_contains( $url, 'execute_bash_command' ) ) {
			$data = array( 'exit_code' => 0, 'stdout' => '' ); // phpcs:ignore WordPress.Arrays
		}
		return array(
			'response' => array( 'code' => $code ),
			'body'     => (string) wp_json_encode( $data ),
			'headers'  => array(),
		);
	}

	private function connect( string $model, array $settings = array(), string $id = 'openhands-1' ): Connection {
		return Connections::save( new Connection( $id, 'openhands', 'OpenHands', true, array( 'check' ), array_filter( array( 'llm_model' => $model ) ) + $settings + array( 'api_key' => 'key-' . $id ) ) );
	}

	/** One run that starts with an approved episode. */
	private function made( array $speakers = array() ): Episode {
		$e = $this->approved( $speakers );
		$this->runner()->run();
		return $e;
	}

	private function row( Episode $e ): array {
		return Queued::get( (int) State::read( $e->id )['job_id'] );
	}

	private function passed_on( Episode $e ): int {
		return count( array_keys( array_column( Log::of( 'episode', $e->id, 500 ), 'action' ), 'render_passed_on', true ) );
	}

	/** @return array<string,array{0:string,1:float,2:bool,3?:array<string,string>}> Model, credit, whether it starts, settings. */
	public static function models(): array {
		return array(
			'free'              => array( OpenHands::FREE_MODELS[0], 0.0, true ),
			'other free'        => array( OpenHands::FREE_MODELS[1], 0.0, true ),
			'own key'           => array( 'anthropic/claude-sonnet-5', 0.0, true ),
			'account default'   => array( '', 0.0, true ),
			'paid, no credit'   => array( self::PAID, 0.0, false ),
			'paid, in the red'  => array( self::PAID, -1.0, false ),
			'paid, with credit' => array( self::PAID, 5.0, true ),
			'own server'        => array( self::PAID, 0.0, true, array( 'base_url' => 'https://oh.example.org' ) ),
		);
	}

	/** @dataProvider models */
	public function test_check_and_start_agree_about_the_credit( string $model, float $usd, bool $starts, array $settings = array() ): void {
		$this->usd = $usd;
		$c         = $this->connect( $model, $settings );
		$this->assertSame( $starts ? 'ok' : 'no_credit', ( new OpenHands( $c ) )->verify()['code'] );

		$this->renderers = array( $this->renderers[0] );
		$e               = $this->made();
		$job             = Api::job( $this->row( $e )['remote_id'] );
		$this->assertSame( $starts ? 'running' : 'queued', $job['status'], (string) wp_json_encode( $job ) );
		$this->assertCount( $starts ? 1 : 0, $this->started );
		if ( $starts ) {
			$this->assertSame( $model, $this->started[0]['llm_model'] ?? '' );
			$this->assertSame( '', $job['hold'] );
		}
	}

	public function test_without_credit_this_server_takes_over_in_the_same_run(): void {
		$this->connect( self::PAID );
		$e = $this->made();
		$this->assertCount( 1, $this->local->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
		$this->assertSame( array(), $this->started );
		$this->assertSame( 1, $this->passed_on( $e ) );
		$this->assertSame( array( 'cancelled' ), array_column( Jobs::recent(), 'status' ), 'Nothing is left waiting at OpenHands.' );
	}

	public function test_without_another_way_it_waits_and_names_model_and_remedy(): void {
		$this->connect( self::PAID );
		$this->renderers = array( $this->renderers[0] );
		$e               = $this->made();
		$row             = $this->row( $e );
		$this->assertStringContainsString( self::PAID, $row['error'] );
		$this->assertStringContainsString( 'free model', $row['error'] );
		$this->assertSame( 0, $row['attempts'] );
		$this->assertNotEmpty( State::read( $e->id )['waiting_since'] );

		$this->usd = 5.0;
		$this->later();
		$this->runner()->run();
		$this->assertCount( 1, $this->started, 'It goes on as soon as there is credit.' );
	}

	public function test_a_server_with_sound_only_does_not_take_over(): void {
		$this->connect( self::PAID );
		$this->local->formats = array( Availability::AUDIO );
		$e                    = $this->made();
		$this->assertSame( array(), $this->local->jobs );
		$this->assertStringContainsString( self::PAID, $this->row( $e )['error'] );

		// If sound is what the show wants, sound is enough.
		add_filter( 'anh_render_format', static fn(): string => Availability::AUDIO );
		$this->later();
		$this->runner()->run();
		$this->assertCount( 1, $this->local->jobs );
	}

	public function test_several_speakers_wait_if_the_other_way_has_only_one_voice(): void {
		$this->connect( self::PAID );
		$staff           = Repository::staff( $this->newsroom );
		$single          = new class() implements Autonewshost\Render\Core\Renderer {
			public int $jobs = 0;
			public function id(): string {
				return 'local';
			}
			public function available(): Availability {
				return new Availability( true );
			}
			public function submit( Autonewshost\Render\Core\RenderJob $job ): string {
				++$this->jobs;
				return 'x';
			}
			public function poll( string $remote ): Autonewshost\Render\Core\Status {
				return new Autonewshost\Render\Core\Status( 'running' );
			}
			public function fetch( string $remote ): Autonewshost\Render\Core\Result {
				throw new RuntimeException();
			}
			public function cancel( string $remote ): void {}
		};
		$this->renderers = array( $this->renderers[0], $single );
		$e               = $this->made( array( $staff[0]->id, $staff[1]->id ) );
		$this->assertSame( 0, $single->jobs );
		$this->assertStringContainsString( self::PAID, $this->row( $e )['error'] );

		$this->made();
		$this->assertSame( 1, $single->jobs, 'One speaker is fine.' );
	}

	public function test_too_many_sessions_stay_an_ordinary_wait(): void {
		$this->connect( self::PAID );
		$this->sessions = OpenHands::MAX_RUNNING;
		$e              = $this->made();
		$this->assertSame( array(), $this->local->jobs );
		$this->assertStringContainsString( 'too many OpenHands sessions', $this->row( $e )['error'] );
		$this->assertSame( '', Api::job( $this->row( $e )['remote_id'] )['hold'] );
	}

	public function test_a_paid_way_that_was_passed_over_gets_no_second_chance(): void {
		$this->connect( self::PAID );
		$avatar          = new MockRenderer( 'avatar' );
		$avatar->ok      = false; // The daily limit is reached.
		$this->on_credit = static function () use ( $avatar ): void {
			$avatar->ok = true;
		};
		add_filter( 'anh_renderer_order', static fn(): array => array( 'avatar', 'openhands', 'local' ), 99 );

		$this->renderers = array( $this->renderers[0], $avatar );
		$e               = $this->made();
		$this->assertSame( array(), $avatar->jobs );
		$this->assertSame( 0, $this->passed_on( $e ) );

		$avatar->ok        = false;
		$this->renderers[] = $this->local;
		$this->later();
		$this->runner()->run();
		$this->assertTrue( $avatar->ok );
		$this->assertSame( array(), $avatar->jobs );
		$this->assertCount( 1, $this->local->jobs );
	}

	public function test_if_the_other_way_fails_too_openhands_is_asked_again(): void {
		$this->connect( self::PAID );
		$this->local->state = 'failed';
		$e                  = $this->made();
		for ( $i = 0; $i < 4; $i++ ) {
			$this->later();
			$this->runner()->run();
		}
		$this->assertCount( 2, $this->local->jobs );
		$this->assertSame( 1, $this->passed_on( $e ) );
		$this->assertSame( Queued::QUEUED, $this->row( $e )['status'] );
		$this->usd = 5.0;
		$this->later();
		$this->runner()->run();
		$this->assertCount( 1, $this->started );
	}

	public function test_a_refusal_at_the_start_or_in_the_run_names_the_credit_and_passes_on(): void {
		$this->connect( '' );
		$this->start = 402;
		$e           = $this->made();
		$this->assertCount( 1, $this->local->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
		$this->assertStringContainsString( 'the account default', Jobs::recent()[0]['error'] );

		$this->start  = 200;
		$this->events = array(
			array(
				'id'        => 'e1',
				'timestamp' => '2',
				'source'    => 'environment',
				'kind'      => 'ConversationErrorEvent',
				'code'      => 'LLMError',
				'detail'    => 'Insufficient credit',
			),
		);
		$e            = $this->made();
		$this->later();
		$this->runner()->run();
		$this->assertCount( 2, $this->local->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
		$this->assertSame( '', OpenHands::trouble(), 'The base session has another model.' );

		// Nobody else is there: it counts as a failed attempt with the reason.
		$this->renderers = array( $this->renderers[0] );
		$e               = $this->made();
		$this->later();
		$this->runner()->run();
		$this->assertSame( array( 'openhands' => 1 ), State::read( $e->id )['tries'] );
		$this->assertStringContainsString( 'credit', State::read( $e->id )['error'] );
	}

	public function test_a_connection_without_the_setting_makes_videos_and_switched_off_none(): void {
		$this->connect( OpenHands::FREE_MODEL );
		$this->made();
		$this->assertCount( 1, $this->started );

		$this->connect( OpenHands::FREE_MODEL, array( 'videos' => '0' ) );
		$this->assertFalse( $this->renderers[0]->available()->ok );
		$this->assertStringContainsString( 'Use for videos', $this->renderers[0]->available()->reason );
		$this->made();
		$this->assertCount( 1, $this->started );
		$this->assertCount( 1, $this->local->jobs );
		$this->assertSame( 'anh_nd_videos_off', Api::job_create( self::request( array( 'purpose' => 'video' ) ) )->get_error_code() );
		$this->assertSame( 'queued', Api::job_create( self::request() )['status'], 'Other jobs still go there.' );
	}

	public function test_switching_off_stops_waiting_videos_but_not_running_ones(): void {
		$this->connect( self::PAID, array(), 'openhands-1' );
		$waiting   = Api::job( Api::job_create( self::request( array( 'purpose' => 'video' ) ) )['id'] );
		$this->usd = 5.0;
		$running   = Api::job( Api::job_create( self::request( array( 'purpose' => 'video' ) ) )['id'] );
		$this->assertSame( array( 'queued', 'running' ), array( $waiting['status'], $running['status'] ) );

		$this->connect( self::PAID, array( 'videos' => '0' ), 'openhands-1' );
		$this->connect( self::PAID, array( 'videos' => '0' ), 'openhands-2' );
		Registry::set_active( 'openhands-2' );
		$this->assertSame( 'failed', Api::job( $waiting['id'] )['status'] );
		$this->asked = array();
		$this->assertSame( 'running', Api::job( $running['id'] )['status'] );
		$this->assertSame( array( 'Bearer key-openhands-1' ), array_values( array_unique( $this->asked ) ), 'It stays with its connection.' );
	}

	public function test_videos_go_to_the_connection_that_makes_them(): void {
		$this->connect( OpenHands::FREE_MODEL, array( 'videos' => '0' ), 'openhands-1' );
		$this->connect( OpenHands::FREE_MODELS[1], array(), 'openhands-2' );
		Registry::set_active( 'openhands-1' );
		$this->made();
		$this->assertSame( OpenHands::FREE_MODELS[1], $this->started[0]['llm_model'] );
	}

	/** The show page asks the limit of the connection that makes the videos, not of another one. */
	public function test_readiness_looks_at_the_connection_that_makes_the_videos(): void {
		$show = Template::get(
			(int) Template::save(
				array(
					'title'       => 'Sendung',
					'newsroom_id' => $this->newsroom,
				)
			)
		);
		$way  = static fn(): bool => array_column( Readiness::of( $show )['ways'], 'ok', 'id' )['openhands'];
		foreach ( array( 'openhands-1', 'openhands-2' ) as $spent ) {
			$c = $this->connect( OpenHands::FREE_MODEL, array( 'videos' => 'openhands-1' === $spent ? '0' : '1' ), $spent );
			Connections::save( $c->with_limit_calls( 1 ) );
			Usage::record( $c );
		}
		$this->connect( OpenHands::FREE_MODEL, array(), 'openhands-3' );
		Registry::set_active( 'openhands-1' );
		$this->assertFalse( $way(), 'The next one for videos is used up.' );

		Connections::delete( 'openhands-2' );
		$this->assertTrue( $way(), 'The active one is used up, but makes no videos.' );
	}

	public function test_the_form_stores_the_switch(): void {
		$c = $this->connect( OpenHands::FREE_MODEL );
		$this->assertTrue( OpenHands::makes_videos( Editor::apply( $c, array( 'enabled' => '1', 'f' => array() ) ) ) ); // phpcs:ignore WordPress.Arrays
		foreach ( array( '0' => false, '1' => true, '<b>' => true ) as $value => $on ) { // phpcs:ignore WordPress.Arrays
			$this->assertSame( $on, OpenHands::makes_videos( Editor::apply( $c, array( 'enabled' => '1', 'f' => array( 'videos' => (string) $value ) ) ) ) ); // phpcs:ignore WordPress.Arrays
		}
	}

	private static function request( array $over = array() ): array {
		return $over + array(
			'caller' => 'other-plugin',
			'task'   => 'Read the text aloud.',
			'output' => array( 'filename' => 'news.mp3' ),
		);
	}
}

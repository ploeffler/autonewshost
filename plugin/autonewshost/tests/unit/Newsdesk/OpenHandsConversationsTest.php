<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\Api\Jobs;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

/**
 * #557: the three fixed conversations per sender, their renewal, the waiting task per
 * conversation and the clean-up after a job. Every HTTP answer is faked; nothing real runs.
 */
final class OpenHandsConversationsTest extends TestCase {

	private int $time = 1000000;

	/** @var array<int,array{method:string,url:string,args:array<string,mixed>}> */
	private array $calls = array();

	/** @var array<string,array<string,mixed>> */
	private array $records = array();

	/** @var array<int,string> */
	private array $created = array();

	/** @var array<int,string> */
	private array $deleted = array();

	/** @var array<string,string> */
	private array $patched = array();

	/** @var array<int,array{0:string,1:string}> */
	private array $sent = array();

	/** @var array<int,string> */
	private array $titles = array();

	/** @var array<int,array<string,mixed>> */
	private array $bodies = array();

	/** @var string[] Conversations that answer 404 when a message is sent. */
	private array $gone = array();

	/** @var array<int,string> */
	private array $commands = array();

	/** @var array<string,array<int,string>> */
	private array $answers = array();

	/** @var array<string,array<int,array<int,array{0:string,1:string}>>> */
	private array $older = array();

	/** @var array<string,array<int,array{0:string,1:string}>> */
	private array $log = array();

	private int $counter = 0;

	private int $sandboxes = 0;

	private int $fail_create = 0;

	private int $fail_delete = 0;

	protected function setUp(): void {
		anh_nd_test_reset();
		update_option( 'blogname', 'Sender' );
		$this->time = 1000000;
		OpenHands::$clock   = fn(): int => $this->time;
		OpenHands::$sleeper = function ( int $seconds ): void {
			$this->time += $seconds;
		};
		update_option( OpenHands::OPT_SANDBOX, 'sb-1' );
		update_option( OpenHands::OPT_CONVERSATION, 'conv-1' );
		$this->records['conv-1'] = $this->record( 'conv-1', 'sb-1' );
		$this->created[]         = 'conv-1';
		$this->mock();
	}

	protected function tearDown(): void {
		OpenHands::$clock   = null;
		OpenHands::$sleeper = null;
	}

	/**
	 * Answers every request through the pre_http_request filter, as WordPress does.
	 */
	private function mock(): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$method        = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
				$this->calls[] = array(
					'method' => $method,
					'url'    => $url,
					'args'   => $args,
				);
				return $this->answer( $method, (string) $url, $args );
			},
			10,
			3
		);
	}

	/**
	 * @param mixed $data Body.
	 */
	private function body( $data, int $code = 200 ): array {
		return array(
			'headers'  => array(),
			'body'     => is_string( $data ) ? $data : (string) wp_json_encode( $data ),
			'response' => array( 'code' => $code ),
		);
	}

	private function answer( string $method, string $url, array $args ): array {
		if ( str_contains( $url, '/api/v1/users/me' ) ) {
			return $this->body( array( 'id' => 'user' ) );
		}
		if ( str_contains( $url, '/api/quota/status' ) ) {
			return $this->body(
				array(
					'daily_limit' => 100,
					'used_today'  => 0,
				)
			);
		}
		if ( str_contains( $url, '/api/v1/app-conversations/search' ) ) {
			return $this->body( array( 'items' => array() ) );
		}
		if ( str_contains( $url, '/api/v1/app-conversations/start-tasks' ) ) {
			return $this->body( array( array( 'status' => 'READY' ) ) );
		}
		if ( str_contains( $url, '/send-message' ) ) {
			return $this->send_message( $url, $args );
		}
		if ( str_contains( $url, '/events/search' ) ) {
			return $this->events_page( $url );
		}
		if ( str_contains( $url, 'execute_bash_command' ) ) {
			$data             = json_decode( (string) ( $args['body'] ?? '' ), true );
			$this->commands[] = (string) ( $data['command'] ?? '' );
			return $this->body(
				array(
					'exit_code' => 0,
					'stdout'    => '',
				)
			);
		}
		if ( str_contains( $url, '/interrupt' ) ) {
			return $this->body( array( 'ok' => true ) );
		}
		if ( 'POST' === $method && str_ends_with( $url, '/api/v1/sandboxes' ) ) {
			++$this->sandboxes;
			return $this->body( array( 'id' => 'sb-' . ( 1 + $this->sandboxes ) ) );
		}
		if ( str_contains( $url, '/resume' ) ) {
			return $this->body( array( 'ok' => true ) );
		}
		if ( 'POST' === $method && str_ends_with( $url, '/api/v1/app-conversations' ) ) {
			return $this->create( $args );
		}
		if ( str_contains( $url, '/api/v1/app-conversations?ids=' ) ) {
			$id = rawurldecode( (string) substr( $url, (int) strpos( $url, 'ids=' ) + 4 ) );
			return $this->body( isset( $this->records[ $id ] ) ? array( $this->records[ $id ] ) : array() );
		}
		if ( preg_match( '#/api/v1/app-conversations/([A-Za-z0-9._-]+)$#', $url, $m ) ) {
			return $this->one( $method, $m[1], $args );
		}
		return $this->body( array() );
	}

	private function create( array $args ): array {
		if ( $this->fail_create > 0 ) {
			--$this->fail_create;
			return $this->body( array( 'detail' => 'refused' ), 500 );
		}
		$body    = json_decode( (string) ( $args['body'] ?? '' ), true );
		$id      = 'conv-' . ( 1 + count( $this->created ) );
		$this->created[]  = $id;
		$this->titles[]   = (string) ( $body['title'] ?? '' );
		$this->bodies[]   = (array) $body;
		$this->records[ $id ] = $this->record( $id, (string) ( $body['sandbox_id'] ?? 'sb-1' ) );
		return $this->body( array( 'app_conversation_id' => $id ) );
	}

	private function one( string $method, string $id, array $args ): array {
		if ( 'DELETE' === $method ) {
			if ( $this->fail_delete > 0 ) {
				--$this->fail_delete;
				return $this->body( array( 'detail' => 'busy' ), 500 );
			}
			$this->deleted[] = $id;
			unset( $this->records[ $id ] );
			return $this->body( array( 'ok' => true ) );
		}
		if ( 'PATCH' === $method ) {
			$data                 = json_decode( (string) ( $args['body'] ?? '' ), true );
			$this->patched[ $id ] = (string) ( $data['title'] ?? '' );
			return $this->body( array( 'ok' => true ) );
		}
		return isset( $this->records[ $id ] ) ? $this->body( array( $this->records[ $id ] ) ) : $this->body( array( 'detail' => 'gone' ), 404 );
	}

	private function send_message( string $url, array $args ): array {
		preg_match( '#/app-conversations/([A-Za-z0-9._-]+)/send-message#', $url, $m );
		$id   = $m[1] ?? '';
		if ( in_array( $id, $this->gone, true ) ) {
			return $this->body( array( 'detail' => 'gone' ), 404 );
		}
		$body = json_decode( (string) ( $args['body'] ?? '' ), true );
		$text = (string) ( $body['content'][0]['text'] ?? '' );
		$this->sent[] = array( $id, $text );
		$log          = $this->log[ $id ] ?? array();
		$log[]        = array( 'user', $text, 2000000 + ++$this->counter );
		$answer       = $this->answers[ $id ] ?? array();
		if ( $answer ) {
			$log[] = array( 'agent', (string) array_shift( $this->answers[ $id ] ), 2000000 + ++$this->counter );
		}
		$this->log[ $id ] = $log;
		return $this->body( array( 'success' => true ) );
	}

	private function events_page( string $url ): array {
		preg_match( '#/conversation/([A-Za-z0-9._-]+)/events/search#', $url, $m );
		$id    = $m[1] ?? '';
		$pages = array( array_reverse( $this->log[ $id ] ?? array() ) );
		foreach ( $this->older[ $id ] ?? array() as $page ) {
			$pages[] = $page;
		}
		$at    = preg_match( '/page_id=(\d+)/', $url, $p ) ? (int) $p[1] : 0;
		$items = array();
		foreach ( $pages[ $at ] ?? array() as $n => $event ) {
			++$this->counter;
			$at_time = (int) ( $event[2] ?? ( 1000000 + $at * 100 + $n ) );
			$items[] = array(
				'id'          => 'e' . $this->counter,
				'timestamp'   => gmdate( 'Y-m-d\TH:i:s', $at_time ) . sprintf( '.%06d', $at_time % 1000000 ),
				'source'      => $event[0],
				'kind'        => 'MessageEvent',
				'llm_message' => array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $event[1],
						),
					),
				),
			);
		}
		return $this->body(
			array(
				'items'        => $items,
				'next_page_id' => isset( $pages[ $at + 1 ] ) ? (string) ( $at + 1 ) : null,
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function record( string $id, string $sandbox ): array {
		return array(
			'id'                  => $id,
			'sandbox_id'          => $sandbox,
			'sandbox_status'      => 'RUNNING',
			'conversation_url'    => 'https://sb.example/api/conversations/' . $id,
			'session_api_key'     => 'key',
			'conversation_ui_url' => 'https://app.example/' . $id,
		);
	}

	private function provider(): OpenHands {
		return new OpenHands(
			Connection::from_array(
				array(
					'id'          => 'openhands-1',
					'driver'      => 'openhands',
					'label'       => 'OH',
					'purposes'    => array( 'check' ),
					'limit_calls' => 100,
					'settings'    => array(
						'base_url' => 'https://oh.example',
						'api_key'  => 'oh-key-0123456789',
					),
				)
			)
		);
	}

	/**
	 * Puts a connection into the registry, so that Jobs finds it.
	 */
	private function register(): void {
		Repository::save(
			new Connection(
				'openhands-1',
				'openhands',
				'OpenHands',
				true,
				array( 'check' ),
				array(
					'base_url' => 'https://oh.example',
					'api_key'  => 'oh-key-0123456789',
				)
			)
		);
		add_filter( 'anh_nd_connection_drivers', static fn( $d ) => $d + array( 'openhands' => OpenHands::class ) );
	}

	/**
	 * @return array<int,string>
	 */
	private function urls(): array {
		return array_map( static fn( array $call ): string => $call['method'] . ' ' . $call['url'], $this->calls );
	}

	public function test_the_three_conversations_share_one_sandbox_and_carry_the_sender_name(): void {
		$driver = $this->provider();
		$init   = $driver->initialize();
		$this->assertSame( 'conv-2', $init['conversation_id'] );
		$this->assertSame( 1, $this->sandboxes );

		$this->answers['conv-3'] = array( '{"ok":true}' );
		$driver->for_slot( OpenHands::SLOT_WRITE )->complete( 'system', 'Schreibe', array( 'type' => 'object' ) );

		$this->assertSame( 1, $this->sandboxes, 'writing starts on the same sandbox' );
		$this->assertSame( 'conv-2', $driver->conversation_id_of( OpenHands::SLOT_CHECK ) );
		$this->assertSame( 'conv-3', $driver->conversation_id_of( OpenHands::SLOT_WRITE ) );
		$this->assertSame( '', $driver->conversation_id_of( OpenHands::SLOT_VIDEO ) );
		$this->assertSame( array( 'Sender:Prüfen', 'Sender:Schreiben' ), $this->titles );

		$own = OpenHands::conversations()['Sender'];
		$this->assertSame( 'Sender:Prüfen', $own['check']['name'] );
		$this->assertSame( 'Sender:Schreiben', $own['write']['name'] );
		$this->assertSame( 1, $own['write']['tasks'] );
	}

	public function test_a_waiting_task_holds_only_its_own_conversation(): void {
		$driver = $this->provider();
		$this->answers['conv-1'] = array(); // The check conversation stays silent.

		try {
			$driver->for_slot( OpenHands::SLOT_CHECK )->complete( 'system', 'Pruefe', array( 'type' => 'object' ) );
			$this->fail( 'The silent conversation must end in an exception.' );
		} catch ( AiException $e ) {
			$this->assertStringContainsString( 'stays pending', $e->getMessage() );
		}
		$this->assertNotNull( OpenHands::pending( OpenHands::SLOT_CHECK ) );
		$this->assertNull( OpenHands::pending( OpenHands::SLOT_WRITE ) );

		$this->answers['conv-2'] = array( '{"ok":true}' );
		$this->assertSame(
			array( 'ok' => true ),
			$driver->for_slot( OpenHands::SLOT_WRITE )->complete( 'system', 'Schreibe', array( 'type' => 'object' ) )
		);
		$this->assertNotNull( OpenHands::pending( OpenHands::SLOT_CHECK ), 'the old task waits on' );
	}

	public function test_an_old_conversation_is_replaced_before_the_task(): void {
		OpenHands::store_record(
			OpenHands::SLOT_CHECK,
			array(
				'id'      => 'conv-1',
				'name'    => 'Sender:Prüfen',
				'model'   => '',
				'created' => $this->time - OpenHands::RENEW_AGE - 60,
				'tasks'   => 1,
			)
		);
		$this->answers['conv-2'] = array( '{"ok":true}' );

		$driver = $this->provider();
		$this->assertSame( array( 'ok' => true ), $driver->complete( 'system', 'Pruefe', array( 'type' => 'object' ) ) );
		$this->assertContains( 'conv-1', $this->deleted, 'the old conversation is deleted after the new one started' );
		$this->assertSame( 'conv-2', $driver->conversation_id_of( OpenHands::SLOT_CHECK ) );
		$this->assertSame( 0, $this->sandboxes, 'the sandbox stays' );
		$this->assertSame( 'conv-2', $this->sent[0][0] );
	}

	public function test_a_failed_replacement_starts_a_new_sandbox(): void {
		OpenHands::store_record(
			OpenHands::SLOT_CHECK,
			array(
				'id'      => 'conv-1',
				'name'    => 'Sender:Prüfen',
				'model'   => '',
				'created' => $this->time - OpenHands::RENEW_AGE - 60,
				'tasks'   => 1,
			)
		);
		$this->fail_create       = 1;
		$this->answers['conv-2'] = array( '{"ok":true}' );

		$driver = $this->provider();
		$this->assertSame( array( 'ok' => true ), $driver->complete( 'system', 'Pruefe', array( 'type' => 'object' ) ) );
		$this->assertSame( 1, $this->sandboxes );
		$this->assertSame( 'sb-2', get_option( OpenHands::OPT_SANDBOX ) );
		$this->assertSame( 'conv-2', $driver->conversation_id_of( OpenHands::SLOT_CHECK ) );
	}

	public function test_a_late_answer_deep_in_the_log_is_found(): void {
		update_option(
			OpenHands::OPT_PENDING,
			array(
				'marker'       => 'fc-m1',
				'conversation' => 'conv-1',
				'hash'         => md5( "system\nPruefe" ),
				'text'         => 'Task ID: {{MARKER}}',
				'started'      => $this->time - 600,
				'activity'     => $this->time - 600,
				'sig'          => '',
			),
			false
		);
		$this->log['conv-1']   = array( array( 'agent', 'Zwischenstand' ) );
		$this->older['conv-1'] = array(
			array(
				array( 'user', 'Task ID: fc-m1' ),
				array( 'agent', '{"neu":true}' ),
			),
		);

		$driver = $this->provider();
		$this->assertSame( array( 'neu' => true ), $driver->complete( 'system', 'Pruefe', array( 'type' => 'object' ) ) );
		$this->assertNull( OpenHands::pending( OpenHands::SLOT_CHECK ) );

		$events = array_values( array_filter( $this->urls(), static fn( string $u ): bool => str_contains( $u, 'events/search' ) ) );
		$this->assertStringContainsString( 'sort_order=TIMESTAMP_DESC', $events[0] );
		$this->assertStringContainsString( 'page_id=1', implode( ' ', $events ) );
	}

	public function test_a_job_runs_in_the_one_video_conversation(): void {
		$driver = $this->provider();
		$first  = $driver->job_start( 'sb-1', 'Job A' );
		$second = $driver->job_start( 'sb-1', 'Job B' );

		$this->assertSame( $first, $second );
		$this->assertSame( 'conv-2', $first );
		$this->assertCount( 2, $this->created );
		$this->assertCount( 2, $this->sent );
		$this->assertSame( 'Sender:Video', $this->titles[0] );

		update_option( Jobs::INDEX, array( 'job1', 'job2' ) );
		update_option(
			Jobs::PREFIX . 'job1',
			array(
				'id'           => 'job1',
				'status'       => Jobs::RUNNING,
				'conversation' => $first,
				'created'      => 1,
				'caller'       => 'autonewshost',
			)
		);
		$this->assertTrue( Jobs::busy( $driver, 'job2' ), 'the second job waits for the first' );
		$this->assertFalse( Jobs::busy( $driver, 'job1' ) );
	}

	public function test_a_job_without_a_choice_leaves_the_conversation_of_a_chosen_model(): void {
		$driver = $this->provider();

		$chosen = $driver->with_model( 'openhands/paid-b' )->job_start( 'sb-1', 'Job A' );
		$this->assertSame( 'conv-2', $chosen );
		$this->assertSame( 'openhands/paid-b', $this->bodies[0]['llm_model'] ?? null, 'the conversation runs with the chosen model' );

		$plain = $driver->job_start( 'sb-1', 'Job B' );

		$this->assertSame( 'conv-3', $plain, 'a job without a choice gets a conversation without that model' );
		$this->assertArrayNotHasKey( 'llm_model', $this->bodies[1], 'and that one takes the model of the connection' );
		$this->assertContains( 'conv-2', $this->deleted, 'the conversation of the former choice is deleted' );
		$this->assertSame( array( array( 'conv-2', 'Job A' ), array( 'conv-3', 'Job B' ) ), $this->sent );
	}

	public function test_a_job_without_any_choice_keeps_its_conversation(): void {
		$driver = $this->provider();

		$first  = $driver->job_start( 'sb-1', 'Job A' );
		$second = $driver->job_start( 'sb-1', 'Job B' );
		$third  = $driver->job_start( 'sb-1', 'Job C' );

		$this->assertSame( array( $first, $first, $first ), array( $first, $second, $third ) );
		$this->assertSame( array(), $this->deleted, 'nothing is exchanged while no choice is made' );
		$this->assertCount( 2, $this->created );
	}

	public function test_a_scene_of_an_episode_runs_in_a_conversation_of_its_own(): void {
		OpenHands::store_record(
			OpenHands::SLOT_VIDEO,
			array(
				'id'      => 'conv-9',
				'name'    => 'Sender:Video',
				'model'   => '',
				'created' => 1,
				'tasks'   => 1,
			)
		);
		$this->records['conv-9'] = $this->record( 'conv-9', 'sb-1' );

		$driver = $this->provider();
		$id     = $driver->job_start_scene(
			'sb-1',
			'Job A',
			array(
				'episode' => 42,
				'part'    => 2,
				'of'      => 3,
			)
		);

		$this->assertSame( 'conv-2', $id, 'a conversation of its own, not the fixed one' );
		$this->assertSame( 'conv-9', $this->bodies[0]['parent_conversation_id'], 'below the conversation Video' );
		$this->assertSame( 'sb-1', $this->bodies[0]['sandbox_id'], 'in the same sandbox' );
		$this->assertSame( 'Sender:Video:42:2/3', $this->bodies[0]['title'] );
		$this->assertSame( array( array( 'conv-2', 'Job A' ) ), $this->sent );
		$this->assertSame( 'conv-9', $driver->conversation_id_of( OpenHands::SLOT_VIDEO ), 'the fixed conversation stays' );
		$this->assertSame( array(), $this->deleted );
	}

	public function test_a_lost_scene_does_not_forget_the_fixed_conversations(): void {
		OpenHands::store_record(
			OpenHands::SLOT_VIDEO,
			array(
				'id'      => 'conv-9',
				'name'    => 'Sender:Video',
				'model'   => '',
				'created' => 1,
				'tasks'   => 1,
			)
		);
		$this->records['conv-9'] = $this->record( 'conv-9', 'sb-1' );
		$this->gone[]            = 'conv-2';

		$driver = $this->provider();
		try {
			$driver->job_start_scene( 'sb-1', 'Job A', array( 'episode' => 42, 'part' => 1, 'of' => 2 ) );
			$this->fail( 'a lost scene must be reported' );
		} catch ( AiException $error ) {
			$this->assertStringContainsString( 'HTTP 404', $error->getMessage() );
		}

		$this->assertSame( 'conv-9', $driver->conversation_id_of( OpenHands::SLOT_VIDEO ), 'the fixed conversation stays' );
	}

	public function test_a_scene_without_the_conversation_video_is_refused(): void {
		$driver = $this->provider();

		$this->expectException( AiException::class );
		$driver->job_start_scene( 'sb-1', 'Job A', array( 'episode' => 42, 'part' => 1, 'of' => 2 ) );
	}

	public function test_drop_removes_the_conversation_and_the_folder_of_one_job(): void {
		$this->register();
		$this->records['conv-9'] = $this->record( 'conv-9', 'sb-1' );
		update_option( Jobs::INDEX, array( 'job9' ) );
		update_option(
			Jobs::PREFIX . 'job9',
			array(
				'id'           => 'job9',
				'status'       => Jobs::DONE,
				'conversation' => 'conv-9',
				'connection'   => 'openhands-1',
				'created'      => 1,
				'caller'       => 'autonewshost',
			)
		);

		$this->assertTrue( Jobs::drop( 'job9' ) );
		$this->assertContains( 'conv-9', $this->deleted );
		$this->assertStringContainsString( 'fc-jobs/job9', implode( ' ', $this->commands ) );
	}

	public function test_drop_keeps_the_fixed_conversations(): void {
		$this->register();
		OpenHands::store_record(
			OpenHands::SLOT_VIDEO,
			array(
				'id'      => 'conv-5',
				'name'    => 'Sender:Video',
				'model'   => '',
				'created' => 1,
				'tasks'   => 1,
			)
		);
		$this->records['conv-5'] = $this->record( 'conv-5', 'sb-1' );
		update_option( Jobs::INDEX, array( 'job8' ) );
		update_option(
			Jobs::PREFIX . 'job8',
			array(
				'id'           => 'job8',
				'status'       => Jobs::DONE,
				'conversation' => 'conv-5',
				'connection'   => 'openhands-1',
				'created'      => 1,
				'caller'       => 'autonewshost',
			)
		);

		$this->assertTrue( Jobs::drop( 'job8' ) );
		$this->assertNotContains( 'conv-5', $this->deleted, 'a fixed conversation is never deleted' );
	}

	public function test_a_failed_delete_is_remembered_for_later(): void {
		$this->register();
		$this->records['conv-9'] = $this->record( 'conv-9', 'sb-1' );
		$this->fail_delete       = 1;
		update_option( Jobs::INDEX, array( 'job9' ) );
		update_option(
			Jobs::PREFIX . 'job9',
			array(
				'id'           => 'job9',
				'status'       => Jobs::DONE,
				'conversation' => 'conv-9',
				'connection'   => 'openhands-1',
				'created'      => 1,
				'caller'       => 'autonewshost',
			)
		);

		$this->assertFalse( Jobs::drop( 'job9' ) );
		$this->assertArrayHasKey( 'conv-9', OpenHands::trash() );

		$driver = $this->provider();
		$this->assertSame( 1, $driver->retry_deletes() );
		$this->assertContains( 'conv-9', $this->deleted );
		$this->assertSame( array(), OpenHands::trash() );
	}
}

<?php
/**
 * The OpenAI sandbox driver against a simulated interface.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB, WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Drivers;
use Autonewshost\Render\Sandbox\OpenAi;
use Autonewshost\Render\Sandbox\OpenAiConfig;
use Autonewshost\Render\Sandbox\Task;

/**
 * Requests, states and clean-up. No call leaves the test.
 */
class SandboxOpenAiTest extends WP_UnitTestCase {

	/** @var array<int,array{method:string,path:string,body:string}> */
	private array $calls = array();

	private string $status = 'in_progress';

	private string $turn = 'in_progress';

	/** @var array<string,string> Artifacts: name => content. */
	private array $outputs = array();

	private int $refuse = 0;

	private bool $silent = false;

	public function set_up(): void {
		parent::set_up();
		$c = Connections::save( new Connection( '', 'openai', 'GPT', true, array(), array( 'api_key' => 'test-key' ) ) );
		OpenAiConfig::save( true, $c->id, '', 0.5 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		parent::tear_down();
	}

	public function answer( $pre, $args, $url ) {
		$path          = str_replace( 'https://api.openai.com/v1', '', $url );
		$method        = $args['method'];
		$this->calls[] = array(
			'method' => $method,
			'path'   => $path,
			'body'   => (string) ( $args['body'] ?? '' ),
		);
		$code          = 200;
		$data          = array( 'id' => 'id_' . count( $this->calls ) );
		if ( '/agents/sessions' === $path && $this->silent ) {
			return new WP_Error( 'http', 'timeout' );
		}
		if ( '/agents/sessions' === $path && $this->refuse ) {
			$code = $this->refuse;
			$data = array( 'error' => array( 'message' => 'no test-key here' ) );
		} elseif ( str_starts_with( $path, '/agents/sessions?' ) ) {
			$data = array( 'data' => array( array( 'id' => 'lost_1' ) ) );
		} elseif ( str_contains( $path, '/turns?' ) ) {
			$data = array(
				'data' => array(
					array(
						'status'       => $this->turn,
						'subagent_id'  => null,
						'completed_at' => time(),
						'error'        => 'failed' === $this->turn ? array( 'code' => 'credit_balance_exhausted' ) : null,
					),
				),
			);
		} elseif ( str_ends_with( $path, '/content' ) ) {
			foreach ( $this->outputs as $name => $content ) {
				if ( str_contains( $path, 'art_' . str_replace( '.', '_', $name ) . '/' ) ) {
					if ( ! empty( $args['filename'] ) ) {
						file_put_contents( $args['filename'], $content );
					}
					return array(
						'response' => array( 'code' => 200 ),
						'body'     => empty( $args['filename'] ) ? $content : '',
						'headers'  => array(),
					);
				}
			}
		} elseif ( str_contains( $path, '/artifacts?' ) ) {
			$data = array( 'data' => array() );
			foreach ( array_keys( $this->outputs ) as $name ) {
				$data['data'][] = array(
					'id'   => 'art_' . str_replace( '.', '_', $name ),
					'path' => '/workspace/outputs/' . $name,
				);
			}
		} elseif ( 'GET' === $method ) {
			$data = array(
				'status'        => $this->status,
				'environment'   => array( 'id' => 'env_1' ),
				'spend_control' => array(
					'consumed' => 3,
					'limit'    => 14,
				),
			);
		}
		return array(
			'response' => array( 'code' => $code ),
			'body'     => wp_json_encode( $data ),
			'headers'  => array(),
		);
	}

	private function task( array $hosts = array( 'pypi.org', '*.hf.co' ), int $files = 1 ): Task {
		$list = array();
		for ( $i = 0; $i < $files; $i++ ) {
			$list[] = array(
				'name' => 'in/file' . $i . '.json',
				'text' => str_repeat( 'x', $i + 1 ),
			);
		}
		return new Task( $list, 'true', 'out/episode.zip', 1000, 3600, $hosts, 'out/progress.json' );
	}

	private function sent( string $method, string $path ): array {
		return array_values( array_filter( $this->calls, static fn( $c ) => $c['method'] === $method && $c['path'] === $path ) );
	}

	public function test_off_by_default(): void {
		delete_option( OpenAiConfig::OPTION );
		$this->assertFalse( ( new OpenAi() )->available()->ok );
		$this->assertArrayHasKey( 'openai', Drivers::all() );
		$this->assertSame( array(), $this->calls );
	}

	public function test_a_run_from_start_to_removal(): void {
		$driver  = new OpenAi();
		$session = $driver->start( $this->task(), 500000 );

		$this->assertStringContainsString( 'user_data', $this->sent( 'POST', '/files' )[0]['body'] );
		$body = json_decode( $this->sent( 'POST', '/agents/sessions' )[0]['body'], true );
		$this->assertSame( 'gpt-6-luna', $body['agent']['model'] );
		$this->assertSame( 14, $body['spend_control']['limit'], 'The budget without an hour of the container.' );
		$this->assertSame( '/workspace/job/in/file0.json', $body['environment']['files'][0]['path'] );
		$this->assertContains( 'ffmpeg', $body['environment']['packages']['system'] );
		$this->assertSame( 'restricted', $body['environment']['network']['access'] );
		$this->assertContains( 'us.aws.cdn.hf.co', $body['environment']['network']['allowed_domains'] );
		$this->assertNotContains( '*.hf.co', $body['environment']['network']['allowed_domains'] );
		$this->assertStringContainsString( '( true ); echo $? > out/anh-exit.txt', $body['input'] );

		$this->assertSame( Status::RUNNING, $driver->state( $session, $this->task() )->state );

		$this->status = 'idle';
		$this->turn   = 'completed';
		$this->assertSame( Status::RUNNING, $driver->state( $session, $this->task() )->state, 'Not published yet.' );
		$this->outputs = array(
			'anh-exit.txt' => "0\n",
			'episode.zip'  => 'zip',
		);
		$this->assertSame( Status::DONE, $driver->state( $session, $this->task() )->state );
		$target = tempnam( get_temp_dir(), 'anh' );
		$driver->download( $session, 'out/episode.zip', $target, 1000 );
		$this->assertSame( 'zip', file_get_contents( $target ) );
		$this->assertSame( 70000, $driver->cost( $session ), '4 cents for the model and 5 minutes of the container.' );

		$driver->remove( $session );
		$this->assertCount( 1, $this->sent( 'DELETE', '/agents/sessions/' . $session ) );
		$this->assertCount( 1, $this->sent( 'DELETE', '/agents/sessions/' . $session . '/artifacts/art_episode_zip' ) );
		$this->assertCount( 1, array_filter( $this->calls, static fn( $c ) => 'DELETE' === $c['method'] && str_starts_with( $c['path'], '/files/' ) ) );
		$driver->remove( $session ); // Unknown now.
		$this->assertCount( 1, $this->sent( 'DELETE', '/agents/sessions/' . $session ) );
	}

	public function test_a_failed_command_and_a_failed_turn(): void {
		$driver        = new OpenAi();
		$session       = $driver->start( $this->task(), 500000 );
		$this->status  = 'idle';
		$this->turn    = 'completed';
		$this->outputs = array( 'anh-exit.txt' => "1\n" );
		$this->assertSame( Status::FAILED, $driver->state( $session, $this->task() )->state );
		$this->turn = 'failed';
		$this->assertStringContainsString( 'credit_balance_exhausted', $driver->state( $session, $this->task() )->message );
		$this->status = 'budget_reached';
		$this->assertSame( Status::FAILED, $driver->state( $session, $this->task() )->state );
	}

	public function test_many_files_travel_partly_in_an_archive(): void {
		( new OpenAi() )->start( $this->task( array(), 60 ), 500000 );
		$this->assertCount( 50, $this->sent( 'POST', '/files' ) );
		$body = json_decode( $this->sent( 'POST', '/agents/sessions' )[0]['body'], true );
		$this->assertContains( '/workspace/job/anh-pack.zip', array_column( $body['environment']['files'], 'path' ) );
		$this->assertStringContainsString( '( python3 -m zipfile -e anh-pack.zip . && true )', $body['input'] );
		$this->assertSame( array( 'access' => 'disabled' ), $body['environment']['network'] );
	}

	public function test_a_refused_start_removes_the_files_and_hides_the_key(): void {
		$cases = array(
			400 => RenderException::class,
			429 => RenderLimit::class,
		);
		foreach ( $cases as $code => $class ) {
			$this->refuse = $code;
			$this->calls  = array();
			try {
				( new OpenAi() )->start( $this->task(), 500000 );
				$this->fail();
			} catch ( \Exception $error ) {
				$this->assertInstanceOf( $class, $error );
				$this->assertStringNotContainsString( 'test-key', $error->getMessage() );
			}
			$this->assertNotEmpty( array_filter( $this->calls, static fn( $c ) => 'DELETE' === $c['method'] ) );
		}
	}

	public function test_a_start_without_an_answer_removes_the_session(): void {
		$this->silent = true;
		try {
			( new OpenAi() )->start( $this->task(), 500000 );
			$this->fail();
		} catch ( \RuntimeException $error ) {
			$this->assertNotInstanceOf( RenderException::class, $error, 'The ceiling stays counted.' );
		}
		$this->assertCount( 1, $this->sent( 'DELETE', '/agents/sessions/lost_1' ) );
	}

	public function test_a_budget_below_the_container_starts_nothing(): void {
		$this->expectException( RenderException::class );
		( new OpenAi() )->start( $this->task(), 360000 );
	}
}

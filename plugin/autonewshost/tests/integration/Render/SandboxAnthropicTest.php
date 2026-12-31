<?php
/**
 * The Anthropic sandbox driver against a simulated interface.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB, WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Anthropic;
use Autonewshost\Render\Sandbox\AnthropicConfig;
use Autonewshost\Render\Sandbox\Task;

/**
 * Requests, states and clean-up. No call leaves the test.
 */
class SandboxAnthropicTest extends WP_UnitTestCase {

	/** @var array<int,array{method:string,path:string,body:string}> */
	private array $calls = array();

	private string $status = 'running';

	/** @var array<string,string> Output files: name => content. */
	private array $outputs = array();

	private int $refuse = 0;

	public function set_up(): void {
		parent::set_up();
		$c = Connections::save( new Connection( '', 'anthropic', 'Claude', true, array(), array( 'api_key' => 'test-key' ) ) );
		AnthropicConfig::save( true, $c->id, '', 0.5 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		parent::tear_down();
	}

	public function answer( $pre, $args, $url ) {
		$path          = str_replace( 'https://api.anthropic.com', '', $url );
		$method        = $args['method'];
		$this->calls[] = array(
			'method' => $method,
			'path'   => $path,
			'body'   => (string) ( $args['body'] ?? '' ),
		);
		$code          = 200;
		$data          = array( 'id' => 'id_' . count( $this->calls ) );
		if ( $this->refuse && '/v1/sessions' === $path ) {
			$code = $this->refuse;
			$data = array( 'error' => array( 'message' => 'no test-key here' ) );
		} elseif ( str_contains( $path, '?scope_id=' ) ) {
			$data = array( 'data' => array() );
			foreach ( array_keys( $this->outputs ) as $name ) {
				$data['data'][] = array(
					'id'           => 'out_' . str_replace( '.', '_', $name ),
					'filename'     => $name,
					'downloadable' => true,
				);
			}
		} elseif ( str_ends_with( $path, '/content' ) ) {
			foreach ( $this->outputs as $name => $content ) {
				if ( str_contains( $path, 'out_' . str_replace( '.', '_', $name ) . '/' ) ) {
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
		} elseif ( 'GET' === $method ) {
			$data = array(
				'status' => $this->status,
				'usage'  => array(
					'list_cost' => array(
						'amount'   => '3',
						'currency' => 'USD',
					),
				),
			);
		}
		return array(
			'response' => array( 'code' => $code ),
			'body'     => wp_json_encode( $data ),
			'headers'  => array(),
		);
	}

	private function task(): Task {
		return new Task( array( array( 'name' => 'in/job.json', 'text' => '{}' ) ), 'true', 'out/episode.zip', 1000, 3600, array( 'pypi.org' ), 'out/progress.json' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	private function sent( string $method, string $path ): array {
		return array_values( array_filter( $this->calls, static fn( $c ) => $c['method'] === $method && $c['path'] === $path ) );
	}

	public function test_off_by_default(): void {
		delete_option( AnthropicConfig::OPTION );
		$this->assertFalse( ( new Anthropic() )->available()->ok );
		$this->assertSame( array(), $this->calls );
	}

	public function test_a_run_from_start_to_removal(): void {
		$driver  = new Anthropic();
		$session = $driver->start( $this->task(), 500000 );

		$body = json_decode( $this->sent( 'POST', '/v1/sessions' )[0]['body'], true );
		$this->assertSame( '50', $body['budget']['max_list_cost']['amount'] );
		$this->assertSame( '/in/job.json', $body['resources'][0]['mount_path'] );
		$this->assertStringContainsString( '( true ); echo $? > out/anh-exit.txt', json_decode( $this->sent( 'POST', '/v1/sessions/' . $session . '/events' )[0]['body'], true )['events'][0]['content'][0]['text'] );

		$this->outputs = array( 'progress.json' => '{"percent":40,"message":"rendering"}' );
		$status        = $driver->state( $session, $this->task() );
		$this->assertSame( array( Status::RUNNING, 40 ), array( $status->state, $status->progress ) );

		$this->status  = 'idle';
		$this->outputs = array(
			'anh-exit.txt' => "0\n",
			'episode.zip'  => 'zip',
		);
		$this->assertSame( Status::DONE, $driver->state( $session, $this->task() )->state );
		$target = tempnam( get_temp_dir(), 'anh' );
		$driver->download( $session, 'out/episode.zip', $target, 1000 );
		$this->assertSame( 'zip', file_get_contents( $target ) );
		$this->assertSame( 30000, $driver->cost( $session ) );

		$driver->remove( $session );
		$this->assertCount( 1, $this->sent( 'DELETE', '/v1/sessions/' . $session ) );
		$this->assertCount( 1, $this->sent( 'DELETE', '/v1/files/out_episode_zip' ) );
		$driver->remove( $session ); // Unknown now.

		$driver->start( $this->task(), 500000 );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ), 'The agent is created once.' );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/environments' ) );
	}

	public function test_a_failed_command(): void {
		$driver        = new Anthropic();
		$session       = $driver->start( $this->task(), 500000 );
		$this->status  = 'idle';
		$this->outputs = array( 'anh-exit.txt' => "1\n" );
		$this->assertSame( Status::FAILED, $driver->state( $session, $this->task() )->state );
	}

	public function test_a_refused_start_removes_the_files_and_hides_the_key(): void {
		foreach ( array( 400 => RenderException::class, 429 => RenderLimit::class ) as $code => $class ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$this->refuse = $code;
			$this->calls  = array();
			try {
				( new Anthropic() )->start( $this->task(), 500000 );
				$this->fail();
			} catch ( \Exception $error ) {
				$this->assertInstanceOf( $class, $error );
				$this->assertStringNotContainsString( 'test-key', $error->getMessage() );
			}
			$this->assertNotEmpty( array_filter( $this->calls, static fn( $c ) => 'DELETE' === $c['method'] ) );
		}
	}
}

<?php
/**
 * Setting up the sandbox of a provider: initialize, rebuild, remove and the probe run.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB, WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Sandbox\Anthropic;
use Autonewshost\Render\Sandbox\AnthropicConfig;
use Autonewshost\Render\Sandbox\Limits;
use Autonewshost\Render\Sandbox\OpenAi;
use Autonewshost\Render\Sandbox\OpenAiConfig;
use Autonewshost\Render\Sandbox\Prep;
use Autonewshost\Render\Sandbox\Preparable;
use Autonewshost\Render\Sandbox\Prepare;
use Autonewshost\Render\Sandbox\Probe;
use Autonewshost\Render\Sandbox\Task;

/**
 * Nothing in these tests leaves the server: both interfaces are simulated.
 */
class SandboxPrepareTest extends WP_UnitTestCase {

	/** @var array<int,array{method:string,path:string,body:string,headers:array<string,mixed>}> */
	private array $calls = array();

	private string $status = 'idle';

	/** @var array<string,string> Output files: name => content. */
	private array $outputs = array();

	private int $refuse = 0;

	private int $refuse_first_session = 0;

	private int $refuse_delete = 0;

	private int $refuse_template = 0;

	public function set_up(): void {
		parent::set_up();
		$anthropic = Connections::save( new Connection( '', 'anthropic', 'Claude', true, array(), array( 'api_key' => 'test-key' ) ) );
		AnthropicConfig::save( true, $anthropic->id, '', 0.5 );
		$openai = Connections::save( new Connection( '', 'openai', 'GPT', true, array(), array( 'api_key' => 'test-key' ) ) );
		OpenAiConfig::save( true, $openai->id, '', 0.5 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		delete_option( Anthropic::PREP );
		delete_option( OpenAi::PREP );
		delete_option( 'anh_sandbox_anthropic_shared' );
		delete_option( Prepare::option( Anthropic::ID ) );
		delete_option( Prepare::option( OpenAi::ID ) );
		delete_option( Probe::option( Anthropic::ID ) );
		delete_option( Probe::option( OpenAi::ID ) );
		parent::tear_down();
	}

	public function answer( $pre, $args, $url ) {
		$path          = str_replace( array( 'https://api.anthropic.com', 'https://api.openai.com/v1' ), '', $url );
		$method        = $args['method'];
		$this->calls[] = array(
			'method'  => $method,
			'path'    => $path,
			'body'    => (string) ( $args['body'] ?? '' ),
			'headers' => is_array( $args['headers'] ?? null ) ? $args['headers'] : array(),
		);
		$unknown       = $this->unknown( $method, $path, (string) ( $args['body'] ?? '' ) );
		if ( '' !== $unknown ) {
			return array(
				'response' => array( 'code' => 400 ),
				'body'     => wp_json_encode( array( 'error' => array( 'message' => $unknown ) ) ),
				'headers'  => array(),
			);
		}
		if ( 'DELETE' === $method && $this->refuse_delete ) {
				return array(
					'response' => array( 'code' => $this->refuse_delete ),
					'body'     => wp_json_encode( array( 'error' => array( 'message' => 'not here' ) ) ),
					'headers'  => array(),
				);
		}
		$code     = 200;
		$data     = array( 'id' => 'id_' . count( $this->calls ) );
		$sessions = in_array( $path, array( '/v1/sessions', '/agents/sessions' ), true );
		if ( $sessions && $this->refuse ) {
			$code = $this->refuse;
			$data = array( 'error' => array( 'message' => 'no test-key here' ) );
		} elseif ( $sessions && $this->refuse_first_session > 0 ) {
			--$this->refuse_first_session;
			$code = 404;
			$data = array( 'error' => array( 'message' => 'not found' ) );
		} elseif ( str_contains( $path, '?scope_id=' ) || str_starts_with( $path, '/agents/sessions?' ) ) {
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
				if ( ! str_contains( $path, 'out_' . str_replace( '.', '_', $name ) . '/' ) ) {
					continue;
				}
				$body = $content;
				if ( ! empty( $args['filename'] ) ) {
					file_put_contents( $args['filename'], $content );
					$body = '';
				}
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => $body,
					'headers'  => array(),
				);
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
		} elseif ( str_starts_with( $path, '/agents/environments/templates' ) ) {
			if ( $this->refuse_template ) {
				$code = $this->refuse_template;
				$data = array( 'error' => array( 'message' => 'no template here' ) );
			} else {
				$data = array( 'id' => 'tpl_1' );
			}
		}
		return array(
			'response' => array( 'code' => $code ),
			'body'     => wp_json_encode( $data ),
			'headers'  => array(),
		);
	}

	/**
	 * Does all steps of setting up, as a browser without scripts does, but without waiting.
	 *
	 * @param Preparable $driver Provider.
	 */
	private function prepare( Preparable $driver ): array {
		Prepare::begin( $driver );
		$view = Prepare::view( $driver );
		for ( $guard = 0; Prep::PREPARING === $view['state'] && $guard < 20; $guard++ ) {
			$view = Prepare::advance( $driver );
		}
		return $view;
	}

	/**
	 * Runs the probe in steps, as the page does, but without waiting in between.
	 *
	 * @param \Autonewshost\Render\Sandbox\Driver $driver Provider.
	 */
	private function probe( $driver ): array {
		Probe::begin( $driver );
		$view = Probe::view( $driver->id() );
		for ( $guard = 0; $view['running'] && $guard < 20; $guard++ ) {
				Probe::advance( $driver );
				$view = Probe::view( $driver->id() );
		}
		return $view;
	}

	private function sent( string $method, string $path ): array {
		return array_values(
			array_filter(
				$this->calls,
				static fn( array $call ): bool => $call['method'] === $method && $call['path'] === $path
			)
		);
	}

	/**
	 * Refuses a field that the documentation of the call does not know, as the provider does:
	 * that is how 'container_size' at the template was noticed.
	 *
	 * @param string $method Method.
	 * @param string $path   Path.
	 * @param string $body   Body that was sent.
	 * @return string Message of the provider, or '' if the call only holds documented fields.
	 */
	private function unknown( string $method, string $path, string $body ): string {
		$outer = array(
			'/agents/environments/templates' => array( 'name', 'network', 'packages' ),
			'/agents/environments'           => array( 'environment' ),
			'/agents/sessions'               => array( 'agent', 'environment', 'input', 'spend_control', 'metadata' ),
		);
		$inner = array(
			'/agents/environments' => array( 'type', 'environment_template_id' ),
			'/agents/sessions'     => array( 'type', 'environment_template_id', 'container_size', 'network', 'packages', 'files' ),
		);
		$data  = json_decode( $body, true );
		if ( 'POST' !== $method || ! isset( $outer[ $path ] ) || ! is_array( $data ) ) {
			return '';
		}
		$unknown = array_diff( array_keys( $data ), $outer[ $path ] );
		if ( ! $unknown && isset( $inner[ $path ] ) && is_array( $data['environment'] ?? null ) ) {
			$unknown = array_diff( array_keys( $data['environment'] ), $inner[ $path ] );
		}
		return $unknown ? sprintf( "Unknown parameter: '%s'", (string) reset( $unknown ) ) : '';
	}

	/**
	 * Idempotency keys of all calls to one path, in the order they were sent.
	 *
	 * @param string $method Method.
	 * @param string $path   Path.
	 * @return string[]
	 */
	private function keys( string $method, string $path ): array {
		$keys = array();
		foreach ( $this->calls as $call ) {
			$headers = array_change_key_case( $call['headers'], CASE_LOWER );
			if ( $call['method'] === $method && $call['path'] === $path ) {
				$keys[] = (string) ( $headers['idempotency-key'] ?? '' );
			}
		}
		return $keys;
	}

	private function task(): Task {
		return new Task( array( array( 'name' => 'in/job.json', 'text' => '{}' ) ), 'true', 'out/episode.zip', 1000, 3600, array( 'pypi.org' ), 'out/progress.json' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	public function test_nothing_is_prepared_at_first(): void {
		$this->assertSame( Prep::NONE, ( new Anthropic() )->prepared()->state );
		$this->assertSame( Prep::NONE, ( new OpenAi() )->prepared()->state );
		$this->assertSame( array(), $this->calls );
	}

	public function test_clicking_twice_sets_up_one_set_only(): void {
		$driver = new Anthropic();
		$view   = $this->prepare( $driver );
		$this->assertSame( Prep::READY, $view['state'] );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ) );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/environments' ) );

		$again = $this->prepare( $driver );
		$this->assertSame( Prep::READY, $again['state'] );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ), 'The second click took what was there.' );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/environments' ) );

		// The probe session is closed again, so nothing is left at the provider.
		$this->assertNotEmpty( array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call['method'] && str_starts_with( $call['path'], '/v1/sessions/' ) ) );
	}

	public function test_a_failed_start_shows_the_reason_without_the_key_and_try_again_creates_nothing_twice(): void {
		$driver       = new Anthropic();
		$this->refuse = 400;
		$view         = $this->prepare( $driver );
		$this->assertSame( Prep::FAILED, $view['state'] );
		$this->assertStringNotContainsString( 'test-key', $view['text'] );
		$this->assertStringContainsString( 'Failed', $view['text'] );

		$this->refuse = 0;
		$view         = $this->prepare( $driver );
		$this->assertSame( Prep::READY, $view['state'] );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ), 'The agent of the first attempt is used again.' );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/environments' ) );
	}

	public function test_an_order_uses_what_was_prepared(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$this->calls = array();
		$driver->start( $this->task(), 500000 );
		$body = json_decode( $this->sent( 'POST', '/v1/sessions' )[0]['body'], true );
		$this->assertSame( 'id_1', $body['agent'], 'The agent of setting up is used.' );
		$this->assertSame( 'id_2', $body['environment_id'], 'The environment of setting up is used.' );
		$this->assertCount( 0, $this->sent( 'POST', '/v1/agents' ) );
	}

	public function test_an_order_creates_a_missing_agent_once_again(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$this->calls                = array();
		$this->refuse_first_session = 1;
		$session                    = $driver->start( $this->task(), 500000 );
		$this->assertNotEmpty( $session );
		$this->assertCount( 2, $this->sent( 'POST', '/v1/sessions' ), 'The session is opened again.' );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ), 'Both are made once more, as one of them was gone.' );
		$this->assertCount( 2, $this->sent( 'POST', '/v1/environments' ), 'Neither can be kept: one of them was gone.' );
	}

	public function test_an_order_runs_without_preparing(): void {
		$driver  = new Anthropic();
		$session = $driver->start( $this->task(), 500000 );
		$this->assertNotEmpty( $session );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/agents' ) );
		$this->assertCount( 1, $this->sent( 'POST', '/v1/environments' ) );
		$this->assertSame( Prep::NONE, $driver->prepared()->state, 'An order does not count as prepared.' );
	}

	public function test_another_model_makes_it_out_of_date(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$this->assertSame( Prep::READY, $driver->prepared()->state );
		$connection = AnthropicConfig::connection();
		AnthropicConfig::save( true, $connection->id, 'claude-sonnet-5-5', 0.5 );
		$this->assertSame( Prep::STALE, $driver->prepared()->state );
	}

	public function test_remove_deletes_what_this_plugin_created(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$this->calls = array();
		$driver->discard();
		$this->assertCount( 1, $this->sent( 'DELETE', '/v1/environments/id_2' ) );
		$this->assertCount( 1, $this->sent( 'DELETE', '/v1/agents/id_1' ) );
		$this->assertCount( 0, $this->sent( 'DELETE', '/v1/environments/id_1' ), 'The agent is not asked of the environments.' );
		$this->assertCount( 0, $this->sent( 'DELETE', '/v1/agents/id_2' ), 'The environment is not asked of the agents.' );
		$this->assertSame( Prep::NONE, $driver->prepared()->state );
	}

	public function test_remove_reports_what_the_provider_refuses(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$this->refuse_delete = 400;
		$this->expectException( RenderException::class );
		$driver->discard();
	}

	public function test_an_out_of_date_template_never_stops_an_order(): void {
		$driver = new Anthropic();
		$this->prepare( $driver );
		$connection = AnthropicConfig::connection();
		AnthropicConfig::save( true, (string) $connection->id, 'claude-sonnet-5-5', 0.5 );
		$this->assertSame( Prep::STALE, $driver->prepared()->state );
		$this->calls         = array();
		$this->refuse_delete = 400; // Building it anew fails.
		Prepare::catch_up( $driver ); // Neither waits nor throws.
		$this->assertNotSame( Prep::READY, Prepare::view( $driver )['state'] );
		$this->refuse_delete = 0;
		$session             = $driver->start( $this->task(), 500000 );
		$this->assertNotEmpty( $session, 'The episode runs all the same.' );
	}

	public function test_openai_prepares_a_template_and_runs_from_it(): void {
		$driver = new OpenAi();
		$view   = $this->prepare( $driver );
		$this->assertSame( Prep::READY, $view['state'] );
		$this->assertCount( 1, $this->sent( 'POST', '/agents/environments/templates' ) );
		$this->assertCount( 1, $this->sent( 'POST', '/agents/environments' ) );

		// Creating a template knows no size; the prewarmed environment names the template as documented.
		$template = json_decode( $this->sent( 'POST', '/agents/environments/templates' )[0]['body'], true );
		$this->assertArrayNotHasKey( 'container_size', $template );
		$warm = json_decode( $this->sent( 'POST', '/agents/environments' )[0]['body'], true );
		$this->assertSame(
			array(
				'environment' => array(
					'type'                    => 'openai_hosted',
					'environment_template_id' => 'tpl_1',
				),
			),
			$warm
		);
		$this->assertNotSame( $this->keys( 'POST', '/agents/environments/templates' )[0], $this->keys( 'POST', '/agents/environments' )[0], 'Each request has a key of its own.' );

		$this->calls = array();
		$driver->start( $this->task(), 500000 );
		$body = json_decode( $this->sent( 'POST', '/agents/sessions' )[0]['body'], true );
		$this->assertSame( 'tpl_1', $body['environment']['environment_template_id'] );
		$this->assertSame( 'medium', $body['environment']['container_size'], 'The size is sent along, not the default of the provider.' );
		$this->assertArrayNotHasKey( 'packages', $body['environment'], 'The template holds the packages.' );
	}

	public function test_a_changed_request_to_the_template_gets_a_new_key(): void {
		$driver                = new OpenAi();
		$this->refuse_template = 400;
		$this->assertSame( Prep::FAILED, $this->prepare( $driver )['state'] );

		// Unchanged settings: the same key is used again, so no second template is made.
		$this->prepare( $driver );
		$keys = $this->keys( 'POST', '/agents/environments/templates' );
		$this->assertCount( 2, $keys );
		$this->assertNotSame( '', $keys[0] );
		$this->assertSame( $keys[0], $keys[1] );

		// Other settings: the request changes, so its key has to change as well.
		$this->refuse_template = 0;
		$connection            = OpenAiConfig::connection();
		OpenAiConfig::save( true, (string) $connection->id, 'gpt-6-luna-gross', 0.5 );
		$this->assertSame( Prep::READY, $this->prepare( $driver )['state'] );
		$keys = $this->keys( 'POST', '/agents/environments/templates' );
		$this->assertCount( 3, $keys );
		$this->assertNotSame( $keys[1], $keys[2] );
	}

	public function test_openai_falls_back_to_the_old_way_when_the_template_is_refused(): void {
		$driver = new OpenAi();
		$this->prepare( $driver );
		$this->calls = array();
		// The first request of the session is refused as if the template were unknown.
		$this->refuse_first_session = 1;
		$driver->start( $this->task(), 500000 );
		$bodies = $this->sent( 'POST', '/agents/sessions' );
		$this->assertCount( 2, $bodies );
		$second = json_decode( $bodies[1]['body'], true );
		$this->assertArrayNotHasKey( 'environment_template_id', $second['environment'], 'Without a template the way is as before.' );
		$this->assertSame( array( 'system' => array( 'ffmpeg', 'fonts-dejavu-core', 'python3-venv' ) ), $second['environment']['packages'] );
	}

	public function test_the_probe_counts_its_costs(): void {
		$this->outputs = array(
			'anh-exit.txt' => "0\n",
			'probe.zip'    => $this->zip(),
		);
		$result        = $this->probe( new Anthropic() );
		$this->assertTrue( $result['ok'] );
		$this->assertNotSame( '', $result['text'] );
		$this->assertGreaterThan( 0, $result['seconds'] );

		global $wpdb;
		$table   = Schema::table( 'usage' );
		$purpose = $wpdb->get_var( $wpdb->prepare( "SELECT purpose FROM {$table} WHERE call_type = %s ORDER BY id DESC LIMIT 1", Limits::CALL ) );
		$this->assertSame( Probe::PURPOSE, $purpose );
		$this->assertNotEmpty( array_filter( $this->calls, static fn( array $call ): bool => 'DELETE' === $call['method'] ) );
	}

	public function test_the_probe_stops_at_the_limit(): void {
		update_option(
			Limits::OPTION,
			array(
				'max_episode_usd' => 1.0,
				'max_day_usd'     => 0.0,
			),
			false
		);
		$result = $this->probe( new Anthropic() );
		$this->assertTrue( $result['failed'] );
		$this->assertStringNotContainsString( 'test-key', $result['text'] );
	}

	public function test_the_probe_rejects_a_result_without_the_disclosure(): void {
		$this->outputs = array(
			'anh-exit.txt' => "0\n",
			'probe.zip'    => $this->zip( '' ),
		);
		$result        = $this->probe( new Anthropic() );
		$this->assertTrue( $result['failed'] );
		$this->assertStringContainsString( 'disclosure', strtolower( $result['text'] ) );
	}

	/**
	 * A result as the probe command makes it: the receipt of this order, five stills with the
	 * box of the disclosure at the bottom right, and the video with the words in its metadata.
	 *
	 * @param string|null $words Words in the metadata; null for the right ones.
	 */
	private function zip( ?string $words = null ): string {
		$label   = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$words ??= (string) $label['description'];
		$script = $this->probe_plan();
		$still  = $this->still();
		$target = tempnam( get_temp_dir(), 'anh' );
		$archive = new ZipArchive();
		$archive->open( $target, ZipArchive::OVERWRITE );
		$archive->addFromString( 'receipt.json', (string) wp_json_encode( array( 'plan' => md5( $script . '|' . $label['overlay'] . '|' . $label['description'] ) ) ) );
		for ( $number = 1; $number <= 5; $number++ ) {
			$archive->addFromString( 'still-' . $number . '.png', $still );
		}
		$archive->addFromString( 'media.mp4', "fake mp4\ncomment=" . $words . "\n" );
		$archive->close();
		return (string) file_get_contents( $target );
	}

	/**
	 * The text of the probe command, as Probe::script() builds it. The plan is the checksum of
	 * the command with the words of the disclosure.
	 */
	private function probe_plan(): string {
		$reflection = new ReflectionMethod( Probe::class, 'script' );
		$reflection->setAccessible( true );
		return (string) $reflection->invoke( null );
	}

	/**
	 * A black picture with a white patch where Proof::labelled() looks for the box.
	 */
	private function still(): string {
		$image = imagecreatetruecolor( 1280, 720 );
		$black = imagecolorallocate( $image, 0, 0, 0 );
		$white = imagecolorallocate( $image, 255, 255, 255 );
		imagefilledrectangle( $image, 0, 0, 1279, 719, $black );
		imagefilledrectangle( $image, 1180, 660, 1215, 680, $white );
		ob_start();
		imagepng( $image );
		$png = (string) ob_get_clean();
		imagedestroy( $image );
		return $png;
	}
}

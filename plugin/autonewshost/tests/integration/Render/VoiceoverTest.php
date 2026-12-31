<?php
/**
 * The voice of the service on the ways that build the picture themselves: this server and
 * OpenHands. No request leaves the test.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHands;

require_once __DIR__ . '/ClipsCase.php';
require_once __DIR__ . '/FakeOpenHands.php';

/**
 * Who speaks before the picture is built, and what happens if the service gives no sound.
 */
class VoiceoverTest extends ClipsCase {

	public function set_up(): void {
		parent::set_up();
		$this->voiced();
		add_filter( 'anh_local_render_dir', fn(): string => $this->dir . '/work' );
		add_filter( 'anh_python_path', '__return_empty_string' );
	}

	public function tear_down(): void {
		if ( isset( $this->dir ) ) {
			( new Autonewshost\Render\Local\Process() )->run( array( 'rm', '-rf', $this->dir . '/work' ), 10 );
		}
		parent::tear_down();
	}

	/** @return array{0:Status,1:string} The last status of this server and the subtitles. */
	private function local(): array {
		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $this->job() );
		$most     = 5;
		do {
			$status = $renderer->poll( $remote );
		} while ( Status::RUNNING === $status->state && --$most > 0 );
		if ( Status::DONE !== $status->state ) {
			return array( $status, '' );
		}
		$result = $renderer->fetch( $remote );
		wp_delete_file( $result->path );
		return array( $status, $result->subtitles );
	}

	/** @return array{state:string,reason:string,files:array<int,string>} */
	private function finished( array $job ): array {
		$most = 5;
		do {
			$answer = ( new Voiceover() )->of( $job );
		} while ( Voiceover::WAITING === $answer['state'] && --$most > 0 );
		return $answer;
	}

	public function test_this_server_speaks_with_the_voice_of_the_service(): void {
		list( $status, $subtitles ) = $this->local();
		$this->assertSame( Status::DONE, $status->state, $status->message );
		$this->assertSame( array( 'Paid_A', 'Paid_A' ), array_column( array_values( $this->service->sounds ), 1 ) );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log', 'Piper was asked.' );
		$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $subtitles );
		$this->assertSame( array( 'speech', 'speech' ), array_column( self::costs(), 0 ) );
		$this->assertArrayNotHasKey( 'piper', State::read( self::EPISODE ) );
	}

	public function test_without_a_sound_piper_speaks_and_the_episode_says_why(): void {
		$this->service->mute = new Autonewshost\Render\Avatar\Rejected( 'No credit left.' );
		$this->assertSame( Status::DONE, $this->local()[0]->state );
		$this->assertFileExists( $this->dir . '/calls.log' );
		$this->assertStringContainsString( 'No credit left.', State::read( self::EPISODE )['piper'] );
		$this->assertSame( array(), self::costs() );
	}

	public function test_an_unclear_order_is_counted_and_not_sent_again(): void {
		$this->service->mute = new RuntimeException( 'Connection lost.' );
		$job                 = array( 'show_id' => self::SHOW ) + $this->job()->to_array();
		$this->assertSame( Voiceover::PIPER, ( new Voiceover() )->of( $job )['state'] );
		$costs = self::costs();
		$this->assertCount( 1, $costs );
		$this->service->mute = null;
		// Also after another approval of the same words.
		$job['script_hash'] = 'another';
		$this->assertSame( Voiceover::PIPER, ( new Voiceover() )->of( $job )['state'] );
		$this->assertSame( array(), $this->service->sounds );
		$this->assertSame( $costs, self::costs() );
	}

	public function test_a_service_that_is_not_switched_on_changes_nothing(): void {
		$config = Autonewshost\Render\Avatar\Config::all();
		Autonewshost\Render\Avatar\Config::save_use( false, $config['driver'], 5.0, 1.0 );
		$this->assertSame( Status::DONE, $this->local()[0]->state );
		$this->assertSame( array(), $this->service->sounds );
		$this->assertArrayNotHasKey( 'piper', State::read( self::EPISODE ) );
	}

	public function test_the_announcement_is_spoken_with_the_voice_of_the_station(): void {
		$job = array( 'show_id' => self::SHOW ) + $this->job()->to_array();

		$job['segments'][0]['station_voice'] = 'Paid_B';
		$this->assertSame( Voiceover::READY, $this->finished( $job )['state'] );
		$this->assertSame( array( 'Paid_B', 'Paid_A' ), array_column( array_values( $this->service->sounds ), 1 ) );
	}

	public function test_a_voice_of_the_station_the_service_lacks_leaves_it_to_piper(): void {
		$job = array( 'show_id' => self::SHOW ) + $this->job()->to_array();

		$job['segments'][0]['station_voice'] = 'eleven:Nobody';
		$answer                              = ( new Voiceover() )->of( $job );
		$this->assertSame( Voiceover::PIPER, $answer['state'] );
		$this->assertStringContainsString( 'voice of the station', $answer['reason'] );
		$this->assertSame( array(), $this->service->sounds );
	}

	public function test_openhands_gets_sound_files_and_no_key(): void {
		$this->service->all_busy = true;
		$sandbox                 = new FakeOpenHands();
		$renderer                = new OpenHands( $sandbox );
		$remote                  = $renderer->submit( $this->job() );
		$this->assertSame( array(), $sandbox->requests, 'No job before the sound is there.' );
		$this->assertSame( Status::RUNNING, $renderer->poll( $remote )->state );
		$this->service->all_busy = false;
		$renderer->poll( $remote );
		$this->assertCount( 1, $sandbox->requests );
		$inputs = $sandbox->requests[0]['inputs'];
		$sent   = json_decode( $inputs[0]['text'], true );
		$this->assertSame( array( 'speech-000.wav', 'speech-001.wav' ), array_column( $sent['segments'], 'audio' ) );
		$this->assertSame( array( 'speech-000.wav', 'speech-001.wav' ), array_values( array_filter( array_column( $inputs, 'name' ), static fn( string $name ): bool => str_starts_with( $name, 'speech-' ) ) ) );
		$this->assertStringNotContainsString( 'secret-key', (string) wp_json_encode( $sandbox->requests ) );
		$renderer->cancel( $remote );
	}
}

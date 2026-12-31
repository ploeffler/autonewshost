<?php
/**
 * The render scripts of worker/ on this server.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Scripts;

/**
 * A stand-in for Python writes what a run leaves in the folder, so the real Process starts the
 * real command; Piper and FFmpeg are not needed. Not a unit test: Brain Monkey replaces the file
 * stream, which proc_open cannot use.
 */
class ScriptsTest extends WP_UnitTestCase {

	private string $dir;

	private string $sources;

	private string $work;

	public function set_up(): void {
		parent::set_up();
		$this->dir     = get_temp_dir() . 'anh-scripts-' . wp_generate_password( 8, false );
		$this->sources = $this->dir . '/worker';
		$this->work    = $this->dir . '/job';
		foreach ( array( 'anh-render.py', 'install.py', 'anh_render/__main__.py', 'anh_render/cli.py' ) as $file ) {
			wp_mkdir_p( dirname( $this->sources . '/' . $file ) );
			file_put_contents( $this->sources . '/' . $file, '' );
		}
		wp_mkdir_p( $this->work );
		wp_mkdir_p( $this->dir . '/voices' );
		touch( $this->dir . '/voices/de_DE-thorsten-medium.onnx' );
		touch( $this->dir . '/voices/de_DE-thorsten-medium.onnx.json' );
		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/voices' );
		add_filter( 'anh_python_path', fn(): string => $this->dir . '/python3' );
		$this->python();
	}

	public function tear_down(): void {
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $this->dir );
		parent::tear_down();
	}

	/**
	 * The stand-in for Python 3: it leaves what a run leaves and logs its arguments.
	 *
	 * @param string $body Shell commands of the run, empty for a complete result.
	 */
	private function python( string $body = '' ): string {
		if ( '' === $body ) {
			$body = "printf 'media' > media.mp4\n"
				. "printf 'WEBVTT\\n\\n00:00:00.000 --> 00:00:01.000\\nGuten Abend.\\n' > subtitles.vtt\n"
				. "printf '%s' '{\"videos\":[{\"segment\":0}]}' > result.json\n";
		}
		file_put_contents( $this->dir . '/python3', "#!/bin/sh\nprintf '%s\\n' \"$*\" > calls.log\n" . $body );
		chmod( $this->dir . '/python3', 0755 );
		return $this->dir . '/python3';
	}

	private function job(): array {
		return array(
			'version'    => 1,
			'job_id'     => '1',
			'language'   => 'de',
			'format'     => 'video',
			'title'      => 'Kurz',
			'segments'   => array(
				array(
					'type'     => 'intro',
					'text'     => 'Guten Abend.',
					'event_id' => 0,
				),
			),
			'presenter'  => array( 'name' => 'Anna' ),
			'studio'     => array(),
			'disclosure' => Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) ),
		);
	}

	/**
	 * The job of one presenter who has their own picture.
	 *
	 * @param int $image Attachment.
	 * @return array<string,mixed>
	 */
	private function job_with_picture( int $image ): array {
		$job               = $this->job();
		$job['episode_id'] = 31;
		$job['presenter']   = array(
			'name'             => 'Anna',
			'voice'            => '',
			'image_attachment' => $image,
		);
		return $job;
	}

	private function scripts( ?Process $process = null, ?string $sources = null ): Scripts {
		$process = $process ?? new Process();
		return new Scripts( $process, new Host( $process ), $sources ?? $this->sources );
	}

	public function test_without_the_scripts_it_says_so(): void {
		$scripts = $this->scripts( null, '' );
		$this->assertFalse( $scripts->is_complete() );
		$this->assertSame( 'The render scripts (folder worker/) are not installed.', $scripts->usable() );
		$this->expectException( RenderException::class );
		$scripts->render( $this->work, $this->job(), 30 );
	}

	public function test_without_python_it_says_so(): void {
		add_filter( 'anh_python_path', '__return_empty_string', 20 );
		$this->assertSame( 'Python 3 is not installed.', $this->scripts()->usable() );
	}

	public function test_without_a_voice_it_says_so(): void {
		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/none', 20 );
		$this->assertSame( 'No Piper voice is installed.', $this->scripts()->usable() );
	}

	public function test_a_server_that_may_not_start_programs_says_so(): void {
		$process = new class() extends Process {
			public function allowed(): bool {
				return false;
			}
		};
		$this->assertSame( 'This server does not allow to start programs.', $this->scripts( $process )->usable() );
	}

	public function test_a_run_leaves_media_subtitles_and_result(): void {
		$made = $this->scripts()->render( $this->work, $this->job(), 30 );
		$this->assertSame( 'media.mp4', $made['file'] );
		$this->assertSame( array( array( 'segment' => 0 ) ), $made['videos'] );
		$this->assertFileExists( $this->work . '/media.mp4' );
		$this->assertStringContainsString( 'Guten Abend.', (string) file_get_contents( $this->work . '/subtitles.vtt' ) );
		$written = json_decode( (string) file_get_contents( $this->work . '/job.json' ), true );
		$this->assertSame( $this->job()['disclosure'], $written['disclosure'] );
		$this->assertSame( 'Guten Abend.', $written['segments'][0]['text'] );
	}

	public function test_the_own_picture_of_the_moderation_goes_next_to_the_job(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$path  = (string) get_attached_file( $image );
		$job   = $this->job_with_picture( $image );
		$this->scripts()->render( $this->work, $job, 30 );
		$written = json_decode( (string) file_get_contents( $this->work . '/job.json' ), true );
		$this->assertSame( 'presenter.jpg', $written['presenter']['image'], 'The scripts read a file name, not an attachment.' );
		$this->assertArrayNotHasKey( 'image_attachment', $written['presenter'] );
		$this->assertFileExists( $this->work . '/presenter.jpg' );
		$this->assertSame( (string) file_get_contents( $path ), (string) file_get_contents( $this->work . '/presenter.jpg' ) );
		wp_delete_file( $path );
	}

	public function test_the_history_of_the_episode_says_who_the_video_cannot_show(): void {
		DataInstaller::maybe_upgrade();
		$job = array( 'episode_id' => 31 ) + $this->job();
		$this->scripts()->render( $this->work, $job, 30 );
		$this->assertSame(
			array(
				array(
					'name' => 'Anna',
					'why'  => 'none',
				),
			),
			Looks::noted( 31 ),
			'No figure and no own picture: the history says so.'
		);
		$this->assertContains( Looks::LOG, array_column( Log::of( 'episode', 31 ), 'action' ) );
	}

	public function test_the_scripts_run_in_the_folder_of_the_job_with_the_voices(): void {
		$this->scripts()->render( $this->work, $this->job(), 30 );
		$called = trim( (string) file_get_contents( $this->work . '/calls.log' ) );
		$this->assertStringContainsString( $this->sources . '/anh-render.py job.json --out . --voices ', $called );
	}

	public function test_a_failing_script_is_refused_with_its_last_line(): void {
		$this->python( "echo 'the voice is missing' >&2\nexit 1\n" );
		try {
			$this->scripts()->render( $this->work, $this->job(), 30 );
			$this->fail( 'A failing script must be refused.' );
		} catch ( RenderException $error ) {
			$this->assertStringContainsString( 'the voice is missing', $error->getMessage() );
		}
	}

	public function test_a_run_without_media_is_refused(): void {
		$this->python( "printf '%s' '{\"videos\":[]}' > result.json\n" );
		$this->expectException( RenderException::class );
		$this->expectExceptionMessage( 'The render scripts made no media file.' );
		$this->scripts()->render( $this->work, $this->job(), 30 );
	}
}

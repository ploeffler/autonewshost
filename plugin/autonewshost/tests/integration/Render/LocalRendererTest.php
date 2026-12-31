<?php
/**
 * Renderer on this server inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\Local\Module;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Scripts;
use Autonewshost\Render\Local\Workspace;

/**
 * Host check, audio and video, evil input. Piper is replaced by fake-piper.php.
 */
class LocalRendererTest extends WP_UnitTestCase {

	private string $dir;

	private string $ffmpeg = '';

	public function set_up(): void {
		parent::set_up();
		$this->dir = get_temp_dir() . 'anh-test-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir . '/voices' );
		foreach ( array( 'de_DE-thorsten-medium', 'en_US-joe-medium' ) as $voice ) {
			touch( $this->dir . '/voices/' . $voice . '.onnx' );
			touch( $this->dir . '/voices/' . $voice . '.onnx.json' );
		}
		copy( __DIR__ . '/fake-piper.php', $this->dir . '/piper' );
		chmod( $this->dir . '/piper', 0755 );
		$this->ffmpeg = ( new Host() )->ffmpeg();
		add_filter( 'anh_piper_path', fn(): string => $this->dir . '/piper' );
		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/voices' );
		add_filter( 'anh_local_render_dir', fn(): string => $this->dir . '/work' );
	}

	public function tear_down(): void {
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $this->dir );
		parent::tear_down();
	}

	private function without_ffmpeg(): void {
		add_filter( 'anh_ffmpeg_path', '__return_empty_string' );
	}

	private function job( string $format = Availability::VIDEO, string $title = 'Kurz', string $voice = '', string $story = 'Die Brücke ist offen. Das teilte die Stadt mit.' ): RenderJob {
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		return new RenderJob(
			1,
			7,
			2,
			'hash',
			1,
			'de',
			$format,
			$title,
			array(
				array(
					'type'     => 'intro',
					'text'     => $label['spoken'],
					'event_id' => 0,
				),
				array(
					'type'     => 'story',
					'text'     => $story,
					'event_id' => 1,
				),
			),
			array(
				'name'  => 'Anna',
				'voice' => $voice,
			),
			array(),
			array(),
			true,
			$label
		);
	}

	private function calls(): array {
		return array_map( static fn( string $line ): array => json_decode( $line, true ), file( $this->dir . '/calls.log', FILE_IGNORE_NEW_LINES ) );
	}

	public function test_it_is_registered_behind_openhands(): void {
		Module::register();
		$this->assertArrayHasKey( 'local', Renderers::all() );
	}

	public function test_host_check(): void {
		$this->without_ffmpeg();
		$available = ( new LocalRenderer() )->available();
		$this->assertTrue( $available->ok );
		$this->assertSame( array( Availability::AUDIO ), $available->formats );

		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/none', 20 );
		$this->assertSame( 'No Piper voice is installed.', ( new LocalRenderer() )->available()->reason );

		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
		$available = ( new LocalRenderer() )->available();
		$this->assertFalse( $available->ok );
		$this->assertSame( 'Piper is not installed.', $available->reason );
	}

	public function test_without_ffmpeg_an_audio_episode_is_made(): void {
		$this->without_ffmpeg();
		$renderer = new LocalRenderer();
		$job      = $this->job( voice: '../../etc/passwd' );
		$remote   = $renderer->submit( $job );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );

		$this->assertSame( 'audio.wav', $result->filename );
		$this->assertSame( $job->disclosure, $result->disclosure );
		$this->assertStringStartsWith( 'WEBVTT', $result->subtitles );
		$this->assertStringContainsString( 'KI-Unterstützung.', $result->subtitles );
		Gate::assert(
			array(
				'disclosure' => $job->disclosure,
				'subtitle'   => preg_replace( '/\n[0-9:.]+ --> [0-9:.]+\n|\n+/', ' ', $result->subtitles ),
			)
		);
		// An unknown voice name is never used as path.
		$this->assertSame( $this->dir . '/voices/de_DE-thorsten-medium.onnx', $this->calls()[0][0][1] );
		// The delivered file is a copy, fetching again works.
		wp_delete_file( $result->path );
		$again = $renderer->fetch( $remote );
		$this->assertFileExists( $again->path );
		wp_delete_file( $again->path );

		Module::cleanup( 7 );
		$this->assertSame( Status::FAILED, $renderer->poll( $remote )->state );
	}

	public function test_long_scripts_are_spoken_over_several_runs(): void {
		$this->without_ffmpeg();
		add_filter( 'anh_local_render_budget', '__return_zero' );
		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $this->job() );
		$states   = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$states[] = $renderer->poll( $remote )->state;
			if ( Status::DONE === end( $states ) ) {
				break;
			}
		}
		$this->assertSame( array( Status::RUNNING, Status::RUNNING, Status::DONE ), $states );
		$this->assertCount( 3, $this->calls() );
	}

	public function test_video_with_evil_texts(): void {
		if ( '' === $this->ffmpeg || ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'No ffmpeg with drawtext, libx264 and a font.' );
		}
		$marker   = $this->dir . '/pwned';
		$evil     = "':x=0,movie=/etc/passwd[a];%{pts} \$(touch $marker) `touch $marker` \" ; | \\ -i /etc/passwd";
		$renderer = new LocalRenderer();
		$job      = $this->job( title: $evil, story: $evil . '.' );
		$remote   = $renderer->submit( $job );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );

		$this->assertSame( 'media.mp4', $result->filename );
		$this->assertStringContainsString( 'ftyp', (string) file_get_contents( $result->path, false, null, 0, 32 ) );
		$this->assertStringContainsString( $job->disclosure['short'], (string) file_get_contents( $result->path ) );
		$this->assertFileDoesNotExist( $marker );
		$this->assertStringContainsString( $marker, implode( ' ', array_column( $this->calls(), 1 ) ) );
		wp_delete_file( $result->path );
	}

	public function test_audio_format_with_ffmpeg_is_mp3(): void {
		if ( '' === $this->ffmpeg || ! ( new Host() )->features()['mp3'] ) {
			$this->markTestSkipped( 'No ffmpeg with libmp3lame.' );
		}
		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $this->job( Availability::AUDIO ) );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$this->assertSame( 'media.mp3', $result->filename );
		$this->assertSame( Media::TYPES['mp3'], wp_check_filetype_and_ext( $result->path, 'media.mp3', array( 'mp3' => Media::TYPES['mp3'] ) )['type'] );
		wp_delete_file( $result->path );
	}

	/**
	 * A file of the media library made by ffmpeg.
	 *
	 * @param string   $name      File name.
	 * @param string   $type      Mime type.
	 * @param string[] $arguments Input of ffmpeg.
	 * @return array{attachment_id:int}
	 */
	private function media_item( string $name, string $type, array $arguments ): array {
		$path = $this->dir . '/' . $name;
		( new Process() )->run( array_merge( array( $this->ffmpeg, '-v', 'error', '-y' ), $arguments, array( $path ) ), 60 );
		$id = self::factory()->attachment->create_object(
			$path,
			0,
			array(
				'post_mime_type' => $type,
				'post_type'      => 'attachment',
			)
		);
		return array( 'attachment_id' => $id );
	}

	public function test_the_studio_shows_in_the_video(): void {
		if ( '' === $this->ffmpeg || ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'No ffmpeg with drawtext, libx264 and a font.' );
		}
		$studio = array(
			'background_color'  => '#aa0000',
			'accent_color'      => '#19b9b0',
			'station_name'      => "Station ':%{pts}",
			'logo_mode'         => 'plugin',
			'subtitle_position' => 'top',
			'media'             => array(
				'background' => $this->media_item( 'back.png', 'image/png', array( '-f', 'lavfi', '-i', 'color=c=green:s=200x200', '-frames:v', '1' ) ),
				'intro'      => $this->media_item( 'intro.mp4', 'video/mp4', array( '-f', 'lavfi', '-i', 'color=c=blue:s=320x240:d=2', '-pix_fmt', 'yuv420p' ) ),
				'outro'      => $this->media_item( 'outro.webm', 'video/webm', array( '-f', 'lavfi', '-i', 'color=c=red:s=320x240:d=1', '-f', 'lavfi', '-i', 'sine=duration=1' ) ),
				'jingle'     => $this->media_item( 'jingle.wav', 'audio/wav', array( '-f', 'lavfi', '-i', 'sine=duration=1' ) ),
			),
		);
		$plain  = $this->job();
		$job    = new RenderJob( ...array_merge( get_object_vars( $plain ), array( 'studio' => $studio ) ) );

		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $job );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$dir    = ( new Workspace() )->dir( $remote );

		$this->assertSame( 'media.mp4', $result->filename );
		// Two seconds of intro, one of jingle and its pause come before the first word.
		$this->assertMatchesRegularExpression( '/^WEBVTT\n\n00:00:03\.\d{3} --> [0-9:.]+ line:0\n/', $result->subtitles );
		$this->assertStringContainsString( $job->disclosure['short'], (string) file_get_contents( $result->path ) );
		foreach ( array( 'intro', 'outro' ) as $slot ) {
			$this->assertFileExists( $dir . '/' . $slot . '.mp4' );
		}
		wp_delete_file( $result->path );
	}

	public function test_broken_studio_files_are_left_out(): void {
		if ( '' === $this->ffmpeg || ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'No ffmpeg with drawtext, libx264 and a font.' );
		}
		$studio = array( 'media' => array() );
		foreach ( array(
			'intro'  => 'video/mp4',
			'jingle' => 'audio/wav',
		) as $slot => $type ) {
			$path = $this->dir . '/broken.' . ( 'intro' === $slot ? 'mp4' : 'wav' );
			file_put_contents( $path, "#EXTM3U\n/etc/passwd\n" );
			$studio['media'][ $slot ] = array(
				'attachment_id' => self::factory()->attachment->create_object(
					$path,
					0,
					array(
						'post_mime_type' => $type,
						'post_type'      => 'attachment',
					)
				),
			);
		}
		$job      = new RenderJob( ...array_merge( get_object_vars( $this->job() ), array( 'studio' => $studio ) ) );
		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $job );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$this->assertSame( 'media.mp4', $result->filename );
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:00.000", $result->subtitles );
		wp_delete_file( $result->path );
	}

	public function test_failures_are_reported_and_foreign_ids_ignored(): void {
		file_put_contents( $this->dir . '/piper', "#!/bin/sh\necho kaputt >&2\nexit 1\n" );
		$renderer = new LocalRenderer();
		$remote   = $renderer->submit( $this->job() );
		try {
			$renderer->poll( $remote );
			$this->fail( 'No error.' );
		} catch ( RenderException $error ) {
			$this->assertStringContainsString( 'kaputt', $error->getMessage() );
		}
		$renderer->cancel( $remote );
		$this->assertSame( '', ( new Workspace() )->dir( $remote ) );
		$renderer->cancel( '../voices' );
		$this->assertSame( Status::FAILED, $renderer->poll( '../voices' )->state );
		$this->assertFileExists( $this->dir . '/voices/de_DE-thorsten-medium.onnx' );
	}

	/** Average colour of a part of a frame. */
	private function color( string $video, float $second, string $crop ): array {
		$bytes = (string) shell_exec( sprintf( '%s -v error -ss %F -i %s -frames:v 1 -vf "crop=%s,scale=1:1:flags=area" -f rawvideo -pix_fmt rgb24 -', escapeshellarg( $this->ffmpeg ), $second, escapeshellarg( $video ), $crop ) );
		return array_values( (array) unpack( 'C3', $bytes ) );
	}

	public function test_breaking_news_gets_opener_and_insert_and_audio_neither(): void {
		if ( '' === $this->ffmpeg || ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'No ffmpeg with drawtext, libx264 and a font.' );
		}
		$studio   = array( 'media' => array( 'intro' => $this->media_item( 'intro.mp4', 'video/mp4', array( '-f', 'lavfi', '-i', 'color=c=blue:s=320x240:d=1', '-pix_fmt', 'yuv420p' ) ) ) );
		$renderer = new LocalRenderer();
		$made     = array();
		foreach ( array( '', "Eilmeldung ':%{pts}" ) as $words ) {
			$job    = new RenderJob( ...array_merge( get_object_vars( $this->job() ), array( 'breaking' => $words, 'studio' => $words ? $studio : array() ) ) ); // phpcs:ignore WordPress.Arrays
			$remote = $renderer->submit( $job );
			$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
			$made[] = $renderer->fetch( $remote );
		}
		list( $plain, $result ) = $made;
		// Intro of the studio, opener, episode.
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:02.600 -->", $result->subtitles );
		list( $red, $green ) = $this->color( $result->path, 1.8, '1200:60:40:20' );
		$this->assertGreaterThan( 150, $red );
		$this->assertLessThan( 60, $green );
		$label = '40:20:60:44';
		$this->assertGreaterThan( 100, $this->color( $result->path, 3.2, $label )[0] - $this->color( $plain->path, 0.6, $label )[0] );
		$this->assertStringContainsString( $job->disclosure['short'], (string) file_get_contents( $result->path ) );
		wp_delete_file( $plain->path );
		wp_delete_file( $result->path );

		$remote = $renderer->submit( new RenderJob( ...array_merge( get_object_vars( $this->job( Availability::AUDIO ) ), array( 'breaking' => 'Eilmeldung' ) ) ) );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:00.000 -->", $result->subtitles );
		wp_delete_file( $result->path );
	}

	/**
	 * A stand-in for Python 3 that leaves what a run of the render scripts leaves.
	 *
	 * @param string $sources Folder of the render scripts, empty for one of this test.
	 */
	private function scripts( string $sources = '' ): Scripts {
		if ( '' === $sources ) {
			$sources = $this->dir . '/worker';
			foreach ( array( 'anh-render.py', 'install.py', 'anh_render/__main__.py', 'anh_render/cli.py' ) as $file ) {
				wp_mkdir_p( dirname( $sources . '/' . $file ) );
				file_put_contents( $sources . '/' . $file, '' );
			}
			file_put_contents(
				$this->dir . '/python3',
				"#!/bin/sh\nprintf 'media' > media.mp4\nprintf 'WEBVTT\\n\\n00:00:00.000 --> 00:00:01.000\\nDie Br\u00fccke ist offen.\\n' > subtitles.vtt\nprintf '%s' '{\"videos\":[]}' > result.json\n"
			);
			chmod( $this->dir . '/python3', 0755 );
			add_filter( 'anh_python_path', fn(): string => $this->dir . '/python3' );
		}
		return new Scripts( new Process(), new Host(), $sources );
	}

	public function test_the_render_scripts_make_the_episode_when_they_are_there(): void {
		$renderer = new LocalRenderer( null, null, null, $this->scripts() );
		$remote   = $renderer->submit( $this->job() );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$this->assertSame( 'media.mp4', $result->filename );
		$this->assertSame( 'media', (string) file_get_contents( $result->path ) );
		$this->assertStringContainsString( 'Die Br\u00fccke ist offen.', $result->subtitles );
		wp_delete_file( $result->path );
	}

	public function test_without_the_render_scripts_the_episode_is_made_as_before(): void {
		$renderer = new LocalRenderer( null, null, null, $this->scripts( $this->dir . '/none' ) );
		$remote   = $renderer->submit( $this->job( Availability::AUDIO ) );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$dir  = ( new Workspace() )->dir( $remote );
		$left = json_decode( (string) file_get_contents( $dir . '/scripts.json' ), true );
		$this->assertSame( 'The render scripts (folder worker/) are not installed.', $left['left_out'] );
		$result = $renderer->fetch( $remote );
		$this->assertContains( $result->filename, array( 'media.mp3', 'audio.wav' ) );
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:00.000 -->", $result->subtitles );
		wp_delete_file( $result->path );
	}
}

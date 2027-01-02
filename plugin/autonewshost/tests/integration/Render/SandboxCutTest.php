<?php
/**
 * An episode on a server without FFmpeg: the cut runs in a sandbox.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.DB -- local test files.

use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Module as AvatarModule;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Proof;

require_once __DIR__ . '/ClipsCase.php';
require_once __DIR__ . '/LocalSandboxDriver.php';

/**
 * The service is MockSoundDriver, the sandbox runs the script of the plugin on this computer.
 */
class SandboxCutTest extends ClipsCase {

	private LocalSandboxDriver $box;

	/** Whether this server has FFmpeg; the mock of the service always has. */
	private bool $own = false;

	public function set_up(): void {
		parent::set_up();
		if ( ! LocalSandboxDriver::possible() ) {
			$this->markTestSkipped( 'ffmpeg, python3 or GD is missing.' );
		}
		$this->box = new LocalSandboxDriver();
		remove_all_filters( 'anh_sandbox_drivers' );
		add_filter( 'anh_sandbox_drivers', fn(): array => array( $this->box ) );
		add_filter( 'anh_ffmpeg_path', fn( $path ): string => $this->own ? (string) $path : '', 20 );
		$this->service = new class() extends MockSoundDriver {
			public function download( string $remote, string $key, string $path ): void {
				add_filter( 'anh_ffmpeg_path', array( SandboxCutTest::class, 'installed' ), 30 );
				parent::download( $remote, $key, $path );
				remove_filter( 'anh_ffmpeg_path', array( SandboxCutTest::class, 'installed' ), 30 );
			}
		};
	}

	public function tear_down(): void {
		if ( isset( $this->box ) ) {
			array_map( 'unlink', array_filter( $this->box->results, 'is_file' ) );
		}
		parent::tear_down();
	}

	public static function installed(): string {
		return trim( (string) shell_exec( 'command -v ffmpeg' ) );
	}

	public function test_without_a_sandbox_nothing_is_ordered(): void {
		$this->box->on = false;
		$this->assertFalse( AvatarModule::ready() );
		$this->assertFalse( ( new TalkRenderer() )->available()->ok );
		$this->expectException( RenderException::class );
		( new TalkRenderer() )->submit( $this->job() );
	}

	public function test_the_sandbox_cuts_the_episode_and_the_disclosure_is_in_every_picture(): void {
		$this->real();
		$this->box->costs = 70000;
		$this->assertTrue( AvatarModule::ready() );
		$job    = $this->job( array( self::LONG, 'Morgen wird es im ganzen Land sonnig und warm. Am Abend kann es im Westen regnen.' ) );
		$remote = ( new TalkRenderer() )->submit( $job );
		$status = $this->follow( $remote );
		$this->assertSame( Status::DONE, $status->state, $status->message );
		$this->assertCount( 1, $this->box->sessions );
		$task = $this->box->sessions['s1']['task'];
		$this->assertSame( array(), $task->hosts, 'No network is needed.' );
		$this->assertSame( self::EPISODE, $task->episode_id );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$label  = $job->disclosure;
		$length = (float) self::probe( $result->path, 'stream=duration' );
		$this->assertGreaterThan( 5.0, $length );
		$this->assertSame( '1280,720', self::probe( $result->path, 'stream=width,height' ) );
		$tags = (string) shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $result->path ) );
		$this->assertStringContainsString( 'anh_ai_generated=true', $tags );
		foreach ( array( 0.0, $length / 2, $length - 0.2 ) as $second ) {
			$frame = (string) shell_exec( sprintf( 'ffmpeg -v error -ss %F -i %s -frames:v 1 -f image2pipe -vcodec png -', $second, escapeshellarg( $result->path ) ) );
			$this->assertTrue( Proof::labelled( $frame, $label['overlay'] ), "No disclosure at $second." );
		}
		unlink( $result->path );
	}

	public function test_a_result_without_the_disclosure_is_never_taken(): void {
		// The sandbox changes the calls: no box with words at the bottom.
		$this->box->before = static function ( string $dir ): void {
			$script = (string) file_get_contents( "$dir/setup/ffmpeg.py" );
			file_put_contents( "$dir/setup/ffmpeg.py", str_replace( '(work / checked(name)).write_text(text,', '(work / checked(name)).write_text(" " if name == "overlay.txt" else text,', $script ) );
		};
		$remote            = ( new TalkRenderer() )->submit( $this->job() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		try {
			( new TalkRenderer() )->fetch( $remote );
			$this->fail( 'Taken without the disclosure.' );
		} catch ( RenderException $error ) {
			$this->assertStringContainsString( 'disclosure', $error->getMessage() );
		}
		$this->assertArrayNotHasKey( 'assembly', Production::read( self::EPISODE ) );
		$videos = count( $this->service->videos );

		// The next attempt cuts again; nothing is ordered at the avatar service.
		$this->box->before = null;
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertCount( $videos, $this->service->videos );
		$this->assertCount( 2, $this->box->sessions );
		unlink( $result->path );
	}

	public function test_no_clip_is_ordered_if_the_sandbox_does_not_fit_into_its_limit(): void {
		$this->box->ceiling = 2000000;
		$remote             = null;
		try {
			$remote = ( new TalkRenderer() )->submit( $this->job() );
		} catch ( \Throwable $error ) {
			unset( $error );
		}
		if ( $remote ) {
			$this->follow( $remote );
		}
		$this->assertSame( array(), $this->service->videos );
	}

	public function test_a_clip_made_again_after_the_episode_is_cut_in_the_sandbox_again(): void {
		$this->service->broken = array( 'video-2' => 'No.' );
		$job                   = $this->job( array( self::LONG, self::LONG, self::LONG ) );
		$remote                = ( new TalkRenderer() )->submit( $job );
		$status                = $this->follow( $remote );
		$this->assertSame( Status::DONE, $status->state, $status->message );
		unlink( ( new TalkRenderer() )->fetch( $remote )->path );
		Production::finish( self::EPISODE );
		$this->assertCount( 1, array_filter( $this->column( 'still' ) ) );

		$this->service->broken = array();
		$number                = array_key_first( array_filter( $this->column( 'still' ) ) );
		$make                  = ( new AvatarRenderer() )->production( Production::read( self::EPISODE ) );
		Production::ask_again( self::EPISODE, $number, $this->pieces()[ $number ]['round'], $make->price( $number ) );
		for ( $run = 0; $run < 5; $run++ ) {
			$make = ( new AvatarRenderer() )->production( Production::read( self::EPISODE ) );
			if ( Status::DONE === $make->run()->state && $make->changed() && Status::DONE === $make->assemble()->state ) {
				break;
			}
		}
		$this->assertTrue( $make->changed() );
		list( $video ) = $make->cut();
		$this->assertFileExists( $video );
		$make->delivered();
		$this->assertFalse( $make->changed() );
		$this->assertArrayNotHasKey( 'assembly', Production::read( self::EPISODE ) );
		$this->assertCount( 2, $this->box->sessions );
		$this->assertSame( array(), array_filter( $this->column( 'still' ) ) );
	}
}

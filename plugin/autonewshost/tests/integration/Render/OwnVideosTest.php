<?php
/**
 * Own videos in the finished media, on all three ways an episode is made.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clips;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\ShowsVideos;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\OpenHands\Excerpts;
use Autonewshost\Render\OpenHands\Renderer as OpenHands;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos as ShowVideos;
use Autonewshost\Studio\RenderData;
use Autonewshost\Video\Actions;
use Autonewshost\Video\Library;

require_once __DIR__ . '/ClipsCase.php';
require_once __DIR__ . '/FakeOpenHands.php';
require_once dirname( __DIR__ ) . '/Video/VideoFiles.php';

/**
 * The film of the tests is red for its first second and green after that, with a quiet tone.
 */
class OwnVideosTest extends ClipsCase {

	use VideoFiles;

	private const FILM = array( 10, 200, 10 );

	private const SHORT = 'Und damit zum Schluss.';

	private int $newsroom;

	private int $show;

	/** @var array<string,int> */
	private array $films = array();

	/** @var array<string,string> The film of the tests, by size, rate and sound. */
	private static array $made = array();

	private FakeOpenHands $sandbox;

	private int $orders = 10;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->show     = (int) Template::save(
			array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		$this->films    = array();
		$this->sandbox  = new FakeOpenHands();
		add_filter( 'anh_local_render_dir', fn(): string => $this->dir . '-work' );
	}

	public function tear_down(): void {
		if ( isset( $this->dir ) ) {
			foreach ( array( $this->dir . '-work', Excerpts::dir() ) as $folder ) {
				( new Process() )->run( array( 'rm', '-rf', $folder ), 10 );
			}
		}
		parent::tear_down();
	}

	/**
	 * The film of the tests, made once for all of them.
	 *
	 * @param string $size  Width and height.
	 * @param int    $rate  Frames per second.
	 * @param bool   $sound Whether it has a sound.
	 */
	private static function film_file( string $size, int $rate, bool $sound ): string {
		$key = md5( $size . $rate . (int) $sound );
		if ( ! isset( self::$made[ $key ] ) ) {
			$file = get_temp_dir() . 'anh-ownvideo-' . $key . '.mp4';
			( new Process() )->run(
				array_merge(
					array( ( new Host() )->ffmpeg(), '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', "color=c=0x0ac80a:s={$size}:r={$rate}:d=4,drawbox=t=fill:c=red:enable='lt(t,1)'" ),
					$sound ? array( '-f', 'lavfi', '-i', 'sine=frequency=600:duration=4,volume=0.1' ) : array(),
					array( '-pix_fmt', 'yuv420p', $file )
				),
				60
			);
			self::$made[ $key ] = $file;
			register_shutdown_function( static fn() => @unlink( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return self::$made[ $key ];
	}

	/**
	 * An approved video of 4 seconds.
	 *
	 * @param string $size  Width and height.
	 * @param int    $rate  Frames per second.
	 * @param bool   $sound Whether it has a sound.
	 */
	private function film( string $size = '320x180', int $rate = 30, bool $sound = true, bool $subtitles = false ): int {
		$key = $size . $rate . $sound . $subtitles;
		if ( ! isset( $this->films[ $key ] ) ) {
			$file  = self::film_file( $size, $rate, $sound );
			$files = array( 'file' => self::upload_text( file_get_contents( $file ), 'film.mp4' ) );
			if ( $subtitles ) {
				$files['subtitles'] = self::upload_text( "WEBVTT\n\n00:00.500 --> 00:01.500\nVor und <i>im</i> Ausschnitt\n\n00:02.000 --> 00:02.500\nMittendrin\n\n00:03.500 --> 00:03.900\nDanach\n", 'film.vtt' );
			}
			$id    = $this->own_video( $this->newsroom, $files );
			$entry = Library::get( $id )['versions'][1];
			$done  = Actions::decide(
				Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) ),
				$id,
				array(
					'decision' => 'approved',
					'seal'     => Library::seal( $entry ),
				)
			);
			$this->assertFalse( is_wp_error( $done ), is_wp_error( $done ) ? $done->get_error_message() : '' );
			$this->films[ $key ] = $id;
		}
		return $this->films[ $key ];
	}

	/** A block with seconds 1 to 3 of a film. */
	private function block( array $change = array(), ?int $film = null ): array {
		$data = ShowVideos::resolve(
			$change + array(
				'id'    => $film ?? $this->film(),
				'title' => '',
				'start' => 1.0,
				'end'   => 3.0,
			),
			$this->newsroom
		);
		$this->assertIsArray( $data );
		return array(
			'type'     => 'video',
			'text'     => '',
			'event_id' => 0,
			'scene'    => '',
			'video'    => OwnVideos::data( OwnVideo::segment( $data ), $this->newsroom, 'de' ),
		);
	}

	/** Intro, story and end, with videos in between. */
	private function episode( array $blocks, string $format = 'video', string $breaking = '' ): RenderJob {
		$fields             = get_object_vars( $this->job( array() ) );
		$fields['segments'] = array();
		foreach ( $blocks as $block ) {
			$fields['segments'][] = is_array( $block ) ? $block : array(
				'type'     => 'story',
				'text'     => $block,
				'event_id' => self::EVENT,
				'scene'    => 'desk',
			);
		}
		return new RenderJob(
			...array(
				'show_id'  => $this->show,
				'job_id'   => ++$this->orders,
				'studio'   => RenderData::data( 0 ),
				'format'   => $format,
				'breaking' => $breaking,
			) + $fields
		);
	}

	/**
	 * Makes an episode and copies the media.
	 *
	 * @return array{file:string,subtitles:string,videos:array<int,array<string,mixed>>}
	 */
	private function make( string $way, RenderJob $job ): array {
		if ( 'openhands' === $way ) {
			return $this->in_sandbox( $job );
		}
		$renderer = 'local' === $way ? new LocalRenderer() : new TalkRenderer();
		$remote   = $renderer->submit( $job );
		$status   = 'local' === $way ? $renderer->poll( $remote ) : $this->follow( $remote );
		$this->assertSame( Status::DONE, $status->state, $status->message );
		$result = $renderer->fetch( $remote );
		$file   = $this->dir . '/' . $this->orders . '-' . $result->filename;
		rename( $result->path, $file );
		return array(
			'file'      => $file,
			'subtitles' => $result->subtitles,
			'videos'    => $result->videos,
		);
	}

	/** Runs the real render scripts on what OpenHands would get. */
	private function in_sandbox( RenderJob $job ): array {
		$worker = dirname( __DIR__, 5 ) . '/worker';
		try {
			( new Process() )->run( array( 'python3', '-c', 'import PIL' ), 20 );
		} catch ( Throwable $error ) {
			$this->markTestSkipped( 'Python with Pillow is not installed.' );
		}
		( new OpenHands( $this->sandbox ) )->submit( $job );
		$folder = $this->dir . '-work';
		wp_mkdir_p( $folder );
		foreach ( end( $this->sandbox->requests )['inputs'] as $input ) {
			isset( $input['path'] ) ? copy( $input['path'], $folder . '/' . $input['name'] ) : file_put_contents( $folder . '/' . $input['name'], $input['text'] );
		}
		( new Process() )->run( array( 'python3', '-B', __DIR__ . '/fake-worker.py', $worker, $folder . '/job.json', $folder . '/out' ), 200 );
		$result = json_decode( file_get_contents( $folder . '/out/result.json' ), true );
		$file   = current( array_filter( glob( $folder . '/out/media.*' ) ) );
		$kept   = $this->dir . '/' . $this->orders . '-' . basename( $file );
		rename( $file, $kept );
		return array(
			'file'      => $kept,
			'subtitles' => file_get_contents( $folder . '/out/subtitles.vtt' ),
			'videos'    => $result['videos'] ?? array(),
		);
	}

	private static function seconds( string $file ): float {
		return (float) self::probe( $file, 'format=duration' );
	}

	/** Mean level of a stretch in dB. */
	private function level( string $file, float $from, float $to ): float {
		$log = $this->dir . '/level.txt';
		( new Process() )->run(
			array( ( new Host() )->ffmpeg(), '-loglevel', 'error', '-ss', (string) $from, '-t', (string) ( $to - $from ), '-i', $file, '-vn', '-af', 'astats=metadata=1:reset=0,ametadata=mode=print:key=lavfi.astats.Overall.RMS_level:file=' . $log, '-f', 'null', '-' ),
			60
		);
		preg_match_all( '/RMS_level=(\S+)/', file_get_contents( $log ), $found );
		return '-inf' === end( $found[1] ) ? -200.0 : (float) end( $found[1] );
	}

	/** Cues as start, end, text. */
	private static function cues( string $vtt ): array {
		preg_match_all( '/^(\d+):(\d+):([\d.]+) --> (\d+):(\d+):([\d.]+).*\n((?:.+\n?)+)/m', $vtt, $found, PREG_SET_ORDER );
		return array_map( static fn( array $f ): array => array( $f[1] * 3600 + $f[2] * 60 + $f[3], $f[4] * 3600 + $f[5] * 60 + $f[6], trim( $f[7] ) ), $found );
	}

	public static function ways(): array {
		return array(
			'this server'    => array( 'local' ),
			'avatar service' => array( 'avatar' ),
			'OpenHands'      => array( 'openhands' ),
		);
	}

	/**
	 * The same film at the beginning, in the middle and at the end.
	 *
	 * @dataProvider ways
	 */
	public function test_length_picture_sound_and_subtitles( string $way ): void {
		$film   = $this->block();
		$plain  = $this->make( $way, $this->with_intro( array( self::LONG, self::SHORT ) ) );
		$with   = $this->make( $way, $this->with_intro( array( self::LONG, $film, self::SHORT, $film ), array( $film ) ) );
		$videos = $with['videos'];

		$this->assertSame( array(), $plain['videos'] );
		$this->assertSame( array( 0, 3, 5 ), array_column( $videos, 'segment' ) );
		$this->assertEqualsWithDelta( self::seconds( $plain['file'] ) + 6, self::seconds( $with['file'] ), 0.1 );
		$this->assertEqualsWithDelta( 0, $videos[0]['start'], 0.001 );
		$this->assertEqualsWithDelta( self::seconds( $with['file'] ), end( $videos )['end'], 0.1 );
		foreach ( $videos as $video ) {
			$this->assertEqualsWithDelta( 2.0, $video['end'] - $video['start'], 0.002 );
			// The first and the last picture belong to the excerpt, those around it do not.
			$this->assertColor( self::FILM, $with['file'], $video['start'] + 0.01 );
			$this->assertColor( self::FILM, $with['file'], $video['end'] - 0.06 );
			$this->assertGreaterThan( -40, $this->level( $with['file'], $video['start'] + 0.3, $video['end'] - 0.3 ) );
		}
		foreach ( array( $videos[0]['end'] + 0.02, $videos[1]['start'] - 0.06, $videos[1]['end'] + 0.02, $videos[2]['start'] - 0.06 ) as $second ) {
			list( $red, $green ) = self::color( $with['file'], $second );
			$this->assertFalse( $green > 170 && $red < 60, "The film is still there at $second." );
		}

		// Every sentence is as much later as videos have run before it.
		$cues  = self::cues( $with['subtitles'] );
		$films = array_values( array_filter( $cues, static fn( array $cue ): bool => 'Geheim Video' === $cue[2] ) );
		$this->assertCount( 3, $films );
		foreach ( $films as $i => $cue ) {
			$this->assertEqualsWithDelta( $videos[ $i ]['start'], $cue[0], 0.002 );
			$this->assertEqualsWithDelta( $videos[ $i ]['end'], $cue[1], 0.002 );
		}
		$spoken = array_values( array_filter( $cues, static fn( array $cue ): bool => 'Geheim Video' !== $cue[2] ) );
		$before = self::cues( $plain['subtitles'] );
		$this->assertSame( array_column( $before, 2 ), array_column( $spoken, 2 ) );
		foreach ( $before as $i => $cue ) {
			$this->assertEqualsWithDelta( $cue[0] + ( str_starts_with( $cue[2], 'Und damit' ) ? 4 : 2 ), $spoken[ $i ][0], 0.05, $cue[2] );
		}
	}

	/** The spoken disclosure first, after the given films. */
	private function with_intro( array $blocks, array $before = array() ): RenderJob {
		$intro = $this->job( array() )->segments[0];
		return $this->episode( array( ...$before, $intro, ...$blocks ) );
	}

	/**
	 * @dataProvider ways
	 */
	public function test_loudness_volume_mute_and_a_film_without_sound( string $way ): void {
		$with   = $this->make(
			$way,
			$this->with_intro(
				array(
					self::LONG,
					$this->block(),
					$this->block( array( 'volume' => 50 ) ),
					$this->block( array( 'sound' => false ) ),
					$this->block( array(), $this->film( sound: false ) ),
					self::SHORT,
				)
			)
		);
		$levels = array_map( fn( array $video ): float => $this->level( $with['file'], $video['start'] + 0.3, $video['end'] - 0.3 ), $with['videos'] );
		// The square wave of the fake voice is louder in RMS than a tone of the same loudness.
		$this->assertGreaterThan( -32, $levels[0] );
		$this->assertEqualsWithDelta( $levels[0] - 6, $levels[1], 1.0 );
		$this->assertLessThan( -80, $levels[2] );
		$this->assertLessThan( -80, $levels[3] );
	}

	/**
	 * @dataProvider ways
	 */
	public function test_upright_film_with_border_and_cut_and_another_frame_rate( string $way ): void {
		$film                 = $this->film( '180x320', 50 );
		$with                 = $this->make( $way, $this->with_intro( array( $this->block( array(), $film ), self::SHORT, $this->block( array( 'fit' => 'crop' ), $film ) ) ) );
		list( $border, $cut ) = $with['videos'];
		list( $width )        = array_map( 'intval', explode( "\n", self::probe( $with['file'], 'stream=width' ) ) );
		$at                   = fn( float $second, float $x ): array => $this->pixel( $with['file'], $second, (int) ( $width * $x ) );
		$this->assertGreaterThan( 150, $at( $border['start'] + 1, 0.5 )[1] );
		$this->assertLessThan( 40, max( $at( $border['start'] + 1, 0.1 ) ) );
		$this->assertGreaterThan( 150, $at( $cut['start'] + 1, 0.1 )[1] );
		$this->assertSame( '25/1', trim( self::probe( $with['file'], 'stream=avg_frame_rate' ) ) );
	}

	/** Colour of one point in the upper third. */
	private function pixel( string $file, float $second, int $x ): array {
		$raw = ( new Process() )->run( array( ( new Host() )->ffmpeg(), '-loglevel', 'error', '-ss', sprintf( '%.3F', $second ), '-i', $file, '-frames:v', '1', '-vf', "crop=2:2:$x:ih/3,scale=1:1,format=rgb24", '-f', 'rawvideo', '-' ), 60 );
		return array_values( unpack( 'C3', $raw ) );
	}

	/**
	 * @dataProvider ways
	 */
	public function test_supplied_subtitles_are_cut_to_the_excerpt( string $way ): void {
		$with  = $this->make( $way, $this->with_intro( array( self::SHORT, $this->block( array(), $this->film( subtitles: true ) ) ) ) );
		$start = $with['videos'][0]['start'];
		$cues  = array_slice( self::cues( $with['subtitles'] ), -2 );
		$this->assertStringContainsString( 'im Ausschnitt', $cues[0][2] );
		$this->assertEqualsWithDelta( $start, $cues[0][0], 0.002 );
		$this->assertEqualsWithDelta( $start + 0.5, $cues[0][1], 0.002 );
		$this->assertSame( 'Mittendrin', $cues[1][2] );
		$this->assertEqualsWithDelta( $start + 1, $cues[1][0], 0.002 );
		$this->assertStringNotContainsString( 'Danach', $with['subtitles'] );
	}

	/**
	 * @dataProvider ways
	 */
	public function test_after_the_opener_of_breaking_news( string $way ): void {
		$intro = $this->job( array() )->segments[0];
		$with  = $this->make( $way, $this->episode( array( $this->block(), $intro, self::SHORT ), 'video', 'EIL' ) );
		$this->assertEqualsWithDelta( 1.6, $with['videos'][0]['start'], 0.05 );
		$this->assertColor( self::FILM, $with['file'], $with['videos'][0]['start'] + 0.02 );
	}

	/** @return array<string,array{0:string}> The avatar service makes no episodes without a picture. */
	public static function ways_of_sound(): array {
		return array_diff_key( self::ways(), array( 'avatar service' => true ) );
	}

	/**
	 * @dataProvider ways_of_sound
	 */
	public function test_without_a_picture_the_sound_runs_and_a_silent_film_is_named( string $way ): void {
		$intro  = $this->job( array() )->segments[0];
		$plain  = $this->make( $way, $this->episode( array( $intro, self::LONG, self::SHORT ), 'audio' ) );
		$length = self::seconds( $plain['file'] );
		$with   = $this->make( $way, $this->episode( array( $intro, self::LONG, $this->block(), self::SHORT, $this->block( array( 'sound' => false ) ), $this->block( array(), $this->film( sound: false ) ) ), 'audio' ) );
		$this->assertStringEndsWith( '.mp3', $with['file'] );
		$this->assertEqualsWithDelta( $length + 2, self::seconds( $with['file'] ), 0.15 );
		$this->assertSame( array( 2, 4, 5 ), array_column( $with['videos'], 'segment' ) );
		$this->assertSame( array( OwnVideos::SILENT, OwnVideos::SILENT ), array_column( $with['videos'], 'left_out' ) );
		$this->assertGreaterThan( -40, $this->level( $with['file'], $with['videos'][0]['start'] + 0.3, $with['videos'][0]['end'] - 0.3 ) );
	}

	public function test_this_server_without_ffmpeg(): void {
		$intro = $this->job( array() )->segments[0];
		$skip  = $this->block( array( 'missing' => 'skip' ) );
		$wait  = $this->block();
		add_filter( 'anh_ffmpeg_path', '__return_empty_string' );
		$renderer = new LocalRenderer();
		$this->assertNotSame( '', $renderer->refuses_videos( array( $skip['video'], $wait['video'] ) ) );
		$this->assertSame( '', $renderer->refuses_videos( array( $skip['video'] ) ) );
		$with = $this->make( 'local', $this->episode( array( $intro, $skip, self::SHORT ) ) );
		$this->assertStringEndsWith( '.wav', $with['file'] );
		$this->assertSame(
			array(
				array(
					'segment'  => 1,
					'left_out' => OwnVideos::NO_FFMPEG,
				),
			),
			$with['videos']
		);
	}

	public function test_openhands_gets_only_the_excerpt_or_each_file_once(): void {
		$job    = $this->with_intro( array( $this->block(), self::SHORT, $this->block(), $this->block( array( 'sound' => false ) ) ) );
		$films  = static fn( array $request ): array => array_values( array_filter( $request['inputs'], static fn( array $input ): bool => str_starts_with( $input['name'], 'own-video-' ) ) );
		$job_of = static fn( array $request ): array => json_decode( $request['inputs'][0]['text'], true );

		( new OpenHands( $this->sandbox ) )->submit( $job );
		$sent = $films( $this->sandbox->requests[0] );
		$this->assertCount( 2, $sent );
		$this->assertEqualsWithDelta( 2.0, self::seconds( $sent[0]['path'] ), 0.05 );
		$this->assertSame( '', trim( self::probe( $sent[1]['path'], 'stream=codec_name', 'a' ) ) );
		$video = $job_of( $this->sandbox->requests[0] )['segments'][1]['video'];
		$this->assertSame( array( 'own-video-1.mp4', 0, 2 ), array( $video['file'], (int) $video['start'], (int) $video['end'] ) );
		$this->assertArrayNotHasKey( 'path', $video );

		add_filter( 'anh_ffmpeg_path', '__return_empty_string' );
		( new OpenHands( $this->sandbox ) )->submit( $job );
		$sent = $films( $this->sandbox->requests[1] );
		$this->assertCount( 1, $sent );
		$this->assertSame( Library::usable( $this->film(), $this->newsroom )['path'], $sent[0]['path'] );
		$this->assertSame( 1, (int) $job_of( $this->sandbox->requests[1] )['segments'][1]['video']['start'] );
	}

	public function test_the_avatar_service_neither_counts_nor_shows_own_videos(): void {
		$this->make( 'avatar', $this->with_intro( array( self::SHORT ) ) );
		$paid = self::costs();
		Production::forget( self::EPISODE );
		$renderer = new TalkRenderer();
		$remote   = $renderer->submit( $this->with_intro( array( $this->block(), self::SHORT ) ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array_merge( $paid, $paid ), self::costs() );
		$this->assertCount( 2, $this->pieces() );
		$this->assertCount( 2, Clips::of( self::EPISODE )['clips'] ?? array( 1, 2 ) );
	}

	public function test_only_some_renderers_show_videos(): void {
		$this->assertNotInstanceOf( ShowsVideos::class, new AvatarRenderer() );
		foreach ( array( new TalkRenderer(), new LocalRenderer(), new OpenHands( $this->sandbox ) ) as $renderer ) {
			$this->assertInstanceOf( ShowsVideos::class, $renderer );
		}
	}

	/**
	 * @dataProvider ways
	 */
	public function test_a_film_that_is_gone_makes_the_job_wait( string $way ): void {
		$job = $this->with_intro( array( $this->block(), self::SHORT ) );
		Actions::decide(
			Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) ),
			$this->film(),
			array(
				'decision' => 'rejected',
				'seal'     => Library::seal( Library::get( $this->film() )['versions'][1] ),
				'reason'   => 'Test',
			)
		);
		$this->expectException( RenderLimit::class );
		$this->make( $way, $job );
	}
}

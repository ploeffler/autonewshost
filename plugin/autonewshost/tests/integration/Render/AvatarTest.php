<?php
/**
 * Avatar services and avatar fields inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Approval\Episode;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Render\Avatar\Page;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/MockAvatarDriver.php';

/**
 * Limit, costs, disclosure in the video, key handling and the job fields.
 */
class AvatarTest extends WP_UnitTestCase {

	private const KEY = 'secret-avatar-key-123';

	private MockAvatarDriver $driver;

	/** @var string[] */
	private array $files = array();

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		DataInstaller::maybe_upgrade();
		$this->driver = new MockAvatarDriver();
		add_filter( 'anh_avatar_drivers', fn(): array => array( $this->driver ) );
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	private function on( float $limit = 5.0, float $price = 1.0 ): void {
		$this->assertTrue( Config::save( true, 'mock', self::KEY, $limit, $price ) );
	}

	private function job( string $format = Availability::VIDEO, string $story = 'Die Brücke ist offen. Das teilte die Stadt mit.' ): RenderJob {
		$label    = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$segments = array();
		foreach ( array( $label['spoken'], $story ) as $text ) {
			$segments[] = array(
				'type'     => 'story',
				'text'     => $text,
				'event_id' => 1,
			);
		}
		return new RenderJob(
			3,
			7,
			2,
			'hash',
			1,
			'de',
			$format,
			'Kurz',
			$segments,
			array(
				'name'  => 'Alex',
				'voice' => '',
			),
			array(),
			array(),
			true,
			$label
		);
	}

	private function video(): string {
		$ffmpeg = ( new Host() )->ffmpeg();
		if ( '' === $ffmpeg || ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$file = get_temp_dir() . 'anh-mock-' . wp_generate_password( 8, false ) . '.mp4';
		( new Process() )->run(
			array( $ffmpeg, '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', 'color=s=320x240:r=5', '-f', 'lavfi', '-i', 'sine', '-t', '2', '-c:v', 'libx264', '-c:a', 'aac', $file ),
			60
		);
		$this->files[] = $file;
		return $file;
	}

	public function test_off_by_default_and_nothing_without_a_limit(): void {
		$renderer = new AvatarRenderer();
		$this->assertFalse( $renderer->available()->ok );
		$this->assertSame( array(), Module::renderers( array() ) );
		$this->assertSame( array( 'local' ), Module::order( array( 'local' ) ) );

		$this->on( 0.0 );
		$this->assertStringContainsString( 'daily limit', Config::missing() );
		$this->assertSame( array(), Module::renderers( array() ) );
		try {
			$renderer->submit( $this->job() );
			$this->fail( 'Ordered without a limit.' );
		} catch ( RenderException $error ) {
			$this->assertSame( array(), $this->driver->requests );
		}
	}

	public function test_key_is_stored_encrypted(): void {
		$this->on();
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( get_option( Config::OPTION ) ) );
		$this->assertSame( self::KEY, Config::key() );
		Config::save( true, 'mock', '', 5.0, 1.0 );
		$this->assertSame( self::KEY, Config::key() );
		Config::save( false, 'mock', '', 5.0, 1.0, true );
		$this->assertSame( '', Config::key() );
	}

	public function test_video_gets_the_disclosure_costs_are_counted(): void {
		global $wpdb;
		$this->driver->video = $this->video();
		$this->on();
		$renderer = new AvatarRenderer();
		$this->assertTrue( $renderer->available()->ok );
		$this->assertSame( array( 'avatar', 'local' ), Module::order( array( 'local' ) ) );

		$remote = $renderer->submit( $this->job() );
		$this->assertStringContainsString( 'Die Brücke ist offen.', $this->driver->requests[0]->text );
		$table = Schema::table( 'usage' );
		$row   = $wpdb->get_row( "SELECT * FROM {$table} WHERE call_type = 'avatar'", ARRAY_A ); // phpcs:ignore
		$this->assertSame( 'avatar:mock', $row['connection'] );
		$this->assertSame( AvatarRenderer::spent(), (int) $row['cost_micro'] );
		$this->assertGreaterThan( 0, (int) $row['cost_micro'] );

		$status = $renderer->poll( $remote );
		$this->assertSame( Status::DONE, $status->state );
		$this->assertStringNotContainsString( self::KEY, $status->message );

		$result        = $renderer->fetch( $remote );
		$this->files[] = $result->path;
		$this->assertSame( $this->job()->disclosure, $result->disclosure );
		$this->assertStringStartsWith( 'WEBVTT', $result->subtitles );
		$this->assertStringContainsString( '--> 00:00:0', $result->subtitles );
		$this->assertNotSame( hash_file( 'sha256', $this->driver->video ), hash_file( 'sha256', $result->path ) );
		$probe = shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $result->path ) );
		$this->assertStringContainsString( $this->job()->disclosure['description'], (string) $probe );
	}

	public function test_limit_waits_and_audio_is_refused(): void {
		$this->driver->video = $this->video();
		$this->on( 0.0001 );
		try {
			( new AvatarRenderer() )->submit( $this->job() );
			$this->fail( 'Limit ignored.' );
		} catch ( RenderLimit $limit ) {
			$this->assertSame( array(), $this->driver->requests );
			$this->assertSame( 0, AvatarRenderer::spent() );
		}
		$this->on();
		$this->expectException( RenderException::class );
		( new AvatarRenderer() )->submit( $this->job( Availability::AUDIO ) );
	}

	public function test_errors_lose_the_key_and_cancel_reaches_the_service(): void {
		$this->driver->video = $this->video();
		$this->on();
		$renderer              = new AvatarRenderer();
		$this->driver->refuses = new \RuntimeException( 'bad key ' . self::KEY );
		try {
			$renderer->submit( $this->job() );
			$this->fail( 'No error.' );
		} catch ( RenderException $error ) {
			$this->assertStringNotContainsString( self::KEY, $error->getMessage() );
		}
		$this->driver->refuses = null;
		$renderer->cancel( $renderer->submit( $this->job() ) );
		$this->assertSame( array( 'order-1' ), $this->driver->cancelled );
		$this->assertSame( Status::FAILED, $renderer->poll( '7:gone' )->state );
	}

	public function test_presenter_fields_and_openhands_request(): void {
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		$newsroom = Repository::find( 'allgemein' )->id;
		$member   = Repository::staff( $newsroom, Roles::PRESENTER )[0];
		$episode  = new Episode( 41, 2, null, 'approved', 1, 'hash' );
		update_option( Speaker::PREFIX . $episode->id, array( 'id' => $member->id ) );
		$base = array(
			'name'  => $member->name,
			'voice' => '',
		);

		$this->assertSame( $base, Looks::presenter( $base, array(), $episode ) );
		$this->assertTrue( Looks::save( $member->id, 'kim', array() ) );
		$this->assertSame( 'kim', Looks::presenter( $base, array(), $episode )['figure'] );
		$this->assertFalse( Looks::save( $member->id, 'picture', array( 'x' => 2 ) ) );

		$image         = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->files[] = (string) get_attached_file( $image );
		update_post_meta( $member->id, Repository::META_IMAGES, array( $image ) );
		$this->assertSame( array( $image ), Repository::member( $member->id )->images );
		$this->assertTrue( Looks::save( $member->id, 'picture', Looks::MOUTH ) );
		$fields = Looks::presenter( $base, array(), $episode );
		$this->assertSame( $image, $fields['image_attachment'] );

		$request = Looks::openhands(
			array(
				'inputs' => array(
					array(
						'name' => 'job.json',
						'text' => wp_json_encode(
							array(
								'presenter' => $fields,
								'studio'    => new stdClass(),
							)
						),
					),
				),
			)
		);
		$text    = $request['inputs'][0]['text'];
		$job     = json_decode( $text );
		$this->assertSame( 'presenter.jpg', $job->presenter->image );
		$this->assertStringNotContainsString( 'image_attachment', $text );
		$this->assertStringContainsString( '"studio":{}', $text );
		$this->assertSame( get_attached_file( $image ), $request['inputs'][1]['path'] );

		// Everybody else who speaks.
		$others = Looks::co_presenters( array( array( 'id' => $member->id ) + $base, array( 'id' => 0 ) + $base ) );
		$this->assertSame( $image, $others[0]['image_attachment'] );
		$this->assertArrayNotHasKey( 'image_attachment', $others[1] );
		$request = Looks::openhands(
			array(
				'inputs' => array(
					array(
						'name' => 'job.json',
						'text' => wp_json_encode(
							array(
								'presenter'     => $fields,
								'co_presenters' => array( $base, $fields ),
							)
						),
					),
				),
			)
		);
		$job     = json_decode( $request['inputs'][0]['text'] );
		$this->assertStringNotContainsString( 'image_attachment', $request['inputs'][0]['text'] );
		$this->assertSame( 'presenter-3.jpg', $job->co_presenters[1]->image );
		$this->assertSame( array( 'job.json', 'presenter.jpg', 'presenter-3.jpg' ), array_column( $request['inputs'], 'name' ) );
	}

	public function test_only_people_with_the_right_change_settings(): void {
		Actor::reset();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = Page::save_service( Actor::current(), array( 'max_day_usd' => '5' ) );
		$this->assertWPError( $result );
		$this->assertFalse( Config::all()['enabled'] );
	}

	public function test_breaking_news_gets_opener_and_insert(): void {
		$this->driver->video = $this->video();
		$this->on();
		$renderer = new AvatarRenderer();
		$seconds  = static fn( string $path ): float => (float) shell_exec( 'ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg( $path ) );
		$results  = array();
		foreach ( array( '', 'Eilmeldung' ) as $words ) {
			$remote        = $renderer->submit( new RenderJob( ...array_merge( get_object_vars( $this->job() ), array( 'breaking' => $words ) ) ) );
			$results[]     = $renderer->fetch( $remote );
			$this->files[] = end( $results )->path;
		}
		$this->assertEqualsWithDelta( $seconds( $results[0]->path ) + 1.6, $seconds( $results[1]->path ), 0.1 );
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:01.600 -->", $results[1]->subtitles );
		$probe = shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $results[1]->path ) );
		$this->assertStringContainsString( $this->job()->disclosure['description'], (string) $probe );
	}

	public function test_other_episodes_leave_the_reserve_alone(): void {
		// The stand-in for ffmpeg: this also has to hold where none is installed.
		$program = get_temp_dir() . 'anh-ffmpeg-' . wp_generate_password( 8, false );
		copy( dirname( __DIR__ ) . '/Anchor/fake-ffmpeg.php', $program );
		chmod( $program, 0755 );
		$this->files[] = $program;
		add_filter( 'anh_ffmpeg_path', static fn(): string => $program );
		add_filter( 'anh_render_font', static fn(): string => __FILE__ );
		Config::save( true, 'mock', self::KEY, 5.0, 1.0, false, array( 'reserve_usd' => 5.0 ) );
		$renderer = new AvatarRenderer();
		$this->assertTrue( $renderer->available()->ok );
		$this->expectException( RenderException::class );
		$this->expectExceptionMessage( 'held back for breaking news' );
		try {
			$renderer->submit( $this->job() );
		} finally {
			$this->assertSame( array(), $this->driver->requests );
		}
	}
}

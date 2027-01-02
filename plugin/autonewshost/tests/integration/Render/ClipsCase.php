<?php
/**
 * An episode made of several clips inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/MockRenderer.php';
require_once __DIR__ . '/MockAvatarDriver.php';
require_once __DIR__ . '/MockSoundDriver.php';

/**
 * Settings, jobs and what is stored; the service is class MockSoundDriver.
 */
abstract class ClipsCase extends WP_UnitTestCase {

	protected const EPISODE = 7;
	protected const SHOW    = 2;
	protected const EVENT   = 5;

	protected const RED   = array( 200, 30, 30 );
	protected const GREEN = array( 30, 160, 60 );
	protected const BLUE  = array( 40, 60, 200 );
	protected const GOLD  = array( 220, 180, 20 );
	protected const WHITE = array( 240, 240, 240 );

	/** 171 characters: with the voice of the test 4.3 seconds. */
	protected const LONG = 'Die Brücke über den Fluss ist nach langer Zeit wieder offen. Das teilte die Stadt heute früh mit. Viele Menschen kamen zur Feier an das Ufer. Am Abend spielte eine Kapelle.';

	protected string $dir;

	protected MockSoundDriver $service;

	protected MockRenderer $other;

	/** @var array<string,int> */
	protected array $pictures = array();

	public function set_up(): void {
		parent::set_up();
		DataInstaller::maybe_upgrade();
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->dir = get_temp_dir() . 'anh-test-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir . '/voices' );
		foreach ( array( 'de_DE-thorsten-medium', 'de_DE-kerstin-low' ) as $voice ) {
			touch( $this->dir . '/voices/' . $voice . '.onnx' );
			touch( $this->dir . '/voices/' . $voice . '.onnx.json' );
		}
		copy( __DIR__ . '/fake-piper.php', $this->dir . '/piper' );
		chmod( $this->dir . '/piper', 0755 );
		add_filter( 'anh_piper_path', fn(): string => $this->dir . '/piper' );
		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/voices' );
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
		$this->service = new MockSoundDriver();
		add_filter( 'anh_avatar_drivers', fn(): array => array( $this->service, new MockAvatarDriver() ) );
		$this->other = new MockRenderer();
		add_filter( 'anh_renderers', fn(): array => array( $this->other ), 99 );
		$this->pictures = array();
		update_option( Speaker::PREFIX . self::EPISODE, array( 'id' => 71 ) );
		$this->on();
	}

	public function tear_down(): void {
		if ( isset( $this->dir ) ) {
			$this->assertSame( array(), (array) glob( get_temp_dir() . 'anh-avatar-*' ), 'A temporary file was left behind.' );
			foreach ( $this->folders() as $folder ) {
				Folder::remove( basename( $folder ) );
			}
			array_map( 'unlink', array( ...glob( $this->dir . '/voices/*' ), ...array_filter( glob( $this->dir . '/*' ), 'is_file' ) ) );
			rmdir( $this->dir . '/voices' );
			rmdir( $this->dir );
		}
		$this->remove_added_uploads();
		parent::tear_down();
	}

	protected function on( float $limit = 50.0, array $voices = array(), string $driver = 'mock-sound' ): void {
		$this->assertTrue(
			Config::save(
				true,
				$driver,
				'secret-key',
				$limit,
				1.0,
				false,
				array(
					'model'        => MockSoundDriver::MODEL,
					'prices'       => array( MockSoundDriver::MODEL => 6.0 ),
					'usd_per_1000' => 0.1,
					'voices'       => $voices,
				)
			)
		);
	}

	/**
	 * The service really renders the picture, small and without grain: for the tests that judge
	 * the finished film. All others take the stand-in of FastFilm and never encode a picture.
	 */
	protected function real(): void {
		$this->service->real();
	}

	/** This server cannot speak, so the person needs a voice of the service. */
	protected function without_piper(): void {
		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
		if ( ! Config::all()['voices'] ) {
			$this->voiced();
		}
	}

	/** Chooses voices of the service: whoever has one speaks with it. */
	protected function voiced( array $voices = array( 71 => 'Paid_A' ) ): void {
		$config = Config::all();
		Config::save_use( true, $config['driver'], $config['max_day_usd'], 1.0, array( 'voices' => $voices ) );
	}

	/** @return string[] */
	protected function folders(): array {
		return (array) glob( Folder::root() . '/*', GLOB_ONLYDIR );
	}

	/** A picture of one colour in the media library. */
	protected function picture( array $color, string $type = 'png' ): int {
		$name = implode( '-', $color ) . '.' . $type;
		if ( ! isset( $this->pictures[ $name ] ) ) {
			$image = imagecreatetruecolor( 320, 180 );
			imagefill( $image, 0, 0, imagecolorallocate( $image, ...$color ) );
			$file = $this->dir . '/' . $name;
			'png' === $type ? imagepng( $image, $file ) : imagewebp( $image, $file );
			$this->pictures[ $name ] = (int) self::factory()->attachment->create_upload_object( $file );
		}
		return $this->pictures[ $name ];
	}

	/**
	 * A job; the disclosure is a block of its own, as in a real script.
	 *
	 * @param array<int,string|array<string,mixed>> $blocks Texts, or fields of a block.
	 * @param array<int,array<string,mixed>>        $people Changes for the presenters.
	 * @param int                                   $show   Show the episode belongs to.
	 */
	protected function job( array $blocks = array( self::LONG ), int $job = 3, array $people = array( array() ), array $scenes = array(), string $language = 'de', int $show = self::SHOW ): RenderJob {
		$label    = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
		$segments = array(
			array(
				'type'     => 'intro',
				'text'     => $label['spoken'],
				'event_id' => 0,
			),
		);
		foreach ( $blocks as $block ) {
			$segments[] = ( is_array( $block ) ? $block : array( 'text' => $block ) ) + array(
				'type'     => 'story',
				'event_id' => self::EVENT,
				'scene'    => 'desk',
			);
		}
		$people = array_map(
			fn( array $person ): array => array_filter(
				$person + array(
					'name'             => 'Alex',
					'voice'            => 'de_DE-thorsten-medium',
					'image_attachment' => $this->picture( self::RED ),
				)
			) + array( 'voice' => '' ),
			$people
		);
		return new RenderJob(
			$job,
			self::EPISODE,
			$show,
			'hash' . $job,
			1,
			$language,
			Availability::VIDEO,
			'Kurz',
			$segments,
			$people[0],
			array( 'scenes' => array_map( static fn( int $id ): array => array( 'attachment_id' => $id ), $scenes ) ),
			array(),
			true,
			$label,
			'',
			'',
			array_slice( $people, 1 )
		);
	}

	/** The report behind the story has a picture. */
	protected function report_picture( array $color ): void {
		$post = self::factory()->post->create();
		set_post_thumbnail( $post, $this->picture( $color ) );
		$source = new ArrayEventSource( array( new Event( self::EVENT, title: 'Brücke offen', post_id: $post ) ) );
		add_filter( 'anh_event_source', static fn() => $source );
	}

	/** Asks until something else than RUNNING comes back. */
	protected function follow( string $remote, ?AvatarRenderer $renderer = null, int $most = 20 ): Status {
		do {
			$status = ( $renderer ?? new TalkRenderer() )->poll( $remote );
			$this->assertLessThanOrEqual( Production::PARALLEL, count( $this->in_flight() ) );
		} while ( Status::RUNNING === $status->state && --$most > 0 );
		return $status;
	}

	/** @return array<int,array<string,mixed>> */
	protected function in_flight(): array {
		return array_filter(
			$this->pieces(),
			static fn( array $p ): bool => 'open' === $p['state'] && in_array( $p['clip']['step'], array( Clip::FILMING, Clip::SPEAKING ), true )
		);
	}

	/** @return array<int,array<string,mixed>> */
	protected function pieces(): array {
		return Production::read( self::EPISODE )['pieces'] ?? array();
	}

	/** @return array<int,mixed> One field of all pieces. */
	protected function column( string $name ): array {
		return array_column( $this->pieces(), $name );
	}

	/** Costs in the usage table: list of purpose and millionths of a US dollar. */
	protected static function costs(): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return array_map(
			static fn( array $row ): array => array( $row['purpose'], (int) $row['cost_micro'] ),
			$wpdb->get_results( "SELECT purpose, cost_micro FROM {$table} WHERE call_type = 'avatar' ORDER BY id", ARRAY_A ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/** Submits and expects a refusal that hands the job to the next renderer. */
	protected function refused( RenderJob $job ): string {
		$renderer = new TalkRenderer();
		$this->assertTrue( $renderer->available()->ok );
		try {
			$renderer->submit( $job );
		} catch ( RenderLimit $limit ) {
			$this->fail( 'It waits: ' . $limit->getMessage() );
		} catch ( RenderException $error ) {
			$this->assertFalse( $renderer->available()->ok, 'The next renderer does not take over.' );
			return $error->getMessage();
		}
		$this->fail( 'Not refused.' );
	}

	/** Colour of a frame in its upper middle, where no text is. */
	protected static function color( string $video, float $second ): array {
		$bytes = (string) shell_exec( sprintf( 'ffmpeg -v error -ss %F -i %s -frames:v 1 -vf "crop=iw/8:ih/4:iw*7/16:ih/8,scale=1:1" -f rawvideo -pix_fmt rgb24 -', $second, escapeshellarg( $video ) ) );
		return array_values( (array) unpack( 'C3', $bytes ) );
	}

	protected function assertColor( array $expected, string $video, float $second ): void {
		$found = self::color( $video, $second );
		foreach ( $expected as $i => $value ) {
			$this->assertEqualsWithDelta( $value, $found[ $i ], 25, sprintf( 'At %.2f s: %s instead of %s', $second, implode( ',', $found ), implode( ',', $expected ) ) );
		}
	}

	protected static function probe( string $video, string $entries, string $stream = 'v' ): string {
		return trim( (string) shell_exec( 'ffprobe -v error -select_streams ' . $stream . ' -show_entries ' . $entries . ' -of csv=p=0 ' . escapeshellarg( $video ) ) );
	}

	/** Makes a paid failure as old as the limit for a click. */
	protected function hours_later( int $hours ): void {
		$state = get_option( AvatarRenderer::PREFIX . self::EPISODE );
		foreach ( $state['pieces'] as $i => $piece ) {
			$state['pieces'][ $i ]['failed_at'] -= $hours * HOUR_IN_SECONDS;
			$state['pieces'][ $i ]['retry_at']   = 0;
		}
		update_option( AvatarRenderer::PREFIX . self::EPISODE, $state, false );
	}
}

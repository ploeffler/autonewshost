<?php
/**
 * Episodes made of several clips inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Episode\Chapters;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Render\Avatar\Motion;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\Rejected;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Text;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/MockRenderer.php';
require_once __DIR__ . '/MockAvatarDriver.php';
require_once __DIR__ . '/MockSoundDriver.php';

/**
 * Splitting, order of work, costs, failures and the cut.
 */
class ClipsTest extends WP_UnitTestCase {

	private const EPISODE = 7;
	private const SHOW    = 2;
	private const EVENT   = 5;

	private const RED   = array( 200, 30, 30 );
	private const GREEN = array( 30, 160, 60 );
	private const BLUE  = array( 40, 60, 200 );
	private const GOLD  = array( 220, 180, 20 );
	private const WHITE = array( 240, 240, 240 );

	/** 171 characters: with the voice of the test 4.3 seconds. */
	private const LONG = 'Die Brücke über den Fluss ist nach langer Zeit wieder offen. Das teilte die Stadt heute früh mit. Viele Menschen kamen zur Feier an das Ufer. Am Abend spielte eine Kapelle.';

	private string $dir;

	private MockSoundDriver $service;

	private MockRenderer $other;

	/** @var array<string,int> */
	private array $pictures = array();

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

	private function on( float $limit = 50.0, array $voices = array( 71 => 'Paid_A' ), string $driver = 'mock-sound' ): void {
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

	private function without_piper(): void {
		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
	}

	/** @return string[] */
	private function folders(): array {
		return (array) glob( Folder::root() . '/*', GLOB_ONLYDIR );
	}

	/** A picture of one colour in the media library. */
	private function picture( array $color, string $type = 'png' ): int {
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
	 */
	private function job( array $blocks = array( self::LONG ), int $job = 3, array $people = array( array() ), array $scenes = array(), string $language = 'de' ): RenderJob {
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
			self::SHOW,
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
	private function report_picture( array $color ): void {
		$post = self::factory()->post->create();
		set_post_thumbnail( $post, $this->picture( $color ) );
		$source = new ArrayEventSource( array( new Event( self::EVENT, title: 'Brücke offen', post_id: $post ) ) );
		add_filter( 'anh_event_source', static fn() => $source );
	}

	/** Asks until something else than RUNNING comes back. */
	private function follow( string $remote, ?AvatarRenderer $renderer = null, int $most = 20 ): Status {
		do {
			$status = ( $renderer ?? new TalkRenderer() )->poll( $remote );
			$this->assertLessThanOrEqual( Production::PARALLEL, count( $this->in_flight() ) );
		} while ( Status::RUNNING === $status->state && --$most > 0 );
		return $status;
	}

	/** @return array<int,array<string,mixed>> */
	private function in_flight(): array {
		return array_filter(
			$this->pieces(),
			static fn( array $p ): bool => 'open' === $p['state'] && in_array( $p['clip']['step'], array( Clip::FILMING, Clip::SPEAKING ), true )
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function pieces(): array {
		return Production::read( self::EPISODE )['pieces'] ?? array();
	}

	/** @return array<int,mixed> One field of all pieces. */
	private function column( string $name ): array {
		return array_column( $this->pieces(), $name );
	}

	/** Costs in the usage table: list of purpose and millionths of a US dollar. */
	private static function costs(): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return array_map(
			static fn( array $row ): array => array( $row['purpose'], (int) $row['cost_micro'] ),
			$wpdb->get_results( "SELECT purpose, cost_micro FROM {$table} WHERE call_type = 'avatar' ORDER BY id", ARRAY_A ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/** Submits and expects a refusal that hands the job to the next renderer. */
	private function refused( RenderJob $job ): string {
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
	private static function color( string $video, float $second ): array {
		$bytes = (string) shell_exec( sprintf( 'ffmpeg -v error -ss %F -i %s -frames:v 1 -vf "crop=iw/8:ih/4:iw*7/16:ih/8,scale=1:1" -f rawvideo -pix_fmt rgb24 -', $second, escapeshellarg( $video ) ) );
		return array_values( (array) unpack( 'C3', $bytes ) );
	}

	private function assertColor( array $expected, string $video, float $second ): void {
		$found = self::color( $video, $second );
		foreach ( $expected as $i => $value ) {
			$this->assertEqualsWithDelta( $value, $found[ $i ], 25, sprintf( 'At %.2f s: %s instead of %s', $second, implode( ',', $found ), implode( ',', $expected ) ) );
		}
	}

	private static function probe( string $video, string $entries, string $stream = 'v' ): string {
		return trim( (string) shell_exec( 'ffprobe -v error -select_streams ' . $stream . ' -show_entries ' . $entries . ' -of csv=p=0 ' . escapeshellarg( $video ) ) );
	}

	/** Makes a paid failure as old as the limit for a click. */
	private function hours_later( int $hours ): void {
		$state = get_option( AvatarRenderer::PREFIX . self::EPISODE );
		foreach ( $state['pieces'] as $i => $piece ) {
			$state['pieces'][ $i ]['failed_at'] -= $hours * HOUR_IN_SECONDS;
			$state['pieces'][ $i ]['retry_at']   = 0;
		}
		update_option( AvatarRenderer::PREFIX . self::EPISODE, $state, false );
	}

	public function test_several_clips_become_one_video(): void {
		$this->report_picture( self::BLUE );
		$this->service->sizes = array( '320x180', '640x360', '360x640' );

		$job    = $this->job(
			array(
				array(
					'text'   => self::LONG . ' ' . self::LONG,
					'insert' => 'total',
				),
				array(
					'text'     => 'Das war es für heute aus der Redaktion. Bis zum nächsten Mal.',
					'type'     => 'outro',
					'event_id' => 0,
				),
			),
			scenes: array( 'total' => $this->picture( self::GREEN, 'webp' ) )
		);
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( array( 0, 1, 1, 2 ), $this->column( 'block' ) );
		$words = implode( ' ', array_map( static fn( $r ): string => $r->text, $this->service->videos ) );
		$this->assertSame( implode( ' ', array_column( $job->segments, 'text' ) ), $words, 'Every word once and in order.' );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertSame( $job->disclosure, $result->disclosure );
		$lengths = $this->column( 'length' );
		$total   = array_sum( $lengths );
		$this->assertSame( '640,360,25/1', self::probe( $result->path, 'stream=width,height,r_frame_rate' ) );
		$this->assertEqualsWithDelta( $total, (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
		$this->assertEqualsWithDelta( $total, (float) self::probe( $result->path, 'stream=duration', 'a' ), 0.05 );
		$tags = (string) shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $result->path ) );
		$this->assertStringContainsString( $job->disclosure['description'], $tags );
		$this->assertStringContainsString( 'anh_ai_generated=true', $tags );

		// Scene over the beginning of the block, report over the cut inside it, hard cuts elsewhere.
		list( $first, $second, $third ) = $lengths;
		$this->assertColor( self::RED, $result->path, $first - 0.2 );
		$this->assertColor( self::GREEN, $result->path, $first + 0.2 );
		$this->assertColor( self::GREEN, $result->path, $first + 2.2 );
		$this->assertColor( self::RED, $result->path, $first + 2.8 );
		$cut = $first + $second;
		$this->assertColor( self::BLUE, $result->path, $cut - 0.8 );
		$this->assertColor( self::BLUE, $result->path, $cut + 0.8 );
		$this->assertColor( self::RED, $result->path, $cut + 1.6 );
		$this->assertColor( self::RED, $result->path, $cut + $third - 0.2 );
		$this->assertColor( self::RED, $result->path, $cut + $third + 0.2 );

		// Subtitles follow the final video, a sentence of the last block included.
		$this->assertStringStartsWith( 'WEBVTT', $result->subtitles );
		preg_match( '/(\d\d):(\d\d):([\d.]+) --> [^\n]+\nDas war es für heute/', $result->subtitles, $time );
		$this->assertEqualsWithDelta( $cut + $third, 60 * (int) $time[2] + (float) $time[3], 0.01 );
		$this->assertStringNotContainsString( 'Alex:', $result->subtitles );
		$starts = Chapters::starts( Chapters::cues( $result->subtitles ), array( self::LONG, $job->segments[2]['text'] ) );
		$this->assertEqualsWithDelta( array( $first, $cut + $third ), $starts, 0.01 );
		unlink( $result->path );
	}

	public function test_disclosure_and_name_are_in_every_clip(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->follow( $remote );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$start  = 0.0;
		foreach ( $this->column( 'length' ) as $length ) {
			foreach ( array(
				'disclosure' => 'crop=iw/5:ih/12:iw*0.76:ih*0.87',
				'name'       => 'crop=iw/6:ih/14:iw*0.02:ih*0.8',
			) as $what => $crop ) {
				$bytes = (string) shell_exec( sprintf( 'ffmpeg -v error -ss %F -i %s -frames:v 1 -vf %s -f rawvideo -pix_fmt gray -', $start + $length / 2, escapeshellarg( $result->path ), escapeshellarg( $crop ) ) );
				$gray  = (array) unpack( 'C*', $bytes );
				$this->assertGreaterThan( 170, max( $gray ), "No white letters of the $what at $start s." );
				$this->assertLessThan( 50, min( $gray ), "No dark box of the $what at $start s." );
			}
			$start += $length;
		}
		unlink( $result->path );
	}

	public function test_blocks_are_split_between_sentences(): void {
		$text = implode( ' ', array_fill( 0, 5, self::LONG ) );
		( new TalkRenderer() )->submit( $this->job( array( $text ) ) );
		$said = array();
		foreach ( array_slice( $this->pieces(), 1 ) as $piece ) {
			$this->assertLessThanOrEqual( 15, $piece['length'] );
			$this->assertGreaterThan( 2, $piece['length'], 'No short rest.' );
			$said = array_merge( $said, $piece['clip']['sentences'] );
		}
		$this->assertGreaterThan( 4, count( $this->pieces() ) );
		$this->assertSame( Text::sentences( $text ), $said );
	}

	public function test_a_voice_that_is_slower_than_estimated_is_split_before_anything_is_paid(): void {
		add_filter(
			'anh_local_speech',
			fn(): Autonewshost\Render\Local\Speech => new class() implements Autonewshost\Render\Local\Speech {
				public function unavailable_reason(): string {
					return '';
				}

				public function synthesize( string $text, string $language, string $voice, string $target, int $timeout ): void {
					rename( MockRenderer::wav( 1000 * mb_strlen( $text ) ), $target ); // Eight characters in a second.
				}
			}
		);
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$pieces = array_slice( $this->pieces(), 1 );
		$this->assertCount( 2, $pieces );
		$this->assertSame( Text::sentences( self::LONG ), array_merge( ...array_map( static fn( array $p ): array => $p['clip']['sentences'], $pieces ) ) );
		foreach ( $this->service->videos as $request ) {
			$this->assertLessThanOrEqual( 15, $request->seconds );
		}
		$this->assertCount( 0, $this->service->sounds );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
	}

	public function test_a_sentence_that_is_too_long_is_refused_before_the_first_order(): void {
		$sentence = str_repeat( 'Die Stadt teilte das heute mit ', 14 ) . 'und schloss.';
		$this->assertStringContainsString( 'One sentence takes', $this->refused( $this->job( array( self::LONG, $sentence ) ) ) );
		// With a voice of the service the length is only known by estimate.
		$this->without_piper();
		$this->assertStringContainsString( 'One sentence takes', $this->refused( $this->job( array( self::LONG, str_repeat( 'Die Stadt teilte das heute mit ', 7 ) ), 4 ) ) );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
		$this->assertSame( array(), self::costs() );
		$this->assertSame( array(), $this->folders() );
	}

	public function test_a_failed_clip_is_made_again_on_a_click_and_the_others_are_not_paid_twice(): void {
		$this->service->broken = array( 'video-2' => 'out of memory secret-key' );
		$renderer              = new TalkRenderer();
		$remote                = $renderer->submit( $this->job( array( self::LONG, self::LONG, self::LONG ) ) );
		$status                = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'Clip 2: out of memory ***', $status->message );
		$ordered = count( $this->service->videos );
		$this->assertLessThan( 4, $ordered, 'Nothing new is ordered after a paid failure.' );
		$this->assertCount( $ordered, self::costs() );
		$this->follow( $remote );
		$this->assertCount( $ordered, $this->service->videos, 'It was ordered again without a click.' );

		$state = Production::read( self::EPISODE );
		$price = ( new Production( $state, $this->service, 'secret-key', new Host(), new Autonewshost\Render\Local\Process() ) )->price( 1 );
		$this->assertSame( (int) ( ceil( $state['pieces'][1]['clip']['seconds'] ) * 100000 ), $price );
		Production::ask_again( self::EPISODE, 1, 0, $price );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 5, $this->service->videos, 'Four clips and one again.' );
		$this->assertCount( 5, self::costs() );
		$texts = array_count_values( array_map( static fn( $r ): string => md5( $r->sound ), $this->service->videos ) );
		$this->assertSame( 2, max( $texts ), 'The same sound was used.' );
		$this->assertSame( array( 0, 1, 0, 0 ), $this->column( 'round' ) );
	}

	public function test_without_a_click_the_next_renderer_takes_over_later(): void {
		$this->service->broken = array( 'video-2' => 'broken' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->hours_later( 2 );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->other->ok = false;
		$this->hours_later( 2 );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state, 'Nobody else could make it.' );
		$this->other->ok = true;
		$this->assertSame( Status::FAILED, $this->follow( $remote )->state );
		$this->assertStringContainsString( 'broken', $this->refused( $this->job( array( self::LONG ) ) ) );
		$this->assertCount( 2, $this->service->videos );
	}

	public function test_a_failure_of_the_only_paid_clip_hands_over_at_once(): void {
		$this->service->broken = array(
			'video-1' => 'broken',
			'video-2' => 'broken',
		);
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::FAILED, $this->follow( $remote )->state );
		$this->assertCount( 2, $this->service->videos );
	}

	public function test_what_costs_nothing_is_tried_again_by_itself(): void {
		$renderer              = new TalkRenderer();
		$this->service->before = function (): void {
			if ( 1 === count( $this->service->videos ) ) {
				$this->service->refuses = new Rejected( 'too many requests' );
				$this->service->before  = null;
			}
		};
		$remote                = $renderer->submit( $this->job( array( self::LONG ) ) );
		$this->assertSame( array( 'open', 'open' ), $this->column( 'state' ) );
		$this->assertSame( array( 0, 1 ), $this->column( 'tries' ) );
		$this->follow( $remote, most: 3 );
		$this->assertCount( 1, $this->service->videos, 'Not at once.' );
		$this->hours_later( 0 );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 2, self::costs() );
	}

	public function test_an_abort_while_ordering_and_a_restart_lose_nothing(): void {
		$seen = null;
		add_action(
			'update_option_' . AvatarRenderer::PREFIX . self::EPISODE,
			static function ( $old, $value ) use ( &$seen ): void {
				$seen = Clip::SENDING === $value['pieces'][1]['clip']['step'] && 'open' === $value['pieces'][1]['state'] ? $value : $seen;
			},
			10,
			2
		);
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertCount( 2, $this->service->videos );
		// The server stopped right after the second order had left.
		update_option( AvatarRenderer::PREFIX . self::EPISODE, $seen, false );
		$status = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'interrupted', $status->message );
		$this->assertSame( array( 'done', 'failed', 'open' ), $this->column( 'state' ) );
		$this->assertCount( 2, $this->service->videos, 'An order nobody knows about is not sent again.' );
		$this->assertCount( 3, self::costs(), 'It counts as paid, here in both lives.' );
		// Each poll above was a new object, as after a restart. A click goes on from here.
		$state = Production::read( self::EPISODE );
		Production::ask_again( self::EPISODE, 1, 0, 10000000 );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( $state['pieces'][0]['video'], $this->pieces()[0]['video'] );
	}

	public function test_a_click_for_another_price_or_state_is_ignored(): void {
		$this->service->broken = array( 'video-2' => 'broken' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$this->follow( $remote );
		foreach ( array( array( 1, 0, 1 ), array( 1, 1, 10000000 ), array( 9, 0, 10000000 ) ) as list( $clip, $round, $price ) ) {
			Production::ask_again( self::EPISODE, $clip, $round, $price );
			$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
			$this->assertSame( array(), Production::clicks( self::EPISODE ) );
		}
		$this->assertCount( 2, $this->service->videos );
	}

	public function test_the_whole_episode_has_to_fit_before_the_first_order(): void {
		$blocks = array( self::LONG, self::LONG, self::LONG );
		// Four clips of 5 seconds at 0.10 dollars: one would fit, all do not.
		$this->on( 1.0 );
		$this->assertStringContainsString( 'more than the daily limit', $this->refused( $this->job( $blocks ) ) );
		$this->assertSame( array(), $this->service->videos );
		// With paid voices already before the first sound.
		$this->without_piper();
		$this->assertStringContainsString( 'more than the daily limit', $this->refused( $this->job( $blocks, 4 ) ) );
		$this->assertSame( array(), $this->service->sounds );
	}

	public function test_a_limit_reached_midway_keeps_what_is_finished(): void {
		$renderer = new TalkRenderer();
		$remote   = $renderer->submit( $this->job( array( self::LONG, self::LONG, self::LONG ) ) );
		$this->assertCount( 2, $this->service->videos );
		$this->on( AvatarRenderer::spent() / 1000000 );
		$status = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'daily limit', $status->message );
		$this->assertSame( array( 'done', 'done', 'open', 'open' ), $this->column( 'state' ) );
		$this->assertCount( 2, $this->service->videos );
		$this->on();
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( 4, $this->service->downloads );
	}

	public function test_paid_voices(): void {
		$this->without_piper();
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->sounds );
		$this->assertSame( array( 'Paid_A' ), array_values( array_unique( array_column( $this->service->sounds, 1 ) ) ) );
		$this->assertCount( 3, $this->service->videos );
		$this->assertSame( array_sum( array_column( self::costs(), 1 ) ), (int) array_sum( $this->column( 'paid' ) ) );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $result->subtitles );
		unlink( $result->path );
	}

	/** Three people of a talk, each with a picture of their own. */
	private function talk( array $change = array(), int $job = 3 ): RenderJob {
		update_option(
			Speaker::PREFIX . self::EPISODE,
			array(
				'id'       => 71,
				'speakers' => array(
					71 => 'Alex',
					72 => 'Bea',
					73 => 'Cem',
				),
			)
		);
		$people = array(
			array(),
			array(
				'name'             => 'Bea',
				'voice'            => 'de_DE-kerstin-low',
				'image_attachment' => $this->picture( self::GREEN ),
			),
			array(
				'name'             => 'Cem',
				'voice'            => 'de_DE-mls-medium#148',
				'image_attachment' => $this->picture( self::GOLD ),
			),
		);
		foreach ( $change as $number => $fields ) {
			$people[ $number ] = $fields + $people[ $number ];
		}
		$blocks = array();
		foreach ( array( 1, 2, 0, 2 ) as $person ) {
			$blocks[] = array(
				'text'      => self::LONG,
				'presenter' => $person,
			);
		}
		return $this->job( $blocks, $job, $people );
	}

	public function test_an_episode_with_three_people(): void {
		$this->on( 50.0, array( 73 => 'Paid_C' ) );
		$this->report_picture( self::BLUE );
		$job    = $this->talk();
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$requests = array();
		foreach ( $this->pieces() as $piece ) {
			$requests[] = $this->service->videos[ $piece['clip']['order'] ];
		}
		$this->assertSame( array( 'Alex', 'Bea', 'Cem', 'Alex', 'Cem' ), array_map( static fn( $r ): string => $r->presenter, $requests ) );
		$paths = array_map( static fn( $r ): string => basename( $r->start_picture ), $requests );
		$this->assertSame( array( $paths[0], $paths[2] ), array( $paths[3], $paths[4] ) );
		$this->assertCount( 3, array_unique( $paths ) );
		// Two speak on this server with exactly their voice, the third one at the service.
		$calls  = array_map( static fn( string $line ): array => json_decode( $line, true ), file( $this->dir . '/calls.log' ) );
		$voices = array_count_values( array_map( static fn( array $call ): string => basename( $call[0][1], '.onnx' ), $calls ) );
		ksort( $voices );
		$this->assertSame( array( 'de_DE-kerstin-low', 'de_DE-thorsten-medium' ), array_keys( $voices ) );
		$this->assertSame( array( 'Paid_C', 'Paid_C' ), array_column( $this->service->sounds, 1 ) );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$time   = 0.0;
		foreach ( array( self::RED, self::GREEN, self::GOLD, self::RED, self::GOLD ) as $i => $color ) {
			$length = $this->pieces()[ $i ]['length'];
			$this->assertColor( $color, $result->path, $time + 0.1 );
			$this->assertColor( $color, $result->path, $time + $length - 0.1 );
			$time += $length;
		}
		$this->assertMatchesRegularExpression( '/\nBea: Die Brücke/', $result->subtitles );
		$this->assertSame( 2, substr_count( $result->subtitles, 'Cem: ' ) );
		$starts = Chapters::starts( Chapters::cues( $result->subtitles ), array_column( $job->segments, 'text' ) );
		$this->assertNotContains( null, $starts, 'The names do not hide a chapter.' );
		unlink( $result->path );
	}

	public function test_somebody_without_picture_or_voice_stops_everything_before_an_order(): void {
		$this->assertStringContainsString( 'chosen for Cem', $this->refused( $this->talk() ) );
		$this->on( 50.0, array( 73 => 'Paid_C' ) );
		$this->assertStringContainsString( 'Bea has no picture', $this->refused( $this->talk( array( 1 => array( 'image_attachment' => 0 ) ), 4 ) ) );
		$this->assertStringContainsString( 'chosen for Bea', $this->refused( $this->talk( array( 1 => array( 'voice' => 'de_DE-thorsten-medium' ) ), 5 ) ), 'The voice of somebody else.' );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
	}

	public function test_only_a_service_with_its_own_sound_gets_talks(): void {
		$this->assertInstanceOf( SeveralSpeakers::class, Module::renderers( array() )[0] );
		$this->on( 50.0, array(), 'mock' );
		$this->assertCount( 1, Module::renderers( array() ) );
		$this->assertNotInstanceOf( SeveralSpeakers::class, Module::renderers( array() )[0] );
	}

	public static function inserts(): array {
		return array(
			'missing picture' => array( 'talk' ),
			'unknown scene'   => array( 'moon' ),
			'not for inserts' => array( 'desk' ),
		);
	}

	/**
	 * @dataProvider inserts
	 */
	public function test_an_insert_without_a_picture_is_left_out( string $insert ): void {
		$job    = $this->job(
			array(
				array(
					'text'   => self::LONG,
					'insert' => $insert,
				),
			),
			scenes: array( 'desk' => $this->picture( self::GREEN ) )
		);
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( array(), array() ), $this->column( 'pictures' ) );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertColor( self::RED, $result->path, $this->pieces()[0]['length'] + 0.3 );
		unlink( $result->path );
	}

	public function test_a_very_short_sound(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job( array( 'Guten Abend.' ) ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$piece = $this->pieces()[1];
		$this->assertLessThan( 1, $piece['length'] );
		$this->assertSame( 2.0, $this->service->videos['video-2']->seconds );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertEqualsWithDelta( array_sum( $this->column( 'length' ) ), (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
		unlink( $result->path );
	}

	public function test_a_cancelled_episode_keeps_its_clips_for_a_new_approval(): void {
		$renderer            = new TalkRenderer();
		$remote              = $renderer->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->service->busy = array( 'video-2' );
		$renderer->poll( $remote );
		$this->assertSame( 'done', $this->pieces()[0]['state'] );
		$renderer->cancel( $remote );
		$this->assertContains( 'video-2', $this->service->cancelled );
		$this->assertNotContains( 'video-1', $this->service->cancelled );
		$this->refused( $this->job( array( self::LONG, self::LONG ) ) );
		do_action( 'anh_episode_render_failed', self::EPISODE, 'x' );
		$ordered = count( $this->service->videos );

		// The same words, one block changed, a new approval.
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, 'Etwas ganz anderes steht jetzt hier in diesem Block, lang genug für einen Clip.' ), 9 ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( $ordered + 2, $this->service->videos, 'The finished first clip was paid again.' );
		$this->assertCount( 1, $this->folders() );
	}

	public function test_files_are_removed_when_the_episode_is_finished_or_discarded(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job() );
		$this->follow( $remote );
		$this->assertCount( 1, $this->folders() );
		$this->assertFileExists( Folder::root() . '/.htaccess' );
		Module::finish( self::EPISODE );
		$this->assertSame( array(), $this->folders() );
		$this->assertSame( array( 'done', 'done' ), $this->column( 'state' ) );
		$this->assertStringNotContainsString( 'sound-', (string) wp_json_encode( Production::read( self::EPISODE ) ) );

		( new TalkRenderer() )->submit( $this->job( job: 4 ) );
		$this->assertCount( 1, $this->folders() );
		Module::discarded( self::EPISODE );
		$this->assertCount( 1, $this->folders(), 'Only withdrawn.' );
		$this->assertSame( array(), $this->service->cancelled );
		$id = Episodes::create( self::SHOW );
		$this->assertGreaterThan( 0, $id );
		$state = get_option( AvatarRenderer::PREFIX . self::EPISODE );
		update_option( AvatarRenderer::PREFIX . $id, array( 'remote' => $id . ':x' ) + $state, false );
		$GLOBALS['wpdb']->update( Schema::table( 'episodes' ), array( 'status' => 'discarded' ), array( 'id' => $id ) );
		Module::discarded( $id );
		$this->assertCount( 2, $this->service->cancelled );
		$this->assertSame( array(), $this->folders() );
		$this->assertFalse( get_option( AvatarRenderer::PREFIX . $id ) );
		Production::forget( self::EPISODE );
		$this->assertFalse( get_option( AvatarRenderer::PREFIX . self::EPISODE ) );
	}

	public function test_an_order_of_the_version_with_one_clip_is_finished(): void {
		$job = $this->job( array( self::LONG ) );
		foreach ( array( Clip::FILMING, Clip::SPOKEN ) as $step ) {
			$sound = get_temp_dir() . 'anh-avatar-sound-' . wp_generate_password( 20, false ) . '.wav';
			rename( MockRenderer::wav( 32000 ), $sound );
			$text = array_merge( ...array_map( static fn( array $s ): array => Text::sentences( $s['text'] ), $job->segments ) );
			$old  = array(
				'sentences'  => $text,
				'language'   => 'de',
				'model'      => MockSoundDriver::MODEL,
				'picture'    => (string) get_attached_file( $this->picture( self::RED ) ),
				'presenter'  => 'Alex',
				'voice'      => '',
				'paid_voice' => '',
				'title'      => 'Kurz',
				'overlay'    => $job->disclosure['overlay'],
				'step'       => $step,
				'order'      => '',
				'file'       => $sound,
				'seconds'    => 4.0,
				'times'      => array(),
				'misses'     => 0,
			);
			if ( Clip::FILMING === $step ) {
				unlink( $sound ); // It was removed after the order.
				$this->service->videos = array( 'video-1' => new Autonewshost\Render\Avatar\Request( '', 'de', '', '', '', '', '', '', 4.0, $old['picture'] ) );
				$old['order']          = 'video-1';
			}
			$remote = self::EPISODE . ':oldorder';
			update_option(
				AvatarRenderer::PREFIX . self::EPISODE,
				array(
					'once'       => $job->job_id . ':' . $job->script_hash,
					'remote'     => $remote,
					'driver'     => 'mock-sound',
					'show_id'    => self::SHOW,
					'job_id'     => $job->job_id,
					'refused'    => '',
					'disclosure' => $job->disclosure,
					'title'      => 'Kurz',
					'clip'       => $old,
				),
				false
			);
			$before = count( $this->service->videos );
			$this->assertSame( $remote, ( new TalkRenderer() )->submit( $job ) );
			$this->assertSame( Status::DONE, $this->follow( $remote )->state );
			$this->assertCount( Clip::FILMING === $step ? $before : $before + 1, $this->service->videos );
			$result = ( new TalkRenderer() )->fetch( $remote );
			$this->assertEqualsWithDelta( 4.0, (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
			$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $result->subtitles );
			unlink( $result->path );
			Production::forget( self::EPISODE );
		}
	}

	public function test_a_motion_text_replaces_expression_and_movement_only(): void {
		$usual = Motion::prompt( 'de' );
		$this->assertStringContainsString( 'small nods on emphasis', $usual );
		$member = self::factory()->post->create();
		update_post_meta( $member, Motion::META, " Lively eyes,\n quick <b>gestures</b> " );
		update_option( Speaker::PREFIX . self::EPISODE, array( 'id' => $member ) );
		( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$prompt = $this->service->videos['video-1']->motion;
		$this->assertStringContainsString( 'at all times. Lively eyes, quick gestures. Static locked-off camera', $prompt );
		$this->assertStringNotContainsString( 'small nods', $prompt );
		$this->assertStringContainsString( 'precise lip sync', $prompt );
		$this->assertStringContainsString( 'no on-screen text', $prompt );
		// The longest text leaves room for the fixed rules at every service.
		$longest = Motion::prompt( 'de', str_repeat( 'x', 900 ) );
		$this->assertStringContainsString( 'no on-screen text', mb_substr( $longest, 0, 1200 ) );
		$this->assertLessThan( 1200, mb_strlen( $longest ) );
		$this->assertInstanceOf( Autonewshost\Render\Avatar\SoundDriver::class, new FalDriver() );
	}
}

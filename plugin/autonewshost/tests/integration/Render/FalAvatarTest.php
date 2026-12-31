<?php
/**
 * Avatar videos from fal inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Fal\Shelf\Statement;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status as ConnectionStatus;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Page;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\Quality;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Installer;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/MockRenderer.php';

/**
 * Requests per model, sound first, costs and limits, and never paying twice.
 */
class FalAvatarTest extends WP_UnitTestCase {

	private const KEY    = 'fal-avatar-secret:1234567';
	private const FAL    = 'fal-connection-secret:7654321';
	private const VOICE  = 'Calm_Woman';
	private const SPEAKS = 77;
	private const QUEUE  = 'https://queue.fal.run/';

	private string $dir;

	/** @var array<int,array{url:string,method:string,args:array<string,mixed>}> */
	private array $requests = array();

	/** @var array<string,mixed> Part of the address => array( code, body, headers ), WP_Error or callable. */
	private array $answers = array();

	private MockRenderer $other;

	private ?int $image = null;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		DataInstaller::maybe_upgrade();
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->dir = get_temp_dir() . 'anh-test-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir . '/voices' );
		foreach ( array( '.onnx', '.onnx.json' ) as $end ) {
			touch( $this->dir . '/voices/de_DE-thorsten-medium' . $end );
		}
		copy( __DIR__ . '/fake-piper.php', $this->dir . '/piper' );
		chmod( $this->dir . '/piper', 0755 );
		add_filter( 'anh_piper_path', fn(): string => $this->dir . '/piper' );
		add_filter( 'anh_piper_voices_dir', fn(): string => $this->dir . '/voices' );
		$this->requests = array();
		$this->answers  = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		// Another way to make videos that can take over.
		$this->other = new MockRenderer();
		add_filter( 'anh_renderers', fn(): array => array( $this->other ), 99 );
		update_option( Speaker::PREFIX . 7, array( 'id' => self::SPEAKS ) );
	}

	public function tear_down(): void {
		Actor::reset();
		if ( isset( $this->dir ) ) {
			$this->assertSame( array(), $this->sounds(), 'A sound file was left behind.' );
			array_map( 'unlink', array( ...glob( $this->dir . '/voices/*' ), ...array_filter( glob( $this->dir . '/*' ), 'is_file' ) ) );
			foreach ( (array) glob( Folder::root() . '/*', GLOB_ONLYDIR ) as $folder ) {
				Folder::remove( basename( $folder ) );
			}
			rmdir( $this->dir . '/voices' );
			rmdir( $this->dir );
		}
		parent::tear_down();
	}

	/** @return string[] */
	private function sounds(): array {
		return (array) glob( get_temp_dir() . 'anh-avatar-*' );
	}

	/** @return string[] Files of the clips. */
	private function kept( string $pattern ): array {
		return (array) glob( Folder::root() . '/*/' . $pattern );
	}

	/** Filter `pre_http_request`: fal as its documentation describes it. */
	public function answer( $response, $args, $url ) {
		$this->requests[] = array(
			'url'    => $url,
			'method' => $args['method'],
			'args'   => $args,
		);
		foreach ( $this->answers as $part => $answer ) {
			if ( str_contains( $args['method'] . ' ' . $url, $part ) ) {
				$answer = is_callable( $answer ) ? $answer() : $answer;
				if ( null !== $answer ) {
					return self::http( $answer, $args );
				}
			}
		}
		if ( str_starts_with( $url, 'https://rest.fal.ai/' ) ) {
			$name = json_decode( $args['body'], true )['file_name'];
			return self::http(
				array(
					200,
					array(
						'upload_url' => 'https://v3b.fal.media/files/up/' . $name . '?sig=1',
						'file_url'   => 'https://v3b.fal.media/files/' . $name,
					),
				),
				$args
			);
		}
		if ( 'PUT' === $args['method'] ) {
			return self::http( array( 200, '' ), $args );
		}
		if ( 'POST' === $args['method'] ) {
			$kind = str_contains( $url, 'speech' ) ? 'speech' : 'video';
			$base = self::QUEUE . 'x/requests/' . $kind;
			return self::http(
				array(
					200,
					array(
						'status'       => 'IN_QUEUE',
						'status_url'   => $base . '/status',
						'response_url' => $base,
						'cancel_url'   => $base . '/cancel',
					),
				),
				$args
			);
		}
		if ( str_ends_with( $url, '/status' ) ) {
			return self::http( array( 200, array( 'status' => 'COMPLETED' ) ), $args );
		}
		return self::http(
			match ( $url ) {
				self::QUEUE . 'x/requests/speech'       => array( 200, array( 'audio' => array( 'url' => 'https://v3b.fal.media/files/s.mp3' ) ) ),
				self::QUEUE . 'x/requests/video'        => array( 200, array( 'video' => array( 'url' => 'https://v3b.fal.media/files/v.mp4' ) ) ),
				'https://v3b.fal.media/files/s.mp3'     => array( 200, $this->media( 'mp3', 3 ) ),
				'https://v3b.fal.media/files/v.mp4'     => array( 200, $this->media( 'mp4', 10 ) ),
				default                                 => array( 404, '' ),
			},
			$args
		);
	}

	private static function http( $answer, array $args ) {
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}
		$body = is_string( $answer[1] ) ? $answer[1] : (string) wp_json_encode( $answer[1] );
		if ( ! empty( $args['stream'] ) ) {
			file_put_contents( $args['filename'], $body );
			$body = '';
		}
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $answer[2] ?? array() ),
			'body'     => $body,
			'response' => array(
				'code'    => $answer[0],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** A file of the service. A video moves a little and has the sound it was ordered with, if that came from here. */
	private function media( string $kind, int $seconds ): string {
		$file  = $this->dir . '/made.' . $kind;
		$sound = array( '-f', 'lavfi', '-i', 'sine' );
		$video = array();
		if ( 'mp4' === $kind ) {
			$video = array( '-f', 'lavfi', '-i', 'color=c=teal:s=320x240:r=25,noise=alls=12:allf=t' );
			foreach ( $this->requests as $request ) {
				if ( 'PUT' === $request['method'] && str_starts_with( $request['args']['body'], 'RIFF' ) ) {
					file_put_contents( $this->dir . '/ordered.wav', $request['args']['body'] );
					$sound = array( '-i', $this->dir . '/ordered.wav' );
				}
			}
		}
		( new Process() )->run(
			array( ( new Host() )->ffmpeg(), '-y', '-loglevel', 'error', ...$video, ...$sound, '-t', (string) $seconds, $file ),
			60
		);
		return (string) file_get_contents( $file );
	}

	/** Switches the service on. */
	private function on( string $model = FalDriver::HEYGEN, float $limit = 5.0, array $change = array(), string $key = self::KEY ): void {
		$this->assertTrue(
			Config::save(
				true,
				'fal',
				$key,
				$limit,
				0.0,
				false,
				$change + array(
					'model'        => $model,
					'prices'       => array(
						FalDriver::HEYGEN => 3.0,
						FalDriver::KLING  => 3.372,
						FalDriver::H3     => 4.8,
						FalDriver::LTX    => 0.72,
					),
					'usd_per_1000' => 0.1,
					'voices'       => array(),
				)
			)
		);
	}

	private function without_piper(): void {
		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
	}

	/** @return array<string,mixed> A voice of the service for the presenter: then the service speaks. */
	private static function voiced(): array {
		return array( 'voices' => array( self::SPEAKS => self::VOICE ) );
	}

	private function job( string $story = 'Die Brücke ist offen. Das teilte die Stadt mit.', int $job = 3, bool $picture = true ): RenderJob {
		$presenter = array(
			'name'  => 'Alex',
			'voice' => '',
		);
		if ( $picture ) {
			$this->image                 ??= (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
			$presenter['image_attachment'] = $this->image;
		}
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		return new RenderJob(
			$job,
			7,
			2,
			'hash',
			1,
			'de',
			Availability::VIDEO,
			'Kurz',
			// One block, so one clip; episodes with several are in ClipsTest.
			array(
				array(
					'type'     => 'story',
					'text'     => $label['spoken'] . ' ' . $story,
					'event_id' => 1,
				),
			),
			$presenter,
			array(),
			array(),
			true,
			$label
		);
	}

	/** The sound is not ready when it is asked for the first time. */
	private function slow_speech( ?array $then = null ): void {
		$asked = 0;

		$this->answers['requests/speech/status'] = static function () use ( &$asked, $then ): ?array {
			return ++$asked > 1 ? $then : array( 200, array( 'status' => 'IN_QUEUE' ) );
		};
	}

	/** Paid requests: address after the queue => body. */
	private function orders(): array {
		$orders = array();
		foreach ( $this->requests as $request ) {
			if ( 'POST' === $request['method'] && str_starts_with( $request['url'], self::QUEUE ) ) {
				$orders[] = array( substr( $request['url'], strlen( self::QUEUE ) ), json_decode( $request['args']['body'], true ) );
			}
		}
		return $orders;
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
	private function refused( RenderJob $job, ?AvatarRenderer $renderer = null ): string {
		$renderer ??= new AvatarRenderer();
		$this->assertTrue( $renderer->available()->ok );
		try {
			$renderer->submit( $job );
		} catch ( RenderLimit $limit ) {
			$this->fail( 'It waits: ' . $limit->getMessage() );
		} catch ( RenderException $error ) {
			$this->assertFalse( $renderer->available()->ok, 'The next renderer does not take over.' );
			$this->assertStringNotContainsString( self::KEY, $error->getMessage() );
			return $error->getMessage();
		}
		$this->fail( 'Not refused.' );
	}

	public static function models(): array {
		return array(
			'HeyGen' => array( FalDriver::HEYGEN, array( 'image_url', 'audio_url', 'motion_prompt', 'resolution' ), 3.0 ),
			'Kling'  => array( FalDriver::KLING, array( 'image_url', 'audio_url', 'prompt' ), 3.372 ),
			'H3'     => array( FalDriver::H3, array( 'prompt', 'image_url', 'reference_image_urls', 'target_audio_url', 'duration', 'resolution', 'aspect_ratio', 'prompt_expansion_mode' ), 4.8 ),
			'LTX'    => array( FalDriver::LTX, array( 'image_url', 'audio_url', 'prompt', 'negative_prompt', 'enable_prompt_expansion', 'match_audio_length', 'fps', 'video_size', 'camera_lora' ), 0.72 ),
		);
	}

	/**
	 * @dataProvider models
	 */
	public function test_an_episode_with_speech_of_this_server( string $model, array $fields, float $price ): void {
		$this->on( $model );
		$renderer = new AvatarRenderer();
		$job      = $this->job();
		$polls    = 0;

		$this->answers['requests/video/status'] = static function () use ( &$polls ): ?array {
			return ++$polls > 1 ? null : array( 200, array( 'status' => 'IN_PROGRESS' ) );
		};
		$remote                                 = $renderer->submit( $job );
		$orders                                 = $this->orders();
		$this->assertCount( 1, $orders );
		$this->assertSame( $model, $orders[0][0] );
		$this->assertSame( $fields, array_keys( $orders[0][1] ) );
		$this->assertStringContainsString( 'in German', $orders[0][1]['prompt'] ?? $orders[0][1]['motion_prompt'] );
		$this->assertSame( 'https://v3b.fal.media/files/picture.jpg', $orders[0][1]['image_url'] );

		// Both files went to the storage, without the key.
		$files = array_filter( $this->requests, static fn( array $r ): bool => 'PUT' === $r['method'] );
		$this->assertCount( 2, $files );
		foreach ( $files as $file ) {
			$this->assertArrayNotHasKey( 'Authorization', $file['args']['headers'] );
		}
		$sound   = end( $files )['args']['body'];
		$seconds = ( strlen( $sound ) - 44 ) / 16000;
		$this->assertSame( array( array( 'episode', (int) ceil( ceil( $seconds ) * $price / 60 * 1000000 - 1e-6 ) ) ), self::costs() );
		if ( FalDriver::H3 === $model ) {
			$this->assertSame( (int) ceil( $seconds ), $orders[0][1]['duration'] );
		}

		$this->assertSame( Status::RUNNING, $renderer->poll( $remote )->state );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$result = $renderer->fetch( $remote );
		$this->assertSame( $job->disclosure, $result->disclosure );
		$this->assertStringContainsString( 'Die Brücke ist offen.', $result->subtitles );
		$this->assertNotSame( md5( $this->media( 'mp4', 10 ) ), md5_file( $result->path ), 'The label is not in the picture.' );
		$probe = shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $result->path ) );
		$this->assertStringContainsString( $job->disclosure['description'], (string) $probe );
		unlink( $result->path );
	}

	public static function sizes(): array {
		return array(
			'H3 480P'  => array( FalDriver::H3, '480P', 3.0, 'resolution', '480P' ),
			'H3 1080P' => array( FalDriver::H3, '1080P', 9.6, 'resolution', '1080P' ),
			'LTX 720p' => array( FalDriver::LTX, '720p', 1.6, 'video_size', 1280 * 720 ),
		);
	}

	/**
	 * @dataProvider sizes
	 */
	public function test_the_chosen_size_is_ordered_at_its_price( string $model, string $size, float $price, string $field, $sent ): void {
		$this->on(
			$model,
			5.0,
			array(
				'sizes'  => array( $model => $size ),
				'prices' => array(
					$model               => 99.0,
					$model . '@' . $size => $price,
				),
			)
		);
		( new AvatarRenderer() )->submit( $this->job() );
		$body = $this->orders()[0][1];
		if ( 'video_size' === $field ) {
			$this->assertLessThanOrEqual( $sent, $body[ $field ]['width'] * $body[ $field ]['height'] );
			$this->assertGreaterThan( $sent / 2, $body[ $field ]['width'] * $body[ $field ]['height'] );
		} else {
			$this->assertSame( $sent, $body[ $field ] );
		}
		$sounds  = array_filter( $this->requests, static fn( array $r ): bool => 'PUT' === $r['method'] );
		$seconds = ( strlen( end( $sounds )['args']['body'] ) - 44 ) / 16000;
		$this->assertSame( (int) ceil( ceil( $seconds ) * $price / 60 * 1000000 - 1e-6 ), self::costs()[0][1] );
	}

	public function test_nothing_is_ordered_without_a_confirmed_price_of_the_size(): void {
		$this->on(
			FalDriver::H3,
			5.0,
			array(
				'sizes'  => array( FalDriver::H3 => '480P' ),
				'prices' => array( FalDriver::H3 => 4.8 ),
			)
		);
		$this->assertStringContainsString( 'price', Config::missing() );
		$this->assertFalse( ( new AvatarRenderer() )->available()->ok );
		$this->assertSame( array(), $this->orders() );
	}

	public function test_an_installation_without_sizes_keeps_its_price(): void {
		$this->on( FalDriver::H3 );
		$this->assertSame( '', Config::size( FalDriver::H3 ) );
		$this->assertSame( 4.8, Config::price( FalDriver::H3 ) );
		$body = $this->video_order( FalDriver::H3 );
		$this->assertSame( '768P', $body['resolution'] );
	}

	public function test_another_size_does_not_change_the_price_of_an_order(): void {
		$prices = array(
			FalDriver::H3           => 4.8,
			FalDriver::H3 . '@480P' => 3.0,
		);
		$this->on( FalDriver::H3, 5.0, array( 'prices' => $prices ) );
		( new AvatarRenderer() )->submit( $this->job() );
		$paid = self::costs();
		$this->on(
			FalDriver::H3,
			5.0,
			array(
				'sizes'  => array( FalDriver::H3 => '480P' ),
				'prices' => $prices,
			)
		);
		$this->assertSame( 4.8, Config::price( FalDriver::H3, '' ) );
		$this->assertSame( 3.0, Config::price( FalDriver::H3 ) );
		$this->assertSame( $paid, self::costs() );
	}

	public function test_the_page_offers_the_sizes_of_each_model(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Actor::reset();
		$this->on();
		$page = $this->page();
		$this->assertStringContainsString( 'HeyGen Avatar 6 Turbo: 1080p, smaller is not possible.', $page );
		$this->assertStringContainsString( 'name="sizes[' . FalDriver::H3 . ']"', $page );
		$this->assertStringContainsString( 'LTX-2.3 22B Distilled (untested)', $page );
		$this->assertStringContainsString( 'name="prices[' . FalDriver::LTX . '@720p]"', $page );
	}

	/** A real presenter with a main picture and three further views, as a figure. */
	private function figure( bool $marked = true, string $kind = 'invented', bool $consent = false ): array {
		$newsroom = (int) Repository::save_newsroom( array( 'name' => 'Studio' ) );
		$images   = array();
		foreach ( range( 0, 3 ) as $i ) {
			$images[] = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		}
		$id = Repository::save_staff(
			array(
				'newsroom_id' => $newsroom,
				'name'        => 'Alex Beispiel',
				'role'        => Roles::PRESENTER,
				'images'      => $images,
			)
		);
		update_option( Speaker::PREFIX . 7, array( 'id' => $id ) );
		update_post_meta( $id, 'anh_appearance', 'in their 40s, short "grey" hair' );
		update_post_meta(
			$id,
			Statement::META,
			array(
				'kind'    => $kind,
				'consent' => $consent,
			)
		);
		if ( $marked ) {
			Figure::save(
				$id,
				array(
					'front' => $images[1],
					'side'  => $images[2],
					'full'  => $images[3],
				)
			);
		}
		$this->image = $images[0];
		return array( $id, $images );
	}

	/** @return array<string,mixed> Body of the one video order. */
	private function video_order( string $model ): array {
		$this->on( $model );
		( new AvatarRenderer() )->submit( $this->job() );
		$orders = $this->orders();
		$this->assertCount( 1, $orders );
		return $orders[0][1];
	}

	public function test_the_whole_figure_goes_to_h3_with_its_roles_and_price(): void {
		$this->figure();
		$body = $this->video_order( FalDriver::H3 );
		$this->assertCount( 4, $body['reference_image_urls'] );
		$this->assertSame( $body['image_url'], $body['reference_image_urls'][0] );
		$this->assertStringContainsString( 'Image 2 shows the face from the front, Image 3 shows the face from the side, Image 4 shows the whole figure.', $body['prompt'] );
		$this->assertStringContainsString( 'clothes, desk, studio and framing are those of Image 1', $body['prompt'] );
		$this->assertStringContainsString( 'The person: in their 40s, short grey hair.', $body['prompt'] );
		$this->assertStringContainsString( 'The mouth stays fully visible', $body['prompt'] );
		// canola.jpg is 4:3: frame 768, four references of 1376, 4096 included.
		$extra   = (int) ceil( ( 768 + 4 * 1376 - 4096 ) * 20 );
		$seconds = $body['duration'];
		$this->assertSame( array( array( 'episode', (int) ceil( $seconds * 4.8 / 60 * 1000000 - 1e-6 ) + $extra ) ), self::costs() );
	}

	public function test_a_model_for_one_picture_gets_one(): void {
		$this->figure();
		$body = $this->video_order( FalDriver::HEYGEN );
		$this->assertSame( array( 'image_url', 'audio_url', 'motion_prompt', 'resolution' ), array_keys( $body ) );
		$this->assertStringNotContainsString( 'Image 2', $body['motion_prompt'] );
		$this->assertCount( 2, array_filter( $this->requests, static fn( array $r ): bool => 'PUT' === $r['method'] ) );
	}

	public function test_without_marks_the_order_is_as_before(): void {
		$this->figure( false );
		$body = $this->video_order( FalDriver::H3 );
		$this->assertSame( array( $body['image_url'] ), $body['reference_image_urls'] );
		$this->assertStringNotContainsString( 'Image 1 is the start picture', $body['prompt'] );
		$this->assertStringNotContainsString( 'The person:', $body['prompt'] );
		$this->assertSame( (int) ceil( $body['duration'] * 4.8 / 60 * 1000000 - 1e-6 ), self::costs()[0][1] );
	}

	public function test_no_picture_of_a_real_person_without_consent(): void {
		$this->figure( kind: 'real' );
		$body = $this->video_order( FalDriver::H3 );
		$this->assertCount( 1, $body['reference_image_urls'] );
		$this->assertStringNotContainsString( 'Image 2', $body['prompt'] );
		$this->assertCount( 2, array_filter( $this->requests, static fn( array $r ): bool => 'PUT' === $r['method'] ) );
	}

	public function test_the_surcharge_counts_in_the_limit(): void {
		global $wpdb;
		$this->figure();
		$this->video_order( FalDriver::H3 );
		$cost = self::costs()[0][1];
		Production::forget( 7 );
		$wpdb->query( 'DELETE FROM ' . Schema::table( 'usage' ) ); // phpcs:ignore WordPress.DB
		$this->requests = array();
		// One millionth of a dollar less than video and surcharge together.
		$this->on( FalDriver::H3, ( $cost - 1 ) / 1000000 );
		$this->refused( $this->job() );
		$this->assertSame( array(), $this->orders() );
	}

	public function test_the_service_speaks_if_this_server_cannot(): void {
		$this->without_piper();
		$this->on( change: self::voiced() );
		$this->slow_speech();
		$job      = $this->job();
		$text     = implode( ' ', array_column( $job->segments, 'text' ) );
		$renderer = new AvatarRenderer();
		$remote   = $renderer->submit( $job );
		$orders   = $this->orders();
		$this->assertSame( FalDriver::SPEECH, $orders[0][0] );
		$this->assertSame( array( $text, 'German', self::VOICE ), array( $orders[0][1]['prompt'], $orders[0][1]['language_boost'], $orders[0][1]['voice_setting']['voice_id'] ) );

		$this->assertCount( 1, $orders );
		$this->assertSame( Status::RUNNING, $renderer->poll( $remote )->state );
		$orders = $this->orders();
		$this->assertCount( 2, $orders );
		$this->assertSame( Status::DONE, $renderer->poll( $remote )->state );
		$this->assertSame( FalDriver::HEYGEN, $orders[1][0] );
		$costs = self::costs();
		$this->assertSame( array( 'speech', 'episode' ), array_column( $costs, 0 ) );
		$this->assertSame( mb_strlen( $text ) * 100, $costs[0][1] );
		$this->assertContains( $costs[1][1], array( 150000, 200000 ), 'Three seconds, or a little more because MP3 has whole frames.' );
		$this->assertSame( array_sum( array_column( $costs, 1 ) ), AvatarRenderer::spent() );
		$result = $renderer->fetch( $remote );
		$this->assertStringContainsString( 'Die Brücke ist offen.', $result->subtitles );
		unlink( $result->path );
	}

	public function test_speed_pitch_and_mood_in_the_order(): void {
		$driver = new FalDriver();
		$usual  = array(
			'voice_id' => self::VOICE,
			'speed'    => 1,
			'emotion'  => 'neutral',
		);
		$driver->speak( 'Hallo.', 'de', self::VOICE, self::KEY );
		$driver->speak_as(
			'Hallo.',
			'de',
			self::VOICE,
			array(
				'speed'   => 1.2,
				'pitch'   => -2,
				'emotion' => 'happy',
			),
			self::KEY
		);
		$driver->speak_as( 'Hallo.', 'de', self::VOICE, array( 'pitch' => 5 ), self::KEY );
		$orders = $this->orders();
		$this->assertSame(
			'{"prompt":"Hallo.","language_boost":"German","voice_setting":{"voice_id":"' . self::VOICE . '","speed":1,"emotion":"neutral"},"audio_setting":{"format":"pcm","sample_rate":24000,"channel":1},"output_format":"url"}',
			wp_json_encode( $orders[0][1] ),
			'As in version 1.3, the sound now as PCM.'
		);
		$this->assertSame(
			array(
				'voice_id' => self::VOICE,
				'speed'    => 1.2,
				'emotion'  => 'happy',
				'pitch'    => -2,
			),
			$orders[1][1]['voice_setting']
		);
		$this->assertSame( $usual + array( 'pitch' => 5 ), $orders[2][1]['voice_setting'] );
	}

	public function test_elevenlabs_voices_are_ordered_at_their_own_model(): void {
		$driver = new FalDriver();
		$this->assertArrayHasKey( 'eleven:Aria', $driver->speech()['voices'] );
		$driver->speak( 'Hallo.', 'de', 'eleven:Aria', self::KEY );
		$orders = $this->orders();
		$this->assertSame( FalDriver::ELEVEN, $orders[0][0] );
		$this->assertSame(
			array(
				'text'          => 'Hallo.',
				'voice'         => 'Aria',
				'language_code' => 'de',
				'output_format' => 'pcm_24000',
			),
			$orders[0][1]
		);
	}

	public function test_without_a_voice_picture_or_price_nothing_is_ordered(): void {
		$this->without_piper();
		$this->on( FalDriver::HEYGEN, 5.0, array( 'voices' => array() ) );
		$this->assertStringContainsString( 'No voice', $this->refused( $this->job() ) );
		$this->on( change: self::voiced() );
		$this->assertStringContainsString( 'no picture', $this->refused( $this->job( job: 4, picture: false ) ) );
		$this->on( FalDriver::HEYGEN, 5.0, array( 'usd_per_1000' => 0.0 ) + self::voiced() );
		$this->assertStringContainsString( 'price of the speech', $this->refused( $this->job( job: 5 ) ) );
		foreach ( array( array( 0.0, 3.0 ), array( 5.0, 0.0 ) ) as list( $limit, $price ) ) {
			$this->on( FalDriver::HEYGEN, $limit, array( 'prices' => array( FalDriver::HEYGEN => $price ) ) );
			$this->assertStringContainsString( 'daily limit and a price', Config::missing() );
			$this->assertFalse( ( new AvatarRenderer() )->available()->ok );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_limits(): void {
		$this->on( FalDriver::HEYGEN, 0.01 );
		$this->assertStringContainsString( 'daily limit of the avatar service', $this->refused( $this->job() ) );
		$this->assertSame( array(), $this->orders() );

		// It fits, but not today any more: the job waits and goes on tomorrow with the same sound.
		$this->on( FalDriver::HEYGEN, 0.3 );
		$renderer = new AvatarRenderer();
		$renderer->submit( $this->job( job: 4 ) );
		$spent = AvatarRenderer::spent();
		foreach ( array( 1, 2 ) as $ignored ) {
			try {
				$renderer->submit( $this->job( job: 5 ) );
				$this->fail( 'Limit ignored.' );
			} catch ( RenderLimit $limit ) {
				$this->assertCount( 1, $this->kept( 'sound-*.wav' ) );
			}
		}
		$this->assertCount( 1, $this->orders() );
		$this->assertSame( $spent, AvatarRenderer::spent() );
		$this->on();
		$renderer->submit( $this->job( job: 5 ) );
		$this->assertCount( 2, $this->orders() );
	}

	public function test_a_sound_that_is_too_long_is_not_paid(): void {
		// Refused by the length of the text, before any sound.
		$this->on( FalDriver::H3 );
		$this->assertStringContainsString( 'at most 15', $this->refused( $this->job( str_repeat( 'Die Stadt teilte das heute mit ', 40 ) ) ) );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
		// Refused by the length of the sound: the voice of the service is slower than thought.
		$this->without_piper();
		$this->on( FalDriver::H3, change: self::voiced() );
		$this->slow_speech();
		$this->answers['s.mp3'] = fn(): array => array( 200, $this->media( 'mp3', 16 ) );
		$renderer               = new AvatarRenderer();
		$remote                 = $renderer->submit( $this->job( job: 4 ) );
		$status                 = $renderer->poll( $remote );
		$this->assertSame( Status::FAILED, $status->state );
		$this->assertStringContainsString( 'at most 15', $status->message );
		$this->assertCount( 1, $this->orders() );
		$this->assertStringContainsString( 'at most 15', $this->refused( $this->job( job: 4 ), $renderer ) );
		$this->assertCount( 1, $this->orders(), 'The sound was ordered again.' );
	}

	public function test_a_failed_sound_is_not_ordered_again(): void {
		$this->without_piper();
		$this->on( change: self::voiced() );
		$this->slow_speech(
			array(
				200,
				array(
					'status' => 'COMPLETED',
					'error'  => 'broken ' . self::KEY,
				),
			)
		);
		$renderer = new AvatarRenderer();
		$status   = $renderer->poll( $renderer->submit( $this->job() ) );
		$this->assertSame( Status::FAILED, $status->state );
		$this->assertStringContainsString( 'broken', $status->message );
		$this->assertStringNotContainsString( self::KEY, $status->message );
		$this->refused( $this->job(), $renderer );
		$this->assertSame( array( FalDriver::SPEECH ), array_column( $this->orders(), 0 ) );
		$this->assertSame( array( 'speech' ), array_column( self::costs(), 0 ) );
		$this->assertStringNotContainsString( self::KEY, (string) wp_json_encode( get_option( AvatarRenderer::PREFIX . 7 ) ) );
	}

	public function test_a_broken_connection_while_ordering_counts_as_paid(): void {
		$this->on();
		$this->answers[ 'POST ' . self::QUEUE ] = new WP_Error( 'http_request_failed', 'cURL error 28 ' . self::KEY );
		$this->assertStringContainsString( 'counts as paid', $this->refused( $this->job() ) );
		$this->answers = array();
		$this->refused( $this->job() );
		$this->assertCount( 1, $this->orders() );
		$this->assertCount( 1, self::costs() );
	}

	public function test_an_order_interrupted_by_a_crash_counts_as_paid(): void {
		$this->on();
		$this->answers[ 'POST ' . self::QUEUE ] = static function (): never {
			throw new Error( 'The process ends here.' );
		};
		$renderer                               = new AvatarRenderer();
		$seen                                   = null;
		add_action(
			'update_option_' . AvatarRenderer::PREFIX . 7,
			static function ( $old, $value ) use ( &$seen ): void {
				$seen = 'sending' === ( $value['pieces'][0]['clip']['step'] ?? '' ) && 'open' === $value['pieces'][0]['state'] ? $value : $seen;
			},
			10,
			2
		);
		$this->refused( $this->job(), $renderer );
		$this->assertIsArray( $seen, 'The order was not noted before it left.' );

		// As if nothing had run after the note.
		update_option( AvatarRenderer::PREFIX . 7, $seen, false );
		$this->answers = array();
		$this->assertStringContainsString( 'interrupted', $this->refused( $this->job() ) );
		$this->assertCount( 1, $this->orders() );
		$this->assertCount( 2, self::costs(), 'Once by the error, once by the note.' );
	}

	public function test_a_refused_order_costs_nothing(): void {
		$this->on();
		$this->answers[ 'POST ' . self::QUEUE ] = array( 422, array( 'detail' => 'bad picture' ) );
		$this->assertStringContainsString( 'HTTP 422', $this->refused( $this->job() ) );
		$this->answers = array( 'POST https://rest.fal.ai' => array( 503, '' ) );
		$this->assertStringContainsString( 'HTTP 503', $this->refused( $this->job( job: 4 ) ) );
		$this->assertCount( 1, $this->orders() );
		$this->assertSame( array(), self::costs() );
	}

	public function test_a_service_that_does_not_answer_is_asked_again(): void {
		$this->on();
		$renderer = new AvatarRenderer();
		$remote   = $renderer->submit( $this->job() );

		$this->answers['/status'] = array( 502, '' );
		for ( $i = 1; $i < 10; $i++ ) {
			$this->assertSame( Status::RUNNING, $renderer->poll( $remote )->state );
		}
		$this->assertSame( Status::FAILED, $renderer->poll( $remote )->state );
		$this->assertCount( 1, $this->orders() );
	}

	public function test_results_come_from_fal_only(): void {
		$this->on();
		$renderer = new AvatarRenderer();
		$remote   = $renderer->submit( $this->job() );
		$foreign  = 'https://evil.example.org/v.mp4';
		$cases    = array(
			array( 'x/requests/video' => array( 200, array( 'video' => array( 'url' => $foreign ) ) ) ),
			array( 'v.mp4' => array( 302, '', array( 'location' => $foreign ) ) ),
		);
		foreach ( $cases as $answers ) {
			$this->answers = array( 'video/status' => array( 200, array( 'status' => 'COMPLETED' ) ) ) + $answers;
			for ( $i = 0; $i < 5; $i++ ) {
				$status = $renderer->poll( $remote );
			}
		}
		$this->assertSame( Status::FAILED, $status->state, 'After ten tries.' );
		$this->assertStringContainsString( 'not on fal.media', $status->message );
		$this->assertNotContains( $foreign, array_column( $this->requests, 'url' ) );
	}

	public function test_a_cancelled_order_is_not_repeated(): void {
		$this->on();
		$renderer = new AvatarRenderer();
		$renderer->cancel( $renderer->submit( $this->job() ) );
		$last = end( $this->requests );
		$this->assertSame( array( 'PUT', self::QUEUE . 'x/requests/video/cancel' ), array( $last['method'], $last['url'] ) );
		$this->refused( $this->job(), $renderer );
		$this->assertCount( 1, $this->orders() );
		// A new approval is a new job.
		$renderer = new AvatarRenderer();
		$renderer->submit( $this->job( job: 9 ) );
		$this->assertCount( 2, $this->orders() );
	}

	public function test_without_another_way_the_attempt_fails(): void {
		$this->other->ok = false;
		$this->on( FalDriver::H3 );
		$renderer = new AvatarRenderer();
		try {
			$renderer->submit( $this->job( str_repeat( 'Die Stadt teilte das heute mit ', 40 ) ) );
			$this->fail( 'Not refused.' );
		} catch ( RenderException $error ) {
			$this->assertTrue( $renderer->available()->ok, 'Nobody would ever take the job.' );
		}
	}

	public function test_the_key_of_the_fal_connection_is_used_with_its_limit(): void {
		$this->on( key: '' );
		$this->assertSame( '', Config::key() );
		$this->assertStringContainsString( 'key', Config::missing() );
		$avatar = Services::find( Services::AVATAR );
		$driver = new Autonewshost\Newsdesk\Connections\Drivers\Avatar();
		$this->assertSame( ConnectionStatus::NOT_CONFIGURED, $driver->status( $avatar )->state );
		$this->assertSame( array(), $this->requests );

		$fal = Connections::save( new Connection( '', 'fal', 'Mein fal', true, array( 'image' ), array( 'key' => self::FAL ), 1 ) );
		$this->assertSame( self::FAL, Config::key() );
		$this->assertSame( '', Config::missing() );
		( new AvatarRenderer() )->submit( $this->job() );
		$this->assertStringContainsString( 'fal connection', $this->refused( $this->job( job: 4 ) ), 'Its limit of one call is used up.' );
		$this->assertCount( 1, $this->orders() );

		$this->on();
		$this->assertSame( self::KEY, Config::key(), 'Its own key comes first.' );
		$this->assertNull( Config::borrowed() );
		Connections::delete( $fal->id );
	}

	public function test_page_and_its_form(): void {
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$member = Repository::staff( Repository::find( 'allgemein' )->id, Roles::PRESENTER )[0];
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Actor::reset();
		$input = array(
			'enabled'     => '1',
			'privacy'     => '1',
			'driver'      => 'fal',
			'key'         => self::KEY,
			'max_day_usd' => '5',
		);
		$this->assertWPError( Page::save_service( Actor::current(), $input ), 'Without a model.' );
		$this->assertTrue( Page::save_service( Actor::current(), array( 'enabled' => '' ) + $input ) );
		$html = $this->page();
		$this->assertStringContainsString( 'value="3.372"', $html );
		$this->assertStringContainsString( 'a careful value', $html );
		$this->assertStringContainsString( esc_html( $member->name ), $html );
		$this->assertStringContainsString( 'The key of the avatar service is used.', $html );
		$this->assertStringNotContainsString( self::KEY, $html );

		$sound = array(
			'model'        => FalDriver::KLING,
			'prices'       => array(
				FalDriver::HEYGEN => '3',
				FalDriver::KLING  => '3,5',
				'unknown'         => '1',
			),
			'usd_per_1000' => '0.1',
			'voices'       => array(
				$member->id => self::VOICE,
				99999       => 'unknown',
			),
		);
		unset( $input['driver'], $input['key'] );
		$this->assertWPError( Page::save_service( Actor::current(), array( 'privacy' => '' ) + $input + $sound ) );
		$this->assertWPError( Page::save_service( Actor::current(), array( 'prices' => array( FalDriver::KLING => 'x' ) ) + $input + $sound ) );
		$this->assertWPError( Page::save_service( Actor::current(), array( 'prices' => array( FalDriver::HEYGEN => '3' ) ) + $input + $sound ), 'No price for the chosen model.' );
		$this->assertFalse( Config::all()['enabled'] );
		$this->assertTrue( Page::save_service( Actor::current(), $input + $sound ) );
		$this->assertSame( '', Config::missing() );
		$this->assertSame( array( FalDriver::KLING, 3.5 ), array( Config::model(), Config::price( FalDriver::KLING ) ) );
		$this->assertSame( array( $member->id => self::VOICE ), Config::all()['voices'] );
		$this->assertArrayNotHasKey( 'unknown', Config::all()['prices'] );

		// Settings of the voice, and who speaks.
		$this->assertStringContainsString( 'Speaks now: fal.ai, paid', $this->page() );
		$voice = array(
			'speed'   => '1,2',
			'pitch'   => '-2',
			'emotion' => 'happy',
			'prefer'  => '1',
		);
		foreach ( array( array( 'speed' => '2.5' ), array( 'pitch' => '20' ), array( 'emotion' => 'x' ) ) as $wrong ) {
			$this->assertWPError( Page::save_service( Actor::current(), array( 'voice_settings' => array( $member->id => $wrong + $voice ) ) + $input + $sound ) );
		}
		$this->assertSame( array(), Config::all()['voice_settings'] );
		$this->assertTrue( Page::save_service( Actor::current(), array( 'voice_settings' => array( $member->id => $voice ) ) + $input + $sound ) );
		$this->assertTrue( Page::save_service( Actor::current(), $input + $sound ), 'A form without these fields leaves them as they are.' );
		$this->assertSame( array( self::VOICE, 1.2, -2, 'happy', true ), array_values( PersonVoice::of( $member->id ) ) );
		$html = $this->page();
		$this->assertStringContainsString( 'name="voice_settings[' . $member->id . '][speed]" value="1.2"', $html );
		$this->assertStringNotContainsString( '[prefer]', $html );
		$this->assertStringContainsString( 'Speaks now: fal.ai, paid', $html );
		$this->assertTrue( Page::save_service( Actor::current(), array( 'voice_settings' => array( $member->id => array( 'prefer' => '0' ) ) ) + $input + $sound ) );
		$this->assertFalse( PersonVoice::of( $member->id )['prefer'] );

		// Limits of the check of each clip.
		$html = $this->page();
		$this->assertStringContainsString( 'name="quality[frozen][limit]" value="1.5"', $html );
		$this->assertStringContainsString( 'name="quality[sound][limit]" value="70"', $html );
		$this->assertMatchesRegularExpression( '/name="quality\[lips\]\[mode\]".*?value="show" +selected/', $html );
		$quality = array_map(
			static fn( array $feature ): array => array(
				'mode'  => 'show',
				'limit' => (string) ( $feature[1] * ( $feature[3] ? 100 : 1 ) ),
			),
			Quality::FEATURES
		);
		$wrong   = array( 'black' => array( 'limit' => '0' ) ) + $quality;
		$this->assertWPError( Page::save_service( Actor::current(), array( 'quality' => $wrong ) + $input + $sound ) );
		$this->assertSame( Quality::REPLACE, Quality::settings()['black']['mode'] );
		$quality['black']['limit'] = '2,5';
		$this->assertTrue( Page::save_service( Actor::current(), compact( 'quality' ) + $input + $sound ) );
		$this->assertSame(
			array(
				'mode'  => Quality::SHOW,
				'limit' => 2.5,
			),
			Quality::settings()['black']
		);
		// A form without these fields leaves them as they are.
		$this->assertTrue( Page::save_service( Actor::current(), $input + $sound ) );
		$this->assertSame( 2.5, Quality::settings()['black']['limit'] );
	}

	private function page(): string {
		ob_start();
		Page::render();
		return (string) ob_get_clean();
	}
}

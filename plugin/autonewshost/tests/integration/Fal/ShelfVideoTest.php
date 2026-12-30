<?php
/**
 * Videos that use the pictures kept at fal, and the start pictures of a show there.
 *
 * @package Autonewshost
 */

use Autonewshost\Approval\Episode;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Shelf\Pictures;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Fal\Shelf\Statement;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\Rejected;
use Autonewshost\Render\Avatar\Request;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Local\Host;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Settings;
use Autonewshost\Studio\StudioShelf;

require_once dirname( __DIR__ ) . '/Startbild/StartbilderCase.php';
require_once dirname( __DIR__ ) . '/Rest/WritingHelp.php';
require_once __DIR__ . '/ShelfAnswers.php';

class ShelfVideoTest extends StartbilderCase {

	use ShelfAnswers;
	use WritingHelp;

	private const KEY = 'shelf-secret-123:abcdef';

	private string $sound;

	private int $start;

	public function set_up(): void {
		parent::set_up();
		// The picture of the studio goes there too; see StudioShelfTest. Here only people and shows count.
		remove_filter( 'anh_fal_shelf_handlers', array( StudioShelf::class, 'add_handler' ) );
		self::login( 'administrator' );
		$this->sound = get_temp_dir() . 'anh-shelf-video.wav';
		file_put_contents( $this->sound, 'RIFF' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local test file.
		$this->start = $this->image();
		$this->put( $this->ids['member'], 'desk', $this->start );
	}

	public function tear_down(): void {
		global $wpdb;
		wp_delete_file( $this->sound );
		foreach ( (array) glob( Folder::root() . '/*', GLOB_ONLYDIR ) as $folder ) {
			Folder::remove( basename( $folder ) );
		}
		foreach ( $this->sent as $request ) {
			$this->assertNotSame( 'DELETE', $request['method'] );
			if ( str_contains( $request['url'], 'fal.media' ) ) {
				$this->assertArrayNotHasKey( 'Authorization', $request['headers'] );
			}
		}
		$stored = (string) wp_json_encode( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_anh\_fal\_shelf%' OR meta_key = '_anh_fal_address'" ) );
		$this->assertStringNotContainsString( 'fal.media', $stored );
		$this->assertStringNotContainsString( 'shelf-secret', $stored );
		parent::tear_down();
	}

	private function say( string $kind, bool $consent = false ): void {
		Statement::save( Actor::current(), $this->ids['member'], $kind, $consent );
	}

	/** Orders a clip that begins with a picture and gives what fal was asked for. */
	private function film( int $image, string $model = FalDriver::HEYGEN, string $key = self::KEY ): array {
		$request = new Request( 'Hallo.', 'de', 'Show', 'Ada', '', Looks::picture( $image ), '', $this->sound, 3.0, Looks::picture( $image ), 'Speaks.', $model, $image, $this->ids['member'] );
		( new FalDriver() )->submit( $request, $key );
		$orders = $this->orders();
		return end( $orders );
	}

	private function not_filmed( int $image ): string {
		$before = count( $this->orders() );
		try {
			$this->film( $image );
		} catch ( Rejected $error ) {
			$this->assertCount( $before, $this->orders(), 'Something was paid.' );
			$this->assertStringNotContainsString( 'shelf-secret', $error->getMessage() );
			$this->assertStringNotContainsString( 'fal.media', $error->getMessage() );
			return $error->getMessage();
		}
		$this->fail( 'Not refused.' );
	}

	/** Bodies of the paid orders. */
	private function orders(): array {
		return array_column( array_filter( $this->sent, static fn( array $r ): bool => 'POST' === $r['method'] && str_contains( $r['url'], 'fal.run' ) ), 'body' );
	}

	/** Seconds until uploaded pictures expire, null for never. The sound is left out. */
	private function uploads(): array {
		$found = array();
		foreach ( $this->sent as $request ) {
			if ( str_contains( $request['url'], 'rest.fal.ai' ) && 'audio/wav' !== $request['body']['content_type'] ) {
				$found[] = json_decode( $request['headers']['X-Fal-Object-Lifecycle-Preference'], true )['expiration_duration_seconds'];
			}
		}
		return $found;
	}

	/** Collections by name. */
	private function rooms( string $name ): array {
		return array_filter( $this->rooms, static fn( array $room ): bool => $name === $room['name'] );
	}

	/** Lets everything that is due later run now; unclear attempts were long ago. */
	private function later(): void {
		$show = $this->ids['show'];
		$all  = (array) get_post_meta( $show, '_anh_fal_shelf', true );
		foreach ( $all['fal-7']['rooms'] ?? array() as $within => $room ) {
			$all['fal-7']['rooms'][ $within ]['open'] = $room['open'] ? $room['open'] - DAY_IN_SECONDS : 0;
		}
		update_post_meta( $show, '_anh_fal_shelf', $all );
		update_post_meta( $show, '_anh_fal_shelf_due', ( time() - 1 ) . '-later' );
		wp_clear_scheduled_hook( Queue::HOOK );
		wp_schedule_single_event( time() - 1, Queue::HOOK );
		$this->transfer();
	}

	public function test_two_clips_upload_the_picture_once_and_the_sound_twice(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$first  = $this->film( $this->start );
		$second = $this->film( $this->start, FalDriver::H3 );
		$this->assertSame( array( null ), $this->uploads() );
		$this->assertSame( $first['image_url'], $second['image_url'] );
		$this->assertSame( array( $first['image_url'] ), $second['reference_image_urls'] );
		$this->assertNotSame( $first['audio_url'], $second['target_audio_url'] );
		$sounds = array_filter( $this->sent, static fn( array $r ): bool => 'audio/wav' === ( $r['body']['content_type'] ?? '' ) );
		$this->assertSame( array( '{"expiration_duration_seconds":86400}' ), array_values( array_unique( array_column( array_column( $sounds, 'headers' ), 'X-Fal-Object-Lifecycle-Preference' ) ) ) );
		// The background finds the same file.
		$this->transfer();
		$this->assertSame( array( null, null ), $this->uploads(), 'Only the portrait is new.' );
		$this->assertSame( array( $first['image_url'] ), $this->placed[ key( $this->rooms( 'Geheim Show' ) ) ] );
	}

	public function test_without_the_switch_everything_is_as_before(): void {
		$this->say( 'invented' );
		$this->connect_shelf( '' );
		$this->film( $this->start );
		$this->film( $this->start );
		$this->transfer();
		$this->assertSame( array( DAY_IN_SECONDS, DAY_IN_SECONDS ), $this->uploads() );
		$this->assertSame( array( 'POST /storage/upload/initiate', 'PUT /files/up1.png', 'POST /storage/upload/initiate', 'PUT /files/up3.png', 'POST /' . FalDriver::HEYGEN ), array_slice( $this->sent( true ), 0, 5 ) );
		$this->assertCount( 10, $this->sent );
		$this->assertSame( '', get_post_meta( $this->start, Pictures::META, true ) );
		$this->assertSame( '', get_post_meta( $this->ids['show'], '_anh_fal_shelf_due', true ) );
	}

	public function test_a_video_of_another_account_does_not_use_the_address(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$kept  = $this->film( $this->start )['image_url'];
		$other = $this->film( $this->start, FalDriver::HEYGEN, 'other-secret:1' )['image_url'];
		$this->assertNotSame( $kept, $other );
		$this->assertSame( array( null, DAY_IN_SECONDS ), $this->uploads() );
	}

	public function test_a_dead_address_is_replaced_before_the_order(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		$old = $this->film( $this->start )['image_url'];
		foreach ( array( 404, 'never', 302 ) as $what ) {
			$this->trouble = array( 'GET ' . $old => $what );
			$new           = $this->film( $this->start )['image_url'];
			$this->assertNotSame( $old, $new );
			$this->trouble = array();
			$this->assertSame( $new, $this->film( $this->start )['image_url'] );
			$old = $new;
		}
		// The new file lies in the collection of the show after the next look.
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertContains( $old, $this->placed[ key( $this->rooms( 'Geheim Show' ) ) ] );

		// Nothing is paid if that fails too.
		$this->trouble = array(
			'GET ' . $old      => 404,
			'POST rest.fal.ai' => 503,
		);
		$this->assertStringContainsString( '503', $this->not_filmed( $this->start ) );
		$this->trouble = array();
		$this->assertNotSame( $old, $this->film( $this->start )['image_url'], 'The dead address came back.' );
	}

	public function test_a_refused_upload_names_the_reason_and_costs_nothing(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$large = $this->image( 2400, 1350 );
		foreach ( array( 'POST rest.fal.ai', 'PUT fal.media' ) as $where ) {
			$this->trouble = array( $where => 403 );
			$this->assertStringContainsString( 'HTTP 403', $this->not_filmed( $this->start ) );
			$this->assertStringContainsString( 'HTTP 403', $this->not_filmed( $large ) );
		}
		$this->trouble = array( 'POST rest.fal.ai' => 'never' );
		$this->not_filmed( $large );
	}

	public function test_a_picture_not_every_model_takes_is_kept_in_a_fitting_version(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$large = $this->image( 2400, 1350 );
		$this->put( $this->ids['member'], 'desk', $large );
		$bytes = '';
		add_filter(
			'pre_http_request',
			static function ( $response, $args ) use ( &$bytes ) {
				$bytes = 'PUT' === $args['method'] ? $args['body'] : $bytes;
				return $response;
			},
			1,
			2
		);
		$url  = Pictures::fitting( $large, Autonewshost\Fal\Shelf\Shelf::connection() );
		$size = getimagesizefromstring( $bytes );
		$this->assertSame( array( 1920, 1080, 'image/jpeg' ), array( $size[0], $size[1], $size['mime'] ) );
		$this->assertSame( $url, $this->film( $large )['image_url'] );
		$this->transfer();
		$this->assertSame( $url, $this->film( $large )['image_url'] );
		$this->assertSame( array( null, null ), $this->uploads(), 'This one and the portrait.' );
		$this->assertSame( array( $url ), $this->placed[ key( $this->rooms( 'Geheim Show' ) ) ] );
		$this->assertSame( array(), glob( get_temp_dir() . 'anh-avatar-*' ) );
	}

	public function test_a_changed_picture_is_uploaded_again(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$old = $this->film( $this->start )['image_url'];
		imagepng( imagecreatetruecolor( 90, 50 ), get_attached_file( $this->start ) );
		$this->assertNotSame( $old, $this->film( $this->start )['image_url'] );
		$this->assertSame( array( null, null ), $this->uploads() );
	}

	public function test_a_real_person_without_consent_leaves_nothing_for_good(): void {
		$this->connect_shelf();
		foreach ( array( '', 'real' ) as $kind ) {
			if ( $kind ) {
				$this->say( $kind );
			}
			$this->sent = array();
			$this->transfer();
			$this->film( $this->start );
			$this->film( $this->ids['face'] );
			$this->assertSame( array( DAY_IN_SECONDS, DAY_IN_SECONDS ), $this->uploads() );
			$this->assertSame( array(), $this->rooms( 'Geheim Show' ) );
		}
		// Even a picture that came from fal is no longer used from there.
		update_post_meta(
			$this->start,
			Importer::META,
			array(
				'kind' => 'character',
				'url'  => 'https://v3.fal.media/files/theirs.png',
			)
		);
		$this->assertNotSame( 'https://v3.fal.media/files/theirs.png', $this->film( $this->start )['image_url'] );

		$this->say( 'real', true );
		$this->transfer();
		$this->assertCount( 1, $this->rooms( 'Geheim Show' ), 'The consent brings the start pictures there.' );
		$this->assertSame( 'https://v3.fal.media/files/theirs.png', $this->film( $this->start )['image_url'] );
	}

	public function test_the_show_has_one_collection_inside_that_of_its_newsroom(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->put( $this->ids['member'], 'desk', $this->image( 90, 160 ), 'portrait' );
		$this->transfer();
		$rooms = $this->rooms( 'Geheim Show' );
		$this->assertCount( 1, $rooms );
		$room = key( $rooms );
		$this->assertSame( key( $this->rooms( 'Geheim Newsroom' ) ), $rooms[ $room ]['parent_collection_id'] );
		$this->assertArrayNotHasKey( 'parent_collection_id', reset( $this->rooms ) );
		$this->assertCount( 2, $this->placed[ $room ] );
		$this->assertSame( array(), $this->rooms( 'General show' ), 'It has no start pictures.' );

		// Another name, another picture and the daily look change nothing about it.
		$this->sent = array();
		Template::save( array( 'title' => 'Anders' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$this->assertSame( array(), $this->sent(), 'Taking a picture never waits for fal.' );
		$this->transfer();
		$this->assertSame( array( null ), $this->uploads() );
		$this->assertCount( 3, $this->placed[ $room ] );
		$this->assertSame( array(), $this->rooms( 'Anders' ) );

		// Deleted at fal, it does not come back, and videos are made all the same.
		unset( $this->rooms[ $room ] );
		$count = count( $this->rooms );
		do_action( Maintenance::HOOK );
		$this->transfer();
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertCount( $count, $this->rooms );
		$this->assertStringContainsString( 'fal.media', $this->film( $this->start )['image_url'] );
	}

	public function test_an_unclear_answer_makes_no_second_collection(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$lose = function ( $response, $args ) {
			$inside        = 'POST' === $args['method'] && 1 === preg_match( '/parent_?collection_?id/i', (string) $args['body'] );
			$this->trouble = $inside ? array( 'POST /assets/collections' => 'lost' ) : array();
			return $response;
		};
		add_filter( 'pre_http_request', $lose, 39, 2 );
		$this->transfer();
		$this->assertCount( 1, $this->rooms( 'Geheim Show' ) );
		$this->assertArrayNotHasKey( key( $this->rooms( 'Geheim Show' ) ), $this->placed );
		Template::save( array( 'title' => 'Anders' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$this->transfer();
		$this->later();
		$this->assertCount( 1, $this->rooms( 'Geheim Show' ) );
		$this->assertSame( array(), $this->rooms( 'Anders' ) );
		$this->assertCount( 1, $this->placed[ key( $this->rooms( 'Geheim Show' ) ) ] );
	}

	public function test_a_show_that_moves_gets_a_collection_in_the_new_place(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		$home = array( 'newsroom_id' => $this->ids['home'] );
		foreach ( array( array( 'newsroom_id' => $this->ids['empty'] ), $home ) as $change ) {
			Template::save( $change + Template::get( $this->ids['show'] ), $this->ids['show'] );
			$this->transfer();
		}
		$this->assertSame(
			array( key( $this->rooms( 'Geheim Newsroom' ) ), key( $this->rooms( 'Geheim Empty' ) ) ),
			array_values( array_column( $this->rooms( 'Geheim Show' ), 'parent_collection_id' ) )
		);
		$this->assertSame( array( null, null ), $this->uploads() );
	}

	public function test_an_episode_orders_its_clips_with_the_kept_picture(): void {
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->install_piper( 'de_DE-thorsten-medium' );
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		Config::save(
			true,
			'fal',
			self::KEY,
			50.0,
			0.0,
			false,
			array(
				'model'  => FalDriver::HEYGEN,
				'prices' => array( FalDriver::HEYGEN => 3.0 ),
			)
		);
		Looks::save( $this->ids['member'], Looks::PICTURE, Looks::MOUTH );
		update_option( Speaker::PREFIX . $this->ids['episode'], array( 'id' => $this->ids['member'] ) );
		$build = fn() => ( new JobFactory( self::events() ) )->build( 3, Episode::load( $this->ids['episode'] ), Template::get( $this->ids['show'] ), false, start: false );
		foreach ( array_unique( array_column( $build()->segments, 'scene' ) ) as $scene ) {
			$this->put( $this->ids['member'], $scene, $this->start );
		}
		Settings::save( $this->ids['show'], array( 'on' => true ) );
		$this->sent = array();
		( new TalkRenderer() )->submit( $build() );
		$orders = $this->orders();
		$this->assertCount( 2, $orders );
		$this->assertCount( 1, array_unique( array_column( $orders, 'image_url' ) ) );
		$this->assertSame( array(), $this->uploads(), 'The background had sent it before.' );
	}

	public function test_clips_of_an_earlier_version_are_recognised(): void {
		$clip = array(
			'sentences' => array( 'Hallo.' ),
			'picture'   => '/x.png',
		);
		$this->assertSame(
			Pieces::mark( $clip ),
			Pieces::mark(
				$clip + array(
					'attachment' => 5,
					'person'     => 6,
				)
			)
		);
	}
}

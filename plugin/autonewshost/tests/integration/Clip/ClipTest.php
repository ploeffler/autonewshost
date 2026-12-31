<?php
/**
 * The clip of a single story inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Clip\Files;
use Autonewshost\Clip\Record;
use Autonewshost\Clip\Runner;
use Autonewshost\Clip\Settings;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Maintenance\ClipCleanup;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Local\Host;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Source\Provider;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once dirname( __DIR__ ) . '/Render/MockSoundDriver.php';
require_once __DIR__ . '/ClipSetup.php';

/**
 * Text, price, order, lock, double order, correction.
 */
class ClipTest extends RestCase {

	use ClipSetup;

	private MockSoundDriver $service;

	public function set_up(): void {
		parent::set_up();
		$this->clip_newsroom();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	public function tear_down(): void {
		$this->remove_clip_files();
		parent::tear_down();
	}

	/** The avatar service with a paid voice and a picture of the presenter. */
	private function avatar(): void {
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
		$this->service = new MockSoundDriver();
		add_filter( 'anh_avatar_drivers', fn(): array => array( $this->service ) );
		$this->assertTrue(
			Config::save(
				true,
				'mock-sound',
				'secret-key',
				50.0,
				1.0,
				false,
				array(
					'model'        => MockSoundDriver::MODEL,
					'prices'       => array( MockSoundDriver::MODEL => 6.0 ),
					'usd_per_1000' => 0.1,
					'voices'       => array( $this->ids['member'] => 'Paid_A' ),
				)
			)
		);
		$image = imagecreatetruecolor( 180, 320 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 30, 160, 60 ) );
		$file = wp_tempnam( 'ada.png' ) . '.png';
		imagepng( $image, $file );
		Repository::save_staff(
			array(
				'id'     => $this->ids['member'],
				'images' => array( self::factory()->attachment->create_upload_object( $file ) ),
			)
		);
	}

	private function url( string $end = '' ): string {
		return '/redaktion/{home}/meldungen/1/clip' . $end;
	}

	/** @param array<string,mixed> $fields */
	private function story( array $fields ): void {
		$source = new ArrayEventSource(
			array(
				new Event(
					1,
					...$fields + array(
						'title'    => self::STATEMENT,
						'summary'  => self::STATEMENT . '.',
						'status'   => 'checked',
						'rating'   => 'multiple',
						'language' => 'de',
					)
				),
			),
			array(),
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
		add_filter( 'anh_event_source', static fn(): ArrayEventSource => $source, 20 );
	}

	private function run_jobs(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'jobs' ) . ' SET available_at = %d WHERE status = %s', time() - 1, Jobs::QUEUED ) ); // phpcs:ignore WordPress.DB
		Runner::create()->run();
	}

	private function record(): array {
		return Record::get( $this->ids['home'], 1 );
	}

	/** Writes the text and returns the answer. */
	private function write(): array {
		$response = $this->call( 'POST', $this->url( '/text' ), array() );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private function order( string $quote, bool $again = false ): WP_REST_Response {
		return $this->call(
			'POST',
			$this->url( '/bestellen' ),
			array(
				'quote' => $quote,
				'again' => $again,
			)
		);
	}

	public function test_without_a_daily_limit_clips_are_locked(): void {
		Settings::save( $this->ids['home'], array( 'daily_usd' => 0 ) );
		$state = $this->call( 'GET', $this->url() )->get_data();
		$this->assertStringContainsString( 'daily limit', $state['locked'] );
		$response = $this->call( 'POST', $this->url( '/text' ), array() );
		$this->assertSame( 'anh_clip_locked', $response->get_data()['code'] );
		$this->assertSame( 0, $this->written );
	}

	public function test_an_unchecked_or_held_story_is_locked_with_the_reason(): void {
		foreach ( array(
			'not been checked' => array( 'status' => 'new' ),
			'held'             => array( 'status' => 'held' ),
			'is held'          => array( 'rating' => 'held' ),
		) as $reason => $fields ) {
			$this->story( $fields );
			$response = $this->call( 'POST', $this->url( '/text' ), array() );
			$this->assertSame( 400, $response->get_status() );
			$this->assertStringContainsString( str_replace( 'is held', 'held', $reason ), $response->get_data()['message'] );
		}
		$this->assertSame( array(), $this->record() );
	}

	public function test_the_text_has_disclosure_source_and_is_checked_against_the_story(): void {
		$state = $this->write();
		$clip  = $state['clip'];
		$this->assertStringStartsWith( 'Automatisch erstellt mit KI-Unterstützung.', $clip['text'] );
		$this->assertStringContainsString( 'Stadtblatt', $clip['text'] );
		$this->assertSame( 15, $clip['seconds'] );
		$this->assertSame( '9:16', $clip['format'] );
		$this->assertLessThanOrEqual( 20, $clip['length'] );

		$response = $this->call( 'POST', $this->url( '/sprechtext' ), array( 'core' => 'In Linz wurden 500 Menschen verletzt.' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'Linz', $response->get_data()['message'] );
		$this->assertSame( $clip['core'], $this->record()['core'] );

		$response = $this->call( 'POST', $this->url( '/sprechtext' ), array( 'core' => 'In Salzburg ist die Brücke wieder offen.', 'format' => '16:9', 'seconds' => 10 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'person', $response->get_data()['clip']['origin'] );
		$this->assertSame( 1, $this->written );
		$this->assertSame( 400, $this->call( 'POST', $this->url( '/sprechtext' ), array( 'seconds' => 30 ) )->get_status() );
	}

	public function test_nothing_is_ordered_without_the_offer_and_nothing_twice(): void {
		$quote = $this->write()['clip']['quote'];
		$this->assertSame( 'openhands', $quote['way'] );
		$this->assertSame( 409, $this->order( 'wrong' )->get_status() );
		$this->assertSame( array(), $this->renderer->jobs );

		$this->assertSame( 'queued', $this->order( $quote['id'] )->get_data()['clip']['status'] );
		$job = $this->record()['job_id'];
		$this->assertSame( 200, $this->order( $quote['id'] )->get_status() );
		$this->assertSame( $job, $this->record()['job_id'] );
		$this->assertSame( 409, $this->call( 'POST', $this->url( '/text' ), array() )->get_status() );
	}

	public function test_the_avatar_service_makes_the_clip_once(): void {
		$this->avatar();
		$quote = $this->write()['clip']['quote'];
		$this->assertSame( 'avatar', $quote['way'] );
		$this->assertGreaterThan( 0, $quote['estimate'] );
		$this->assertGreaterThanOrEqual( $quote['estimate'], $quote['most'] );
		$this->assertSame( array(), $this->service->sounds );

		$this->assertSame( 200, $this->order( $quote['id'] )->get_status() );
		$this->order( $quote['id'] );
		$this->run_jobs();
		$this->run_jobs();
		$record = $this->record();
		$this->assertSame( 'done', $record['status'], $record['error'] ?? '' );
		$this->assertCount( 1, $this->service->sounds );
		$this->assertCount( 1, $this->service->videos );
		$this->assertLessThanOrEqual( $quote['most'], $record['paid'] );
		$video = Files::file( $record['media']['folder'], Files::VIDEO );
		$this->assertNotSame( '', $video );
		$this->assertStringContainsString( 'Stadtblatt', (string) file_get_contents( Files::file( $record['media']['folder'], Files::SUBTITLES ) ) );
		$this->assertStringContainsString( 'anh_ai_generated', (string) file_get_contents( $video ) );
		$spent = $GLOBALS['wpdb']->get_var( 'SELECT SUM(cost_micro) FROM ' . Autonewshost\Data\Schema::table( 'usage' ) . " WHERE purpose LIKE 'news\\_clip\\_%' AND newsroom_id = {$this->ids['home']}" ); // phpcs:ignore WordPress.DB
		$this->assertSame( $record['paid'], (int) $spent );

		// The same offer is not ordered again unless asked for.
		$this->order( $quote['id'] );
		$this->assertSame( 'done', $this->record()['status'] );
		$this->run_jobs();
		$this->assertCount( 1, $this->service->videos );
		$this->assertSame( 200, $this->call( 'GET', $this->url( '/datei' ) )->get_status() );
		$this->assertSame( 200, $this->call( 'GET', $this->url( '/untertitel' ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'GET', $this->url( '/datei' ) )->get_status() );
	}

	public function test_the_daily_limit_of_the_newsroom_stops_the_order(): void {
		$this->avatar();
		$this->assertTrue( Settings::save( $this->ids['home'], array( 'daily_usd' => 0.01 ) ) );
		$response = $this->order( $this->write()['clip']['quote']['id'] );
		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'daily limit', $response->get_data()['message'] );
		$this->assertSame( array(), $this->service->sounds );
	}

	public function test_a_failed_video_is_not_paid_again(): void {
		$this->avatar();
		$this->service->broken['video-1'] = 'No face.';
		$quote                            = $this->write()['clip']['quote'];
		$this->order( $quote['id'] );
		$this->run_jobs();
		$this->run_jobs();
		$record = $this->record();
		$this->assertSame( 'failed', $record['status'] );
		$this->assertStringContainsString( 'No face', $record['error'] );
		$this->assertCount( 1, $this->service->videos );
		$this->order( $quote['id'] );
		$this->run_jobs();
		$this->assertCount( 1, $this->service->videos );
	}

	public function test_an_interrupted_order_counts_as_paid_and_is_not_repeated(): void {
		$this->avatar();
		$this->service->refuses = new RuntimeException( 'Connection reset with secret-key' );
		$this->order( $this->write()['clip']['quote']['id'] );
		$this->run_jobs();
		$this->run_jobs();
		$record = $this->record();
		$this->assertSame( 'failed', $record['status'] );
		$this->assertStringNotContainsString( 'secret-key', $record['error'] );
		$this->assertSame( array(), $this->service->videos );
		$this->assertGreaterThan( 0, $record['paid'] );
	}

	public function test_a_correction_marks_the_clip_outdated(): void {
		$this->avatar();
		$this->order( $this->write()['clip']['quote']['id'] );
		$this->run_jobs();
		$this->assertFalse( $this->call( 'GET', $this->url() )->get_data()['clip']['video']['outdated'] );
		$this->story( array( 'summary' => 'Die Brücke ist wieder gesperrt.' ) );
		$clip = $this->call( 'GET', $this->url() )->get_data()['clip'];
		$this->assertTrue( $clip['video']['outdated'] );
		$this->assertTrue( $clip['stale_text'] );
	}

	public function test_openhands_is_asked_once_and_the_result_is_taken(): void {
		$this->renderer->result = static function ( $job ): Autonewshost\Render\Core\Result {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$copy = wp_tempnam( 'clip.mp4' );
			copy( dirname( __DIR__ ) . '/Reel/reel.mp4', $copy );
			return Autonewshost\Render\Core\Result::file( $copy, 'media.mp4', MockRenderer::vtt( $job ), $job->disclosure );
		};
		$quote = $this->write()['clip']['quote'];
		$this->order( $quote['id'] );
		$this->run_jobs();
		$this->run_jobs();
		$record = $this->record();
		$this->assertSame( 'done', $record['status'], $record['error'] ?? '' );
		$this->assertCount( 1, $this->renderer->jobs );
		$this->assertNotSame( '', Files::file( $record['media']['folder'], Files::VIDEO ) );
	}

	public function test_clips_of_a_story_that_is_gone_are_removed(): void {
		$this->write();
		$this->clip_finished();
		$folder = $this->record()['media']['folder'];
		$this->assertSame( 0, ClipCleanup::run() );
		add_filter( 'anh_event_source', static fn(): ArrayEventSource => new ArrayEventSource( array() ), 20 );
		$this->assertNotNull( Provider::get() );
		$this->assertSame( 1, ClipCleanup::run() );
		$this->assertSame( array(), $this->record() );
		$this->assertSame( '', Files::file( $folder, Files::VIDEO ) );
	}
}

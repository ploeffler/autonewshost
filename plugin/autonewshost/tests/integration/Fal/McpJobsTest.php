<?php
/**
 * Orders over MCP: price, order, result, free generations, and never ordering twice.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Usage;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\McpJobs;
use Autonewshost\Fal\SoundOrders;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Limits;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Status;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/FalAnswers.php';
require_once __DIR__ . '/JobAnswers.php';

class McpJobsTest extends RestCase {

	use FalAnswers;
	use JobAnswers;

	private const ID  = '11111111-2222-4333-8444-555555555555';
	private const KEY = 'fal-secret-123:abcdef';

	private Connection $fal;

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$this->fal = $this->connect_fal();
		$this->connect_jobs();
		ImageMaker::save_limits( '1', '10' );
	}

	private function order( array $input = array(), float $usd = 0.04 ): string {
		$job = ImageMaker::submit(
			self::ID,
			$input + array(
				'prompt' => 'Ein leeres Nachrichtenstudio',
				'model'  => 'fal-ai/nano-banana',
				'format' => 'landscape',
			),
			$usd,
			get_current_user_id()
		);
		$this->assertIsArray( $job, is_wp_error( $job ) ? $job->get_error_message() : '' );
		ImageMaker::run( self::ID );
		return ImageMaker::poll( self::ID )['state'];
	}

	private function paid_queue(): array {
		return array_values( preg_grep( '#^POST https://queue\.fal\.run/#', $this->requests ) );
	}

	public function test_price_order_and_result_of_a_picture_go_over_mcp(): void {
		$this->assertSame( 'done', $this->order() );
		$this->assertSame( array( 'estimate_cost', 'submit_jobs', 'wait_for_jobs' ), array_values( array_unique( $this->tools_called ) ) );
		$this->assertSame( array(), preg_grep( '#(queue\.fal\.run|pricing)#', $this->requests ) );
		$this->assertSame( self::ID, $this->submitted[0]['submission_key'] );
		$this->assertSame( 'mcp', ImageMaker::poll( self::ID )['via'] );
		$this->assertSame( 'fal-ai/nano-banana', $this->submitted[0]['endpoint_id'] );
		$this->assertEqualsWithDelta( 0.04, ImageMaker::spent()['day'], 1e-9, 'unknown whether free: it counts' );
		$this->assertEqualsWithDelta( 0.04, ConnectionUsage::today( $this->fal )['usd'], 1e-9 );
	}

	public function test_a_free_picture_leaves_the_limits_only_once_fal_says_so(): void {
		$this->free_result = true;
		$this->free_use    = array( 'remaining' => 3 );
		$price             = ImageMaker::estimate(
			array(
				'model'  => 'fal-ai/nano-banana',
				'format' => 'landscape',
			)
		);
		$this->assertSame( array( 0.04, true ), array( $price['usd'], $price['free'] ?? false ) );
		$this->assertSame( 'done', $this->order() );
		$this->assertEqualsWithDelta( 0.0, ImageMaker::spent()['day'], 1e-9 );
		$this->assertEqualsWithDelta( 0.0, ConnectionUsage::today( $this->fal )['usd'], 1e-9 );
		$this->assertSame( 0.0, ImageMaker::poll( self::ID )['usd'] );
	}

	public function test_a_lost_answer_is_looked_up_and_never_ordered_again(): void {
		$this->job_trouble['submit_jobs'] = 'lost';
		$this->assertSame( 'done', $this->order() );
		$this->assertContains( 'get_submission', $this->tools_called );
		$this->assertCount( 1, $this->submitted );
		$this->assertSame( array(), $this->paid_queue() );
	}

	public function test_if_nobody_knows_the_picture_counts_as_paid_and_is_not_repeated(): void {
		$this->job_trouble['submit_jobs']    = 'never';
		$this->job_trouble['get_submission'] = 'never';
		$this->assertSame( 'unclear', $this->order() );
		ImageMaker::run( self::ID );
		$this->assertSame( 1, count( array_keys( $this->tools_called, 'submit_jobs', true ) ) );
		$this->assertSame( array(), $this->paid_queue() );
		$this->assertEqualsWithDelta( 0.04, ImageMaker::spent()['day'], 1e-9 );
	}

	public function test_a_lookup_that_fails_does_not_free_the_order_for_the_queue(): void {
		$this->job_trouble['submit_jobs']    = 'lost';
		$this->job_trouble['get_submission'] = 'refused';
		$this->assertSame( 'unclear', $this->order() );
		$this->assertSame( array(), $this->paid_queue() );
	}

	public function test_an_order_fal_has_certainly_not_taken_goes_through_the_queue(): void {
		$this->job_trouble['submit_jobs'] = 'rejected';
		$this->assertSame( 'done', $this->order() );
		$this->assertSame( 'queue', ImageMaker::poll( self::ID )['via'] );
		$this->assertCount( 1, $this->paid_queue() );
		$this->assertEqualsWithDelta( 0.04, ImageMaker::spent()['day'], 1e-9 );
	}

	public function test_without_the_tools_everything_goes_the_old_way(): void {
		$this->job_tools = array();
		$this->assertSame( 'done', $this->order() );
		$this->assertCount( 1, $this->paid_queue() );
		$this->assertSame( array(), $this->tools_called );
	}

	public function test_a_template_goes_as_a_file_with_an_end_date(): void {
		$picture = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->assertSame( 'done', $this->order( array( 'templates' => array( $picture ) ) ) );
		$this->assertStringStartsWith( 'https://v3b.fal.media/', $this->submitted[0]['input']['image_urls'][0] );
		$this->assertStringContainsString( (string) DAY_IN_SECONDS, $this->places[0]['X-Fal-Object-Lifecycle-Preference'] );
	}

	public function test_the_picture_of_a_post_is_made_over_mcp(): void {
		$this->free_result = true;
		$made              = Fal::generate( $this->fal, 'Eine Stadt' );
		$this->assertSame( array( true, 'https://v3.fal.media/files/mcp.png' ), array( $made['free'], $made['url'] ) );
		$this->assertSame( array(), $this->paid_queue() );
	}

	public function test_speech_is_ordered_read_and_cancelled_over_mcp(): void {
		$driver = new FalDriver();
		$order  = $driver->speak( 'Hallo', 'de', 'Wise_Woman', self::KEY );
		$this->assertSame( 'r-1', json_decode( $order, true )['request_id'] );
		$this->assertSame( 'mcp', json_decode( $order, true )['via'] );
		$this->assertSame( Status::DONE, $driver->poll( $order, self::KEY )->state );
		$this->result      = array( 'audio' => array( 'url' => 'https://v3.fal.media/files/a.mp3' ) );
		$this->free_result = true;
		$file              = get_temp_dir() . wp_unique_id( 'anh-mcp-' );
		$driver->download( $order, self::KEY, $file );
		$this->assertTrue( $driver->was_free( $order ) );
		wp_delete_file( $file );
		$driver->cancel( $order, self::KEY );
		$this->assertContains( 'cancel_job', $this->tools_called );
		$this->assertSame( array(), preg_grep( '#queue\.fal\.run#', $this->requests ) );
	}

	public function test_a_refusal_of_the_content_check_is_recognized_over_mcp(): void {
		$driver          = new FalDriver();
		$order           = $driver->speak( 'Hallo', 'de', 'Wise_Woman', self::KEY );
		$this->job_state = array(
			'status'      => 'failed',
			'http_status' => 422,
		);
		$this->answers   = array(
			'requests/r-1/status' => array( 200, array( 'status' => 'COMPLETED' ) ),
			'requests/r-1'        => array(
				422,
				array(
					'detail' => array(
						array(
							'msg'  => 'Flagged.',
							'type' => 'content_policy_violation',
						),
					),
				),
			),
		) + $this->answers;
		$this->assertSame( Status::DONE, $driver->poll( $order, self::KEY )->state );
		try {
			$driver->download( $order, self::KEY, get_temp_dir() . wp_unique_id( 'anh-mcp-' ) );
			$this->fail( 'must throw' );
		} catch ( Autonewshost\Render\Avatar\Refused $refused ) {
			$this->assertStringContainsString( 'fal.ai refused the order', $refused->getMessage() );
			$this->assertStringContainsString( 'Request number at fal: r-1', $refused->getMessage() );
		}
	}

	public function test_speech_nobody_knows_about_is_not_ordered_again(): void {
		$this->job_trouble['submit_jobs']    = 'never';
		$this->job_trouble['get_submission'] = 'not_found';
		try {
			( new FalDriver() )->speak( 'Hallo', 'de', 'Wise_Woman', self::KEY );
			$this->fail( 'must throw' );
		} catch ( RenderException $error ) {
			$this->assertNotInstanceOf( Autonewshost\Render\Avatar\Rejected::class, $error );
		}
		$this->assertSame( array(), $this->paid_queue() );
	}

	public function test_an_order_from_before_the_update_is_collected_from_the_queue(): void {
		$order = (string) wp_json_encode( array( 'status_url' => 'https://queue.fal.run/fal-ai/requests/1/status' ) );
		$this->assertSame( Status::DONE, ( new FalDriver() )->poll( $order, self::KEY )->state );
		$this->assertSame( array(), $this->tools_called );
	}

	public function test_a_free_video_leaves_the_limit_of_the_service(): void {
		foreach ( array( 500000, 500000 ) as $cost ) {
			Usage::add(
				AvatarRenderer::CALL,
				array(
					'cost_micro' => $cost,
					'show_id'    => 7,
				)
			);
		}
		Limits::release( 500000, 7 );
		$this->assertSame( 500000, AvatarRenderer::spent() );
	}

	public function test_earlier_sounds_are_read_over_mcp_else_from_the_public_api(): void {
		$page = SoundOrders::page( $this->fal, 1 );
		$this->assertSame( array( 'r-old', 'mcp:next' ), array( $page['items'][0]['id'], $page['cursor'] ) );
		$this->assertSame( array(), preg_grep( '#by-endpoint#', $this->requests ) );
		$this->job_tools              = array();
		$this->answers['by-endpoint'] = array( 200, array( 'items' => array() ) );
		$this->assertSame( array(), SoundOrders::page( $this->fal, 1 )['items'] );
	}

	public function test_a_price_fal_does_not_tell_is_asked_the_old_way(): void {
		$this->job_trouble['estimate_cost'] = 'partial';
		$this->assertNull( ( new McpJobs( $this->fal ) )->price( 'fal-ai/nano-banana', array() ) );
	}
}

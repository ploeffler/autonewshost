<?php
/**
 * New pictures: price first, limits, background work, and never paying twice.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Usage;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Style\Store;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/FalAnswers.php';

class ImageMakerTest extends RestCase {

	use FalAnswers;

	private const ID    = '11111111-2222-4333-8444-555555555555';
	private const OTHER = '99999999-2222-4333-8444-555555555555';

	private Connection $fal;

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$this->fal = $this->connect_fal();
		ImageMaker::save_limits( '1', '10' );
	}

	private function order( array $input = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/fal/bilder',
			$input + array(
				'id'     => self::ID,
				'prompt' => 'Ein leeres Nachrichtenstudio',
				'model'  => 'fal-ai/nano-banana',
				'format' => 'landscape',
				'usd'    => 0.04,
			)
		);
	}

	private function assert_refused( string $text, array $input = array() ): void {
		$response = $this->order( $input );
		$this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( $text, $response->get_data()['message'] );
		$this->assertNull( ImageMaker::poll( self::ID ) );
		ImageMaker::run( self::ID );
		$this->assertSame( array(), $this->orders );
	}

	/**
	 * Makes a job look as if its last step was some time ago.
	 */
	private static function age( array $changes = array(), int $seconds = 1000 ): void {
		$name           = 'anh_fal_job_' . self::ID;
		$job            = array_merge( get_option( $name ), $changes );
		$job['changed'] = time() - $seconds;
		update_option( $name, $job );
	}

	private static function state(): string {
		return ImageMaker::poll( self::ID )['state'];
	}

	public function test_a_picture_is_made_in_the_background_with_prompt_and_cost(): void {
		$price = $this->call(
			'POST',
			'/fal/preis',
			array(
				'model'  => 'fal-ai/nano-banana',
				'format' => 'landscape',
			)
		)->get_data();
		$this->assertSame(
			array(
				'usd'     => 0.04,
				'refusal' => '',
			),
			$price
		);

		$job = $this->order()->get_data();
		$this->assertSame( array( 'queued', true ), array( $job['state'], $job['open'] ) );
		$this->assertSame( array(), $this->orders, 'nothing is sent in the page request' );
		$this->assertNotFalse( wp_next_scheduled( ImageMaker::HOOK, array( self::ID ) ) );
		$this->assertEqualsWithDelta( 0.04, ImageMaker::spent()['day'], 1e-9, 'counts from the order on' );

		do_action( ImageMaker::HOOK, self::ID );
		$this->assertSame(
			array(
				array(
					'prompt'       => 'Ein leeres Nachrichtenstudio',
					'num_images'   => 1,
					'aspect_ratio' => '16:9',
				),
			),
			$this->orders
		);
		$job = $this->call( 'GET', '/fal/bilder/' . self::ID )->get_data();
		$this->assertSame( array( 'done', false ), array( $job['state'], $job['open'] ) );
		$origin = get_post_meta( $job['image']['id'], Importer::META, true );
		$this->assertSame( array( 'generated', 'Ein leeres Nachrichtenstudio', 'fal-ai/nano-banana', 0.04 ), array( $origin['kind'], $origin['prompt'], $origin['model'], $origin['usd'] ) );
		$this->assertSame( array( 40000 ), self::costs() );
		$this->assertEqualsWithDelta( 0.04, ImageMaker::spent()['month'], 1e-9 );
		$this->assertEqualsWithDelta( 0.04, ConnectionUsage::today( $this->fal )['usd'], 1e-9, 'the limit of the connection counts it too' );

		// The finished picture can go into a studio.
		$used = $this->call(
			'POST',
			'/fal/studios/{studio}',
			array(
				'attachment' => $job['image']['id'],
				'slot'       => 'background',
				'source'     => 'fal.ai',
				'rights'     => 'Eigenes Konto',
				'confirmed'  => true,
			)
		);
		$this->assertSame( 200, $used->get_status(), (string) wp_json_encode( $used->get_data() ) );
		$this->assertSame( $job['image']['id'], Studios::get( $this->ids['studio'] )['media']['background']['id'] );
	}

	public function test_nothing_is_sent_without_limits(): void {
		foreach ( array( array( '', '' ), array( '1', '' ), array( '', '10' ), array( '0', '10' ) ) as $limits ) {
			ImageMaker::save_limits( ...$limits );
			$this->assert_refused( 'Set a daily and a monthly limit' );
		}
	}

	public function test_nothing_is_sent_above_a_limit(): void {
		ImageMaker::save_limits( '0.03', '10' );
		$this->assert_refused( 'daily limit' );
		ImageMaker::save_limits( '1', '0.03' );
		$this->assert_refused( 'monthly limit' );
		ImageMaker::save_limits( '0.1', '10' );
		Usage::add(
			'image',
			array(
				'purpose'    => ImageMaker::PURPOSE,
				'cost_micro' => 70000,
				'currency'   => 'USD',
			)
		);
		$this->assert_refused( 'daily limit' );
	}

	public function test_costs_of_shows_do_not_count_and_open_orders_do(): void {
		ImageMaker::save_limits( '0.07', '10' );
		Usage::add(
			'image',
			array(
				'purpose'    => 'other',
				'cost_micro' => 900000,
				'currency'   => 'USD',
			)
		);
		$this->assertSame( 200, $this->order( array( 'id' => self::OTHER ) )->get_status() );
		$this->assert_refused( 'daily limit' );
	}

	public function test_the_limit_of_the_connection_applies_as_well(): void {
		Connections::save( new Connection( $this->fal->id, 'fal', 'fal.ai', true, array( 'image' ), array( 'key' => 'k123456' ), 1 ) );
		ConnectionUsage::record( Connections::get( $this->fal->id ), 0.0 );
		$this->assert_refused( 'Limit reached' );
		Connections::save( new Connection( $this->fal->id, 'fal', 'fal.ai', true, array( 'image' ), array( 'key' => 'k123456' ) ) );
		$this->assert_refused( 'Limit missing' );
	}

	public function test_nothing_is_sent_with_an_unknown_price(): void {
		$bad = array(
			array(
				200,
				array(
					'status'     => 'partial',
					'currency'   => 'USD',
					'cost_total' => null,
				),
			),
			array(
				200,
				array(
					'status'     => 'partial',
					'currency'   => 'USD',
					'cost_total' => '0.01',
				),
			),
			array(
				200,
				array(
					'status'     => 'complete',
					'currency'   => 'EUR',
					'cost_total' => '0.01',
				),
			),
			array(
				200,
				array(
					'status'     => 'complete',
					'currency'   => 'USD',
					'cost_total' => 'free',
				),
			),
			array( 403, array() ),
			new WP_Error( 'http_request_failed', 'timed out' ),
		);
		foreach ( $bad as $answer ) {
			$this->answers = array( 'pricing/estimate' => $answer );
			$this->assertNull(
				$this->call(
					'POST',
					'/fal/preis',
					array(
						'model'  => 'fal-ai/flux-2',
						'format' => 'square',
					)
				)->get_data()['usd']
			);
			$this->assert_refused( 'does not tell the price' );
		}
	}

	public function test_a_price_above_the_one_shown_is_refused(): void {
		$this->assert_refused( 'price has changed', array( 'usd' => 0.03 ) );
	}

	public function test_wrong_input_is_refused(): void {
		$this->assert_refused( 'Describe', array( 'prompt' => ' ' ) );
		$this->assert_refused( 'model', array( 'model' => 'fal-ai/veo3' ) );
		$this->assert_refused( 'format', array( 'format' => 'huge' ) );
		$this->assert_refused( 'number', array( 'id' => 'x' ) );
		$this->assert_refused( 'longer', array( 'prompt' => str_repeat( 'a', 4001 ) ) );
		$this->assert_refused(
			'does not take',
			array(
				'model'     => 'fal-ai/flux/schnell',
				'templates' => array( 1 ),
			)
		);
		$this->assert_refused( 'template pictures', array( 'templates' => array( '{show}' ) ) );
	}

	public function test_lowered_limits_stop_an_order_that_waits(): void {
		$this->order();
		ImageMaker::save_limits( '', '' );
		ImageMaker::run( self::ID );
		$this->assertSame( 'failed', self::state() );
		$this->assertSame( array( array(), array() ), array( $this->orders, self::costs() ) );
	}

	public function test_repeating_an_order_pays_once(): void {
		$this->order();
		$this->order();
		ImageMaker::run( self::ID );
		$this->assertSame( 'done', $this->order()->get_data()['state'] );
		ImageMaker::run( self::ID );
		$this->assertCount( 1, $this->orders );
		$this->assertSame( array( 40000 ), self::costs() );
	}

	public function test_an_order_interrupted_while_sending_is_never_sent_again(): void {
		$this->order();
		self::age( array( 'state' => 'sending' ), 5 );
		ImageMaker::run( self::ID );
		$this->assertSame( 'sending', self::state(), 'another run may still be at it' );
		self::age();
		ImageMaker::run( self::ID );
		ImageMaker::run( self::ID );
		$this->assertSame( 'unclear', self::state() );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array( 40000 ), self::costs(), 'counts as paid' );
		$this->assertEqualsWithDelta( 0.04, ConnectionUsage::today( $this->fal )['usd'], 1e-9 );
		$this->assertSame( 400, $this->call( 'POST', '/fal/bilder/' . self::ID )->get_status(), 'nothing to fetch' );
	}

	public function test_a_lost_answer_to_the_order_is_unclear_and_counts(): void {
		foreach ( array( new WP_Error( 'http_request_failed', 'timed out' ), array( 502, '' ), array( 200, array( 'status_url' => 'https://evil.example.org' ) ) ) as $i => $answer ) {
			delete_option( 'anh_fal_job_' . self::ID );
			$this->answers = array( 'queue.fal.run' => $answer );
			$this->order();
			ImageMaker::run( self::ID );
			ImageMaker::run( self::ID );
			$this->assertSame( 'unclear', self::state() );
			$this->assertCount( $i + 1, $this->orders );
			$this->assertCount( $i + 1, self::costs() );
		}
	}

	public function test_a_refused_order_costs_nothing(): void {
		$this->answers = array( 'queue.fal.run' => array( 422, array( 'detail' => 'Key fal-secret-123:abcdef: prompt refused' ) ) );
		$this->order();
		ImageMaker::run( self::ID );
		$job = ImageMaker::poll( self::ID );
		$this->assertSame( array( 'failed', false ), array( $job['state'], $job['again'] ) );
		$this->assertStringContainsString( 'refused', $job['error'] );
		$this->assertStringNotContainsString( 'fal-secret', $job['error'] );
		$this->assertSame( array(), self::costs() );
		$this->assertEqualsWithDelta( 0.0, ImageMaker::spent()['day'], 1e-9 );
	}

	public function test_the_run_goes_on_while_fal_works(): void {
		$this->answers = array( '/status' => array( 200, array( 'status' => 'IN_PROGRESS' ) ) );
		$this->order();
		wp_clear_scheduled_hook( ImageMaker::HOOK, array( self::ID ) );
		ImageMaker::run( self::ID );
		$this->assertSame( 'running', self::state() );
		$this->assertNotFalse( wp_next_scheduled( ImageMaker::HOOK, array( self::ID ) ) );

		// A lost background event is planned again when somebody looks.
		wp_clear_scheduled_hook( ImageMaker::HOOK, array( self::ID ) );
		self::age();
		ImageMaker::poll( self::ID );
		$this->assertNotFalse( wp_next_scheduled( ImageMaker::HOOK, array( self::ID ) ) );

		$this->answers = array();
		ImageMaker::run( self::ID );
		$this->assertSame( 'done', self::state() );
		$this->assertCount( 1, $this->orders );
	}

	public function test_a_picture_that_could_not_be_stored_is_fetched_again_for_free(): void {
		$this->answers = array( 'new.png' => array( 500, '' ) );
		$this->order();
		for ( $i = 0; $i < 4; $i++ ) {
			ImageMaker::run( self::ID );
		}
		$job = ImageMaker::poll( self::ID );
		$this->assertSame( array( 'failed', true ), array( $job['state'], $job['again'] ) );
		$this->answers = array();
		$this->assertSame( 'ready', $this->call( 'POST', '/fal/bilder/' . self::ID )->get_data()['state'] );
		ImageMaker::run( self::ID );
		$this->assertSame( 'done', self::state() );
		$this->assertCount( 1, $this->orders );
		$this->assertSame( array( 40000 ), self::costs() );
	}

	public function test_an_interruption_after_storing_keeps_one_picture(): void {
		$this->order();
		ImageMaker::run( self::ID );
		$image = ImageMaker::poll( self::ID )['image']['id'];
		self::age(
			array(
				'state'      => 'storing',
				'attachment' => 0,
			)
		);
		ImageMaker::run( self::ID );
		$this->assertSame( $image, ImageMaker::poll( self::ID )['image']['id'] );
	}

	public function test_a_failure_at_fal_or_a_foreign_result_ends_the_order(): void {
		foreach ( array( array( 422, array( 'detail' => 'unsafe' ) ), array( 200, array( 'images' => array( array( 'url' => 'https://evil.example.org/x.png' ) ) ) ) ) as $answer ) {
			delete_option( 'anh_fal_job_' . self::ID );
			$this->answers = array(
				'/status'    => array( 200, array( 'status' => 'COMPLETED' ) ),
				'requests/1' => $answer,
			);
			$this->order();
			ImageMaker::run( self::ID );
			$this->assertSame( 'failed', self::state() );
			$this->assertSame( array(), preg_grep( '/evil/', $this->requests ) );
		}
	}

	/**
	 * Publishes a station style with reference pictures.
	 *
	 * @param int $count How many pictures.
	 * @return int[] Attachments.
	 */
	private function station( int $count ): array {
		$images = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$images[] = Importer::add( 'https://v3.fal.media/files/stil' . $i . '.png', array( 'kind' => 'character' ), 'Stil ' . $i, 0 );
		}
		Store::publish( array( 'images' => $images ) );
		return $images;
	}

	/**
	 * A template as the order carries it: the file itself, unless it is too large.
	 *
	 * @param int $attachment Attachment.
	 */
	private static function data_of( int $attachment ): string {
		return 'data:' . get_post_mime_type( $attachment ) . ';base64,' . base64_encode( (string) file_get_contents( (string) get_attached_file( $attachment ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, as the order carries it.
	}

	public function test_a_station_style_without_pictures_leaves_an_order_as_it_is(): void {
		Store::publish( array( 'name' => 'Stadtkanal' ) );
		$this->order();
		ImageMaker::run( self::ID );
		$this->assertContains( 'POST https://queue.fal.run/fal-ai/nano-banana', $this->requests );
		$this->assertArrayNotHasKey( 'image_urls', $this->orders[0] );
	}

	public function test_the_reference_pictures_of_the_station_style_are_sent_as_templates(): void {
		$images = $this->station( 2 );
		$this->order();
		ImageMaker::run( self::ID );
		$this->assertContains( 'POST https://queue.fal.run/fal-ai/nano-banana/edit', $this->requests );
		$this->assertSame( array( self::data_of( $images[0] ), self::data_of( $images[1] ) ), $this->orders[0]['image_urls'] );
	}

	public function test_a_template_of_the_caller_comes_before_the_reference_pictures(): void {
		$own    = Importer::add( 'https://v3.fal.media/files/own.png', array( 'kind' => 'character' ), 'Eigene Vorlage', 0 );
		$images = $this->station( 3 );
		$this->order( array( 'templates' => array( $own ) ) );
		ImageMaker::run( self::ID );
		$urls = $this->orders[0]['image_urls'];
		$this->assertCount( ImageMaker::MAX_TEMPLATES, $urls );
		$this->assertSame( self::data_of( $own ), $urls[0] );
		$this->assertSame( self::data_of( $images[0] ), $urls[1] );
	}

	public function test_a_model_without_templates_takes_no_reference_pictures(): void {
		$this->station( 2 );
		$this->order( array( 'model' => 'fal-ai/flux/schnell' ) );
		ImageMaker::run( self::ID );
		$this->assertContains( 'POST https://queue.fal.run/fal-ai/flux/schnell', $this->requests );
		$this->assertArrayNotHasKey( 'image_urls', $this->orders[0] );
	}

	public function test_templates_are_sent_with_the_order_but_not_for_the_price(): void {
		$template = Importer::add( 'https://v3.fal.media/files/t.png', array( 'kind' => 'character' ), 'Vorlage', 0 );
		$bodies   = array();
		add_filter(
			'pre_http_request',
			static function ( $response, $args, $url ) use ( &$bodies ) {
				if ( str_contains( $url, 'estimate' ) ) {
					$bodies[] = $args['body'];
				}
				return $response;
			},
			30,
			3
		);
		$this->order( array( 'templates' => array( $template ) ) );
		ImageMaker::run( self::ID );
		$this->assertContains( 'POST https://queue.fal.run/fal-ai/nano-banana/edit', $this->requests );
		$this->assertStringStartsWith( 'data:image/png;base64,', $this->orders[0]['image_urls'][0] );
		$this->assertCount( 1, $bodies );
		$this->assertStringNotContainsString( 'base64', $bodies[0] );
		$this->assertStringNotContainsString( 'Nachrichtenstudio', $bodies[0] );
	}

	public function test_limits_are_checked_and_stored(): void {
		$data = $this->call(
			'POST',
			'/fal/grenzen',
			array(
				'day'   => '0,5',
				'month' => 3,
			)
		)->get_data();
		$this->assertSame(
			array(
				'day'   => 0.5,
				'month' => 3.0,
			),
			$data['limits']
		);
		$this->assertSame(
			400,
			$this->call(
				'POST',
				'/fal/grenzen',
				array(
					'day'   => '-1',
					'month' => 3,
				)
			)->get_status()
		);
		$this->assertSame(
			400,
			$this->call(
				'POST',
				'/fal/grenzen',
				array(
					'day'   => 'x',
					'month' => 3,
				)
			)->get_status()
		);
		$this->assertSame( 0.5, ImageMaker::limits()['day'] );
	}
}

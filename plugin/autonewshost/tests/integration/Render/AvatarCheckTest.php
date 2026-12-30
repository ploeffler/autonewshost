<?php
/**
 * The free check of the avatar service inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;

require_once __DIR__ . '/MockAvatarDriver.php';

/**
 * Which key and model are checked, and what the page says.
 */
class AvatarCheckTest extends WP_UnitTestCase {

	private const OWN     = 'own-avatar-secret:1234567';
	private const FAL     = 'fal-connection-secret:7654321';
	private const PRICING = 'https://api.fal.ai/v1/models/pricing?endpoint_id=';

	/** @var array<int,array{0:string,1:string,2:string}> Method, address and authorization. */
	private array $requests = array();

	/** @var array{0:int,1:mixed}|WP_Error|null Null for the price of the model that is asked for. */
	private $answer = null;

	public function set_up(): void {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/** Filter `pre_http_request`: the price list of fal, which wants one of the two keys. */
	public function answer( $response, $args, $url ) {
		$this->requests[] = array( $args['method'], $url, $args['headers']['Authorization'] );
		if ( $this->answer instanceof WP_Error ) {
			return $this->answer;
		}
		list( $code, $body ) = $this->answer ?? array( 200, self::price( rawurldecode( substr( $url, strlen( self::PRICING ) ) ) ) );
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private static function price( string $model ): array {
		return array(
			'prices' => array(
				array(
					'endpoint_id' => $model,
					'unit_price'  => 0.05,
					'unit'        => 'second',
					'currency'    => 'USD',
				),
			),
		);
	}

	private function store( string $key, string $provider = 'fal' ): void {
		Services::store(
			Services::AVATAR,
			array(
				'provider' => $provider,
				'key'      => $key,
			)
		);
	}

	private function fal(): void {
		Connections::save( new Connection( '', 'fal', 'My fal', true, array( 'image' ), array( 'key' => self::FAL ), 1 ) );
	}

	/** Checks as a click does; what is stored and shown never holds a key. */
	private function check(): array {
		$c      = Services::find( Services::AVATAR );
		$status = Editor::check( $c, true );
		$row    = ConnectionsPage::row_data( $c, $status );
		foreach ( array( self::OWN, self::FAL ) as $key ) {
			$this->assertStringNotContainsString( $key, wp_json_encode( array( $status->to_array(), $row ) ) );
		}
		return $row;
	}

	public function test_its_own_key_comes_first_and_the_avatars_need_not_be_set_up(): void {
		$this->fal();
		$this->store( self::OWN );
		$this->assertSame( '', Config::key() );
		$row = $this->check();
		$this->assertSame( Status::OK, $row['state'] );
		$this->assertStringContainsString( 'HeyGen Avatar 6 Turbo', $row['detail'] );
		$this->assertStringContainsString( 'Not checked: credit', $row['detail'] );
		$this->assertSame( array( array( 'GET', self::PRICING . rawurlencode( FalDriver::HEYGEN ), 'Key ' . self::OWN ) ), $this->requests, 'One free request, no order and no upload.' );
	}

	public function test_the_key_of_the_fal_connection_and_the_stored_model(): void {
		$this->fal();
		$this->store( '' );
		Config::save_use( true, 'fal', 5.0, 0.0, array( 'model' => FalDriver::KLING ) );
		$row = $this->check();
		$this->assertSame( Status::OK, $row['state'] );
		$this->assertStringContainsString( 'Kling', $row['detail'] );
		$this->assertSame( array( array( 'GET', self::PRICING . rawurlencode( FalDriver::KLING ), 'Key ' . self::FAL ) ), $this->requests );
	}

	public static function failures(): array {
		$refused = array( 'error' => array( 'message' => 'Bad key ' . self::FAL ) );
		return array(
			'refused key'      => array( array( 401, $refused ), 'Key rejected (401)' ),
			'forbidden'        => array( array( 403, $refused ), 'Key rejected (403)' ),
			'key in an answer' => array( array( 400, $refused ), 'HTTP 400: Bad key ***' ),
			'unknown model'    => array( array( 404, array() ), 'does not know the model HeyGen Avatar 6 Turbo' ),
			'no price'         => array( array( 200, array( 'prices' => array() ) ), 'does not know the model HeyGen Avatar 6 Turbo' ),
			'another model'    => array( array( 200, self::price( 'fal-ai/other' ) ), 'does not know the model' ),
			'server error'     => array( array( 503, array() ), 'reports an error (503)' ),
			'no connection'    => array( new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' ), 'fal.ai: Server not reachable.' ),
			'too slow'         => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 'No answer in time' ),
		);
	}

	/**
	 * @dataProvider failures
	 */
	public function test_a_failure_names_its_reason( $answer, string $reason ): void {
		$this->fal();
		$this->store( '' ); // The key that is masked is not in this connection.
		$this->answer = $answer;
		$row          = $this->check();
		$this->assertSame( Status::ERROR, $row['state'] );
		$this->assertStringContainsString( $reason, $row['error'] );
	}

	public function test_without_a_key_or_provider_nothing_is_asked(): void {
		$this->store( '' );
		$this->assertSame( Status::NOT_CONFIGURED, $this->check()['state'] );
		$this->store( self::OWN, 'gone' );
		$this->assertSame( Status::NOT_CONFIGURED, $this->check()['state'] );
		$this->assertSame( array(), $this->requests );
	}

	public function test_a_driver_without_a_check_says_so(): void {
		add_filter( 'anh_avatar_drivers', static fn( array $drivers ): array => array( ...$drivers, new MockAvatarDriver() ) );
		$this->store( self::OWN, 'mock' );
		$row = $this->check();
		$this->assertSame( Status::UNCHECKED, $row['state'] );
		$this->assertSame( 'This provider offers no check.', $row['detail'] );
		$this->assertSame( array(), $this->requests );
	}
}

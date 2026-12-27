<?php
/**
 * YouTube driver against a double of the service.
 *
 * @package Autonewshost
 */

use Autonewshost\Disclosure\Label;
use Autonewshost\Social\Core\Credentials;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;
use Autonewshost\Social\Drivers\YouTube;

require_once __DIR__ . '/HttpDouble.php';

/**
 * Resumable upload, quota, disclosure.
 */
class YouTubeTest extends WP_UnitTestCase {

	private const SESSION = 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=abc';

	private HttpDouble $http;

	private YouTube $driver;

	public function set_up(): void {
		parent::set_up();
		$this->http   = new HttpDouble();
		$this->driver = new YouTube( 4 );
		delete_transient( 'anh_social_quota_youtube' );
	}

	private function credentials(): Credentials {
		return new Credentials(
			array(
				'client_id'     => 'client',
				'client_secret' => 'SECRET',
				'refresh_token' => 'REFRESH',
			),
			array( 'client_secret', 'refresh_token' )
		);
	}

	private function message( string $mime = 'video/mp4', ?string $text = null ): Message {
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$path  = wp_tempnam( 'anh.mp4' );
		file_put_contents( $path, '0123456789' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
		return new Message( $text ?? $label['description'], 'Die <Nachrichten>', '', $path, $mime, $label, 7 );
	}

	/**
	 * Token and upload session.
	 */
	private function opened(): void {
		$this->http->reply( 200, array( 'access_token' => 'ACCESS' ) )->reply( 200, array(), array( 'location' => self::SESSION ) );
	}

	/**
	 * Values of one header of the upload requests.
	 *
	 * @return string[]
	 */
	private function ranges(): array {
		return array_map( static fn( array $r ): string => $r['headers']['Content-Range'], array_slice( $this->http->requests, 2 ) );
	}

	public function test_uploads_in_pieces_as_private_synthetic_media(): void {
		$this->opened();
		$this->http->reply( 308, array(), array( 'range' => 'bytes=0-3' ) )->reply( 308, array(), array( 'range' => 'bytes=0-7' ) )->reply( 201, array( 'id' => 'vid_1' ) );

		$result = $this->driver->publish( $this->message(), $this->credentials() );

		$this->assertTrue( $result->is_ok() );
		$this->assertSame( 'vid_1', $result->remote_id );
		$this->assertSame( 'https://www.youtube.com/watch?v=vid_1', $result->url );
		$meta = json_decode( $this->http->requests[1]['body'], true );
		$this->assertSame( 'private', $meta['status']['privacyStatus'] );
		$this->assertTrue( $meta['status']['containsSyntheticMedia'] );
		$this->assertSame( 'Die Nachrichten', $meta['snippet']['title'] );
		$this->assertSame( array( 'bytes 0-3/10', 'bytes 4-7/10', 'bytes 8-9/10' ), $this->ranges() );
		$this->assertSame( '89', $this->http->requests[4]['body'] );
	}

	public function test_resumes_after_an_interruption(): void {
		$this->opened();
		$this->http->reply( 503 )->reply( 308, array(), array( 'range' => 'bytes=0-3' ) )->reply( 308, array(), array( 'range' => 'bytes=0-7' ) )->reply( 200, array( 'id' => 'vid_2' ) );

		$this->assertTrue( $this->driver->publish( $this->message(), $this->credentials() )->is_ok() );
		$this->assertSame( array( 'bytes 0-3/10', 'bytes */10', 'bytes 4-7/10', 'bytes 8-9/10' ), $this->ranges() );
	}

	public function test_lost_answer_to_the_last_piece_is_unknown(): void {
		$this->opened();
		$this->http->reply( 308, array(), array( 'range' => 'bytes=0-3' ) )->reply( 308, array(), array( 'range' => 'bytes=0-7' ) )->timeout()->timeout()->timeout();

		$this->assertSame( Result::UNKNOWN, $this->driver->publish( $this->message(), $this->credentials() )->status );
	}

	public function test_interruption_before_the_last_piece_is_a_clean_failure(): void {
		$this->opened();
		$this->http->timeout()->timeout()->timeout();

		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message(), $this->credentials() )->status );
	}

	public function test_quota_blocks_until_it_is_renewed(): void {
		$this->http->reply( 200, array( 'access_token' => 'ACCESS' ) )->reply( 403, array( 'error' => array( 'errors' => array( array( 'reason' => 'quotaExceeded' ) ) ) ) );

		$first  = $this->driver->publish( $this->message(), $this->credentials() );
		$second = $this->driver->publish( $this->message(), $this->credentials() );

		$this->assertSame( Result::FAILED, $first->status );
		$this->assertGreaterThan( 0, $first->retry_after );
		$this->assertSame( Result::FAILED, $second->status );
		$this->assertCount( 2, $this->http->requests );
	}

	public function test_nothing_is_sent_without_disclosure_or_video(): void {
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message( text: 'Ohne Hinweis' ), $this->credentials() )->status );
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message( 'audio/mpeg' ), $this->credentials() )->status );
		$this->assertCount( 0, $this->http->requests );
	}

	public function test_foreign_upload_address_gets_no_token(): void {
		$this->http->reply( 200, array( 'access_token' => 'ACCESS' ) )->reply( 200, array(), array( 'location' => 'https://evil.example/u' ) );

		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message(), $this->credentials() )->status );
		$this->assertCount( 2, $this->http->requests );
	}

	public function test_connection_test_needs_the_upload_scope_and_delete_is_unsupported(): void {
		$this->http->reply(
			200,
			array(
				'access_token' => 'ACCESS',
				'scope'        => 'https://www.googleapis.com/auth/youtube.upload',
			)
		)->reply(
			200,
			array(
				'access_token' => 'ACCESS',
				'scope'        => 'https://www.googleapis.com/auth/youtube.readonly',
			)
		);

		$this->assertTrue( $this->driver->test( $this->credentials() )->is_ok() );
		$this->assertSame( Result::FAILED, $this->driver->test( $this->credentials() )->status );
		$this->assertSame( Result::UNSUPPORTED, $this->driver->delete( 'vid_1', $this->credentials() )->status );
	}
}

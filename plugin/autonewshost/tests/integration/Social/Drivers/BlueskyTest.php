<?php
/**
 * Bluesky driver against a double of the services.
 *
 * @package Autonewshost
 */

use Autonewshost\Disclosure\Label;
use Autonewshost\Social\Core\Credentials;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;
use Autonewshost\Social\Drivers\Bluesky;

require_once __DIR__ . '/HttpDouble.php';

/**
 * Requests, facets, media, outcomes, quota and disclosure.
 */
class BlueskyTest extends WP_UnitTestCase {

	private const DID  = 'did:plc:abc123';
	private const LINK = 'https://example.org/folge';

	private HttpDouble $http;

	private Bluesky $driver;

	public function set_up(): void {
		parent::set_up();
		$this->http   = new HttpDouble();
		$this->driver = new Bluesky( 0, 2 );
		delete_transient( 'anh_social_quota_bluesky' );
	}

	private function credentials( string $server = 'https://bsky.social/' ): Credentials {
		return new Credentials(
			array(
				'server'   => $server,
				'handle'   => '@name.bsky.social',
				'password' => 'APP-PASSWORD',
			),
			array( 'password' )
		);
	}

	private function message( string $file = '', string $mime = '', ?string $text = null ): Message {
		$label = Label::for( Label::KIND_POST, array( 'language' => 'de' ) );
		return new Message( $text ?? $label['short'] . "\n\nBrücke offen\n\n" . self::LINK . "\n\n#Salzburg", '', self::LINK, $file, $mime, $label, 7 );
	}

	private function file(): string {
		$path = wp_tempnam( 'anh.mp4' );
		file_put_contents( $path, 'video-bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
		return $path;
	}

	private function session(): HttpDouble {
		return $this->http->reply(
			200,
			array(
				'accessJwt' => 'SESSION',
				'did'       => self::DID,
				'didDoc'    => array(
					'service' => array(
						array(
							'id'              => '#atproto_pds',
							'serviceEndpoint' => 'https://pds.example',
						),
					),
				),
			)
		);
	}

	private function uri(): string {
		return 'at://' . self::DID . '/app.bsky.feed.post/3kabc';
	}

	private function body( int $request ): array {
		return json_decode( $this->http->requests[ $request ]['body'], true );
	}

	public function test_publishes_text_unchanged_with_link_and_tag_facets(): void {
		$this->session()->reply( 200, array( 'uri' => $this->uri() ) );
		$message = $this->message();
		$result  = $this->driver->publish( $message, $this->credentials() );

		$this->assertTrue( $result->is_ok() );
		$this->assertSame( $this->uri(), $result->remote_id );
		$this->assertSame( 'https://bsky.app/profile/' . self::DID . '/post/3kabc', $result->url );
		$this->assertSame( 'name.bsky.social', $this->body( 0 )['identifier'] );
		$this->assertSame( 'https://bsky.social/xrpc/com.atproto.repo.createRecord', $this->http->requests[1]['url'] );
		$this->assertSame( 'Bearer SESSION', $this->http->requests[1]['headers']['Authorization'] );
		$record = $this->body( 1 )['record'];
		$this->assertSame( $message->text, $record['text'] );
		$this->assertSame( array( 'de' ), $record['langs'] );
		$link = $record['facets'][0]['index'];
		$this->assertSame( self::LINK, substr( $message->text, $link['byteStart'], $link['byteEnd'] - $link['byteStart'] ) );
		$tag = $record['facets'][1]['index'];
		$this->assertSame( '#Salzburg', substr( $message->text, $tag['byteStart'], $tag['byteEnd'] - $tag['byteStart'] ) );
		$this->assertSame( 'Salzburg', $record['facets'][1]['features'][0]['tag'] );
	}

	public function test_nothing_is_sent_without_disclosure_https_or_room(): void {
		$short = Label::for( Label::KIND_POST )['short'];
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message( text: 'Ohne Hinweis' ), $this->credentials() )->status );
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message( text: $short . str_repeat( ' x', 200 ) ), $this->credentials() )->status );
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message(), $this->credentials( 'http://bsky.social' ) )->status );
		$this->assertCount( 0, $this->http->requests );
	}

	public function test_refusal_is_failed_and_unclear_answers_are_unknown(): void {
		$this->session()->reply( 400, array( 'error' => 'InvalidRequest' ) );
		$this->session()->reply( 503 );
		$this->session()->timeout();

		$refused = $this->driver->publish( $this->message(), $this->credentials() );
		$this->assertSame( Result::FAILED, $refused->status );
		$this->assertStringContainsString( 'InvalidRequest', $refused->error );
		$this->assertSame( Result::UNKNOWN, $this->driver->publish( $this->message(), $this->credentials() )->status );
		$this->assertSame( Result::UNKNOWN, $this->driver->publish( $this->message(), $this->credentials() )->status );
	}

	public function test_rate_limit_blocks_further_requests(): void {
		$this->http->reply( 429, array( 'error' => 'RateLimitExceeded' ), array( 'ratelimit-reset' => (string) ( time() + 900 ) ) );

		$first  = $this->driver->publish( $this->message(), $this->credentials() );
		$second = $this->driver->publish( $this->message(), $this->credentials() );

		$this->assertEqualsWithDelta( 900, $first->retry_after, 5 );
		$this->assertSame( Result::FAILED, $second->status );
		$this->assertCount( 1, $this->http->requests );
	}

	public function test_video_goes_through_the_video_service(): void {
		$blob = array(
			'$type'    => 'blob',
			'ref'      => array( '$link' => 'bafy' ),
			'mimeType' => 'video/mp4',
			'size'     => 11,
		);
		$this->session()->reply( 200, array( 'token' => 'SERVICE' ) )
			->reply( 200, array( 'jobId' => 'job1', 'state' => 'JOB_STATE_CREATED' ) ) // phpcs:ignore
			->reply( 200, array( 'jobStatus' => array( 'jobId' => 'job1', 'state' => 'JOB_STATE_COMPLETED', 'blob' => $blob ) ) ) // phpcs:ignore
			->reply( 200, array( 'uri' => $this->uri() ) );

		$this->assertTrue( $this->driver->publish( $this->message( $this->file(), 'video/mp4' ), $this->credentials() )->is_ok() );

		$this->assertStringContainsString( 'aud=did%3Aweb%3Apds.example', $this->http->requests[1]['url'] );
		$this->assertStringStartsWith( 'https://video.bsky.app/xrpc/app.bsky.video.uploadVideo?', $this->http->requests[2]['url'] );
		$this->assertSame( 'Bearer SERVICE', $this->http->requests[2]['headers']['Authorization'] );
		$this->assertSame( 'video-bytes', $this->http->requests[2]['body'] );
		$embed = $this->body( 4 )['record']['embed'];
		$this->assertSame( 'app.bsky.embed.video', $embed['$type'] );
		$this->assertSame( $blob, $embed['video'] );
		$this->assertStringContainsString( 'KI', $embed['alt'] );
	}

	public function test_a_video_that_fails_or_takes_too_long_publishes_nothing(): void {
		$this->session()->reply( 200, array( 'token' => 'SERVICE' ) )
			->reply( 200, array( 'jobId' => 'job1' ) )
			->reply( 200, array( 'jobStatus' => array( 'state' => 'JOB_STATE_FAILED', 'error' => 'broken' ) ) ); // phpcs:ignore
		$failed = $this->driver->publish( $this->message( $this->file(), 'video/mp4' ), $this->credentials() );
		$this->assertSame( Result::FAILED, $failed->status );
		$this->assertCount( 4, $this->http->requests );

		$this->session()->reply( 200, array( 'token' => 'SERVICE' ) )->reply( 200, array( 'jobId' => 'job2' ) )->reply( 200 )->reply( 200 );
		$slow = $this->driver->publish( $this->message( $this->file(), 'video/mp4' ), $this->credentials() );
		$this->assertSame( Result::FAILED, $slow->status );
		$this->assertSame( 5 * MINUTE_IN_SECONDS, $slow->retry_after );
		$this->assertCount( 9, $this->http->requests );
	}

	public function test_connection_test_and_delete(): void {
		$this->session();
		$this->http->reply( 401, array( 'error' => 'AuthenticationRequired' ) );
		$this->assertTrue( $this->driver->test( $this->credentials() )->is_ok() );
		$this->assertSame( Result::FAILED, $this->driver->test( $this->credentials() )->status );

		$this->session()->reply( 200 );
		$this->assertTrue( $this->driver->delete( $this->uri(), $this->credentials() )->is_ok() );
		$this->assertSame( '3kabc', $this->body( 3 )['rkey'] );

		$this->session();
		$this->assertSame( Result::FAILED, $this->driver->delete( 'at://did:plc:other/app.bsky.feed.post/1', $this->credentials() )->status );
		$this->assertCount( 5, $this->http->requests );
	}
}

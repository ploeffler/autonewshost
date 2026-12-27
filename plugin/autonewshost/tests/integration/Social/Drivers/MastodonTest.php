<?php
/**
 * Mastodon driver against a double of the server.
 *
 * @package Autonewshost
 */

use Autonewshost\Disclosure\Label;
use Autonewshost\Social\Core\Credentials;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;
use Autonewshost\Social\Drivers\Mastodon;

require_once __DIR__ . '/HttpDouble.php';

/**
 * Requests, outcomes, quota and disclosure.
 */
class MastodonTest extends WP_UnitTestCase {

	private HttpDouble $http;

	private Mastodon $driver;

	public function set_up(): void {
		parent::set_up();
		$this->http   = new HttpDouble();
		$this->driver = new Mastodon( 0 );
		delete_transient( 'anh_social_quota_mastodon' );
	}

	private function credentials( string $server = 'https://social.example/', string $visibility = '' ): Credentials {
		return new Credentials(
			array(
				'server'     => $server,
				'token'      => 'TOKEN-4711',
				'visibility' => $visibility,
			),
			array( 'token' )
		);
	}

	private function message( string $file = '', string $mime = '', ?string $text = null, string $link = 'https://example.org/folge' ): Message {
		$label = Label::for( Label::KIND_POST, array( 'language' => 'de' ) );
		return new Message( $text ?? $label['short'] . "\n\nNachrichten\n\n" . $link, 'Titel', $link, $file, $mime, $label, 7 );
	}

	private function file(): string {
		$path = wp_tempnam( 'anh.mp4' );
		file_put_contents( $path, 'video-bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
		return $path;
	}

	public function test_publishes_text_unchanged_with_key_and_language(): void {
		$this->http->reply(
			200,
			array(
				'id'  => '109',
				'url' => 'https://social.example/@a/109',
			)
		);
		$message = $this->message();
		$result  = $this->driver->publish( $message, $this->credentials() );

		$this->assertTrue( $result->is_ok() );
		$this->assertSame( '109', $result->remote_id );
		$request = $this->http->requests[0];
		$this->assertSame( 'https://social.example/api/v1/statuses', $request['url'] );
		$this->assertSame( 'Bearer TOKEN-4711', $request['headers']['Authorization'] );
		$this->assertSame( 64, strlen( $request['headers']['Idempotency-Key'] ) );
		$body = json_decode( $request['body'], true );
		$this->assertSame( $message->text, $body['status'] );
		$this->assertSame( 'public', $body['visibility'] );
		$this->assertSame( 'de', $body['language'] );
	}

	public function test_appends_a_link_the_text_does_not_have(): void {
		$this->http->reply( 200, array( 'id' => '1' ) );
		$label = Label::for( Label::KIND_POST );
		$this->driver->publish( $this->message( text: $label['short'] ), $this->credentials() );

		$this->assertSame( $label['short'] . "\n\nhttps://example.org/folge", json_decode( $this->http->requests[0]['body'], true )['status'] );
	}

	public function test_nothing_is_sent_without_disclosure_or_https(): void {
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message( text: 'Ohne Hinweis' ), $this->credentials() )->status );
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message(), $this->credentials( 'http://social.example' ) )->status );
		$this->assertSame( Result::FAILED, $this->driver->publish( $this->message(), $this->credentials( visibility: 'direct' ) )->status );
		$this->assertCount( 0, $this->http->requests );
	}

	public function test_refusal_is_failed_and_unclear_answers_are_unknown(): void {
		$this->http->reply( 422, array( 'error' => 'Text is too long' ) )->reply( 503 )->timeout();

		$refused = $this->driver->publish( $this->message(), $this->credentials() );
		$this->assertSame( Result::FAILED, $refused->status );
		$this->assertStringContainsString( 'Text is too long', $refused->error );
		$this->assertSame( Result::UNKNOWN, $this->driver->publish( $this->message(), $this->credentials() )->status );
		$this->assertSame( Result::UNKNOWN, $this->driver->publish( $this->message(), $this->credentials() )->status );
	}

	public function test_rate_limit_blocks_further_requests(): void {
		$this->http->reply( 429, array(), array( 'x-ratelimit-reset' => gmdate( 'Y-m-d\TH:i:s\Z', time() + 900 ) ) );

		$first  = $this->driver->publish( $this->message(), $this->credentials() );
		$second = $this->driver->publish( $this->message(), $this->credentials() );

		$this->assertSame( Result::FAILED, $first->status );
		$this->assertEqualsWithDelta( 900, $first->retry_after, 5 );
		$this->assertSame( Result::FAILED, $second->status );
		$this->assertGreaterThan( 800, $second->retry_after );
		$this->assertCount( 1, $this->http->requests );
	}

	public function test_uploads_media_and_waits_for_processing(): void {
		$this->http->reply( 202, array( 'id' => 'm1' ) )->reply( 206 )->reply( 200, array( 'id' => 'm1' ) )->reply( 200, array( 'id' => '5' ) );

		$result = $this->driver->publish( $this->message( $this->file(), 'video/mp4' ), $this->credentials() );

		$this->assertTrue( $result->is_ok() );
		$this->assertStringEndsWith( '/api/v2/media', $this->http->requests[0]['url'] );
		$this->assertStringContainsString( 'video-bytes', $this->http->requests[0]['body'] );
		$this->assertSame( array( 'm1' ), json_decode( $this->http->requests[3]['body'], true )['media_ids'] );
	}

	public function test_failed_media_upload_publishes_nothing(): void {
		$this->http->timeout();

		$result = $this->driver->publish( $this->message( $this->file(), 'video/mp4' ), $this->credentials() );

		$this->assertSame( Result::FAILED, $result->status );
		$this->assertCount( 1, $this->http->requests );
	}

	public function test_connection_test_and_delete(): void {
		$this->http->reply( 200, array( 'id' => '1' ) )->reply( 401, array( 'error' => 'The access token is invalid' ) )
			->reply( 200 )->reply( 404 )->reply( 500 );

		$this->assertTrue( $this->driver->test( $this->credentials() )->is_ok() );
		$this->assertSame( Result::FAILED, $this->driver->test( $this->credentials() )->status );
		$this->assertTrue( $this->driver->delete( '109', $this->credentials() )->is_ok() );
		$this->assertTrue( $this->driver->delete( '109', $this->credentials() )->is_ok() );
		$this->assertSame( Result::FAILED, $this->driver->delete( '109', $this->credentials() )->status );
		$this->assertSame( 'DELETE', $this->http->requests[2]['method'] );
		$this->assertSame( 'https://social.example/api/v1/statuses/109?delete_media=true', $this->http->requests[2]['url'] );
	}
}

<?php
/**
 * Release, publication, withdrawal and correction of the clip of a story.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Clip\Actions;
use Autonewshost\Clip\Outlets;
use Autonewshost\Clip\Release;
use Autonewshost\Publish\Telegram\Config as TelegramConfig;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/ClipSetup.php';

/**
 * Nothing reaches a visitor or a channel without a person's release.
 */
class ReleaseTest extends RestCase {

	use ClipSetup;

	/** @var string[] Requests to services. */
	private array $sent = array();

	private int $post;

	public function set_up(): void {
		parent::set_up();
		$this->clip_newsroom();
		$this->story( self::STATEMENT . '.' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( ! str_contains( $url, 'telegram' ) && ! str_contains( $url, 'social.example' ) ) {
					return $pre;
				}
				$this->sent[] = ( $args['method'] ?? 'GET' ) . ' ' . $url;
				$body         = str_contains( $url, 'telegram' )
					? array(
						'ok'     => true,
						'result' => array( 'message_id' => 7 ),
					)
					: array(
						'id'  => '55',
						'url' => 'https://social.example/@anh/55',
					);
				return array(
					'response' => array( 'code' => 200 ),
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
				);
			},
			10,
			3
		);
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->post = $this->clip_releasable();
	}

	public function tear_down(): void {
		$this->remove_clip_files();
		parent::tear_down();
	}

	private function story( string $summary ): void {
		$source = new ArrayEventSource(
			array(
				new Event(
					1,
					title: self::STATEMENT,
					summary: $summary,
					status: 'checked',
					rating: 'multiple',
					language: 'de'
				),
			),
			array(),
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
		remove_all_filters( 'anh_event_source', 30 );
		add_filter( 'anh_event_source', static fn(): ArrayEventSource => $source, 30 );
	}

	private function correct(): void {
		$this->story( 'Die Brücke ist wieder gesperrt.' );
	}

	private function clip( string $end = '', ?array $body = null ): WP_REST_Response {
		return $this->call( null === $body ? 'GET' : 'POST', '/redaktion/{home}/meldungen/1/clip' . $end, $body );
	}

	/** @param string[] $channels */
	private function release( array $channels = array() ): WP_REST_Response {
		return $this->clip(
			'/freigeben',
			array(
				'video'    => $this->clip()->get_data()['clip']['video']['id'],
				'channels' => $channels,
			)
		);
	}

	private function visitor( string $end = 'video' ): int {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$status = $this->call( 'GET', "/meldungsclip/{home}/1/$end" )->get_status();
		wp_set_current_user( $user );
		return $status;
	}

	private function content(): string {
		$this->go_to( home_url( '/?p=' . $this->post ) );
		ob_start();
		while ( have_posts() ) {
			the_post();
			the_content();
		}
		wp_reset_postdata();
		return (string) ob_get_clean();
	}

	private function mastodon(): void {
		$driver = Channels::get( 'mastodon' );
		$this->assertTrue( Config::set_field( $driver, 'server', 'https://social.example.org' ) );
		$this->assertTrue( Config::set_field( $driver, 'token', 'secret-token' ) );
		$this->assertTrue( Config::set( 'mastodon', true, Config::MANUAL ) );
		add_filter( 'http_request_host_is_external', '__return_true' );
	}

	private function telegram(): void {
		TelegramConfig::set_token( '123456789:' . str_repeat( 'A', 30 ) );
		TelegramConfig::set_chat( '@clips' );
	}

	public function test_without_a_release_visitors_get_nothing(): void {
		$this->assertSame( 404, $this->visitor() );
		$this->assertSame( 404, $this->visitor( 'untertitel' ) );
		$this->assertStringNotContainsString( 'anh-meldungsclip', $this->content() );
		Outlets::run();
		$this->assertSame( array(), $this->sent );
	}

	public function test_a_release_puts_the_clip_into_the_post_with_disclosure_and_sources(): void {
		$response = $this->release();
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertNotEmpty( $response->get_data()['clip']['release'] );
		$this->assertSame( 200, $this->visitor() );
		$this->assertSame( 200, $this->visitor( 'untertitel' ) );
		$html = $this->content();
		$this->assertStringContainsString( "meldungsclip/{$this->ids['home']}/1/video", $html );
		$this->assertStringContainsString( 'Automatisch erstellt mit KI-Unterstützung.', $html );
		$this->assertStringContainsString( 'https://example.org/1', $html );
		$this->assertSame( array(), $this->sent );
		$this->assertSame( array(), Outlets::of( $this->ids['home'], 1 ) );
	}

	public function test_only_the_video_that_was_seen_is_released_and_only_with_the_right(): void {
		$this->assertSame(
			409,
			$this->clip( '/freigeben', array( 'video' => 'other' ) )->get_status()
		);
		self::login( 'anh_author', $this->ids['home'] );
		$this->assertSame( 403, $this->clip( '/freigeben', array( 'video' => 'x' ) )->get_status() );
		$this->assertSame( 404, $this->visitor() );
	}

	public function test_a_story_without_a_post_cannot_be_released(): void {
		wp_delete_post( $this->post, true );
		$this->assertSame( 409, $this->release()->get_status() );
	}

	public function test_a_post_that_is_not_public_shows_nothing(): void {
		wp_update_post(
			array(
				'ID'          => $this->post,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 200, $this->release()->get_status() );
		$this->assertSame( 404, $this->visitor() );
	}

	public function test_a_correction_takes_the_clip_off_the_website_and_the_channels(): void {
		$this->mastodon();
		$this->telegram();
		$response = $this->release( array( 'mastodon', 'telegram' ) );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		Outlets::run();
		$posts = Outlets::of( $this->ids['home'], 1 );
		$this->assertSame( 'published', $posts['mastodon']['state'], $posts['mastodon']['error'] );
		$this->assertSame( 'published', $posts['telegram']['state'], $posts['telegram']['error'] );
		$count = count( $this->sent );
		Outlets::run();
		$this->assertCount( $count, $this->sent );

		$this->correct();
		$this->assertSame( 404, $this->visitor() );
		$this->assertStringNotContainsString( 'anh-meldungsclip', $this->content() );
		$this->assertSame( 409, $this->release()->get_status() );
		Outlets::run();
		$posts = Outlets::of( $this->ids['home'], 1 );
		$this->assertSame( 'withdrawn', $posts['mastodon']['state'], $posts['mastodon']['error'] );
		$this->assertSame( 'withdrawn', $posts['telegram']['state'], $posts['telegram']['error'] );
		$this->assertStringContainsString( 'DELETE https://social.example.org/api/v1/statuses/55', implode( "\n", $this->sent ) );
		$this->assertStringContainsString( 'deleteMessage', implode( "\n", $this->sent ) );
	}

	public function test_a_person_takes_the_clip_back(): void {
		$this->telegram();
		$this->release( array( 'telegram' ) );
		Outlets::run();
		$this->assertSame( 200, $this->clip( '/zuruecknehmen', array() )->get_status() );
		$this->assertSame( 404, $this->visitor() );
		Outlets::run();
		$this->assertSame( 'withdrawn', Outlets::of( $this->ids['home'], 1 )['telegram']['state'] );
		$this->assertSame( 409, $this->clip( '/zuruecknehmen', array() )->get_status() );
	}

	public function test_a_correction_before_sending_cancels_and_an_unclear_post_is_not_repeated(): void {
		$this->telegram();
		$this->release( array( 'telegram' ) );
		$this->correct();
		Outlets::run();
		$this->assertSame( array(), $this->sent );
		$this->assertSame( 'cancelled', Outlets::of( $this->ids['home'], 1 )['telegram']['state'] );
	}

	public function test_a_timeout_is_unknown_and_not_sent_again(): void {
		$this->telegram();
		add_filter( 'pre_http_request', static fn() => new WP_Error( 'http_request_failed', 'Timed out' ), 20 );
		$this->release( array( 'telegram' ) );
		Outlets::run();
		Outlets::run();
		$this->assertSame( 'unknown', Outlets::of( $this->ids['home'], 1 )['telegram']['state'] );
		$this->assertSame( 409, $this->release( array( 'telegram' ) )->get_status() );
	}

	public function test_a_channel_that_is_not_set_up_is_refused(): void {
		$this->assertSame( array(), Outlets::available( $this->ids['home'] ) );
		$this->assertSame( 400, $this->release( array( 'mastodon' ) )->get_status() );
		$this->assertSame( 404, $this->visitor() );
		$this->assertNotNull( Actions::create() );
		$this->assertTrue( Release::post_of( 1 ) > 0 );
	}
}

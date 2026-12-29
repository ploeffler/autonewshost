<?php
/**
 * New check, details of the check and image of a story in the workspace.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Check\CheckStage;
use Autonewshost\Newsdesk\Check\Independence;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Publish\Rights;

require_once __DIR__ . '/RestCase.php';
require_once __DIR__ . '/CheckAi.php';

/**
 * Rights of the routes are covered by RouteRightsTest.
 */
final class MeldungenPruefungTest extends RestCase {

	use CheckAi;

	private const CHECK = '/meldungen/{story}/pruefung';
	private const IMAGE = '/meldungen/{story}/bild';

	/**
	 * Sends a request and compares the status.
	 *
	 * @param int                      $status Status.
	 * @param string                   $method Method.
	 * @param string                   $path   Path.
	 * @param array<string,mixed>|null $body   Body.
	 * @return array<string,mixed>
	 */
	private function expect( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$text     = (string) wp_json_encode( $response->get_data() );
		$this->assertSame( $status, $response->get_status(), $text );
		foreach ( array( 'geheimer-schluessel-123', 'secret-model', 'Secret connection' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
		}
		return $response->get_data();
	}

	private function story(): object {
		return Store::event( $this->ids['story'] );
	}

	/**
	 * Replaces the stored details of the last check.
	 *
	 * @param array<string,mixed> $details Details.
	 */
	private function details( array $details ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'checks' ), array( 'details' => wp_json_encode( $details ) ), array( 'event_id' => $this->ids['story'] ) );
	}

	public function test_a_new_check_changes_the_rating_and_the_post(): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'events' ), array( 'post_id' => 0 ), array( 'id' => $this->ids['story'] ) );
		update_option( Publisher::THRESHOLD_OPTION, 1 );
		Publisher::publish_event( $this->ids['story'] );
		$post = (int) $this->story()->post_id;
		wp_publish_post( $post );
		$this->connect_ai();
		self::login( 'anh_script_editor', $this->ids['home'] );
		$this->assertSame( 'multiple', $this->expect( 200, 'GET', '/meldungen/{story}' )['rating'] );

		$story = $this->expect( 200, 'POST', self::CHECK );
		$this->assertGreaterThan( 0, $this->asked );
		$this->assertSame( array( 'checked', 'single', 'New headline about the bridge' ), array( $story['status'], $story['rating'], $story['title'] ) );
		$this->assertSame( array( 'The bridge is open to all traffic.' ), array_column( $story['claims'], 'text' ) );
		$this->assertSame( $post, $story['post']['id'] );
		$this->assertSame( 'publish', get_post_status( $post ) );
		$this->assertStringContainsString( 'The bridge is open to all traffic.', get_post( $post )->post_content );
		$this->assertSame( 'Only a bridge', $this->expect( 200, 'GET', self::CHECK )['image']['reason'] );
		$this->assertFalse( CheckStage::running( $this->ids['story'] ) );
	}

	/**
	 * Checks are refused, nobody asks the AI and the story stays as it was.
	 *
	 * @param string $state Value of `checking`.
	 */
	private function assert_refused( string $state ): void {
		$before = $this->story();
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertSame( $state, $this->expect( 200, 'GET', '/meldungen/{story}' )['checking'] );
		$this->expect( 409, 'POST', self::CHECK );
		$this->assertSame( 0, $this->asked );
		$this->assertEquals( $before, $this->story() );
	}

	public function test_no_check_without_a_connection(): void {
		$this->assert_refused( 'waiting' );
	}

	public function test_no_check_without_a_limit(): void {
		$this->connect_ai( null );
		$this->assert_refused( 'waiting' );
	}

	public function test_no_check_above_the_limit_of_the_connection(): void {
		$this->connect_ai( 1 );
		Autonewshost\Newsdesk\Connections\Usage::record( Autonewshost\Newsdesk\AI\Registry::active_connection(), 0.0 );
		$this->assert_refused( 'waiting' );
	}

	public function test_no_check_above_the_limit_of_the_day(): void {
		global $wpdb;
		$this->connect_ai();
		update_option( 'anh_nd_check_daily_limit', 1 );
		$wpdb->update( Schema::table( 'checks' ), array( 'started_at' => time() - 60 ), array( 'event_id' => $this->ids['story'] ) );
		$this->assert_refused( 'waiting' );
	}

	public function test_no_second_check_at_the_same_time(): void {
		$this->connect_ai();
		update_option( 'anh_nd_check_' . $this->ids['story'] . '.lock', time() );
		$this->assert_refused( 'running' );
	}

	public function test_a_failed_check_changes_nothing_and_names_no_connection(): void {
		$this->connect_ai();
		$this->broken = true;
		$before       = $this->story();
		self::login( 'anh_editor', $this->ids['home'] );
		$this->expect( 503, 'POST', self::CHECK );
		$this->assertSame( array( $before->rating, $before->check_id ), array( $this->story()->rating, $this->story()->check_id ) );
		$this->assertFalse( CheckStage::running( $this->ids['story'] ) );
	}

	public function test_a_check_with_a_wrong_quote_holds_the_story(): void {
		$this->connect_ai();
		$this->quote = 'These words are in no report';
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertSame( 'held', $this->expect( 200, 'POST', self::CHECK )['status'] );
	}

	public function test_a_section_can_leave_checks_to_a_group(): void {
		$this->connect_ai();
		update_option( Rights::OPTION, array( 'Politik' => array( 'check' => array( 'anh_editor_in_chief' ) ) ) );
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertFalse( $this->expect( 200, 'GET', '/meldungen/{story}' )['can']['check'] );
		$this->expect( 403, 'POST', self::CHECK );
		$this->assertSame( 0, $this->asked );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->expect( 200, 'POST', self::CHECK );
	}

	public function test_details_hide_connections_limits_and_secrets(): void {
		$this->connect_ai();
		$this->details(
			array(
				'coverage' => array(
					'owners'    => array( 'Owner' ),
					'countries' => array( 'AT' ),
				),
				'tools'    => array(
					'error' => 'Secret connection: Limit reached',
					'hints' => array( 'https://user:pa55word@example.org/a?access_token=t0ken-value&b=1' ),
					'calls' => array(
						array(
							'tool'    => 'search',
							'server'  => 'Secret connection',
							'input'   => wp_json_encode(
								array(
									'url'     => 'https://user:pa55word@example.org/',
									'api_key' => 'pl4in"key',
								)
							),
							'ok'      => true,
							'excerpt' => 'Found geheimer-schluessel-123',
						),
						array(
							'tool'    => 'fetch',
							'server'  => 'Secret connection',
							'input'   => '{}',
							'ok'      => false,
							'excerpt' => 'daily limit',
						),
					),
				),
			)
		);
		update_post_meta(
			$this->ids['post'],
			Images::DECISION_META,
			array(
				'order'   => array( 'source' ),
				'chosen'  => 'default',
				'reasons' => array(
					'source' => 'no approved source image',
					'ai'     => 'no image connection with key and limit left',
				),
				'prompt'  => 'A bridge',
			)
		);
		self::login( 'anh_observer', $this->ids['home'] );
		$details = $this->expect( 200, 'GET', self::CHECK );
		$text    = (string) wp_json_encode( $details );
		foreach ( array( 'pa55word', 't0ken-value', 'pl4in', '"key', 'imit' ) as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $text );
		}
		$this->assertSame( array( array( 'Owner' ), array( 'AT' ), true ), array( $details['owners'], $details['countries'], $details['tools']['failed'] ) );
		$this->assertSame( array( array( 'search', true, 'Found ***' ), array( 'fetch', false, '' ) ), array_map( static fn( array $call ): array => array( $call['tool'], $call['ok'], $call['result'] ), $details['tools']['calls'] ) );
		$this->assertSame( array( 'no approved source image', 'was not possible' ), array( $details['image']['stages'][0]['status'], array_column( $details['image']['stages'], 'status', 'name' )['AI image'] ) );
		$this->assertSame( 'A bridge', $details['image']['prompt'] );
		$this->assertSame( '', $details['errors_url'] );
		self::login( 'administrator' );
		$details = $this->expect( 200, 'GET', self::CHECK );
		$this->assertStringContainsString( 'section=runs&event=' . $this->ids['story'], $details['errors_url'] );
		$this->assertStringNotContainsString( 'imit', (string) wp_json_encode( $details ) );
	}

	public function test_similarity_is_shown_only_when_switched_on(): void {
		global $wpdb;
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertNull( $this->expect( 200, 'GET', self::CHECK )['similarity'] );
		update_option( Independence::OPTION_DEBUG, true );
		$this->assertSame( array(), $this->expect( 200, 'GET', self::CHECK )['similarity'] );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d', Schema::table( 'articles' ), $this->ids['story'] ), ARRAY_A );
		unset( $row['id'] );
		$wpdb->insert( Schema::table( 'articles' ), array( 'uid' => 'second', 'publisher' => 'Second', 'url' => 'https://geheim.example.org/2' ) + $row ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$pairs = $this->expect( 200, 'GET', self::CHECK )['similarity'];
		$this->assertSame( array( 'Geheim Paper', 'Second' ), array( $pairs[0]['a'], $pairs[0]['b'] ) );
	}

	/**
	 * Gives the story an approved image of its source, which the download then delivers.
	 */
	private function source_image(): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'articles' ), array( 'image_url' => 'https://93.184.215.14/bridge-photo.png' ), array( 'event_id' => $this->ids['story'] ) );
		update_post_meta( $this->ids['source'], Images::RIGHTS_META, 'approved' );
		add_filter(
			'pre_http_request',
			static function ( $response, $args, $url ) {
				if ( ! str_contains( $url, 'bridge-photo.png' ) ) {
					return $response;
				}
				imagepng( imagecreatetruecolor( 1200, 675 ), $args['filename'] );
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => $args['filename'],
				);
			},
			20,
			3
		);
	}

	public function test_an_image_is_found_once(): void {
		$this->source_image();
		self::login( 'anh_producer', $this->ids['home'] );
		$state = $this->expect( 200, 'GET', self::IMAGE );
		$this->assertSame( array( 'Source image', true ), array( $state['next'], $state['create'] ), (string) wp_json_encode( $state ) );
		$this->assertContains( 'AI images are not possible at the moment.', array_column( $state['reasons'], 'text' ) );

		$post = $this->expect( 200, 'POST', self::IMAGE )['post'];
		$this->assertTrue( $post['image_own'] );
		$this->assertNotSame( '', $post['image_url'] );
		$this->expect( 409, 'POST', self::IMAGE );
	}

	public function test_a_new_try_waits_unless_the_pause_is_overruled(): void {
		$this->source_image();
		update_post_meta( $this->ids['post'], '_anh_nd_image_tried', time() - 60 );
		self::login( 'anh_producer', $this->ids['home'] );
		$state = $this->expect( 200, 'GET', self::IMAGE );
		$this->assertSame( array( false, true ), array( $state['create'], $state['overrule'] ) );
		$this->expect( 409, 'POST', self::IMAGE );
		$this->assertTrue( $this->expect( 200, 'POST', self::IMAGE, array( 'overrule' => true ) )['post']['image_own'] );
	}

	public function test_a_try_without_a_result_keeps_the_default_image(): void {
		self::login( 'anh_producer', $this->ids['home'] );
		$state = $this->expect( 200, 'GET', self::IMAGE );
		$this->assertSame( array( '', false, false ), array( $state['next'], $state['create'], $state['overrule'] ) );
		$this->assertNotEmpty( $state['reasons'] );
		$post = $this->expect( 200, 'POST', self::IMAGE )['post'];
		$this->assertFalse( $post['image_own'] );
	}

	public function test_no_image_without_a_post_or_against_the_settings(): void {
		update_option( Images::MODE_OPTION, 'none' );
		self::login( 'anh_producer', $this->ids['home'] );
		$this->assertCount( 1, $this->expect( 200, 'GET', self::IMAGE )['reasons'] );
		$this->expect( 409, 'POST', self::IMAGE );
		wp_delete_post( $this->ids['post'], true );
		$this->expect( 409, 'GET', self::IMAGE );
	}
}

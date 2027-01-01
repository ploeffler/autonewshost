<?php
/**
 * What the area "Meldungen" of the workspace shows about a story and a focus topic.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Publisher;

require_once __DIR__ . '/RestCase.php';

/**
 * Rights and changes are covered by RouteRightsTest and RestBehaviourTest.
 */
final class MeldungenTest extends RestCase {

	/**
	 * Sends a request that has to work.
	 *
	 * @param string                   $method Method.
	 * @param string                   $path   Path.
	 * @param array<string,mixed>|null $body   Body.
	 * @return array<string,mixed>
	 */
	private function ok( string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Lets the newsdesk write the post of the story and publishes it.
	 */
	private function published(): int {
		global $wpdb;
		$wpdb->update( Schema::table( 'events' ), array( 'post_id' => 0 ), array( 'id' => $this->ids['story'] ) );
		update_option( Publisher::THRESHOLD_OPTION, 1 );
		Publisher::publish_event( $this->ids['story'] );
		$post = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE id = %d', Schema::table( 'events' ), $this->ids['story'] ) );
		wp_publish_post( $post );
		return $post;
	}

	public function test_the_post_can_be_read_before_its_release(): void {
		wp_update_post(
			array(
				'ID'           => $this->ids['post'],
				'post_content' => "<!-- wp:paragraph -->\n<p>Bridge &amp; <strong>road</strong></p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Second</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:html -->\n<div>Fact check</div>\n<!-- /wp:html -->",
			)
		);
		self::login( 'anh_approver', $this->ids['home'] );
		$post = $this->ok( 'GET', '/meldungen/{story}' )['post'];
		$this->assertSame( array( 'pending', false, array( 'Bridge & road', 'Second' ) ), array( $post['status'], $post['edited'], $post['text'] ) );
	}

	public function test_a_post_edited_by_hand_is_named(): void {
		$post = $this->published();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertFalse( $this->ok( 'GET', '/meldungen/{story}' )['post']['edited'] );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => 'By hand',
			)
		);
		$hidden = $this->ok(
			'POST',
			'/meldungen/{story}/aussagen/{key}',
			array(
				'action' => 'hide',
				'reason' => 'Not true',
			)
		);
		$this->assertTrue( $hidden['post']['edited'] );
		$this->assertSame( 'By hand', get_post( $post )->post_content );
	}

	public function test_a_story_names_its_corrections(): void {
		$user = self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$path = '/meldungen/{story}/aussagen/{key}';
		$this->ok( 'POST', $path, array( 'action' => 'falsch' ) );
		$history = $this->ok(
			'POST',
			$path,
			array(
				'action' => 'hide',
				'reason' => 'Not true',
			)
		)['history'];
		$this->assertSame( array( 'hide', 'verdict' ), array_column( $history, 'action' ) );
		$this->assertSame( array( 'Not true', self::STATEMENT, get_userdata( $user )->display_name ), array( $history[0]['reason'], $history[0]['statement'], $history[0]['person'] ) );
	}

	public function test_a_story_shows_what_the_check_found(): void {
		global $wpdb;
		self::login( 'anh_observer', $this->ids['home'] );
		$story = $this->ok( 'GET', '/meldungen/{story}' );
		$this->assertSame( array( array(), 0 ), array( $story['conflicts'], $story['coverage']['media'] ) );

		$article = $story['reports'][0]['id'];
		$wpdb->update(
			Schema::table( 'checks' ),
			array(
				'details' => wp_json_encode(
					array(
						'coverage'  => array(
							'media'   => 2,
							'secured' => 1,
							'owners'  => array( 'Owner' ),
						),
						'clusters'  => array( $article => 0 ),
						'conflicts' => array(
							array(
								'metric' => 'injured',
								'values' => array(
									array(
										'source_id' => $article,
										'value'     => '3',
									),
								),
							),
						),
					)
				),
			),
			array( 'event_id' => $this->ids['story'] )
		);
		$story = $this->ok( 'GET', '/meldungen/{story}' );
		$this->assertStringContainsString( 'Geheim Paper 3', $story['conflicts'][0] );
		$this->assertEquals(
			array(
				'media'       => 2,
				'secured'     => 1,
				'independent' => 1,
			),
			$story['coverage']
		);
	}

	public function test_the_list_names_the_statements_of_a_story(): void {
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertSame(
			array(
				array(
					'key'        => $this->ids['key'],
					'text'       => self::STATEMENT,
					'rating'     => 'multiple',
					'flags'      => array(),
					'publishers' => array( 'Geheim Paper' ),
				),
			),
			$this->listed()['claims']
		);
		// The opened story names the same outlets for its statements.
		$this->assertSame( array( 'Geheim Paper' ), $this->ok( 'GET', '/meldungen/{story}' )['claims'][0]['publishers'] );
	}

	public function test_a_hidden_statement_has_no_lamp(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->ok(
			'POST',
			'/meldungen/{story}/aussagen/{key}',
			array(
				'action' => 'hide',
				'reason' => 'Not true',
			)
		);
		$this->assertSame( array(), $this->listed()['claims'] );
	}

	/**
	 * The story of the fixtures as the list shows it.
	 *
	 * @return array<string,mixed>
	 */
	private function listed(): array {
		foreach ( $this->ok( 'GET', '/meldungen?newsroom={home}' ) as $story ) {
			if ( $this->ids['story'] === $story['id'] ) {
				return $story;
			}
		}
		$this->fail( 'The story of the fixtures is not in the list.' );
	}

	public function test_a_topic_has_a_plain_name_and_ends_with_its_period(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$topic = $this->ok(
			'POST',
			'/meldungen/schwerpunkte',
			array(
				'name'        => 'War & peace',
				'description' => 'This & that',
				'to'          => '2020-01-31',
			)
		);
		$this->assertSame( array( 'War & peace', 'This & that', 'running', false ), array( $topic['name'], $topic['description'], $topic['status'], $topic['running'] ) );
		$topic = $this->ok( 'POST', '/meldungen/schwerpunkte/' . $topic['id'], array( 'to' => '' ) );
		$this->assertTrue( $topic['running'] );
	}
}

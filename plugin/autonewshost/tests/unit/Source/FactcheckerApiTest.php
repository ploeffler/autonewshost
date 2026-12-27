<?php
/**
 * Tests for the adapter on Factchecker\Api.
 *
 * @package Autonewshost
 */

use Autonewshost\Source\Event;
use Autonewshost\Source\FactcheckerApi;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class FactcheckerApiTest extends TestCase {

	/**
	 * Arguments of the list calls.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $calls = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'get_locale' )->justReturn( 'de_AT' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * An event as the interface returns it.
	 */
	private function item( int $id, array $fields = array(), array $post = array() ): array {
		return $fields + array(
			'id'      => $id,
			'title'   => "Title {$id}",
			'rating'  => 'multiple',
			'status'  => 'checked',
			'last_at' => 1000 - $id,
			'post_id' => 10 + $id,
			'post'    => $post,
		);
	}

	/**
	 * Adapter over pages of events.
	 *
	 * @param array<int,array<int,array<string,mixed>>> $pages Items by page.
	 */
	private function api( array $pages ): FactcheckerApi {
		return new FactcheckerApi(
			function ( array $args ) use ( $pages ): array {
				$this->calls[] = $args;
				return array(
					'items' => $pages[ $args['page'] - 1 ] ?? array(),
					'pages' => count( $pages ),
				);
			},
			fn( int $id ): ?array => 5 === $id ? $this->item(
				5,
				array(
					'headline'        => '',
					'source_headline' => 'From the source',
					'breaking_active' => true,
					'claims'          => array(
						array(
							'text'              => 'It happened.',
							'flags'             => array( 'teaser_basis' ),
							'editorial_verdict' => 'falsch',
							'evidence'          => array(
								array(
									'article_id' => 8,
									'quote'      => 'quote',
									'url'        => 'https://example.org/a',
								),
							),
						),
					),
					'sources'         => array(
						array(
							'article_id' => 8,
							'publisher'  => 'A',
							'secured'    => true,
						),
						array(
							'article_id' => 9,
							'publisher'  => 'A',
						),
					),
				),
				array(
					'language'     => 'fr_FR',
					'section_path' => array( 'News', 'EU' ),
					'url'          => 'https://example.org/p',
					'modified_at'  => 2000,
				)
			) : null
		);
	}

	/**
	 * Ids of events.
	 *
	 * @param Event[] $events Events.
	 */
	private function ids( array $events ): array {
		return array_map( static fn( Event $event ): int => $event->id, $events );
	}

	public function test_maps_an_event_with_claims_and_sources(): void {
		$api   = $this->api( array() );
		$event = $api->event( 5 );

		$this->assertSame( 'From the source', $event->headline );
		$this->assertSame( array( 'News', 'EU' ), $event->section_path );
		$this->assertSame( 'fr', $event->language );
		$this->assertTrue( $event->breaking );
		$this->assertSame( array( 1, 2 ), array( $event->publisher_count, $event->article_count ) );
		$this->assertSame( 2000, $event->activity_at() );
		$this->assertSame( 'https://example.org/p', $event->url );
		$this->assertSame( 15, $api->post_for( 5 ) );
		$claim = $api->claims( 5 )[0];
		$this->assertSame( 'falsch', $claim->editorial_verdict );
		$this->assertSame( array( 'teaser_basis' ), $claim->flags );
		$this->assertSame( 8, $claim->evidence[0]['source_id'] );
		$this->assertSame( array( true, false ), array_column( array_map( 'get_object_vars', $api->sources( 5 ) ), 'secured' ) );
	}

	public function test_unknown_event(): void {
		$api = $this->api( array() );
		$this->assertNull( $api->event( 1 ) );
		$this->assertNull( $api->post_for( 1 ) );
		$this->assertSame( array(), $api->claims( 1 ) );
		$this->assertSame( array(), $api->sources( 1 ) );
	}

	public function test_passes_what_the_interface_understands(): void {
		$this->api( array() )->events_since(
			50,
			array(
				'until'    => 900,
				'ratings'  => array( 'official' ),
				'breaking' => true,
				'ressort'  => 'EU',
				'language' => 'de',
			)
		);

		$this->assertEquals(
			array(
				'changed_since' => 50,
				'until'         => 900,
				'rating'        => 'official',
				'breaking'      => true,
				'per_page'      => 100,
				'page'          => 1,
			),
			$this->calls[0]
		);
	}

	public function test_filters_again_and_reads_pages_only_as_far_as_needed(): void {
		$api    = $this->api(
			array(
				array( $this->item( 1 ), $this->item( 2, array( 'rating' => 'single' ) ) ),
				array( $this->item( 3 ), $this->item( 4, array( 'last_at' => 9999 ) ) ),
				array( $this->item( 6 ) ),
			)
		);
		$filter = array(
			'min_rating' => 'multiple',
			'until'      => 1000,
			'language'   => 'de',
			'limit'      => 2,
		);

		$this->assertSame( array( 1, 3 ), $this->ids( $api->events_since( 0, $filter ) ) );
		$this->assertCount( 2, $this->calls );
		$this->assertSame( array( 6 ), $this->ids( $api->events_since( 0, array( 'offset' => 2 ) + $filter ) ) );
		$this->assertCount( 3, $this->calls, 'Pages already read are not asked for again.' );
		$this->assertArrayNotHasKey( 'changed_since', $this->calls[0] );
	}

	public function test_unknown_minimum_asks_nothing(): void {
		$this->assertSame( array(), $this->api( array() )->events_since( 0, array( 'min_rating' => 'typo' ) ) );
		$this->assertSame( array(), $this->calls );
	}
}

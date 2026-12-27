<?php
/**
 * Reads of FactcheckerStore against tables with the Factchecker schema.
 *
 * @package Autonewshost
 */

use Autonewshost\Source\Event;
use Autonewshost\Source\FactcheckerStore;

/**
 * Fixtures mirror the columns of Factchecker\Data\Schema (version 13) that the adapter reads.
 * The test suite turns CREATE TABLE into temporary tables.
 */
class FactcheckerStoreTest extends WP_UnitTestCase {

	/**
	 * Current time of the fixtures.
	 *
	 * @var int
	 */
	private int $now;

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		$this->now = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- fixtures.
		$wpdb->query(
			"CREATE TABLE {$wpdb->prefix}fc_events (
				id bigint unsigned NOT NULL AUTO_INCREMENT, headline text NOT NULL, title text NOT NULL,
				first_at int unsigned NOT NULL DEFAULT 0, last_at int unsigned NOT NULL DEFAULT 0,
				article_count int unsigned NOT NULL DEFAULT 0, publisher_count int unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'new', post_id bigint unsigned NOT NULL DEFAULT 0,
				updated_at int unsigned NOT NULL DEFAULT 0, rating varchar(20) NOT NULL DEFAULT '',
				summary text NOT NULL, checked_at int unsigned NOT NULL DEFAULT 0,
				breaking_at int unsigned NOT NULL DEFAULT 0, breaking_reason varchar(20) NOT NULL DEFAULT '',
				PRIMARY KEY (id)
			)"
		);
		$wpdb->query(
			"CREATE TABLE {$wpdb->prefix}fc_articles (
				id bigint unsigned NOT NULL AUTO_INCREMENT, source_id bigint unsigned NOT NULL DEFAULT 0,
				publisher varchar(190) NOT NULL DEFAULT '', url text NOT NULL, title text NOT NULL, text mediumtext NOT NULL,
				text_origin varchar(20) NOT NULL DEFAULT 'rss', published_at int unsigned NOT NULL DEFAULT 0,
				first_seen_at int unsigned NOT NULL DEFAULT 0, event_id bigint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (id)
			)"
		);
		// phpcs:enable
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$wpdb->prefix}fc_events, {$wpdb->prefix}fc_articles" ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	/**
	 * Inserts an event.
	 *
	 * @param array<string,mixed> $row Columns that differ from the default.
	 */
	private function event( array $row ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'fc_events',
			$row + array(
				'headline'      => 'Headline',
				'title'         => '',
				'summary'       => '',
				'article_count' => 2,
				'last_at'       => $this->now - 100,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * A post with meta.
	 *
	 * @param array<string,string> $meta   Meta.
	 * @param string               $status Post status.
	 */
	private function post_with( array $meta, string $status = 'publish' ): int {
		$id = self::factory()->post->create( array( 'post_status' => $status ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return $id;
	}

	/**
	 * Ids found with a filter.
	 *
	 * @param array<string,mixed> $filter Filter.
	 * @return int[]
	 */
	private function ids( array $filter, int $since = 0 ): array {
		return array_map( static fn( Event $event ): int => $event->id, ( new FactcheckerStore() )->events_since( $since, $filter ) );
	}

	public function test_reads_an_event_with_its_published_post(): void {
		$post = $this->post_with( array( '_fc_section_path' => 'News > Politik' ) );
		$id   = $this->event(
			array(
				'title'   => 'Checked title',
				'rating'  => 'multiple',
				'status'  => 'checked',
				'post_id' => $post,
			)
		);

		$event = ( new FactcheckerStore() )->event( $id );

		$this->assertSame( 'Checked title', $event->heading() );
		$this->assertSame( $post, $event->post_id );
		$this->assertSame( array( 'News', 'Politik' ), $event->section_path );
		$this->assertSame( 'en', $event->language );
		$this->assertFalse( $event->breaking );
		$this->assertSame( $post, ( new FactcheckerStore() )->post_for( $id ) );
		$this->assertNull( ( new FactcheckerStore() )->event( $id + 100 ) );
	}

	public function test_a_draft_is_not_a_post_of_the_event(): void {
		$id = $this->event( array( 'post_id' => $this->post_with( array(), 'draft' ) ) );
		$this->assertNull( ( new FactcheckerStore() )->post_for( $id ) );
		$this->assertSame( array(), $this->ids( array( 'with_post' => true ) ) );
	}

	public function test_filters(): void {
		$politics = $this->event(
			array(
				'rating'  => 'multiple',
				'last_at' => $this->now - 300,
				'post_id' => $this->post_with( array( '_fc_section_path' => 'News > Politik > EU' ) ),
			)
		);
		$french   = $this->event(
			array(
				'rating'  => 'official',
				'last_at' => $this->now - 200,
				'post_id' => $this->post_with(
					array(
						'_fc_lang'         => 'fr_FR',
						'_fc_section_path' => 'Politik-Extra',
					)
				),
			)
		);
		$breaking = $this->event(
			array(
				'rating'      => 'contradictory',
				'last_at'     => $this->now - 100,
				'breaking_at' => $this->now - 100,
			)
		);
		$this->event( array( 'article_count' => 0 ) ); // Emptied by a merge.

		$this->assertSame( array( $breaking, $french, $politics ), $this->ids( array() ) );
		$this->assertSame( array( $breaking, $french ), $this->ids( array(), $this->now - 200 ) );
		$this->assertSame( array( $french, $politics ), $this->ids( array( 'until' => $this->now - 200 ) ) );
		$this->assertSame( array( $french, $politics ), $this->ids( array( 'min_rating' => 'multiple' ) ) );
		$this->assertSame( array(), $this->ids( array( 'min_rating' => 'typo' ) ) );
		$this->assertSame( array( $politics ), $this->ids( array( 'ressort' => 'Politik' ) ) );
		$this->assertSame( array( $politics ), $this->ids( array( 'ressort' => 'EU' ) ) );
		$this->assertSame( array(), $this->ids( array( 'ressort' => '%' ) ) );
		$this->assertSame( array( $french ), $this->ids( array( 'language' => 'fr' ) ) );
		$this->assertSame( array( $breaking, $politics ), $this->ids( array( 'language' => 'en' ) ) );
		$this->assertSame( array( $breaking ), $this->ids( array( 'breaking' => true ) ) );
		$this->assertSame( array( $french, $politics ), $this->ids( array( 'breaking' => false ) ) );
		$this->assertSame(
			array( $french ),
			$this->ids(
				array(
					'limit'  => 1,
					'offset' => 1,
				)
			)
		);
	}

	public function test_sources_with_medium_data_and_defaults(): void {
		global $wpdb;
		$source = self::factory()->post->create();
		update_post_meta( $source, 'fc_country', 'AT' );
		update_post_meta( $source, 'fc_reliability', 'secured' );
		foreach ( array( array( $source, 2 ), array( 0, 1 ) ) as list( $source_id, $seen ) ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'fc_articles',
				array(
					'source_id'     => $source_id,
					'publisher'     => 'Medium ' . $seen,
					'url'           => 'https://example.org/' . $seen,
					'title'         => 'Report',
					'text'          => '',
					'first_seen_at' => $seen,
					'event_id'      => 5,
				)
			);
		}

		$refs = ( new FactcheckerStore() )->sources( 5 );

		$this->assertSame( array( 'Medium 1', 'Medium 2' ), array( $refs[0]->publisher, $refs[1]->publisher ) );
		$this->assertSame( array( '', false, 'de' ), array( $refs[0]->country, $refs[0]->secured, $refs[0]->language ) );
		$this->assertSame( array( 'AT', true ), array( $refs[1]->country, $refs[1]->secured ) );
	}

	public function test_claims_are_mapped_and_missing_fields_get_defaults(): void {
		$reader = static fn( array $ids ): array => array(
			$ids[0] => array(
				(object) array(
					'id'       => '4',
					'claim'    => 'Something happened.',
					'flags'    => 'teaser_basis,contradicts_secured',
					'evidence' => array(
						(object) array(
							'article_id' => '8',
							'stance'     => 'stuetzt',
							'quote'      => 'It happened.',
						),
					),
				),
			),
		);

		$claims = ( new FactcheckerStore( $reader ) )->claims( 3 );

		$this->assertSame( 'Something happened.', $claims[0]->text );
		$this->assertSame( '', $claims[0]->rating );
		$this->assertSame( array( 'teaser_basis', 'contradicts_secured' ), $claims[0]->flags );
		$this->assertSame( 8, $claims[0]->evidence[0]['source_id'] );
		$this->assertSame( array(), ( new FactcheckerStore() )->claims( 3 ) );
	}

	public function test_reading_never_writes(): void {
		$id      = $this->event( array( 'post_id' => $this->post_with( array() ) ) );
		$queries = array();
		$spy     = static function ( string $sql ) use ( &$queries ): string {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $spy );
		$store = new FactcheckerStore();
		$store->events_since( 0 );
		$store->event( $id );
		$store->sources( $id );
		$store->post_for( $id );
		remove_filter( 'query', $spy );

		$this->assertNotEmpty( $queries );
		foreach ( $queries as $sql ) {
			$this->assertMatchesRegularExpression( '/^\s*SELECT\b/i', $sql );
		}
	}
}

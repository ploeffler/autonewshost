<?php
/**
 * Evaluations of the area "Auswertung": the same figures as on the admin pages, and nothing of
 * other newsrooms.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\Importer;
use Autonewshost\Newsdesk\Stats\Coverage;
use Autonewshost\Newsdesk\Stats\Distribution;
use Autonewshost\Newsdesk\Stats\Evaluation;
use Autonewshost\Newsdesk\Stats\Extra;
use Autonewshost\Newsdesk\Stats\Pictures;
use Autonewshost\Newsdesk\Stats\Quality;
use Autonewshost\Newsdesk\Stats\Ratings;
use Autonewshost\Newsdesk\Stats\Report;
use Autonewshost\Newsdesk\Stats\SourceQuality;
use Autonewshost\Newsdesk\Stats\Table;
use Autonewshost\Newsroom\Actor;

require_once __DIR__ . '/RestCase.php';

/**
 * Names with "Fremd" belong to the newsroom "general"; those with "Geheim" to "home".
 */
final class AuswertungTest extends RestCase {

	private const VIEWS = array( 'eilmeldungen', 'bestaetigung', 'abdeckung', 'verteilung', 'bewertungen', 'bilder', 'zuverlaessigkeit', 'quellen', 'quellen/csv', 'folgen/csv' );

	public function set_up(): void {
		parent::set_up();
		$this->ids['foreign'] = (int) Importer::create(
			array(
				'feed_url' => 'https://fremd.example.org/feed',
				'title'    => 'Fremd Paper',
				'site_url' => 'https://fremd.example.org/',
			),
			false,
			$this->ids['general']
		);
		foreach ( array(
			'source'  => array( 'AT', 'agency', 'Geheim Owner' ),
			'foreign' => array( 'DE', 'blog', 'Fremd Owner' ),
		) as $key => list( $country, $genre, $owner ) ) {
			// Set, because the test suite of WordPress 6.5 drops registered defaults after the first test.
			update_post_meta( $this->ids[ $key ], 'anh_nd_language', 'de' );
			update_post_meta( $this->ids[ $key ], 'anh_nd_country', $country );
			update_post_meta( $this->ids[ $key ], 'anh_nd_genre', $genre );
			update_post_meta( $this->ids[ $key ], 'anh_nd_owner', $owner );
		}
		// The story of the fixtures is of today, also right after midnight; the figures end yesterday.
		$GLOBALS['wpdb']->update( Schema::table( 'events' ), array_fill_keys( array( 'first_at', 'last_at', 'checked_at' ), time() ), array( 'id' => $this->ids['story'] ) );
		$day = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		Table::replace_day(
			$day,
			array(
				$this->counters( 'source', 'Politik', 'Geheim Paper', 30 ),
				$this->counters( 'source', 'Sport', 'Geheim Paper', 5 ),
				$this->counters( 'foreign', 'Politik', 'Fremd Paper', 40 ),
				$this->counters( 'foreign', 'Kultur', 'Fremd Paper', 3 ),
			),
			array( $this->ids['source'] . '|' . $this->ids['foreign'] => 10 )
		);
		SourceQuality::save(
			array(
				$this->measured( 'geheim.example.org', 25 ),
				$this->measured( 'fremd.example.org', 21 ),
			),
			array( 'min' => 20 )
		);
		$this->ids['ours']   = $this->event( 'Geheim breaking', 'source' );
		$this->ids['theirs'] = $this->event( 'Fremd breaking', 'foreign' );
		$this->ids['nobody'] = $this->event( 'Niemand breaking', '' );
	}

	public function test_without_a_limit_the_figures_are_those_of_the_admin_page(): void {
		$this->administrator();
		list( $from, $to ) = Evaluation::period( 30, time() );
		$start             = (int) strtotime( $from . ' UTC' );
		$end               = (int) strtotime( $to . ' UTC' ) + DAY_IN_SECONDS;
		$stored            = Evaluation::stored( 30 );

		$breaking = $this->get( 'eilmeldungen' );
		$this->assertTrue( $breaking['site'] );
		$this->assertSame( 3, $breaking['total'] );
		$this->assertSame( array_column( Extra::breaking_events( $start, $end ), 'id' ), array_column( $breaking['events'], 'id' ) );
		$this->assertSame( array( 3, 3 ), array( $breaking['checked'], $breaking['reasons'][0]['total'] ) );

		$weak = $this->get( 'bestaetigung' );
		$this->assertSame( count( Quality::weak_event_rows( $start, $end ) ), $weak['total'] );
		$this->assertSame( 3, $weak['total'] );

		$coverage = $this->get( 'abdeckung' );
		$table    = Coverage::table( $stored );
		$this->assertSame( $table['sections'], array_column( $coverage['sections'], 'section' ) );
		$this->assertSame( array_column( $table['sources'], 'total' ), array_column( $coverage['sources'], 'total' ) );
		$this->assertSame( array( 'Fremd Paper', '', 'Geheim Paper' ), array_column( $coverage['sections'], 'only' ) );

		$attributes = array(
			$this->ids['source']  => array( 'country' => 'AT' ),
			$this->ids['foreign'] => array( 'country' => 'DE' ),
		);
		$this->assertEquals( Distribution::by_value( $stored, $attributes, 'country' ), $this->get( 'verteilung' )['values'] );

		$events  = Ratings::rows( $start, $end );
		$ratings = $this->get( 'bewertungen' );
		$this->assertSame( array_column( Ratings::by_week( $events ), 'total' ), array_column( $ratings['weeks'], 'total' ) );
		$this->assertSame( 3, array_sum( array_column( $ratings['sections'], 'total' ) ) );

		$pictures = $this->get( 'bilder' );
		$this->assertSame( Pictures::figures( Pictures::rows( $start, $end ) )['total'], $pictures['total'] );
		$this->assertSame( 3, $pictures['total'] );

		$this->assertCount( 2, $this->get( 'zuverlaessigkeit' )['sources'] );
		$this->assertEquals( Report::sort( Report::by_source( $stored ), 'articles', true ), $this->get( 'quellen?sort=articles&order=desc' )['sources'] );
	}

	public function test_a_newsroom_gets_its_own_figures_only(): void {
		$this->folder( 'Geheim papers', 'source' );
		$this->folder( 'Fremd & Co', 'foreign' );
		foreach ( array(
			'home'    => array( 'Geheim', 'Fremd', 'ours', 35 ),
			'general' => array( 'Fremd', 'Geheim', 'theirs', 43 ),
		) as $room => list( $own, $other, $event, $articles ) ) {
			self::login( 'anh_editor_in_chief', $this->ids[ $room ] );
			foreach ( self::VIEWS as $view ) {
				$json = (string) wp_json_encode( $this->get( $view ) );
				$this->assertStringNotContainsStringIgnoringCase( $other, $json, "$room $view" );
				$this->assertStringNotContainsString( 'Niemand', $json, "$room $view" );
			}
			$this->assertFalse( $this->get( 'eilmeldungen' )['site'] );
			$this->assertSame( array( $this->ids[ $event ] ), array_column( $this->get( 'eilmeldungen' )['events'], 'id' ) );
			$this->assertSame( array( $this->ids[ $event ] ), array_column( $this->get( 'bestaetigung' )['events'], 'id' ) );
			$this->assertSame( 1, $this->get( 'bewertungen' )['weeks'][0]['total'] );
			$this->assertSame( 1, $this->get( 'bilder' )['total'] );
			$this->assertSame( $articles, $this->get( 'quellen' )['volume']['articles'] );
			$this->assertSame( $articles, array_sum( array_column( $this->get( 'verteilung?by=owner' )['values'], 'articles' ) ) );
			$this->assertSame( array( $own . ' Owner' ), array_column( $this->get( 'verteilung?by=owner' )['values'], 'value' ) );
			$this->assertStringContainsString( $own . ' Paper', $this->get( 'quellen/csv' )['csv'] );
			$this->assertSame( array( strtolower( $own ) . '.example.org' ), array_column( $this->get( 'zuverlaessigkeit' )['sources'], 'source' ) );
		}
		// The choice of an administrator limits in the same way.
		$this->administrator();
		$this->assertSame( array( $this->ids['ours'] ), array_column( $this->get( 'eilmeldungen?newsroom=' . $this->ids['home'] )['events'], 'id' ) );
	}

	public function test_an_event_of_two_newsrooms_counts_in_both_and_once_in_all(): void {
		$this->article( $this->ids['ours'], 'foreign' );
		foreach ( array( 'home' => 1, 'general' => 2 ) as $room => $count ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			self::login( 'anh_editor_in_chief', $this->ids[ $room ] );
			$this->assertSame( $count, $this->get( 'eilmeldungen' )['total'], $room );
		}
		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
		$this->assertSame( 2, $this->get( 'eilmeldungen' )['total'] );
	}

	public function test_the_newsroom_is_chosen_before_the_limit_of_the_query(): void {
		list( $from, $to ) = Evaluation::period( 30, time() );
		$start             = (int) strtotime( $from . ' UTC' );
		$end               = (int) strtotime( $to . ' UTC' ) + DAY_IN_SECONDS;
		$queries           = array();
		add_filter(
			'query',
			static function ( string $sql ) use ( &$queries ): string {
				$queries[] = $sql;
				return $sql;
			}
		);
		foreach ( array( array( Quality::class, 'weak_event_rows' ), array( Ratings::class, 'rows' ), array( Pictures::class, 'rows' ) ) as $rows ) {
			$queries = array();
			$this->assertCount( 1, $rows( $start, $end, array( $this->ids['home'] ) ) );
			$this->assertMatchesRegularExpression( '/newsroom_id IN \(' . $this->ids['home'] . '\).* LIMIT 5000/s', $queries[0] );
			$this->assertSame( array(), $rows( $start, $end, array() ) );
		}
	}

	public function test_filters_and_file_have_the_same_rows(): void {
		$this->administrator();
		$papers   = $this->folder( 'Geheim papers', 'source' );
		$agencies = $this->folder( 'Fremd & Co', 'foreign' );
		Folders::ensure( 'Empty' );
		$all = $this->get( 'quellen' );
		$this->assertSame(
			array(
				'section'  => array( 'Kultur', 'Politik', 'Sport' ),
				'language' => array( 'de' ),
				'country'  => array( 'AT', 'DE' ),
				'genre'    => array( 'agency', 'blog' ),
				'folder'   => array( (string) $agencies, (string) $papers ),
			),
			$all['options']
		);
		$this->assertSame(
			array(
				$agencies => 'Fremd & Co',
				$papers   => 'Geheim papers',
			),
			$all['folders']
		);
		foreach ( array(
			'section=Politik'                   => array( 'Fremd Paper', 'Geheim Paper' ),
			'section=Sport'                     => array( 'Geheim Paper' ),
			'country=DE'                        => array( 'Fremd Paper' ),
			'genre=agency'                      => array( 'Geheim Paper' ),
			'language=fr'                       => array(),
			"folder=$papers"                    => array( 'Geheim Paper' ),
			"folder=$agencies&section=Sport"    => array(),
			'folder=999999'                     => array(),
			'newsroom=' . $this->ids['general'] => array( 'Fremd Paper' ),
		) as $filter => $names ) {
			$this->assertSame( $names, array_column( $this->get( 'quellen?' . $filter )['sources'], 'name' ), $filter );
			$lines = array_slice( explode( "\n", trim( $this->get( 'quellen/csv?' . $filter )['csv'] ) ), 1 );
			$this->assertSame( $names, array_map( static fn( string $line ): string => str_getcsv( $line, ',', '"', '' )[0], $lines ), $filter );
		}
	}

	public function test_sources_of_a_domain_are_one_row(): void {
		$second = (int) Importer::create(
			array(
				'feed_url' => 'https://geheim.example.org/sport',
				'title'    => 'Geheim Sport',
				'site_url' => 'https://geheim.example.org/',
			),
			false,
			$this->ids['home']
		);
		// The same domain in another newsroom counts there only.
		update_post_meta( $this->ids['foreign'], 'anh_nd_feed_url', 'https://geheim.example.org/fremd' );
		$this->ids['second'] = $second;
		Table::replace_day(
			gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ),
			array( $this->counters( 'second', 'Sport', 'Geheim Sport', 10 ) ),
			array()
		);
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$data = $this->get( 'quellen?group=domain&sort=articles&order=asc' );
		$this->assertCount( 1, $data['sources'] );
		$row = $data['sources'][0];
		$this->assertSame( array( 'geheim.example.org', 45, 90 ), array( $row['name'], $row['articles'], $row['supports'] ) );
		$this->assertEqualsWithDelta( 75 / 90, $row['hit_rate'], 0.0001 );
		$this->assertSame( array( 'Geheim Sport', 'Geheim Paper' ), array_column( $row['sources'], 'name' ), 'Sorted like the table.' );
		$this->assertStringNotContainsStringIgnoringCase( 'Fremd', (string) wp_json_encode( $data ) );
		$this->assertCount( 3, explode( "\n", trim( $this->get( 'quellen/csv?group=domain' )['csv'] ) ), 'The file keeps one row per source.' );

		$this->administrator();
		$this->assertCount( 3, $this->get( 'quellen?group=domain' )['sources'][0]['sources'] );
	}

	public function test_files_do_not_run_formulas(): void {
		$GLOBALS['wpdb']->update( Schema::table( 'stats' ), array( 'publisher' => '=1+1' ), array( 'source_id' => $this->ids['source'] ) );
		wp_update_post(
			array(
				'ID'         => $this->ids['show'],
				'post_title' => '=2+2',
			)
		);
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertStringContainsString( "\"'=1+1\"", $this->get( 'quellen/csv' )['csv'] );
		$file = $this->get( 'folgen/csv?period=today' );
		$this->assertStringContainsString( "'=2+2", $file['csv'] );
		$this->assertStringStartsWith( 'autonewshost-episodes-today-', $file['name'] );
		$this->assertCount( 3, explode( "\r\n", $file['csv'] ), 'Head, one episode and the end.' );
	}

	public function test_one_source_with_partners_of_other_newsrooms_unnamed(): void {
		$day = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		foreach ( array( 'source' => 7200, 'foreign' => 3600 ) as $key => $ago ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$GLOBALS['wpdb']->insert(
				Schema::table( 'stat_clusters' ),
				array(
					'day'           => $day,
					'event_id'      => $this->ids['ours'],
					'article_id'    => $ago,
					'source_id'     => $this->ids[ $key ],
					'ressort'       => 'Politik',
					'published_at'  => time() - $ago,
					'first_seen_at' => time() - $ago,
				)
			);
		}
		$url = 'quellen/' . $this->ids['source'];
		$this->administrator();
		$detail = $this->get( $url );
		$this->assertSame( array( 'Geheim Paper', 35 ), array( $detail['name'], $detail['figures']['articles'] ) );
		$this->assertSame( array( $day, 35 ), array( $detail['history'][0]['day'], $detail['history'][0]['articles'] ) );
		$this->assertSame( array( 'Fremd Paper', 10 ), array( $detail['takes'][0]['name'], $detail['takes'][0]['n'] ) );
		$this->assertSame( array( $this->ids['ours'], 2 ), array( $detail['firsts'][0]['event_id'], $detail['firsts'][0]['sources'] ) );
		$this->assertEquals( 60, $detail['firsts'][0]['lag'] );
		$this->assertSame( array( 30, 90 ), $detail['comparison']['days'] );
		$this->assertSame( 35, $detail['comparison']['figures']['articles']['compare'] );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$detail = $this->get( $url );
		$this->assertSame( array( 0, '', 10 ), array( $detail['takes'][0]['source_id'], $detail['takes'][0]['name'], $detail['takes'][0]['n'] ) );
		$this->assertStringNotContainsStringIgnoringCase( 'Fremd', (string) wp_json_encode( $detail ) );
	}

	public function test_headlines_of_hidden_sections_are_left_out(): void {
		update_option( Rights::OPTION, array( 'Politik' => array( 'view' => array( 'administrator' ) ) ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$breaking = $this->get( 'eilmeldungen' );
		$this->assertSame( array( 1, array() ), array( $breaking['total'], $breaking['events'] ) );
		$this->administrator();
		$this->assertCount( 3, $this->get( 'eilmeldungen' )['events'] );
	}

	public function test_nothing_names_connections_providers_or_models(): void {
		$this->administrator();
		$this->assertArrayNotHasKey( '/autonewshost/v1/auswertung/abrufe', rest_get_server()->get_routes( 'autonewshost/v1' ) );
		$thumb = self::factory()->attachment->create();
		update_post_meta( $thumb, Autonewshost\Newsdesk\Publish\Images::META, 'ai' );
		update_post_meta( $thumb, '_anh_nd_image_provider', 'provider-x' );
		update_post_meta( $thumb, '_anh_nd_image_model', 'model-x' );
		update_post_meta( $this->ids['ours_post'], '_thumbnail_id', $thumb );
		$pictures = $this->get( 'bilder' );
		$this->assertSame( 1, array_column( $pictures['kinds'], 'posts', 'kind' )['ai'] );
		$this->assertSame( 1, $pictures['ai_unknown'] );
		$this->assertStringNotContainsString( '-x', (string) wp_json_encode( $pictures ) );
	}

	/**
	 * Counters of a source on a day; 25 of its statements were confirmed.
	 *
	 * @return array<string,mixed>
	 */
	private function counters( string $source, string $section, string $name, int $articles ): array {
		return array(
			'source_id' => $this->ids[ $source ],
			'ressort'   => $section,
			'publisher' => $name,
			'lags'      => array( 5 ),
			'articles'  => $articles,
			'supports'  => 30,
			'confirmed' => 25,
			'checked'   => 25,
			'derived'   => 20,
		) + array_fill_keys( Table::COUNTERS, 0 );
	}

	/**
	 * A row of the test set.
	 *
	 * @return array<string,mixed>
	 */
	private function measured( string $source, int $claims ): array {
		return array(
			'source'         => $source,
			'reliability'    => 'normal',
			'claims'         => $claims,
			'gedeckt'        => $claims,
			'teilweise'      => 0,
			'nicht belegbar' => 0,
			'hit_rate'       => 1.0,
			'enough'         => true,
		);
	}

	/**
	 * A checked breaking event of yesterday with a published post.
	 *
	 * @param string $headline Headline.
	 * @param string $source   Key of the source that reports, empty for none.
	 */
	private function event( string $headline, string $source ): int {
		global $wpdb;
		$at   = time() - DAY_IN_SECONDS;
		$post = self::factory()->post->create( array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $at ) ) );
		$wpdb->insert( Schema::table( 'checks' ), array( 'details' => wp_json_encode( array( 'ressort' => 'Politik' ) ) ) );
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'headline'        => $headline,
				'article_count'   => 1,
				'status'          => 'checked',
				'rating'          => 'single',
				'checked_at'      => $at,
				'breaking_at'     => $at,
				'breaking_reason' => 'severe',
				'check_id'        => $wpdb->insert_id,
				'post_id'         => $post,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( 'source' === $source ) {
			$this->ids['ours_post'] = $post;
		}
		if ( $source ) {
			$this->article( $id, $source );
		}
		return $id;
	}

	private function article( int $event, string $source ): void {
		$GLOBALS['wpdb']->insert(
			Schema::table( 'articles' ),
			array(
				'uid'       => $source . $event,
				'source_id' => $this->ids[ $source ],
				'event_id'  => $event,
			)
		);
	}

	/**
	 * Puts a source into a new folder.
	 */
	private function folder( string $name, string $source ): int {
		$id = Folders::ensure( $name );
		wp_set_object_terms( $this->ids[ $source ], array( $id ), Folders::TAXONOMY );
		return $id;
	}

	private function administrator(): void {
		self::login( 'administrator' );
		Actor::reset();
	}

	/**
	 * Answer of a route as the workspace gets it.
	 *
	 * @param string $path Path below /auswertung/.
	 * @return array<string,mixed>
	 */
	private function get( string $path ): array {
		$response = $this->call( 'GET', '/auswertung/' . $path );
		$this->assertSame( 200, $response->get_status(), $path );
		return json_decode( (string) wp_json_encode( $response->get_data() ), true );
	}
}

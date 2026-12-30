<?php
/**
 * Sections of imported sources that the website does not have, and why an episode found no story.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Status;
use Autonewshost\Coverage\Archive;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Selection\Reason;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once __DIR__ . '/RestCase.php';

/**
 * Issue #338.
 */
final class LeereSendungTest extends RestCase {

	/**
	 * Main section the website has.
	 */
	private string $known = '';

	public function set_up(): void {
		parent::set_up();
		update_option( Categories::RESSORTS_OPTION, "Politik\nKultur und Medien" );
		$this->known = 'Kultur und Medien';
		$this->assertArrayHasKey( $this->known, Categories::tree_with_fallback() );
	}

	/**
	 * @param array<string,string> $sources Address => section.
	 */
	private static function file( array $sources ): string {
		$entries = array();
		foreach ( $sources as $url => $section ) {
			$entries[] = array(
				'feed_url' => $url,
				'title'    => $url,
				'settings' => array( 'section' => $section ),
			);
		}
		return Exporter::to_json( $entries, '1.2', time() );
	}

	/**
	 * @param array<string,string> $sources Address => section.
	 * @return array<string,mixed>
	 */
	private function import( array $sources, bool $overwrite = false ): array {
		$response = $this->call(
			'POST',
			'/redaktion/quellen/import',
			array(
				'newsroom_id' => '{home}',
				'file'        => self::file( $sources ),
				'overwrite'   => $overwrite,
			)
		);
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private static function section_of( string $url ): string {
		return (string) get_post_meta( (int) Feeds::owner( $url )['source_id'], 'anh_nd_section', true );
	}

	/**
	 * Name => number of sources and stories.
	 *
	 * @return array<string,array{0:int,1:int}>
	 */
	private function used( string $newsroom = '{home}' ): array {
		$used = $this->call( 'GET', "/redaktion/quellen/auswahl?newsroom=$newsroom" )->get_data()['used_sections'];
		return array_map( static fn( array $entry ): array => array( $entry['sources'], $entry['stories'] ), array_column( $used, null, 'name' ) );
	}

	/**
	 * Checked stories with a rating and a section.
	 *
	 * @param array<int,array<string,mixed>> $stories Fields that differ, by event id.
	 */
	private static function stories( array $stories ): ArrayEventSource {
		$events  = array();
		$claims  = array();
		$sources = array();
		foreach ( $stories as $id => $fields ) {
			$title          = "Die Brücke Nummer $id ist wieder offen";
			$events[]       = new Event(
				...$fields + array(
					'id'              => $id,
					'title'           => $title,
					'summary'         => $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
					'status'          => 'checked',
					'rating'          => 'multiple',
					'last_at'         => time() - 600,
					'publisher_count' => 2,
					'section_path'    => array( 'Oberösterreich' ),
					'post_id'         => 100 + $id,
					'language'        => 'de',
				)
			);
			$quote          = array(
				'source_id' => $id,
				'stance'    => 'supports',
				'quote'     => $title,
			);
			$claims[ $id ]  = array( new Claim( $id, $id, text: $title, rating: 'multiple', evidence: array( $quote ) ) );
			$sources[ $id ] = array( new SourceRef( $id, publisher: 'Stadtblatt', url: "https://example.org/$id" ) );
		}
		return new ArrayEventSource( $events, $claims, $sources );
	}

	/**
	 * The show follows the sections of the newsroom, and a run makes an episode of it.
	 */
	private function produce( ArrayEventSource $source, int $later = 0 ): int {
		Template::save( array( 'sections' => array() ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$id = Episodes::create( $this->ids['show'], time() - 100 + $later );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $this->ids['show'] ), array( 'episode_id' => $id ) );
		( new Producer( $source, new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->run();
		return $id;
	}

	private function skip( string $reason ): void {
		$GLOBALS['wpdb']->update( Tables::table( 'episodes' ), array( 'status' => Status::SKIPPED ), array( 'id' => $this->ids['episode'] ) );
		Log::add( 'episode', $this->ids['episode'], Status::SKIPPED, Log::VIRTUAL, 0, array( 'reason' => $reason ) );
	}

	public function test_an_import_uses_known_names_and_reports_foreign_ones(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$result = $this->import(
			array(
				'https://known.example/feed'   => $this->known,
				'https://spelled.example/feed' => '  kultur  UND medien ',
				'https://foreign.example/feed' => 'Oberösterreich > Linz',
				'https://same.example/feed'    => 'Oberösterreich',
				'https://none.example/feed'    => '',
			)
		);
		$this->assertSame( array( 5, array( 'Oberösterreich' ) ), array( $result['created'], $result['sections'] ) );
		$this->assertSame(
			array( $this->known, $this->known, 'Oberösterreich > Linz', '' ),
			array_map( self::section_of( ... ), array( 'https://known.example/feed', 'https://spelled.example/feed', 'https://foreign.example/feed', 'https://none.example/feed' ) )
		);
		// Sources that stay as they are say nothing; updated ones do.
		$this->assertSame( array(), $this->import( array( 'https://known.example/feed' => 'Tirol' ) )['sections'] );
		$this->assertSame( array( 'Tirol' ), $this->import( array( 'https://known.example/feed' => 'Tirol' ), true )['sections'] );
	}

	public function test_the_profile_gets_the_sections_the_sources_really_have(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->import(
			array(
				'https://a.example/feed' => 'Oberösterreich',
				'https://b.example/feed' => 'Oberösterreich > Linz',
				'https://c.example/feed' => $this->known,
				'https://d.example/feed' => 'Tirol',
			)
		);
		update_post_meta( (int) Feeds::owner( 'https://d.example/feed' )['source_id'], 'anh_nd_active', 0 );
		wp_update_post(
			array(
				'ID'          => $this->ids['post'],
				'post_status' => 'publish',
			)
		);
		update_post_meta( $this->ids['post'], '_anh_nd_section_path', 'Oberösterreich' );
		$this->assertSame(
			array(
				'Oberösterreich' => array( 2, 1 ),
				$this->known     => array( 1, 0 ),
			),
			$this->used()
		);
		// Other sources cannot be set to it, and an old story does not count.
		$choices = $this->call( 'GET', '/redaktion/quellen/auswahl?newsroom={home}' )->get_data();
		$this->assertNotContains( 'Oberösterreich', $choices['sections'] );
		$GLOBALS['wpdb']->update( Schema::table( 'events' ), array( 'last_at' => time() - 40 * DAY_IN_SECONDS ), array( 'id' => $this->ids['story'] ) );
		$this->assertSame( array( 2, 0 ), $this->used()['Oberösterreich'] );

		// Without a newsroom there is nothing to tell, and a foreign one stays closed.
		$this->assertSame( array(), $this->call( 'GET', '/redaktion/quellen/auswahl' )->get_data()['used_sections'] );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( array(), $this->used( '{general}' ) );
		$this->assertSame( 403, $this->call( 'GET', '/redaktion/quellen/auswahl?newsroom={home}' )->get_status() );
	}

	public function test_saving_a_source_keeps_its_foreign_section(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$url = 'https://a.example/feed';
		$this->import( array( $url => 'Oberösterreich' ) );
		$this->ids['imported'] = Feeds::owner( $url )['source_id'];
		foreach ( array(
			'Oberösterreich' => 'Oberösterreich',
			'Made up'        => '',
			$this->known     => $this->known,
		) as $sent => $stored ) {
			$this->assertSame( 200, $this->call( 'POST', '/redaktion/quellen/{imported}', array( 'section' => $sent ) )->get_status() );
			$this->assertSame( $stored, self::section_of( $url ) );
		}
	}

	public function test_an_episode_comes_about_once_the_sections_are_taken_over(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->import( array( 'https://a.example/feed' => 'Oberösterreich' ) );
		$source = self::stories(
			array(
				11 => array(),
				12 => array(),
			)
		);

		$this->ids['first'] = $this->produce( $source );
		$episode            = $this->call( 'GET', '/sendungen/folgen/{first}' )->get_data();
		$this->assertSame( Status::SKIPPED, $episode['status'] );
		$this->assertSame( 'no_story', $episode['why']['cause'] );
		$this->assertSame(
			array(
				array(
					'code'  => Reason::SECTION,
					'count' => 2,
				),
			),
			$episode['why']['selection']['reasons']
		);

		$ressorts = array_merge( Repository::find( $this->ids['home'] )->ressorts, array_keys( $this->used() ) );
		$this->assertSame( 200, $this->call( 'POST', '/redaktion/{home}', array( 'ressorts' => $ressorts ) )->get_status() );
		$this->ids['second'] = $this->produce( $source, 60 );
		$episode             = $this->call( 'GET', '/sendungen/folgen/{second}' )->get_data();
		$this->assertSame( array( Status::PENDING, null ), array( $episode['status'], $episode['why'] ) );
	}

	public function test_mixed_reasons_are_counted(): void {
		$low                  = array( 'rating' => 'single' );
		$stories              = array_fill( 1, 6, $low + array( 'section_path' => array( 'Politik' ) ) ) + array_fill( 7, 5, array() );
		$stories             += array(
			12 => array(
				'post_id' => 0,
				'status'  => 'new',
				'rating'  => '',
			),
			13 => array( 'newsrooms' => array( $this->ids['general'] ) ),
		);
		$this->ids['skipped'] = $this->produce( self::stories( $stories ) );
		self::login( 'anh_observer', $this->ids['home'] );
		$expected = array(
			'cause'       => 'no_story',
			'needs'       => 1,
			'newsroom_id' => $this->ids['home'],
			'selection'   => array(
				'checked'      => 11,
				'reasons'      => array(
					array(
						'code'  => Reason::RATING,
						'count' => 6,
					),
					array(
						'code'  => Reason::SECTION,
						'count' => 5,
					),
				),
				'waiting'      => 1,
				'cut'          => 0,
				'own_sections' => false,
			),
		);
		$this->assertEquals( $expected, $this->call( 'GET', '/sendungen/folgen/{skipped}' )->get_data()['why'] );
		$today = $this->call( 'GET', '/heute' )->get_data()['episodes']['skipped'];
		$this->assertSame( array( $this->ids['skipped'] ), array_column( $today, 'id' ) );
		$this->assertEquals( $expected, $today[0]['why'] );

		self::login( 'anh_observer', $this->ids['general'] );
		$this->assertSame( array(), $this->call( 'GET', '/heute' )->get_data()['episodes']['skipped'] );
		$this->assertContains( $this->call( 'GET', '/sendungen/folgen/{skipped}' )->get_status(), array( 403, 404 ) );
	}

	public function test_an_episode_without_stored_reasons_says_so(): void {
		self::login( 'anh_observer', $this->ids['home'] );
		$path = '/sendungen/folgen/{episode}';
		$this->assertNull( $this->call( 'GET', $path )->get_data()['why'] );
		$this->skip( 'no_story' );
		$why = $this->call( 'GET', $path )->get_data()['why'];
		$this->assertSame( array( 'no_story', null ), array( $why['cause'], $why['selection'] ) );

		// Not the stories were the reason this time; what an earlier attempt found does not count.
		Archive::save( $this->ids['episode'], new Selection( array(), array( new Reason( 1, Reason::SECTION ) ) ) );
		$this->skip( 'missing: presenters' );
		$why = $this->call( 'GET', $path )->get_data()['why'];
		$this->assertSame( array( 'missing: presenters', null ), array( $why['cause'], $why['selection'] ) );
	}

	public function test_today_shows_the_last_skipped_episode_of_a_show_for_two_days(): void {
		self::login( 'anh_observer', $this->ids['home'] );
		$this->skip( 'no_story' );
		$last = Episodes::create( $this->ids['show'], time() - 60 );
		$old  = Episodes::create( $this->ids['show'], time() - 3 * DAY_IN_SECONDS );
		foreach ( array( $last, $old ) as $id ) {
			$GLOBALS['wpdb']->update( Tables::table( 'episodes' ), array( 'status' => Status::SKIPPED ), array( 'id' => $id ) );
		}
		$this->assertCount( 1, $this->call( 'GET', '/heute' )->get_data()['episodes']['skipped'] );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE %i SET planned_at = planned_at - 300000, created_at = created_at - 300000', Tables::table( 'episodes' ) ) );
		$this->assertSame( array(), $this->call( 'GET', '/heute' )->get_data()['episodes']['skipped'] );
	}

	public function test_the_setup_names_what_is_missing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$path = '/einrichtung?newsroom={home}&show={show}';
		$this->assertNull( $this->call( 'GET', $path )->get_data()['progress']['selection'] );
		add_filter(
			'anh_event_source',
			static fn(): ArrayEventSource => self::stories(
				array(
					1 => array( 'language' => 'fr' ),
					2 => array(),
					3 => array(
						'rating'       => 'unverifiable',
						'section_path' => array( 'Politik' ),
					),
				)
			),
			20
		);
		$progress = $this->call( 'GET', $path )->get_data()['progress'];
		$this->assertSame( array( 0, 3, true ), array( $progress['suitable'], $progress['selection']['checked'], $progress['selection']['own_sections'] ) );
		$this->assertEqualsCanonicalizing( array( Reason::LANGUAGE, Reason::SECTION, 'special_rating' ), array_column( $progress['selection']['reasons'], 'code' ) );
	}
}

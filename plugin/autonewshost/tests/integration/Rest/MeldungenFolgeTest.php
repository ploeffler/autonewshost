<?php
/**
 * What was in an episode, what was not, and why.
 *
 * @package Autonewshost
 */

use Autonewshost\Coverage\Archive;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Episode\Mentions;
use Autonewshost\Episode\PostType;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Sources\Importer;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Approval\Store;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Reason;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\Template;
use Autonewshost\Source\Event;

require_once __DIR__ . '/RestCase.php';

/**
 * Rights are covered by RouteRightsTest as well.
 */
final class MeldungenFolgeTest extends RestCase {

	private const PATH = '/meldungen/folgen/{episode}';

	private function add_story( string $title, int $media = 1, int $source = 0, int $age = 600 ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'headline'        => $title,
				'title'           => $title,
				'summary'         => $title,
				'first_at'        => time() - $age,
				'last_at'         => time() - $age,
				'article_count'   => $media,
				'publisher_count' => $media,
				'status'          => 'checked',
			)
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->insert(
			Schema::table( 'articles' ),
			array(
				'uid'          => 'a' . $id,
				'source_id'    => $source ? $source : $this->ids['source'],
				'title'        => $title,
				'url'          => 'https://example.org/' . $id,
				'rss_text'     => $title,
				'text'         => $title,
				'image_url'    => '',
				'categories'   => '',
				'published_at' => time() - $age,
				'event_id'     => $id,
			)
		);
		return $id;
	}

	/**
	 * @param int[]    $events  Stories the script tells.
	 * @param string   $status  Status of the episode.
	 */
	private function tell( array $events, string $status = 'approved' ): void {
		global $wpdb;
		$script = new Script(
			Script::READY,
			'de',
			false,
			array_map( static fn( int $id ): Segment => new Segment( 'story', 'Text ' . $id, $id ), $events )
		);
		Store::write( $this->ids['episode'], array( 'script' => $script->to_array() ) );
		$wpdb->update( Tables::table( 'episodes' ), array( 'status' => $status ), array( 'id' => $this->ids['episode'] ) );
	}

	/**
	 * @param int[]    $chosen  Chosen stories.
	 * @param Reason[] $skipped Omissions.
	 */
	private function select( array $chosen, array $skipped ): void {
		$items = array_map( static fn( int $id ): Item => new Item( new Event( $id ), '', 30 ), $chosen );
		do_action( 'anh_selection_made', $this->ids['episode'], new Selection( $items, $skipped ), Template::get( $this->ids['show'] ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private function overview(): array {
		$response = $this->call( 'GET', self::PATH );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * @return array<int,string> Event id => state and reason.
	 */
	private function stories( string $query = '' ): array {
		$response = $this->call( 'GET', self::PATH . '/meldungen?' . $query );
		$this->assertSame( 200, $response->get_status() );
		$list = array();
		foreach ( $response->get_data() as $story ) {
			$list[ $story['id'] ] = trim( $story['state'] . ' ' . $story['reason'] );
		}
		return $list;
	}

	public function test_states_reasons_and_numbers(): void {
		$in     = $this->add_story( 'Told', 1 );
		$long   = $this->add_story( 'Too long', 3 );
		$held   = $this->add_story( 'Held', 2 );
		$future = $this->add_story( 'New kind', 1 );
		$this->select( array( $in ), array( new Reason( $long, Reason::TOO_LONG, '90' ), new Reason( $held, Reason::HELD ), new Reason( $future, 'from_a_later_version' ) ) );
		$this->tell( array( $in ) );
		self::login( 'anh_observer', $this->ids['home'] );

		$data = $this->overview();
		$this->assertSame(
			array(
				'in'   => 1,
				'held' => 1,
				'out'  => 2,
			),
			$data['counts']
		);
		$this->assertSame( array( true, 0, 0, 'Geheim Show' ), array( $data['recorded'], $data['cut'], $data['gone'], $data['episode']['show'] ) );
		// Several outlets first, and there what was held before the rest.
		$this->assertSame(
			array(
				$held   => 'held held',
				$long   => 'out too_long',
				$in     => 'in',
				$future => 'out from_a_later_version',
			),
			$this->stories()
		);
		$this->assertSame( '90', $this->call( 'GET', self::PATH . '/meldungen?search=long' )->get_data()[0]['detail'] );
	}

	public function test_filters_search_and_pages(): void {
		$ids = array();
		foreach ( range( 1, 5 ) as $number ) {
			$ids[] = $this->add_story( 'Story 100% ' . $number, $number > 3 ? 2 : 1 );
		}
		$this->select( array( $ids[0] ), array_map( static fn( int $id ): Reason => new Reason( $id, Reason::MAX_ITEMS ), array_slice( $ids, 1 ) ) );
		$this->tell( array( $ids[0] ) );
		self::login( 'anh_observer', $this->ids['home'] );

		$this->assertSame( array( $ids[0] ), array_keys( $this->stories( 'state=in' ) ) );
		$this->assertEqualsCanonicalizing( array( $ids[3], $ids[4] ), array_keys( $this->stories( 'media=several' ) ) );
		$this->assertCount( 3, $this->stories( 'media=single' ) );
		$this->assertSame( array( $ids[2] ), array_keys( $this->stories( 'search=' . rawurlencode( '100% 3' ) ) ) );
		$this->assertSame( array(), $this->stories( 'search=' . rawurlencode( '100_' ) ) );

		$last = $this->call( 'GET', self::PATH . '/meldungen?per_page=2&page=3' );
		$this->assertCount( 1, $last->get_data() );
		$this->assertSame( array( '5', '3' ), array( $last->get_headers()['X-WP-Total'], $last->get_headers()['X-WP-TotalPages'] ) );
	}

	public function test_a_second_attempt_replaces_the_first(): void {
		$first  = $this->add_story( 'First' );
		$second = $this->add_story( 'Second' );
		$this->select( array( $first ), array( new Reason( $second, Reason::HELD ) ) );
		$this->select( array( $second ), array( new Reason( $first, Reason::RATING, 'single' ) ) );
		self::login( 'anh_observer', $this->ids['home'] );
		$this->tell( array( $first ), 'planned' );
		$this->assertEquals(
			array(
				$first  => 'out rating',
				$second => 'held in_progress',
			),
			$this->stories()
		);
		$this->tell( array( $second ) );
		$this->assertEquals(
			array(
				$first  => 'out rating',
				$second => 'in',
			),
			$this->stories()
		);
	}

	public function test_a_deleted_episode_forgets_its_reasons_and_a_rejected_one_keeps_them(): void {
		$story = $this->add_story( 'Story' );
		$this->select( array(), array( new Reason( $story, Reason::HELD ) ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( 200, $this->call( 'POST', '/sendungen/folgen/{episode}/ablehnen', array( 'hash' => '{hash}' ) )->get_status() );
		$this->assertNotNull( Archive::get( $this->ids['episode'] ) );
		$this->assertSame( 200, $this->call( 'DELETE', '/sendungen/folgen/{episode}', array( 'hash' => '{hash}' ) )->get_status() );
		$this->assertNull( Archive::get( $this->ids['episode'] ) );
		$this->assertSame( array( 0, 0, 0 ), array_values( $this->overview()['counts'] ) );
	}

	public function test_an_episode_from_before_the_update_has_no_reasons(): void {
		$in  = $this->add_story( 'Told' );
		$out = $this->add_story( 'Not told' );
		$this->add_story( 'Long before', 1, 0, 3 * DAY_IN_SECONDS );
		$this->tell( array( $in ) );
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertFalse( $this->overview()['recorded'] );
		$this->assertEquals(
			array(
				$in                 => 'in',
				$out                => 'out not_stored',
				$this->ids['story'] => 'out not_stored',
			),
			$this->stories()
		);
		// It has not looked at anything yet.
		$this->tell( array(), 'planned' );
		$this->assertSame( array(), $this->stories() );
	}

	public function test_very_many_stories_and_old_records_are_limited(): void {
		$skipped = array();
		for ( $id = 1; $id <= Archive::MAX + 30; $id++ ) {
			$skipped[] = new Reason( 1000000 + $id, Reason::BLOCKED_TERM, str_repeat( 'ä', 300 ) );
		}
		$old = Episodes::create( $this->ids['show'], time() + 99 );
		update_option( Archive::PREFIX . $old, array( 'at' => time() - ( Archive::DAYS + 1 ) * DAY_IN_SECONDS ) + array_fill_keys( array( 'chosen', 'skipped', 'cut' ), array() ), false );
		$this->select( array(), $skipped );

		$record = Archive::get( $this->ids['episode'] );
		$this->assertCount( Archive::MAX, $record['skipped'] );
		$this->assertSame( array( 30, 1000000 + Archive::MAX + 30, 100 ), array( $record['cut'], end( $record['skipped'] )[0], mb_strlen( $record['skipped'][0][2] ) ) );
		$this->assertNull( Archive::get( $old ) );

		$this->tell( array() );
		self::login( 'anh_observer', $this->ids['home'] );
		$data = $this->overview();
		$this->assertSame( array( 30, Archive::MAX ), array( $data['cut'], $data['gone'] ) );
	}

	public function test_only_stories_the_person_may_see(): void {
		$foreign = (int) Importer::create(
			array(
				'feed_url' => 'https://other.example.org/feed',
				'title'    => 'Other Paper',
				'site_url' => 'https://other.example.org/',
			),
			false,
			$this->ids['general']
		);
		$own     = $this->add_story( 'Own' );
		$other   = $this->add_story( 'Other', 1, $foreign );
		$this->select( array(), array( new Reason( $own, Reason::HELD ), new Reason( $other, Reason::NEWSROOM ), new Reason( $this->ids['story'], Reason::RATING ) ) );
		$this->tell( array() );

		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertEqualsCanonicalizing( array( $own, $this->ids['story'] ), array_keys( $this->stories() ) );
		$this->assertSame( 0, $this->overview()['gone'] );
		update_option( Rights::OPTION, array( 'Politik' => array( 'view' => array( 'anh_producer' ) ) ) );
		$this->assertSame( array( $own ), array_keys( $this->stories() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertCount( 3, $this->stories() );
	}

	public function test_a_story_names_its_published_episodes(): void {
		$video = self::factory()->attachment->create_object( 'folge.mp4', 0, array( 'post_mime_type' => 'video/mp4' ) );
		$this->tell( array( $this->ids['story'] ) );
		$page = self::factory()->post->create(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'draft',
			)
		);
		update_post_meta(
			$page,
			PostType::RECORD,
			array(
				'episode_id'  => $this->ids['episode'],
				'script_hash' => $this->ids['hash'],
				'media'       => array( 'attachment_id' => $video ),
				'stories'     => array(
					array(
						'event_id' => $this->ids['story'],
						'post_id'  => $this->ids['post'],
						'title'    => 'Story',
						'start'    => 12.5,
					),
				),
			)
		);
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'publish' ), array( 'ID' => $page ) );
		clean_post_cache( $page );
		add_post_meta( $this->ids['post'], Mentions::META, (string) $page );

		self::login( 'anh_observer', $this->ids['home'] );
		$episodes = $this->call( 'GET', '/meldungen/{story}' )->get_data()['episodes'];
		$this->assertSame( array( $this->ids['episode'], 'Geheim Show', 12.5 ), array( $episodes[0]['id'], $episodes[0]['show'], $episodes[0]['start'] ) );

		// The show has moved to a newsroom this person does not belong to.
		update_post_meta( $this->ids['show'], '_anh_newsroom_id', $this->ids['general'] );
		Template::save( array( 'newsroom_id' => $this->ids['general'] ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$this->assertSame( array(), $this->call( 'GET', '/meldungen/{story}' )->get_data()['episodes'] );
	}
}

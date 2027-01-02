<?php
/**
 * Partner newsrooms: what was agreed, what came in, and what a decision leaves behind (#635, PA-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Partner\Inbox;
use Autonewshost\Partner\Logic;
use Autonewshost\Partner\Material;
use Autonewshost\Partner\Partner;
use Autonewshost\Partner\Posts;
use Autonewshost\Partner\Repository;
use Autonewshost\Partner\Settings;

/**
 * A partner reaches a newsroom only through its own feeds, a text of a partner only through a
 * decision of a person, and a decision only as far as the newsroom agreed with the partner.
 */
class PartnerInboxTest extends WP_UnitTestCase {

	private int $newsroom = 0;
	private int $other    = 0;
	private int $source   = 0;
	private int $foreign  = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		PostTypes::register();
		SourcePostType::register();
		delete_option( Inbox::OPTION );
		Inbox::install();

		$this->newsroom = (int) Newsrooms::save_newsroom(
			array(
				'key'  => 'general',
				'name' => 'General',
			)
		);
		$this->other    = (int) Newsrooms::save_newsroom(
			array(
				'key'  => 'other',
				'name' => 'Other',
			)
		);
		$this->source   = $this->source( 'https://partner.example.org/feed', 'Partner feed', $this->newsroom );
		$this->foreign  = $this->source( 'https://fremd.example.org/feed', 'Fremder Feed', $this->other );
	}

	public function test_a_new_partner_is_only_linked(): void {
		$id      = $this->partner( Partner::USE_ACCEPT, array( 'use' => 'irgendwas' ) );
		$partner = Repository::get( $id );

		$this->assertSame( Partner::USE_LINK, $partner['use'] );
		$this->assertTrue( $partner['active'] );
		$this->assertFalse( $partner['confirms'] );
	}

	public function test_a_partner_takes_only_the_sources_of_its_newsroom(): void {
		$id = $this->partner( Partner::USE_ACCEPT );

		$result = Repository::assign_sources( $id, array( $this->foreign ) );

		$this->assertWPError( $result );
		$this->assertSame( array(), Repository::sources_of( $id ) );
	}

	public function test_a_text_of_a_partner_of_another_newsroom_stays_outside(): void {
		$id = $this->partner( Partner::USE_ACCEPT );
		Repository::assign_sources( $id, array( $this->source ) );
		$mine   = $this->article( 'https://partner.example.org/bruecke', 'Brücke gesperrt', $this->source );
		$fremde = $this->article( 'https://fremd.example.org/bruecke', 'Brücke gesperrt', $this->foreign );

		$items = Inbox::items( $this->newsroom );

		$this->assertArrayHasKey( $mine, $items );
		$this->assertArrayNotHasKey( $fremde, $items );
	}

	public function test_a_text_that_was_taken_over_becomes_a_draft_and_never_a_post(): void {
		$id = $this->partner( Partner::USE_ACCEPT );
		Repository::assign_sources( $id, array( $this->source ) );
		$article = $this->article( 'https://partner.example.org/bruecke', 'Brücke gesperrt', $this->source );

		$item = Inbox::decide( $this->newsroom, $article, 'accept', array(), 1 );

		$this->assertIsArray( $item );
		$this->assertSame( Inbox::ACCEPTED, $item['state'] );
		$post = get_post( (int) $item['post_id'] );
		$this->assertNotNull( $post );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( $id, (int) get_post_meta( $post->ID, Posts::META_PARTNER, true ) );
		$this->assertStringContainsString( 'Verein Recherche', $post->post_content );
		$this->assertStringContainsString( 'anh-partner-origin', $post->post_content );
	}

	public function test_a_partner_that_may_only_be_linked_cannot_be_taken_over(): void {
		$id = $this->partner( Partner::USE_LINK );
		Repository::assign_sources( $id, array( $this->source ) );
		$article = $this->article( 'https://partner.example.org/bruecke', 'Brücke gesperrt', $this->source );
		$before  = wp_count_posts( 'post' )->draft;

		$result = Inbox::decide( $this->newsroom, $article, 'accept', array(), 1 );

		$this->assertWPError( $result );
		$this->assertSame( 'anh_partner_use', $result->get_error_code() );
		$this->assertSame( $before, wp_count_posts( 'post' )->draft );
	}

	public function test_leaving_a_text_creates_nothing(): void {
		$id = $this->partner( Partner::USE_ACCEPT );
		Repository::assign_sources( $id, array( $this->source ) );
		$article = $this->article( 'https://partner.example.org/bruecke', 'Brücke gesperrt', $this->source );
		$before  = wp_count_posts( 'post' )->draft;

		$item = Inbox::decide( $this->newsroom, $article, 'reject', array( 'note' => 'Doppelt' ), 1 );

		$this->assertIsArray( $item );
		$this->assertSame( Inbox::REJECTED, $item['state'] );
		$this->assertSame( 0, (int) $item['post_id'] );
		$this->assertSame( $before, wp_count_posts( 'post' )->draft );
		$this->assertSame( 'Doppelt', Inbox::item( $this->newsroom, $article )['note'] );
	}

	public function test_a_partner_that_summarises_never_confirms_a_claim(): void {
		$id = $this->partner( Partner::USE_LINK );
		Repository::assign_sources( $id, array( $this->source ) );

		$this->assertTrue( Logic::weak( false, array( 'id' => $this->source ) ) );

		Repository::save( array_merge( Repository::get( $id ), array( 'confirms' => true ) ) );
		$this->assertFalse( Logic::weak( false, array( 'id' => $this->source ) ) );

		$this->assertTrue( Logic::weak( true, array( 'id' => $this->foreign ) ) );
	}

	public function test_the_block_of_a_show_tells_what_the_newsroom_took_over(): void {
		$id = $this->partner( Partner::USE_ACCEPT );
		Repository::assign_sources( $id, array( $this->source ) );
		$taken = $this->article( 'https://partner.example.org/bruecke', 'Brücke gesperrt', $this->source );
		$this->article( 'https://partner.example.org/hafen', 'Hafen offen', $this->source );
		Inbox::decide( $this->newsroom, $taken, 'accept', array(), 1 );

		$show = self::factory()->post->create(
			array(
				'post_type'   => 'anh_show',
				'post_status' => 'publish',
				'post_title'  => 'Sendung',
				'meta_input'  => array( Settings::META => array( 'partner_id' => $id ) ),
			)
		);

		$segments = ( new Material() )(
			array(
				'id'          => $show,
				'newsroom_id' => $this->newsroom,
			),
			array()
		);

		$this->assertIsArray( $segments );
		$this->assertCount( 1, $segments );
		$this->assertSame( Logic::SOURCE, $segments[0]->type );
		$this->assertStringContainsString( 'Verein Recherche', $segments[0]->text );
		$this->assertStringContainsString( 'Brücke gesperrt', $segments[0]->text );
	}

	public function test_a_show_of_another_newsroom_gets_no_block(): void {
		$id = $this->partner( Partner::USE_ACCEPT );
		Repository::assign_sources( $id, array( $this->source ) );
		$show = self::factory()->post->create(
			array(
				'post_type'   => 'anh_show',
				'post_status' => 'publish',
				'post_title'  => 'Sendung',
				'meta_input'  => array( Settings::META => array( 'partner_id' => $id ) ),
			)
		);

		$result = ( new Material() )(
			array(
				'id'          => $show,
				'newsroom_id' => $this->other,
			),
			array()
		);

		$this->assertWPError( $result );
		$this->assertSame( 'anh_partner_newsroom', $result->get_error_code() );
	}

	/**
	 * A partner of the first newsroom.
	 *
	 * @param string              $agreed What was agreed.
	 * @param array<string,mixed> $change Further fields.
	 */
	private function partner( string $agreed, array $change = array() ): int {
		return (int) Repository::save(
			array_merge(
				array(
					'newsroom_id' => $this->newsroom,
					'name'        => 'Verein Recherche',
					'site'        => 'https://partner.example.org/',
					'use'         => $agreed,
				),
				$change
			)
		);
	}

	/**
	 * A source of a newsroom.
	 *
	 * @param string $feed     Address of the feed.
	 * @param string $title    Name of the source.
	 * @param int    $newsroom Newsroom.
	 */
	private function source( string $feed, string $title, int $newsroom ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => SourcePostType::NAME,
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => array( 'anh_nd_language' => 'de' ),
			)
		);
		Feeds::save( $id, $newsroom, $feed );
		return (int) $id;
	}

	/**
	 * An article of a source.
	 *
	 * @param string $url    Address.
	 * @param string $title  Title.
	 * @param int    $source Source.
	 */
	private function article( string $url, string $title, int $source ): int {
		$then = time() - HOUR_IN_SECONDS;
		return Store::insert_article(
			array(
				'uid'           => Url::identity( $url, $title ),
				'source_id'     => $source,
				'publisher'     => Url::host( $url ),
				'url'           => $url,
				'title'         => $title,
				'rss_text'      => '',
				'text'          => str_repeat( 'Die Brücke ist seit Montag gesperrt. ', 4 ),
				'text_origin'   => 'linked_article',
				'image_url'     => '',
				'categories'    => '[]',
				'published_at'  => $then,
				'first_seen_at' => $then,
				'updated_at'    => $then,
				'event_id'      => 0,
			)
		);
	}
}

<?php
/**
 * Feeds and archive inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.SlowDBQuery, WordPress.Arrays -- test files.

use Autonewshost\Disclosure\Label;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;
use Autonewshost\Publish\Feed\AdminPage;
use Autonewshost\Publish\Feed\Archive;
use Autonewshost\Publish\Feed\Module;
use Autonewshost\Publish\Feed\Retention;
use Autonewshost\Publish\Feed\Rss;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;

/**
 * Valid RSS, disclosure in every item, withdrawal, archive, retention and sitemap. The episode
 * posts are built the way Episode\Publisher leaves them.
 */
class FeedTest extends WP_UnitTestCase {

	private string $verdict = '';

	public function set_up(): void {
		parent::set_up();
		Autonewshost\Data\Installer::maybe_upgrade();
		Autonewshost\Show\PostType::register_post_type();
		Autonewshost\Episode\Module::init();
		Module::register();
		$this->verdict = '';
		add_filter(
			'anh_feed_source',
			fn() => new ArrayEventSource(
				array(),
				array( 1 => array( new Claim( 1, 1, text: 'x', rating: 'multiple', editorial_verdict: $this->verdict ) ) )
			)
		);
	}

	public function tear_down(): void {
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_attachment( $id, true );
		}
		$_GET = array();
		parent::tear_down();
	}

	private function show( array $channels = array( 'website', 'feed' ) ): int {
		return (int) Template::save(
			array(
				'title'       => 'Kurz & knapp',
				'newsroom_id' => 1,
				'format'      => 'short',
				'language'    => 'de',
				'channels'    => $channels,
			)
		);
	}

	/**
	 * A published episode as the publisher leaves it behind.
	 */
	private function episode( int $show, string $mime = 'audio/mpeg', string $date = '' ): int {
		static $n = 0;
		++$n;
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => 'anh-' . $n . ( str_starts_with( $mime, 'video/' ) ? '.mp4' : '.mp3' ),
				'post_mime_type' => $mime,
			)
		);
		$episode    = Autonewshost\Data\Episodes::create( $show );
		Autonewshost\Data\Episodes::set_script( $episode, 'hash' . $n );
		$this->assertTrue( Autonewshost\Data\Episodes::approve( $episode, 'hash' . $n, Autonewshost\Data\Log::VIRTUAL, 1, true ) );
		$record = array(
			'episode_id'    => $episode,
			'script_hash'   => 'hash' . $n,
			'auto_approved' => true,
			'language'      => 'de',
			'media'         => array(
				'attachment_id' => $attachment,
				'subtitles_id'  => 0,
				'mime'          => $mime,
				'bytes'         => 4321,
			),
			'stories'       => array(
				array(
					'event_id' => 1,
					'title'    => 'Brücke <wieder> offen & frei',
					'rating'   => 'multiple',
					'post_id'  => 0,
					'url'      => '',
					'start'    => null,
					'sources'  => array(
						array(
							'publisher' => 'Stadtblatt',
							'title'     => 'Brücke',
							'url'       => 'https://example.org/1?a=1&b=2',
						),
					),
				),
			),
		);
		// The publication lock wants record and metadata first.
		$id = wp_insert_post(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'draft',
				'post_title'  => 'Ausgabe ' . $n,
			)
		);
		update_post_meta( $id, PostType::RECORD, wp_slash( $record ) );
		update_post_meta( $id, '_anh_show_id', $show );
		foreach ( Record::disclosure( $record )['metadata'] as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		$date = $date ? $date : current_time( 'mysql' );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_status'   => 'publish',
				'post_date'     => $date,
				'post_date_gmt' => get_gmt_from_date( $date ),
				'edit_date'     => true,
			)
		);
		$this->assertSame( 'publish', get_post_status( $id ) );
		return $id;
	}

	/**
	 * Checks the rules of RSS 2.0 and podcast enclosures.
	 *
	 * @return DOMXPath
	 */
	private function valid( string $xml ): DOMXPath {
		$doc = new DOMDocument();
		$this->assertTrue( $doc->loadXML( $xml ) );
		$x = new DOMXPath( $doc );
		$x->registerNamespace( 'itunes', 'http://www.itunes.com/dtds/podcast-1.0.dtd' );
		$this->assertSame( '2.0', $x->evaluate( 'string(/rss/@version)' ) );
		foreach ( array( 'title', 'link', 'description', 'language' ) as $tag ) {
			$this->assertNotSame( '', $x->evaluate( "string(/rss/channel/{$tag})" ), $tag );
		}
		$guids = array();
		foreach ( $x->query( '/rss/channel/item' ) as $item ) {
			$this->assertNotSame( '', $x->evaluate( 'string(title)', $item ) );
			$this->assertStringStartsWith( 'http', $x->evaluate( 'string(enclosure/@url)', $item ) );
			$this->assertGreaterThan( 0, (int) $x->evaluate( 'string(enclosure/@length)', $item ) );
			$this->assertMatchesRegularExpression( '#^(audio|video)/#', $x->evaluate( 'string(enclosure/@type)', $item ) );
			$this->assertNotFalse( DateTimeImmutable::createFromFormat( DATE_RSS, $x->evaluate( 'string(pubDate)', $item ) ) );
			$guids[] = $x->evaluate( 'string(guid)', $item );
		}
		$this->assertSame( $guids, array_unique( $guids ) );
		return $x;
	}

	public function test_podcast_and_video_feed_are_valid_and_disclosed(): void {
		$show  = $this->show();
		$audio = $this->episode( $show );
		$video = $this->episode( $show, 'video/mp4' );
		$this->episode( $this->show() );
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de', 'auto_approved' => true ) );

		$x = $this->valid( Rss::render( $show, Rss::PODCAST ) );
		$this->assertSame( 2.0, $x->evaluate( 'count(//item)' ) );
		$this->assertStringContainsString( 'Automatisch erstellt', $x->evaluate( 'string(/rss/channel/description)' ) );
		foreach ( $x->query( '//item' ) as $item ) {
			$text = $x->evaluate( 'string(description)', $item );
			$this->assertStringContainsString( $label['description'], $text );
			$this->assertStringContainsString( 'https://example.org/1?a=1&b=2', $text );
			$this->assertSame( '4321', $x->evaluate( 'string(enclosure/@length)', $item ) );
			$this->assertSame( plugins_url( 'assets/branding/beitragsbild-default.webp', ANH_FILE ), $x->evaluate( 'string(itunes:image/@href)', $item ) );
		}

		$x = $this->valid( Rss::render( $show, Rss::VIDEO ) );
		$this->assertSame( 1.0, $x->evaluate( 'count(//item)' ) );
		$this->assertSame( get_permalink( $video ), $x->evaluate( 'string(//item/link)' ) );
		$this->assertNotSame( get_permalink( $audio ), get_permalink( $video ) );
	}

	public function test_no_feed_without_the_channel(): void {
		$show = $this->show( array( 'website' ) );
		$this->episode( $show );
		$this->assertSame( '', Rss::render( $show, Rss::PODCAST ) );
		$this->assertSame( '', Rss::render( 999999, Rss::PODCAST ) );
	}

	public function test_an_item_without_disclosure_is_left_out(): void {
		$show = $this->show();
		$id   = $this->episode( $show );
		delete_post_meta( $id, 'anh_ai_label' );
		$this->assertSame( 0.0, $this->valid( Rss::render( $show, Rss::PODCAST ) )->evaluate( 'count(//item)' ) );
	}

	public function test_deleted_and_withdrawn_episodes_leave_feed_and_archive(): void {
		$show            = $this->show();
		$page            = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$gone            = $this->episode( $show, 'audio/mpeg', '2026-03-05 10:00:00' );
		$trash           = $this->episode( $show, 'audio/mpeg', '2026-03-05 11:00:00' );
		$back            = $this->episode( $show, 'audio/mpeg', '2026-03-05 12:00:00' );
		$links           = array_map( 'get_permalink', array( $gone, $trash, $back ) );
		$GLOBALS['post'] = get_post( $page );
		$_GET            = array( 'anh_y' => '2026', 'anh_m' => '3' );

		wp_delete_post( $gone, true );
		wp_trash_post( $trash );
		// Withdrawn, but the background run has not set the post back to draft yet.
		Autonewshost\Data\Episodes::set_script( Record::get( $back )['episode_id'], 'changed' );
		$this->assertSame( 'publish', get_post_status( $back ) );

		$xml  = Rss::render( $show, Rss::PODCAST );
		$html = Archive::render();
		$this->assertSame( 0.0, $this->valid( $xml )->evaluate( 'count(//item)' ) );
		foreach ( $links as $link ) {
			$this->assertStringNotContainsString( $link, $xml );
			$this->assertStringNotContainsString( $link, $html );
		}
	}

	public function test_a_later_false_verdict_leaves_the_feed_at_once(): void {
		$show = $this->show();
		$this->episode( $show );
		$this->verdict = 'falsch';
		$this->assertSame( 0.0, $this->valid( Rss::render( $show, Rss::PODCAST ) )->evaluate( 'count(//item)' ) );
	}

	public function test_the_feed_of_the_post_type_drops_withdrawn_episodes(): void {
		$show = $this->show();
		$id   = $this->episode( $show );
		$url  = '/?post_type=' . PostType::NAME . '&feed=rss2';
		$this->go_to( $url );
		$this->assertContains( $id, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		Autonewshost\Data\Episodes::set_script( Record::get( $id )['episode_id'], 'changed' );
		$this->go_to( $url );
		$this->assertNotContains( $id, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_archive_by_year_month_and_day(): void {
		$show            = $this->show();
		$old             = $this->episode( $show, 'audio/mpeg', '2025-01-31 08:00:00' );
		$a               = $this->episode( $show, 'audio/mpeg', '2026-03-05 10:00:00' );
		$b               = $this->episode( $show, 'audio/mpeg', '2026-03-07 10:00:00' );
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );

		$html = do_shortcode( '[anh_archive]' );
		$this->assertStringContainsString( 'anh_y=2025&#038;anh_m=1', $html );
		$this->assertStringContainsString( 'anh_y=2026&#038;anh_m=3', $html );
		$this->assertStringContainsString( 'feed=anh-podcast', $html );

		$_GET = array( 'anh_y' => '2026' );
		$this->assertStringNotContainsString( 'anh_y=2025', Archive::render() );

		$_GET += array( 'anh_m' => '3' );
		$html  = Archive::render();
		$this->assertStringContainsString( (string) get_permalink( $a ), $html );
		$this->assertStringContainsString( (string) get_permalink( $b ), $html );
		$this->assertStringNotContainsString( (string) get_permalink( $old ), $html );
		$this->assertStringContainsString( 'Automatisch erstellt und freigegeben', $html );

		$_GET += array( 'anh_d' => '7' );
		$html  = Archive::render();
		$this->assertStringContainsString( (string) get_permalink( $b ), $html );
		$this->assertStringNotContainsString( (string) get_permalink( $a ), $html );
		$this->assertStringContainsString( 'No episodes found', Archive::render( array( 'show' => '999999' ) ) );
	}

	public function test_episodes_are_kept_permanently_unless_set_otherwise(): void {
		$show = $this->show();
		$this->episode( $show, 'audio/mpeg', '2001-01-01 08:00:00' );
		$this->assertSame( 0, Retention::days() );
		$this->assertSame( 1.0, $this->valid( Rss::render( $show, Rss::PODCAST ) )->evaluate( 'count(//item)' ) );
		Retention::save( 30 );
		$this->assertSame( 0.0, $this->valid( Rss::render( $show, Rss::PODCAST ) )->evaluate( 'count(//item)' ) );
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertStringNotContainsString( 'anh_y=2001', Archive::render() );
	}

	public function test_sitemap_admin_page_and_headers(): void {
		$this->assertArrayHasKey( PostType::NAME, ( new WP_Sitemaps_Posts() )->get_object_subtypes() );

		$pages = AdminPage::pages( array() );
		$this->assertSame( 'anh_manage_distribution', $pages[ AdminPage::SLUG ]['capability'] );
		$this->assertSame( 0, AdminPage::archive_page() );
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '[anh_archive]' ) );
		$this->assertSame( $page, AdminPage::archive_page() );

		$this->assertSame( 'application/rss+xml', feed_content_type( Rss::PODCAST ) );
		$wp                            = new WP();
		$wp->query_vars                = array( 'feed' => Rss::VIDEO );
		$_SERVER['HTTP_IF_NONE_MATCH'] = '"x"';
		Module::ignore_conditions( $wp );
		$this->assertArrayNotHasKey( 'HTTP_IF_NONE_MATCH', $_SERVER );
		$headers = Module::headers( array( 'ETag' => '"x"' ), $wp );
		$this->assertFalse( $headers['Last-Modified'] );
		$this->assertArrayNotHasKey( 'ETag', $headers );
	}
}

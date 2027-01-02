<?php
/**
 * The page "Shows": playlist, public route, notes at news posts and the finished page.
 *
 * @package Autonewshost
 */

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Episode\Blocks;
use Autonewshost\Episode\Broadcasts;
use Autonewshost\Episode\Mentions;
use Autonewshost\Episode\Module;
use Autonewshost\Episode\Playlist;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\View;
use Autonewshost\Reel\Reels;
use Autonewshost\Render\Core\State;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Social\Core\Ledger;

/**
 * Episodes are stored directly; how they are made is tested in EpisodeTest and ReelTest.
 */
class BroadcastsTest extends WP_UnitTestCase {

	private const EVENT = 7;

	private int $news;

	private int $number = 0;

	public function set_up(): void {
		parent::set_up();
		ShowPostType::register_post_type();
		DataInstaller::maybe_upgrade();
		Module::register();
		$this->news = self::factory()->post->create( array( 'post_title' => 'Brücke offen' ) );
		do_action( 'rest_api_init', rest_get_server() );
	}

	private function attachment( string $file, string $mime, int $length ): int {
		$id = self::factory()->attachment->create_object( $file, 0, array( 'post_mime_type' => $mime ) );
		wp_update_attachment_metadata( $id, array( 'length' => $length ) );
		return $id;
	}

	/**
	 * A published episode whose second story is the news post.
	 *
	 * @param array<string,int> $input Keys show, newsroom, planned (Unix time) and news.
	 * @return array{post:int,episode:int,url:string}
	 */
	private function episode( array $input = array() ): array {
		++$this->number;
		$show    = $input['show'] ?? 0;
		$id      = Episodes::create( $show, $input['planned'] ?? time() - DAY_IN_SECONDS + $this->number );
		$hash    = md5( (string) $id );
		$media   = $this->attachment( "episode-$id.mp4", 'video/mp4', 95 );
		$label   = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$sources = array(
			array(
				'publisher' => 'Stadtblatt',
				'title'     => '',
				'url'       => 'https://example.org/1',
			),
		);
		Episodes::set_script( $id, $hash );
		$this->set_status( $id, Status::APPROVED );
		$post = wp_insert_post(
			array(
				'post_type'  => PostType::NAME,
				'post_title' => "Folge $id",
				'meta_input' => $label['metadata'] + array(
					PostType::RECORD   => array(
						'episode_id'    => $id,
						'script_hash'   => $hash,
						'auto_approved' => false,
						'language'      => 'de',
						'media'         => array(
							'attachment_id' => $media,
							'subtitles_id'  => 0,
							'mime'          => 'video/mp4',
						),
						'stories'       => array(
							array(
								'event_id' => 6,
								'title'    => 'Ohne Beitrag',
								'rating'   => '',
								'post_id'  => 0,
								'url'      => '',
								'start'    => 4.5,
								'sources'  => $sources,
							),
							array(
								'event_id' => self::EVENT,
								'title'    => 'Brücke offen',
								'rating'   => 'multiple',
								'post_id'  => $input['news'] ?? $this->news,
								'url'      => '',
								'start'    => 31.2,
								'sources'  => $sources,
							),
						),
						'transcript'    => "Guten Abend.\n\nDie Brücke ist offen.",
					),
					PostType::NEWSROOM => $input['newsroom'] ?? 1,
					'_anh_show_id'     => $show,
				),
			)
		);
		Episodes::update( $id, array( 'post_id' => $post ) );
		wp_publish_post( $post );
		$this->assertSame( 'publish', get_post_status( $post ) );
		return array(
			'post'    => $post,
			'episode' => $id,
			'url'     => (string) wp_get_attachment_url( $media ),
		);
	}

	private function set_status( int $episode_id, string $status ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'episodes' ), array( 'status' => $status ), array( 'id' => $episode_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A finished reel of the second story.
	 *
	 * @param array{post:int,episode:int} $episode Episode.
	 */
	private function reel( array $episode ): int {
		$row   = Episodes::get( $episode['episode'] );
		$media = $this->attachment( "reel-{$episode['episode']}.mp4", 'video/mp4', 42 );
		Reels::update(
			$episode['episode'],
			self::EVENT,
			array(
				'key'     => State::key( $row['script_hash'], $row['approved_at'] ),
				'status'  => State::DONE,
				'done_at' => time(),
				'media'   => array(
					'attachment_id' => $media,
					'subtitles_id'  => 0,
					'checksum'      => '',
				),
			)
		);
		do_action( 'anh_reel_rendered', $episode['episode'], self::EVENT, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return $media;
	}

	/**
	 * @param array<string,mixed> $params Parameters.
	 */
	private function request( string $path = '', array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/autonewshost/v1/public/sendungen' . $path );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * @param array<string,mixed> $params Parameters.
	 * @return string[]
	 */
	private function keys( array $params = array() ): array {
		return $this->request( '', $params )->get_data()['keys'];
	}

	public function test_page_shows_player_playlist_stories_and_news(): void {
		$old  = $this->episode();
		$new  = $this->episode();
		$reel = $this->reel( $new );
		$html = do_blocks( '<!-- wp:autonewshost/sendungen {"align":"wide"} /-->' );
		$this->assertStringContainsString( 'alignwide', $html );
		$this->assertSame( array( "r{$new['post']}-7", "e{$new['post']}", "e{$old['post']}" ), $this->keys() );

		$overlay = Label::for( Label::KIND_REEL, array( 'language' => 'de' ) )['overlay'];
		$this->assertSame( 3, substr_count( $html, '<span class="anh-entry-label">' . $overlay . '</span>' ) );
		$this->assertSame( 1, substr_count( $html, '<p class="anh-disclosure"><strong>' . $overlay . '</strong>' ) );
		$this->assertSame( 1, substr_count( $html, 'aria-current="true"' ) );
		$this->assertSame( 1, substr_count( $html, '<video' ) );
		// An episode is in the player, although the reel is newer.
		$this->assertStringContainsString( $new['url'], $html );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $reel ), $this->request( "/r{$new['post']}-7" )->get_data()['html'] );
		$this->assertStringContainsString( '0:42', $html );
		$this->assertStringContainsString( '1:35', $html );
		// One news post, seen in two episodes.
		$this->assertSame( 1, substr_count( $html, 'class="anh-news-title"' ) );
		$this->assertSame( 2, substr_count( $html, 'class="anh-jump"' ) );
		$this->assertStringContainsString( get_permalink( $new['post'] ) . '#anh-t=31', $html );

		preg_match_all( '/ id="([^"]+)"/', $html . do_shortcode( '[anh_sendungen]' ), $ids );
		$this->assertSame( array_unique( $ids[1] ), $ids[1], 'Every id is used once.' );
	}

	/**
	 * Choices for the settings of the block, as the editor script reads them.
	 *
	 * @return array{newsrooms:array<int,array<string,mixed>>,shows:array<int,array<string,mixed>>}
	 */
	private function editor_choices(): array {
		Broadcasts::editor_choices();
		$inline = (array) wp_scripts()->get_data( Blocks::EDITOR, 'before' );
		$this->assertCount( 1, $inline, 'The block editor gets one set of choices.' );
		preg_match( '/^window\.anhShowChoices = (\{.*\});$/', (string) $inline[0], $match );
		return (array) json_decode( $match[1] ?? '{}', true );
	}

	public function test_the_editor_offers_only_the_shows_of_a_newsroom(): void {
		$shows = array(
			'Abend'  => 22,
			'Morgen' => 21,
			'Ohne'   => 0,
		);
		$ids   = array();
		foreach ( $shows as $title => $newsroom ) {
			$ids[ $title ] = self::factory()->post->create(
				array(
					'post_type'  => ShowPostType::NAME,
					'post_title' => $title,
				)
			);
			if ( $newsroom ) {
				update_post_meta( $ids[ $title ], \Autonewshost\Show\Template::META, array( 'newsroom_id' => $newsroom ) );
			}
		}

		$choices   = $this->editor_choices();
		$newsrooms = array_column( $choices['shows'], 'newsroom', 'value' );
		ksort( $newsrooms );
		$expected = array();
		foreach ( $shows as $title => $newsroom ) {
			$expected[ $ids[ $title ] ] = $newsroom;
		}
		ksort( $expected );
		$this->assertSame( $expected, $newsrooms );
		$this->assertSame( array( 'value', 'label', 'newsroom' ), array_keys( $choices['shows'][0] ), 'The editor script reads value, label and newsroom.' );
		$this->assertSame( 'Abend', $choices['shows'][0]['label'] );
	}

	public function test_without_javascript_every_entry_has_an_address(): void {
		$first  = $this->episode();
		$second = $this->episode();
		$page   = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( add_query_arg( Broadcasts::ARG, "e{$first['post']}", get_permalink( $page ) ) );
		the_post();
		$html = do_shortcode( '[anh_sendungen]' );
		$this->assertStringContainsString( 'data-anh-current="e' . $first['post'] . '"', $html );
		$this->assertStringContainsString( $first['url'], $html );
		$this->assertStringContainsString( esc_url( add_query_arg( Broadcasts::ARG, "e{$second['post']}", get_permalink( $page ) ) ), $html );
	}

	public function test_an_entry_has_stories_with_jump_and_link(): void {
		$episode = $this->episode();
		$data    = $this->request( "/e{$episode['post']}", array( 'uid' => 'anh-broadcasts-3' ) )->get_data();
		$this->assertStringContainsString( "id=\"anh-broadcasts-3-e{$episode['post']}\"", $data['html'] );
		$this->assertStringContainsString( 'data-anh-start="31.2"', $data['html'] );
		$this->assertStringContainsString( '<a class="anh-story-link" href="' . get_permalink( $this->news ) . '"', $data['html'] );
		$this->assertSame( 1, substr_count( $data['html'], 'anh-story-link' ), 'A story without a post has no link.' );
		$this->assertLessThan( strpos( $data['html'], 'data-anh-start="31.2"' ), strpos( $data['html'], 'data-anh-start="4.5"' ) );
		$this->assertStringContainsString( 'Die Brücke ist offen.', $data['html'] );

		// The page of the episode itself looks as before.
		$own = View::episode( $episode['post'] );
		$this->assertStringContainsString( '<h2>Chapters</h2>', $own );
		$this->assertStringNotContainsString( 'anh-story-link', $own );
	}

	/**
	 * @dataProvider hidden
	 *
	 * @param callable $hide Gets the test, the episode and the reel file.
	 */
	public function test_hidden_episodes_and_their_reels_are_nowhere( callable $hide ): void {
		$episode = $this->episode();
		$media   = $this->reel( $episode );
		$this->assertCount( 2, $this->keys() );
		$hide( $this, $episode );

		$this->assertSame( array(), $this->keys() );
		$html = do_shortcode( '[anh_sendungen]' );
		foreach ( array( $episode['url'], (string) wp_get_attachment_url( $media ), 'anh-entry"', 'anh-jump' ) as $trace ) {
			$this->assertStringNotContainsString( $trace, $html );
		}
		$this->assertSame( 404, $this->request( "/e{$episode['post']}" )->get_status() );
		$this->assertSame( 404, $this->request( "/r{$episode['post']}-7" )->get_status() );
		$this->assertSame( array(), Mentions::of( $this->news ) );
	}

	/**
	 * @return array<string,array{0:callable}>
	 */
	public static function hidden(): array {
		$save = static fn( array $change ): callable => static fn( self $test, array $e ) => wp_update_post( array( 'ID' => $e['post'] ) + $change );
		return array(
			// Without any hook: the approval is asked every time.
			'withdrawn'    => array( static fn( self $test, array $e ) => $test->set_status( $e['episode'], Status::DISCARDED ) ),
			'not approved' => array( static fn( self $test, array $e ) => Episodes::set_script( $e['episode'], 'new' ) ),
			'draft'        => array( $save( array( 'post_status' => 'draft' ) ) ),
			'protected'    => array( $save( array( 'post_password' => 'geheim' ) ) ),
			'trashed'      => array( static fn( self $test, array $e ) => wp_trash_post( $e['post'] ) ),
			'deleted'      => array( static fn( self $test, array $e ) => wp_delete_post( $e['post'], true ) ),
		);
	}

	public function test_reels_only_if_wanted_and_released(): void {
		$show    = self::factory()->post->create( array( 'post_type' => ShowPostType::NAME ) );
		$episode = $this->episode( array( 'show' => $show ) );
		$media   = $this->reel( $episode );
		$reel    = "r{$episode['post']}-7";
		$this->assertContains( $reel, $this->keys() );
		$this->assertNotContains( $reel, $this->keys( array( 'reels' => '0' ) ) );

		// With social channels, a reel waits for its post and for whoever has to release that.
		update_post_meta( $show, \Autonewshost\Show\Template::META, array( 'channels' => array( 'website', 'social' ) ) );
		$this->assertNotContains( $reel, $this->keys() );
		$name = Ledger::name( $episode['episode'], 'mastodon', 'r7' );
		Ledger::create(
			$name,
			array(
				'part'  => 'r7',
				'key'   => Reels::state( $episode['episode'], 7 )['key'],
				'state' => Ledger::WAITING,
			)
		);
		$this->assertNotContains( $reel, $this->keys() );
		$this->assertSame( 404, $this->request( "/$reel" )->get_status() );
		Ledger::change( $name, array( Ledger::WAITING ), array( 'state' => Ledger::PUBLISHED ) );
		$this->assertContains( $reel, $this->keys() );
		Ledger::change( $name, array( Ledger::PUBLISHED ), array( 'state' => Ledger::REJECTED ) );
		$this->assertNotContains( $reel, $this->keys() );
		Ledger::change( $name, array( Ledger::REJECTED ), array( 'state' => Ledger::QUEUED ) );
		$this->assertContains( $reel, $this->keys() );

		wp_delete_attachment( $media, true );
		$this->assertSame( array( "e{$episode['post']}" ), $this->keys() );
	}

	public function test_filters_and_limit(): void {
		$first  = $this->episode( array( 'show' => 11, 'newsroom' => 21 ) ); // phpcs:ignore WordPress.Arrays
		$second = $this->episode( array( 'show' => 12, 'newsroom' => 22 ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( "e{$first['post']}" ), $this->keys( array( 'show' => 11 ) ) );
		$this->assertSame( array( "e{$second['post']}" ), $this->keys( array( 'newsroom' => 22 ) ) );
		$this->assertSame( array(), $this->keys( array( 'newsroom' => 22, 'show' => 11 ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertCount( 1, $this->keys( array( 'limit' => 1 ) ) );
		$this->assertSame( 400, $this->request( '', array( 'limit' => 5000 ) )->get_status() );
		$this->assertStringContainsString( 'No episodes found', do_shortcode( '[anh_sendungen show="99"]' ) );
	}

	public function test_a_new_episode_changes_the_answer_at_once(): void {
		$this->episode();
		$before = $this->request()->get_data();
		$this->assertSame( $before['version'], $this->request()->get_data()['version'] );
		$new   = $this->episode();
		$after = $this->request();
		$this->assertNotSame( $before['version'], $after->get_data()['version'] );
		$this->assertStringContainsString( "e{$new['post']}", $after->get_data()['list'] );
		$this->assertSame( 'public, max-age=30', $after->get_headers()['Cache-Control'] );
	}

	public function test_the_route_tells_nothing_internal(): void {
		$episode = $this->episode();
		Episodes::update( $episode['episode'], array( 'status' => Status::APPROVED ) );
		$list = $this->request()->get_data();
		$item = $this->request( "/e{$episode['post']}" )->get_data();
		$this->assertSame( array( 'keys', 'list', 'news', 'version' ), array_keys( $list ) );
		$this->assertSame( array( 'key', 'title', 'html' ), array_keys( $item ) );
		$this->assertStringNotContainsString( md5( (string) $episode['episode'] ), wp_json_encode( array( $list, $item ) ), 'The script hash stays inside.' );
		$post = new WP_REST_Request( 'POST', '/autonewshost/v1/public/sendungen' );
		$this->assertSame( 404, rest_do_request( $post )->get_status() );
	}

	public function test_news_that_are_not_public_are_not_listed(): void {
		$episode = $this->episode();
		$this->assertStringContainsString( 'anh-news-title', $this->request()->get_data()['news'] );
		wp_update_post( array( 'ID' => $this->news, 'post_password' => 'geheim' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( '', $this->request()->get_data()['news'] );
		$this->assertStringNotContainsString( 'anh-story-link', $this->request( "/e{$episode['post']}" )->get_data()['html'] );
	}

	public function test_posts_know_their_episodes(): void {
		$first  = $this->episode();
		$second = $this->episode();
		$this->assertSame( array( $second['post'], $first['post'] ), array_column( Mentions::of( $this->news ), 'post_id' ) );
		$this->assertSame( 31.2, Mentions::of( $this->news )[0]['start'] );

		wp_update_post( array( 'ID' => $second['post'], 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( (string) $first['post'] ), get_post_meta( $this->news, Mentions::META, false ) );
		wp_publish_post( $second['post'] );
		wp_update_post( array( 'ID' => $second['post'], 'post_title' => 'Neu' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertCount( 2, get_post_meta( $this->news, Mentions::META, false ), 'Saving again adds nothing.' );
		wp_delete_post( $first['post'], true );
		$this->assertSame( array( (string) $second['post'] ), get_post_meta( $this->news, Mentions::META, false ) );
	}

	public function test_older_episodes_are_linked_in_small_steps(): void {
		$posts = array();
		for ( $i = 0; $i < 23; $i++ ) {
			$posts[] = (string) $this->episode()['post'];
		}
		delete_post_meta_by_key( Mentions::META );
		Mentions::backfill();
		$this->assertSame( array_slice( $posts, 0, 20 ), get_post_meta( $this->news, Mentions::META, false ) );
		Mentions::backfill();
		$this->assertSame( $posts, get_post_meta( $this->news, Mentions::META, false ) );
		// Once only.
		delete_post_meta_by_key( Mentions::META );
		Mentions::backfill();
		$this->assertSame( array(), get_post_meta( $this->news, Mentions::META, false ) );
	}

	public function test_the_note_at_a_post_is_off_until_switched_on(): void {
		$today   = ( new DateTimeImmutable( 'today 19:00', wp_timezone() ) )->getTimestamp();
		$episode = $this->episode( array( 'planned' => $today ) );
		update_option( 'time_format', 'H:i' );
		$this->go_to( get_permalink( $this->news ) );
		the_post();
		$this->assertStringNotContainsString( 'anh-in-show', apply_filters( 'the_content', 'Text' ) );
		update_option( Mentions::SHOW, '1' );
		$html = apply_filters( 'the_content', 'Text' );
		$this->assertStringContainsString( 'In the show at 19:00', $html );
		$this->assertStringContainsString( get_permalink( $episode['post'] ) . '#anh-t=31', $html );
		$this->assertStringNotContainsString( 'In the show', get_the_excerpt() );
		$this->set_status( $episode['episode'], Status::DISCARDED );
		$this->assertStringNotContainsString( 'anh-in-show', apply_filters( 'the_content', 'Text' ) );
	}

	public function test_the_finished_page_is_a_draft_and_made_once(): void {
		$page = Broadcasts::create_page();
		$this->assertSame( 'draft', get_post_status( $page ) );
		$this->assertTrue( has_block( Broadcasts::BLOCK, $page ) );
		$this->assertSame( $page, Broadcasts::create_page() );
		wp_trash_post( $page );
		$own = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '[anh_sendungen limit="5"]' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( $own, Broadcasts::create_page(), 'A page made by hand counts.' );
	}
}

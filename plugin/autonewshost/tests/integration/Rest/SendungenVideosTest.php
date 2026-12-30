<?php
/**
 * Own videos in shows and episodes, from choosing one to the finished page.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Videos as OwnVideos;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Episode\Publisher;
use Autonewshost\Maintenance\Export;
use Autonewshost\Maintenance\Import;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos;
use Autonewshost\Video\Actions;
use Autonewshost\Video\Folder;
use Autonewshost\Video\Library;

require_once __DIR__ . '/RestCase.php';
require_once dirname( __DIR__ ) . '/Video/VideoFiles.php';
require_once dirname( __DIR__ ) . '/Render/MockFilmRenderer.php';

/**
 * The file of the tests is a small test pattern of two seconds.
 */
class SendungenVideosTest extends RestCase {

	use VideoFiles;

	private MockFilmRenderer $renderer;

	private int $plans = 0;

	public function set_up(): void {
		parent::set_up();
		$this->renderer = new MockFilmRenderer();
		add_filter( 'anh_renderers', fn(): array => array( $this->renderer ) );
		RenderModule::register();
		OwnVideos::register();
	}

	public function tear_down(): void {
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function answers( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	private static function admin(): Actor {
		return Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function decide( int $video, string $decision ): void {
		$versions = Library::get( $video )['versions'];
		$done     = Actions::decide(
			self::admin(),
			$video,
			array(
				'decision' => $decision,
				'seal'     => Library::seal( end( $versions ) ),
			)
		);
		$this->assertFalse( is_wp_error( $done ) );
	}

	private function film( bool $approved = true, ?int $newsroom = null ): int {
		$id = $this->own_video( $newsroom ?? $this->ids['home'] );
		if ( $approved ) {
			$this->decide( $id, 'approved' );
		}
		return $id;
	}

	private function ai(): FakeAi {
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	/** A show whose episodes nobody has to approve, with own videos. */
	private function virtual_show( array ...$videos ): void {
		$show = $this->ids['show'];
		Template::save( array( 'approval' => 'auto' ) + Template::get( $show ), $show );
		Videos::save( $show, $videos );
		foreach ( array( 'editor_in_chief', 'approver' ) as $role ) {
			Repository::save_staff(
				array(
					'newsroom_id' => $this->ids['home'],
					'role'        => $role,
					'name'        => $role,
				)
			);
		}
	}

	/** So that the next episode may take the same story. */
	private function forget(): void {
		$GLOBALS['wpdb']->query( 'DELETE FROM ' . Tables::table( 'episode_items' ) ); // phpcs:ignore WordPress.DB
	}

	private function plan(): int {
		$id = Episodes::create( $this->ids['show'], time() + 60 * ++$this->plans );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $this->ids['show'] ), array( 'episode_id' => $id ) );
		$this->ids['new'] = $id;
		return $id;
	}

	private function produce(): void {
		( new Producer( self::events(), $this->ai() ) )->run();
	}

	private function render(): void {
		$GLOBALS['wpdb']->query( 'UPDATE ' . Tables::table( 'jobs' ) . ' SET available_at = 0' ); // phpcs:ignore WordPress.DB
		( new Runner( self::events(), $this->ai() ) )->run();
	}

	private static function types( int $episode ): array {
		return array_map( static fn( $segment ): string => $segment->type, Episode::load( $episode )->script->segments );
	}

	public function test_the_videos_of_a_show_are_saved_and_checked(): void {
		$mine    = $this->film();
		$foreign = $this->film( true, $this->ids['general'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$url  = '/sendungen/{show}/videos';
		$data = $this->answers( 200, 'GET', '/sendungen/{show}' )['videos'];
		$this->assertSame( array( array(), array() ), array( $data['list'], $data['problems'] ) );
		$this->assertTrue( $data['may_wait'] );

		$entry = array(
			'id'     => $mine,
			'place'  => 'story_2',
			'start'  => 0.5,
			'end'    => 1.5,
			'sound'  => false,
			'volume' => 80,
			'fit'    => 'crop',
		);
		$data  = $this->answers( 200, 'POST', $url, array( 'videos' => array( $entry, array( 'id' => $mine ) ) ) )['videos'];
		$this->assertCount( 2, $data['list'] );
		$this->assertEquals( $entry + array( 'title' => 'Geheim Video', 'missing' => 'wait' ), $data['list'][0] ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 'intro', true, 'pad' ), array( $data['list'][1]['place'], $data['list'][1]['sound'], $data['list'][1]['fit'] ) );
		$this->assertStringNotContainsString( 'anh-videos', (string) wp_json_encode( $data ) );

		foreach ( array(
			array( 'id' => $foreign ),
			array( 'id' => 0 ),
			array( 'end' => 60 ) + $entry,
			array( 'start' => 1.2 ) + $entry,
			array( 'volume' => 151 ) + $entry,
			array( 'place' => 'nowhere' ) + $entry,
		) as $wrong ) {
			$this->answers( 400, 'POST', $url, array( 'videos' => array( $wrong ) ) );
		}
		$this->answers( 400, 'POST', $url, array( 'videos' => array_fill( 0, 11, $entry ) ) );
		$this->answers( 400, 'POST', $url );
		$this->assertCount( 2, Videos::get( $this->ids['show'] ) );
		$this->assertSame( array( $this->ids['show'] ), array_values( array_unique( array_column( apply_filters( 'anh_video_uses', array(), $mine ), 'id' ) ) ) );

		// A deleted video stays as a gap with its name, and may still be edited or removed.
		wp_delete_post( $mine, true );
		$data = $this->answers( 200, 'POST', $url, array( 'videos' => array( array( 'missing' => 'skip' ) + $entry ) ) )['videos'];
		$this->assertSame( array( 'Geheim Video', 'skip' ), array( $data['list'][0]['title'], $data['list'][0]['missing'] ) );
		$this->assertSame( Library::MISSING, $data['problems'][0]['reason'] );
		$this->assertSame( array(), $this->answers( 200, 'POST', $url, array( 'videos' => array() ) )['videos']['list'] );
	}

	public function test_breaking_news_never_waits_for_a_video(): void {
		$film = $this->film();
		Template::save( array( 'format' => 'breaking' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$data = $this->answers( 200, 'POST', '/sendungen/{show}/videos', array( 'videos' => array( array( 'id' => $film, 'missing' => 'wait' ) ) ) )['videos']; // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( false, 'skip' ), array( $data['may_wait'], $data['list'][0]['missing'] ) );
	}

	public function test_an_unapproved_video_holds_the_episode_up_until_somebody_approves_it(): void {
		$film = $this->film( false );
		$this->virtual_show( array( 'id' => $film, 'title' => 'Geheim Video' ) ); // phpcs:ignore WordPress.Arrays
		$id = $this->plan();
		$this->produce();
		$this->assertSame( 'planned', Episodes::get( $id )['status'] );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$work = $this->answers( 200, 'GET', '/sendungen/folgen/{new}' )['work'];
		$this->assertSame( array( $film, Library::UNAPPROVED, 'wait' ), array( $work['videos'][0]['id'], $work['videos'][0]['reason'], $work['videos'][0]['missing'] ) );
		$jobs = array_column( $this->answers( 200, 'GET', '/heute?newsroom={home}' )['problems'], null, 'episode_id' );
		$this->assertSame( $work['videos'], $jobs[ $id ]['videos'] );
		$this->assertArrayNotHasKey( 'needs', $jobs[ $id ] );
		$this->assertCount( 1, $this->answers( 200, 'GET', '/sendungen/{show}' )['videos']['problems'] );

		$this->decide( $film, 'approved' );
		$this->produce();
		$this->assertSame( 'approved', Episodes::get( $id )['status'], (string) wp_json_encode( Log::of( 'episode', $id ) ) );
		$this->assertSame( array( 'intro', 'video' ), array_slice( self::types( $id ), 0, 2 ) );
	}

	public function test_a_video_that_may_be_left_out_is_named_in_the_episode(): void {
		$film = $this->film();
		$this->virtual_show(
			array(
				'id'      => $this->film( false ),
				'title'   => 'Geheim Gap',
				'missing' => 'skip',
			),
			array(
				'id'    => $film,
				'title' => 'Geheim Video',
				'place' => 'story_5',
			)
		);
		$id = $this->plan();
		$this->produce();
		$this->assertSame( 'approved', Episodes::get( $id )['status'], (string) wp_json_encode( Log::of( 'episode', $id ) ) );
		$script = Episode::load( $id )->script;
		$this->assertCount( 1, $script->videos() );
		$notes = array_column( $script->notes, null, 'note' );
		$this->assertSame( array( 'Geheim Gap', Library::UNAPPROVED ), array( $notes[ OwnVideo::NOTE_LEFT_OUT ]['title'], $notes[ OwnVideo::NOTE_LEFT_OUT ]['reason'] ) );
		$this->assertSame( array( 'story_5', 'story_1' ), array( $notes[ OwnVideo::NOTE_MOVED ]['wanted'], $notes[ OwnVideo::NOTE_MOVED ]['place'] ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertEquals( $script->notes, $this->answers( 200, 'GET', '/sendungen/folgen/{new}' )['script']['notes'] );
	}

	/** A video is no evidence: selection, rating, sources and text are the same with and without. */
	public function test_a_video_changes_nothing_about_the_stories(): void {
		$this->virtual_show();
		$without = Episode::load( $this->plan() );
		$this->produce();
		$without = Episode::load( $without->id );
		$film    = $this->film();
		Videos::save( $this->ids['show'], array_fill( 0, 2, array( 'id' => $film, 'title' => 'Geheim Video' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->forget();
		$with = $this->plan();
		$this->produce();
		$with = Episode::load( $with );
		$this->assertCount( 2, $with->script->videos() );
		$this->assertEquals( array_values( $without->script->spoken() ), array_values( $with->script->spoken() ) );
		$this->assertSame( $without->script->text(), $with->script->text() );
		$this->assertSame( $without->script->hash(), $with->script->with_segments( array_values( $with->script->spoken() ) )->hash() );
		$this->assertNotSame( $without->script->hash(), $with->script->hash() );
		$this->assertStringNotContainsString( 'video', (string) wp_json_encode( $without->script->to_array() ) );
		$ok = static fn( array $checks ): array => array_map( static fn( object $check ): array => array( $check->rule, $check->ok ), $checks );
		$this->assertSame( $ok( ( new Rules( self::events() ) )->check( $without, Template::get( $this->ids['show'] ) ) ), $ok( ( new Rules( self::events() ) )->check( $with, Template::get( $this->ids['show'] ) ) ) );
	}

	public function test_a_withdrawn_video_stops_an_approved_episode_or_is_taken_out(): void {
		foreach ( array( 'wait', 'skip' ) as $missing ) {
			$film = $this->film();
			$this->virtual_show(
				array(
					'id'      => $film,
					'title'   => 'Geheim Video',
					'missing' => $missing,
				)
			);
			$this->forget();
			$id = $this->plan();
			$this->produce();
			$hash = Episodes::get( $id )['script_hash'];
			$this->decide( $film, 'rejected' );
			$this->render();
			if ( 'wait' === $missing ) {
				$this->assertSame( array(), $this->renderer->jobs );
				self::login( 'anh_editor_in_chief', $this->ids['home'] );
				$data = $this->answers( 200, 'GET', '/sendungen/folgen/{new}' );
				$this->assertSame( array( 'approved', 'Geheim Video', Library::DECLINED ), array( $data['status'], $data['work']['videos'][0]['title'], $data['work']['videos'][0]['reason'] ) );
				$this->assertSame( 1, $data['videos']['problems'][0]['segment'] );
				$this->decide( $film, 'approved' );
				$this->render();
				$this->assertCount( 1, MockFilmRenderer::videos( end( $this->renderer->jobs ) ) );
			} else {
				$this->render();
				$this->assertNotSame( $hash, Episodes::get( $id )['script_hash'] );
				$this->assertSame( 'approved', Episodes::get( $id )['status'], (string) wp_json_encode( Log::of( 'episode', $id ) ) );
				$this->assertSame( array(), MockFilmRenderer::videos( end( $this->renderer->jobs ) ) );
				$this->assertContains( OwnVideo::NOTE_LEFT_OUT, array_column( Episode::load( $id )->script->notes, 'note' ) );
				$log = array_column( Log::of( 'episode', $id ), 'details', 'action' );
				$this->assertSame( 1, $log['recast']['videos'] );
			}
			$this->assertNotNull( Queue::media( $id ) );
			$this->renderer->jobs = array();
		}
	}

	public function test_a_damaged_or_deleted_file_is_found_before_production(): void {
		foreach ( array( Library::NO_FILE, OwnVideos::DAMAGED ) as $reason ) {
			$film = $this->film();
			$this->virtual_show( array( 'id' => $film, 'title' => 'Geheim Video' ) ); // phpcs:ignore WordPress.Arrays
			$this->forget();
			$id = $this->plan();
			$this->produce();
			$path = Folder::path( Library::get( $film )['versions'][1]['file'] );
			if ( OwnVideos::DAMAGED === $reason ) {
				file_put_contents( $path, 'x', FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			} else {
				wp_delete_file( $path );
			}
			$this->render();
			$this->assertSame( array(), $this->renderer->jobs );
			$error = array_column( Autonewshost\Usage\Report::problems(), 'error', 'episode_id' )[ $id ];
			$this->assertStringStartsWith( OwnVideos::WAITS . ': ', $error );
			$this->assertStringContainsString( 'Geheim Video', $error );
		}
	}

	public function test_a_person_puts_videos_into_one_episode(): void {
		$film  = $this->film();
		$count = count( self::types( $this->ids['episode'] ) );
		$plain = range( 0, $count - 1 );
		$url   = '/sendungen/folgen/{episode}/videos';
		self::login( 'anh_editor', $this->ids['home'] );
		$order = $plain;
		array_splice( $order, 1, 0, array( array( 'id' => $film, 'start' => 0.5 ) ) ); // phpcs:ignore WordPress.Arrays
		$data = $this->answers( 200, 'POST', $url, array( 'hash' => '{hash}', 'order' => $order ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'pending', $data['status'] );
		$this->assertNotSame( $this->ids['hash'], $data['hash'] );
		$this->assertSame( array( 'video', 'person', 1 ), array( $data['script']['segments'][1]['type'], $data['script']['segments'][1]['origin'], $data['script']['segments'][1]['video']['version'] ) );
		$this->assertSame( 'videos_changed', end( $data['log'] )['action'] ?? 'videos_changed' );

		// The old version is over; text cannot be reordered or lost this way.
		$this->answers( 409, 'POST', $url, array( 'hash' => '{hash}', 'order' => $order ) ); // phpcs:ignore WordPress.Arrays
		$this->ids['hash'] = $data['hash'];
		foreach ( array( array( 1, 0, 2 ), array( 0 ), array(), 'x', array_merge( range( 0, $count ), array( 1 ) ) ) as $wrong ) {
			$this->answers( 400, 'POST', $url, array( 'hash' => '{hash}', 'order' => $wrong ) ); // phpcs:ignore WordPress.Arrays
		}

		// Twice the same one, at the very beginning and at the very end, with another volume.
		$all   = range( 0, $count );
		$rest  = array_values( array_diff( $all, array( 1 ) ) );
		$order = array_merge( array( array( 'segment' => 1, 'volume' => 50 ) ), $rest, array( array( 'id' => $film ) ) ); // phpcs:ignore WordPress.Arrays
		$data  = $this->answers( 200, 'POST', $url, array( 'hash' => '{hash}', 'order' => $order ) ); // phpcs:ignore WordPress.Arrays
		$types = array_column( $data['script']['segments'], 'type' );
		$this->assertSame( array( 'video', 'intro', 'video' ), array( $types[0], $types[1], end( $types ) ) );
		$this->assertEquals( array( 50, 0.5 ), array( $data['script']['segments'][0]['video']['volume'], $data['script']['segments'][0]['video']['start'] ) );
		$this->assertStringContainsString( 'KI', $data['script']['segments'][1]['text'] );

		// Without them, the episode is what it was.
		$this->ids['hash'] = $data['hash'];
		$data              = $this->answers( 200, 'POST', $url, array( 'hash' => '{hash}', 'order' => range( 1, $count ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertNotContains( 'video', array_column( $data['script']['segments'], 'type' ) );
	}

	public function test_the_page_has_chapter_title_source_and_text_of_the_video(): void {
		$film = $this->own_video( $this->ids['home'], array( 'subtitles' => self::upload_text( "1\n00:00:00,000 --> 00:00:01,500\nWorte im Film\n", 'a.srt' ) ) );
		$this->decide( $film, 'approved' );
		$this->virtual_show( array( 'id' => $film, 'title' => 'Geheim Video' ) ); // phpcs:ignore WordPress.Arrays
		Template::save( array( 'channels' => array( 'website' ) ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$id = $this->plan();
		$this->produce();
		$this->render();
		$media = Queue::media( $id );
		$this->assertSame( array( 1 ), array_column( $media['videos'], 'segment' ) );
		( new Publisher( self::events(), $this->ai() ) )->publish( $id );
		$post = (int) Episodes::get( $id )['post_id'];
		$this->assertGreaterThan( 0, $post );
		$this->go_to( get_permalink( $post ) );
		$GLOBALS['post'] = get_post( $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$html            = apply_filters( 'the_content', get_post( $post )->post_content );
		$this->assertStringContainsString( 'Geheim Video', $html );
		$this->assertStringContainsString( 'Eigenes Video, Quelle: Own camera', $html );
		$this->assertStringContainsString( 'Worte im Film', $html );
		$this->assertMatchesRegularExpression( '/data-anh-start="' . (int) $media['videos'][0]['start'] . '[".]/', $html );
	}

	public function test_a_video_that_is_not_in_a_sound_version_is_named(): void {
		$film = $this->film();
		$this->virtual_show(
			array(
				'id'    => $film,
				'title' => 'Geheim Video',
				'sound' => false,
			)
		);
		$this->renderer->left_out = 'silent';
		$id                       = $this->plan();
		$this->produce();
		$this->render();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( array( array( 'segment' => 1, 'left_out' => 'silent' ) ), $this->answers( 200, 'GET', '/sendungen/folgen/{new}' )['videos']['left_out'] ); // phpcs:ignore WordPress.Arrays
		$this->assertNotNull( Queue::media( $id ) );
	}

	public function test_export_names_the_videos_and_import_shows_the_gap(): void {
		$film = $this->film();
		$show = $this->ids['show'];
		Videos::save( $show, array( array( 'id' => $film, 'title' => 'Geheim Video', 'place' => 'close', 'fit' => 'crop' ) ) ); // phpcs:ignore WordPress.Arrays
		$file  = Export::data();
		$mine  = current( array_filter( $file['shows'], static fn( array $entry ): bool => 'Geheim Show' === $entry['title'] ) );
		$entry = $mine['videos'][0];
		$this->assertArrayNotHasKey( 'id', $entry );
		$this->assertSame( array( 'Geheim Video', 'close', 'crop' ), array( $entry['title'], $entry['place'], $entry['fit'] ) );

		// Here the show has the video.
		$this->assertIsArray( Import::from_json( (string) wp_json_encode( $file ) ) );
		$this->assertSame( $film, Videos::get( $show )[0]['id'] );

		// Elsewhere it is a gap that keeps its name, also while another entry is changed.
		Videos::save( $show, array() );
		$this->assertIsArray( Import::from_json( (string) wp_json_encode( $file ) ) );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$data = $this->answers( 200, 'GET', '/sendungen/{show}' )['videos'];
		$this->assertSame( array( 0, 'Geheim Video', 'close' ), array( $data['list'][0]['id'], $data['list'][0]['title'], $data['list'][0]['place'] ) );
		$this->assertStringContainsString( 'Geheim Video', $data['problems'][0]['message'] );
		$list = array( $data['list'][0], array( 'id' => $film ) );
		$this->assertSame( array( 0, $film ), array_column( $this->answers( 200, 'POST', '/sendungen/{show}/videos', array( 'videos' => $list ) )['videos']['list'], 'id' ) );
	}
}

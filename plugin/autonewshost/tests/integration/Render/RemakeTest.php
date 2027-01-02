<?php
/**
 * A clip that is made again after its episode was finished.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Approval\Episode;
use Autonewshost\Data\Episodes;
use Autonewshost\Episode\PostType as EpisodePost;
use Autonewshost\Episode\Publisher;
use Autonewshost\Episode\Record;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clips;
use Autonewshost\Render\Avatar\Module as Avatar;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\Module;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;

require_once __DIR__ . '/ClipsCase.php';
require_once __DIR__ . '/ApprovedEpisode.php';

/**
 * From the approval over the post to the exchanged video, with the real queue.
 */
class RemakeTest extends ClipsCase {

	use ApprovedEpisode;

	private Episode $episode;

	/** @var array<string,int> How often an action was fired. */
	private array $fired = array();

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		EpisodePost::register();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		add_filter( 'anh_renderers', static fn(): array => array( new TalkRenderer() ), 100 );
		add_filter(
			'anh_render_presenter',
			fn(): array => array(
				'name'             => 'Alex',
				'voice'            => 'de_DE-thorsten-medium',
				'image_attachment' => $this->picture( self::RED ),
			),
			99
		);
		Module::register();
		Avatar::register();
		$this->fired = array();
		foreach ( array( 'anh_episode_rendered', 'anh_episode_published', 'anh_episode_media_replaced' ) as $action ) {
			add_action(
				$action,
				function () use ( $action ): void {
					$this->fired[ $action ] = ( $this->fired[ $action ] ?? 0 ) + 1;
				}
			);
		}
	}

	/** Render runs, one after the other. */
	private function runs( int $number ): void {
		while ( $number-- > 0 ) {
			$this->later();
			$this->runner()->run();
		}
	}

	/** State of the clips of the episode. */
	private function clip_state(): array {
		return Production::read( $this->episode->id );
	}

	/** An approved episode whose second clip is black, finished and with a post. */
	private function finished( string $fault = 'black' ): void {
		$this->service->faults = array_filter( array( 'video-2' => $fault ) );
		$this->episode         = $this->approved();
		$this->runs( 8 );
		$this->assertNotNull( Queue::media( $this->episode->id ), (string) wp_json_encode( $this->clip_state() ) );
		$this->assertGreaterThan( 0, ( new Publisher( $this->source(), $this->ai() ) )->publish( $this->episode->id ) );
	}

	/** Clicks as somebody who has just looked at the page. */
	private function click( int $clip = 2 ) {
		$shown = Clips::of( $this->episode->id )['clips'][ $clip - 1 ];
		return Clips::again( $this->episode->id, $clip, $shown['round'], (float) $shown['price'] );
	}

	private function change( array $change ): void {
		update_option( AvatarRenderer::PREFIX . $this->episode->id, $change + $this->clip_state(), false );
	}

	public function test_an_episode_without_a_substitute_leaves_no_files(): void {
		$this->finished( '' );
		$this->assertSame( array(), $this->folders() );
		$this->assertSame( array(), Production::kept() );
		$shown = Clips::of( $this->episode->id );
		$this->assertSame( array( Clips::FINISHED, 0 ), array( $shown['state'], $shown['until'] ) );
		$this->assertSame( array( null ), array_unique( array_column( $shown['clips'], 'price' ) ) );
		$this->assertSame( 'passed', $shown['clips'][0]['check'][0]['result'], 'The result stays.' );
		$this->assertSame( array(), Clips::frames( $this->episode->id, 1 ) );
		$this->assertWPError( Clips::again( $this->episode->id, 1, 0, 1.0 ) );
	}

	public function test_a_clip_is_made_again_and_the_video_is_exchanged(): void {
		$this->real();
		$this->finished();
		$orders = count( $this->service->videos );
		$costs  = count( self::costs() );
		$old    = Queue::media( $this->episode->id );
		$post   = Episodes::get( $this->episode->id )['post_id'];
		$words  = file_get_contents( get_attached_file( $old['subtitles_id'] ) );
		$shown  = Clips::of( $this->episode->id );
		$this->assertSame( Clips::FINISHED, $shown['state'] );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, $shown['until'], 60 );
		$this->assertSame( array( 'replaced', 'check', 4 ), array( $shown['clips'][1]['state'], $shown['clips'][1]['still'], $shown['clips'][1]['frames'] ) );
		$this->assertGreaterThan( 0, $shown['clips'][1]['price'] );
		$this->assertNull( $shown['clips'][0]['price'], 'A good clip of a finished episode is not made again.' );
		$frames = Clips::frames( $this->episode->id, 2 );
		$this->assertCount( 4, $frames );
		$this->assertStringStartsWith( 'data:image/jpeg;base64,/9j/', $frames[0] );

		$this->runs( 2 );
		$this->assertCount( $orders, $this->service->videos, 'Nothing is ordered without a click.' );
		$this->assertWPError( Clips::again( $this->episode->id, 1, 0, 0.5 ) );
		$this->assertWPError( Clips::again( $this->episode->id, 2, 0, 0.01 ), 'Another price.' );

		$this->assertTrue( $this->click() );
		$this->assertSame( Clips::REMAKING, Clips::of( $this->episode->id )['state'] );
		$this->assertWPError( $this->click(), 'Twice.' );
		$this->runs( 1 );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertSame( $old, Queue::media( $this->episode->id ) );
		$this->runs( 4 );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertCount( $costs + 1, self::costs() );

		$new = Queue::media( $this->episode->id );
		$this->assertNotSame( $old['checksum'], $new['checksum'] );
		$this->assertSame( hash_file( 'sha256', get_attached_file( $new['attachment_id'] ) ), $new['checksum'] );
		$this->assertSame( $words, file_get_contents( get_attached_file( $new['subtitles_id'] ) ) );
		$this->assertSame( array( $new['attachment_id'], $new['subtitles_id'] ), Episodes::get( $this->episode->id )['media_ids'] );
		$this->assertSame( $new, Record::get( $post )['media'] );
		$this->assertSame( 'true', get_post_meta( $new['attachment_id'], 'anh_ai_generated', true ) );
		$this->assertFileExists( get_attached_file( $old['attachment_id'] ), 'A message may link to it.' );
		$length = static fn( array $media ): string => self::probe( get_attached_file( $media['attachment_id'] ), 'stream=duration,width,height' );
		$this->assertSame( $length( $old ), $length( $new ) );

		// Nothing is announced again, and the files are gone.
		$this->assertSame( array( 1, 1 ), array( $this->fired['anh_episode_rendered'], $this->fired['anh_episode_media_replaced'] ) );
		$this->assertLessThanOrEqual( 1, $this->fired['anh_episode_published'] ?? 0 );
		$this->assertSame( array( array(), array() ), array( $this->folders(), Production::kept() ) );
		$shown = Clips::of( $this->episode->id );
		$this->assertSame( array( Clips::FINISHED, 'done', null ), array( $shown['state'], $shown['clips'][1]['state'], $shown['clips'][1]['price'] ) );
	}

	/** @return array<string,array{0:string}> */
	public static function failures(): array {
		return array(
			'the service fails'     => array( 'service' ),
			'the check fails again' => array( 'check' ),
		);
	}

	/**
	 * @dataProvider failures
	 */
	public function test_the_substitute_stays_if_the_new_clip_is_no_good( string $why ): void {
		$this->finished();
		$old   = Queue::media( $this->episode->id );
		$until = $this->clip_state()['until'];
		$next  = 'video-' . ( count( $this->service->videos ) + 1 );
		'service' === $why ? $this->service->broken[ $next ] = 'broken secret-key' : $this->service->faults[ $next ] = 'frozen';
		$this->assertTrue( $this->click() );
		$this->runs( 5 );
		$orders = count( $this->service->videos );
		$this->assertSame( $next, 'video-' . $orders );
		$this->assertSame( $old, Queue::media( $this->episode->id ) );
		$this->assertArrayNotHasKey( 'anh_episode_media_replaced', $this->fired );
		$shown = Clips::of( $this->episode->id );
		$this->assertSame( array( Clips::FINISHED, $until, 'replaced', $why ), array( $shown['state'], $shown['until'], $shown['clips'][1]['state'], $shown['clips'][1]['still'] ) );
		$this->assertStringNotContainsString( 'secret-key', (string) wp_json_encode( $shown ) );
		// One more try is possible.
		$this->assertTrue( $this->click() );
		$this->runs( 4 );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertNotSame( $old['checksum'], Queue::media( $this->episode->id )['checksum'] );
	}

	public function test_after_the_deadline_nothing_is_made_and_the_files_go(): void {
		$this->finished();
		$orders = count( $this->service->videos );
		$price  = Clips::of( $this->episode->id )['clips'][1]['price'];
		$this->change( array( 'until' => time() - 1 ) );
		$error = Clips::again( $this->episode->id, 2, 0, $price );
		$this->assertWPError( $error );
		$this->assertSame( Clips::CLOSED, $error->get_error_code() );
		// Even a click that is noted already comes too late.
		Production::ask_again( $this->episode->id, 1, 0, 10000000 );
		$this->runs( 1 );
		$this->assertCount( $orders, $this->service->videos );
		$this->assertSame( array( array(), array(), array() ), array( $this->folders(), Production::kept(), Production::clicks( $this->episode->id ) ) );
		$this->assertSame( 'replaced', Clips::of( $this->episode->id )['clips'][1]['state'] );
	}

	public function test_an_order_that_is_out_at_the_deadline_is_still_taken(): void {
		$this->finished();
		$old                   = Queue::media( $this->episode->id );
		$next                  = 'video-' . ( count( $this->service->videos ) + 1 );
		$this->service->busy[] = $next;
		$this->click();
		$this->runs( 2 );
		$this->change( array( 'until' => time() - 60 ) );
		$this->runs( 1 );
		$this->assertNotSame( array(), $this->folders() );
		$this->service->busy = array();
		$this->runs( 3 );
		$this->assertNotSame( $old['checksum'], Queue::media( $this->episode->id )['checksum'] );
		$this->assertSame( array(), $this->folders() );
	}

	public function test_an_order_that_never_arrives_is_given_up(): void {
		$this->finished();
		$this->service->all_busy = true;
		$this->click();
		$this->runs( 2 );
		$this->change( array( 'until' => time() - 2 * DAY_IN_SECONDS ) );
		$this->runs( 1 );
		$this->assertCount( 1, $this->service->cancelled );
		$this->assertSame( array(), $this->folders() );
		$this->assertSame( 'replaced', Clips::of( $this->episode->id )['clips'][1]['state'] );
	}

	public function test_limits_hold_after_the_end_as_well(): void {
		$this->finished();
		$orders = count( $this->service->videos );
		$this->on( AvatarRenderer::spent() / 1000000 );
		$error = $this->click();
		$this->assertWPError( $error );
		$this->assertStringContainsString( 'daily limit', $error->get_error_message() );
		// The limit is reached between the click and the order.
		$this->on();
		$this->assertTrue( $this->click() );
		$this->on( AvatarRenderer::spent() / 1000000 );
		$this->runs( 2 );
		$this->assertCount( $orders, $this->service->videos );
		$shown = Clips::of( $this->episode->id );
		$this->assertSame( Clips::REMAKING, $shown['state'] );
		$this->assertStringContainsString( 'daily limit', $shown['message'] );
		$this->on();
		$this->runs( 4 );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertArrayHasKey( 'anh_episode_media_replaced', $this->fired );
	}

	public function test_a_withdrawn_episode_gets_no_new_clip(): void {
		$this->finished();
		$old                     = Queue::media( $this->episode->id );
		$orders                  = count( $this->service->videos );
		$this->service->all_busy = true;
		$this->click();
		$this->runs( 1 );
		Episodes::update( $this->episode->id, array( 'approved_at' => 0 ) );
		$GLOBALS['wpdb']->update( Autonewshost\Data\Schema::table( 'episodes' ), array( 'status' => 'draft' ), array( 'id' => $this->episode->id ) ); // phpcs:ignore WordPress.DB
		$this->service->all_busy = false;
		$this->runs( 2 );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertCount( 1, $this->service->cancelled );
		$this->assertArrayNotHasKey( 'anh_episode_media_replaced', $this->fired );
		$this->assertSame( Clips::STOPPED, Clips::of( $this->episode->id )['state'] );
		$this->assertWPError( Clips::again( $this->episode->id, 2, 1, 1.0 ) );
		$this->assertFileExists( get_attached_file( $old['attachment_id'] ) );
	}

	public function test_an_abort_after_the_order_does_not_order_again(): void {
		$this->finished();
		$orders = count( $this->service->videos );
		$seen   = null;
		add_action(
			'update_option_' . AvatarRenderer::PREFIX . $this->episode->id,
			static function ( $old, $value ) use ( &$seen ): void {
				$piece = $value['pieces'][1];
				$seen  = 'open' === $piece['state'] && Autonewshost\Render\Avatar\Clip::SENDING === $piece['clip']['step'] ? $value : $seen;
			},
			10,
			2
		);
		$this->click();
		$this->runs( 1 );
		$this->assertCount( $orders + 1, $this->service->videos );
		update_option( AvatarRenderer::PREFIX . $this->episode->id, $seen, false );
		$this->runs( 3 );
		$this->assertCount( $orders + 1, $this->service->videos, 'An order nobody knows about is not sent again.' );
		$clip = Clips::of( $this->episode->id )['clips'][1];
		$this->assertSame( 'replaced', $clip['state'] );
		$this->assertStringContainsString( 'interrupted', $clip['error'] );
	}
}

<?php
/**
 * Short videos inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status as EpisodeStatus;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Reel\Dispatch;
use Autonewshost\Reel\Order;
use Autonewshost\Reel\Reels;
use Autonewshost\Reel\Runner;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\OpenHands\Renderer as OpenHands;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger;
use Autonewshost\Social\Core\Publisher;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';
require_once dirname( __DIR__ ) . '/Render/FakeOpenHands.php';
require_once dirname( __DIR__ ) . '/Social/Core/MockChannel.php';

/**
 * Request, job, stored video, refusals and rights.
 */
class ReelTest extends WP_UnitTestCase {

	private const TITLE = 'Die Brücke in Salzburg ist wieder offen';

	private int $newsroom;

	private MockRenderer $renderer;

	private MockChannel $channel;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->renderer = new MockRenderer();
		$this->channel  = new class() extends MockChannel {
			public function id(): string {
				return 'mastodon';
			}
		};
		add_filter( 'anh_renderers', fn(): array => array( $this->renderer ) );
		add_filter( 'anh_reel_renderers', fn(): array => array( 'mock' ) );
		$this->renderer->result = static fn( RenderJob $job ): Result => self::video( $job );
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( $this->attachments() as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private static function video( RenderJob $job, string $file = 'reel.mp4', ?array $disclosure = null ): Result {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$copy = wp_tempnam( 'reel.mp4' );
		copy( __DIR__ . '/' . $file, $copy );
		return Result::file( $copy, 'media.mp4', MockRenderer::vtt( $job ), $disclosure ?? $job->disclosure );
	}

	private function source(): ArrayEventSource {
		return new ArrayEventSource(
			array(
				new Event(
					1,
					title: self::TITLE,
					summary: self::TITLE . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
					status: 'checked',
					rating: 'multiple',
					last_at: time() - 600,
					publisher_count: 2,
					post_id: 101,
					language: 'de'
				),
			),
			array(
				1 => array(
					new Claim(
						1,
						1,
						text: self::TITLE,
						rating: 'multiple',
						evidence: array(
							array(
								'source_id' => 1,
								'stance'    => 'supports',
								'quote'     => self::TITLE,
							),
						)
					),
				),
			),
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	private function runner(): Runner {
		return new Runner( $this->source(), $this->ai() );
	}

	/**
	 * @param array<string,mixed> $fields   More fields of the show.
	 * @param int[]               $speakers Who speaks the frame and who the stories; empty for one presenter.
	 */
	private function approved( array $fields = array(), array $speakers = array() ): Episode {
		$show_id = (int) Template::save(
			$fields + array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		$source  = $this->source();
		$show    = Template::get( $show_id );
		$id      = Episodes::create( $show_id );
		$chosen  = ( new Selector( $source ) )->select( $show, new DateTimeImmutable() );
		$script  = ( new Writer( $source, $this->ai() ) )->write( $chosen, array( 'approval' => Policy::level( $show, false ) ) + $show );
		if ( $speakers ) {
			$script = $script->with_segments(
				array_map( static fn( Segment $s ): Segment => $s->spoken_by( $speakers[ 'story' === $s->type ? 1 : 0 ] ), $script->segments )
			);
		}
		$prints = array();
		foreach ( $chosen->items as $item ) {
			$prints[ $item->event->id ] = Rules::fingerprint( $item->event, $source->claims( $item->event->id ) );
		}
		Store::write(
			$id,
			array(
				'script'   => $script->to_array(),
				'seconds'  => 60,
				'material' => $prints,
			)
		);
		Episodes::set_script( $id, $script->hash() );
		$decision = ( new Engine( $source, $this->ai() ) )->decide( Episode::load( $id ) );
		$this->assertSame( EpisodeStatus::APPROVED, $decision->status, implode( ',', $decision->reasons ) );
		return Episode::load( $id );
	}

	private function later(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'jobs' ) . ' SET available_at = %d WHERE status = %s', time() - 1, Jobs::QUEUED ) ); // phpcs:ignore WordPress.DB
	}

	private function attachments(): array {
		return get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
	}

	public function test_request_renders_and_stores_the_reel(): void {
		$e   = $this->approved();
		$job = $this->runner()->request( $e->id, 1 );
		$this->assertIsInt( $job );
		$this->assertSame( $job, $this->runner()->request( $e->id, 1 ), 'Asking twice adds nothing.' );
		$this->assertSame( 1, $this->runner()->run() );

		$sent = $this->renderer->jobs[0];
		$this->assertSame( 'reel', $sent->disclosure['kind'] );
		$this->assertCount( 1, $sent->segments );
		$this->assertStringStartsWith( $sent->disclosure['spoken'] . ' ', $sent->segments[0]['text'] );
		$this->assertSame( 1, substr_count( $sent->segments[0]['text'], $sent->disclosure['spoken'] ) );
		$this->assertStringContainsString( 'Stadtblatt', $sent->segments[0]['text'] );
		$this->assertSame( 'Stadtblatt', $sent->sources[0]['publisher'] );

		$media = Reels::media( $e->id, 1 );
		$this->assertNotNull( $media );
		$id = $media['attachment_id'];
		$this->assertSame( 'video/mp4', get_post_mime_type( $id ) );
		$this->assertSame( (string) $e->id, get_post_meta( $id, '_anh_episode_id', true ) );
		$this->assertSame( 'true', get_post_meta( $id, 'anh_ai_generated', true ) );
		$this->assertSame( $sent->disclosure['description'], get_post_field( 'post_content', $id ) );
		$this->assertNotSame( 0, $media['subtitles_id'] );
		$this->assertSame( Jobs::DONE, Jobs::get( $job )['status'] );
	}

	public function test_the_reel_is_spoken_by_whoever_speaks_the_story(): void {
		$second = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite Stimme',
				'voice'       => '',
			)
		);
		$e      = $this->approved( array(), array( Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id, $second ) );
		$this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		$job = $this->renderer->jobs[0]->to_array();
		// The voice this person has in the whole episode, where the first one took the default.
		$this->assertSame(
			array(
				'name'  => 'Zweite Stimme',
				'voice' => 'de_DE-kerstin-medium',
			),
			$job['presenter']
		);
		$this->assertArrayNotHasKey( 'co_presenters', $job );
		$this->assertArrayNotHasKey( 'presenter', $job['segments'][0] );
	}

	/**
	 * @dataProvider bad_results
	 *
	 * @param string $file       Video.
	 * @param bool   $disclosure Whether the right disclosure comes with it.
	 */
	public function test_refused_results_leave_nothing( string $file, bool $disclosure ): void {
		$e                      = $this->approved();
		$this->renderer->result = static fn( RenderJob $job ): Result => self::video( $job, $file, $disclosure ? null : Label::for( Label::KIND_EPISODE, $job->disclosure ) );
		$job                    = $this->runner()->request( $e->id, 1 );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->runner()->run();
			$this->later();
		}
		$this->assertSame( Jobs::FAILED, Jobs::get( $job )['status'] );
		$this->assertSame( State::FAILED, Reels::state( $e->id, 1 )['status'] );
		$this->assertSame( array(), $this->attachments() );
		// A new request starts over.
		$this->assertNotSame( $job, $this->runner()->request( $e->id, 1 ) );
	}

	public static function bad_results(): array {
		return array(
			'landscape'          => array( 'landscape.mp4', true ),
			'episode disclosure' => array( 'reel.mp4', false ),
		);
	}

	public function test_withdrawn_approval_cancels_the_work(): void {
		$e                     = $this->approved();
		$this->renderer->state = Status::RUNNING;
		$job                   = $this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		global $wpdb;
		$wpdb->update( Schema::table( 'episodes' ), array( 'status' => EpisodeStatus::DISCARDED ), array( 'id' => $e->id ) ); // phpcs:ignore WordPress.DB
		$this->later();
		$this->runner()->run();
		$this->assertSame( Jobs::CANCELLED, Jobs::get( $job )['status'] );
		$this->assertSame( array( 'mock-1' ), $this->renderer->cancelled );
		$this->assertNull( Reels::media( $e->id, 1 ) );
		$this->assertWPError( $this->runner()->request( $e->id, 1 ) );
	}

	public function test_without_a_renderer_the_job_waits(): void {
		$e                  = $this->approved();
		$this->renderer->ok = false;
		$job                = $this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		$this->assertSame( Jobs::QUEUED, Jobs::get( $job )['status'] );
		$this->assertSame( 0, Jobs::get( $job )['attempts'] );
		$this->assertSame( array(), $this->renderer->jobs );
		$this->assertNotSame( '', Reels::state( $e->id, 1 )['error'] );
	}

	/**
	 * A finished reel of a show with social media, and a switched on test channel.
	 */
	private function reel_on_channel( string $level ): Episode {
		add_filter(
			'anh_social_channels',
			fn(): array => array( $this->channel )
		);
		add_filter( 'anh_social_reel_channels', static fn(): array => array( 'mastodon' ) );
		Config::set( 'mastodon', true, $level );
		Config::set_field( $this->channel, 'server', 'https://social.example' );
		Config::set_field( $this->channel, 'token', 'TOKEN' );
		$e = $this->approved( array( 'channels' => array( 'social' ) ) );
		$this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		return $e;
	}

	private function dispatch(): Dispatch {
		return new Dispatch( $this->source(), $this->ai(), new Publisher( $this->source(), $this->ai() ) );
	}

	private function publish(): void {
		( new Publisher( $this->source(), $this->ai() ) )->run();
	}

	public function test_a_reel_waits_for_a_person_by_default(): void {
		$e    = $this->reel_on_channel( Config::MANUAL );
		$name = Ledger::name( $e->id, 'mastodon', 'r1' );

		$this->assertSame( array( $name ), $this->dispatch()->run() );
		$this->assertSame( array(), $this->dispatch()->run() );
		$this->publish();

		$record = Ledger::get( $name );
		$this->assertSame( Ledger::WAITING, $record['state'] );
		$this->assertSame( 'reel', $record['kind'] );
		$this->assertSame( Reels::media( $e->id, 1 )['attachment_id'], $record['attachment_id'] );
		$this->assertStringContainsString(
			Label::for(
				Label::KIND_REEL,
				array(
					'language'      => 'de',
					'auto_approved' => true,
				)
			)['short'],
			$record['text']
		);
		$this->assertStringContainsString( self::TITLE, $record['text'] );
		$this->assertSame( array(), $this->channel->published );
	}

	public function test_an_automatic_channel_gets_the_video_once(): void {
		$this->reel_on_channel( Config::AUTO );
		$this->dispatch()->run();
		$this->publish();
		$this->assertSame( array(), $this->dispatch()->run() );
		$this->publish();

		$this->assertCount( 1, $this->channel->published );
		$this->assertSame( 'video/mp4', $this->channel->published[0]->mime );
		$this->assertFileExists( $this->channel->published[0]->file );
	}

	/**
	 * A second newsroom, with or without an account of its own on the test channel.
	 */
	private function second_newsroom( bool $own_account ): int {
		$sport = (int) Repository::save_newsroom( array( 'name' => 'Sport' ) );
		foreach ( Repository::staff( $this->newsroom ) as $member ) {
			Repository::save_staff(
				array(
					'newsroom_id' => $sport,
					'role'        => $member->role,
					'name'        => $member->name,
				)
			);
		}
		if ( $own_account ) {
			Connections::save(
				new Connection(
					'',
					'social-mastodon',
					'Sport account',
					true,
					settings: array(
						'server' => 'https://sport.example',
						'token'  => 'TOKEN-SPORT',
					),
					newsrooms: array( $sport )
				)
			);
		}
		return $sport;
	}

	/**
	 * @dataProvider accounts
	 *
	 * @param bool $own_account Whether the second newsroom has an account of its own.
	 * @param bool $sent        Whether the first reel is online before the second is planned.
	 */
	public function test_the_gap_counts_for_each_account( bool $own_account, bool $sent ): void {
		$first = $this->reel_on_channel( Config::AUTO );
		$sport = $this->second_newsroom( $own_account );
		$now   = time();
		$this->dispatch()->run( $now );
		if ( $sent ) {
			$this->publish();
		}
		$second = $this->approved(
			array(
				'channels'    => array( 'social' ),
				'newsroom_id' => $sport,
			)
		);
		$this->runner()->request( $second->id, 1 );
		$this->runner()->run();
		$this->dispatch()->run( $now );

		$planned = static fn( Episode $e ): int => Ledger::get( Ledger::name( $e->id, 'mastodon', 'r1' ) )['not_before'];
		$this->assertSame( $now, $planned( $first ) );
		$this->assertSame( $own_account ? $now : $now + 15 * MINUTE_IN_SECONDS, $planned( $second ) );
	}

	public static function accounts(): array {
		return array(
			'two accounts'           => array( true, false ),
			'two accounts, one sent' => array( true, true ),
			'the same account'       => array( false, false ),
			'the same account, sent' => array( false, true ),
		);
	}

	public function test_a_channel_only_one_newsroom_uses_gets_only_its_reels(): void {
		$first = $this->reel_on_channel( Config::MANUAL );
		remove_all_filters( 'anh_social_reel_channels' );
		Config::set( 'mastodon', false, Config::MANUAL );
		$this->assertSame( array(), $this->dispatch()->run() );
		Config::set_own( 'mastodon', $this->newsroom, true, null );
		$this->assertSame( array( Ledger::name( $first->id, 'mastodon', 'r1' ) ), $this->dispatch()->run() );
	}

	public function test_no_post_for_old_reels_other_shows_or_switched_off_channels(): void {
		$e = $this->reel_on_channel( Config::MANUAL );
		$this->assertSame( array(), $this->dispatch()->run( time() + 2 * DAY_IN_SECONDS ) );
		Config::set( 'mastodon', false, Config::MANUAL );
		remove_all_filters( 'anh_social_reel_channels' );
		$this->assertSame( array(), $this->dispatch()->run() );

		Config::set( 'mastodon', true, Config::MANUAL );
		$other = $this->approved( array( 'channels' => array( 'website' ) ) );
		$this->runner()->request( $other->id, 1 );
		$this->runner()->run();
		$this->assertSame( array( Ledger::name( $e->id, 'mastodon', 'r1' ) ), $this->dispatch()->run() );
	}

	public function test_unknown_story_and_missing_right(): void {
		$e = $this->approved();
		$this->assertWPError( $this->runner()->request( $e->id, 99 ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$denied = Order::request( Actor::real( $subscriber ), $this->runner(), $e->id, 1 );
		$this->assertWPError( $denied );
		$this->assertSame( array(), Reels::state( $e->id, 1 ) );
	}

	public function test_openhands_gets_a_reel_job(): void {
		$server = new FakeOpenHands();
		add_filter( 'anh_renderers', static fn(): array => array( new OpenHands( $server ) ), 20 );
		remove_all_filters( 'anh_reel_renderers' );
		$e = $this->approved();
		$this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		$input = $server->input();
		$this->assertSame( 'reel', $input['disclosure']['kind'] );
		$this->assertSame( 'video', $input['format'] );
		$this->assertArrayNotHasKey( 'orientation', $input );
		if ( getenv( 'ANH_DUMP_JOB' ) ) {
			file_put_contents( getenv( 'ANH_DUMP_JOB' ), wp_json_encode( $input ) );
		}
	}

	public function test_a_reel_of_breaking_news_has_the_insert_and_a_text_gets_one_too(): void {
		$e = $this->approved();
		$this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		$this->assertArrayNotHasKey( 'breaking', $this->renderer->jobs[0]->to_array() );

		// The show stays ready, and its episode is out as text only.
		$e = $this->approved();
		Template::save( array( 'format' => 'breaking' ) + Template::get( $e->show_id ), $e->show_id );
		Breaking::save( $e->show_id, true, 15 );
		$this->assertNull( Queue::media( $e->id ) );
		$this->runner()->request( $e->id, 1 );
		$this->runner()->run();
		$this->assertSame( 'Eilmeldung', end( $this->renderer->jobs )->to_array()['breaking'] );
		$this->assertNotNull( Reels::media( $e->id, 1 ) );
	}
}

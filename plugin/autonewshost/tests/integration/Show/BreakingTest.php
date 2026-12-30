<?php
/**
 * Breaking news shows that stay ready: people, ways to an episode, the text and the reserve.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.DB -- test files.

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Status as EpisodeStatus;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Disclosure\Label;
use Autonewshost\Episode\Broadcasts;
use Autonewshost\Episode\Module as EpisodeModule;
use Autonewshost\Episode\Playlist;
use Autonewshost\Episode\PostType as EpisodePostType;
use Autonewshost\Episode\Publisher;
use Autonewshost\Episode\Record;
use Autonewshost\Episode\StructuredData;
use Autonewshost\Episode\View;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Maintenance\Withdrawal;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Publish\Feed\Rss;
use Autonewshost\Publish\Telegram\Config as TelegramConfig;
use Autonewshost\Publish\Telegram\Sender;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Limits;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Fallback;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Post as SocialPost;
use Autonewshost\Social\Core\Publisher as SocialPublisher;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Staff\Module as StaffModule;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Stats\Report;
use Autonewshost\Usage\Budget;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';
require_once dirname( __DIR__ ) . '/Render/MockAvatarDriver.php';
require_once dirname( __DIR__ ) . '/Render/MockExpressiveDriver.php';
require_once dirname( __DIR__ ) . '/Social/Core/MockChannel.php';

/**
 * Nothing leaves the test; Telegram is answered here.
 */
class BreakingTest extends WP_UnitTestCase {

	private const TITLE = 'Die Brücke in Salzburg ist gesperrt';

	private int $newsroom;

	private int $first;

	private int $deputy;

	/** @var Autonewshost\Render\Core\Renderer[] The preferred one first. */
	private array $renderers = array();

	/** @var array<int,array{method:string,body:mixed}> */
	private array $calls = array();

	/** @var int[] Episodes something was told to be published. */
	private array $published = array();

	private string $verdict = '';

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
		foreach ( Repository::staff( $this->newsroom, Roles::PRESENTER ) as $member ) {
			Repository::save_staff(
				array(
					'id'     => $member->id,
					'active' => false,
				)
			);
		}
		$this->first     = $this->person( 'Erste Person' );
		$this->deputy    = $this->person( 'Zweite Person' );
		$this->renderers = array( new MockRenderer( 'openhands' ), new MockRenderer( 'local' ) );
		$this->calls     = array();
		$this->published = array();
		$this->verdict   = '';
		add_filter( 'anh_renderers', fn(): array => $this->renderers, 99 );
		add_action(
			'anh_episode_published',
			function ( $id ): void {
				$this->published[] = (int) $id;
			}
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->calls[] = array(
					'method' => basename( (string) $url ),
					'body'   => $args['body'],
				);
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"ok":true,"result":{"message_id":77}}',
					'headers'  => array(),
				);
			},
			10,
			3
		);
		RenderModule::register();
		EpisodeModule::register();
		StaffModule::register();
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	/** Somebody with a voice and a drawn figure. */
	private function person( string $name, string $voice = 'de_DE-thorsten-medium' ): int {
		$id = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => $name,
				'voice'       => $voice,
			)
		);
		Looks::save( $id, Looks::FIGURES[0], Looks::MOUTH );
		return $id;
	}

	private function voice( int $id, string $voice ): void {
		Repository::save_staff(
			array(
				'id'    => $id,
				'voice' => $voice,
			)
		);
	}

	/**
	 * A breaking news show with person and deputy.
	 *
	 * @param string[] $channels Channels.
	 */
	private function show( bool $on = true, array $channels = array( 'website', 'telegram', 'feed' ), string $format = 'breaking' ): int {
		$show = (int) Template::save(
			array(
				'title'       => 'Eilmeldung',
				'newsroom_id' => $this->newsroom,
				'format'      => $format,
				'language'    => 'de',
				'channels'    => $channels,
			)
		);
		Budget::save( $show, '100', '' );
		Presenters::save_show( $show, array( $this->first, $this->deputy ), Rotation::FIXED );
		if ( $on ) {
			Breaking::save( $show, true, Breaking::MINUTES );
		}
		return $show;
	}

	private function source(): ArrayEventSource {
		$claim = new Claim(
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
			),
			editorial_verdict: $this->verdict
		);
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
					breaking: true,
					breaking_at: time() - 600,
					language: 'de',
					url: 'https://example.org/event-1'
				),
			),
			array( 1 => array( $claim ) ),
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	/** Triggers an episode; the rules approve it at once unless the show wants a person. */
	private function trigger( int $show ): Episode {
		$job = Jobs::enqueue(
			Schedule::JOB,
			array(
				'show_id'  => $show,
				'trigger'  => 'breaking',
				'event_id' => 1,
			)
		);
		( new Producer( $this->source(), $this->ai() ) )->run();
		$ids = $GLOBALS['wpdb']->get_col( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . Schema::table( 'episodes' ) . ' WHERE show_id = %d ORDER BY id DESC', $show ) );
		$this->assertNotEmpty( $ids, (string) wp_json_encode( Jobs::get( $job ) ) );
		return Episode::load( (int) $ids[0] );
	}

	private function approved( int $show ): Episode {
		$e = $this->trigger( $show );
		$this->assertSame( EpisodeStatus::APPROVED, $e->status, (string) wp_json_encode( Log::of( 'episode', $e->id ) ) );
		return $e;
	}

	private function run_renderers( int $times = 1, bool $later = true ): void {
		for ( $i = 0; $i < $times; $i++ ) {
			if ( $later ) {
				$GLOBALS['wpdb']->query( 'UPDATE ' . Schema::table( 'jobs' ) . " SET available_at = 0 WHERE status = 'queued'" );
			}
			( new Runner( $this->source(), $this->ai() ) )->run();
		}
	}

	private function publisher(): Publisher {
		return new Publisher( $this->source(), $this->ai() );
	}

	/** Moves the approval into the past, with its render state, as if the time had gone by. */
	private function minutes_later( Episode $e, int $minutes ): void {
		$row   = Episodes::get( $e->id );
		$state = State::read( $e->id );
		$at    = $row['approved_at'] - $minutes * MINUTE_IN_SECONDS;
		$GLOBALS['wpdb']->update( Schema::table( 'episodes' ), array( 'approved_at' => $at ), array( 'id' => $e->id ) );
		if ( $state ) {
			State::reset( $e->id, array( 'key' => State::key( $row['script_hash'], $at ) ) + $state );
			$payload = array( 'approved_at' => $at ) + Jobs::get( (int) $state['job_id'] )['payload'];
			$GLOBALS['wpdb']->update( Schema::table( 'jobs' ), array( 'payload' => wp_json_encode( $payload ) ), array( 'id' => $state['job_id'] ) );
		}
		$meta = get_post_meta( $e->show_id, Breaking::META, true );
		if ( $meta ) {
			update_post_meta( $e->show_id, Breaking::META, array( 'since' => 0 ) + $meta );
		}
	}

	private function post_of( Episode $e ): int {
		return (int) Episodes::get( $e->id )['post_id'];
	}

	/** @return string[] */
	private function actions( Episode $e ): array {
		return array_column( Log::of( 'episode', $e->id, 500 ), 'action' );
	}

	private function count_of( Episode $e, string $action ): int {
		return count( array_keys( $this->actions( $e ), $action, true ) );
	}

	public function test_it_is_off_for_existing_shows(): void {
		$show = $this->show( false );
		$this->assertSame( array( 'on' => false, 'minutes' => 15, 'since' => 0 ), Breaking::get( $show ) ); // phpcs:ignore WordPress.Arrays
		$this->renderers[0]->refuses = new RenderLimit( 'limit reached' );
		$e                           = $this->approved( $show );
		$this->run_renderers();
		$this->minutes_later( $e, 600 );
		$this->publisher()->sync();
		$this->assertSame( 0, $this->post_of( $e ) );
		$this->assertSame( array(), $this->renderers[1]->jobs, 'It waits as before.' );
		$this->assertNotContains( 'triggered', $this->actions( $e ) );
		$this->assertArrayNotHasKey( 'text_at', State::read( $e->id ) );
	}

	public function test_only_a_breaking_news_format_counts(): void {
		$show = $this->show( true, array( 'website' ), 'short' );
		$this->assertFalse( Breaking::applies( Template::get( $show ) ) );
		$e = $this->approved( $show );
		$this->run_renderers();
		$job = $this->renderers[0]->jobs[0];
		$this->assertSame( '', $job->breaking );
		$this->assertArrayNotHasKey( 'breaking', $job->to_array() );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_an_approval_from_before_keeps_waiting(): void {
		$show = $this->show( false );
		$e    = $this->approved( $show );
		$this->minutes_later( $e, 60 );
		Breaking::save( $show, true, 15 );
		$this->assertFalse( Fallback::due( $e->id ) );
		$this->publisher()->sync();
		$this->assertSame( 0, $this->post_of( $e ) );
	}

	public function test_the_job_carries_the_words_of_the_insert(): void {
		$e = $this->approved( $this->show() );
		$this->run_renderers();
		$job = $this->renderers[0]->jobs[0];
		$this->assertSame( 'Eilmeldung', $job->breaking );
		$this->assertSame( 'Eilmeldung', $job->to_array()['breaking'] );
		$this->assertSame( 'Erste Person', $job->presenter['name'] );
		$this->assertContains( 'triggered', $this->actions( $e ) );
		$this->assertInstanceOf( RenderJob::class, $job );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function gaps(): array {
		return array(
			'nothing'          => array( '', 'Erste Person' ),
			'voice'            => array( 'voice', 'Zweite Person' ),
			'day off'          => array( 'day', 'Zweite Person' ),
			'both lack it all' => array( 'both', 'Erste Person' ),
		);
	}

	/** @dataProvider gaps */
	public function test_the_deputy_takes_over_before_the_text_is_written( string $gap, string $name ): void {
		$show = $this->show();
		if ( 'voice' === $gap || 'both' === $gap ) {
			$this->voice( $this->first, 'en_US-lessac-medium' );
			$this->assertSame( array( Readiness::VOICE ), Readiness::lacks( $this->first, Template::get( $show ) ) );
		}
		if ( 'both' === $gap ) {
			$this->voice( $this->deputy, 'en_US-lessac-medium' );
		}
		if ( 'day' === $gap ) {
			$today = (int) wp_date( 'N' );
			update_post_meta( $this->first, Presenters::META_WEEKDAYS, array_values( array_diff( range( 1, 7 ), array( $today ) ) ) );
		}
		$e      = $this->approved( $show );
		$stored = Speaker::stored( $e->id );
		$this->assertSame( $name, Repository::member( (int) $stored['id'] )->name, 'Fixed with the text, not with the video.' );
		// Whoever gets a voice after that does not change who presents.
		$this->voice( $this->first, 'de_DE-thorsten-medium' );
		$this->run_renderers();
		$this->assertSame( $name, $this->renderers[0]->jobs[0]->presenter['name'] );
	}

	public function test_start_pictures_are_needed_for_the_deputy_too(): void {
		$people = Needs::people( Template::get( $this->show() ) );
		$this->assertEqualsCanonicalizing( array( $this->first, $this->deputy ), array_keys( $people ) );
		$this->assertSame( $people[ $this->first ], $people[ $this->deputy ] );
		$this->assertNotEmpty( $people[ $this->deputy ] );
	}

	public function test_a_reached_limit_passes_the_job_on_at_once_and_only_once(): void {
		$this->renderers[0]->refuses = new RenderLimit( 'The daily limit of the avatar service is reached.' );
		$e                           = $this->approved( $this->show() );
		$this->run_renderers( 1, false );
		$this->assertCount( 1, $this->renderers[1]->jobs );
		$this->publisher()->sync();
		$this->run_renderers( 3 );
		$this->publisher()->sync();
		$this->assertCount( 1, $this->renderers[1]->jobs );
		$this->assertSame( array( $e->id ), $this->published );
		$this->assertSame( 1, $this->count_of( $e, 'render_passed_on' ) );
		$this->assertNotContains( 'text_instead', $this->actions( $e ) );
		$this->assertFalse( Record::is_text( Record::get( $this->post_of( $e ) ) ) );
	}

	public function test_an_outage_goes_on_with_the_next_one_without_waiting(): void {
		$this->renderers[0]->refuses = new RuntimeException( 'down' );
		$e                           = $this->approved( $this->show() );
		$this->run_renderers( 2, false );
		$this->assertCount( 1, $this->renderers[1]->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_a_renderer_that_starts_to_wait_gives_the_job_away(): void {
		$this->renderers[0]->state = Status::WAITING;
		$e                         = $this->approved( $this->show() );
		$this->run_renderers( 3 );
		$this->assertSame( array( 'openhands-1' ), $this->renderers[0]->cancelled );
		$this->assertCount( 1, $this->renderers[0]->jobs );
		$this->assertCount( 1, $this->renderers[1]->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_missing_credit_passes_breaking_news_on_to_anybody_as_before(): void {
		$this->renderers[0]->state   = Status::WAITING;
		$this->renderers[0]->cause   = Status::NO_CREDIT;
		$this->renderers[1]->formats = array( Availability::AUDIO );
		$e                           = $this->approved( $this->show() );
		$this->run_renderers( 1, false );
		$this->assertCount( 1, $this->renderers[1]->jobs, 'Breaking news also comes as sound only.' );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_a_reached_cost_limit_leaves_this_server_and_then_the_text(): void {
		$show = $this->show();
		$this->approved( $show );
		Budget::save( $show, '0', '' );
		$this->run_renderers();
		$this->assertSame( array(), $this->renderers[0]->jobs );
		$this->assertCount( 1, $this->renderers[1]->jobs );

		$this->renderers = array( new MockRenderer( 'openhands' ) );
		$other           = $this->show();
		$e               = $this->approved( $other );
		Budget::save( $other, '0', '' );
		$this->run_renderers();
		$this->assertSame( array(), $this->renderers[0]->jobs );
		$this->assertTrue( Fallback::due( $e->id ) );
	}

	public function test_without_any_renderer_the_text_is_published_everywhere_and_the_video_replaces_it(): void {
		TelegramConfig::set_token( '123456789:AAbbCCddEEffGGhhIIjjKKllMMnnOOppQQr' );
		TelegramConfig::set_chat( '@testkanal' );
		$this->renderers[0]->ok = false;
		$this->renderers[1]->ok = false;
		$show                   = $this->show();
		$e                      = $this->approved( $show );
		$this->run_renderers( 1, false );
		$this->publisher()->sync();
		$this->publisher()->sync();
		( new Sender( $this->source(), $this->ai() ) )->run();
		( new Sender( $this->source(), $this->ai() ) )->run();

		// The page: words, sources, rating and disclosure.
		$post  = $this->post_of( $e );
		$label = Label::for( Label::KIND_POST, array( 'language' => 'de', 'auto_approved' => true ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'publish', get_post_status( $post ) );
		$this->assertTrue( Record::is_text( Record::get( $post ) ) );
		$this->go_to( get_permalink( $post ) );
		$GLOBALS['post'] = get_post( $post );
		$html            = apply_filters( 'the_content', $GLOBALS['post']->post_content );
		$this->assertStringContainsString( '<div class="anh-text"><p>', $html );
		$this->assertStringContainsString( self::TITLE, $html );
		$this->assertStringContainsString( 'Stadtblatt', $html );
		$this->assertStringContainsString( 'Confirmed by several sources', $html );
		$this->assertStringContainsString( $label['description'], $html );
		$this->assertStringNotContainsString( '<audio', $html );
		$this->assertStringNotContainsString( '<video', $html );
		$this->assertStringNotContainsString( 'Erste Person', $html, 'Nobody presents a text.' );
		$this->assertSame( 'true', get_post_meta( $post, 'anh_ai_generated', true ) );

		// Structured data, list of broadcasts, feeds, statistics, files.
		$data = StructuredData::of( $post );
		$this->assertSame( 'NewsArticle', $data['@type'] );
		$this->assertStringContainsString( self::TITLE, $data['articleBody'] );
		$this->assertSame( $label['description'], $data['description'] );
		$this->assertArrayNotHasKey( 'contentUrl', $data );
		$entry = Playlist::entry( $post );
		$this->assertTrue( $entry['text'] );
		$this->assertFalse( $entry['video'] );
		$this->assertStringContainsString( 'anh-text', Broadcasts::render( array() ) );
		foreach ( array( Rss::PODCAST, Rss::VIDEO ) as $kind ) {
			$feed = Rss::render( $show, $kind );
			$this->assertStringContainsString( '<channel>', $feed );
			$this->assertStringNotContainsString( '<item>', $feed );
		}
		$this->assertCount( 1, Report::episodes( time() - DAY_IN_SECONDS, array( $show ) ) );
		$this->assertSame( array(), Withdrawal::files( $e->id ) );

		// Telegram: one message without a file, with a link to the page.
		$this->assertSame( array( 'sendMessage' ), array_column( $this->calls, 'method' ) );
		$message = is_array( $this->calls[0]['body'] ) ? (string) wp_json_encode( $this->calls[0]['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : (string) $this->calls[0]['body'];
		$this->assertStringContainsString( '@testkanal', $message );
		$this->assertStringContainsString( self::TITLE, $message );
		$this->assertStringContainsString( $label['description'], $message );

		$this->assertSame( 1, $this->count_of( $e, 'published' ) );
		$this->assertSame( 1, $this->count_of( $e, 'text_instead' ) );
		$this->assertSame( array( $e->id ), $this->published );

		// The service is back: the same page, nothing is sent a second time.
		$this->renderers[0]->ok = true;
		$modified               = get_post( $post )->post_date_gmt;
		$this->run_renderers();
		$this->publisher()->sync();
		$this->publisher()->sync();
		( new Sender( $this->source(), $this->ai() ) )->run();
		$this->assertCount( 1, $this->renderers[0]->jobs );
		$this->assertSame( $post, $this->post_of( $e ) );
		$this->assertSame( $modified, get_post( $post )->post_date_gmt );
		$html = View::episode( $post );
		$this->assertStringContainsString( '<audio', $html );
		$this->assertStringNotContainsString( 'class="anh-text"', $html );
		$this->assertStringContainsString( 'Erste Person', $html );
		$this->assertStringContainsString( Label::for( Label::KIND_EPISODE, array( 'language' => 'de', 'auto_approved' => true ) )['description'], $html ); // phpcs:ignore WordPress.Arrays
		$this->assertFalse( Playlist::entry( $post )['text'] );
		$this->assertStringContainsString( '<item>', Rss::render( $show, Rss::PODCAST ) );
		$this->assertSame( 'AudioObject', StructuredData::of( $post )['@type'] );
		$this->assertSame( array( 'sendMessage' ), array_column( $this->calls, 'method' ) );
		$this->assertSame( array( $e->id ), $this->published );
		$this->assertSame( 1, $this->count_of( $e, 'published' ) );
		$this->assertSame( 1, $this->count_of( $e, 'media_added' ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => EpisodePostType::NAME, 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays
	}

	public function test_the_deadline_brings_the_text_while_the_video_is_still_made(): void {
		$this->renderers[0]->state = Status::RUNNING;
		$show                      = $this->show();
		$e                         = $this->approved( $show );
		$this->run_renderers();
		$this->minutes_later( $e, 14 );
		$this->publisher()->sync();
		$this->assertSame( 0, $this->post_of( $e ), 'Not before the deadline.' );
		$this->minutes_later( $e, 1 );
		$this->publisher()->sync();
		$this->assertTrue( Record::is_text( Record::get( $this->post_of( $e ) ) ) );
		$this->renderers[0]->state = Status::DONE;
		$this->run_renderers();
		$this->publisher()->sync();
		$this->assertFalse( Record::is_text( Record::get( $this->post_of( $e ) ) ) );
		$this->assertCount( 1, $this->renderers[0]->jobs, 'The order is not made a second time.' );
		$this->assertSame( array(), $this->renderers[1]->jobs );
		$this->assertSame( array( $e->id ), $this->published );
	}

	public function test_the_text_comes_when_everybody_has_failed(): void {
		$this->renderers[0]->state = Status::FAILED;
		$this->renderers[1]->state = Status::FAILED;
		$e                         = $this->approved( $this->show() );
		$this->run_renderers( 4, false );
		$this->assertSame( array( 1, 1 ), array( count( $this->renderers[0]->jobs ), count( $this->renderers[1]->jobs ) ) );
		$this->publisher()->sync();
		$this->assertTrue( Record::is_text( Record::get( $this->post_of( $e ) ) ) );
		$this->run_renderers( 6 );
		$this->publisher()->sync();
		$this->assertSame( State::FAILED, State::read( $e->id )['status'] );
		$this->assertSame( 1, $this->count_of( $e, 'published' ) );
	}

	public function test_without_an_approval_no_text_comes_out(): void {
		$show = $this->show();
		Template::save( array( 'approval' => 'human_required' ) + Template::get( $show ), $show );
		$e = $this->trigger( $show );
		$this->assertNotSame( EpisodeStatus::APPROVED, $e->status );
		$GLOBALS['wpdb']->update( Schema::table( 'episodes' ), array( 'updated_at' => time() - DAY_IN_SECONDS ), array( 'id' => $e->id ) );
		$this->run_renderers();
		$this->publisher()->sync();
		$this->assertSame( 0, $this->publisher()->publish( $e->id ) );
		$this->assertSame( 0, $this->post_of( $e ) );
		$this->assertSame( array(), $this->published );
	}

	public function test_a_withdrawn_or_refuted_episode_brings_no_text_after_the_deadline(): void {
		$this->renderers[0]->state = Status::RUNNING;
		$show                      = $this->show();
		$e                         = $this->approved( $show );
		$this->minutes_later( $e, 60 );
		$this->verdict = 'falsch';
		$this->publisher()->sync();
		$this->assertSame( 0, $this->post_of( $e ), 'The editors say it is false.' );

		$this->verdict = '';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Actor::reset();
		$done = ( new Engine( $this->source(), $this->ai() ) )->withdraw( Actor::current(), $e->id, $e->script_hash );
		$this->assertFalse( is_wp_error( $done ), is_wp_error( $done ) ? $done->get_error_message() : '' );
		$this->publisher()->sync();
		$this->assertSame( 0, $this->post_of( $e ) );
	}

	public function test_a_text_that_was_taken_back_stays_away_when_the_video_is_finished(): void {
		$this->renderers[0]->state = Status::RUNNING;
		$e                         = $this->approved( $this->show() );
		$this->run_renderers();
		$this->minutes_later( $e, 15 );
		$this->publisher()->sync();
		$post = $this->post_of( $e );
		wp_update_post(
			array(
				'ID'          => $post,
				'post_status' => 'draft',
			)
		);
		$this->renderers[0]->state = Status::DONE;
		$this->run_renderers();
		$this->publisher()->sync();
		$this->assertSame( 'draft', get_post_status( $post ) );
		$media = Queue::media( $e->id );
		if ( $media ) {
			$this->assertNotSame( 'inherit', get_post_status( $media['attachment_id'] ), 'The file is not public either.' );
		}
		$this->assertSame( array( $e->id ), $this->published );
	}

	public function test_social_channels_get_the_text_once(): void {
		$channel = new MockChannel();
		add_filter( 'anh_social_channels', static fn(): array => array( $channel ) );
		Autonewshost\Social\Core\Config::set( 'mock', true, Autonewshost\Social\Core\Config::AUTO );
		Autonewshost\Social\Core\Config::set_field( $channel, 'server', 'https://social.example' );
		Autonewshost\Social\Core\Config::set_field( $channel, 'token', 'secret' );
		$this->renderers = array();
		$e               = $this->approved( $this->show( true, array( 'website', 'social' ) ) );
		$this->run_renderers();
		$this->publisher()->sync();
		$post = $this->post_of( $e );
		$this->assertTrue( Record::is_text( Record::get( $post ) ) );
		$label  = Label::for( Label::KIND_POST, array( 'language' => 'de', 'auto_approved' => true ) ); // phpcs:ignore WordPress.Arrays
		$social = new SocialPublisher( $this->source(), $this->ai() );
		$name   = $social->submit( new SocialPost( $e->id, 'mock', self::TITLE . "\n" . $label['short'], link: get_permalink( $post ) ) );
		$this->assertIsString( $name, is_wp_error( $name ) ? $name->get_error_message() : '' );
		$social->run();
		$this->renderers = array( new MockRenderer( 'local' ) );
		$this->run_renderers();
		$this->publisher()->sync();
		$social->run();
		$this->assertCount( 1, $channel->published );
	}

	private function reserve( float $limit, float $reserve ): void {
		add_filter( 'anh_avatar_drivers', static fn(): array => array( new MockAvatarDriver() ) );
		$this->assertTrue( Config::save( true, 'mock', 'key', $limit, 1.0, false, array( 'reserve_usd' => $reserve ) ) );
	}

	private function spend( int $show, float $usd ): void {
		Usage::add(
			AvatarRenderer::CALL,
			array(
				'purpose'    => 'episode',
				'cost_micro' => (int) round( $usd * 1000000 ),
				'show_id'    => $show,
			)
		);
	}

	/** Whether an order of this amount is within all limits. */
	private function fits( int $show, float $usd ): bool {
		try {
			Limits::check( (int) round( $usd * 1000000 ), $show );
			return true;
		} catch ( RenderException $error ) {
			return false;
		}
	}

	public function test_the_reserve_is_only_for_breaking_news_and_raises_nothing(): void {
		$breaking = $this->show();
		$other    = $this->show( false );
		$this->reserve( 10.0, 0.0 );
		$this->assertTrue( $this->fits( $other, 10.0 ), 'Default: nothing is held back.' );
		$this->reserve( 10.0, 4.0 );
		$this->assertTrue( $this->fits( $other, 6.0 ) );
		$this->assertFalse( $this->fits( $other, 6.01 ) );
		$this->assertTrue( $this->fits( $breaking, 10.0 ) );

		$this->spend( $other, 6.0 );
		$this->assertFalse( $this->fits( $other, 0.01 ) );
		$this->assertTrue( $this->fits( $breaking, 4.0 ) );
		$this->assertFalse( $this->fits( $breaking, 4.01 ), 'The daily limit does not rise.' );

		// What breaking news needs comes out of the reserve first.
		$this->spend( $breaking, 3.0 );
		$this->assertFalse( $this->fits( $other, 0.01 ) );
		$this->assertTrue( $this->fits( $breaking, 1.0 ) );
		$this->assertFalse( $this->fits( $breaking, 1.01 ) );
	}

	public function test_breaking_news_above_the_reserve_counts_for_the_others(): void {
		$breaking = $this->show();
		$other    = $this->show( false );
		$this->reserve( 10.0, 4.0 );
		$this->spend( $breaking, 7.0 );
		$this->assertTrue( $this->fits( $other, 3.0 ) );
		$this->assertFalse( $this->fits( $other, 3.01 ) );
		// More than the limit cannot be held back.
		$this->reserve( 2.0, 4.0 );
		$this->assertFalse( $this->fits( $other, 0.01 ) );
	}

	public function test_readiness_names_what_is_missing_and_orders_nothing(): void {
		$show  = $this->show();
		$state = Readiness::of( Template::get( $show ) );
		$this->assertTrue( $state['ready'] );
		$this->assertSame( array( 'person', 'deputy', 'service' ), array_column( $state['checks'], 'key' ) );
		$this->assertSame( array( 'avatar', 'openhands', 'local' ), array_column( $state['ways'], 'id' ) );
		$this->assertSame( array( false, true, true ), array_column( $state['ways'], 'ok' ) );

		// The renderer says it could, but there is no connection.
		$this->renderers[0] = new Autonewshost\Render\OpenHands\Renderer( new Autonewshost\Render\OpenHands\NewsdeskJobs() );
		if ( $this->renderers[0]->available()->ok ) {
			$this->assertSame( array( false, false, true ), array_column( Readiness::of( Template::get( $show ) )['ways'], 'ok' ) );
		}
		$this->renderers[0] = new MockRenderer( 'openhands' );

		$this->voice( $this->deputy, '' );
		foreach ( $this->renderers as $renderer ) {
			$renderer->ok = false;
		}
		$state = Readiness::of( Template::get( $show ) );
		$this->assertFalse( $state['ready'] );
		$this->assertSame( array( true, false, false ), array_column( $state['checks'], 'ok' ) );
		$this->assertSame( array( Readiness::VOICE ), $state['checks'][1]['lacks'] );

		Presenters::save_show( $show, array( $this->first ), Rotation::FIXED );
		$this->assertSame( 0, Readiness::of( Template::get( $show ) )['checks'][1]['id'] );
		$this->assertSame( array(), $this->calls );
		$this->assertSame( array(), $this->renderers[0]->jobs );
	}

	/** Stores the settings of the avatar service with one that takes speed and mood. */
	private function speaking( array $settings, float $price = 0.1, string $voice = 'alex' ): array {
		$driver = new MockExpressiveDriver();
		add_filter( 'anh_avatar_drivers', static fn(): array => array( $driver ) );
		Config::save(
			true,
			$driver->id(),
			'secret-key',
			100.0,
			1.0,
			false,
			array(
				'model'          => (string) array_key_first( $driver->models() ),
				'prices'         => array_fill_keys( array_keys( $driver->models() ), 1.0 ),
				'usd_per_1000'   => $price,
				'voices'         => array_filter( array( $this->first => $voice ) ),
				'voice_settings' => array( $this->first => $settings ),
			)
		);
		return Template::get( $this->show() );
	}

	public function test_a_voice_of_the_service_is_needed_if_it_is_to_speak(): void {
		$voice = (string) array_key_first( ( new MockExpressiveDriver() )->speech()['voices'] );
		$wants = array( 'prefer' => true );
		$this->assertNotContains( Readiness::VOICE, Readiness::lacks( $this->first, $this->speaking( array(), 0.1, '' ) ), 'The server speaks.' );
		$this->assertContains( Readiness::VOICE, Readiness::lacks( $this->first, $this->speaking( $wants, 0.1, '' ) ) );
		$this->assertContains( Readiness::VOICE, Readiness::lacks( $this->first, $this->speaking( $wants, 0.0, $voice ) ) );
		$this->assertNotContains( Readiness::VOICE, Readiness::lacks( $this->first, $this->speaking( $wants, 0.1, $voice ) ) );
	}

	public function test_slow_speech_raises_the_estimate(): void {
		$voice = (string) array_key_first( ( new MockExpressiveDriver() )->speech()['voices'] );
		$usd   = function ( array $settings ) use ( $voice ): float {
			$checks = array_column( Readiness::of( $this->speaking( $settings, 0.0001, $voice ) )['checks'], null, 'key' );
			return $checks['costs']['usd'];
		};
		$plain = $usd( array() );
		$slow  = $usd(
			array(
				'speed'  => 0.5,
				'prefer' => true,
			)
		);
		$fast  = $usd(
			array(
				'speed'  => 2.0,
				'prefer' => true,
			)
		);
		$this->assertGreaterThan( 0, $plain );
		$this->assertEqualsWithDelta( 2 * $plain, $slow, 0.02 );
		$this->assertSame( $plain, $fast );
	}
}

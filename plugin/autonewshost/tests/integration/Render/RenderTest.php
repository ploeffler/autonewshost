<?php
/**
 * Render core inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, Generic.CodeAnalysis.UnusedFunctionParameter -- test files.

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
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Module;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Core\Upload;
use Autonewshost\Render\Core\UploadRenderer;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Usage\Budget;

require_once __DIR__ . '/MockUploadRenderer.php';

/**
 * Jobs, storage, limits, fallback, cancellation and the upload route.
 */
class RenderTest extends WP_UnitTestCase {

	private int $newsroom;

	/** @var array<int,MockRenderer> */
	private array $renderers = array();

	private string $language = 'de';

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom  = Repository::find( 'allgemein' )->id;
		$this->renderers = array();
		add_filter( 'anh_renderers', fn(): array => $this->renderers );
		// Tests of single parts may run without the boot of the plugin.
		Module::register();
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( $this->attachments() as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function source(): ArrayEventSource {
		$title = 'Die Brücke in Salzburg ist wieder offen';
		return new ArrayEventSource(
			array(
				new Event(
					1,
					title: $title,
					summary: $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
					status: 'checked',
					rating: 'multiple',
					last_at: time() - 600,
					publisher_count: 2,
					post_id: 101,
					language: $this->language
				),
			),
			array(
				1 => array(
					new Claim(
						1,
						1,
						text: $title,
						rating: 'multiple',
						evidence: array(
							array(
								'source_id' => 1,
								'stance'    => 'supports',
								'quote'     => $title,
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
	 * A written and automatically approved episode; its approval has added the job.
	 *
	 * @param int[] $speakers Who speaks the frame and who the stories; empty for one presenter.
	 */
	private function approved( array $speakers = array() ): Episode {
		$show_id = (int) Template::save(
			array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => $this->language,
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

	/** The job of an episode. */
	private function job( Episode $e ): array {
		return Jobs::get( (int) State::read( $e->id )['job_id'] );
	}

	/** Makes waiting jobs due again. */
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

	public function test_approval_is_rendered_and_stored_with_disclosure(): void {
		$mock            = new MockRenderer();
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->assertSame( Jobs::QUEUED, $this->job( $e )['status'] );
		$this->assertNotFalse( wp_next_scheduled( Runner::HOOK ) );

		$this->assertSame( 1, $this->runner()->run() );

		$this->assertSame( Jobs::DONE, $this->job( $e )['status'] );
		$media = Queue::media( $e->id );
		$this->assertSame( 'audio/wav', $media['mime'] );
		$this->assertSame( hash_file( 'sha256', get_attached_file( $media['attachment_id'] ) ), $media['checksum'] );
		$this->assertSame( array( $media['attachment_id'], $media['subtitles_id'] ), Episodes::get( $e->id )['media_ids'] );
		$label = $mock->jobs[0]->disclosure;
		$this->assertTrue( $label['auto_approved'] );
		$this->assertSame( $label['description'], get_post( $media['attachment_id'] )->post_content );
		$this->assertSame( 'true', get_post_meta( $media['attachment_id'], 'anh_ai_generated', true ) );
		$this->assertSame( 'https://example.org/1', $mock->jobs[0]->sources[0]['url'] );
		$this->assertSame( '', $mock->jobs[0]->upload_token );
		$this->assertArrayNotHasKey( 'upload_token', $mock->jobs[0]->to_array() );

		// Nothing is done twice.
		Queue::catch_up();
		$this->later();
		$this->assertSame( 0, $this->runner()->run() );
		$this->assertCount( 1, $mock->jobs );
	}

	public function test_cost_limit_lets_the_render_job_wait(): void {
		$mock            = new MockRenderer();
		$this->renderers = array( $mock );
		$e               = $this->approved();
		Budget::save( $e->show_id, '0', '' );

		$this->runner()->run();
		$job = $this->job( $e );
		$this->assertSame( Jobs::QUEUED, $job['status'] );
		$this->assertSame( 'limit: cost', $job['error'] );
		$this->assertSame( array(), $mock->jobs );

		// Given up after a week, not kept for ever.
		global $wpdb;
		$wpdb->update( Schema::table( 'jobs' ), array( 'created_at' => time() - 8 * DAY_IN_SECONDS ), array( 'id' => $job['id'] ) ); // phpcs:ignore WordPress.DB
		$this->later();
		$this->runner()->run();
		$this->assertSame( Jobs::FAILED, $this->job( $e )['status'] );
		$this->assertSame( array(), $mock->jobs );
	}

	public function test_missed_approval_is_caught_up(): void {
		$this->renderers = array( new MockRenderer() );
		remove_action( 'anh_episode_approved', array( Module::class, 'on_approved' ) );
		$e = $this->approved();
		add_action( 'anh_episode_approved', array( Module::class, 'on_approved' ) );
		$this->assertSame( array(), State::read( $e->id ) );
		$this->runner()->run();
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_long_work_is_polled_without_using_up_attempts(): void {
		$mock            = new MockRenderer();
		$mock->state     = Status::RUNNING;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		$this->later();
		$this->runner()->run();
		$job = $this->job( $e );
		$this->assertSame( array( Jobs::QUEUED, 0, 'mock-1' ), array( $job['status'], $job['attempts'], $job['remote_id'] ) );
		$this->assertSame( 50, State::read( $e->id )['progress'] );
		$mock->state = Status::DONE;
		$this->later();
		$this->runner()->run();
		$this->assertCount( 1, $mock->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_second_renderer_takes_over_and_in_the_end_it_gives_up(): void {
		$first           = new MockRenderer( 'openhands' );
		$second          = new MockRenderer( 'local' );
		$first->state    = Status::FAILED;
		$second->state   = Status::FAILED;
		$this->renderers = array( $second, $first );
		$failed          = 0;
		add_action(
			'anh_episode_render_failed',
			static function () use ( &$failed ): void {
				++$failed;
			}
		);
		$e = $this->approved();
		for ( $i = 0; $i < 6; $i++ ) {
			$this->later();
			$this->runner()->run();
		}
		$this->assertSame( array( 2, 2 ), array( count( $first->jobs ), count( $second->jobs ) ) );
		$this->assertSame( Jobs::FAILED, $this->job( $e )['status'] );
		$this->assertSame( State::FAILED, State::read( $e->id )['status'] );
		$this->assertSame( 1, $failed );
		$this->assertNull( Queue::media( $e->id ) );
		Queue::catch_up();
		$this->assertSame( Jobs::FAILED, $this->job( $e )['status'] );
	}

	public function test_refused_submit_falls_back(): void {
		$first           = new MockRenderer( 'openhands' );
		$first->refuses  = new RuntimeException( 'down' );
		$second          = new MockRenderer( 'local' );
		$this->renderers = array( $first, $second );
		$e               = $this->approved();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->later();
			$this->runner()->run();
		}
		$this->assertCount( 1, $second->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
	}

	public function test_an_avatar_that_cannot_be_made_goes_to_the_next_renderer_at_once(): void {
		Config::save( true, 'fal', 'key', 5.0, 0.0, false, array( 'prices' => array( FalDriver::HEYGEN => 3.0 ) ) );
		$avatar = new AvatarRenderer();
		if ( ! $avatar->available()->ok ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		add_filter( 'anh_renderer_order', static fn( array $order ): array => array_merge( array( AvatarRenderer::ID ), $order ), 99 );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ): WP_Error {
				++$requests;
				return new WP_Error( 'none' );
			}
		);
		$mock            = new MockRenderer( 'local' );
		$this->renderers = array( $avatar, $mock );
		$e               = $this->approved(); // The presenter has no picture of their own.
		$this->runner()->run();
		$this->assertCount( 1, $mock->jobs );
		$this->assertNotNull( Queue::media( $e->id ) );
		$this->assertSame( 0, $requests );
	}

	public function test_limit_waits_without_fallback(): void {
		$first           = new MockRenderer( 'openhands' );
		$first->refuses  = new RenderLimit( 'limit reached' );
		$second          = new MockRenderer( 'local' );
		$this->renderers = array( $first, $second );
		$e               = $this->approved();
		$this->runner()->run();
		$job = $this->job( $e );
		$this->assertSame( array( Jobs::QUEUED, 0, 'limit reached' ), array( $job['status'], $job['attempts'], $job['error'] ) );
		$this->assertGreaterThan( time() + 600, $job['available_at'] );
		$this->assertCount( 0, $second->jobs );
	}

	public function test_without_available_renderer_the_job_waits(): void {
		$mock            = new MockRenderer();
		$mock->ok        = false;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		$this->assertSame( array( Jobs::QUEUED, 'mock: not set up' ), array( $this->job( $e )['status'], $this->job( $e )['error'] ) );
	}

	/**
	 * Two presenters of the newsroom.
	 *
	 * @return int[]
	 */
	private function two_speakers( string $voice = '' ): array {
		return array(
			Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id,
			Repository::save_staff(
				array(
					'newsroom_id' => $this->newsroom,
					'role'        => Roles::PRESENTER,
					'name'        => 'Zweite Stimme',
					'voice'       => $voice,
				)
			),
		);
	}

	/** A renderer that knows nothing of several speakers. */
	private function for_one( MockRenderer $mock ): Renderer {
		return new class( $mock ) implements Renderer {
			public function __construct( private readonly MockRenderer $mock ) {}

			public function id(): string {
				return $this->mock->id();
			}

			public function available(): Availability {
				return $this->mock->available();
			}

			public function submit( RenderJob $job ): string {
				return $this->mock->submit( $job );
			}

			public function poll( string $remote ): Status {
				return $this->mock->poll( $remote );
			}

			public function fetch( string $remote ): Result {
				return $this->mock->fetch( $remote );
			}

			public function cancel( string $remote ): void {
				$this->mock->cancel( $remote );
			}
		};
	}

	public function test_several_speakers_only_go_to_a_renderer_that_can_do_it(): void {
		$one             = new MockRenderer( 'one' );
		$several         = new MockRenderer( 'several' );
		$this->renderers = array( $this->for_one( $one ), $several );
		$speakers        = $this->two_speakers( 'de_DE-mls-medium#148' );
		$e               = $this->approved( $speakers );
		$this->runner()->run();

		$this->assertSame( array(), $one->jobs );
		$job = $several->jobs[0]->to_array();
		$this->assertSame( Repository::member( $speakers[0] )->name, $job['presenter']['name'] );
		$this->assertSame( 'de_DE-thorsten-medium', $job['presenter']['voice'] );
		$this->assertSame(
			array(
				array(
					'name'  => 'Zweite Stimme',
					'voice' => 'de_DE-mls-medium#148',
				),
			),
			$job['co_presenters']
		);
		foreach ( $job['segments'] as $segment ) {
			$this->assertSame( 'story' === $segment['type'] ? 1 : 0, $segment['presenter'] );
		}
		$this->assertSame( Jobs::DONE, $this->job( $e )['status'] );
		$this->assertNotContains( 'render_one_voice', array_column( Log::of( 'episode', $e->id ), 'action' ) );
	}

	public function test_several_speakers_wait_without_a_renderer_for_them(): void {
		$one             = new MockRenderer( 'one' );
		$this->renderers = array( $this->for_one( $one ) );
		$e               = $this->approved( $this->two_speakers() );
		$this->runner()->run();
		$this->assertSame( array(), $one->jobs );
		$this->assertSame( array( Jobs::QUEUED, 'one: only makes episodes with one speaker' ), array( $this->job( $e )['status'], $this->job( $e )['error'] ) );
	}

	public function test_a_renderer_for_one_speaker_is_no_way_out_after_failures(): void {
		$several          = new MockRenderer( 'several' );
		$several->refuses = new RuntimeException( 'broken' );
		$this->renderers  = array( $several, $this->for_one( new MockRenderer( 'one' ) ) );
		$e                = $this->approved( $this->two_speakers() );
		for ( $i = 0; $i < Runner::ATTEMPTS_PER_RENDERER; $i++ ) {
			$this->later();
			$this->runner()->run();
		}
		$this->assertSame( array( State::FAILED, 'broken' ), array( State::read( $e->id )['status'], State::read( $e->id )['error'] ) );
	}

	public function test_one_voice_for_all_is_logged(): void {
		$this->language  = 'fr';
		$several         = new MockRenderer( 'several' );
		$this->renderers = array( $several );
		$e               = $this->approved( $this->two_speakers() );
		$this->runner()->run();
		$this->assertSame( array( 'fr_FR-siwis-medium', 'fr_FR-siwis-medium' ), array_column( $several->jobs[0]->people(), 'voice' ) );
		$this->assertContains( 'render_one_voice', array_column( Log::of( 'episode', $e->id ), 'action' ) );
	}

	public function test_one_speaker_adds_nothing_to_the_job(): void {
		$mock            = new MockRenderer();
		$this->renderers = array( $mock );
		$this->approved();
		$this->runner()->run();
		$job = $mock->jobs[0]->to_array();
		$this->assertArrayNotHasKey( 'co_presenters', $job );
		$this->assertSame( array( 'type', 'text', 'event_id', 'scene' ), array_keys( $job['segments'][0] ) );
	}

	public function test_time_limit_cancels_the_attempt(): void {
		$mock            = new MockRenderer();
		$mock->state     = Status::RUNNING;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		State::update( $e->id, array( 'submitted_at' => time() - Runner::timeout() - 1 ) );
		$this->later();
		$this->runner()->run();
		$this->assertSame( array( 'mock-1' ), $mock->cancelled );
		$this->assertSame( array( 'mock' => 1 ), State::read( $e->id )['tries'] );
		$this->assertSame( '', $this->job( $e )['remote_id'] );
	}

	public function test_the_time_limit_starts_again_when_the_work_gets_on(): void {
		$mock            = new MockRenderer();
		$mock->state     = Status::RUNNING;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		State::update(
			$e->id,
			array(
				'submitted_at' => time() - Runner::timeout() - 1,
				'progress'     => 49,
			)
		);
		$this->later();
		$this->runner()->run();
		$this->assertSame( array(), $mock->cancelled );
		$this->assertGreaterThan( time() - 60, State::read( $e->id )['submitted_at'] );
	}

	public static function revocations(): array {
		return array( array( 'show' ), array( 'newsroom' ), array( 'withdrawn' ) );
	}

	/**
	 * @dataProvider revocations
	 */
	public function test_work_stops_when_the_episode_may_not_go_on( string $what ): void {
		$mock            = new MockRenderer();
		$mock->state     = Status::RUNNING;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		if ( 'withdrawn' === $what ) {
			Store::transition( $e->id, $e->script_hash, array( EpisodeStatus::APPROVED ), EpisodeStatus::DRAFT );
		} else {
			wp_update_post(
				array(
					'ID'          => 'show' === $what ? $e->show_id : $this->newsroom,
					'post_status' => 'draft',
				)
			);
		}
		$mock->state = Status::DONE;
		$this->later();
		$this->runner()->run();
		$this->assertSame( Jobs::CANCELLED, $this->job( $e )['status'] );
		$this->assertSame( array( 'mock-1' ), $mock->cancelled );
		$this->assertSame( array(), $this->attachments() );
	}

	public static function rejected_results(): array {
		return array(
			'no disclosure'         => array( static fn( RenderJob $j ): Result => Result::file( MockRenderer::wav(), 'a.wav' ) ),
			'altered disclosure'    => array( static fn( RenderJob $j ): Result => Result::file( MockRenderer::wav(), 'a.wav', '', array( 'short' => '' ) + $j->disclosure ) ),
			'subtitles without it'  => array( static fn( RenderJob $j ): Result => Result::file( MockRenderer::wav(), 'a.wav', "WEBVTT\n\n00:00.000 --> 00:01.000\nHallo\n", $j->disclosure ) ),
			'wrong ending'          => array( static fn( RenderJob $j ): Result => Result::file( MockRenderer::wav(), 'a.php', '', $j->disclosure ) ),
			'content is not audio'  => array(
				static function ( RenderJob $j ): Result {
					$file = MockRenderer::wav();
					file_put_contents( $file, '<?php echo 1;' );
					return Result::file( $file, 'a.mp3', '', $j->disclosure );
				},
			),
			'too large'             => array( static fn( RenderJob $j ): Result => Result::file( MockRenderer::wav( 3000 ), 'a.wav', '', $j->disclosure ) ),
			'bundle without result' => array( static fn(): Result => Result::file( MockRenderer::zip( array( 'media.wav' => 'x' ) ), 'b.zip' ) ),
			'bundle without media'  => array(
				static fn( RenderJob $j ): Result => Result::file(
					MockRenderer::zip(
						array(
							'../media.wav' => 'x',
							'result.json'  => (string) wp_json_encode( array( 'disclosure' => $j->disclosure ) ),
						)
					),
					'b.zip'
				),
			),
		);
	}

	/**
	 * @dataProvider rejected_results
	 */
	public function test_bad_results_are_not_stored( callable $result ): void {
		add_filter( 'anh_render_max_bytes', static fn(): int => 4000 );
		$mock            = new MockRenderer();
		$mock->result    = $result;
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		$this->assertSame( array(), $this->attachments() );
		$this->assertSame( array( 'mock' => 1 ), State::read( $e->id )['tries'] );
		$this->assertNull( Queue::media( $e->id ) );
	}

	public function test_bundle_attachment_is_unpacked_and_removed(): void {
		$mock            = new MockRenderer();
		$zip_id          = 0;
		$mock->result    = static function ( RenderJob $job ) use ( &$zip_id ): Result {
			$moved  = wp_upload_bits( 'job.zip', null, (string) file_get_contents( MockRenderer::bundle( $job ) ) );
			$zip_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'application/zip',
					'post_title'     => 'job',
				),
				$moved['file']
			);
			return Result::attachment( $zip_id );
		};
		$this->renderers = array( $mock );
		$e               = $this->approved();
		$this->runner()->run();
		$this->assertNotNull( Queue::media( $e->id ) );
		$this->assertNull( get_post( $zip_id ) );
		$this->assertCount( 2, $this->attachments() );
	}

	/** POSTs a file to the upload route. */
	private function upload( int $job_id, string $token, string $file ): int {
		$request = new WP_REST_Request( 'POST', '/' . Upload::NAMESPACE . "/job/$job_id/result" );
		$request->set_header( 'X-Anh-Token', $token );
		$request->set_file_params(
			array(
				'file' => array(
					'tmp_name' => $file,
					'error'    => 0,
					'name'     => 'out.zip',
				),
			)
		);
		return rest_get_server()->dispatch( $request )->get_status();
	}

	public function test_upload_token_is_single_use_bound_and_limited(): void {
		add_filter( 'anh_render_runner', fn(): Runner => $this->runner() );
		$mock            = new MockUploadRenderer();
		$mock->state     = Status::RUNNING;
		$this->renderers = array( $mock );
		$first           = $this->approved();
		$second          = $this->approved();
		$this->runner()->run();
		list( $a, $b ) = $mock->jobs;
		$this->assertStringContainsString( "job/{$a->job_id}/result", $a->upload_url );
		$this->assertSame( 48, strlen( $a->upload_token ) );
		$this->assertStringNotContainsString( $a->upload_token, serialize( State::read( $first->id ) ) );

		$this->assertSame( 401, $this->upload( $a->job_id, 'wrong', MockRenderer::bundle( $a ) ) );
		$this->assertSame( 401, $this->upload( $a->job_id, $b->upload_token, MockRenderer::bundle( $a ) ) );
		// Refused content does not use up the token.
		$this->assertSame( 422, $this->upload( $a->job_id, $a->upload_token, MockRenderer::zip( array( 'media.wav' => 'x' ) ) ) );
		$this->assertSame( 200, $this->upload( $a->job_id, $a->upload_token, MockRenderer::bundle( $a ) ) );
		$this->assertNotNull( Queue::media( $first->id ) );
		$this->assertSame( 401, $this->upload( $a->job_id, $a->upload_token, MockRenderer::bundle( $a ) ) );

		State::update( $second->id, array( 'token_expires' => time() - 1 ) );
		$this->assertSame( 401, $this->upload( $b->job_id, $b->upload_token, MockRenderer::bundle( $b ) ) );
		State::update( $second->id, array( 'token_expires' => time() + 60 ) );
		wp_update_post(
			array(
				'ID'          => $second->show_id,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 403, $this->upload( $b->job_id, $b->upload_token, MockRenderer::bundle( $b ) ) );

		$this->later();
		$this->runner()->run();
		$this->assertSame( Jobs::DONE, $this->job( $first )['status'] );
		$this->assertSame( Jobs::CANCELLED, $this->job( $second )['status'] );
	}
}

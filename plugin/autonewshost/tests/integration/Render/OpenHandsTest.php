<?php
/**
 * OpenHands renderer inside a real WordPress, with a simulated environment.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- test files.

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
use Autonewshost\Data\Usage;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\Module;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\OpenHands\Module as OpenHands;
use Autonewshost\Render\OpenHands\Package;
use Autonewshost\Render\OpenHands\Renderer;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once __DIR__ . '/FakeOpenHands.php';
require_once __DIR__ . '/MockRenderer.php';

/**
 * Job, progress, result, failure, time limit, limits, missing tools and missing keys.
 */
class OpenHandsTest extends WP_UnitTestCase {

	private int $newsroom;

	private FakeOpenHands $server;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		delete_transient( Renderer::UNAVAILABLE );
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->server   = new FakeOpenHands();
		add_filter( 'anh_renderers', fn(): array => array( new Renderer( $this->server ) ) );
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
					language: 'de'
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
	 */
	private function approved(): Episode {
		$show_id = (int) Template::save(
			array(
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
		$prints  = array();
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

	public function test_module_adds_the_renderer(): void {
		remove_all_filters( 'anh_renderers' );
		OpenHands::register();
		$this->assertArrayHasKey( 'openhands', Renderers::all() );
		// The own newsdesk has the interface for file jobs.
		$this->assertTrue( Renderers::all()['openhands']->available()->ok );
	}

	public function test_job_progress_and_result(): void {
		$e = $this->approved();
		$this->runner()->run();

		$job = $this->job( $e );
		$this->assertSame( 'openhands', $job['renderer'] );
		$this->assertSame( 'job1', $job['remote_id'] );
		$this->assertSame( 1, Usage::totals( 0 )['']['calls'] );

		$this->server->change(
			'job1',
			array(
				'status'   => 'running',
				'started'  => time(),
				'progress' => array(
					'percent' => 40,
					'message' => 'Speech 2/5',
				),
			)
		);
		$this->later();
		$this->runner()->run();
		$this->assertSame( 40, State::read( $e->id )['progress'] );

		$zip = $this->server->finish( 'job1' );
		$this->later();
		$this->runner()->run();

		$this->assertSame( Jobs::DONE, $this->job( $e )['status'] );
		$media = Queue::media( $e->id );
		$this->assertSame( 'audio/wav', $media['mime'] );
		$this->assertNotSame( 0, $media['subtitles_id'] );
		$this->assertNull( get_post( $zip ), 'The bundle must not stay in the media library.' );
	}

	public function test_the_order_carries_the_model_of_its_show_and_keeps_it(): void {
		$e = $this->approved();
		Models::save_show(
			(int) $e->show_id,
			array(
				Renderer::ID => array( 'model' => 'qwen/qwen3-coder' ),
			)
		);
		$this->runner()->run();

		$this->assertSame( 'qwen/qwen3-coder', $this->server->requests[0]['model'], 'The way hands its model to the job.' );
		$state = State::read( $e->id );
		$this->assertSame( 'qwen/qwen3-coder', $state['models']['openhands']['model'], 'The episode keeps the model it was made with.' );

		// A change of the choice after the order does not touch the running episode (issue #589, point 7).
		Models::save_show( (int) $e->show_id, array( Renderer::ID => array( 'model' => 'qwen/qwen3-max' ) ) );
		Models::forget();
		$this->assertSame( 'qwen/qwen3-coder', State::read( $e->id )['models']['openhands']['model'] );
	}

	public function test_request_has_the_scripts_and_no_keys(): void {
		$this->approved();
		$this->runner()->run();
		$request = $this->server->requests[0];

		$this->assertSame( 'autonewshost', $request['caller'] );
		$this->assertStringContainsString( 'python3 setup/anh-render.py in/job.json', $request['task'] );
		$this->assertSame( 'episode.zip', $request['output']['filename'] );
		$this->assertSame( Package::UNPACK . ' && python3 setup/anh-render.py doctor', $request['setup']['check'] );
		$this->assertSame( 'python3 setup/install.py', $request['setup']['install'] );
		$this->assertSame( array( 'install.py', 'anh-render.py', 'anh-render-pyz.b64' ), array_column( $request['setup']['files'], 'name' ) );
		$this->assertLessThanOrEqual( 7200, $request['timeout'] );

		// Binary content would get lost in the option Factchecker queues the job in.
		foreach ( $request['setup']['files'] as $file ) {
			$this->assertSame( array( 'name', 'text' ), array_keys( $file ) );
			$this->assertSame( 1, preg_match( '//u', $file['text'] ) );
		}

		$data = $this->server->input();
		$this->assertSame( '', $data['presenter']['voice'] );
		foreach ( array( 'token', 'upload', 'api_key', 'secret', 'password' ) as $word ) {
			$this->assertStringNotContainsStringIgnoringCase( $word, $request['task'] . $request['inputs'][0]['text'] );
		}

		// The package runs and the scripts accept the job, where Python is there.
		if ( ! shell_exec( 'command -v python3' ) ) {
			return;
		}
		$dir = get_temp_dir() . 'anh-' . wp_generate_password( 8, false );
		mkdir( $dir );
		mkdir( $dir . '/setup' );
		file_put_contents( $dir . '/setup/anh-render-pyz.b64', $request['setup']['files'][2]['text'] );
		foreach ( $request['inputs'] as $input ) {
			file_put_contents( $dir . '/' . $input['name'], $input['text'] ?? file_get_contents( $input['path'] ) );
		}
		$run     = 'cd ' . escapeshellarg( $dir ) . ' && ' . Package::UNPACK . ' && ';
		$version = shell_exec( $run . 'python3 setup/anh-render.pyz --help 2>&1' );
		$parsed  = shell_exec( $run . 'PYTHONPATH=setup/anh-render.pyz python3 -c "from anh_render import job; print(len(job.load(\'job.json\').segments))" 2>&1' );
		unlink( $dir . '/setup/anh-render.pyz' );
		unlink( $dir . '/setup/anh-render-pyz.b64' );
		rmdir( $dir . '/setup' );
		foreach ( $request['inputs'] as $input ) {
			unlink( $dir . '/' . $input['name'] );
		}
		rmdir( $dir );
		$this->assertStringContainsString( 'anh-render', (string) $version );
		$this->assertSame( (string) count( $data['segments'] ), trim( (string) $parsed ) );
	}

	/**
	 * Language, voice of the presenter, voice in the job, argument of install.py.
	 *
	 * @return array<string,array{string,string,string,string}>
	 */
	public static function voices(): array {
		return array(
			'none'             => array( 'de', '', '', '' ),
			'default'          => array( 'de', 'de_DE-thorsten-medium', 'de_DE-thorsten-medium', '' ),
			'second German'    => array( 'de', 'de_DE-kerstin-medium', 'de_DE-kerstin-medium', 'de_DE-kerstin-medium' ),
			'second English'   => array( 'en', 'en_US-kathleen-medium', 'en_US-kathleen-medium', 'en_US-kathleen-medium' ),
			'other language'   => array( 'en', 'de_DE-kerstin-medium', '', '' ),
			'not approved'     => array( 'de', 'de_DE-thorsten-high', '', '' ),
			'shell characters' => array( 'de', 'de_DE-kerstin-medium; id', '', '' ),
			'French, none'     => array( 'fr', '', '', 'fr' ),
			'French, German'   => array( 'fr', 'de_DE-kerstin-medium', '', 'fr' ),
			'French, default'  => array( 'fr', 'fr_FR-siwis-medium', 'fr_FR-siwis-medium', 'fr' ),
			'unknown language' => array( 'cs', 'cs_CZ-jirka-medium', '', '' ),
		);
	}

	/**
	 * @dataProvider voices
	 */
	public function test_only_approved_voices_of_the_language_are_requested( string $language, string $voice, string $sent, string $argument ): void {
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
		( new Renderer( $this->server ) )->submit(
			new RenderJob(
				3,
				7,
				2,
				'hash',
				1,
				$language,
				'audio',
				'Kurz',
				array(
					array(
						'type'     => 'intro',
						'text'     => $label['spoken'],
						'event_id' => 0,
					),
				),
				array(
					'name'  => 'Alex',
					'voice' => $voice,
				),
				array(),
				array(),
				true,
				$label
			)
		);
		$setup = $this->server->requests[0]['setup'];
		$check = Package::UNPACK . ' && python3 setup/anh-render.py doctor';
		if ( '' !== $argument ) {
			$check .= ' --voice de_DE-thorsten-medium --voice en_US-joe-medium --voice ' . ( 'fr' === $argument ? 'fr_FR-siwis-medium' : $argument );
		}
		$this->assertSame( $sent, $this->server->input()['presenter']['voice'] );
		$this->assertSame( rtrim( 'python3 setup/install.py ' . $argument ), $setup['install'] );
		$this->assertSame( $check, $setup['check'] );
	}

	public function test_several_speakers_get_their_voices_and_names(): void {
		$label  = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$person = static fn( string $name, string $voice ): array => array(
			'name'  => $name,
			'voice' => $voice,
		);
		$job    = new RenderJob(
			3,
			7,
			2,
			'hash',
			1,
			'de',
			'video',
			'Kurz',
			array(
				array(
					'type'      => 'intro',
					'text'      => $label['spoken'],
					'event_id'  => 0,
					'presenter' => 2,
				),
			),
			$person( 'Alex &amp; Co', 'de_DE-thorsten-medium' ),
			array(),
			array(),
			true,
			$label,
			co_presenters: array(
				$person( 'Kim', 'de_DE-mls-medium#148' ),
				$person( 'Toni', 'de_DE-mls-medium#106' ),
				$person( 'Mika', 'de_DE-mls-medium#106; id' ),
			)
		);
		( new Renderer( $this->server ) )->submit( $job );
		$setup = $this->server->requests[0]['setup'];
		$this->assertSame( 'python3 setup/install.py de_DE-mls-medium', $setup['install'] );
		$this->assertStringEndsWith( ' doctor --voice de_DE-thorsten-medium --voice en_US-joe-medium --voice de_DE-mls-medium#148 --voice de_DE-mls-medium#106', $setup['check'] );
		$sent = $this->server->input();
		$this->assertSame( 'Alex & Co', $sent['presenter']['name'] );
		$this->assertSame( array( 'Kim', 'Toni', 'Mika' ), array_column( $sent['co_presenters'], 'name' ) );
		$this->assertSame( array( 'de_DE-mls-medium#148', 'de_DE-mls-medium#106', '' ), array_column( $sent['co_presenters'], 'voice' ) );
		$this->assertSame( 2, $sent['segments'][0]['presenter'] );
	}

	public function test_limit_waits_without_an_attempt(): void {
		$this->server->refuses = new WP_Error( 'factchecker_limit', 'Daily limit reached.' );
		$e                     = $this->approved();
		$this->runner()->run();

		$job = $this->job( $e );
		$this->assertSame( Jobs::QUEUED, $job['status'] );
		$this->assertSame( 0, $job['attempts'] );
		$this->assertStringContainsString( 'Daily limit reached.', $job['error'] );
		$this->assertSame( array(), Usage::totals( 0 ) );
	}

	public function test_the_codes_of_the_newsdesk_are_known(): void {
		$this->server->refuses = new WP_Error( 'anh_nd_limit', 'Daily limit reached.' );
		$e                     = $this->approved();
		$this->runner()->run();
		$this->assertSame( Jobs::QUEUED, $this->job( $e )['status'] );
		$this->assertSame( 0, $this->job( $e )['attempts'] );

		$this->server->refuses = new WP_Error( 'anh_nd_no_openhands', 'OpenHands is not set up.' );
		$this->later();
		$this->runner()->run();
		$this->assertFalse( ( new Renderer( $this->server ) )->available()->ok );
	}

	public function test_cancel_removes_an_unwanted_result_of_the_newsdesk(): void {
		$this->approved();
		$this->runner()->run();
		$zip = $this->server->finish( 'job1' );
		delete_post_meta( $zip, '_fc_job_id' );
		update_post_meta( $zip, '_anh_nd_job_id', 'job2' );
		( new Renderer( $this->server ) )->cancel( 'job1' );
		$this->assertNotNull( get_post( $zip ), 'The file of another job stays.' );
		update_post_meta( $zip, '_anh_nd_job_id', 'job1' );
		( new Renderer( $this->server ) )->cancel( 'job1' );
		$this->assertNull( get_post( $zip ) );
	}

	public function test_held_back_job_waits(): void {
		$e = $this->approved();
		$this->runner()->run();
		$this->server->change( 'job1', array( 'note' => 'Waiting: the OpenHands account has no credit left.' ) );
		$this->later();
		$this->runner()->run();

		$this->assertNotEmpty( State::read( $e->id )['waiting_since'] );
		$this->assertSame( 0, $this->job( $e )['attempts'] );
		$this->assertSame( 'job1', $this->job( $e )['remote_id'] );
	}

	public function test_missing_tools_give_a_clear_message(): void {
		$this->server->tools = false;
		$e                   = $this->approved();
		$this->runner()->run();
		$this->server->change(
			'job1',
			array(
				'status'  => 'failed',
				'started' => time(),
				'error'   => 'The check still fails.',
			)
		);
		$this->later();
		$this->runner()->run();

		$this->assertStringContainsString( 'no FFmpeg or Python 3', State::read( $e->id )['error'] );
		$this->assertStringContainsString( 'The check still fails.', State::read( $e->id )['error'] );
		$this->assertCount( 1, $this->server->checks );
	}

	public function test_failure_is_tried_twice(): void {
		$e = $this->approved();
		foreach ( array( 'job1', 'job2' ) as $id ) {
			$this->runner()->run();
			$this->server->change(
				$id,
				array(
					'status'  => 'failed',
					'started' => time(),
					'error'   => 'The run ended with an error.',
				)
			);
			$this->later();
			$this->runner()->run();
			$this->later();
		}
		$this->assertSame( Jobs::FAILED, $this->job( $e )['status'] );
		$this->assertSame( 'OpenHands: The run ended with an error.', State::read( $e->id )['error'] );
		$this->assertCount( 2, $this->server->requests );
	}

	public function test_time_limit_cancels_the_job(): void {
		$e = $this->approved();
		$this->runner()->run();
		$this->server->change( 'job1', array( 'status' => 'running' ) );
		State::update( $e->id, array( 'submitted_at' => time() - Runner::timeout() - 1 ) );
		$this->later();
		$this->runner()->run();

		$this->assertSame( 'cancelled', $this->server->jobs['job1']['status'] );
		$this->assertSame( 'The time limit is over.', State::read( $e->id )['error'] );
	}

	public function test_missing_connection_pauses_the_renderer(): void {
		$this->server->refuses = new WP_Error( 'factchecker_no_openhands', 'OpenHands is not set up.' );
		$this->approved();
		$this->runner()->run();

		$available = ( new Renderer( $this->server ) )->available();
		$this->assertFalse( $available->ok );
		$this->assertStringContainsString( 'OpenHands is not set up.', $available->reason );
	}

	public function test_missing_connection_leaves_the_job_to_the_next_renderer(): void {
		$this->server->refuses = new WP_Error( 'anh_nd_no_openhands', 'OpenHands is not set up.' );
		$next                  = new MockRenderer();
		add_filter( 'anh_renderers', static fn( array $all ): array => array_merge( $all, array( $next ) ) );
		$e = $this->approved();
		$this->runner()->run();

		$this->assertCount( 1, $next->jobs );
		$this->assertSame( State::DONE, State::read( $e->id )['status'] );
		$this->assertSame( array(), State::read( $e->id )['tries'] ?? array() );
	}

	public function test_missing_connection_alone_waits_without_an_attempt(): void {
		$this->server->refuses = new WP_Error( 'anh_nd_no_openhands', 'OpenHands is not set up.' );
		$e                     = $this->approved();
		$this->runner()->run();

		$this->assertSame( Jobs::QUEUED, $this->job( $e )['status'] );
		$this->assertSame( 0, $this->job( $e )['attempts'] );
		$this->assertStringContainsString( 'OpenHands is not set up.', $this->job( $e )['error'] );
	}

	public function test_without_the_scripts_it_is_not_available(): void {
		$available = ( new Renderer( $this->server, new Package( '' ) ) )->available();
		$this->assertFalse( $available->ok );
		$this->assertStringContainsString( 'worker/', $available->reason );
	}

	public function test_result_without_disclosure_is_not_stored(): void {
		$e = $this->approved();
		$this->runner()->run();
		$zip = $this->server->finish( 'job1', array( 'short' => 'x' ) );
		$this->later();
		$this->runner()->run();

		$this->assertNull( Queue::media( $e->id ) );
		$this->assertNull( get_post( $zip ) );
		$this->assertSame( array(), $this->attachments() );
	}

	public function test_cancel_removes_an_unwanted_result(): void {
		$this->approved();
		$this->runner()->run();
		$zip = $this->server->finish( 'job1' );

		( new Renderer( $this->server ) )->cancel( 'job1' );

		$this->assertNull( get_post( $zip ) );
	}
}

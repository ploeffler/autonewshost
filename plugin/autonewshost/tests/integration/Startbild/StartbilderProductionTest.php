<?php
/**
 * Start pictures on the way to the video: waiting, going on, and what the clips begin with.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Store as EpisodeStore;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Reel\Factory as ReelFactory;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\Production as Clips;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Production;
use Autonewshost\Startbild\Settings;

require_once __DIR__ . '/StartbilderCase.php';
require_once dirname( __DIR__ ) . '/Rest/WritingHelp.php';
require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';
require_once dirname( __DIR__ ) . '/Render/MockSoundDriver.php';

class StartbilderProductionTest extends StartbilderCase {

	use WritingHelp;

	private MockSoundDriver $service;

	private MockRenderer $other;

	private bool $clips = true;

	public function set_up(): void {
		parent::set_up();
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->install_piper( 'de_DE-thorsten-medium', 'de_DE-kerstin-low' );
		$this->service = new MockSoundDriver();
		$this->other   = new MockRenderer();
		add_filter( 'anh_avatar_drivers', fn(): array => array( $this->service ) );
		add_filter( 'anh_renderers', fn(): array => $this->clips ? array( new TalkRenderer(), $this->other ) : array( $this->other ), 99 );
		$this->voices( array( $this->ids['member'] => 'Paid_A' ) );
		Looks::save( $this->ids['member'], Looks::PICTURE, Looks::MOUTH );
		update_option( Speaker::PREFIX . $this->ids['episode'], array( 'id' => $this->ids['member'] ) );
	}

	public function tear_down(): void {
		foreach ( (array) glob( Folder::root() . '/*', GLOB_ONLYDIR ) as $folder ) {
			Folder::remove( basename( $folder ) );
		}
		parent::tear_down();
	}

	/** @param array<int,string> $voices Voice of the service by person. */
	private function voices( array $voices ): void {
		$this->assertTrue(
			Config::save(
				true,
				'mock-sound',
				'secret-key',
				50.0,
				0.0,
				false,
				array(
					'model'        => MockSoundDriver::MODEL,
					'prices'       => array( MockSoundDriver::MODEL => 6.0 ),
					'usd_per_1000' => 0.1,
					'voices'       => $voices,
				)
			)
		);
	}

	private function switch_on( bool $portrait = false ): void {
		Settings::save(
			$this->ids['show'],
			array(
				'on'       => true,
				'portrait' => $portrait,
			)
		);
	}

	/** Approves the episode and gives its job. */
	private function approve(): int {
		$GLOBALS['wpdb']->update(
			Schema::table( 'episodes' ),
			array(
				'status'      => 'approved',
				'approved_at' => time(),
			),
			array( 'id' => $this->ids['episode'] )
		);
		return Queue::add( $this->ids['episode'] );
	}

	private function run_queue(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			// What only waits for the service is due again; what waits for a person is not.
			$GLOBALS['wpdb']->query( 'UPDATE ' . Schema::table( 'jobs' ) . " SET available_at = 0 WHERE status = 'queued' AND error = ''" ); // phpcs:ignore WordPress.DB
			( new Runner( self::events(), new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->run();
		}
	}

	private function build( bool $start = true ): RenderJob {
		return ( new JobFactory( self::events() ) )->build( 3, Episode::load( $this->ids['episode'] ), Template::get( $this->ids['show'] ), false, start: $start );
	}

	/** Replaces who speaks: the first person the frame, the second the stories. */
	private function two_people(): int {
		$second = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Geheim Second',
				'voice'       => 'de_DE-kerstin-low',
				'images'      => array( $this->image() ),
			)
		);
		$this->voices(
			array(
				$this->ids['member'] => 'Paid_A',
				$second              => 'Paid_B',
			)
		);
		$id     = $this->ids['episode'];
		$script = Episode::load( $id )->script;
		$script = $script->with_segments( array_map( fn( Segment $s ): Segment => $s->spoken_by( 'story' === $s->type ? $second : $this->ids['member'] ), $script->segments ) );
		EpisodeStore::write( $id, array( 'script' => $script->to_array() ) );
		Episodes::set_script( $id, $script->hash() );
		update_option(
			Speaker::PREFIX . $id,
			array(
				'id'       => $this->ids['member'],
				'speakers' => array(
					$this->ids['member'] => array(),
					$second              => array(),
				),
			)
		);
		return $second;
	}

	/** A job as it is sent. */
	private static function sent( RenderJob $job ): string {
		return (string) wp_json_encode( $job->to_array() );
	}

	/** Scenes in which a person speaks in the job. */
	private function scenes( RenderJob $job ): array {
		return array_values( array_unique( array_column( $job->segments, 'scene' ) ) );
	}

	public function test_a_missing_picture_lets_the_video_wait_and_says_which_one(): void {
		$this->switch_on();
		$scenes = $this->scenes( $this->build( false ) );
		$job    = $this->approve();
		$this->run_queue();
		$row = Jobs::get( $job );
		$this->assertSame( Jobs::QUEUED, $row['status'] );
		$this->assertStringStartsWith( 'missing: start pictures: Geheim Presenter (desk, 16:9)', $row['error'] );
		$this->assertSame( array( array(), array(), array() ), array( $this->service->sounds, $this->service->videos, $this->other->jobs ), 'Nothing is ordered and nobody else takes over.' );
		$this->assertNotNull( Episode::load( $this->ids['episode'] )->script, 'The text is there.' );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$problem = array_values( array_filter( $this->ask( 'GET', '/heute' )['problems'], static fn( array $p ): bool => isset( $p['start'] ) ) )[0];
		$this->assertSame( $scenes, array_column( $problem['start'], 'scene' ) );
		$this->assertSame( array( 'Geheim Presenter', 'landscape' ), array( $problem['start'][0]['name'], $problem['start'][0]['format'] ) );
		$this->assertSame(
			array(
				'pictures' => true,
				'portrait' => true,
			),
			$problem['can']
		);
		$this->assertSame( 1, $this->ask( 'GET', '/startbilder/{show}' )['waiting'] );
		$this->assertTrue( $this->ask( 'GET', '/sendungen/{show}' )['startbilder']['waits'] );

		// The first way: add the pictures. The last one wakes the job.
		foreach ( $scenes as $scene ) {
			$path = '/startbilder/{show}/bilder/{member}-' . $scene . '-landscape';
			$data = $this->ask( 'POST', "$path/datei", array( 'confirmed' => true ), 200, self::picture() );
			$this->ask(
				'POST',
				$path,
				array(
					'action' => 'take',
					'image'  => self::column( $data, 'next' )[ "$scene-landscape" ]['id'],
				)
			);
		}
		$this->run_queue();
		$this->assertStringNotContainsString( 'missing', Jobs::get( $job )['error'] );
		$this->assertNotSame( array(), $this->service->sounds + $this->service->videos );
	}

	public function test_a_voice_of_the_service_added_later_lets_the_episode_go_on(): void {
		$second          = $this->two_people();
		$voices          = Config::all()['voices'];
		$this->other->ok = false;
		Looks::save( $second, Looks::PICTURE, Looks::MOUTH );
		$this->voices( array( $this->ids['member'] => 'Paid_A' ) );
		$job = $this->approve();
		$this->run_queue();
		$row = Jobs::get( $job );
		$this->assertSame( array( Jobs::QUEUED, 0, 'missing: avatar service: No voice of the avatar service is chosen for Geheim Second.' ), array( $row['status'], $row['attempts'], $row['error'] ) );
		$this->assertGreaterThan( time() + 600, $row['available_at'] );

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$missing = array(
			'what' => 'voice',
			'name' => 'Geheim Second',
		);
		$this->assertSame( $missing, array_column( $this->ask( 'GET', '/heute' )['problems'], 'avatar' )[0] );
		$this->assertSame( $missing, $this->ask( 'GET', '/sendungen/folgen/{episode}' )['work']['avatar'] );
		$this->assertSame( array( array(), array() ), array( $this->service->sounds, $this->service->videos ) );

		$this->voices( $voices );
		$this->assertLessThanOrEqual( time(), Jobs::get( $job )['available_at'], 'Saving wakes the job.' );
		$this->run_queue();
		$this->assertStringNotContainsString( 'missing', Jobs::get( $job )['error'] );
		$this->assertContains( $voices[ $second ], array_column( $this->service->sounds, 1 ) );
	}

	public function test_waiting_for_a_voice_ends_after_a_week(): void {
		$this->two_people();
		$this->other->ok = false;
		$this->voices( array() );
		$job   = $this->approve();
		$again = function () use ( $job ): array {
			$GLOBALS['wpdb']->update( Schema::table( 'jobs' ), array( 'available_at' => 0 ), array( 'id' => $job ) );
			( new Runner( self::events(), new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->run();
			return Jobs::get( $job );
		};
		$this->assertSame( Jobs::QUEUED, $again()['status'] );
		$since = time() - 6 * DAY_IN_SECONDS;
		State::update( $this->ids['episode'], array( 'waiting_since' => $since ) );
		$this->assertSame( Jobs::QUEUED, $again()['status'] );
		$this->assertSame( $since, State::read( $this->ids['episode'] )['waiting_since'] );
		State::update( $this->ids['episode'], array( 'waiting_since' => $since - 2 * DAY_IN_SECONDS ) );
		$this->assertSame( Jobs::FAILED, $again()['status'] );
	}

	public function test_one_episode_can_be_made_with_the_portrait(): void {
		$this->switch_on();
		$job = $this->approve();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->ask( 'POST', '/startbilder/folgen/{episode}', array(), 400 );
		$this->run_queue();
		$this->ask( 'POST', '/startbilder/folgen/{episode}', array() );
		$this->assertLessThanOrEqual( time(), Jobs::get( $job )['available_at'] );
		$this->run_queue();
		$this->assertNotSame( array(), $this->service->sounds + $this->service->videos );
		$faces = array_unique( array_column( array_column( Pieces::of( $this->build(), $this->service, new Host(), new Process() ), 'clip' ), 'picture' ) );
		$this->assertSame( array( get_attached_file( $this->ids['face'] ) ), $faces );
		$this->assertTrue( Settings::get( $this->ids['show'] )['on'], 'Only this episode.' );
		Production::finish( $this->ids['episode'] );
		$this->assertFalse( get_option( 'anh_ep_startbild_' . $this->ids['episode'] ) );
	}

	public function test_shows_without_start_pictures_and_other_renderers_do_not_change(): void {
		$before = self::sent( $this->build( false ) );
		$this->assertSame( $before, self::sent( $this->build() ) );
		$faces = array_unique( array_column( array_column( Pieces::of( $this->build(), $this->service, new Host(), new Process() ), 'clip' ), 'picture' ) );
		$this->assertSame( array( get_attached_file( $this->ids['face'] ) ), $faces );
		$this->switch_on();
		$this->clips = false;
		$this->assertSame( $before, self::sent( $this->build() ), 'No other renderer uses start pictures, so none waits for them.' );
	}

	public function test_every_clip_of_two_people_begins_with_its_own_picture(): void {
		$second = $this->two_people();
		$this->switch_on();
		$whole = $this->build( false );
		$files = array();
		foreach ( $whole->segments as $segment ) {
			$person = $segment['presenter'] ? $second : $this->ids['member'];
			$name   = $person . '-' . $segment['scene'];
			if ( ! isset( $files[ $name ] ) ) {
				$image          = $this->image();
				$files[ $name ] = get_attached_file( $image );
				$this->put( $person, $segment['scene'], $image );
			}
		}
		$this->assertGreaterThan( 1, count( $files ) );
		$pieces = Pieces::of( $this->build(), $this->service, new Host(), new Process() );
		$people = array();
		foreach ( $pieces as $piece ) {
			$this->assertSame( $files[ $piece['person'] . '-' . $whole->segments[ $piece['block'] ]['scene'] ], $piece['clip']['picture'] );
			$people[ $piece['person'] ] = true;
		}
		$this->assertCount( 2, $people );
	}

	public function test_a_substitute_and_a_new_clip_keep_the_picture_of_their_scene(): void {
		$second = $this->two_people();
		$this->switch_on();
		$files = array();
		foreach ( $this->build( false )->segments as $segment ) {
			$person = $segment['presenter'] ? $second : $this->ids['member'];
			$name   = $person . '-' . $segment['scene'];
			if ( ! isset( $files[ $name ] ) ) {
				$path = get_temp_dir() . 'anh-start-' . $name . '.png';
				$made = imagecreatetruecolor( 160, 90 );
				imagefill( $made, 0, 0, imagecolorallocate( $made, 60 + 60 * count( $files ), 200 - 60 * count( $files ), 120 ) );
				imagepng( $made, $path );
				$image          = (int) self::factory()->attachment->create_upload_object( $path );
				$files[ $name ] = get_attached_file( $image );
				$this->put( $person, $segment['scene'], $image );
				wp_delete_file( $path );
			}
		}
		$pieces = Pieces::of( $this->build(), $this->service, new Host(), new Process() );
		$bad    = array_search( $second, array_column( $pieces, 'person' ), true );
		$start  = $pieces[ $bad ]['clip']['picture'];
		$hash   = md5_file( $start );
		$this->assertContains( $start, $files );
		$this->assertCount( count( $files ), array_unique( array_map( 'md5_file', $files ) ) );
		$this->service->before = function ( $request ) use ( $start ): void {
			if ( $start === $request->start_picture && ! $this->service->faults ) {
				$this->service->faults[ 'video-' . ( count( $this->service->videos ) + 1 ) ] = 'black';
			}
		};

		$id = $this->ids['episode'];
		$this->approve();
		for ( $i = 0; $i < 6; $i++ ) {
			$GLOBALS['wpdb']->query( 'UPDATE ' . Schema::table( 'jobs' ) . " SET available_at = 0 WHERE status = 'queued'" ); // phpcs:ignore WordPress.DB
			$this->run_queue();
		}
		$old = Queue::media( $id );
		$this->assertNotNull( $old, (string) wp_json_encode( Clips::read( $id ) ) );
		$piece = Clips::read( $id )['pieces'][ $bad ];
		$this->assertSame( 'check', $piece['still'] );
		$folder = Folder::root() . '/' . Clips::read( $id )['folder'];
		$this->assertSame( $hash, md5_file( $folder . '/' . $piece['picture'] ), 'The still picture is the one of this person and scene.' );

		// The start picture is replaced and deleted before somebody clicks.
		wp_delete_file( $start );
		$seen                  = '';
		$this->service->before = static function ( $request ) use ( &$seen ): void {
			$seen = md5_file( $request->start_picture );
		};
		$orders                = count( $this->service->videos );
		Clips::ask_again( $id, $bad, 0, 10000000 );
		$this->run_queue();
		$this->run_queue();
		$this->assertSame( $hash, $seen );
		$this->assertCount( $orders + 1, $this->service->videos );
		$this->assertSame( '', Clips::read( $id )['pieces'][ $bad ]['still'] );
		$this->assertNotSame( $old['checksum'], Queue::media( $id )['checksum'] );
	}

	public function test_a_picture_in_9_16_fills_the_short_video_and_nobody_stands_in_front(): void {
		$episode = Episode::load( $this->ids['episode'] );
		$make    = static fn( array $show ): RenderJob => ( new ReelFactory( self::events() ) )->build( 3, $episode, $show, false, 1 );
		$show    = Template::get( $this->ids['show'] );
		$plain   = $make( $show )->to_array();
		$this->switch_on( true );
		$this->assertSame( wp_json_encode( $plain ), self::sent( $make( $show ) ), 'Without a picture it stays as it was, and it does not wait.' );
		$scene = current( array_filter( $this->build( false )->segments, static fn( array $s ): bool => 'story' === $s['type'] ) )['scene'];
		$image = $this->image( 90, 160 );
		$this->put( $this->ids['member'], $scene, $image, 'portrait' );
		$job = $make( $show );
		$this->assertSame( $image, $job->studio['media']['background']['attachment_id'] );
		$this->assertSame( 'top', $job->studio['subtitle_position'] );
		$this->assertArrayNotHasKey( 'scenes', $job->studio );
		$this->assertArrayNotHasKey( 'scene', $job->segments[0] );
		$this->assertSame( array( 'name', 'voice' ), array_keys( $job->presenter ) );
		$this->assertSame( $plain['disclosure'], $job->to_array()['disclosure'], 'The AI disclosure stays.' );
		$this->assertSame( $plain['segments'][0]['text'], $job->segments[0]['text'] );
	}

	/** Makes the show a breaking news show with this person and a deputy who has pictures. */
	private function breaking(): int {
		$deputy = $this->two_people();
		EpisodeStore::write( $this->ids['episode'], array( 'script' => Episode::load( $this->ids['episode'] )->script->with_segments( array_map( static fn( Segment $s ): Segment => $s->spoken_by( 0 ), Episode::load( $this->ids['episode'] )->script->segments ) )->to_array() ) );
		Episodes::set_script( $this->ids['episode'], Episode::load( $this->ids['episode'] )->script->hash() );
		update_option( Speaker::PREFIX . $this->ids['episode'], array( 'id' => $this->ids['member'] ) );
		Template::save( array( 'format' => 'breaking' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		Presenters::save_show( $this->ids['show'], array( $this->ids['member'], $deputy ), Rotation::FIXED );
		Breaking::save( $this->ids['show'], true, 15 );
		$this->switch_on();
		return $deputy;
	}

	public function test_breaking_news_does_not_wait_for_a_missing_picture(): void {
		$this->breaking();
		$this->approve();
		( new Runner( self::events(), new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->run();
		$this->assertSame( array( array(), array() ), array( $this->service->sounds, $this->service->videos ) );
		$this->assertCount( 1, $this->other->jobs, 'The next one takes over in the same run.' );
		$this->assertNotNull( Queue::media( $this->ids['episode'] ) );
	}

	public function test_breaking_news_with_finished_pictures_orders_no_picture(): void {
		$deputy = $this->breaking();
		$show   = Template::get( $this->ids['show'] );
		$this->assertSame( array( Readiness::START ), Readiness::lacks( $this->ids['member'], $show ) );
		$people = Needs::people( $show );
		$this->assertEqualsCanonicalizing( array( $this->ids['member'], $deputy ), array_keys( $people ) );
		$cells = $this->ask_as_chief( '/startbilder/{show}' )['cells'];
		$this->assertCount( count( $people[ $deputy ] ) * 2, $cells, 'The page asks for the pictures of both.' );

		// The first person lacks a picture, so the deputy speaks.
		$files = array();
		foreach ( $people[ $deputy ] as $scene ) {
			$image   = $this->image();
			$files[] = get_attached_file( $image );
			$this->put( $deputy, $scene, $image );
		}
		$this->assertSame( array(), Readiness::lacks( $deputy, $show ) );
		$this->assertSame( array( $deputy ), array_column( Presenters::cast( $this->ids['show'], $show, time() ), 'id' ) );

		$this->assertSame( array(), get_option( 'anh_fal_jobs', array() ) );
		update_option( Speaker::PREFIX . $this->ids['episode'], array( 'id' => $deputy ) );
		$this->approve();
		$this->run_queue();
		$this->assertNotSame( array(), $this->service->sounds + $this->service->videos );
		$this->assertSame( array(), $this->other->jobs );
		foreach ( $this->service->videos as $video ) {
			$this->assertContains( md5_file( $video->start_picture ), array_map( 'md5_file', $files ) );
		}
	}

	private function ask_as_chief( string $path ): array {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		return $this->ask( 'GET', $path );
	}
}

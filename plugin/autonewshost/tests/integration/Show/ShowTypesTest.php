<?php
/**
 * Topic shows, press reviews and talks inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Anchor\Outfits;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Episode\Publisher;
use Autonewshost\Newsdesk\Focus\Focus as Topics;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Publish\Telegram\Sender;
use Autonewshost\Reel\Factory;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Show\Together;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Startbild\Needs;
use Autonewshost\Show\Videos;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Video/VideoFiles.php';

/**
 * From the queue to the render job: selection, waiting, approval and scenes.
 */
class ShowTypesTest extends WP_UnitTestCase {

	use VideoFiles;

	private const TITLES = array(
		1 => 'Die Brücke in Salzburg ist wieder offen',
		2 => 'Der Gemeinderat beschließt ein neues Budget',
	);

	private int $newsroom;

	/**
	 * Posts of the two events; only the first one belongs to the topic "Verkehr".
	 *
	 * @var int[]
	 */
	private array $posts = array();

	/**
	 * Media that report on each event.
	 */
	private int $media = 2;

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
		if ( ! taxonomy_exists( Topics::TAXONOMY ) ) {
			Topics::init();
		}
		$this->newsroom = Repository::find( 'allgemein' )->id;
		foreach ( self::TITLES as $id => $title ) {
			$this->posts[ $id ] = self::factory()->post->create( array( 'post_title' => $title ) );
		}
		$parent = wp_insert_term( 'Verkehr', Topics::TAXONOMY )['term_id'];
		wp_insert_term( 'Brücken', Topics::TAXONOMY, array( 'parent' => $parent ) );
		wp_set_object_terms( $this->posts[1], 'brucken', Topics::TAXONOMY );
	}

	public function tear_down(): void {
		self::delete_files();
		Actor::reset();
		parent::tear_down();
	}

	private function source( string $verdict = '' ): ArrayEventSource {
		$events  = array();
		$claims  = array();
		$sources = array();
		foreach ( self::TITLES as $id => $title ) {
			$events[]       = new Event(
				$id,
				title: $title,
				summary: $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
				status: 'checked',
				rating: 'multiple',
				last_at: time() - 600,
				publisher_count: $this->media,
				post_id: $this->posts[ $id ],
				language: $this->language
			);
			$evidence       = array_map(
				static fn( int $source ): array => array(
					'source_id' => $source,
					'stance'    => 'stuetzt',
					'quote'     => $title,
				),
				range( 10 * $id, 10 * $id + $this->media - 1 )
			);
			$claims[ $id ]  = array( new Claim( $id, $id, text: $title, rating: 'multiple', evidence: $evidence, editorial_verdict: $verdict ) );
			$sources[ $id ] = array_slice( array( new SourceRef( 10 * $id, publisher: 'Stadtblatt', url: "https://example.org/$id" ), new SourceRef( 10 * $id + 1, publisher: 'Landesfunk', url: "https://example.net/$id" ) ), 0, $this->media );
		}
		return new ArrayEventSource( $events, $claims, $sources );
	}

	/**
	 * Words the talk; anything else is read from the material.
	 */
	private function ai(): FakeAi {
		return new FakeAi(
			static function ( Request $r ): array {
				if ( ! str_contains( $r->system, 'conversation' ) ) {
					return array( 'text' => '' );
				}
				$title = self::TITLES[ str_contains( $r->prompt, 'Salzburg' ) ? 1 : 2 ];
				return array(
					'turns' => array(
						array(
							'question' => 'Was ist geschehen?',
							'answer'   => $title . '.',
						),
						array(
							'question' => 'Wer hat das mitgeteilt?',
							'answer'   => 'Das teilte die Stadt am Vormittag mit.',
						),
					),
				);
			}
		);
	}

	private function show( string $format, array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Neu',
				'newsroom_id' => $this->newsroom,
				'format'      => $format,
				'language'    => $this->language,
				'approval'    => 'auto_rules',
			)
		);
	}

	private function second(): int {
		return Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite Stimme',
			)
		);
	}

	/**
	 * Lets the producer work on a new episode.
	 *
	 * @return array{0:Episode,1:array<string,mixed>} Episode and job.
	 */
	private function produce( int $show, int $later = 0 ): array {
		$id  = Episodes::create( $show, time() + $later );
		$job = Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		$this->run_producer();
		return array( Episode::load( $id ), Jobs::get( $job ) );
	}

	private function run_producer(): void {
		( new Producer( $this->source(), $this->ai() ) )->run();
	}

	private static function skipped( Episode $e ): string {
		$log = Log::of( 'episode', $e->id );
		return 'skipped' === $e->status ? (string) end( $log )['details']['reason'] : '';
	}

	private function job( Episode $e ): array {
		return ( new JobFactory( $this->source() ) )->build( 1, $e, Template::get( $e->show_id ), true )->to_array();
	}

	public function test_topic_show_only_tells_stories_of_its_topic(): void {
		list( $e ) = $this->produce( $this->show( 'theme', array( 'focus' => 'verkehr' ) ) );
		$this->assertSame( 'approved', $e->status );
		$this->assertStringContainsString( 'Unser Schwerpunkt: Verkehr.', $e->script->segments[0]->text );
		$this->assertSame( array( 0, 1, 0 ), array_column( $e->script->segments, 'event_id' ) );
		$this->assertSame( array( 'desk', 'screen', 'desk' ), array_column( $this->job( $e )['segments'], 'scene' ) );
	}

	public function test_topic_show_without_topic_or_stories_is_skipped_with_a_reason(): void {
		$this->assertSame( 'no_focus', self::skipped( $this->produce( $this->show( 'theme' ) )[0] ) );
		$this->assertSame( 'no_focus', self::skipped( $this->produce( $this->show( 'theme', array( 'focus' => 'gibt-es-nicht' ) ) )[0] ) );
		wp_insert_term( 'Sport', Topics::TAXONOMY );
		$this->assertSame( 'no_story_focus', self::skipped( $this->produce( $this->show( 'theme', array( 'focus' => 'sport' ) ) )[0] ) );
	}

	public function test_press_review_needs_several_media(): void {
		list( $e ) = $this->produce( $this->show( 'press' ) );
		$this->assertSame( 'approved', $e->status );
		$this->assertSame( array( '', 'agreement', 'difference', 'agreement', 'difference', '' ), array_column( $e->script->segments, 'role' ) );

		// Each story once, although it has two blocks.
		$stories = ( new ReflectionMethod( Publisher::class, 'stories' ) )->invoke( new Publisher( $this->source(), $this->ai() ), $e, Template::get( $e->show_id ), array() );
		$this->assertEqualsCanonicalizing( array( 1, 2 ), array_column( $stories, 'event_id' ) );
		$lines = ( new ReflectionMethod( Sender::class, 'stories' ) )->invoke( new Sender( $this->source(), $this->ai() ), $e, Template::get( $e->show_id ) );
		$this->assertCount( 2, $lines );

		$this->media = 1;
		$this->assertSame( 'no_story_media', self::skipped( $this->produce( $this->show( 'press' ) )[0] ) );
	}

	public function test_talk_waits_for_a_second_person_and_goes_on_with_one(): void {
		$show            = $this->show( 'talk' );
		list( $e, $job ) = $this->produce( $show );
		$this->assertSame( array( 'planned', 'queued', 'missing: presenters', 0 ), array( $e->status, $job['status'], $job['error'], $job['attempts'] ) );
		$this->assertGreaterThan( time(), $job['available_at'] );

		$second = $this->second();
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'anh_jobs', array( 'available_at' => 0 ), array( 'id' => $job['id'] ) );
		$this->run_producer();
		$e     = Episode::load( $e->id );
		$first = Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id;
		$this->assertSame( 'approved', $e->status );
		$this->assertSame( array( '', 'question', 'answer', 'question', 'answer' ), array_slice( array_column( $e->script->segments, 'role' ), 0, 5 ) );
		foreach ( $e->script->segments as $segment ) {
			$this->assertSame( 'answer' === $segment->role ? $second : $first, $segment->speaker );
		}
		$data = $this->job( $e );
		$this->assertSame( array( 'talk', 'close', 'close' ), array_slice( array_column( $data['segments'], 'scene' ), 0, 3 ) );
		$this->assertSame( 'talk', end( $data['segments'] )['scene'] );
		$this->assertNotSame( $data['presenter']['voice'], $data['co_presenters'][0]['voice'] );

		// A reel has the first answer, spoken by the one who gave it.
		$story = $e->script->segments[1]->event_id;
		$reel  = ( new Factory( $this->source() ) )->build( 2, $e, Template::get( $show ), true, $story )->to_array();
		$this->assertStringContainsString( self::TITLES[ $story ], $reel['segments'][0]['text'] );
		$this->assertStringNotContainsString( '?', $reel['segments'][0]['text'] );
		$this->assertSame( array( 'close', $data['co_presenters'][0]['name'] ), array( $reel['segments'][0]['scene'], $reel['presenter']['name'] ) );
	}

	public function test_a_talk_together_shares_greeting_and_sign_off(): void {
		// The second presenter's part of the greeting is the name of the station.
		Repository::save_newsroom(
			array(
				'id'    => $this->newsroom,
				'style' => array( 'station_name' => 'Radio Beispiel' ),
			)
		);
		$second    = $this->second();
		$first     = Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id;
		$show      = $this->show( 'talk', array( 'together' => Together::ENDS ) );
		list( $e ) = $this->produce( $show );
		$this->assertSame( 'approved', $e->status );
		$this->assertSame( array(), array_filter( ( new Rules( $this->source() ) )->check( $e, Template::get( $show ) ), static fn( object $c ): bool => ! $c->ok ) );

		$segments = $e->script->segments;
		$this->assertSame( array( 'intro', 'intro' ), array_column( array_map( static fn( $s ) => $s->to_array(), array_slice( $segments, 0, 2 ) ), 'type' ) );
		$this->assertSame( array( 'outro', 'outro' ), array_column( array_map( static fn( $s ) => $s->to_array(), array_slice( $segments, -2 ) ), 'type' ) );
		$this->assertSame( array( $first, $second ), array( $segments[0]->speaker, $segments[1]->speaker ) );
		$this->assertSame( $second, end( $segments )->speaker );
		$this->assertSame( array( 'talk', 'talk', 'close' ), array_slice( array_column( $this->job( $e )['segments'], 'scene' ), 0, 3 ) );

		// Both speak in the scene of greeting and sign-off, so both need a start picture there.
		foreach ( Needs::people( Template::get( $show ) ) as $scenes ) {
			$this->assertContains( 'talk', $scenes );
		}
	}

	public function test_only_a_shared_greeting_asks_the_second_person_for_its_picture(): void {
		$second = $this->second();
		$pairs  = static fn( int $show ): bool => in_array( 'pair', Needs::people( Template::get( $show ) )[ $second ] ?? array(), true );
		$change = array( 'format' => 'main' );
		$this->assertFalse( $pairs( $this->two( $change ) ) );
		$this->assertTrue( $pairs( $this->two( array( 'together' => Together::ENDS ) + $change ) ) );
	}

	private function two( array $change ): int {
		$show = $this->show( 'main', $change );
		Presenters::save_show( $show, array(), Rotation::FIXED, 2 );
		return $show;
	}

	public function test_an_unknown_way_of_presenting_is_refused(): void {
		$saved = Template::save(
			array(
				'title'       => 'Neu',
				'newsroom_id' => $this->newsroom,
				'together'    => 'both',
			)
		);
		$this->assertWPError( $saved );
		$this->assertSame( Together::ALTERNATE, Template::get( $this->show( 'main' ) )['together'] );
	}

	public function test_own_videos_leave_the_talk_as_it_is(): void {
		$this->second();
		$show = $this->show( 'talk' );
		$film = $this->own_video( $this->newsroom );
		$this->decide( $film, 'approved' );
		list( $plain ) = $this->produce( $show );
		$GLOBALS['wpdb']->query( 'DELETE FROM ' . Schema::table( 'episode_items' ) ); // phpcs:ignore WordPress.DB
		Videos::save(
			$show,
			array(
				array(
					'id'    => $film,
					'place' => 'start',
				),
				array(
					'id'    => $film,
					'place' => 'story_1',
				),
			)
		);
		list( $e ) = $this->produce( $show, 60 );
		$this->assertSame( 'approved', $e->status );
		$this->assertSame( $plain->script->speakers(), $e->script->speakers() );
		$segments = $e->script->segments;
		$at       = array_keys( $e->script->videos() );
		$this->assertCount( 2, $at );
		$this->assertSame( 0, $at[0] );
		$this->assertSame( 'answer', $segments[ $at[1] - 1 ]->role, 'Questions and answers of a story stay together.' );
		$this->assertSame( $segments[2]->event_id, $segments[ $at[1] - 1 ]->event_id );
		$this->assertNotSame( $segments[2]->event_id, $segments[ $at[1] + 1 ]->event_id );
		$job    = $this->job( $e )['segments'];
		$others = array_values( array_filter( $job, static fn( array $s ): bool => empty( $s['video'] ) ) );
		$this->assertCount( count( $job ) - 2, $others );
		$this->assertEquals( array_column( $this->job( $plain )['segments'], 'text' ), array_column( $others, 'text' ) );
		$this->assertEquals( array_column( $this->job( $plain )['segments'], 'scene' ), array_column( $others, 'scene' ) );

		// A reel is about one story and never has the video.
		$reel = fn( Episode $of ): array => ( new Factory( $this->source() ) )->build( 2, $of, Template::get( $show ), true, $of->script->segments[ array_search( 'story', array_column( $of->script->segments, 'type' ), true ) ]->event_id )->to_array()['segments'];
		$this->assertSame( $reel( $plain ), $reel( $e ) );
	}

	public function test_the_outfit_of_a_show_reaches_the_job_for_everybody(): void {
		$second    = $this->second();
		$first     = Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id;
		$show      = $this->show( 'talk' );
		list( $e ) = $this->produce( $show );
		$pictures  = array();
		foreach ( array( 'first', 'second', 'dress', 'suit' ) as $name ) {
			$pictures[ $name ] = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		}
		foreach ( array(
			'first'  => $first,
			'second' => $second,
		) as $name => $id ) {
			Repository::save_staff(
				array(
					'id'     => $id,
					'images' => array( $pictures[ $name ] ),
				)
			);
			Looks::save( $id, Looks::PICTURE, array( 'y' => 0.7 ) + Looks::MOUTH );
		}
		$shown = function () use ( $e ): array {
			$job = $this->job( $e );
			return array_column( array( $job['presenter'], ...$job['co_presenters'] ), 'image_attachment' );
		};
		$this->assertSame( array( $pictures['first'], $pictures['second'] ), $shown(), 'Without a choice the first picture counts.' );

		$other = $this->show( 'main' );
		Outfits::save( Repository::member( $first ), array( $show => $pictures['suit'] ) );
		Outfits::save(
			Repository::member( $second ),
			array(
				$show  => $pictures['dress'],
				$other => $pictures['suit'],
				999999 => $pictures['suit'],
			)
		);
		$this->assertSame( array( $show, $other ), array_keys( Outfits::of( $second ) ) );
		$this->assertSame( array( $pictures['suit'], $pictures['dress'] ), $shown() );
		$this->assertSame( 0.7, $this->job( $e )['co_presenters'][0]['mouth']['y'] );

		wp_delete_attachment( $pictures['dress'], true );
		$this->assertSame( array( $pictures['suit'], $pictures['second'] ), $shown(), 'A deleted picture gives way to the first one.' );

		// It replaces a figure, too.
		Looks::save( $first, 'kim', array() );
		$presenter = $this->job( $e )['presenter'];
		$this->assertArrayNotHasKey( 'figure', $presenter );
		$this->assertSame( $pictures['suit'], $presenter['image_attachment'] );
		Outfits::save( Repository::member( $first ), array( $show => 0 ) );
		$this->assertSame( 'kim', $this->job( $e )['presenter']['figure'] );
	}

	public function test_a_talk_that_waited_too_long_is_skipped(): void {
		list( $e, $job ) = $this->produce( $this->show( 'talk' ) );
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB
			$wpdb->prefix . 'anh_jobs',
			array(
				'available_at' => 0,
				'created_at'   => time() - 3 * DAY_IN_SECONDS,
			),
			array( 'id' => $job['id'] )
		);
		$this->run_producer();
		$this->assertSame( 'missing: presenters', self::skipped( Episode::load( $e->id ) ) );
	}

	public function test_a_talk_waits_for_a_second_voice(): void {
		$this->language = 'fr';
		$this->second();
		$this->assertSame( 'missing: voices', $this->produce( $this->show( 'talk' ) )[1]['error'] );
	}

	public function test_other_types_go_on_with_one_person(): void {
		foreach ( array( 'main', 'weekly' ) as $format ) {
			list( $e, $job ) = $this->produce( $this->show( $format ) );
			$this->assertSame( 'done', $job['status'] );
			$this->assertContains( 'story', array_column( $e->script->segments, 'type' ) );
		}
	}

	public function test_a_talk_never_goes_on_air_with_one_person(): void {
		$second    = $this->second();
		list( $e ) = $this->produce( $this->show( 'talk' ) );
		Repository::set_active( $second, false );
		$engine = new Engine( $this->source(), $this->ai() );
		$engine->recast_waiting();
		$this->assertSame( $e->script_hash, Episode::load( $e->id )->script_hash, 'Nobody can take over.' );
		try {
			$this->job( $e );
			$this->fail( 'The renderer must wait.' );
		} catch ( RenderLimit $limit ) {
			$this->assertSame( 'missing: presenters', $limit->getMessage() );
		}

		$third = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Dritte Stimme',
			)
		);
		$user  = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		Membership::set( $user, array( $this->newsroom ) );
		$engine->withdraw( Actor::real( $user ), $e->id, $e->script_hash );
		$stale = $engine->approve( Actor::real( $user ), $e->id, Episode::load( $e->id )->script_hash );
		$this->assertSame( 'anh_approval_stale', $stale->get_error_code() );
		$speakers = Episode::load( $e->id )->script->speakers();
		$this->assertCount( 2, $speakers );
		$this->assertContains( $third, $speakers );
	}

	public function test_rules_cover_every_block(): void {
		$this->second();
		list( $e ) = $this->produce( $this->show( 'talk' ) );
		$failed    = function ( Episode $episode, string $verdict = '' ): array {
			$checks = ( new Rules( $this->source( $verdict ) ) )->check( $episode, Template::get( $episode->show_id ) );
			return array_values( array_column( array_filter( $checks, static fn( object $c ): bool => ! $c->ok ), 'rule' ) );
		};
		$this->assertSame( array(), $failed( $e ) );
		$this->assertNotSame( array(), $failed( $e, 'falsch' ) );

		foreach ( array( 'question', 'answer' ) as $role ) {
			$found = array_search( $role, array_column( $e->script->segments, 'role' ), true );
			$this->assertNotSame( array(), $failed( $this->reworded( $e, $found, 'Es waren 4711 Menschen in Bregenz. ' . $e->script->segments[ $found ]->text ) ), $role );
		}
		foreach ( array(
			'press' => array( 'agreement', 'difference' ),
			'theme' => array( 'known' ),
		) as $format => $roles ) {
			list( $other ) = $this->produce( $this->show( $format, array( 'focus' => 'verkehr' ) ) );
			$this->assertSame( array(), $failed( $other ) );
			foreach ( $roles as $role ) {
				$found = array_search( $role, array_column( $other->script->segments, 'role' ), true );
				$this->assertNotSame( array(), $failed( $this->reworded( $other, $found, 'Es waren 4711 Menschen in Bregenz. ' . $other->script->segments[ $found ]->text ) ), $role );
			}
		}
		// Both ends must say that the two are virtual.
		$last = array_key_last( $e->script->segments );
		foreach ( array( 0, $last ) as $index ) {
			$text = str_replace( 'Die beiden Personen in diesem Gespräch sind virtuell.', '', $e->script->segments[ $index ]->text );
			$this->assertContains( 'disclosure', $failed( $this->reworded( $e, $index, $text ) ) );
		}
	}

	/**
	 * The episode with one block changed by hand, past the editor.
	 */
	private function reworded( Episode $e, int $index, string $text ): Episode {
		$segments           = $e->script->segments;
		$segments[ $index ] = $segments[ $index ]->reworded( $text, 'person' );
		$script             = $e->script->with_segments( $segments );
		$stored             = Store::read( $e->id );
		Store::write( $e->id, array( 'script' => $script->to_array() ) + $stored );
		$changed = Episode::load( $e->id );
		Store::write( $e->id, $stored );
		return $changed;
	}

	public function test_a_story_with_a_picture_is_told_at_the_screen(): void {
		$file = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $this->posts[1] );
		set_post_thumbnail( $this->posts[1], $file );
		list( $e ) = $this->produce( $this->show( 'main' ) );
		$scenes    = array();
		foreach ( $this->job( $e )['segments'] as $segment ) {
			$scenes[ $segment['type'] . $segment['event_id'] ] = $segment['scene'];
		}
		$this->assertSame( 'desk', $scenes['intro0'] );
		$this->assertSame( 'screen', $scenes['headlines0'] );
		$this->assertSame( 'screen', $scenes['story1'] );
		$this->assertSame( 'desk', $scenes['story2'] );
	}
}

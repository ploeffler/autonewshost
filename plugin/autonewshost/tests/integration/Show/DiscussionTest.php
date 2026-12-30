<?php
/**
 * Discussions inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Reel\Factory;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Rest\Heute;
use Autonewshost\Rest\SendungenFolgen;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Script;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Staff\Presenters;

require_once dirname( __DIR__ ) . '/Video/VideoFiles.php';

/**
 * From the queue to the render job.
 */
class DiscussionTest extends WP_UnitTestCase {

	use VideoFiles;

	private const VIRTUAL = 'Alle Personen in dieser Diskussion sind virtuell. Das Gespräch wurde von einer KI erstellt.';

	private int $newsroom;

	private int $post;

	/**
	 * Stance of the second medium.
	 */
	private string $stance = 'widerspricht';

	private string $verdict = '';

	private string $language = 'de';

	/**
	 * Every request to the AI.
	 *
	 * @var Request[]
	 */
	private array $requests = array();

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
		$this->post     = self::factory()->post->create( array( 'post_title' => 'Die neue Stadtbahn in Linz' ) );
	}

	public function tear_down(): void {
		self::delete_files();
		Actor::reset();
		parent::tear_down();
	}

	private function source(): ArrayEventSource {
		$quote = static fn( int $source, string $stance, string $quote ): array => array(
			'source_id' => $source,
			'stance'    => $stance,
			'quote'     => $quote,
		);
		return new ArrayEventSource(
			array( new Event( 1, title: 'Die neue Stadtbahn in Linz', summary: 'In Linz wird über die neue Stadtbahn gestritten.', status: 'checked', rating: 'contradictory', last_at: time() - 600, publisher_count: 3, post_id: $this->post, language: $this->language ) ),
			array(
				1 => array(
					new Claim( 0, 1, text: 'Die Stadtbahn wird teurer als geplant.', rating: 'contradictory', evidence: array( $quote( 11, 'stuetzt', 'Die Kosten steigen.' ), $quote( 12, $this->stance, 'Der Kostenrahmen hält.' ), $quote( 13, 'stuetzt' === $this->stance ? 'stuetzt' : 'teilweise', 'Nur der Tunnel wird teurer.' ) ), editorial_verdict: $this->verdict ),
				),
			),
			array( 1 => array( new SourceRef( 11, publisher: 'Stadtblatt', url: 'https://example.org/1' ), new SourceRef( 12, publisher: 'Landesfunk', url: 'https://example.net/1' ), new SourceRef( 13, publisher: 'Volksbote', url: 'https://example.com/1' ) ) )
		);
	}

	private function ai(): FakeAi {
		return new FakeAi(
			function ( Request $r ): array {
				$this->requests[] = $r;
				if ( 'approval_review' === $r->purpose ) {
					return array(
						'ok'       => true,
						'problems' => array(),
					);
				}
				return array_intersect_key(
					array(
						'question' => 'Wird die Stadtbahn teurer?',
						'for'      => 'Die Kosten steigen demnach.',
						'against'  => 'Der Kostenrahmen hält demnach.',
						'partly'   => 'Teurer wird demnach nur der Tunnel.',
					),
					$r->schema['properties']
				);
			}
		);
	}

	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Streitfrage',
				'newsroom_id' => $this->newsroom,
				'format'      => 'discussion',
				'language'    => $this->language,
			) + Template::defaults_for( 'discussion' )
		);
	}

	/**
	 * More presenters for the newsroom, which has one.
	 *
	 * @return int[]
	 */
	private function people( int $count ): array {
		return array_map(
			fn( int $i ): int => Repository::save_staff(
				array(
					'newsroom_id' => $this->newsroom,
					'role'        => Roles::PRESENTER,
					'name'        => 'Stimme ' . $i,
				)
			),
			range( 1, $count )
		);
	}

	/**
	 * @return array{0:Episode,1:array<string,mixed>} Episode and job.
	 */
	private function produce( int $show ): array {
		$id  = Episodes::create( $show, time() );
		$job = Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source(), $this->ai() ) )->run();
		return array( Episode::load( $id ), Jobs::get( $job ) );
	}

	private static function skipped( Episode $e ): string {
		$log = Log::of( 'episode', $e->id );
		return 'skipped' === $e->status ? (string) end( $log )['details']['reason'] : '';
	}

	private function chief(): Actor {
		$user = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		Membership::set( $user, array( $this->newsroom ) );
		return Actor::real( $user );
	}

	private function job( Episode $e ): array {
		return ( new JobFactory( $this->source() ) )->build( 1, $e, Template::get( $e->show_id ), false )->to_array();
	}

	public function test_from_the_queue_to_the_render_job(): void {
		$people = $this->people( 3 );
		$show   = $this->show();
		Presenters::save_show( $show, array(), 'fixed', 4 );
		list( $e, $job ) = $this->produce( $show );
		$this->assertSame( array( 'pending', 'done' ), array( $e->status, $job['status'] ), 'A person decides.' );
		$first = Repository::staff( $this->newsroom, Roles::PRESENTER )[0]->id;
		$this->assertSame( array_merge( array( $first ), $people ), $e->script->speakers() );
		$this->assertGreaterThan( 50, $e->seconds );
		$failed = array_filter( ( new Rules( $this->source() ) )->check( $e, Template::get( $show ) ), static fn( object $c ): bool => ! $c->ok );
		$this->assertSame( array(), $failed );

		$engine = new Engine( $this->source(), $this->ai() );
		$actor  = $this->chief();
		$this->assertSame( 'approved', $engine->approve( $actor, $e->id, $e->script_hash )->status );
		$data = $this->job( Episode::load( $e->id ) );
		$this->assertSame( array( 'round', 'close', 'close', 'close' ), array_slice( array_column( $data['segments'], 'scene' ), 0, 4 ) );
		$this->assertSame( 'round', end( $data['segments'] )['scene'] );
		$this->assertSame( 'total', $data['segments'][0]['insert'] );
		$this->assertArrayNotHasKey( 'insert', $data['segments'][1] );
		$this->assertSame( 'round', $data['segments'][2]['insert'] );
		$voices = array_merge( array( $data['presenter']['voice'] ), array_column( $data['co_presenters'], 'voice' ) );
		$this->assertCount( 4, array_unique( $voices ) );

		// The first text about the story is the state of the facts.
		$reel = ( new Factory( $this->source() ) )->build( 2, Episode::load( $e->id ), Template::get( $show ), false, 1 )->to_array();
		$this->assertStringContainsString( 'Der Stand der Fakten.', $reel['segments'][0]['text'] );
	}

	public function test_own_videos_leave_the_discussion_as_it_is(): void {
		$this->people( 3 );
		$show = $this->show();
		Presenters::save_show( $show, array(), 'fixed', 4 );
		$film = $this->own_video( $this->newsroom );
		$this->decide( $film, 'approved' );
		$entry = array( 'id' => $film );
		Videos::save( $show, array( $entry + array( 'place' => 'story_1' ), $entry + array( 'place' => 'end' ) ) );
		list( $e ) = $this->produce( $show );
		$types     = array_column( $e->script->segments, 'type' );
		$this->assertSame( 'video', end( $types ) );
		$this->assertCount( 2, $e->script->videos() );
		$this->assertCount( 4, $e->script->speakers() );
		$failed = array_filter( ( new Rules( $this->source() ) )->check( $e, Template::get( $show ) ), static fn( object $c ): bool => ! $c->ok );
		$this->assertSame( array(), $failed );
		$this->assertSame( 'approved', ( new Engine( $this->source(), $this->ai() ) )->approve( $this->chief(), $e->id, $e->script_hash )->status );
		$segments = $this->job( Episode::load( $e->id ) )['segments'];
		$this->assertCount( 2, array_filter( array_column( $segments, 'video' ) ) );
		foreach ( $segments as $segment ) {
			$this->assertSame( empty( $segment['video'] ), '' !== $segment['text'] );
		}
		foreach ( $this->requests as $request ) {
			$this->assertStringNotContainsString( 'Geheim Video', (string) wp_json_encode( $request ) );
		}
	}

	public function test_it_waits_for_three_people_and_says_so(): void {
		$this->people( 1 );
		$show            = $this->show();
		list( $e, $job ) = $this->produce( $show );
		$this->assertSame( array( 'planned', 'missing: presenters' ), array( $e->status, $job['error'] ) );
		$this->assertSame( array(), $this->requests );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_url_params( array( 'id' => $e->id ) );
		$this->assertSame( 3, SendungenFolgen::show( Actor::real( $admin ), $request )['needs'] );
		$problems = ( new ReflectionMethod( Heute::class, 'problems' ) )->invoke( null, Actor::real( $admin ), array( $show => Template::get( $show ) ) );
		$this->assertSame( array( 'missing: presenters', 3 ), array( $problems[0]['error'], $problems[0]['needs'] ) );
	}

	public function test_it_waits_for_enough_voices(): void {
		$this->language = 'en';
		$this->people( 2 );
		$this->assertSame( 'missing: voices', $this->produce( $this->show() )[1]['error'] );
	}

	public function test_without_a_disputed_story_there_is_no_episode(): void {
		$this->people( 2 );
		$this->stance = 'stuetzt';
		$this->assertSame( 'no_story_positions', self::skipped( $this->produce( $this->show() )[0] ) );
		$this->stance  = 'widerspricht';
		$this->verdict = 'falsch';
		$this->assertSame( 'no_story_positions', self::skipped( $this->produce( $this->show() )[0] ) );
		$this->verdict = '';
		$this->assertSame( 'no_focus', self::skipped( $this->produce( $this->show( array( 'focus' => 'gibt-es-nicht' ) ) )[0] ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_the_selection_is_announced_even_if_it_is_empty(): void {
		$this->people( 2 );
		$seen = array();
		add_action(
			'anh_selection_made',
			static function ( int $episode, Selection $selection, array $show ) use ( &$seen ): void {
				$seen[] = array( $episode, count( $selection->items ), array_column( $selection->skipped, 'code' ), $show['id'] );
			},
			10,
			3
		);
		$show         = $this->show();
		$full         = $this->produce( $show )[0]->id;
		$this->stance = 'stuetzt';
		$other        = $this->show();
		$empty        = $this->produce( $other )[0]->id;
		$this->assertSame( array( array( $full, 1, array(), $show ), array( $empty, 0, array( 'no_positions' ), $other ) ), $seen );
	}

	public function test_changes_by_hand_keep_the_disclosure_and_the_basis(): void {
		$this->people( 2 );
		list( $e ) = $this->produce( $this->show() );
		$engine    = new Engine( $this->source(), $this->ai() );
		$actor     = $this->chief();
		$last      = array_key_last( $e->script->segments );
		foreach ( array( 0, $last ) as $index ) {
			$result = $engine->edit( $actor, $e->id, $e->script_hash, $index, str_replace( self::VIRTUAL, '', $e->script->segments[ $index ]->text ) );
			$this->assertWPError( $result );
			$segments           = $e->script->segments;
			$segments[ $index ] = $segments[ $index ]->reworded( str_replace( self::VIRTUAL, '', $segments[ $index ]->text ), 'person' );
			$this->assertContains( 'disclosure', $this->failed( $e, $e->script->with_segments( $segments ) ) );
		}
		$position = array_search( 'position', array_column( $e->script->segments, 'role' ), true );
		$opening  = 'Laut Stadtblatt trifft diese Aussage zu.';
		$this->assertStringStartsWith( $opening, $e->script->segments[ $position ]->text );
		$this->assertWPError( $engine->edit( $actor, $e->id, $e->script_hash, $position, 'Die Kosten steigen.' ) );
		$this->assertNotWPError( $engine->edit( $actor, $e->id, $e->script_hash, $position, $opening . ' Ich kenne 4711 Gründe.' ) );
		$changed = Episode::load( $e->id );
		$this->assertContains( 'guard', $this->failed( $changed, $changed->script ) );
	}

	/**
	 * Rules that an episode fails with a script.
	 *
	 * @return string[]
	 */
	private function failed( Episode $e, Script $script ): array {
		$stored = Store::read( $e->id );
		Store::write( $e->id, array( 'script' => $script->to_array() ) + $stored );
		$checks = ( new Rules( $this->source() ) )->check( Episode::load( $e->id ), Template::get( $e->show_id ) );
		Store::write( $e->id, $stored );
		return array_column( array_filter( $checks, static fn( object $c ): bool => ! $c->ok ), 'rule' );
	}

	public function test_nobody_speaks_twice_when_someone_is_deactivated(): void {
		$people    = $this->people( 2 );
		list( $e ) = $this->produce( $this->show( array( 'approval' => 'auto_rules' ) ) );
		$this->assertSame( 'approved', $e->status );
		Repository::set_active( $people[1], false );
		$engine = new Engine( $this->source(), $this->ai() );
		$engine->recast_waiting();
		try {
			$this->job( Episode::load( $e->id ) );
			$this->fail( 'The renderer must wait.' );
		} catch ( RenderLimit $limit ) {
			$this->assertSame( 'missing: presenters', $limit->getMessage() );
		}
		$new = $this->people( 1 )[0];
		$engine->recast_waiting();
		$speakers = Episode::load( $e->id )->script->speakers();
		$this->assertCount( 3, $speakers );
		$this->assertContains( $new, $speakers );
	}

	public function test_the_second_review_sees_who_says_what(): void {
		$this->people( 2 );
		$show = $this->show( array( 'approval' => 'auto_rules' ) );
		update_post_meta( $show, Policy::META, array( 'second_review' => true ) );
		$this->assertSame( 'approved', $this->produce( $show )[0]->status );
		$review = end( $this->requests );
		$this->assertSame( 'approval_review', $review->purpose );
		$this->assertStringContainsString( '"medium":"Landesfunk","stance":"widerspricht","quote":"Der Kostenrahmen hält."', $review->prompt );
	}

	public function test_the_episode_page_names_the_claims(): void {
		$this->people( 2 );
		list( $e ) = $this->produce( $this->show() );
		$list      = ( new ReflectionMethod( SendungenFolgen::class, 'segments' ) )->invoke( null, $e );
		$this->assertSame( array(), $list[0]['claims'], 'Never undefined, also without a source on this site.' );
		$this->assertSame( 'Laut Stadtblatt trifft diese Aussage zu.', $list[3]['fixed'][0] );
	}
}

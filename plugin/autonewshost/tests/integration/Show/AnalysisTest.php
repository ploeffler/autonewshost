<?php
/**
 * Analyses and commentaries inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Episode\Module;
use Autonewshost\Episode\Publisher;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Publish\Feed\Rss;
use Autonewshost\Reel\Factory;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Show\Together;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';

/**
 * From the queue to the published episode.
 */
class AnalysisTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $post;

	private string $rating = 'multiple';

	private bool $disputed = true;

	/**
	 * What the AI says as analysis.
	 */
	private string $analysis = 'Damit ist die Brücke in Salzburg wieder offen.';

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
		$this->post     = self::factory()->post->create( array( 'post_title' => 'Die Brücke in Salzburg ist wieder offen' ) );
		add_filter( 'anh_renderers', static fn(): array => array( new MockRenderer() ) );
		RenderModule::register();
		Module::register();
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		) as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	public function test_two_presenters_keep_the_disclosure_of_a_commentary(): void {
		Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite Stimme',
			)
		);
		// The second presenter's part of the greeting is the name of the station.
		Repository::save_newsroom(
			array(
				'id'    => $this->newsroom,
				'style' => array( 'station_name' => 'Radio Beispiel' ),
			)
		);
		$show = $this->show( array( 'together' => Together::ENDS ) );
		Presenters::save_show( $show, array(), Rotation::FIXED, 2 );
		$episode = $this->produce( $show );

		$types = array_count_values( array_column( $episode->script->to_array()['segments'], 'type' ) );
		$this->assertSame( array( 2, 1 ), array( $types['intro'], $types['outro'] ) );
		$checks = ( new Rules( $this->source() ) )->check( $episode, Template::get( $show ) );
		$this->assertNotContains( 'disclosure', array_column( array_filter( $checks, static fn( object $c ): bool => ! $c->ok ), 'rule' ) );
	}

	private function source(): ArrayEventSource {
		$title    = 'Die Brücke in Salzburg ist wieder offen';
		$evidence = static fn( int $source, string $stance, string $quote ): array => array(
			'source_id' => $source,
			'stance'    => $stance,
			'quote'     => $quote,
		);
		return new ArrayEventSource(
			array( new Event( 1, title: $title, summary: $title . '.', status: 'checked', rating: $this->rating, last_at: time() - 600, publisher_count: 2, post_id: $this->post, language: 'de' ) ),
			array(
				1 => array(
					new Claim( 1, 1, text: $title . '.', rating: $this->rating, evidence: array( $evidence( 1, 'stuetzt', $title . '.' ) ) ),
					new Claim( 2, 1, text: 'Die Brücke ist vollständig saniert.', rating: 'contradictory', evidence: $this->disputed ? array( $evidence( 1, 'stuetzt', 'Alles ist saniert.' ), $evidence( 2, 'widerspricht', 'Die Pfeiler sind noch nicht saniert.' ) ) : array( $evidence( 1, 'stuetzt', 'Alles ist saniert.' ) ) ),
				),
			),
			array(
				1 => array(
					new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ),
					new SourceRef( 2, publisher: 'Landesfunk', url: 'https://example.net/2' ),
				),
			)
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( fn( Request $r ): array => array( 'text' => str_contains( $r->system, 'analysis of one news item' ) ? $this->analysis : '' ) );
	}

	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Nachgefragt',
				'newsroom_id' => $this->newsroom,
				'format'      => 'analysis',
				'language'    => 'de',
				'channels'    => array( 'website', 'feed', 'social' ),
			) + Template::defaults_for( 'analysis' )
		);
	}

	private function produce( int $show ): Episode {
		$id = Episodes::create( $show, time() );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source(), $this->ai() ) )->run();
		return Episode::load( $id );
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

	private function engine(): Engine {
		return new Engine( $this->source(), $this->ai() );
	}

	private static function segment( Episode $e, string $role ): int {
		return (int) array_search( $role, array_column( $e->script->segments, 'role' ), true );
	}

	public function test_an_analysis_is_labelled_everywhere_up_to_the_published_episode(): void {
		$show = $this->show();
		$e    = $this->produce( $show );
		$this->assertSame( 'pending', $e->status, 'A person decides.' );
		$roles = array_values( array_filter( array_column( $e->script->segments, 'role' ) ) );
		$this->assertSame( array( 'known', 'open', 'analysis', 'counter' ), $roles );
		$this->assertStringContainsString( 'Es folgt eine Analyse.', $e->script->segments[0]->text );
		$this->assertStringContainsString( 'Das war unsere Analyse.', $e->script->segments[ array_key_last( $e->script->segments ) ]->text );
		$counter = $e->script->segments[ self::segment( $e, 'counter' ) ]->text;
		$this->assertStringContainsString( 'Landesfunk widerspricht dieser Aussage', $counter );
		$this->assertStringContainsString( 'Die Pfeiler sind noch nicht saniert.', $counter );

		// The label cannot be written away.
		foreach ( array( 0, array_key_last( $e->script->segments ) ) as $index ) {
			$text = preg_replace( '/(Es folgt eine|Das war unsere) Analyse\./u', '', $e->script->segments[ $index ]->text );
			$this->assertWPError( $this->engine()->edit( $this->chief(), $e->id, $e->script_hash, $index, $text ) );
		}

		$this->assertSame( 'approved', $this->engine()->approve( $this->chief(), $e->id, $e->script_hash )->status );
		$job = ( new JobFactory( $this->source() ) )->build( 1, Episode::load( $e->id ), Template::get( $show ), false )->to_array();
		$this->assertSame( 'Analyse', $job['breaking'], 'The insert in the picture.' );
		$this->assertSame( array( 'screen', 'desk', 'desk' ), array( $job['segments'][1]['scene'], $job['segments'][2]['scene'], $job['segments'][3]['scene'] ) );

		( new Runner( $this->source(), $this->ai() ) )->run();
		$post = ( new Publisher( $this->source(), $this->ai() ) )->publish( $e->id );
		$this->assertSame( 'publish', get_post_status( $post ) );
		$this->assertStringStartsWith( 'Analyse: Nachgefragt', get_post( $post )->post_title );
		$this->assertStringContainsString( '<title>Analyse: Nachgefragt', Rss::render( $show, Rss::PODCAST ) );
		$draft = ( new Builder( $this->source(), $this->ai() ) )->build( $e->id, 'mastodon' );
		$this->assertNotWPError( $draft );
		$this->assertStringContainsString( 'Analyse: Nachgefragt', $draft->text );
		// Neither a story of the newsdesk nor a post of the website.
		$this->assertNotSame( 'post', get_post_type( $post ) );

		try {
			( new Factory( $this->source() ) )->build( 2, Episode::load( $e->id ), Template::get( $show ), false, 1 );
			$this->fail( 'There must be no short video.' );
		} catch ( RenderException $error ) {
			$this->assertStringContainsString( 'no short videos', $error->getMessage() );
		}
	}

	public function test_a_commentary_needs_a_person_and_their_words(): void {
		$without = Template::save( array( 'title' => 'Meinung', 'newsroom_id' => $this->newsroom, 'format' => 'analysis', 'commentary' => 'comment' ) + Template::defaults_for( 'analysis' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertWPError( $without );

		$show = $this->show(
			array(
				'commentary'     => 'comment',
				'comment_author' => 'Eva Muster',
				'approval'       => 'auto_rules',
			)
		);
		$e    = $this->produce( $show );
		$this->assertSame( 'pending', $e->status, 'Never approved by itself.' );
		$this->assertStringContainsString( 'Es folgt ein Kommentar von Eva Muster.', $e->script->segments[0]->text );
		$place = self::segment( $e, 'comment' );
		$this->assertSame( 'Der Kommentar von Eva Muster:', $e->script->segments[ $place ]->text, 'The AI writes no opinion.' );
		$actor = $this->chief();
		$this->assertSame( 'anh_approval_blocked', $this->engine()->approve( $actor, $e->id, $e->script_hash )->get_error_code() );
		$this->assertWPError( $this->engine()->edit( $actor, $e->id, $e->script_hash, $place, 'Ich finde das gut.' ), 'The name stays.' );
		$this->assertNotWPError( $this->engine()->edit( $actor, $e->id, $e->script_hash, $place, 'Der Kommentar von Eva Muster: Ich finde das gut.' ) );
		$e = Episode::load( $e->id );
		$this->assertSame( 'approved', $this->engine()->approve( $actor, $e->id, $e->script_hash )->status );
		$job = ( new JobFactory( $this->source() ) )->build( 1, Episode::load( $e->id ), Template::get( $show ), false )->to_array();
		$this->assertSame( 'Kommentar', $job['breaking'] );
	}

	public function test_a_single_source_alone_is_not_enough(): void {
		$this->rating   = 'single';
		$this->disputed = false;
		$e              = $this->produce( $this->show( array( 'min_rating' => 'single' ) ) );
		$this->assertSame( 'no_story_corroborated', self::skipped( $e ) );
	}

	public function test_an_unsupported_fact_is_rejected(): void {
		$this->analysis = 'Die Sanierung hat 4711 Millionen Euro gekostet.';
		$e              = $this->produce( $this->show() );
		$this->assertSame( 'no_text', self::skipped( $e ) );
	}

	public function test_without_a_counter_position_the_text_says_so(): void {
		$this->disputed = false;
		$e              = $this->produce( $this->show() );
		$this->assertSame( 'Eine belegte Gegenposition haben wir in unseren Quellen nicht gefunden.', $e->script->segments[ self::segment( $e, 'counter' ) ]->text );
	}

	public function test_a_search_brings_an_attributed_counter_position(): void {
		$this->disputed = false;
		$e              = $this->produce( $this->show() );
		// What the search attached to the story.
		$this->disputed = true;
		$searched       = 0;
		$result         = $this->engine()->counter(
			$this->chief(),
			$e->id,
			$e->script_hash,
			1,
			static function () use ( &$searched ): bool {
				++$searched;
				return true;
			}
		);
		$this->assertNotWPError( $result );
		$this->assertSame( 1, $searched );
		$e    = Episode::load( $e->id );
		$text = $e->script->segments[ self::segment( $e, 'counter' ) ]->text;
		$this->assertStringContainsString( 'Landesfunk widerspricht', $text );
		$this->assertStringContainsString( 'Wörtlich heißt es dort: Die Pfeiler sind noch nicht saniert.', $text );
	}

	public function test_the_new_type_is_no_part_of_other_shows(): void {
		$format = Autonewshost\Show\Formats::load()['main'];
		$this->assertSame( array(), Autonewshost\Show\Formats::roles( $format ) );
		$this->assertSame( array(), array_filter( ( new Rules( $this->source() ) )->check( $this->produce( $this->show() ), Template::get( $this->show() ) ), static fn( object $c ): bool => 'commentary' === $c->rule ) );
	}
}

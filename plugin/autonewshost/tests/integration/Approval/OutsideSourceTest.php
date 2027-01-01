<?php
/**
 * A show type without news, inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Check;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;

/**
 * The basis of a show type without news: its own block instead of stories, its own rules.
 */
class OutsideSourceTest extends WP_UnitTestCase {

	private int $newsroom;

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
		$this->source();
	}

	public function tear_down(): void {
		remove_all_filters( 'anh_show_formats' );
		remove_all_filters( 'anh_show_sources' );
		Actor::reset();
		parent::tear_down();
	}

	/**
	 * Registers the format "saying" and its source, which hands back the text of the day.
	 */
	private function source(): void {
		add_filter(
			'anh_show_formats',
			static function ( array $formats ): array {
				$formats['saying'] = array(
					'id'        => 'saying',
					'title'     => 'Spruch des Tages',
					'kind'      => 'regular',
					'duration'  => array(
						'target' => 20,
						'min'    => 5,
						'max'    => 60,
					),
					'max_items' => 1,
					'source'    => 'saying',
					'fields'    => array( 'min_rating' => false ),
					'segments'  => array(
						array( 'type' => 'intro' ),
						array( 'type' => 'saying' ),
						array( 'type' => 'outro' ),
					),
				);
				return $formats;
			}
		);
		add_filter(
			'anh_show_sources',
			static function ( array $sources ): array {
				$sources['saying'] = array(
					'section'  => 'saying',
					'label'    => 'Spruch des Tages',
					'material' => static fn(): array => array( new Segment( 'saying', 'Heute vor Jahren brannte die Lagerhalle in Graz.' ) ),
				);
				return $sources;
			}
		);
	}

	/**
	 * Words no story; the second review answers yes.
	 */
	private function ai(): FakeAi {
		return new FakeAi(
			static function ( Request $request ): array {
				return 'approval_review' === $request->purpose
					? array(
						'ok'       => true,
						'problems' => array(),
					)
					: array( 'text' => '' );
			}
		);
	}

	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Spruch',
				'newsroom_id' => $this->newsroom,
				'format'      => 'saying',
				'language'    => 'de',
				'approval'    => 'auto_rules',
			)
		);
	}

	private function episode( int $show_id ): int {
		return Episodes::create( $show_id, time() );
	}

	/**
	 * Stores a script for an episode, as the writer would have left it.
	 *
	 * @param int      $episode_id Episode.
	 * @param Segment[] $segments  Blocks of the script.
	 */
	private function script( int $episode_id, array $segments ): Episode {
		$script = new Script( Script::READY, 'de', false, $segments );
		Store::write( $episode_id, array( 'script' => $script->to_array() ) );
		Episodes::set_script( $episode_id, $script->hash() );
		return Episode::load( $episode_id );
	}

	private function engine(): Engine {
		return new Engine( new ArrayEventSource( array() ), $this->ai() );
	}

	public function test_a_show_without_news_runs_from_the_job_to_a_releasable_episode(): void {
		$ai   = $this->ai();
		$show = $this->show();
		$id   = $this->episode( $show );
		$job  = Jobs::enqueue(
			Schedule::JOB,
			array(
				'show_id' => $show,
				'trigger' => 'schedule',
			),
			array( 'episode_id' => $id )
		);

		$this->assertSame( 1, ( new Producer( new ArrayEventSource( array() ), $ai ) )->run() );

		$this->assertSame( 'done', Jobs::get( $job )['status'] );
		$row = Episodes::get( $id );
		$this->assertSame( 'approved', $row['status'], wp_json_encode( Log::of( 'episode', $id ) ) );
		$this->assertTrue( $row['auto_approved'] );

		$script = Episode::load( $id )->script;
		$this->assertSame( array( 'intro', 'saying', 'outro' ), array_column( $script->segments, 'type' ) );
		$this->assertStringContainsString( 'Lagerhalle', $script->text() );
		Gate::assert( $script->payload() );
		$this->assertSame( array(), $ai->requests, 'The source brings the words, so nothing is asked.' );
		$this->assertTrue( $this->engine()->is_releasable( $id ) );
	}

	public function test_a_script_without_the_block_of_its_source_stays_a_draft(): void {
		$show     = $this->show();
		$episode  = $this->script( $this->episode( $show ), array( new Segment( 'intro', 'Willkommen.' ) ) );
		$decision = $this->engine()->decide( $episode );

		$this->assertSame( 'draft', $decision->status );
		$this->assertContains( 'script', $decision->reasons );
	}

	public function test_the_disclosure_is_demanded_of_a_show_without_news_as_well(): void {
		$show    = $this->show();
		$episode = $this->script(
			$this->episode( $show ),
			array(
				new Segment( 'intro', 'Willkommen.' ),
				new Segment( 'saying', 'Heute vor Jahren brannte die Lagerhalle in Graz.' ),
			)
		);

		$decision = $this->engine()->decide( $episode );

		$this->assertSame( 'draft', $decision->status );
		$this->assertContains( 'disclosure', $decision->reasons );
	}

	public function test_a_show_without_news_brings_its_own_rules(): void {
		add_filter( 'anh_approval_checks', array( $this, 'failing_rule' ) );
		$show = $this->show();
		$id   = $this->episode( $show );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );

		( new Producer( new ArrayEventSource( array() ), $this->ai() ) )->run();

		$this->assertSame( 'draft', Episodes::get( $id )['status'] );
		$draft = array_values( array_filter( Log::of( 'episode', $id ), static fn( array $entry ): bool => 'draft' === $entry['action'] ) );
		$this->assertSame( array( 'own_rule' ), $draft[0]['details']['rules'] );
	}

	public function test_the_own_rules_do_not_count_for_a_show_with_news(): void {
		add_filter( 'anh_approval_checks', array( $this, 'failing_rule' ) );
		$show    = (int) Template::save(
			array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		$episode = $this->script( $this->episode( $show ), array( new Segment( 'story', 'Die Brücke in Salzburg ist wieder offen.' ) ) );
		$rules   = array_map(
			static fn( Check $check ): string => $check->rule,
			( new Rules( new ArrayEventSource( array() ) ) )->check( $episode, Template::get( $show ) )
		);

		$this->assertNotContains( 'own_rule', $rules );
		$this->assertContains( 'guard', $rules );
	}

	/**
	 * A rule of a source that never passes.
	 *
	 * @param Check[] $checks Checks of the source.
	 * @return Check[]
	 */
	public function failing_rule( array $checks ): array {
		$checks[] = new Check( 'own_rule', false, true );
		return $checks;
	}

	public function test_the_source_brings_the_text_without_a_story(): void {
		$show    = $this->show( array( 'approval' => 'human_draft' ) );
		$episode = $this->script(
			$this->episode( $show ),
			array(
				new Segment( 'intro', 'Willkommen.' ),
				new Segment( 'saying', 'Heute vor Jahren brannte die Lagerhalle in Graz.' ),
			)
		);

		$decision = $this->engine()->decide( $episode );

		$this->assertSame( 'draft', $decision->status );
		// Only the disclosure is missing; the missing story is no reason of its own.
		$this->assertSame( array( 'disclosure' ), $decision->reasons );
	}
}

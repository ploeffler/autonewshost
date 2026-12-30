<?php
/**
 * Approval inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\PreviewActions;
use Autonewshost\Admin\PreviewPages;
use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Decision;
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
use Autonewshost\Roles\Installer;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Roles\Assignments;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

/**
 * Levels, rules, versions, people and the queue.
 */
class ApprovalTest extends WP_UnitTestCase {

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
	}

	public function tear_down(): void {
		Actor::reset();
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Three events. $variant: "ok", "no_evidence" or "false" (judged false by the editors).
	 */
	private function source( string $variant = 'ok', bool $breaking = false ): ArrayEventSource {
		$events  = array();
		$claims  = array();
		$sources = array();
		$titles  = array(
			1 => 'Die Brücke in Salzburg ist wieder offen',
			2 => 'Der Gemeinderat beschließt ein neues Budget',
			3 => 'Die Feuerwehr löscht einen Brand im Wald',
		);
		foreach ( $titles as $id => $title ) {
			$events[]       = new Event(
				$id,
				title: $title,
				summary: $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
				status: 'checked',
				rating: 'multiple',
				last_at: time() - 600,
				publisher_count: 2,
				post_id: 100 + $id,
				breaking: $breaking,
				breaking_at: $breaking ? time() - 600 : 0,
				language: 'de'
			);
			$evidence       = 'no_evidence' === $variant ? array() : array(
				array(
					'source_id' => $id,
					'stance'    => 'supports',
					'quote'     => $title,
				),
			);
			$claims[ $id ]  = array( new Claim( $id, $id, text: $title, rating: 'multiple', evidence: $evidence, editorial_verdict: 'false' === $variant ? 'falsch' : '' ) );
			$sources[ $id ] = array( new SourceRef( $id, publisher: 'Stadtblatt', url: "https://example.org/$id" ) );
		}
		return new ArrayEventSource( $events, $claims, $sources );
	}

	/**
	 * Words no story, so the material itself is read; the second review answers $review.
	 */
	private function ai( mixed $review = true ): FakeAi {
		return new FakeAi(
			static function ( Request $request ) use ( $review ): array {
				if ( 'approval_review' !== $request->purpose ) {
					return array( 'text' => '' );
				}
				if ( $review instanceof LimitReached ) {
					throw $review;
				}
				return array(
					'ok'       => $review,
					'problems' => array(),
				);
			}
		);
	}

	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
	}

	/**
	 * A written episode that is still to be decided.
	 */
	private function written( int $show_id, ?int $planned = null ): Episode {
		$source = $this->source();
		$show   = Template::get( $show_id );
		$id     = Episodes::create( $show_id, $planned );
		$level  = Policy::level( $show, false );
		$chosen = ( new Selector( $source ) )->select( $show, new DateTimeImmutable() );
		$script = ( new Writer( $source, $this->ai() ) )->write( $chosen, array( 'approval' => $level ) + $show );
		$prints = array();
		foreach ( $chosen->items as $item ) {
			$prints[ $item->event->id ] = Rules::fingerprint( $item->event, $source->claims( $item->event->id ) );
		}
		Store::write(
			$id,
			array(
				'script'   => $script->to_array(),
				'seconds'  => $chosen->seconds,
				'material' => $prints,
			)
		);
		Episodes::set_script( $id, $script->hash() );
		return Episode::load( $id );
	}

	private function engine( string $variant = 'ok', mixed $review = true ): Engine {
		return new Engine( $this->source( $variant ), $this->ai( $review ) );
	}

	private function person( string $role ): Actor {
		$user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
		Membership::set( $user_id, array( $this->newsroom ) );
		return Actor::real( $user_id );
	}

	public static function matrix(): array {
		return array(
			// Level, material, expected status.
			array( 'auto', 'ok', 'approved' ),
			array( 'auto_rules', 'ok', 'approved' ),
			array( 'human_draft', 'ok', 'draft' ),
			array( 'human_required', 'ok', 'pending' ),
			array( 'auto', 'no_evidence', 'approved' ),
			array( 'auto_rules', 'no_evidence', 'draft' ),
			array( 'human_draft', 'no_evidence', 'draft' ),
			array( 'human_required', 'no_evidence', 'pending' ),
			array( 'auto', 'false', 'draft' ),
			array( 'auto_rules', 'false', 'draft' ),
			array( 'human_draft', 'false', 'draft' ),
			array( 'human_required', 'false', 'draft' ),
		);
	}

	/**
	 * @dataProvider matrix
	 */
	public function test_level_and_rules( string $level, string $variant, string $expected ): void {
		$episode  = $this->written( $this->show( array( 'approval' => $level ) ) );
		$decision = $this->engine( $variant )->decide( $episode );
		$this->assertSame( $expected, $decision->status, implode( ', ', $decision->reasons ) );
		$after = Episode::load( $episode->id );
		$this->assertSame( $expected, $after->status );
		// Only an approval by rules may say that no person approved it.
		$this->assertSame( 'approved' === $expected, $after->script->auto_approved );
		$this->assertSame( $after->script->hash(), $after->script_hash );
	}

	public function test_fully_virtual_from_the_schedule_to_a_releasable_episode(): void {
		$show = $this->show();
		$id   = Episodes::create( $show, time() );
		$job  = Jobs::enqueue(
			Schedule::JOB,
			array(
				'show_id' => $show,
				'trigger' => 'schedule',
			),
			array( 'episode_id' => $id )
		);

		$this->assertSame( 1, ( new Producer( $this->source(), $this->ai() ) )->run() );

		$this->assertSame( 'done', Jobs::get( $job )['status'] );
		$row = Episodes::get( $id );
		$this->assertSame( 'approved', $row['status'] );
		$this->assertTrue( $row['auto_approved'] );
		foreach ( Log::of( 'episode', $id ) as $entry ) {
			$this->assertSame( Log::VIRTUAL, $entry['actor_type'] );
		}
		$this->assertTrue( $this->engine()->is_releasable( $id ) );
		// A verdict that arrives later stops it.
		$this->assertFalse( $this->engine( 'false' )->is_releasable( $id ) );
	}

	public function test_fully_virtual_rejection_names_the_reason(): void {
		$show = $this->show();
		$id   = Episodes::create( $show, time() );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source( 'no_evidence' ), $this->ai() ) )->run();

		$this->assertSame( 'draft', Episodes::get( $id )['status'] );
		$entries = Log::of( 'episode', $id );
		$this->assertContains( 'evidence', end( $entries )['details']['rules'] );
	}

	public function test_an_approval_counts_for_one_version(): void {
		$episode = $this->written( $this->show() );
		$this->engine()->decide( $episode );
		$this->assertTrue( $this->engine()->is_releasable( $episode->id ) );

		Episodes::set_script( $episode->id, hash( 'sha256', 'changed' ) );
		$this->assertSame( 'planned', Episodes::get( $episode->id )['status'] );
		$this->assertFalse( $this->engine()->is_releasable( $episode->id ) );
	}

	public function test_only_one_of_two_decisions_takes_effect(): void {
		$episode = $this->written( $this->show() );
		// Both hold the state from before any decision.
		$first  = $this->engine()->decide( $episode );
		$second = $this->engine()->decide( $episode );
		$this->assertSame( 'approved', $first->status );
		$this->assertSame( array( 'already_decided' ), $second->reasons );
		$this->assertCount( 1, array_keys( array_column( Log::of( 'episode', $episode->id ), 'action' ), 'approved', true ) );

		$this->assertFalse( Store::transition( $episode->id, $episode->script_hash, array( 'planned' ), 'draft' ) );
	}

	public function test_people_veto_approve_and_delete(): void {
		$chief    = $this->person( 'editor_in_chief' );
		$observer = $this->person( 'observer' );
		$episode  = $this->written( $this->show() );
		$this->engine()->decide( $episode );

		$this->assertSame( 'anh_forbidden', $this->engine()->reject( $observer, $episode->id, $episode->script_hash )->get_error_code() );
		$this->assertSame( 'anh_approval_stale', $this->engine()->reject( $chief, $episode->id, 'old' )->get_error_code() );
		$unapproved = did_action( 'anh_episode_unapproved' );
		$this->assertSame( 'rejected', $this->engine()->reject( $chief, $episode->id, $episode->script_hash )->status );
		// Its files leave the web, see Maintenance\Withdrawal.
		$this->assertSame( $unapproved + 1, did_action( 'anh_episode_unapproved' ) );

		// The new version no longer says that no person approved it, and virtual staff leave it alone.
		$after = Episode::load( $episode->id );
		$this->assertFalse( $after->script->auto_approved );
		$this->assertNotSame( $episode->script_hash, $after->script_hash );
		$this->assertSame( array( 'already_decided' ), $this->engine()->decide( $after )->reasons );

		$this->assertSame( 'approved', $this->engine()->approve( $chief, $episode->id, $after->script_hash )->status );
		$row = Episodes::get( $episode->id );
		$this->assertFalse( $row['auto_approved'] );
		$this->assertSame( Log::REAL, $this->log_actor( $episode->id, 'approved', 1 ) );

		$this->assertSame( 'draft', $this->engine()->withdraw( $chief, $episode->id, $after->script_hash )->status );
		$this->assertSame( 'discarded', $this->engine()->delete( $chief, $episode->id, $after->script_hash )->status );
		$this->assertSame( array(), Store::read( $episode->id ) );
	}

	private function log_actor( int $episode_id, string $action, int $nth ): string {
		$found = array_values( array_filter( Log::of( 'episode', $episode_id ), static fn( array $r ): bool => $r['action'] === $action ) );
		return $found[ $nth ]['actor_type'];
	}

	public function test_a_person_cannot_approve_a_story_judged_false(): void {
		$chief   = $this->person( 'editor_in_chief' );
		$episode = $this->written( $this->show( array( 'approval' => 'human_required' ) ) );
		$this->engine()->decide( $episode );
		$result = $this->engine( 'false' )->approve( $chief, $episode->id, $episode->script_hash );
		$this->assertSame( 'anh_approval_blocked', $result->get_error_code() );
	}

	public function test_people_are_only_told_when_there_are_some(): void {
		$told = array();
		add_action(
			'anh_approval_needed',
			static function ( int $id, array $users ) use ( &$told ): void {
				$told[ $id ] = $users;
			},
			10,
			2
		);
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $admin ) {
			$admin->set_role( '' );
		}
		$show  = $this->show( array( 'approval' => 'human_required' ) );
		$first = $this->written( $show, time() );
		$this->engine()->decide( $first );
		$this->assertSame( array(), $told );

		$approver = $this->person( 'approver' );
		$second   = $this->written( $show, time() + 60 );
		$this->engine()->decide( $second );
		$this->assertSame( array( $second->id => array( $approver->user_id ) ), $told );

		// A role that exists only in the newsroom counts, and one that was taken away does not.
		$new = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Assignments::set( $new, $this->newsroom, array( 'approver' ) );
		Assignments::set( $approver->user_id, $this->newsroom, array() );
		$third = $this->written( $show, time() + 120 );
		$this->engine()->decide( $third );
		$this->assertSame( array( $new ), $told[ $third->id ] );
	}

	public function test_a_newsroom_can_ask_for_a_person_also_only_for_breaking_news(): void {
		$show = Template::get( $this->show( array( 'approval' => 'auto' ) ) );
		Policy::save_newsroom( $this->newsroom, array( 'breaking_level' => 'human_required' ) );
		$this->assertSame( 'auto', Policy::level( $show, false ) );
		$this->assertSame( 'human_required', Policy::level( $show, true ) );
		Policy::save_newsroom( $this->newsroom, array( 'level' => 'auto_rules' ) );
		$this->assertSame( 'auto_rules', Policy::level( $show, false ) );
	}

	public function test_second_review(): void {
		$show = $this->show();
		Policy::save_show( $show, array( 'second_review' => '1' ) );

		$this->assertSame( 'draft', $this->engine( 'ok', false )->decide( $this->written( $show, time() ) )->status );

		$waiting = $this->written( $show, time() + 60 );
		$this->assertSame( Decision::WAITING, $this->engine( 'ok', new LimitReached( 'limit' ) )->decide( $waiting )->status );
		$this->assertSame( 'planned', Episodes::get( $waiting->id )['status'] );

		$this->assertSame( 'approved', $this->engine()->decide( $waiting )->status );
		$reviewed = array_values( array_filter( Log::of( 'episode', $waiting->id ), static fn( array $r ): bool => 'reviewed' === $r['action'] ) );
		$this->assertNotSame( (int) Episodes::get( $waiting->id )['approved_by'], (int) $reviewed[0]['actor_id'] );
	}

	public function test_a_deactivated_show_produces_nothing(): void {
		$show = $this->show();
		$id   = Episodes::create( $show, time() );
		$job  = Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		wp_update_post(
			array(
				'ID'          => $show,
				'post_status' => 'draft',
			)
		);
		$ai = $this->ai();
		( new Producer( $this->source(), $ai ) )->run();

		$this->assertSame( 'cancelled', Jobs::get( $job )['status'] );
		$this->assertSame( 'discarded', Episodes::get( $id )['status'] );
		$this->assertSame( array(), $ai->requests );
	}

	public function test_a_reached_limit_lets_the_job_wait(): void {
		$show = $this->show();
		Policy::save_show( $show, array( 'max_per_day' => '0' ) );
		$id  = Episodes::create( $show, time() );
		$job = Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		$ai  = $this->ai();
		( new Producer( $this->source(), $ai ) )->run();

		$row = Jobs::get( $job );
		$this->assertSame( 'queued', $row['status'] );
		$this->assertGreaterThan( time(), $row['available_at'] );
		$this->assertSame( 0, $row['attempts'] );
		$this->assertSame( array(), $ai->requests );
	}

	public function test_retry_writes_again_and_then_keeps_a_draft(): void {
		$show = $this->show();
		Policy::save_show( $show, array( 'on_failure' => 'retry' ) );
		$id  = Episodes::create( $show, time() );
		$job = Jobs::enqueue(
			Schedule::JOB,
			array( 'show_id' => $show ),
			array(
				'episode_id'   => $id,
				'max_attempts' => 2,
			)
		);

		( new Producer( $this->source( 'no_evidence' ), $this->ai() ) )->run( 1 );
		$this->assertSame( 'queued', Jobs::get( $job )['status'] );
		$this->assertSame( 'planned', Episodes::get( $id )['status'] );

		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'anh_jobs', array( 'available_at' => 0 ), array( 'id' => $job ) );
		( new Producer( $this->source( 'no_evidence' ), $this->ai() ) )->run( 1 );
		$this->assertSame( 'done', Jobs::get( $job )['status'] );
		$this->assertSame( 'draft', Episodes::get( $id )['status'] );
	}

	public function test_a_breaking_job_gets_one_episode(): void {
		$show = $this->show( array( 'format' => 'breaking' ) );
		$job  = Jobs::enqueue(
			Schedule::JOB,
			array(
				'show_id'  => $show,
				'trigger'  => 'breaking',
				'event_id' => 2,
			)
		);
		( new Producer( $this->source( 'ok', true ), $this->ai() ) )->run();

		$this->assertSame( 'done', Jobs::get( $job )['status'], Jobs::get( $job )['error'] );
		$ids = Store::recent( array( $show ) );
		$this->assertCount( 1, $ids );
		$this->assertTrue( Episode::load( $ids[0] )->breaking );
		// Its own event, although the newer ones rank higher.
		$this->assertSame( array( 2 ), array_keys( Episodes::used_events( $show, array( 1, 2, 3 ) ) ) );
	}

	/**
	 * An episode of a show with two presenters, written by the producer.
	 *
	 * @param array<string,mixed> $change Fields of the show.
	 * @return array{0:Episode,1:int[]} Episode and presenters.
	 */
	private function shared( array $change = array() ): array {
		$ids   = array_column( Repository::staff( $this->newsroom, Roles::PRESENTER ), 'id' );
		$ids[] = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite Stimme',
			)
		);
		// The three stories are too short for this format, which is not the point here.
		$show = $this->show(
			$change + array(
				'format'   => 'main',
				'approval' => 'auto',
			)
		);
		Presenters::save_show( $show, $ids, Rotation::ROTATE, 2 );
		$id = Episodes::create( $show, time() );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source(), $this->ai() ) )->run();
		return array( Episode::load( $id ), $ids );
	}

	private static function speakers( int $episode_id ): array {
		return array_column( Episode::load( $episode_id )->script->segments, 'speaker' );
	}

	public function test_two_presenters_share_an_episode(): void {
		list( $e, $ids ) = $this->shared();
		list( $a, $b )   = $ids;
		$this->assertSame( 'approved', $e->status );
		$this->assertSame( array( $a, $a, $a, $b, $a, $a ), self::speakers( $e->id ) );
		// The next episode is opened by the other one.
		$this->assertSame( array( $b, $a ), array_column( Presenters::cast( $e->show_id, Template::get( $e->show_id ), time() ), 'id' ) );

		// Rewording for people keeps the speakers.
		$this->engine()->reject( $this->person( 'editor_in_chief' ), $e->id, $e->script_hash );
		$after = Episode::load( $e->id );
		$this->assertNotSame( $e->script_hash, $after->script_hash );
		$this->assertSame( array( $a, $a, $a, $b, $a, $a ), self::speakers( $e->id ) );
	}

	public function test_a_presenter_deactivated_before_the_handover_is_replaced_and_approved_again(): void {
		list( $e, $ids ) = $this->shared();
		Queue::add( $e->id );
		$this->engine()->recast_waiting();
		$this->assertSame( $e->script_hash, Episode::load( $e->id )->script_hash );

		Repository::set_active( $ids[1], false );
		$this->engine()->recast_waiting();
		$after = Episode::load( $e->id );
		$this->assertSame( 'approved', $after->status );
		$this->assertSame( $e->version + 1, $after->version );
		$this->assertSame( $after->script->hash(), $after->script_hash );
		$this->assertSame( array_fill( 0, 6, $ids[0] ), self::speakers( $e->id ) );
		$this->assertSame( $e->script->text(), $after->script->text() );
		$this->assertSame( array( 'approved', 'recast', 'approved' ), array_values( array_intersect( array_column( Log::of( 'episode', $e->id ), 'action' ), array( 'approved', 'recast' ) ) ) );
	}

	public function test_work_at_a_renderer_is_left_alone(): void {
		list( $e, $ids ) = $this->shared();
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->prefix . 'anh_jobs', array( 'remote_id' => 'x' ), array( 'id' => Queue::add( $e->id ) ) );
		Repository::set_active( $ids[1], false );
		$this->engine()->recast_waiting();
		$this->assertSame( $e->script_hash, Episode::load( $e->id )->script_hash );
	}

	public function test_the_second_review_that_cannot_answer_leaves_a_recast_episode_to_people(): void {
		list( $e, $ids ) = $this->shared();
		Policy::save_show( $e->show_id, array( 'second_review' => '1' ) );
		Queue::add( $e->id );
		Repository::set_active( $ids[1], false );
		$this->engine( 'ok', new LimitReached( 'limit' ) )->recast_waiting();
		$after = Episode::load( $e->id );
		$this->assertSame( 'draft', $after->status );
		$this->assertFalse( $after->script->auto_approved );
	}

	public function test_a_person_decides_again_after_a_presenter_was_replaced(): void {
		list( $e, $ids ) = $this->shared( array( 'approval' => 'human_required' ) );
		$chief           = $this->person( 'editor_in_chief' );
		$this->assertSame( 'pending', $e->status );

		// Deactivated while the episode waits: nobody approves what they have not seen.
		Repository::set_active( $ids[0], false );
		$this->assertSame( 'anh_approval_stale', $this->engine()->approve( $chief, $e->id, $e->script_hash )->get_error_code() );
		$second = Episode::load( $e->id );
		$this->assertSame( 'pending', $second->status );
		$this->assertSame( array_fill( 0, 6, $ids[1] ), self::speakers( $e->id ) );
		$this->assertSame( 'approved', $this->engine()->approve( $chief, $e->id, $second->script_hash )->status );

		// Deactivated after the approval, and nobody of the script is left: the show chooses anew.
		Queue::add( $e->id );
		Repository::set_active( $ids[1], false );
		Repository::set_active( $ids[0], true );
		$this->engine()->recast_waiting();
		$third = Episode::load( $e->id );
		$this->assertSame( 'pending', $third->status );
		$this->assertSame( array_fill( 0, 6, $ids[0] ), self::speakers( $e->id ) );
		$this->assertSame( 'approved', $this->engine()->approve( $chief, $e->id, $third->script_hash )->status );
	}

	public function test_without_a_second_active_presenter_the_script_is_the_usual_one(): void {
		$show = $this->show( array( 'format' => 'main' ) );
		Presenters::save_show( $show, array(), Rotation::FIXED, 2 );
		$id = Episodes::create( $show, time() );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source(), $this->ai() ) )->run();
		$this->assertSame( array( 0, 0, 0, 0, 0, 0 ), self::speakers( $id ) );
		$this->assertArrayNotHasKey( 'speaker', Store::read( $id )['script']['segments'][0] );
	}

	public function test_actions_and_release_rules_are_protected(): void {
		add_filter( 'anh_event_source', fn() => $this->source() );
		$chief   = $this->person( 'editor_in_chief' );
		$editor  = $this->person( 'editor' );
		$show    = $this->show( array( 'approval' => 'human_required' ) );
		$episode = $this->written( $show );
		$this->engine()->decide( $episode );
		$this->assertSame( 'anh_forbidden', PreviewActions::run( $this->person( 'observer' ), 'anh_episode_approve', $episode->id, array() )->get_error_code() );

		// Managing shows is not enough to loosen the release rules.
		$this->assertSame( 'anh_forbidden', PreviewActions::run( $editor, 'anh_show_release', $show, array() )->get_error_code() );
		$this->assertSame( $show, PreviewActions::run( $chief, 'anh_show_release', $show, array( 'max_per_day' => '2' ) ) );
		$this->assertSame( 2, Policy::show( $show )['max_per_day'] );
	}
}

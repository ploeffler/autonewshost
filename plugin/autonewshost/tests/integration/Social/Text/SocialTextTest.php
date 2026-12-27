<?php
/**
 * Planning, drafts and repetition locks of social posts.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Social\Text\Draft;
use Autonewshost\Social\Text\History;
use Autonewshost\Social\Text\Planner;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

/**
 * From an approved episode to the text of a post.
 */
class SocialTextTest extends WP_UnitTestCase {

	private int $newsroom;

	private string $verdict = '';

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		update_option( Schema::OPTION, (string) Schema::VERSION );
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->verdict  = '';
		add_filter( 'anh_social_planned_networks', static fn(): array => array( 'mastodon', 'unknown' ) );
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
					section_path: array( 'Chronik' ),
					language: 'de',
					url: 'https://example.org/event-1'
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
						),
						editorial_verdict: $this->verdict
					),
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
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	private function approved( array $channels = array( 'social' ) ): Episode {
		$show_id = (int) Template::save(
			array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
				'channels'    => $channels,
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
		$this->assertSame( Status::APPROVED, $decision->status, implode( ',', $decision->reasons ) );
		return Episode::load( $id );
	}

	private function build( int $id ) {
		return ( new Builder( $this->source(), $this->ai() ) )->build( $id, 'mastodon' );
	}

	public function test_plans_one_job_per_network_and_keeps_the_gap(): void {
		$first  = $this->approved();
		$second = $this->approved();
		$this->approved( array( 'feed' ) );
		$jobs = Planner::run();
		$this->assertCount( 2, $jobs );
		$this->assertSame( $jobs, Planner::run() );
		$a = Jobs::get( $jobs[0] );
		$b = Jobs::get( $jobs[1] );
		$this->assertSame( Planner::JOB, $a['type'] );
		$this->assertSame( array( $first->id, $second->id ), array( (int) $a['episode_id'], (int) $b['episode_id'] ) );
		$this->assertSame( 15 * MINUTE_IN_SECONDS, $b['available_at'] - $a['available_at'] );
	}

	public function test_nothing_is_planned_without_a_channel(): void {
		remove_all_filters( 'anh_social_planned_networks' );
		$this->approved();
		$this->assertSame( array(), Planner::run() );
	}

	public function test_draft_carries_disclosure_and_is_not_repeated(): void {
		$first = $this->approved();
		$draft = $this->build( $first->id );
		$this->assertInstanceOf( Draft::class, $draft );
		Gate::assert( $draft->payload() );
		$this->assertStringContainsString( '• Die Brücke in Salzburg ist wieder offen', $draft->text );
		$this->assertStringContainsString( '#Chronik', $draft->text );
		$this->assertSame( array( 1 ), array_keys( $draft->events ) );

		$second = $this->approved();
		History::record( $draft );
		$this->assertSame( Builder::NEVER, $this->build( $first->id )->get_error_code() );
		$this->assertSame( 'all stories were posted before', $this->build( $second->id )->get_error_message() );
		$this->assertSame( array(), array_filter( Planner::run(), static fn( int $job ): bool => (int) Jobs::get( $job )['episode_id'] === $first->id ) );
	}

	public function test_a_claim_judged_false_stops_the_post(): void {
		$episode       = $this->approved();
		$this->verdict = 'falsch';
		$this->assertSame( Builder::NEVER, $this->build( $episode->id )->get_error_code() );
	}

	public function test_a_website_show_waits_for_its_page(): void {
		$episode = $this->approved( array( 'website', 'social' ) );
		$this->assertSame( Builder::LATER, $this->build( $episode->id )->get_error_code() );
	}
}

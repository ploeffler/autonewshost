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
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger;
use Autonewshost\Social\Core\Publisher;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Social\Text\Draft;
use Autonewshost\Social\Text\Network;
use Autonewshost\Social\Text\Planner;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Core/MockChannel.php';

/**
 * From an approved episode to the text of a post.
 */
class SocialTextTest extends WP_UnitTestCase {

	private int $newsroom;

	private string $verdict = '';

	/**
	 * Fixed per test: a moving time would make the same event look changed.
	 */
	private int $reported_at;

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
		$this->newsroom    = Repository::find( 'allgemein' )->id;
		$this->verdict     = '';
		$this->reported_at = time() - 600;
		add_filter( 'anh_social_channels', static fn(): array => array( new MockChannel() ) );
		add_filter( 'anh_social_text_networks', static fn( array $n ): array => $n + array( 'mock' => new Network( 'mock', 500 ) ) );
		Config::set( 'mock', true, Config::MANUAL );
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
					last_at: $this->reported_at,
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
		return ( new Builder( $this->source(), $this->ai() ) )->build( $id, 'mock' );
	}

	private function planner(): Planner {
		return new Planner(
			new Builder( $this->source(), $this->ai() ),
			new Publisher( $this->source(), $this->ai() )
		);
	}

	public function test_submits_each_text_once_and_does_not_repeat_a_story(): void {
		$first = $this->approved();
		$this->approved( array( 'feed' ) );
		$name = Ledger::name( $first->id, 'mock' );
		$this->assertSame( array( $name ), $this->planner()->run() );
		$record = Ledger::get( $name );
		$this->assertSame( Ledger::WAITING, $record['state'] );
		$this->assertStringContainsString( '• Die Brücke in Salzburg ist wieder offen', $record['text'] );
		$this->assertStringContainsString( '#Chronik', $record['text'] );
		$this->assertSame( array(), $this->planner()->run() );

		$second = $this->approved();
		$this->assertSame( 'all stories were posted before', $this->build( $second->id )->get_error_message() );
		$this->assertSame( array(), $this->planner()->run() );

		// A rejected post told nothing.
		( new Publisher( $this->source(), $this->ai() ) )->reject( $name, 'real', 1 );
		$this->assertSame( array( Ledger::name( $second->id, 'mock' ) ), $this->planner()->run() );
	}

	public function test_nothing_is_submitted_to_a_disabled_channel(): void {
		Config::set( 'mock', false, Config::MANUAL );
		$this->approved();
		$this->assertSame( array(), $this->planner()->run() );
	}

	public function test_draft_carries_the_disclosure(): void {
		$draft = $this->build( $this->approved()->id );
		$this->assertInstanceOf( Draft::class, $draft );
		Gate::assert( $draft->payload() );
		$this->assertSame( array( 1 ), array_keys( $draft->events ) );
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

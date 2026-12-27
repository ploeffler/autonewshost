<?php
/**
 * The planned posts reach the drivers. Nothing leaves the test process.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Schema;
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
use Autonewshost\Social\Drivers\Mastodon;
use Autonewshost\Social\Drivers\Module;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Social\Text\History;
use Autonewshost\Social\Text\Planner;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once __DIR__ . '/HttpDouble.php';

/**
 * From the planner to the published post, once.
 */
class PlannedPostTest extends WP_UnitTestCase {

	private int $newsroom;

	private HttpDouble $http;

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
		delete_option( History::OPTION );
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->verdict  = '';
		$this->http     = new HttpDouble();
		add_filter( 'anh_social_channels', array( Module::class, 'channels' ) );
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
					new SourceRef( 1, publisher: 'Stadtblatt', title: 'Brücke offen', url: 'https://example.org/1' ),
					new SourceRef( 2, publisher: 'Landesfunk', url: 'https://example.net/2' ),
					new SourceRef( 3, publisher: 'Gesperrt', url: 'https://blocked.example/3' ),
				),
			)
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	/**
	 * A written episode; approved by the rules unless the show wants a person.
	 *
	 * @param array<string,mixed> $show_fields Fields of the show.
	 */
	private function episode( array $show_fields = array() ): Episode {
		$show_id = (int) Template::save(
			$show_fields + array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
				'channels'    => array( 'social' ),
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
		( new Engine( $source, $this->ai() ) )->decide( Episode::load( $id ) );
		return Episode::load( $id );
	}

	private function publisher(): Publisher {
		return new Publisher( $this->source(), $this->ai() );
	}

	private function plan(): array {
		return ( new Planner( new Builder( $this->source(), $this->ai() ), $this->publisher() ) )->run();
	}

	private function mastodon( string $level ): void {
		Config::set( 'mastodon', true, $level );
		Config::set_field( new Mastodon(), 'server', 'https://social.example' );
		Config::set_field( new Mastodon(), 'token', 'TOKEN' );
	}

	public function test_a_planned_post_is_sent_once_by_the_driver(): void {
		$this->mastodon( Config::AUTO );
		$episode = $this->episode();
		$name    = Ledger::name( $episode->id, 'mastodon', '' );

		$this->assertSame( array( $name ), $this->plan() );
		$this->assertSame( array(), $this->plan() );

		$this->http->reply( 200, array( 'id' => '42' ) );
		$this->publisher()->run();
		$this->publisher()->run();
		$this->assertSame( array(), $this->plan() );

		$this->assertSame( Ledger::PUBLISHED, Ledger::get( $name )['state'] );
		$this->assertCount( 1, $this->http->requests );
	}

	public function test_manual_level_sends_nothing_by_itself(): void {
		$this->mastodon( Config::MANUAL );
		$episode = $this->episode();

		$this->plan();
		$this->publisher()->run();

		$this->assertSame( Ledger::WAITING, Ledger::get( Ledger::name( $episode->id, 'mastodon', '' ) )['state'] );
		$this->assertCount( 0, $this->http->requests );
	}
}

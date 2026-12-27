<?php
/**
 * Planned posts on their way into the channel module. Nothing leaves the test process.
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
use Autonewshost\Data\Jobs;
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
use Autonewshost\Social\Drivers\Feeder;
use Autonewshost\Social\Drivers\Mastodon;
use Autonewshost\Social\Drivers\Module;
use Autonewshost\Social\Drivers\YouTube;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Social\Text\History;
use Autonewshost\Social\Text\Planner;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once __DIR__ . '/HttpDouble.php';

/**
 * From the planner's job to the published post.
 */
class FeederTest extends WP_UnitTestCase {

	private int $newsroom;

	private HttpDouble $http;

	private string $verdict = '';

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		delete_option( Feeder::PENDING );
		delete_option( History::OPTION );
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->verdict  = '';
		$this->http     = new HttpDouble();
		add_filter( 'anh_social_channels', array( Module::class, 'channels' ) );
		add_action( 'anh_social_sent', array( Feeder::class, 'sent' ), 10, 2 );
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

	private function feed(): void {
		Feeder::run( new Builder( $this->source(), $this->ai() ), $this->publisher() );
	}

	private function mastodon( string $level = Config::AUTO ): void {
		Config::set( 'mastodon', true, $level );
		Config::set_field( new Mastodon(), 'server', 'https://social.example' );
		Config::set_field( new Mastodon(), 'token', 'TOKEN' );
	}

	private function job( int $episode_id, string $network, ?int $planned = null ): int {
		return Jobs::enqueue(
			Planner::JOB,
			array(
				'episode_id' => $episode_id,
				'network'    => $network,
				'planned_at' => $planned ?? time(),
			),
			array( 'episode_id' => $episode_id )
		);
	}

	public function test_only_set_up_channels_are_planned(): void {
		$this->assertSame( array(), Module::networks( array() ) );
		$this->mastodon();
		$this->assertSame( array( 'mastodon' ), Module::networks( array() ) );
	}

	public function test_a_planned_post_is_published_and_then_remembered(): void {
		$this->mastodon();
		$episode = $this->episode();
		$job     = $this->job( $episode->id, 'mastodon' );

		$this->feed();

		$name = Ledger::name( $episode->id, 'mastodon', '' );
		$this->assertSame( Jobs::DONE, Jobs::get( $job )['status'] );
		$this->assertSame( Ledger::QUEUED, Ledger::get( $name )['state'] );
		$this->assertFalse( History::has_episode( 'mastodon', $episode->id ) );

		$this->http->reply( 200, array( 'id' => '42' ) );
		$this->assertTrue( $this->publisher()->publish( $name ) );

		$this->assertSame( Ledger::PUBLISHED, Ledger::get( $name )['state'] );
		$this->assertTrue( History::has_episode( 'mastodon', $episode->id ) );
		$this->assertSame( array(), get_option( Feeder::PENDING ) );
	}

	public function test_a_refused_post_is_not_remembered_and_manual_level_waits(): void {
		$this->mastodon( Config::MANUAL );
		$episode = $this->episode();
		$this->job( $episode->id, 'mastodon' );

		$this->feed();

		$this->assertSame( Ledger::WAITING, Ledger::get( Ledger::name( $episode->id, 'mastodon', '' ) )['state'] );
		$this->assertCount( 0, $this->http->requests );
		$this->assertFalse( History::has_episode( 'mastodon', $episode->id ) );
	}

	public function test_youtube_waits_for_the_video_and_gives_up_after_a_day(): void {
		Config::set( 'youtube', true, Config::AUTO );
		$episode = $this->episode();
		$waiting = $this->job( $episode->id, 'youtube' );
		$old     = $this->job( $episode->id, 'youtube', time() - 2 * DAY_IN_SECONDS );

		$this->feed();

		$this->assertSame( Jobs::QUEUED, Jobs::get( $waiting )['status'] );
		$this->assertSame( 0, Jobs::get( $waiting )['attempts'] );
		$this->assertSame( Jobs::FAILED, Jobs::get( $old )['status'] );
		$this->assertEmpty( Ledger::get( Ledger::name( $episode->id, 'youtube', '' ) ) );
		$this->assertCount( 0, $this->http->requests );
	}

	public function test_youtube_gets_the_video_of_the_episode(): void {
		Config::set( 'youtube', true, Config::AUTO );
		$episode = $this->episode();
		$path    = wp_upload_dir()['path'] . '/anh-feeder.mp4';
		file_put_contents( $path, 'video' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
		$video = self::factory()->attachment->create( array( 'post_mime_type' => 'video/mp4' ) );
		update_attached_file( $video, $path );
		update_post_meta( $video, '_anh_episode_id', $episode->id );
		Episodes::update( $episode->id, array( 'media_ids' => array( $video ) ) );
		$this->job( $episode->id, 'youtube' );

		$this->feed();

		$this->assertSame( $video, Ledger::get( Ledger::name( $episode->id, 'youtube', '' ) )['attachment_id'] );
	}
}

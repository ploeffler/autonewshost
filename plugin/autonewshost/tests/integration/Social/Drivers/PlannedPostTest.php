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
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Services;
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
use Autonewshost\Social\Core\Post;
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

	/**
	 * A second newsroom with an account of its own on the same channel.
	 */
	private function sport( bool $enabled = true, string $token = 'TOKEN-SPORT' ): Connection {
		$sport = (int) Repository::save_newsroom( array( 'name' => 'Sport' ) );
		foreach ( array( 'producer', 'approver' ) as $role ) {
			Repository::save_staff(
				array(
					'newsroom_id' => $sport,
					'role'        => $role,
					'name'        => $role,
				)
			);
		}
		return Connections::save(
			new Connection(
				'',
				'social-mastodon',
				'Sport account',
				$enabled,
				settings: array(
					'server' => 'https://sport.example',
					'token'  => $token,
				),
				newsrooms: array( $sport )
			)
		);
	}

	/**
	 * Stores a changed connection.
	 *
	 * @param Connection          $c       Connection.
	 * @param array<string,mixed> $changes Changed fields.
	 */
	private function change( Connection $c, array $changes ): Connection {
		return Connections::save( Connection::from_array( $changes + $c->to_array() ) );
	}

	private function record( Episode $episode ): array {
		return Ledger::get( Ledger::name( $episode->id, 'mastodon', '' ) );
	}

	/**
	 * Host and token of a request.
	 *
	 * @param int $number Number of the request.
	 */
	private function sent( int $number ): array {
		$request = $this->http->requests[ $number ];
		return array( $request['method'], wp_parse_url( $request['url'], PHP_URL_HOST ), $request['headers']['Authorization'] );
	}

	public function test_two_newsrooms_use_their_own_accounts_in_one_run(): void {
		$this->mastodon( Config::AUTO );
		$own     = $this->sport();
		$general = $this->episode();
		$sport   = $this->episode( array( 'newsroom_id' => $own->newsrooms[0] ) );
		$this->assertCount( 2, $this->plan() );

		$this->http->reply( 200, array( 'id' => '1' ) )->reply( 200, array( 'id' => '2' ) );
		$this->publisher()->run();

		$sent = array( $this->sent( 0 ), $this->sent( 1 ) );
		$this->assertCount( 2, $this->http->requests );
		$this->assertContains( array( 'POST', 'social.example', 'Bearer TOKEN' ), $sent );
		$this->assertContains( array( 'POST', 'sport.example', 'Bearer TOKEN-SPORT' ), $sent );
		$this->assertSame( 'social-mastodon-1', $this->record( $general )['connection'] );
		$this->assertSame( $own->id, $this->record( $sport )['connection'] );
		$this->assertSame( 1, Services::deletable_posts( $own ) );
		$this->assertSame( 1, Services::deletable_posts( Connections::get( 'social-mastodon-1' ) ) );
		$this->assertStringNotContainsString( 'TOKEN', (string) wp_json_encode( $this->record( $sport ) ) );

		// The account now belongs to nobody; its post is still deleted there.
		$this->change( $own, array( 'newsrooms' => array() ) );
		$this->http->reply( 200 );
		$this->publisher()->withdraw( Ledger::name( $sport->id, 'mastodon', '' ) );
		$this->assertSame( array( 'DELETE', 'sport.example', 'Bearer TOKEN-SPORT' ), $this->sent( 2 ) );
		$this->assertSame( Ledger::PUBLISHED, $this->record( $general )['state'] );
		$this->assertSame( 0, Services::deletable_posts( $own ) );
	}

	/**
	 * @dataProvider unusable
	 */
	public function test_an_unusable_own_account_never_falls_back_to_the_shared_one( bool $enabled, string $token, string $error ): void {
		$this->mastodon( Config::AUTO );
		$own     = $this->sport( $enabled, $token );
		$episode = $this->episode( array( 'newsroom_id' => $own->newsrooms[0] ) );
		$this->plan();
		$this->publisher()->run();

		$this->assertCount( 0, $this->http->requests );
		$this->assertSame( Ledger::QUEUED, $this->record( $episode )['state'] );
		$this->assertStringContainsString( $error, $this->record( $episode )['error'] );

		$this->change(
			$own,
			array(
				'enabled'  => true,
				'settings' => array(
					'server' => 'https://sport.example',
					'token'  => 'TOKEN-SPORT',
				),
			)
		);
		$this->http->reply( 200, array( 'id' => '1' ) );
		$this->publisher()->run();
		$this->assertSame( array( 'POST', 'sport.example', 'Bearer TOKEN-SPORT' ), $this->sent( 0 ) );
		$this->assertSame( '', $this->record( $episode )['error'] );
	}

	/**
	 * Own accounts that cannot be used.
	 *
	 * @return array<string,array{0:bool,1:string,2:string}>
	 */
	public static function unusable(): array {
		return array(
			'off'        => array( false, 'TOKEN-SPORT', 'switched off' ),
			'incomplete' => array( true, '', 'missing' ),
		);
	}

	public function test_an_unclear_post_is_repeated_through_the_first_account(): void {
		$this->mastodon( Config::AUTO );
		$episode = $this->episode();
		$name    = Ledger::name( $episode->id, 'mastodon', '' );
		$this->plan();
		$this->http->timeout();
		$this->publisher()->run();
		$this->assertSame( Ledger::UNKNOWN, $this->record( $episode )['state'] );

		// Meanwhile the newsroom gets an account of its own.
		$own = $this->change( $this->sport(), array( 'newsrooms' => array( $this->newsroom ) ) );
		$this->assertTrue( $this->publisher()->retry( $name, 'user', 1 ) );
		$this->http->reply( 200, array( 'id' => '1' ) );
		$this->publisher()->publish( $name );
		$this->assertSame( array( 'POST', 'social.example', 'Bearer TOKEN' ), $this->sent( 1 ) );
	}

	public function test_a_post_without_connection_number_belongs_to_the_shared_account(): void {
		$this->mastodon( Config::AUTO );
		$episode = $this->episode();
		$name    = Ledger::name( $episode->id, 'mastodon', '' );
		$this->plan();
		$this->http->reply( 200, array( 'id' => '42' ) );
		$this->publisher()->run();
		$record = $this->record( $episode );
		unset( $record['connection'], $record['repeat'] );
		update_option( $name, wp_json_encode( $record ), false );
		wp_cache_flush();
		$this->assertArrayNotHasKey( 'connection', $this->record( $episode ) );
		$this->assertSame( 1, Services::deletable_posts( Connections::get( 'social-mastodon-1' ) ) );

		$own = $this->change( $this->sport(), array( 'newsrooms' => array( $this->newsroom ) ) );
		$this->assertSame( 0, Services::deletable_posts( $own ) );
		$this->http->reply( 200 );
		$this->publisher()->withdraw( $name );
		$this->assertSame( array( 'DELETE', 'social.example', 'Bearer TOKEN' ), $this->sent( 1 ) );
	}

	public function test_the_post_of_a_removed_connection_stays_online(): void {
		$this->mastodon( Config::AUTO );
		$own     = $this->sport();
		$episode = $this->episode( array( 'newsroom_id' => $own->newsrooms[0] ) );
		$this->plan();
		$this->http->reply( 200, array( 'id' => '1' ) );
		$this->publisher()->run();
		Connections::delete( $own->id );
		$this->publisher()->withdraw( Ledger::name( $episode->id, 'mastodon', '' ) );
		$this->assertCount( 1, $this->http->requests );
		$this->assertSame( Ledger::KEPT, $this->record( $episode )['state'] );
	}

	public function test_a_quota_stops_only_the_account_that_reached_it(): void {
		$this->mastodon( Config::AUTO );
		$own = $this->sport();
		$this->episode();
		$this->plan();
		$this->http->reply( 429, array(), array( 'retry-after' => '900' ) );
		$this->publisher()->run();

		$sport = $this->episode( array( 'newsroom_id' => $own->newsrooms[0] ) );
		$this->plan();
		$this->http->reply( 200, array( 'id' => '1' ) );
		$this->publisher()->run();
		$this->assertCount( 2, $this->http->requests );
		$this->assertSame( Ledger::PUBLISHED, $this->record( $sport )['state'] );
	}

	public function test_switch_and_level_are_those_of_the_newsroom(): void {
		$this->mastodon( Config::AUTO );
		$own   = $this->sport();
		$sport = $own->newsrooms[0];
		Config::set_own( 'mastodon', $sport, false, null );
		$episode = $this->episode( array( 'newsroom_id' => $sport ) );
		$this->assertSame( array(), $this->plan() );
		$this->assertFalse( Config::of( 'mastodon', $sport )['enabled'] );
		$refused = $this->publisher()->submit( new Post( $episode->id, 'mastodon', 'Text', 'https://example.org/', 0 ) );
		$this->assertSame( 'anh_social_off', $refused->get_error_code(), 'Nothing gets past the switch, reels neither' );
		$this->assertTrue( Config::of( 'mastodon', $this->newsroom )['enabled'] );

		// Off for all, on for this one, and a person releases.
		Config::set( 'mastodon', false, Config::AUTO );
		Config::set_own( 'mastodon', $sport, true, Config::MANUAL );
		$this->assertContains( 'mastodon', apply_filters( 'anh_social_reel_channels', array() ) );
		$general = $this->episode();
		$this->assertSame( array( Ledger::name( $episode->id, 'mastodon', '' ) ), $this->plan() );
		$this->publisher()->run();
		$this->assertSame( Ledger::WAITING, $this->record( $episode )['state'] );
		$this->assertSame( array(), $this->record( $general ) );
		$this->assertCount( 0, $this->http->requests );

		wp_delete_post( $sport, true );
		$this->assertSame(
			array(
				'enabled' => null,
				'level'   => null,
			),
			Config::own( 'mastodon', $sport )
		);
		$this->assertStringNotContainsString( '"' . $sport . '"', (string) wp_json_encode( get_option( Config::OPTION ) ) );
	}

	public function test_the_setting_of_1_1_stays_as_it_is(): void {
		update_option(
			Config::OPTION,
			array(
				'mastodon' => array(
					'enabled' => true,
					'level'   => Config::PERSON_APPROVED,
				),
			)
		);
		foreach ( array( 0, $this->newsroom ) as $newsroom ) {
			$this->assertSame(
				array(
					'enabled' => true,
					'level'   => Config::PERSON_APPROVED,
				),
				Config::of( 'mastodon', $newsroom )
			);
		}
	}
}

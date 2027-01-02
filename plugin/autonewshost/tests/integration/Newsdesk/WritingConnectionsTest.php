<?php
/**
 * AI connections of single newsrooms: they write for these and do nothing else.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Producer;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Api;
use Autonewshost\Newsdesk\Api\Ai;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\StandIn;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Script;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Usage\Report;

/**
 * Three servers answer: one for all newsrooms and one each for sport and home. No request leaves the test.
 */
class WritingConnectionsTest extends WP_UnitTestCase {

	/**
	 * Requests: host => number.
	 *
	 * @var array<string,int>
	 */
	private array $asked = array();

	/**
	 * Hosts that fail.
	 *
	 * @var string[]
	 */
	private array $broken = array();

	private int $sport;
	private int $home;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->sport = $this->newsroom( 'Sport' );
		$this->home  = $this->newsroom( 'Heimat' );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 20, 3 );
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null; // Later tests register routes of their own.
		parent::tear_down();
	}

	private function newsroom( string $name ): int {
		$id = Newsrooms::save_newsroom( array( 'name' => $name, 'language' => 'de' ) ); // phpcs:ignore WordPress.Arrays
		Newsrooms::save_staff( array( 'newsroom_id' => $id, 'role' => 'presenter', 'name' => $name . ' Presenter' ) ); // phpcs:ignore WordPress.Arrays
		return $id;
	}

	/**
	 * Stores an AI connection with an address, a key and a model of its own.
	 *
	 * @param string     $name      Name and host.
	 * @param int[]|null $newsrooms Newsrooms.
	 * @param int        $limit     Calls a day.
	 */
	private function connection( string $name, ?array $newsrooms = null, int $limit = 50, bool $enabled = true ): Connection {
		$settings = array(
			'base_url' => "https://$name.example.org/v1",
			'api_key'  => "key-of-$name",
			'model'    => "model-of-$name",
		);
		return Repository::save( new Connection( '', 'openai_compatible', ucfirst( $name ), $enabled, array( 'check', 'group', 'translate', 'categorize' ), $settings, $limit, newsrooms: $newsrooms ) );
	}

	/**
	 * Answers with a text the fact guard accepts.
	 *
	 * @param mixed               $response Response so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer( $response, $args, $url ) {
		$host = strtok( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' );
		if ( ! str_ends_with( $url, '/chat/completions' ) ) {
			return $response;
		}
		$this->asked[ $host ] = ( $this->asked[ $host ] ?? 0 ) + 1;
		$this->assertSame( "Bearer key-of-$host", $args['headers']['Authorization'] );
		if ( in_array( $host, $this->broken, true ) ) {
			return new WP_Error( 'down', "model-of-$host is down, key key-of-$host" );
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => '{"text":"Die Brücke in Salzburg ist wieder offen."}' ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 100,
						'completion_tokens' => 50,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private static function source(): ArrayEventSource {
		$title = 'Die Brücke in Salzburg ist wieder offen';
		return new ArrayEventSource(
			array( new Event( 1, title: $title, summary: $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.', status: 'checked', rating: 'multiple', last_at: time() - 600, publisher_count: 2, post_id: 101, language: 'de' ) ),
			array( 1 => array( new Claim( 1, 1, text: $title, rating: 'multiple', evidence: array( array( 'source_id' => 1, 'stance' => 'supports', 'quote' => $title ) ) ) ) ), // phpcs:ignore WordPress.Arrays
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
	}

	private function show( int $newsroom ): int {
		return (int) Template::save( array( 'title' => 'Kurz ' . $newsroom, 'newsroom_id' => $newsroom, 'format' => 'short', 'language' => 'de', 'approval' => 'human_required' ) ); // phpcs:ignore WordPress.Arrays
	}

	/**
	 * Has one episode per newsroom written in the same run.
	 *
	 * @return array<int,array{0:array<string,mixed>,1:array<string,mixed>}> Newsroom => episode and job.
	 */
	private function produce( int ...$newsrooms ): array {
		$made = array();
		foreach ( $newsrooms as $newsroom ) {
			$show              = $this->show( $newsroom );
			$episode           = Episodes::create( $show, time() );
			$made[ $newsroom ] = array( $episode, Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $episode ) ) );
		}
		$this->assertSame( count( $newsrooms ), ( new Producer( self::source(), new NewsdeskAi() ) )->run() );
		return array_map( static fn( array $ids ): array => array( Episodes::get( $ids[0] ), Jobs::get( $ids[1] ) ), $made );
	}

	/**
	 * What was recorded: connection => newsrooms.
	 *
	 * @return array<string,int[]>
	 */
	private static function recorded(): array {
		global $wpdb;
		$found = array();
		foreach ( $wpdb->get_results( 'SELECT DISTINCT connection, newsroom_id FROM ' . Schema::table( 'usage' ) . ' ORDER BY newsroom_id' ) as $row ) { // phpcs:ignore WordPress.DB
			$found[ $row->connection ][] = (int) $row->newsroom_id;
		}
		return $found;
	}

	public function test_two_newsrooms_write_in_one_run_over_two_connections(): void {
		$shared = $this->connection( 'shared' );
		$sport  = $this->connection( 'sport', array( $this->sport ) );
		$home   = $this->connection( 'home', array( $this->home ) );
		foreach ( $this->produce( $this->sport, $this->home ) as $made ) {
			$this->assertSame( 'pending', $made[0]['status'], $made[1]['error'] );
		}
		$this->assertSame( array( 'home', 'sport' ), $this->hosts() );
		$this->assertEquals( array( $sport->id => array( $this->sport ), $home->id => array( $this->home ) ), self::recorded() ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 0, $this->asked['sport'], $this->asked['home'] ), array( Usage::today( $shared )['calls'], Usage::today( $sport )['calls'], Usage::today( $home )['calls'] ) );
	}

	/**
	 * Hosts asked so far.
	 *
	 * @return string[]
	 */
	private function hosts(): array {
		$hosts = array_keys( $this->asked );
		sort( $hosts );
		return $hosts;
	}

	public function test_the_limit_of_one_newsroom_stops_only_this_one(): void {
		$this->connection( 'shared' );
		Usage::record( $this->connection( 'sport', array( $this->sport ), 1 ) );
		$this->connection( 'home', array( $this->home ) );
		$made = $this->produce( $this->sport, $this->home );
		$this->assert_waits( ...$made[ $this->sport ] );
		$this->assertSame( 'pending', $made[ $this->home ][0]['status'] );
		$this->assertSame( array( 'home' ), $this->hosts() );
	}

	private function assert_waits( array $episode, array $job ): void {
		$this->assertSame( array( 'planned', 'queued', 0 ), array( $episode['status'], $job['status'], $job['attempts'] ) );
		$this->assertStringStartsWith( 'ai not available', $job['error'] );
		$this->assertGreaterThan( time(), $job['available_at'] );
	}

	public function test_a_connection_that_fails_or_is_off_has_no_fallback(): void {
		$this->connection( 'shared' );
		$own          = $this->connection( 'sport', array( $this->sport ) );
		$this->broken = array( 'sport' );
		$this->assert_waits( ...$this->produce( $this->sport )[ $this->sport ] );
		$this->assertSame( array( 'sport' ), $this->hosts() );

		$this->broken   = array();
		$this->asked    = array();
		$off            = $own->to_array();
		$off['enabled'] = false;
		Repository::save( Connection::from_array( $off ) );
		$this->assert_waits( ...$this->produce( $this->sport )[ $this->sport ] );
		$this->assertSame( array(), $this->asked );

		$off['driver'] = 'gone';
		Repository::save( Connection::from_array( array( 'enabled' => true ) + $off ) );
		$this->assertWPError( Api::ai( array( 'caller' => 'test', 'prompt' => 'x', 'newsroom' => $this->sport ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array(), $this->asked );

		// Without the connection the newsroom writes through the shared one again.
		Repository::delete( $own->id );
		$this->assertSame( 'pending', $this->produce( $this->sport )[ $this->sport ][0]['status'] );
		$this->assertSame( array( 'shared' ), $this->hosts() );
	}

	public function test_a_site_with_one_connection_works_as_before(): void {
		$c = $this->connection( 'shared' );
		$this->assertNull( $c->newsrooms );
		foreach ( $this->produce( $this->sport, $this->home ) as $made ) {
			$this->assertSame( 'pending', $made[0]['status'] );
		}
		$this->assertSame( array( 'shared' ), $this->hosts() );
		$this->assertEquals( array( $c->id => array( $this->sport, $this->home ) ), self::recorded() );
	}

	public function test_only_writing_uses_the_connection_of_a_newsroom(): void {
		$this->connection( 'shared' );
		$this->connection( 'sport', array( $this->sport ) );
		$gateway = new NewsdeskAi();
		$show    = $this->show( $this->sport );
		foreach ( array( 'approval_review', 'check', 'group', 'translate', 'categorize', 'later' ) as $purpose ) {
			$gateway->complete( new Request( $purpose, 'x', show_id: $show ) );
			$gateway->complete( new Request( $purpose, 'x', newsroom_id: $this->sport ) );
		}
		$this->assertSame( array( 'shared' => 12 ), $this->asked );
		foreach ( Request::WRITING as $purpose ) {
			$gateway->complete( new Request( $purpose, 'x', show_id: $show ) );
			$gateway->complete( new Request( $purpose, 'x', newsroom_id: $this->sport ) );
			$gateway->complete( new Request( $purpose, 'x' ) ); // Of no newsroom: shared.
			$gateway->complete( new Request( $purpose, 'x', newsroom_id: $this->home ) );
		}
		// Je schreibender Aufgabe zwei Anfragen an die eigene Verbindung (Show und Nachrichtenraum) und
		// zwei an die geteilte; dazu die zwölf der Prüfaufgaben oben.
		$writing = 2 * count( Request::WRITING );
		$this->assertEquals( array( 'shared' => 12 + $writing, 'sport' => $writing ), $this->asked ); // phpcs:ignore WordPress.Arrays
	}

	public function test_everything_shared_leaves_the_assigned_ones_out_also_as_a_reserve(): void {
		$own  = $this->connection( 'sport', array( $this->sport ) );
		$none = $this->connection( 'nobody', array() );
		$this->assertSame( array( array(), array() ), array( Registry::connections(), Ai::connections() ) );
		$this->assertFalse( Registry::active_connection()->enabled );
		$this->assertFalse( Registry::connection_for_driver( 'openai_compatible' )->enabled );
		foreach ( array( 'check', 'group', 'translate', 'categorize' ) as $purpose ) {
			$this->assertSame( array(), Repository::for_purpose( $purpose ), $purpose );
		}
		Registry::set_active( $own->id );
		$this->assertNotSame( $own->id, Registry::active_connection_id() );

		$shared       = $this->connection( 'shared' );
		$this->broken = array( 'shared' );
		foreach ( array( 'check', 'group', 'translate', 'categorize' ) as $purpose ) {
			$this->assertSame( array( $shared->id ), array_map( static fn( Connection $c ): string => $c->id, Repository::for_purpose( $purpose ) ), $purpose );
		}
		$this->assertWPError( Api::ai( array( 'caller' => 'test', 'prompt' => 'x' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 'shared' ), $this->hosts() );
		$this->assertNull( Registry::writer( $this->home ) );
		$this->assertNull( Registry::writer( 0 ) );
		$this->assertSame( array(), Repository::get( $none->id )->newsrooms );
	}

	public function test_openhands_stands_in_for_texts_only_when_told_to(): void {
		$used  = $this->connection( 'shared' );
		$agent = Repository::save( new Connection( '', 'openhands', 'Agent', true, array( 'check' ), array( 'api_key' => 'key-of-agent' ), 50 ) );
		Registry::set_active( $used->id );
		$ids = static fn(): array => array_map( static fn( Connection $c ): string => $c->id, Ai::connections() );
		$this->assertSame( array( $used->id ), $ids() );

		$this->broken = array( 'shared' );
		$result       = Api::ai( array( 'caller' => 'test', 'prompt' => 'x' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'Shared', $result->get_error_message() );
		$this->assertStringNotContainsString( 'key-of-shared', $result->get_error_message() );
		$job = $this->produce( $this->sport )[ $this->sport ][1];
		$this->assertStringStartsWith( 'ai not available: Shared:', $job['error'] );

		// A form without the box changes nothing, the ticked box decides.
		$this->assertSame( '', Editor::apply( $agent, array( 'enabled' => '1' ) )->get( StandIn::SETTING ) );
		$on = Repository::save( Editor::apply( $agent, array( 'enabled' => '1', 'fallback_shown' => '1', 'fallback' => '1' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( $used->id, $on->id ), $ids() );
		$off = Editor::apply( $used, array( 'enabled' => '1', 'fallback_shown' => '1' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( '0', $off->get( StandIn::SETTING ) );

		// The one in use is asked whatever the box says.
		Registry::set_active( $agent->id );
		$this->assertSame( $agent->id, $ids()[0] );
	}

	public function test_writing_ends_after_two_days(): void {
		$this->connection( 'shared' );
		$this->broken = array( 'shared' );
		$show         = $this->show( $this->sport );
		$episode      = Episodes::create( $show, time() );
		$job          = Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $episode ) );
		global $wpdb;
		$wpdb->update( Schema::table( 'jobs' ), array( 'created_at' => time() - 3 * DAY_IN_SECONDS ), array( 'id' => $job ) ); // phpcs:ignore WordPress.DB
		( new Producer( self::source(), new NewsdeskAi() ) )->run();
		$this->assertSame( array( 'skipped', 'done' ), array( Episodes::get( $episode )['status'], Jobs::get( $job )['status'] ) );
	}

	public function test_a_key_from_before_the_connections_is_not_used_for_checking(): void {
		update_option( 'anh_nd_ai_provider', 'openai_compatible' );
		update_option( 'anh_nd_ai_openai_compatible_base_url', 'https://sport.example.org/v1' );
		update_option( 'anh_nd_ai_openai_compatible_api_key', 'key-of-sport' );
		$this->connection( 'sport', array( $this->sport ) );
		$active = Registry::active_connection();
		$this->assertSame( array( false, '' ), array( $active->enabled, $active->get( 'api_key' ) ) );
	}

	/**
	 * Sends a REST request of the newsdesk.
	 *
	 * @param string              $method Method.
	 * @param string              $path   Path behind the namespace.
	 * @param array<string,mixed> $body   JSON body.
	 */
	private function rest( string $method, string $path, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/autonewshost/v1/newsdesk' . $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	public function test_a_newsroom_has_one_connection_and_the_one_in_use_stays_for_all(): void {
		$shared = $this->connection( 'shared' );
		$own    = $this->connection( 'sport', array( $this->sport ) );
		$other  = $this->connection( 'other' );
		$give   = fn( string $id, ?array $newsrooms ): WP_REST_Response => $this->rest( 'PATCH', "/connections/$id", array( 'newsrooms' => $newsrooms ) );

		$refused = $give( $other->id, array( $this->sport, $this->home ) );
		$this->assertSame( 409, $refused->get_status() );
		$this->assertStringContainsString( '"Sport" already applies to: Sport', $refused->get_data()['message'] );
		$this->assertSame( 200, $give( $other->id, array( $this->home ) )->get_status() );
		// Another provider is no way around it.
		$this->assertNotNull( Services::conflict( new Connection( '', 'anthropic', newsrooms: array( $this->home ) ) ) );

		$refused = $give( $shared->id, array( self::factory()->post->create( array( 'post_type' => PostTypes::NEWSROOM ) ) ) );
		$this->assertSame( 409, $refused->get_status() );
		$this->assertStringContainsString( 'in use for checking', $refused->get_data()['message'] );
		$this->assertSame( 200, $give( $own->id, null )->get_status(), 'Several connections may be for all' );
	}

	public function test_a_deleted_newsroom_leaves_the_connection_to_nobody(): void {
		$this->connection( 'shared' );
		$own = $this->connection( 'sport', array( $this->sport ) );
		wp_delete_post( $this->sport, true );
		$this->assertSame( array(), Repository::get( $own->id )->newsrooms );
		$this->assertCount( 1, Ai::connections() );
	}

	public function test_the_rest_interface_does_not_reach_the_connection_of_a_newsroom(): void {
		$this->connection( 'shared' );
		$this->connection( 'sport', array( $this->sport ) );
		$answer = $this->rest( 'POST', '/ai', array( 'caller' => 'other', 'prompt' => 'x', 'newsroom' => $this->sport ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame( array( 'shared' ), $this->hosts() );
	}

	public function test_the_script_waits_with_a_reason_without_a_key(): void {
		$this->connection( 'shared' );
		$this->connection( 'sport', array( $this->sport ) );
		$this->broken = array( 'sport' );
		$show         = Template::get( $this->show( $this->sport ) );
		$source       = self::source();
		$script       = ( new Writer( $source, new NewsdeskAi() ) )->write( ( new Selector( $source ) )->select( $show, new DateTimeImmutable() ), $show );
		$this->assertSame( Script::WAITING, $script->status );
		$notes = (string) wp_json_encode( $script->notes );
		$this->assertStringContainsString( 'Sport', $notes );
		$this->assertStringNotContainsString( 'key-of-sport', $notes );
	}

	public function test_costs_count_for_the_newsroom_also_without_a_show(): void {
		$show = $this->show( $this->sport );
		foreach ( array( array( $show, $this->sport, 100 ), array( 0, $this->sport, 20 ), array( 0, $this->home, 3 ), array( 0, 0, 4000 ) ) as [ $of, $newsroom, $cost ] ) { // phpcs:ignore WordPress.Arrays
			\Autonewshost\Data\Usage::add( 'ai', array( 'purpose' => 'writing_help', 'show_id' => $of, 'newsroom_id' => $newsroom, 'cost_micro' => $cost, 'currency' => 'USD' ) ); // phpcs:ignore WordPress.Arrays
		}
		$sum = static fn( ?array $shows, array $newsrooms ): int => (int) array_sum( array_column( Report::usage( 'purpose', time() - 60, $shows, $newsrooms ), 'cost_micro' ) );
		$this->assertSame( array( 120, 100, 3, 4123 ), array( $sum( array( $show ), array( $this->sport ) ), $sum( array( $show ), array() ), $sum( array(), array( $this->home ) ), $sum( null, array( $this->home ) ) ) );
	}

	public function test_the_page_says_what_a_connection_is_for(): void {
		$shared = $this->connection( 'shared' );
		$own    = $this->connection( 'sport', array( $this->sport ) );
		$page   = static function ( array $query ): string {
			$_GET = $query;
			ob_start();
			ConnectionsPage::render();
			$_GET = array();
			return (string) ob_get_clean();
		};
		$list   = $page( array( 'section' => 'overview' ) );
		$this->assertStringContainsString( 'Only writes, for: Sport', $list );
		$this->assertStringContainsString( 'writes for all except Sport', $list );

		$one = $page(
			array(
				'section'    => 'ai',
				'connection' => $own->id,
			)
		);
		$this->assertStringContainsString( 'It is never used to check, group, translate or sort stories', $one );
		$this->assertStringNotContainsString( 'key-of-sport', $one );
		$this->assertStringContainsString(
			'This connection is in use for checking',
			$page(
				array(
					'section'    => 'ai',
					'connection' => $shared->id,
				)
			)
		);
	}
}

<?php
/**
 * The preparation list of the setup: what it shows for a plan, what is done, and that no key leaves it.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Redaktion\Preparation;
use Autonewshost\Redaktion\Setup;
use Autonewshost\Schedule\Health;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';

/**
 * Entries, states and rights.
 */
class PreparationTest extends RestCase {

	private const SECRET = '7712345678:Geheimes-Token-ABCDEFGHIJKLMNOPQRS';

	public function set_up(): void {
		parent::set_up();
		update_option( Connections::OPTION, array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Groups as the workspace gets them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function list(): array {
		return $this->call( 'GET', '/einrichtung?newsroom={home}' )->get_data()['preparation']['groups'];
	}

	/**
	 * Necessary entries for a plan, by the rule of einrichtung.js.
	 *
	 * @param string ...$plans Plans.
	 * @return array<string,string[]>
	 */
	private function shown( string ...$plans ): array {
		$shown = array();
		foreach ( $this->list() as $group ) {
			if ( ! $group['extra'] && ( '' === $group['plan'] || in_array( $group['plan'], $plans, true ) ) ) {
				$shown[ $group['id'] ] = array_column( $group['entries'], 'id' );
			}
		}
		return $shown;
	}

	/**
	 * State of every entry.
	 *
	 * @return array<string,string>
	 */
	private function states(): array {
		$states = array();
		foreach ( $this->list() as $group ) {
			$states += array_column( $group['entries'], 'state', 'id' );
		}
		return $states;
	}

	private static function connect( string $driver, array $settings, bool $enabled = true, ?int $calls = null ): string {
		return Connections::save( new Connection( '', $driver, enabled: $enabled, settings: $settings, limit_calls: $calls ) )->id;
	}

	/**
	 * A service this plugin knows nothing about.
	 *
	 * @return class-string<Driver>
	 */
	private static function unknown_service(): string {
		return get_class(
			new class() implements Driver {
				public static function id(): string {
					return 'unknown';
				}

				public static function type(): string {
					return 'weather';
				}

				public static function label(): string {
					return 'Weather service';
				}

				public static function fields(): array {
					return array();
				}

				public static function paid(): bool {
					return false;
				}

				public static function external_service(): array {
					return array(
						'name'        => '',
						'purpose'     => '',
						'data'        => '',
						'terms_url'   => '',
						'privacy_url' => '',
					);
				}

				public static function legacy(): ?Connection {
					return null;
				}

				public function status( Connection $c ): Status {
					return new Status( Status::OK );
				}
			}
		);
	}

	public function test_a_plan_shows_exactly_what_it_needs(): void {
		$text     = array(
			'ai'      => array( 'ollama', 'openhands', 'anthropic', 'openai', 'gemini', 'openrouter', 'openai_compatible', 'limit' ),
			'content' => array( 'content' ),
			'website' => array( 'cron', 'legal' ),
		);
		$video    = array( 'video' => array( 'video' ) );
		$telegram = array( 'telegram' => array( 'telegram' ) );
		$channels = array( 'channels' => array( 'social-mastodon', 'social-bluesky', 'social-youtube' ) );
		$this->assertSame( $text, $this->shown() );
		$this->assertSame( $text + $video, $this->shown( Preparation::VIDEO ) );
		$this->assertSame( $text + $telegram, $this->shown( Preparation::TELEGRAM ) );
		$this->assertSame( $text + $channels, $this->shown( Preparation::CHANNELS ) );
		$this->assertSame( $text + $video + $telegram + $channels, $this->shown( Preparation::VIDEO, Preparation::TELEGRAM, Preparation::CHANNELS ) );
	}

	public function test_state_follows_the_connections(): void {
		$this->assertSame( 'open', $this->states()['telegram'] );
		$first = self::connect( 'telegram', array( 'token' => self::SECRET ), false );
		$this->assertSame( 'open', $this->states()['telegram'], 'Switched off.' );
		Connections::save( Connections::get( $first )->with_enabled( true ) );
		$this->assertSame( 'done', $this->states()['telegram'] );
		self::connect( 'telegram', array( 'token' => self::SECRET ) );
		$this->assertSame( 'done', $this->states()['telegram'], 'Several.' );
		Connections::save( Connections::get( $first )->with_enabled( false ) );
		$this->assertSame( 'done', $this->states()['telegram'], 'The second one is still on.' );
	}

	public function test_a_connection_without_its_key_is_not_done(): void {
		self::connect( 'telegram', array() );
		self::connect( 'ollama', array( 'base_url' => 'http://ollama:11434' ) );
		$states = $this->states();
		$this->assertSame( array( 'open', 'done' ), array( $states['telegram'], $states['ollama'] ) );
	}

	public function test_one_way_to_check_and_write_is_enough(): void {
		$ways = array( 'ollama', 'openhands', 'anthropic', 'openai', 'gemini', 'openrouter', 'openai_compatible' );
		$this->assertSame( array( 'open' ), array_values( array_unique( array_intersect_key( $this->states(), array_flip( $ways ) ) ) ) );
		self::connect( 'openhands', array( 'api_key' => self::SECRET ) );
		$states = $this->states();
		$this->assertSame( 'done', $states['openhands'] );
		$this->assertSame( 'done', $states['video'], 'The same connection renders videos.' );
		foreach ( array( 'ollama', 'anthropic', 'openai', 'gemini', 'openrouter', 'openai_compatible' ) as $way ) {
			$this->assertSame( 'optional', $states[ $way ], $way );
		}
		$this->assertSame( 'open', $states['social-bluesky'], 'Another group.' );
	}

	public function test_a_limit_is_necessary_for_paid_connections_only(): void {
		$this->assertSame( 'optional', $this->states()['limit'] );
		$id = self::connect( 'anthropic', array( 'api_key' => self::SECRET ) );
		$this->assertSame( 'open', $this->states()['limit'] );
		Connections::save( Connections::get( $id )->with_limit_calls( 50 ) );
		$this->assertSame( 'done', $this->states()['limit'] );
		self::connect( 'openai', array( 'api_key' => self::SECRET ) );
		$this->assertSame( 'open', $this->states()['limit'], 'Every paid connection needs one.' );
	}

	public function test_only_a_recent_call_by_the_server_counts(): void {
		$this->assertSame( 'open', $this->states()['cron'] );
		Health::record( 'cron', time() );
		// Without the calls by visitors WP-Cron only runs when the server asks for it.
		$this->assertSame( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'done' : 'open', $this->states()['cron'] );
		Health::record( 'cli', time() );
		$this->assertSame( 'done', $this->states()['cron'] );
		Health::record( 'cli', time() - Health::STALE_AFTER - 60 );
		$this->assertSame( 'open', $this->states()['cron'] );
	}

	public function test_the_privacy_policy_counts_once_it_is_published(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		update_option( 'wp_page_for_privacy_policy', $page );
		$this->assertSame( 'open', $this->states()['legal'] );
		wp_publish_post( $page );
		$this->assertSame( 'done', $this->states()['legal'] );
	}

	public function test_an_added_driver_appears_by_itself(): void {
		add_filter( 'anh_nd_connection_drivers', static fn( array $drivers ): array => $drivers + array( 'unknown' => self::unknown_service() ) );
		$extras = array_column( $this->list(), null, 'id' )['extras'];
		$entry  = array_column( $extras['entries'], null, 'id' )['unknown'];
		$this->assertSame( array( 'Weather service', 'weather', 'optional' ), array( $entry['title'], $entry['type'], $entry['state'] ) );
		self::connect( 'unknown', array() );
		$this->assertSame( 'done', $this->states()['unknown'] );
	}

	public function test_the_avatar_service_is_done_with_the_key_of_the_fal_connection(): void {
		$entry = array_column( array_column( $this->list(), null, 'id' )['extras']['entries'], null, 'id' )['avatar'];
		$this->assertSame( array( 'optional', 'https://fal.ai/dashboard/keys' ), array( $entry['state'], $entry['link'] ) );
		$this->assertNotSame( '', $entry['needs'] . $entry['cost'] );
		self::connect( 'avatar', array( 'provider' => 'fal' ) );
		$this->assertSame( 'optional', $this->states()['avatar'], 'No key anywhere.' );
		self::connect( 'fal', array( 'key' => self::SECRET ), true, 5 );
		$this->assertSame( 'done', $this->states()['avatar'] );
	}

	public function test_no_part_of_a_key_is_in_the_answer(): void {
		$drivers = Connections::drivers();
		foreach ( $drivers as $driver => $driver_class ) {
			self::connect( $driver, array_map( static fn(): string => self::SECRET, $driver_class::fields() ), true, 50 );
		}
		$answer = (string) wp_json_encode( $this->list() );
		foreach ( str_split( self::SECRET, 6 ) as $part ) {
			$this->assertStringNotContainsString( $part, $answer );
		}
		$this->assertSame( array(), array_intersect( array( 'open' ), array_intersect_key( $this->states(), $drivers ) ) );
	}

	public function test_nothing_is_requested_for_the_list(): void {
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $response ) use ( &$requests ) {
				++$requests;
				return $response;
			},
			1
		);
		self::connect( 'telegram', array( 'token' => self::SECRET ) );
		$this->list();
		$this->assertSame( 0, $requests );
	}

	public function test_without_the_right_the_administration_sets_connections_up(): void {
		$newsroom = Repository::find( (int) $this->ids['home'] );
		foreach ( array( true, false ) as $manage ) {
			foreach ( Preparation::groups( $newsroom, $manage ) as $group ) {
				foreach ( $group['entries'] as $entry ) {
					$service = ! in_array( $group['id'], array( 'content', 'website' ), true );
					$this->assertSame( $service && ! $manage, $entry['managed'], $entry['id'] );
					$this->assertSame( $entry['managed'], '' === $entry['url'], $entry['id'] );
				}
			}
		}
		$this->assertTrue( Setup::manages_connections() );
		self::login( 'anh_chief', $this->ids['home'] );
		$this->assertFalse( Setup::manages_connections() );
	}

	public function test_the_connections_lead_back_to_the_list(): void {
		$telegram = array_column( array_column( $this->list(), null, 'id' )['telegram']['entries'], 'url' )[0];
		wp_parse_str( (string) wp_parse_url( $telegram, PHP_URL_QUERY ), $query );
		$this->assertSame( array( Backend::CONNECTIONS, 'channel' ), array( $query['tab'], $query['section'] ) );
		$_GET = $query;
		set_current_screen( 'dashboard' );
		ob_start();
		Setup::way_back();
		$notice = (string) ob_get_clean();
		unset( $GLOBALS['current_screen'] );
		$_GET = array();
		$this->assertStringContainsString( esc_url( Setup::url() . '/vorbereitung' ), $notice );
	}
}

<?php
/**
 * Two newsrooms with a show, an episode, a story, sources and staff for the REST tests.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Check\Review;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Sources\Importer;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Publish\Telegram\Config as TelegramConfig;
use Autonewshost\Publish\Telegram\Ledger;
use Autonewshost\Roles\Assignments;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Studio\Repository as Studios;

/**
 * Everything with "Geheim" in its name belongs to the newsroom "home".
 */
abstract class RestCase extends WP_UnitTestCase {

	protected const STATEMENT = 'Geheim: Die Brücke in Salzburg ist wieder offen';

	/**
	 * Ids and other values for the placeholders in a path or body.
	 *
	 * @var array<string,int|string>
	 */
	protected array $ids = array();

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		Autonewshost\Data\Installer::maybe_upgrade();
		delete_option( Autonewshost\Roles\Installer::OPTION );
		Autonewshost\Roles\Installer::maybe_sync();
		update_option( 'permalink_structure', '/%postname%/' );
		add_filter( 'pre_http_request', array( self::class, 'offline' ), 10, 3 );
		add_filter( 'anh_event_source', static fn(): ArrayEventSource => self::events() );
		$GLOBALS['wp_rest_server'] = null;
		$this->fixtures();
	}

	public function tear_down(): void {
		Actor::reset();
		$GLOBALS['wp_rest_server'] = null; // Later tests build their own routes.
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Answers feeds; every other request fails.
	 *
	 * @param mixed               $response Response.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function offline( $response, $args, $url ) {
		if ( ! str_contains( $url, '/feed' ) ) {
			return new WP_Error( 'offline', 'No request leaves this test: ' . $url );
		}
		$item = str_replace( '/feed', '/item', $url );
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'content-type' => 'application/rss+xml' ) ),
			'body'     => "<?xml version='1.0'?><rss version='2.0'><channel><title>Feed</title><link>{$item}</link><description>News</description>"
				. "<item><title>A long enough title of a new report</title><link>{$item}</link><guid>{$item}</guid><pubDate>" . gmdate( DATE_RSS ) . '</pubDate><description>Text</description></item></channel></rss>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function fixtures(): void {
		$home      = Repository::save_newsroom(
			array(
				'key'      => 'geheim',
				'name'     => 'Geheim Newsroom',
				'language' => 'de',
				'ressorts' => array( 'politik' ),
			)
		);
		$general   = Repository::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		$empty     = Repository::save_newsroom( array( 'name' => 'Geheim Empty' ) );
		$schedule  = Schedules::save(
			array(
				'title'    => 'Every hour',
				'enabled'  => true,
				'times'    => array( '07:00' ),
				'interval' => 60,
				'from'     => '00:00',
				'to'       => '23:59',
			)
		);
		$studio    = Studios::save( array( 'title' => 'Blue studio' ) );
		$show      = (int) Template::save(
			array(
				'title'       => 'Geheim Show',
				'newsroom_id' => $home,
				'format'      => 'short',
				'language'    => 'de',
				'approval'    => 'human_required',
				'schedule_id' => $schedule,
				'studio_id'   => $studio,
				'sections'    => array(
					array(
						'section' => 'politik',
						'weight'  => 3,
					),
				),
			)
		);
		$other     = (int) Template::save(
			array(
				'title'       => 'General show',
				'newsroom_id' => $general,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		$source    = (int) Importer::create(
			array(
				'feed_url' => 'https://geheim.example.org/feed',
				'title'    => 'Geheim Paper',
				'site_url' => 'https://geheim.example.org/',
			),
			false,
			$home
		);
		$member    = Repository::save_staff(
			array(
				'newsroom_id' => $home,
				'role'        => 'presenter',
				'name'        => 'Geheim Presenter',
				'voice'       => 'anna',
				'duties'      => array( 'Evening' ),
			)
		);
		$colleague = self::factory()->user->create( array( 'role' => 'anh_editor' ) );
		Membership::set( $colleague, array( $home ) );
		$topic     = self::factory()->term->create(
			array(
				'taxonomy' => Focus::TAXONOMY,
				'name'     => 'Bridges',
			)
		);
		$this->ids = compact( 'home', 'general', 'empty', 'schedule', 'studio', 'show', 'other', 'source', 'member', 'colleague', 'topic' );

		$this->ids['episode']        = $this->episode( $show );
		$this->ids['hash']           = Episodes::get( $this->ids['episode'] )['script_hash'];
		$this->ids['stranger_login'] = get_userdata( self::factory()->user->create( array( 'role' => 'anh_editor' ) ) )->user_login;
		$this->story();
	}

	/**
	 * A story with one statement and a post that waits.
	 */
	private function story(): void {
		global $wpdb;
		$now = time();
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'headline'        => self::STATEMENT,
				'title'           => self::STATEMENT,
				'summary'         => self::STATEMENT . '.',
				'first_at'        => $now - 600,
				'last_at'         => $now - 300,
				'article_count'   => 1,
				'publisher_count' => 1,
				'status'          => 'checked',
				'rating'          => 'multiple',
				'checked_at'      => $now - 200,
			)
		);
		$story = (int) $wpdb->insert_id;
		$wpdb->insert(
			Schema::table( 'articles' ),
			array(
				'uid'           => 'geheim',
				'source_id'     => $this->ids['source'],
				'publisher'     => 'Geheim Paper',
				'url'           => 'https://geheim.example.org/bridge',
				'title'         => self::STATEMENT,
				'rss_text'      => self::STATEMENT,
				'text'          => self::STATEMENT,
				'published_at'  => $now - 600,
				'first_seen_at' => $now - 600,
				'event_id'      => $story,
			)
		);
		$article = (int) $wpdb->insert_id;
		$wpdb->insert(
			Schema::table( 'checks' ),
			array(
				'event_id' => $story,
				'status'   => 'ok',
				'rating'   => 'multiple',
				'details'  => wp_json_encode(
					array(
						'ressort' => 'Politik',
						'body'    => self::STATEMENT . '. [Q1]',
						'summary' => self::STATEMENT . '.',
					)
				),
			)
		);
		$check = (int) $wpdb->insert_id;
		$wpdb->insert(
			Schema::table( 'claims' ),
			array(
				'check_id' => $check,
				'event_id' => $story,
				'claim'    => self::STATEMENT,
				'kind'     => 'fact',
				'rating'   => 'multiple',
			)
		);
		$wpdb->insert(
			Schema::table( 'evidence' ),
			array(
				'claim_id'   => (int) $wpdb->insert_id,
				'article_id' => $article,
				'stance'     => 'supports',
				'quote'      => self::STATEMENT,
			)
		);
		$post = self::factory()->post->create(
			array(
				'post_status' => 'pending',
				'post_title'  => 'Geheim Post',
			)
		);
		$wpdb->update(
			Schema::table( 'events' ),
			array(
				'check_id' => $check,
				'post_id'  => $post,
			),
			array( 'id' => $story )
		);
		$this->ids += array(
			'story' => $story,
			'post'  => $post,
			'key'   => Review::key( $story, self::STATEMENT ),
		);
	}

	/**
	 * An episode that waits for its release.
	 *
	 * @param int $show_id Show.
	 * @param int $later   Seconds later, whole minutes.
	 */
	protected function episode( int $show_id, int $later = 0 ): int {
		$source = self::events();
		$show   = Template::get( $show_id );
		$now    = time();
		// Never a full minute: "make an episode now" plans for one and would find this episode instead of adding its own.
		$id     = Episodes::create( $show_id, $now - ( 0 === $now % MINUTE_IN_SECONDS ? 1 : 0 ) + $later );
		$chosen = ( new Selector( $source ) )->select( $show, new DateTimeImmutable() );
		$script = ( new Writer( $source, new FakeAi( static fn(): array => array( 'text' => '' ) ) ) )->write( $chosen, array( 'approval' => Policy::level( $show, false ) ) + $show );
		$prints = array();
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
		$GLOBALS['wpdb']->update( Autonewshost\Data\Schema::table( 'episodes' ), array( 'status' => 'pending' ), array( 'id' => $id ) );
		return $id;
	}

	/**
	 * A Telegram message of the episode that did not go out.
	 *
	 * @param string $state State in the ledger.
	 */
	protected function failed_message( string $state = Ledger::FAILED ): void {
		Template::save( array( 'channels' => array( 'telegram', 'feed' ) ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		TelegramConfig::set_token( '123456789:' . str_repeat( 'A', 30 ) );
		TelegramConfig::set_chat( '@geheim_kanal', $this->ids['show'] );
		Ledger::save(
			$this->ids['episode'],
			array(
				'state'    => $state,
				'key'      => 'old',
				'chat'     => '@geheim_kanal',
				'attempts' => 3,
				'error'    => 'Forbidden',
				'at'       => time(),
			)
		);
	}

	protected static function events(): ArrayEventSource {
		return new ArrayEventSource(
			array(
				new Event(
					1,
					title: self::STATEMENT,
					summary: self::STATEMENT . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
					status: 'checked',
					rating: 'multiple',
					last_at: time() - 600,
					publisher_count: 2,
					section_path: array( 'Politik' ),
					post_id: 101,
					language: 'de'
				),
			),
			array(
				1 => array(
					new Claim(
						1,
						1,
						text: self::STATEMENT,
						rating: 'multiple',
						evidence: array(
							array(
								'source_id' => 1,
								'stance'    => 'supports',
								'quote'     => self::STATEMENT,
							),
						)
					),
				),
			),
			array( 1 => array( new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ) ) )
		);
	}

	/**
	 * Logs in a new person with a role in some newsrooms.
	 *
	 * @param string $role      WordPress role.
	 * @param int    ...$newsrooms Newsroom ids.
	 */
	protected static function login( string $role, int ...$newsrooms ): int {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		Membership::set( $user, $newsrooms );
		Assignments::convert( $user );
		wp_set_current_user( $user );
		return $user;
	}

	/**
	 * An uploaded file as in $_FILES, a small picture unless told otherwise.
	 *
	 * @param string      $name    Name the browser sends.
	 * @param string|null $content Content.
	 * @return array{file:array<string,mixed>}
	 */
	protected static function picture( string $name = 'ada.png', ?string $content = null ): array {
		$path = wp_tempnam( $name );
		if ( null === $content ) {
			imagepng( imagecreatetruecolor( 40, 30 ), $path );
		} else {
			file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file of a test.
		}
		return array(
			'file' => array(
				'name'     => $name,
				'tmp_name' => $path,
				'type'     => 'image/png',
				'size'     => filesize( $path ),
				'error'    => UPLOAD_ERR_OK,
			),
		);
	}

	/**
	 * Sends a request with a JSON body.
	 *
	 * @param string                   $method Method.
	 * @param string                   $path   Path with placeholders such as {show}, and query.
	 * @param array<string,mixed>|null $body   Body with placeholders as whole values.
	 * @param array<string,mixed>      $files  Uploaded files as in $_FILES.
	 */
	protected function call( string $method, string $path, ?array $body = null, array $files = array() ): WP_REST_Response {
		$fill    = fn( string $text ): string => (string) preg_replace_callback( '/\{(\w+)\}/', fn( array $m ): string => (string) $this->ids[ $m[1] ], $text );
		$parts   = explode( '?', $fill( $path ), 2 );
		$request = new WP_REST_Request( $method, '/autonewshost/v1' . $parts[0] );
		wp_parse_str( $parts[1] ?? '', $query );
		$request->set_query_params( $query );
		$request->set_file_params( $files );
		if ( null !== $body ) {
			array_walk_recursive(
				$body,
				function ( &$value ): void {
					if ( is_string( $value ) && preg_match( '/^\{(\w+)\}$/', $value, $m ) ) {
						$value = $this->ids[ $m[1] ];
					}
				}
			);
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}
}

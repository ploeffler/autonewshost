<?php
/**
 * Integration test: every source belongs to exactly one newsroom (W8-B).
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
// phpcs:disable WordPress.Security.NonceVerification -- The tests fill the request themselves.

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomPages;
use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\Admin\SourceNewsrooms;
use Autonewshost\Newsdesk\Admin\SourcesAdmin;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Sources\Assignment;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;

/**
 * Uniqueness, rights, import, moving and the end of a newsroom.
 */
class SourceNewsroomsTest extends WP_UnitTestCase {

	private int $general;

	private int $local;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		Autonewshost\Data\Installer::maybe_upgrade();
		delete_option( Autonewshost\Roles\Installer::OPTION );
		Autonewshost\Roles\Installer::maybe_sync();
		$this->general = Repository::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		$this->local   = Repository::save_newsroom( array( 'name' => 'Local' ) );
	}

	public function tear_down(): void {
		Actor::reset();
		$GLOBALS['wp_rest_server'] = null; // Later tests build their own routes.
		$_POST                     = array();
		$_REQUEST                  = array();
		parent::tear_down();
	}

	/**
	 * Creates a source.
	 *
	 * @return int|WP_Error
	 */
	private static function create( string $url, int $newsroom, string $folder = '' ) {
		return SourcesAdmin::create(
			array(
				'feed_url' => $url,
				'title'    => 'Source ' . $url,
				'site_url' => '',
			),
			false,
			$newsroom,
			$folder
		);
	}

	/**
	 * Editor-in-chief of some newsrooms, logged in.
	 */
	private static function chief( int ...$newsrooms ): Actor {
		$user = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		Membership::set( $user, $newsrooms );
		wp_set_current_user( $user );
		return Actor::real( $user );
	}

	/**
	 * Logs in an administrator.
	 */
	private static function admin(): Actor {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		return Actor::real( $user );
	}

	/**
	 * Number of stored sources.
	 */
	private static function count_sources(): int {
		return count(
			get_posts(
				array(
					'post_type'   => 'anh_source',
					'post_status' => 'any',
					'numberposts' => -1,
				)
			)
		);
	}

	/**
	 * Runs a form handler up to its redirect.
	 *
	 * @param callable            $handler Handler.
	 * @param string              $nonce   Nonce action.
	 * @param array<string,mixed> $post    Fields.
	 * @return array{message:string,taken:string[]} Notice of the import page.
	 */
	private static function submit( callable $handler, string $nonce, array $post ): array {
		$_POST                = $post;
		$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
		$stop                 = static function () {
			throw new RuntimeException( 'redirect' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			$handler();
		} catch ( RuntimeException $e ) {
			self::assertSame( 'redirect', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
		return get_transient( 'anh_nd_import_notice' );
	}

	/**
	 * Spellings of an address.
	 *
	 * @return array<string,array{0:string,1:string,2:bool}>
	 */
	public static function addresses(): array {
		return array(
			'scheme'         => array( 'http://a.example/feed', 'https://a.example/feed', true ),
			'www'            => array( 'https://www.a.example/feed', 'https://a.example/feed', true ),
			'host case'      => array( 'https://A.Example/feed', 'https://a.example/feed', true ),
			'trailing slash' => array( 'https://a.example/feed/', 'https://a.example/feed', true ),
			'slash of host'  => array( 'https://a.example/', 'https://a.example', true ),
			'path'           => array( 'https://a.example/feed', 'https://a.example/rss', false ),
			'path case'      => array( 'https://a.example/Feed', 'https://a.example/feed', false ),
			'query'          => array( 'https://a.example/feed?c=1', 'https://a.example/feed?c=2', false ),
			'no query'       => array( 'https://a.example/feed?c=1', 'https://a.example/feed', false ),
			'subdomain'      => array( 'https://b.a.example/feed', 'https://a.example/feed', false ),
			'port'           => array( 'https://a.example:8443/feed', 'https://a.example/feed', false ),
		);
	}

	/**
	 * @dataProvider addresses
	 */
	public function test_spellings_of_an_address( string $first, string $second, bool $same ): void {
		$this->assertIsInt( self::create( $first, $this->general ) );
		$result = self::create( $second, $this->local );
		if ( ! $same ) {
			$this->assertIsInt( $result );
			return;
		}
		$this->assertWPError( $result );
		$this->assertSame( Feeds::DUPLICATE, $result->get_error_code() );
		$this->assertStringContainsString( '"General"', $result->get_error_message() );
		$this->assertSame( 1, self::count_sources() );
	}

	/**
	 * Several PHP processes with their own database connections want the same address.
	 */
	public function test_parallel_creation_leaves_exactly_one_source(): void {
		global $wpdb;
		update_option( Seeder::DONE_OPTION, '1' );
		self::commit_transaction();
		$tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/tmp/wordpress-tests-lib';
		$spellings = array( 'http://www.race.example/feed', 'https://race.example/feed/', 'https://RACE.example/feed', 'http://race.example/feed' );
		$start     = microtime( true ) + 3;
		$workers   = array();
		try {
			foreach ( $spellings as $i => $url ) {
				$pipes     = array();
				$process   = proc_open(
					array( PHP_BINARY, dirname( __DIR__, 2 ) . '/feed-worker.php', $tests_dir, (string) $start, $url, (string) ( $i % 2 ? $this->general : $this->local ) ),
					array( 1 => array( 'pipe', 'w' ) ),
					$pipes
				);
				$workers[] = array( $process, $pipes[1] );
			}
			$results = array();
			foreach ( $workers as $worker ) {
				$output = (string) stream_get_contents( $worker[1] );
				$this->assertSame( 0, proc_close( $worker[0] ), $output );
				$results[] = json_decode( $output, true );
			}
			$created = array_values( array_filter( $results, 'is_int' ) );
			$this->assertCount( 1, $created, wp_json_encode( $results ) );
			$this->assertCount( 3, array_keys( $results, Feeds::DUPLICATE, true ) );
			$this->assertSame( array( (string) $created[0] ), $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'anh_source'" ) );
			$this->assertSame( $created[0], Feeds::owner( 'https://race.example/feed' )['source_id'] );
		} finally {
			// The workers and the commit above wrote for good.
			foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('anh_source', 'anh_newsroom', 'anh_staff')" ) as $id ) {
				wp_delete_post( (int) $id, true );
			}
			delete_option( Seeder::DONE_OPTION );
			// Left behind, it would keep later tests from writing the roles again.
			delete_option( Autonewshost\Roles\Installer::OPTION );
			self::commit_transaction();
		}
	}

	public function test_the_meta_field_cannot_bypass_the_table(): void {
		$first  = self::create( 'https://a.example/feed', $this->general );
		$second = self::create( 'https://b.example/feed', $this->local );
		$this->assertFalse( update_post_meta( $second, Feeds::URL_META, 'http://www.a.example/feed/' ) );
		$this->assertSame( 'https://b.example/feed', get_post_meta( $second, Feeds::URL_META, true ) );

		$this->assertNotFalse( update_post_meta( $second, Feeds::URL_META, 'https://c.example/feed' ) );
		$this->assertSame( $second, Feeds::owner( 'https://c.example/feed' )['source_id'] );
		$this->assertNull( Feeds::owner( 'https://b.example/feed' ) );

		// Without a newsroom there is no address.
		$third = self::factory()->post->create( array( 'post_type' => 'anh_source' ) );
		update_post_meta( $third, Feeds::URL_META, 'https://d.example/feed' );
		$this->assertSame( '', get_post_meta( $third, Feeds::URL_META, true ) );

		// The trash keeps the address, deleting frees it.
		wp_trash_post( $first );
		$this->assertStringContainsString( 'in the trash', self::create( 'https://a.example/feed', $this->local )->get_error_message() );
		wp_delete_post( $first, true );
		$this->assertIsInt( self::create( 'https://a.example/feed', $this->local ) );
	}

	public function test_a_newsroom_is_needed_unless_there_is_only_one(): void {
		$chief = self::chief( $this->local );
		$this->assertSame( Feeds::HOMELESS, Assignment::for_new( $chief, 0 )->get_error_code() );
		$this->assertSame( 'anh_forbidden', Assignment::for_new( $chief, $this->general )->get_error_code() );
		$this->assertSame( $this->local, Assignment::for_new( $chief, $this->local ) );
		$this->assertWPError( self::create( 'https://a.example/feed', 0 ) );
		$this->assertSame( 0, self::count_sources() );

		wp_update_post(
			array(
				'ID'          => $this->local,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( $this->general, Assignment::for_new( self::chief( $this->general ), 0 ) );
		$this->assertSame( Feeds::HOMELESS, Assignment::for_new( $chief, $this->local )->get_error_code() );
		ob_start();
		SourceNewsrooms::field( 'x' );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_import_skips_taken_addresses_and_names_the_newsroom(): void {
		self::admin();
		self::create( 'https://a.example/feed', $this->general );
		add_filter(
			'pre_http_request',
			static fn() => array(
				'headers'  => array(),
				'body'     => '<?xml version="1.0"?><rss version="2.0"><channel><title>Paper</title></channel></rss>',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$post   = array( 'urls' => "http://www.a.example/feed/\nhttps://new.example/feed" );
		$notice = self::submit( array( SourcesAdmin::class, 'action_import' ), 'anh_nd_import', $post );
		$this->assertStringContainsString( 'Choose the newsroom', $notice['message'] );
		$this->assertSame( 1, self::count_sources() );

		$notice = self::submit( array( SourcesAdmin::class, 'action_import' ), 'anh_nd_import', $post + array( SourceNewsrooms::FIELD => (string) $this->local ) );
		$this->assertStringContainsString( '1 sources created, 1 already existed', $notice['message'] );
		$this->assertSame( array( 'http://www.a.example/feed/ (General)' ), $notice['taken'] );
		$this->assertSame( $this->local, Feeds::owner( 'https://new.example/feed' )['newsroom_id'] );
	}

	public function test_a_file_never_changes_sources_of_another_newsroom(): void {
		$id    = self::create( 'https://a.example/feed', $this->general );
		$entry = array(
			'feed_url' => 'http://a.example/feed/',
			'title'    => 'Changed',
			'folders'  => array(),
			'settings' => array( 'country' => 'AT' ),
		);
		$this->assertSame( 'skipped', Exporter::apply( $entry, $this->local, true ) );
		$this->assertSame( 'skipped', Exporter::apply( $entry, $this->general, false ) );
		$this->assertSame( '', get_post_meta( $id, 'anh_nd_country', true ) );
		$this->assertSame( 'updated', Exporter::apply( $entry, $this->general, true ) );
		$this->assertSame( 'AT', get_post_meta( $id, 'anh_nd_country', true ) );
		$this->assertSame( 'skipped', Exporter::apply( array( 'feed_url' => 'https://b.example/feed' ) + $entry, 0, false ) );
		$this->assertSame( 'created', Exporter::apply( array( 'feed_url' => 'https://b.example/feed' ) + $entry, $this->local, false ) );
	}

	public function test_moving_needs_the_right_in_both_newsrooms(): void {
		$sport = Repository::save_newsroom( array( 'name' => 'Sport' ) );
		$one   = self::create( 'https://a.example/feed', $this->general );
		$two   = self::create( 'https://b.example/feed', $this->local );

		$this->assertSame( 'anh_forbidden', Assignment::move( self::chief( $this->general ), array( $one ), $this->local )->get_error_code() );
		$this->assertSame( 'anh_forbidden', Assignment::move( null, array( $one ), $this->local )->get_error_code() );
		$this->assertSame(
			array(
				'moved'  => 1,
				'denied' => 1,
			),
			Assignment::move( self::chief( $this->general, $sport ), array( $one, $two ), $sport )
		);
		$this->assertSame( $sport, Feeds::newsroom_of( $one ) );
		$this->assertSame( $this->local, Feeds::newsroom_of( $two ) );
		$this->assertSame( $sport, Feeds::owner( 'https://a.example/feed' )['newsroom_id'] );
		$this->assertSame( 'sources_moved', Log::of( 'newsroom', $sport )[0]['action'] );
		$this->assertWPError( Assignment::move( self::admin(), array( $one ), 999999 ) );
	}

	public function test_moving_in_bulk_by_folder_country_and_section(): void {
		self::admin();
		$ids = array();
		foreach ( array( 'a', 'b', 'c' ) as $name ) {
			$ids[ $name ] = self::create( "https://{$name}.example/feed", $this->general, 'a' === $name ? 'Papers' : '' );
		}
		update_post_meta( $ids['b'], 'anh_nd_country', 'AT' );
		update_post_meta( $ids['c'], 'anh_nd_country', 'AT' );
		update_post_meta( $ids['c'], 'anh_nd_section', 'Sport > Ski' );
		$folder = get_term_by( 'name', 'Papers', 'anh_folder' )->term_id;

		$this->assertSame( array(), Assignment::find( array() ) );
		$this->assertSame( array( $ids['a'] ), Assignment::find( array( 'folder' => $folder ) ) );
		$this->assertEqualSets( array( $ids['b'], $ids['c'] ), Assignment::find( array( 'country' => 'at' ) ) );
		$this->assertSame( array( $ids['c'] ), Assignment::find( array( 'section' => 'Sport' ) ) );
		$this->assertSame(
			array(),
			Assignment::find(
				array(
					'folder'  => $folder,
					'country' => 'AT',
				)
			)
		);

		$move   = array( SourceNewsrooms::class, 'action_move' );
		$target = array( SourceNewsrooms::FIELD => (string) $this->local );
		$this->assertStringContainsString( 'criterion', self::submit( $move, 'anh_nd_move_sources', $target )['message'] );
		$this->assertStringContainsString( '2 sources moved', self::submit( $move, 'anh_nd_move_sources', array( 'country' => 'AT' ) + $target )['message'] );
		$this->assertSame( array( $ids['b'], $ids['c'] ), Feeds::sources_of( $this->local ) );

		SourceNewsrooms::handle_bulk( '', 'anh_nd_move_' . $this->local, array( $ids['a'] ) );
		$this->assertSame( array(), Feeds::sources_of( $this->general ) );
	}

	public function test_the_edit_box_keeps_a_new_source_without_newsroom_a_draft(): void {
		self::admin();
		self::create( 'https://a.example/feed', $this->general );
		add_action( 'save_post_anh_source', array( SourcesAdmin::class, 'save' ), 10, 2 );
		$save = static function ( array $fields ): int {
			$id    = self::factory()->post->create(
				array(
					'post_type'   => 'anh_source',
					'post_status' => 'draft',
				)
			);
			$_POST = $fields + array( 'anh_nd_source_nonce' => wp_create_nonce( 'anh_nd_source_' . $id ) );
			wp_publish_post( $id );
			$_POST = array();
			return $id;
		};
		$this->assertSame( 'draft', get_post_status( $save( array( 'anh_nd_feed_url' => 'https://b.example/feed' ) ) ) );
		$taken = array(
			'anh_nd_feed_url'      => 'http://a.example/feed/',
			SourceNewsrooms::FIELD => (string) $this->local,
		);
		$this->assertSame( 'draft', get_post_status( $save( $taken ) ) );
		$this->assertStringContainsString( '"General"', get_transient( 'anh_nd_source_notice_' . get_current_user_id() ) );
		$id = $save( array( 'anh_nd_feed_url' => 'https://b.example/feed' ) + $taken );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( $this->local, Feeds::newsroom_of( $id ) );
		$this->assertSame( 'https://b.example/feed', get_post_meta( $id, Feeds::URL_META, true ) );
	}

	public function test_rest_needs_a_newsroom_and_refuses_taken_addresses(): void {
		// The test suite of WordPress 6.5 drops all registered meta fields after each test.
		SourcePostType::register();
		self::admin();
		$send = static function ( array $body, int $id = 0 ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/wp/v2/anh_source' . ( $id ? '/' . $id : '' ) );
			$request->set_body_params( $body );
			return rest_do_request( $request );
		};
		$body = static fn( string $url, int $newsroom = 0 ): array => array(
			'title'  => 'Rest',
			'status' => 'publish',
			'meta'   => array( 'anh_nd_feed_url' => $url ),
		) + ( $newsroom ? array( 'newsroom' => $newsroom ) : array() );

		$this->assertSame( 400, $send( $body( 'https://a.example/feed' ) )->get_status() );
		$created = $send( $body( 'https://a.example/feed', $this->local ) );
		$this->assertSame( 201, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$id = $created->get_data()['id'];
		$this->assertSame( $this->local, $created->get_data()['newsroom'] );
		$this->assertSame( $this->local, Feeds::owner( 'https://a.example/feed' )['newsroom_id'] );
		$this->assertSame( 409, $send( $body( 'http://www.a.example/feed', $this->general ) )->get_status() );
		$this->assertSame( 1, self::count_sources() );
		$this->assertSame( 200, $send( array( 'newsroom' => $this->general ), $id )->get_status() );
		$this->assertSame( $this->general, Feeds::newsroom_of( $id ) );
	}

	public function test_existing_sources_go_to_the_default_newsroom_once(): void {
		global $wpdb;
		$ids = array();
		remove_filter( 'add_post_metadata', array( Feeds::class, 'guard' ) );
		remove_filter( 'update_post_metadata', array( Feeds::class, 'guard' ) );
		foreach ( array( 'https://a.example/feed', 'http://a.example/feed/', 'https://b.example/feed' ) as $url ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_type'  => 'anh_source',
					'meta_input' => array(
						Feeds::URL_META => $url,
						'anh_nd_active' => true,
					),
				)
			);
		}
		add_filter( 'add_post_metadata', array( Feeds::class, 'guard' ), 10, 4 );
		add_filter( 'update_post_metadata', array( Feeds::class, 'guard' ), 10, 4 );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'feeds' ) ) ) );

		delete_option( Feeds::BACKFILL );
		Feeds::assign_existing();
		$this->assertSame( $ids, Feeds::sources_of( $this->general ) );
		$this->assertSame( $ids[0], Feeds::owner( 'https://a.example/feed' )['source_id'] );
		$this->assertTrue( (bool) get_post_meta( $ids[0], 'anh_nd_active', true ) );
		$this->assertFalse( (bool) get_post_meta( $ids[1], 'anh_nd_active', true ) );
		$this->assertStringContainsString( '"General"', get_post_meta( $ids[1], 'anh_nd_last_error', true ) );
		$this->assertSame( '1', get_option( Feeds::BACKFILL ) );
	}

	public function test_deleting_a_newsroom_hands_its_sources_to_the_default_newsroom(): void {
		$chief  = self::chief( $this->general, $this->local );
		$source = self::create( 'https://a.example/feed', $this->local );
		$_GET   = array( 'newsroom' => (string) $this->local );
		ob_start();
		NewsroomPages::render();
		$html = ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( 'its 1 source goes to &quot;General&quot;', $html );

		$this->assertWPError( NewsroomActions::delete_newsroom( $chief, $this->local, false ) );
		$this->assertSame( 'anh_forbidden', NewsroomActions::delete_newsroom( self::chief( $this->general ), $this->local, true )->get_error_code() );
		$this->assertWPError( NewsroomActions::delete_newsroom( $chief, $this->general, true ) );
		$this->assertFalse( Repository::delete_newsroom( $this->general ) );
		$this->assertSame( $this->local, Feeds::newsroom_of( $source ) );

		$this->assertSame( $this->local, NewsroomActions::delete_newsroom( $chief, $this->local, true ) );
		$this->assertNull( get_post( $this->local ) );
		$this->assertSame( $this->general, Feeds::newsroom_of( $source ) );
		$this->assertSame( 'deleted', Log::of( 'newsroom', $this->local )[0]['action'] );
	}

	public function test_a_newsroom_with_shows_is_not_deleted(): void {
		ShowPostType::register_post_type();
		$show = Template::save(
			array(
				'title'       => 'Evening',
				'newsroom_id' => $this->local,
				'format'      => 'main',
			)
		);
		$this->assertSame( array( $show ), Repository::shows( $this->local ) );
		$this->assertWPError( NewsroomActions::delete_newsroom( self::admin(), $this->local, true ) );
		$this->assertNotNull( Repository::find( $this->local ) );
	}
}

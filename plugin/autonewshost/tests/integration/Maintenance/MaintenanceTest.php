<?php
/**
 * Cleanup, withdrawal, export, import and uninstall inside a real WordPress.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- test files.

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Episode\Module as EpisodeModule;
use Autonewshost\Episode\PostType as EpisodePostType;
use Autonewshost\Episode\Record;
use Autonewshost\Maintenance\Cleanup;
use Autonewshost\Maintenance\Export;
use Autonewshost\Maintenance\Import;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Maintenance\Module;
use Autonewshost\Maintenance\Retention;
use Autonewshost\Maintenance\Uninstall;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Data\Schema as NewsdeskSchema;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Publish\Feed\Retention as Archive;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Grants;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Schedule\Triggers;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\PostType as StudioType;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Style\Store as Style;
use Autonewshost\Usage\Budget;

/**
 * Maintenance component.
 */
class MaintenanceTest extends WP_UnitTestCase {

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		Schedules::register_post_type();
		StudioType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		// Tests of single parts may run without the boot of the plugin.
		EpisodeModule::register();
		Module::register();
	}

	public function tear_down(): void {
		// The next test registers its own routes.
		$GLOBALS['wp_rest_server'] = null;
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => array( 'inherit', 'private' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function file( int $episode_id, string $name, int $age_days = 0 ): int {
		$upload = wp_upload_bits( $name, null, 'data' );
		$date   = gmdate( 'Y-m-d H:i:s', time() - $age_days * DAY_IN_SECONDS );
		$id     = wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_mime_type' => str_ends_with( $name, '.vtt' ) ? 'text/vtt' : 'audio/mpeg',
				'post_status'    => 'inherit',
				'post_date'      => $date,
				'post_date_gmt'  => $date,
			),
			$upload['file']
		);
		update_post_meta( $id, '_anh_episode_id', $episode_id );
		return $id;
	}

	/**
	 * A published episode with audio and subtitles.
	 *
	 * @return array{episode:int,post:int,audio:int,subtitles:int}
	 */
	private function published( int $age_days = 0 ): array {
		$episode = Episodes::create( 1 );
		Episodes::set_script( $episode, 'hash' );
		Episodes::approve( $episode, 'hash', Log::VIRTUAL, 1, true );
		$audio     = $this->file( $episode, "episode-$episode.mp3", $age_days );
		$subtitles = $this->file( $episode, "episode-$episode.vtt", $age_days );
		$record    = array(
			'episode_id'    => $episode,
			'script_hash'   => 'hash',
			'auto_approved' => true,
			'language'      => 'de',
			'media'         => array(
				'attachment_id' => $audio,
				'subtitles_id'  => $subtitles,
				'mime'          => 'audio/mpeg',
			),
			'stories'       => array(),
			'transcript'    => 'Text',
		);
		$date      = gmdate( 'Y-m-d H:i:s', time() - $age_days * DAY_IN_SECONDS );
		$post      = wp_insert_post(
			array(
				'post_type'     => EpisodePostType::NAME,
				'post_status'   => 'draft',
				'post_title'    => 'Episode',
				'post_date'     => $date,
				'post_date_gmt' => $date,
			)
		);
		update_post_meta( $post, EpisodePostType::RECORD, $record );
		foreach ( Record::disclosure( $record )['metadata'] as $name => $value ) {
			update_post_meta( $post, $name, $value );
		}
		Episodes::update( $episode, array( 'post_id' => $post ) );
		$this->set_status( $post, 'publish' );
		$this->assertSame( 'publish', get_post_status( $post ) );
		return compact( 'episode', 'post', 'audio', 'subtitles' );
	}

	private function set_status( int $post, string $status ): void {
		wp_update_post(
			array(
				'ID'          => $post,
				'post_status' => $status,
			)
		);
	}

	public function test_a_withdrawn_episode_loses_its_addresses_and_gets_them_back_only_when_published(): void {
		$e   = $this->published();
		$old = $this->file( $e['episode'], 'superseded.mp3' );
		$url = wp_get_attachment_url( $e['audio'] );

		$this->set_status( $e['post'], 'draft' );
		foreach ( array( $e['audio'], $e['subtitles'], $old ) as $file ) {
			$this->assertSame( 'private', get_post_status( $file ) );
			$this->assertStringContainsString( 'anh-withdrawn-', wp_get_attachment_url( $file ) );
			$this->assertFileExists( get_attached_file( $file ) );
		}
		$this->assertFileDoesNotExist( str_replace( wp_get_upload_dir()['baseurl'], wp_get_upload_dir()['basedir'], $url ) );
		$listed = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media' ) )->get_data();
		$this->assertNotContains( $e['audio'], array_column( $listed, 'id' ) );
		$single = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $e['audio'] ) );
		$this->assertSame( 401, $single->get_status() );

		$this->set_status( $e['post'], 'publish' );
		$this->assertSame( 'inherit', get_post_field( 'post_status', $e['audio'] ) );
		$this->assertSame( 'inherit', get_post_field( 'post_status', $e['subtitles'] ) );
		$this->assertSame( 'private', get_post_status( $old ), 'Superseded files stay hidden.' );
	}

	public function test_trash_and_deletion_hide_the_files_too(): void {
		$trashed = $this->published();
		wp_trash_post( $trashed['post'] );
		$this->assertSame( 'private', get_post_status( $trashed['audio'] ) );
		$deleted = $this->published();
		wp_delete_post( $deleted['post'], true );
		$this->assertSame( 'private', get_post_status( $deleted['audio'] ) );
		$this->assertStringContainsString( 'anh-withdrawn-', get_attached_file( $deleted['audio'] ) );
	}

	public function test_cleanup_removes_only_what_has_expired(): void {
		global $wpdb;
		$jobs = Schema::table( 'jobs' );
		$old  = Jobs::enqueue( 'test' );
		$new  = Jobs::enqueue( 'test' );
		$open = Jobs::enqueue( 'test' );
		Jobs::cancel( $old );
		Jobs::cancel( $new );
		$wpdb->query( "UPDATE {$jobs} SET finished_at = 1 WHERE id = {$old}" );
		Log::add( 'test', 1, 'old', Log::VIRTUAL );
		$wpdb->query( 'UPDATE ' . Schema::table( 'log' ) . " SET created_at = 1 WHERE action = 'old'" );
		Log::add( 'test', 1, 'new', Log::VIRTUAL );
		Usage::add( 'ai' );
		$wpdb->query( 'UPDATE ' . Schema::table( 'usage' ) . ' SET created_at = 1' );
		Usage::add( 'ai' );
		$e      = $this->published( 100 );
		$stale  = $this->file( $e['episode'], 'stale.mp3', 100 );
		$recent = $this->file( $e['episode'], 'recent.mp3', 1 );
		$other  = self::factory()->attachment->create( array( 'post_date' => '2000-01-01 00:00:00' ) );

		$result = Cleanup::run();
		$this->assertSame( array( 'jobs' => 1, 'log' => 1, 'usage' => 1, 'media' => 0 ), $result ); // phpcs:ignore WordPress.Arrays
		$this->assertNull( Jobs::get( $old ) );
		$this->assertNotNull( Jobs::get( $new ) );
		$this->assertNotNull( Jobs::get( $open ) );
		$this->assertNotNull( get_post( $stale ), 'Media are kept for ever by default.' );

		Retention::save( array( 'unused_media_days' => 30 ) );
		$this->assertSame( 1, Cleanup::run()['media'] );
		$this->assertNull( get_post( $stale ) );
		foreach ( array( $recent, $other, $e['audio'], $e['subtitles'] ) as $kept ) {
			$this->assertNotNull( get_post( $kept ) );
		}
		$this->assertSame( 'publish', get_post_status( $e['post'] ) );
	}

	public function test_media_of_published_episodes_expire_with_the_archive_retention(): void {
		$old = $this->published( 100 );
		$new = $this->published( 10 );
		Archive::save( 30 );
		Cleanup::run();
		$this->assertNotNull( get_post( $old['audio'] ), 'Leaving the archive alone deletes nothing.' );
		Retention::save( array( 'delete_archived_media' => 1 ) );
		Cleanup::run();
		$this->assertNull( get_post( $old['audio'] ) );
		$this->assertNull( get_post( $old['subtitles'] ) );
		$this->assertSame( 'draft', get_post_status( $old['post'] ) );
		$this->assertNotNull( get_post( $new['audio'] ) );
		$this->assertSame( 'publish', get_post_status( $new['post'] ) );
	}

	private function configuration(): void {
		$schedule = Schedules::save(
			array(
				'title'   => 'Daily',
				'enabled' => true,
				'times'   => array( '07:00' ),
			)
		);
		$show     = Template::save(
			array(
				'title'       => 'Morning',
				'newsroom_id' => $this->newsroom,
				'schedule_id' => $schedule,
			)
		);
		Policy::save_show( $show, array( 'max_per_day' => 3 ) );
		Budget::save( $show, '2', '40' );
		$room = Repository::save_newsroom(
			array(
				'name'     => 'Sport',
				'ressorts' => array( 'sport' ),
			)
		);
		ServiceAccount::ensure( $room );
		Repository::save_staff(
			array(
				'newsroom_id' => $room,
				'name'        => 'Alex',
				'role'        => 'presenter',
				'voice'       => 'de-1',
				'active'      => false,
			)
		);
		wp_update_post(
			array(
				'ID'          => $room,
				'post_status' => 'draft',
			)
		);
	}

	public function test_export_holds_no_secrets(): void {
		$this->configuration();
		update_option( Triggers::KEY_OPTION, 'SECRET-TICK-KEY' );
		update_option( 'anh_telegram', array( 'token' => 'SECRET-BOT-TOKEN' ) );
		update_option( 'anh_settings', array( 'bot_token' => 'SECRET-SETTING' ) );
		update_post_meta( $this->newsroom, '_anh_secret', 'SECRET-META' );
		$json = wp_json_encode( Export::data() );
		$this->assertStringNotContainsString( 'SECRET', $json );
		$this->assertStringNotContainsString( 'user_pass', $json );
		$this->assertStringNotContainsString( 'autonewshost.invalid', $json );
		$this->assertStringContainsString( '"Morning"', $json );
	}

	public function test_import_applies_the_counter_research_after_the_team(): void {
		$team = null;
		$seen = static function ( $meta_id, $post_id, $key ) use ( &$team ): void {
			if ( ResearchSettings::META === $key ) {
				$team = count( Repository::staff( (int) $post_id, null, false ) );
			}
		};
		add_action( 'added_post_meta', $seen, 10, 3 );
		add_action( 'updated_post_meta', $seen, 10, 3 );
		$file = array(
			'format'    => Export::FORMAT,
			'version'   => Export::VERSION,
			'newsrooms' => array(
				array(
					'ref'      => 1,
					'name'     => 'Recherche',
					'research' => array( 'daily_cost' => '1' ),
					'staff'    => array(
						array(
							'name' => 'Rita',
							'role' => 'presenter',
						),
					),
				),
			),
		);
		$this->assertIsArray( Import::from_json( (string) wp_json_encode( $file ) ) );
		$this->assertSame( 1, $team );
	}

	public function test_import_restores_and_does_not_duplicate(): void {
		$this->configuration();
		Retention::save( array( 'log_days' => 90 ) );
		Archive::save( 60 );
		$file = wp_json_encode( Export::data() );
		foreach ( get_posts( array( 'post_type' => array( 'anh_show', 'anh_schedule', 'anh_staff', 'anh_newsroom' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_post( $id, true );
		}
		delete_option( Retention::OPTION );
		delete_option( Archive::OPTION );

		$first  = Import::from_json( $file );
		$second = Import::from_json( $file );
		$this->assertIsArray( $first );
		$this->assertSame( $first, $second );
		$this->assertSame( 2, $first['newsrooms'] );
		$this->assertSame( 90, Retention::all()['log_days'] );
		$shows = get_posts( array( 'post_type' => 'anh_show', 'fields' => 'ids' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertCount( 1, $shows );
		$show = Template::get( $shows[0] );
		$this->assertSame( 'Daily', get_the_title( $show['schedule_id'] ) );
		$this->assertSame( 3, Policy::show( $shows[0] )['max_per_day'] );
		$this->assertSame( 40.0, Budget::monthly( $shows[0] ) );
		$this->assertSame( 2.0, (float) Policy::show( $shows[0] )['max_cost_usd'] );
		$this->assertSame( 60, Archive::days() );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'anh_schedule', 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.Arrays
		$sport = get_posts( array( 'post_type' => 'anh_newsroom', 'title' => 'Sport', 'post_status' => 'any' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertCount( 1, $sport );
		$this->assertSame( 'draft', $sport[0]->post_status );
		$staff = Repository::staff( $sport[0]->ID, null, false );
		$this->assertCount( 1, $staff );
		$this->assertFalse( $staff[0]->active );
		$this->assertSame( 'de-1', $staff[0]->voice );
	}

	public function test_roles_of_people_travel_only_with_an_administrator(): void {
		$create = static fn( string $email ): int => self::factory()->user->create( array( 'user_email' => $email ) );
		$ada    = $create( 'ada@example.org' );
		$bob    = $create( 'bob@example.org' );
		$idle   = $create( 'idle@example.org' );
		$room   = Repository::save_newsroom( array( 'name' => 'Sport' ) );
		Assignments::set( $ada, $this->newsroom, array( 'editor_in_chief', 'operator' ) );
		Assignments::set( $ada, $room, array( 'observer' ) );
		Assignments::set( $bob, $room, array( 'approver' ) );
		Assignments::set( $idle, $room, array() );
		Grants::delegate( $room, true );
		$before = array( Assignments::get( $ada ), Assignments::get( $bob ) );

		// Operations may change settings, but gets no addresses and gives no rights.
		$operator = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Assignments::set( $operator, $room, array( 'operator' ) );
		wp_set_current_user( $operator );
		$this->assertStringNotContainsString( '@example.org', (string) wp_json_encode( Export::data() ) );
		Assignments::remove( $operator, $room );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$file = Export::data();
		$json = (string) wp_json_encode( $file );
		$this->assertStringNotContainsString( 'idle@example.org', $json );
		$this->assertStringNotContainsString( 'delegated', $json, 'The permission for editors-in-chief stays here.' );

		foreach ( array( $ada, $bob ) as $user ) {
			Assignments::remove( $user, $this->newsroom );
			Assignments::remove( $user, $room );
		}
		wp_set_current_user( $operator );
		$done = Import::from_json( $json, true );
		$this->assertSame( array( 0, 3 ), array( $done['people'], $done['people_left_out'] ) );
		wp_set_current_user( $admin );
		$done = Import::from_json( $json );
		$this->assertSame( array( 0, 3 ), array( $done['people'], $done['people_left_out'] ), 'Only on request.' );
		$this->assertSame( array( array(), array() ), array( Assignments::get( $ada ), Assignments::get( $bob ) ) );

		$done = Import::from_json( $json, true );
		$this->assertSame( array( 3, 0, 0 ), array( $done['people'], $done['people_unknown'], $done['people_left_out'] ) );
		$this->assertEquals( $before, array( Assignments::get( $ada ), Assignments::get( $bob ) ) );
		$this->assertSame( array_column( $file['newsrooms'], 'people', 'name' ), array_column( Export::data()['newsrooms'], 'people', 'name' ), 'There and back is the same.' );

		// Unknown addresses create nobody; unknown roles and nonsense do nothing.
		$users = count_users()['total_users'];
		foreach ( array_keys( $file['newsrooms'] ) as $index ) {
			$file['newsrooms'][ $index ]['people'] = array(
				array(
					'email' => 'New@example.org',
					'roles' => array( 'editor' ),
				),
				array(
					'email' => 'bob@example.org',
					'roles' => array( 'administrator', array( 'editor' ) ),
				),
				array( 'email' => array( 'ada@example.org' ) ),
				'ada@example.org',
			);
		}
		unset( $file['newsrooms'][0]['people'][2], $file['newsrooms'][1]['people'][2] );
		$done = Import::from_json( (string) wp_json_encode( $file ), true );
		$this->assertSame( array( 0, 1 ), array( $done['people'], $done['people_unknown'] ) );
		$this->assertSame( $users, count_users()['total_users'] );
		$this->assertEquals( $before, array( Assignments::get( $ada ), Assignments::get( $bob ) ) );

		$file['newsrooms'] = array_map( static fn( array $entry ): array => array_diff_key( $entry, array( 'people' => 0 ) ), $file['newsrooms'] );
		$done              = Import::from_json( (string) wp_json_encode( $file ), true );
		$this->assertSame( array( 0, 0, 0 ), array( $done['people'], $done['people_unknown'], $done['people_left_out'] ), 'Files of version 1.3.' );
	}

	public function test_style_and_way_of_speaking_travel_with_new_files_and_old_ones_change_nothing(): void {
		$this->configuration();
		$room  = get_posts( array( 'post_type' => 'anh_newsroom', 'title' => 'Sport', 'post_status' => 'any' ) )[0]->ID; // phpcs:ignore WordPress.Arrays
		$alex  = Repository::staff( $room, null, false )[0]->id;
		$style = array(
			'station_name'   => 'Radio Sport',
			'tone'           => 'lively',
			'greeting'       => 'Hi',
			'sign_off'       => 'Bye',
			'audience'       => 'Fans',
			'region'         => 'Graz',
			'topics_first'   => "Football\nTennis",
			'topics_never'   => 'Lotto',
			'knowledge'      => 'much',
			'tone_confirmed' => '1',
		);
		wp_publish_post( $room );
		Repository::save_newsroom( array( 'id' => $room, 'style' => $style ) ); // phpcs:ignore WordPress.Arrays
		Presenters::save_speaking_style( $alex, 'short sentences' );
		Repository::save_motion_prompt( $alex, 'Calm smile' );
		$file = Export::data();

		// A file from version 1.1 has neither the marker nor the new fields.
		$old = $file;
		foreach ( $old['newsrooms'] as $i => $entry ) {
			$old['newsrooms'][ $i ]['style'] = array_intersect_key( $entry['style'], array_flip( array( 'station_name', 'tone', 'greeting', 'sign_off' ) ) );
			foreach ( array_keys( $entry['staff'] ) as $j ) {
				unset( $old['newsrooms'][ $i ]['staff'][ $j ]['speaking_style'], $old['newsrooms'][ $i ]['staff'][ $j ]['motion_prompt'] );
			}
		}
		$this->assertIsArray( Import::from_json( wp_json_encode( $old ) ) );
		$this->assertSame( $style, Repository::find( $room )->style, 'The same tone stays confirmed.' );
		$this->assertSame( array( 'short sentences', 'Calm smile' ), array( Presenters::speaking_style( $alex ), Repository::motion_prompt( $alex ) ) );

		wp_delete_post( $alex, true );
		wp_delete_post( $room, true );
		$this->assertIsArray( Import::from_json( wp_json_encode( $old ) ) );
		$room = get_posts( array( 'post_type' => 'anh_newsroom', 'title' => 'Sport' ) )[0]->ID; // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 'lively', '' ), array( Repository::find( $room )->style['tone'], Repository::find( $room )->style['tone_confirmed'] ) );
		$this->assertSame( '', Presenters::speaking_style( Repository::staff( $room, null, false )[0]->id ) );

		$this->assertIsArray( Import::from_json( wp_json_encode( $file ) ) );
		$this->assertSame( $style, Repository::find( $room )->style );
		$alex = Repository::staff( $room, null, false )[0]->id;
		$this->assertSame( array( 'short sentences', 'Calm smile' ), array( Presenters::speaking_style( $alex ), Repository::motion_prompt( $alex ) ) );
	}

	public function test_visual_styles_travel_and_files_of_version_1_3_change_none(): void {
		$this->configuration();
		$show  = get_posts( array( 'post_type' => 'anh_show', 'post_status' => 'any', 'fields' => 'ids' ) )[0]; // phpcs:ignore WordPress.Arrays
		$room  = get_posts( array( 'post_type' => 'anh_newsroom', 'title' => 'Sport', 'post_status' => 'any' ) )[0]->ID; // phpcs:ignore WordPress.Arrays
		$alex  = Repository::staff( $room, null, false )[0]->id;
		$own   = array(
			'style'      => 'own',
			'style_text' => 'Paper "cut" \\ glue',
		);
		$wood  = array(
			'style'      => 'wooden-figure',
			'style_text' => '',
		);
		$looks = static fn(): array => array( array_intersect_key( Template::get( $show ), $own ), Presenters::style( $alex ) );
		Template::save( $own + Template::get( $show ), $show );
		Presenters::save_style( $alex, 'wooden-figure' );
		$file = Export::data();

		$old = $file;
		foreach ( array_keys( $old['shows'] ) as $i ) {
			unset( $old['shows'][ $i ]['style'], $old['shows'][ $i ]['style_text'] );
		}
		foreach ( $old['newsrooms'] as $i => $entry ) {
			foreach ( array_keys( $entry['staff'] ) as $j ) {
				unset( $old['newsrooms'][ $i ]['staff'][ $j ]['style'], $old['newsrooms'][ $i ]['staff'][ $j ]['style_text'] );
			}
		}
		$this->assertIsArray( Import::from_json( wp_json_encode( $old ) ) );
		$this->assertSame( array( $own, $wood ), $looks() );

		Template::save( array( 'style' => 'cinema' ) + Template::get( $show ), $show );
		Presenters::save_style( $alex, '' );
		$this->assertIsArray( Import::from_json( wp_json_encode( $file ) ) );
		$this->assertSame( array( $own, $wood ), $looks() );

		$none = array_fill_keys( array_keys( $own ), '' );
		foreach ( array( $show, $alex ) as $id ) {
			wp_delete_post( $id, true );
		}
		$this->assertIsArray( Import::from_json( wp_json_encode( $old ) ) );
		$show = get_posts( array( 'post_type' => 'anh_show', 'post_status' => 'any', 'fields' => 'ids' ) )[0]; // phpcs:ignore WordPress.Arrays
		$alex = Repository::staff( $room, null, false )[0]->id;
		$this->assertSame( array( $none, $none ), array( array_intersect_key( Template::get( $show ), $own ), Presenters::style( $alex ) ) );
	}

	public function test_station_style_and_studios_travel_without_their_files(): void {
		$this->configuration();
		$picture = $this->file( 0, 'scene.png' );
		wp_update_post(
			array(
				'ID'             => $picture,
				'post_mime_type' => 'image/png',
			)
		);
		$scene  = array(
			'id'     => $picture,
			'source' => 'own',
			'rights' => 'all',
			'prompt' => 'Desk from the front',
		);
		$studio = Studios::save(
			array(
				'title'        => 'Blue',
				'accent_color' => '#ff0000',
				'environment'  => 'Glass wall',
				'style_text'   => 'Calm light',
				'logo_mode'    => 'own',
				'media'        => array( 'logo' => $scene ),
				'scenes'       => array( 'desk' => $scene ),
			)
		);
		$show   = (int) array_key_first( Studios::shows() );
		Studios::assign( $show, $studio );
		Style::publish(
			array(
				'name'   => 'ANH',
				'colors' => array( '#111111', '#222222' ),
				'logo'   => $picture,
				'images' => array( $picture ),
			)
		);
		$file = Export::data();
		$this->assertArrayNotHasKey( 'logo', $file['station_style'] );
		$this->assertArrayNotHasKey( 'images', $file['station_style'], 'Pictures of another website mean nothing here.' );
		$this->assertSame( array( 'desk' => array( 'prompt' => 'Desk from the front' ) ), $file['studios'][0]['scenes'] );
		$this->assertStringNotContainsString( 'scene.png', (string) wp_json_encode( $file ) );

		// Here: other values, the same files, and a draft.
		Studios::save( array( 'environment' => 'Brick wall' ) + Studios::get( $studio ), $studio );
		Style::publish(
			array(
				'name' => 'Other',
				'logo' => $picture,
			)
		);
		Style::save_draft( array( 'name' => 'Draft' ) );
		$done = Import::from_json( (string) wp_json_encode( $file ) );
		$this->assertSame( array( 1, true ), array( $done['studios'], $done['style'] ) );
		$this->assertSame( array( 'ANH', $picture, array() ), array( Style::active()['name'], Style::active()['logo'], Style::active()['images'] ) );
		$this->assertSame( 'Draft', Style::draft()['name'] );
		$this->assertCount( 1, Studios::all() );
		$stored = Studios::get( $studio );
		$this->assertSame( array( 'Glass wall', $scene, 'own' ), array( $stored['environment'], $stored['scenes']['desk'], $stored['logo_mode'] ) );

		// A new website has none of them.
		wp_delete_post( $studio, true );
		delete_option( Style::OPTION );
		$this->assertIsArray( Import::from_json( (string) wp_json_encode( $file ) ) );
		$new = array_values( Studios::all() )[0];
		$this->assertSame( array( 0, 'Desk from the front', 'plugin', '#ff0000', 'Calm light' ), array( $new['scenes']['desk']['id'], $new['scenes']['desk']['prompt'], $new['logo_mode'], $new['accent_color'], $new['style_text'] ) );
		$this->assertSame( $new['id'], Template::get( $show )['studio_id'] );
		$this->assertSame( array( '#111111', '#222222' ), Style::active()['colors'] );

		// A file of version 1.1 has none of these keys.
		$old = array_diff_key(
			$file,
			array(
				'station_style' => 1,
				'studios'       => 1,
			)
		);
		foreach ( array_keys( $old['shows'] ) as $i ) {
			unset( $old['shows'][ $i ]['studio'] );
		}
		$done = Import::from_json( (string) wp_json_encode( $old ) );
		$this->assertSame( array( 0, false ), array( $done['studios'], $done['style'] ) );
		$this->assertSame( $new['id'], Template::get( $show )['studio_id'] );
		$this->assertSame( 'ANH', Style::active()['name'] );

		// Mistakes are found before anything is written.
		$file['station_style']['colors']    = array( 'red' );
		$file['studios'][0]['accent_color'] = 'blue';
		$file['studios'][0]['environment']  = 'Never';
		$this->assertWPError( Import::from_json( (string) wp_json_encode( $file ) ) );
		$this->assertSame( 'Glass wall', Studios::get( $new['id'] )['environment'] );
	}

	public function test_export_and_import_cover_the_newsdesk_without_keys(): void {
		NewsdeskSchema::install();
		$room = Repository::save_newsroom( array( 'name' => 'Sport' ) );
		ServiceAccount::ensure( $room );
		$entry = static fn( string $url, string $title ): array => array(
			'feed_url' => $url,
			'title'    => $title,
			'folders'  => array( 'News > Region' ),
			'settings' => array( 'filter_rules' => "-Quiz\n+C:\\path" ),
		);
		$this->assertSame( 'created', Exporter::apply( $entry( 'https://one.example.org/feed', 'One & Co' ), $room, false ) );
		$this->assertSame( 'created', Exporter::apply( $entry( 'https://two.example.org/feed?token=SECRET-FEED', 'Two' ), $this->newsroom, false ) );
		$folder = get_term_by( 'name', 'Region', 'anh_folder' );
		update_term_meta( $folder->term_id, 'anh_nd_folder_rules', '-Sport' );
		$topic = self::factory()->term->create(
			array(
				'taxonomy'    => 'anh_focus',
				'name'        => 'Bridge',
				'description' => 'All <strong>about</strong> it',
			)
		);
		update_term_meta( $topic, 'anh_nd_rules', 'bridge' );
		update_term_meta( $topic, 'anh_nd_status', 'closed' );
		update_option( 'anh_nd_interval_minutes', 45 );
		update_option( 'anh_nd_publish_mode', 'draft' );
		update_option( 'anh_nd_cron_key', 'SECRET-CRON' );
		update_option( 'anh_nd_post_author', 77 );
		Connections::save( new Connection( '', 'anthropic', 'AI', true, array( 'check' ), array( 'api_key' => 'SECRET-AI' ) ) );

		$file = (string) wp_json_encode( Export::data() );
		$this->assertStringNotContainsString( 'SECRET', $file );
		$this->assertStringNotContainsString( 'fcv1:', $file );
		$this->assertArrayNotHasKey( 'anh_nd_post_author', json_decode( $file, true )['newsdesk']['settings'] );

		// On the same website nothing is doubled.
		$count = Import::from_json( $file )['newsdesk'];
		$this->assertSame( 1, $count['sources'], 'The source with access data is left alone.' );
		$this->assertCount( 2, Exporter::collect() );

		// On an empty one everything comes back.
		foreach ( get_posts( array( 'post_type' => array( 'anh_source', 'anh_newsroom' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_post( $id, true );
		}
		wp_delete_term( $topic, 'anh_focus' );
		wp_delete_term( $folder->term_id, 'anh_folder' );
		delete_option( 'anh_nd_interval_minutes' );
		$first  = Import::from_json( $file )['newsdesk'];
		$second = Import::from_json( $file )['newsdesk'];
		$this->assertSame( 2, $first['sources'] );
		$this->assertSame( 1, $first['topics'] );
		$this->assertSame( 1, $second['sources'] );
		$one = Feeds::owner( 'https://one.example.org/feed' );
		$two = Feeds::owner( 'https://two.example.org/feed' );
		$this->assertSame( 'Sport', Feeds::name( $one['newsroom_id'] ) );
		$this->assertSame( 'One & Co', wp_specialchars_decode( get_post_field( 'post_title', $one['source_id'], 'raw' ) ) );
		$this->assertTrue( (bool) get_post_meta( $one['source_id'], 'anh_nd_active', true ) );
		$this->assertFalse( (bool) get_post_meta( $two['source_id'], 'anh_nd_active', true ), 'It cannot be read without its key.' );
		$this->assertSame( '-Sport', get_term_meta( get_term_by( 'name', 'Region', 'anh_folder' )->term_id, 'anh_nd_folder_rules', true ) );
		$bridge = get_term_by( 'slug', 'bridge', 'anh_focus' );
		$this->assertSame( 'All <strong>about</strong> it', $bridge->description );
		$this->assertSame( 'closed', get_term_meta( $bridge->term_id, 'anh_nd_status', true ) );
		$this->assertSame( 45, (int) get_option( 'anh_nd_interval_minutes' ) );
	}

	public function test_import_checks_version_and_content_before_writing(): void {
		$this->configuration();
		$data = Export::data();
		foreach ( array( 'no json', '{}', wp_json_encode( array( 'version' => 2 ) + $data ) ) as $bad ) {
			$this->assertWPError( Import::from_json( $bad ) );
		}
		$data['newsrooms'][0]['name'] = 'Renamed';
		$data['shows'][0]['format']   = 'unknown';
		$result                       = Import::from_json( wp_json_encode( $data ) );
		$this->assertWPError( $result );
		$this->assertCount( 0, get_posts( array( 'post_type' => 'anh_newsroom', 'title' => 'Renamed', 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays
	}

	public function test_uninstall_removes_shows_episodes_and_own_data_only(): void {
		$this->configuration();
		$e     = $this->published();
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$image = self::factory()->attachment->create();
		$user  = self::factory()->user->create();
		update_user_meta( $user, 'anh_newsrooms', array( $this->newsroom ) );
		Autonewshost\Roles\Assignments::convert( $user );
		$this->assertTrue( metadata_exists( 'user', $user, Autonewshost\Roles\Assignments::key() ) );
		update_option( Triggers::KEY_OPTION, 'key' );
		set_transient( 'anh_test', 1, 60 );
		set_site_transient( 'anh_latest_release', array( 'version' => '9.9' ), 60 );
		set_site_transient( 'anh_update_check_last', time(), 60 );
		// With WP-CLI the plugin is still loaded: while a person is deleted, the shelf at fal marks them as due again.
		$mark = static function ( $id ): void {
			add_metadata( 'post', (int) $id, '_anh_fal_shelf_due', '1-x' );
		};
		add_action( 'deleted_post', $mark );
		update_post_meta( $image, '_anh_fal_address', array( 'url' => 'x' ) );
		update_post_meta( $image, '_anh_fal', array( 'id' => 'x' ) );
		update_post_meta( $image, 'other_note', 'stays' );
		$account = ServiceAccount::find( $this->newsroom );
		$invited = Autonewshost\Einladung\Store::create( $this->newsroom, $user, 'invited@example.org', 'editor', '', 'de' );
		$this->assertSame( 'invited@example.org', get_post_meta( $invited, '_anh_invitation_email', true ) );

		Uninstall::run();
		wp_cache_flush();
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type LIKE 'anh\\_%'" ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_anh\\_invitation%'" ) );
		$this->assertNull( get_post( $e['audio'] ) );
		$this->assertNotNull( get_post( $page ) );
		$this->assertNotNull( get_post( $image ) );
		$this->assertNotFalse( get_userdata( $user ) );
		$this->assertFalse( get_userdata( $account ) );
		$this->assertSame( array(), get_user_meta( $user, 'anh_newsrooms', false ) );
		$this->assertFalse( metadata_exists( 'user', $user, Autonewshost\Roles\Assignments::key() ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE 'anh\\_%' OR option_name LIKE '\\_transient\\_anh\\_%')" ) );
		$this->assertFalse( wp_next_scheduled( Module::HOOK ) );
		$this->assertFalse( get_site_transient( 'anh_latest_release' ) );
		$this->assertFalse( get_site_transient( 'anh_update_check_last' ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_anh\\_fal%'" ) );
		$this->assertSame( 'stays', get_post_meta( $image, 'other_note', true ) );
	}
}

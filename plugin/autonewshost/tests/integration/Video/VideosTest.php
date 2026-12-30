<?php
/**
 * Own videos: storing, preview, approval, versions, deleting and uninstalling.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Data\Log;
use Autonewshost\Maintenance\Uninstall;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Video\Folder;
use Autonewshost\Video\Library;
use Autonewshost\Video\PostType;
use Autonewshost\Video\Stream;
use Autonewshost\Video\Subtitles;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/VideoFiles.php';

/**
 * Through the REST routes, as the workspace uses them.
 */
class VideosTest extends RestCase {

	use VideoFiles;

	private const SRT = "\xEF\xBB\xBF1\r\n00:00:00,100 --> 00:00:00,900\r\n<b>Hallo</b> &amp; <script>alert(1)</script>Welt\r\n\r\n2\r\n00:00:01,000 --> 00:00:09,000 X1:0\r\nZweite\r\nZeile\r\n";

	public function set_up(): void {
		parent::set_up();
		add_filter( 'anh_ffmpeg_path', '__return_empty_string' );
		$this->ids['video'] = $this->own_video( $this->ids['home'] );
	}

	private static function folder(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . Folder::NAME;
	}

	/**
	 * Names of the stored files.
	 *
	 * @return string[]
	 */
	private static function files(): array {
		return array_values( preg_grep( '/^[a-f0-9]{40}\./', (array) scandir( self::folder() ) ) );
	}

	private function chief(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	private function data(): array {
		return $this->call( 'GET', '/videos/{video}' )->get_data();
	}

	private function decide( string $decision = 'approved', ?string $seal = null ): WP_REST_Response {
		return $this->call(
			'POST',
			'/videos/{video}/freigabe',
			array(
				'decision' => $decision,
				'seal'     => $seal ?? $this->data()['versions'][0]['seal'],
				'note'     => 'Blurred',
			)
		);
	}

	private function usable( ?int $version = null ) {
		return Library::usable( $this->ids['video'], $this->ids['home'], $version );
	}

	/**
	 * Reports the video as used.
	 *
	 * @param int|null $version Version, null for the current one.
	 */
	private function in_use( ?int $version ): void {
		$video = $this->ids['video'];
		add_filter(
			'anh_video_uses',
			static fn( array $uses, int $id ): array => $id === $video ? array_merge(
				$uses,
				array(
					array(
						'type'    => null === $version ? 'show' : 'episode',
						'id'      => 77,
						'title'   => 'Evening news',
						'version' => $version,
					),
				)
			) : $uses,
			10,
			2
		);
	}

	public function test_the_original_is_kept_unchanged_outside_the_media_library(): void {
		$entry = Library::get( $this->ids['video'] )['versions'][1];
		$path  = self::folder() . '/' . $entry['file'];
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{40}\.mp4$/', $entry['file'] );
		$this->assertFileEquals( __DIR__ . '/files/sound.mp4', $path );
		$this->assertSame( hash_file( 'sha256', $path ), $entry['hash'] );
		$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( self::folder() . '/.htaccess' ) );
		$this->assertFileExists( self::folder() . '/index.php' );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertFalse( is_post_type_viewable( PostType::NAME ) );
	}

	public function test_no_answer_tells_where_the_file_lies(): void {
		$this->chief();
		$entry = Library::get( $this->ids['video'] )['versions'][1];
		foreach ( array( '/videos/{video}', '/videos?newsroom={home}' ) as $url ) {
			$json = (string) wp_json_encode( $this->call( 'GET', $url )->get_data(), JSON_UNESCAPED_SLASHES );
			$this->assertStringNotContainsString( $entry['file'], $json );
			$this->assertStringNotContainsString( Folder::NAME, $json );
		}
	}

	public function test_upload_needs_title_source_and_rights(): void {
		$this->chief();
		$body = array(
			'newsroom' => '{home}',
			'title'    => 'Tom & <b>Jerry</b>',
			'source'   => 'Camera',
			'rights'   => 'Own',
		);
		foreach ( array( 'title', 'source', 'rights' ) as $field ) {
			$this->assertSame( 400, $this->call( 'POST', '/videos', array( $field => ' ' ) + $body, array( 'file' => self::upload() ) )->get_status(), $field );
		}
		$this->assertCount( 1, self::files() );
		$response = $this->call( 'POST', '/videos', $body, array( 'file' => self::upload( 'silent.webm' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Tom & Jerry', $data['title'] );
		$this->assertSame( 'new', $data['versions'][0]['state'] );
		$this->assertSame( array( 'uploaded' ), array_column( $data['log'], 'action' ) );
		$this->assertCount( 2, $this->call( 'GET', '/videos?newsroom={home}' )->get_data()['videos'] );
	}

	public function test_a_refused_file_leaves_nothing_behind(): void {
		$this->chief();
		$body = array(
			'newsroom' => '{home}',
			'title'    => 'A',
			'source'   => 'B',
			'rights'   => 'C',
			'language' => 'de',
		);
		$sets = array(
			array( 'file' => self::upload_text( "#EXTM3U\nhttps://example.org/a.ts", 'film.mp4' ) ),
			array( 'file' => array( 'error' => UPLOAD_ERR_INI_SIZE, 'name' => 'a.mp4', 'tmp_name' => '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array(),
			array( 'file' => self::upload(), 'subtitles' => self::upload_text( 'nothing', 'a.vtt' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);
		foreach ( $sets as $files ) {
			$this->assertSame( 400, $this->call( 'POST', '/videos', $body, $files )->get_status() );
		}
		// PHP drops fields and files of a request that is too large.
		$lost = $this->call( 'POST', '/videos' );
		$this->assertSame( 400, $lost->get_status() );
		$this->assertStringContainsString( 'did not arrive', $lost->get_data()['message'] );
		$this->assertCount( 1, self::files() );
		$this->assertCount( 1, Library::of_newsroom( $this->ids['home'] ) );
	}

	public function test_preview_in_parts_for_the_newsroom_only(): void {
		$url  = '/autonewshost/v1/videos/' . $this->ids['video'] . '/fassungen/1/datei';
		$size = filesize( __DIR__ . '/files/sound.mp4' );
		$ask  = static function ( string $range ) use ( $url ): WP_REST_Response {
			$request = new WP_REST_Request( 'GET', $url );
			$request->set_header( 'range', $range );
			return rest_get_server()->dispatch( $request );
		};
		wp_set_current_user( 0 );
		$this->assertSame( 401, $ask( 'bytes=0-1' )->get_status() );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( 403, $ask( 'bytes=0-1' )->get_status() );

		self::login( 'anh_observer', $this->ids['home'] );
		$whole = $ask( '' );
		$this->assertSame( 200, $whole->get_status() );
		$this->assertSame( array( 'video/mp4', 'bytes', (string) $size ), array( $whole->get_headers()['Content-Type'], $whole->get_headers()['Accept-Ranges'], $whole->get_headers()['Content-Length'] ) );
		$part = $ask( 'bytes=100-299' );
		$this->assertSame( 206, $part->get_status() );
		$this->assertSame( "bytes 100-299/$size", $part->get_headers()['Content-Range'] );
		$this->assertSame( '200', $part->get_headers()['Content-Length'] );
		$this->assertSame( 206, $ask( 'bytes=0-' )->get_status() );
		$none = $ask( 'bytes=' . $size . '-' );
		$this->assertSame( 416, $none->get_status() );
		$this->assertSame( "bytes */$size", $none->get_headers()['Content-Range'] );
		$this->assertSame( 404, $this->call( 'GET', '/videos/{video}/fassungen/2/datei' )->get_status() );

		ob_start();
		Stream::send( __DIR__ . '/files/sound.mp4', 100, 299 );
		$this->assertSame( file_get_contents( __DIR__ . '/files/sound.mp4', false, null, 100, 200 ), ob_get_clean() );
	}

	public function test_parts_of_a_file(): void {
		foreach ( array(
			'bytes=0-0'       => array( 0, 0 ),
			'bytes=5-'        => array( 5, 99 ),
			'bytes=90-500'    => array( 90, 99 ),
			'bytes=-10'       => array( 90, 99 ),
			'bytes=-500'      => array( 0, 99 ),
			'bytes=100-'      => null,
			'bytes=-0'        => null,
			// Not understood: the whole file.
			''                => array( 0, 99 ),
			'bytes=-'         => array( 0, 99 ),
			'bytes=9-5'       => array( 0, 99 ),
			'bytes=0-1,5-6'   => array( 0, 99 ),
			'items=0-1'       => array( 0, 99 ),
			"bytes=0-1\nX: y" => array( 0, 99 ),
		) as $range => $expected ) {
			$this->assertSame( $expected, Stream::part( (string) $range, 100 ), (string) $range );
		}
	}

	public function test_approval_with_person_and_time_in_the_log(): void {
		$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
		$user = self::login( 'anh_approver', $this->ids['home'] );
		$this->assertSame( 200, $this->decide()->get_status() );
		$this->assertSame( 200, $this->decide()->get_status(), 'Pressed twice.' );
		$video = $this->usable();
		$this->assertSame( array( 1, 'Own camera', 'Own recording', true, null ), array( $video['version'], $video['source'], $video['rights'], $video['sound'], $video['subtitles'] ) );
		$this->assertFileExists( $video['path'] );
		$log = array_values( array_filter( Log::of( 'video', $this->ids['video'] ), static fn( array $row ): bool => 'approved' === $row['action'] ) );
		$this->assertCount( 1, $log );
		$this->assertSame( $user, (int) $log[0]['actor_id'] );
		$this->assertEqualsWithDelta( time(), (int) $log[0]['created_at'], 5 );
		$this->assertSame( Library::FOREIGN, Library::usable( $this->ids['video'], $this->ids['general'] )->get_error_code() );

		$this->assertSame( 200, $this->decide( 'rejected' )->get_status() );
		$this->assertSame( Library::DECLINED, $this->usable()->get_error_code() );
		$this->assertSame( 'Blurred', $this->data()['versions'][0]['decided']['note'] );
		$this->assertSame( 400, $this->decide( 'maybe' )->get_status() );
	}

	public function test_uploading_and_approving_are_separate_rights(): void {
		self::login( 'anh_producer', $this->ids['home'] );
		$this->assertSame( 403, $this->decide()->get_status() );
		$this->assertSame( 200, $this->call( 'POST', '/videos/{video}', array( 'title' => 'New' ) )->get_status() );
		self::login( 'anh_approver', $this->ids['home'] );
		$this->assertSame( 403, $this->call( 'POST', '/videos/{video}', array( 'title' => 'Newer' ) )->get_status() );
		$this->assertSame( 403, $this->call( 'DELETE', '/videos/{video}' )->get_status() );
	}

	public function test_nobody_approves_something_they_have_not_seen(): void {
		$this->chief();
		$seal = $this->data()['versions'][0]['seal'];
		$this->call( 'POST', '/videos/{video}', array( 'rights' => 'Bought' ) );
		$this->assertSame( 409, $this->decide( 'approved', $seal )->get_status() );
		$this->assertSame( 409, $this->decide( 'approved', '' )->get_status() );
		$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
	}

	public function test_changed_source_rights_or_subtitles_need_a_new_approval(): void {
		$this->chief();
		foreach ( array( array( 'source' => 'Other' ), array( 'rights' => 'Other' ) ) as $change ) {
			$this->decide();
			$this->assertIsArray( $this->usable() );
			$this->assertSame( 200, $this->call( 'POST', '/videos/{video}', $change )->get_status() );
			$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
		}
		$this->decide();
		$this->call( 'POST', '/videos/{video}', array( 'language' => 'de' ), array( 'subtitles' => self::upload_text( self::SRT, 'a.srt' ) ) );
		$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
		$this->assertCount( 2, self::files() );
		$this->decide();
		$this->assertSame( 'de', $this->usable()['subtitles']['language'] );

		// Title and description do not touch the approval, nor do unchanged values.
		$this->call( 'POST', '/videos/{video}', array( 'title' => 'Other & new', 'description' => 'Text', 'source' => 'Other', 'language' => 'de' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 'Other & new', $this->usable()['title'] );

		$this->call( 'POST', '/videos/{video}', array( 'subtitles' => 'none' ) );
		$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
		$this->assertCount( 1, self::files(), 'The old subtitles are gone.' );
		$this->assertTrue( end( $this->data()['log'] )['reopened'] );
	}

	public function test_a_new_file_is_a_new_version_with_its_own_approval(): void {
		$this->chief();
		$this->decide();
		$response = $this->call( 'POST', '/videos/{video}/fassungen', array( 'rights' => 'Licence 2' ), array( 'file' => self::upload( 'sound.webm' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 2, 1 ), array_column( $data['versions'], 'version' ) );
		$this->assertSame( array( 'new', 'approved' ), array_column( $data['versions'], 'state' ) );
		$this->assertSame( array( 'Own camera', 'Licence 2' ), array( $data['versions'][0]['source'], $data['versions'][0]['rights'] ) );
		$this->assertSame( Library::UNAPPROVED, $this->usable()->get_error_code() );
		$this->assertSame( 'mp4', $this->usable( 1 )['type'], 'An episode in progress keeps its version.' );

		$this->decide();
		$this->assertSame( 'webm', $this->usable()['type'] );
		$this->assertSame( Library::MISSING, $this->usable( 1 )->get_error_code() );
		$this->assertCount( 1, self::files(), 'Nobody needs the old version any more.' );
	}

	public function test_a_version_stays_until_its_episode_is_finished(): void {
		$this->chief();
		$this->decide();
		$this->in_use( 1 );
		$this->call( 'POST', '/videos/{video}/fassungen', array(), array( 'file' => self::upload( 'sound.webm' ) ) );
		$this->decide();
		Library::clean();
		$this->assertIsArray( $this->usable( 1 ) );
		$this->assertCount( 2, self::files() );

		remove_all_filters( 'anh_video_uses' );
		do_action( 'anh_maintenance' );
		$this->assertSame( Library::MISSING, $this->usable( 1 )->get_error_code() );
		$this->assertCount( 1, self::files() );
	}

	public function test_a_used_video_cannot_be_deleted(): void {
		$this->chief();
		$this->in_use( null );
		$response = $this->call( 'DELETE', '/videos/{video}' );
		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'Evening news', $response->get_data()['message'] );
		$this->assertCount( 1, self::files() );

		remove_all_filters( 'anh_video_uses' );
		$this->assertSame( 200, $this->call( 'DELETE', '/videos/{video}' )->get_status() );
		$this->assertSame( array(), self::files() );
		$this->assertSame( Library::MISSING, $this->usable()->get_error_code() );
	}

	public function test_a_file_that_was_changed_on_the_server_is_not_used(): void {
		$this->chief();
		$this->decide();
		file_put_contents( $this->usable()['path'], 'x', FILE_APPEND );
		clearstatcache();
		$this->assertSame( Library::NO_FILE, $this->usable()->get_error_code() );
		wp_delete_file( self::folder() . '/' . self::files()[0] );
		$this->assertSame( Library::NO_FILE, $this->usable()->get_error_code() );
		$this->assertFalse( $this->data()['versions'][0]['present'] );
	}

	public function test_changes_at_the_same_time_do_not_get_lost(): void {
		$id   = $this->ids['video'];
		$runs = 0;
		$done = Library::change(
			$id,
			static function ( array $versions ) use ( $id, &$runs ): array {
				if ( 1 === ++$runs ) {
					// Another request writes in between.
					$GLOBALS['wpdb']->update(
						$GLOBALS['wpdb']->postmeta,
						array( 'meta_value' => maybe_serialize( array( 1 => array( 'source' => 'Faster' ) + $versions[1] ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						array( 'post_id' => $id, 'meta_key' => Library::META ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					);
				}
				$versions[1]['rights'] = 'Mine';
				return $versions;
			}
		);
		$this->assertSame( 2, $runs );
		$this->assertSame( array( 'Faster', 'Mine' ), array( $done[1]['source'], $done[1]['rights'] ) );
		$this->assertSame( $done, Library::get( $id )['versions'] );
	}

	public function test_subtitles_are_reduced_to_text_and_times(): void {
		$this->chief();
		$this->call( 'POST', '/videos/{video}', array( 'language' => 'de-AT' ), array( 'subtitles' => self::upload_text( self::SRT, 'a.srt' ) ) );
		$response = $this->call( 'GET', '/videos/{video}/fassungen/1/untertitel' );
		$this->assertSame( 'text/vtt; charset=utf-8', $response->get_headers()['Content-Type'] );
		$entry = Library::get( $this->ids['video'] )['versions'][1];
		$this->assertSame( 'de', $entry['subtitles']['language'] );
		$vtt = (string) file_get_contents( Folder::path( $entry['subtitles']['file'] ) );
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:00.100 --> 00:00:00.900\nHallo &amp; alert(1)Welt\n", $vtt );
		$cues = Subtitles::parse( $vtt );
		$this->assertSame( array( 'Hallo & alert(1)Welt', "Zweite\nZeile" ), array_column( $cues, 'text' ) );
		$this->assertEqualsWithDelta( 2.0, $cues[1]['end'], 0.1, 'Not longer than the video.' );
	}

	public function test_wrong_subtitles_are_refused(): void {
		$this->chief();
		$good = "WEBVTT\n\nNOTE hidden\n\nSTYLE\n::cue { color: red }\n\nname\n00:00.000 --> 00:01.000 align:left\nText\n";
		$send = fn( string $content, string $name, string $language = 'de' ): int => $this->call( 'POST', '/videos/{video}', array( 'language' => $language ), array( 'subtitles' => self::upload_text( $content, $name ) ) )->get_status();
		$this->assertSame( 400, $send( $good, 'a.txt' ) );
		$this->assertSame( 400, $send( $good, 'a.vtt', '' ) );
		$this->assertSame( 400, $send( "1\n00:00:00,000 --> 00:00:01,000\n\xE4\n", 'a.srt' ) );
		$this->assertSame( 400, $send( "1\n00:10:00,000 --> 00:10:01,000\nText\n", 'a.srt' ), 'Of a longer video.' );
		$this->assertCount( 1, self::files() );
		$this->assertSame( 200, $send( $good, 'a.vtt' ) );
		$this->assertSame( array( 'Text' ), array_column( Subtitles::parse( $good ), 'text' ) );
	}

	public function test_left_over_files_are_removed_daily(): void {
		$old = self::folder() . '/' . str_repeat( 'a', 40 ) . '.mp4';
		$new = self::folder() . '/' . str_repeat( 'b', 40 ) . '.mp4';
		array_map( 'touch', array( $old, $new ) );
		foreach ( self::files() as $name ) {
			if ( basename( $new ) !== $name ) {
				touch( self::folder() . '/' . $name, time() - 3 * DAY_IN_SECONDS );
			}
		}
		Library::clean();
		$this->assertFileDoesNotExist( $old );
		$this->assertFileExists( $new, 'It may belong to an upload that is still running.' );
		$this->assertNotSame( '', Folder::path( Library::get( $this->ids['video'] )['versions'][1]['file'] ) );
	}

	public function test_videos_go_with_their_newsroom(): void {
		$room = $this->ids['empty'];
		$id   = $this->own_video( $room );
		$this->assertCount( 2, self::files() );
		$this->assertTrue( Repository::delete_newsroom( $room ) );
		$this->assertNull( Library::get( $id ) );
		$this->assertCount( 1, self::files() );
	}

	public function test_uninstall_removes_the_files_but_nothing_foreign(): void {
		$uploads = wp_upload_dir( null, false )['basedir'];
		$clips   = $uploads . '/anh-clips';
		$custom  = $uploads . '/custom';
		$name    = str_repeat( 'ab', 16 );
		$filter  = static fn(): string => $custom;
		// Folders as Render\Avatar\Folder leaves them while an episode is in progress.
		foreach ( array( $clips, $custom ) as $root ) {
			if ( $custom === $root ) {
				wp_mkdir_p( $custom . '/photos' );
				file_put_contents( $custom . '/photos/a.jpg', 'x' );
				file_put_contents( $custom . '/list.txt', 'x' );
				add_filter( 'anh_avatar_clips_dir', $filter );
			}
			file_put_contents( Autonewshost\Render\Avatar\Folder::path( $name ) . '/clip.mp4', 'x' );
			$this->assertFileExists( "$root/$name/clip.mp4" );
		}
		file_put_contents( self::folder() . '/notes.txt', 'x' );
		update_option( 'anh_setup_new', 1 );
		update_option( 'anh_setup_closed', 1 );

		Uninstall::run();
		wp_cache_flush();
		$this->assertDirectoryDoesNotExist( $clips );
		$this->assertSame( array( '.', '..', 'list.txt', 'photos' ), scandir( $custom ) );
		$this->assertFileExists( $custom . '/photos/a.jpg' );
		$this->assertSame( array( '.', '..', 'notes.txt' ), scandir( self::folder() ) );
		$this->assertNull( get_post( $this->ids['video'] ) );
		$this->assertFalse( get_option( 'anh_setup_new' ) );
		$this->assertFalse( get_option( 'anh_setup_closed' ) );

		unlink( self::folder() . '/notes.txt' );
		file_put_contents( self::folder() . '/' . str_repeat( 'c', 40 ) . '.mp4', 'x' );
		Uninstall::run();
		$this->assertDirectoryDoesNotExist( self::folder() );
	}
}

<?php
/**
 * Small generated videos (test pattern and tone) for the tests of the own videos.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Newsroom\Actor;
use Autonewshost\Video\Actions;
use Autonewshost\Video\Library;

/**
 * For a WP_UnitTestCase.
 */
trait VideoFiles {

	/**
	 * An uploaded file as in $_FILES.
	 *
	 * @param string $fixture File in files/.
	 * @param string $name    Name the browser sends, empty for that of the fixture.
	 * @return array<string,mixed>
	 */
	protected static function upload( string $fixture = 'sound.mp4', string $name = '' ): array {
		return self::upload_text( (string) file_get_contents( __DIR__ . '/files/' . $fixture ), '' === $name ? $fixture : $name );
	}

	/**
	 * An uploaded file with a given content.
	 *
	 * @param string $content Content.
	 * @param string $name    Name the browser sends.
	 * @return array<string,mixed>
	 */
	protected static function upload_text( string $content, string $name ): array {
		$path = (string) tempnam( sys_get_temp_dir(), 'anh' );
		file_put_contents( $path, $content );
		return array(
			'name'     => $name,
			'tmp_name' => $path,
			'type'     => 'application/octet-stream',
			'size'     => strlen( $content ),
			'error'    => UPLOAD_ERR_OK,
		);
	}

	/**
	 * Stores a video as an administrator.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $files    More entries of $_FILES.
	 * @return int Video.
	 */
	protected function own_video( int $newsroom, array $files = array() ): int {
		$admin = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id    = Actions::add(
			$admin,
			$newsroom,
			array(
				'title'    => 'Geheim Video',
				'source'   => 'Own camera',
				'rights'   => 'Own recording',
				'language' => 'de',
			),
			$files + array( 'file' => self::upload() )
		);
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		return $id;
	}

	/**
	 * Deletes all files of the media library, so that no video stays for the next tests.
	 */
	protected static function delete_files(): void {
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * Decides about the newest version of a video as an administrator.
	 *
	 * @param int    $video    Video.
	 * @param string $decision What Video\Actions::decide() takes.
	 */
	protected function decide( int $video, string $decision ): void {
		$versions = Library::get( $video )['versions'];
		$done     = Actions::decide(
			Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) ),
			$video,
			array(
				'decision' => $decision,
				'seal'     => Library::seal( end( $versions ) ),
			)
		);
		$this->assertFalse( is_wp_error( $done ) );
	}
}

<?php
/**
 * Check of uploaded videos, with and without FFmpeg.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Render\Local\Host;
use Autonewshost\Video\Inspector;

/**
 * The files are generated: a test pattern of two seconds and a tone.
 */
class InspectorTest extends WP_UnitTestCase {

	private const FILES = __DIR__ . '/files/';

	/**
	 * Files to remove.
	 *
	 * @var string[]
	 */
	private array $temporary = array();

	public function tear_down(): void {
		array_map( 'unlink', array_filter( $this->temporary, 'is_file' ) );
		parent::tear_down();
	}

	private static function without_ffmpeg(): void {
		add_filter( 'anh_ffmpeg_path', '__return_empty_string' );
	}

	/**
	 * A program that stands in for FFmpeg.
	 *
	 * @param string $script Shell commands.
	 */
	private function fake_ffmpeg( string $script ): void {
		$path = $this->file( "#!/bin/sh\n$script\n" );
		chmod( $path, 0700 );
		add_filter( 'anh_ffmpeg_path', static fn(): string => $path );
	}

	private function file( string $content ): string {
		$path              = (string) tempnam( sys_get_temp_dir(), 'anh' );
		$this->temporary[] = $path;
		file_put_contents( $path, $content );
		return $path;
	}

	/**
	 * Result and reason of a feature.
	 *
	 * @param array<string,mixed> $facts Result of check().
	 */
	private static function row( array $facts, string $feature ): string {
		$row = array_column( $facts['checks'], null, 'feature' )[ $feature ];
		return trim( $row['result'] . ' ' . $row['reason'] );
	}

	/**
	 * @return array<string,array{0:string,1:array<string,mixed>}>
	 */
	public static function good(): array {
		$lying   = array(
			'width'  => 160,
			'height' => 120,
		);
		$upright = array(
			'width'  => 120,
			'height' => 160,
		);
		return array(
			'mp4 with sound'  => array( 'sound.mp4', $lying + array( 'mime' => 'video/mp4', 'picture' => 'H.264', 'sound' => 'AAC' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'upright, silent' => array( 'upright.mp4', $upright + array( 'picture' => 'H.264', 'sound' => '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'turned'          => array( 'turned.mp4', $lying ),
			'webm with sound' => array( 'sound.webm', $lying + array( 'mime' => 'video/webm', 'picture' => 'VP9', 'sound' => 'Opus' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'webm, silent'    => array( 'silent.webm', $lying + array( 'picture' => 'VP8', 'sound' => '' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);
	}

	/**
	 * @dataProvider good
	 * @param array<string,mixed> $expected Facts.
	 */
	public function test_good_files_without_ffmpeg( string $name, array $expected ): void {
		self::without_ffmpeg();
		$facts = ( new Inspector() )->check( self::FILES . $name, $name );
		$this->assertIsArray( $facts, is_wp_error( $facts ) ? $facts->get_error_message() : '' );
		$this->assertSame( $expected, array_intersect_key( array_merge( $expected, $facts ), $expected ) );
		$this->assertEqualsWithDelta( 2.0, $facts['seconds'], 0.1 );
		$this->assertEqualsWithDelta( 10.0, $facts['rate'], 0.1 );
		$this->assertSame( 'passed', self::row( $facts, 'length' ) );
		$this->assertSame( 'unchecked no_ffmpeg', self::row( $facts, 'decode' ), 'Not called fine without having been played.' );
	}

	/**
	 * @dataProvider good
	 */
	public function test_good_files_with_ffmpeg( string $name ): void {
		if ( '' === ( new Host() )->ffmpeg() ) {
			$this->markTestSkipped( 'No ffmpeg.' );
		}
		$facts = ( new Inspector() )->check( self::FILES . $name, strtoupper( $name ) );
		$this->assertIsArray( $facts, is_wp_error( $facts ) ? $facts->get_error_message() : '' );
		$this->assertSame( 'passed', self::row( $facts, 'decode' ) );
	}

	/**
	 * @return array<string,array{0:string,1:string,2:string}> Fixture, sent name, part of the message.
	 */
	public static function bad(): array {
		$ending = 'does not fit its ending';
		return array(
			'other ending'            => array( 'film.mov', 'film.mov', 'MP4 or WebM' ),
			'no ending'               => array( 'sound.mp4', 'sound', 'MP4 or WebM' ),
			'QuickTime as mp4'        => array( 'film.mov', 'film.mp4', $ending ),
			'Matroska as webm'        => array( 'matroska.mkv', 'film.webm', $ending ),
			'mp4 as webm'             => array( 'sound.mp4', 'film.webm', $ending ),
			'webm as mp4'             => array( 'sound.webm', 'film.mp4', $ending ),
			'other codec'             => array( 'mpeg4.mp4', 'film.mp4', 'cannot be used (mp4v)' ),
			'sound without a picture' => array( 'soundonly.mp4', 'film.mp4', 'only sound' ),
		);
	}

	/**
	 * @dataProvider bad
	 */
	public function test_wrong_files_never_reach_ffmpeg( string $fixture, string $name, string $message ): void {
		$mark = $this->file( '' );
		$this->fake_ffmpeg( "echo started > '$mark'" );
		$result = ( new Inspector() )->check( self::FILES . $fixture, $name );
		$this->assertWPError( $result );
		$this->assertStringContainsString( $message, $result->get_error_message() );
		$this->assertSame( '', file_get_contents( $mark ) );
	}

	public function test_playlists_scripts_and_empty_files_are_refused(): void {
		foreach ( array( "#EXTM3U\n#EXTINF:5,\nhttps://example.org/a.ts\n", "ffconcat version 1.0\nfile /etc/passwd\n", '<?xml version="1.0"?><MPD></MPD>', '<?php echo 1;', '' ) as $content ) {
			foreach ( array( 'film.mp4', 'film.webm' ) as $name ) {
				$this->assertWPError( ( new Inspector() )->check( $this->file( $content ), $name ), $content );
			}
		}
	}

	public function test_a_file_that_was_cut_off_is_refused_without_ffmpeg(): void {
		self::without_ffmpeg();
		foreach ( array( 'sound.mp4', 'sound.webm' ) as $name ) {
			$content = (string) file_get_contents( self::FILES . $name );
			$result  = ( new Inspector() )->check( $this->file( substr( $content, 0, (int) ( strlen( $content ) * 0.6 ) ) ), $name );
			$this->assertWPError( $result, $name );
			$this->assertStringContainsString( 'damaged or incomplete', $result->get_error_message() );
		}
	}

	public function test_a_track_in_another_file_is_refused(): void {
		self::without_ffmpeg();
		$content = (string) file_get_contents( self::FILES . 'sound.mp4' );
		// The flag of the data reference says "in this file"; without it the track lies elsewhere.
		$changed = str_replace( "url \x00\x00\x00\x01", "url \x00\x00\x00\x00", $content, $count );
		$this->assertSame( 2, $count );
		$result = ( new Inspector() )->check( $this->file( $changed ), 'film.mp4' );
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'refers to other files', $result->get_error_message() );
	}

	public function test_limits_for_size_length_and_picture(): void {
		$check = static fn() => ( new Inspector() )->check( self::FILES . 'sound.mp4', 'film.mp4' );
		add_filter( 'anh_video_max_seconds', static fn(): int => 1 );
		$this->assertStringContainsString( 'not be longer', $check()->get_error_message() );
		remove_all_filters( 'anh_video_max_seconds' );
		$this->assertIsArray( $check() );
		add_filter( 'anh_video_max_bytes', static fn(): int => 5000 );
		$this->assertStringContainsString( 'not be larger', $check()->get_error_message() );
	}

	public function test_ffmpeg_reads_only_this_file_with_a_fixed_reader(): void {
		$log = $this->file( '' );
		$this->fake_ffmpeg( "echo \"\$*\" > '$log'\necho out_time_us=2000000" );
		foreach ( array( 'sound.mp4' => 'mov', 'sound.webm' => 'matroska' ) as $name => $reader ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->assertSame( 'passed', self::row( ( new Inspector() )->check( self::FILES . $name, $name ), 'decode' ) );
			$this->assertStringContainsString( "-protocol_whitelist file -f $reader -i ", (string) file_get_contents( $log ) );
		}
	}

	/**
	 * @return array<string,array{0:string,1:string}> Script, result of "decode" or empty for a refused file.
	 */
	public static function answers(): array {
		return array(
			'broken data'          => array( 'echo "Error while decoding stream #0:0: Invalid data found" >&2; exit 1', '' ),
			'much shorter'         => array( 'echo out_time_us=400000', '' ),
			'nothing played'       => array( 'echo out_time_us=N/A', '' ),
			'too little memory'    => array( 'echo "Cannot allocate memory" >&2; exit 1', 'unchecked too_long' ),
			'too slow'             => array( 'exec sleep 20', 'unchecked too_long' ),
			'program is defective' => array( 'echo "error while loading shared libraries: x" >&2; exit 127', 'unchecked unknown' ),
			'killed'               => array( 'exit 137', 'unchecked unknown' ),
		);
	}

	/**
	 * @dataProvider answers
	 */
	public function test_what_ffmpeg_says_is_not_mixed_up( string $script, string $expected ): void {
		add_filter( 'anh_video_decode_seconds', static fn(): int => 1 );
		$this->fake_ffmpeg( $script );
		$facts = ( new Inspector() )->check( self::FILES . 'sound.mp4', 'film.mp4' );
		if ( '' === $expected ) {
			$this->assertWPError( $facts );
			$this->assertStringContainsString( 'cannot be played to its end', $facts->get_error_message() );
			return;
		}
		$this->assertSame( $expected, self::row( $facts, 'decode' ) );
	}

	public function test_broken_picture_data_is_found_by_ffmpeg(): void {
		if ( '' === ( new Host() )->ffmpeg() ) {
			$this->markTestSkipped( 'No ffmpeg.' );
		}
		$content = (string) file_get_contents( self::FILES . 'sound.mp4' );
		$start   = (int) strpos( $content, 'mdat' ) + 1200;
		$broken  = substr_replace( $content, str_repeat( "\xA5\x5A\x13", 2500 ), $start, 7500 );
		$this->assertSame( strlen( $content ), strlen( $broken ) );
		$result = ( new Inspector() )->check( $this->file( $broken ), 'film.mp4' );
		$this->assertWPError( $result );
	}
}

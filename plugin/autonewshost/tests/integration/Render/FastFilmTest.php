<?php
/**
 * The stand-in of the render tests: only the tests know it, and it is a film like any other.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- test files.

use Autonewshost\Render\Local\Host;

require_once __DIR__ . '/FastFilm.php';

/**
 * FastFilm takes the place of the rendering of a service in the tests. Nothing in the plugin may
 * know it, and what it hands out has to be a film the renderer can use.
 */
class FastFilmTest extends WP_UnitTestCase {

	public function set_up(): void {
			parent::set_up();
		if ( ! ( new Host() )->features()['video'] ) {
				$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
	}

	public function tear_down(): void {
			FastFilm::clean();
			parent::tear_down();
	}

		/**
		 * No account of the site may switch the rendering off, so the plugin does not know the
		 * stand-in: it lives in the tests only.
		 */
	public function test_the_plugin_does_not_know_the_stand_in(): void {
			$found = array();
			$root  = dirname( __DIR__, 3 );
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
				continue;
			}
			if ( str_contains( (string) file_get_contents( $file->getPathname() ), 'FastFilm' ) ) {
					$found[] = $file->getPathname();
			}
		}
			$this->assertSame( array(), $found, 'Only the tests may name the stand-in.' );
	}

	public function test_a_stand_in_film_has_the_length_and_the_size_of_the_order(): void {
			$film = FastFilm::film( $this->picture(), 4.4, '320x180' );
			$this->assertSame( '320,180', trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg( $film ) ) ) );
			$this->assertEqualsWithDelta( 4.4, (float) trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=duration -of csv=p=0 ' . escapeshellarg( $film ) ) ), 0.2 );
	}

		/**
		 * The service films have no grain, so the picture has to move in another way: a clip that
		 * stands still is replaced by the start picture.
		 */
	public function test_the_picture_moves_so_the_check_does_not_call_it_frozen(): void {
			$film  = FastFilm::film( $this->picture(), 2.0, '320x180' );
			$found = (string) shell_exec( 'ffmpeg -v error -i ' . escapeshellarg( $film ) . ' -vf signalstats,metadata=mode=print:file=- -f null - 2>&1' );
			preg_match_all( '/lavfi\.signalstats\.YDIF=([\d.]+)/', $found, $lines );
			$values = array_map( 'floatval', $lines[1] );
			$this->assertNotEmpty( $values, 'Nothing to measure.' );
			$this->assertGreaterThan( 0.02, max( $values ), 'The stand-in stands still.' );
	}

	public function test_a_stand_in_with_a_fault_is_what_the_tests_expect(): void {
			$frozen = FastFilm::film( $this->picture(), 2.0, '320x180', 'frozen' );
			$found  = (string) shell_exec( 'ffmpeg -v error -i ' . escapeshellarg( $frozen ) . ' -vf signalstats,metadata=mode=print:file=- -f null - 2>&1' );
			preg_match_all( '/lavfi\.signalstats\.YDIF=([\d.]+)/', $found, $lines );
			$values = array_map( 'floatval', $lines[1] );
			$this->assertNotEmpty( $values, 'Nothing to measure.' );
			$this->assertLessThanOrEqual( 0.02, max( $values ), 'The frozen stand-in moves.' );
	}

	public function test_the_sound_of_an_order_is_muxed_in_without_touching_the_picture(): void {
			$film = FastFilm::film( $this->picture(), 3.0, '320x180' );
			$file = get_temp_dir() . 'anh-fastfilm-mux-' . wp_generate_password( 6, false ) . '.mp4';
			FastFilm::mux( $film, '', 3.0, $file, 'apad' );
			$this->assertSame( array( 'h264', 'aac' ), preg_split( '/\R/', trim( (string) shell_exec( 'ffprobe -v error -show_entries stream=codec_name -of csv=p=0 ' . escapeshellarg( $file ) ) ) ) );
			$this->assertEqualsWithDelta( 3.0, (float) trim( (string) shell_exec( 'ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg( $file ) ) ), 0.1 );
			unlink( $file );
	}

		/**
		 * A start picture in red.
		 */
	private function picture(): string {
			$file  = get_temp_dir() . 'anh-fastfilm-picture-' . wp_generate_password( 6, false ) . '.png';
			$image = imagecreatetruecolor( 320, 180 );
			imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 30, 30 ) );
			imagepng( $image, $file );
			register_shutdown_function( static fn() => @unlink( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return $file;
	}
}

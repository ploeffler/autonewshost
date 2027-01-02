<?php
/**
 * The picture a service sends and the picture a test gets: the switch lives in the tests.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- test files.

use Autonewshost\Render\Avatar\Request;
use Autonewshost\Render\Local\Host;

require_once __DIR__ . '/FastFilm.php';
require_once __DIR__ . '/MockSoundDriver.php';

/**
 * The video service renders with grain, thirty frames a second and the size that was asked for.
 * A test does not need that: it gets a small picture at twelve frames a second without grain, as
 * long as the picture moves. Both are the stand-in's, no line of the plugin knows of it.
 */
class ServiceFilmTest extends WP_UnitTestCase {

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
	 * Der Betrieb bleibt, wie er war: was der Dienst schickt, hat Korn, dreißig Bilder je Sekunde
	 * und die bestellte Größe.
	 */
	public function test_the_service_still_renders_with_grain_and_the_size_it_was_asked_for(): void {
		$file = $this->film( ( new MockSoundDriver() )->like_the_service() );

		$this->assertSame( '640,360', trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg( $file ) ) ) );
		$this->assertSame( '30/1', trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=r_frame_rate -of csv=p=0 ' . escapeshellarg( $file ) ) ) );
		$this->assertGreaterThan( 3.0, $this->grain( $file ), 'The service is expected to send grain.' );
	}

	/**
	 * Und was ein Test bekommt: klein, ohne Korn, und das Bild bewegt sich trotzdem, sonst gilt es
	 * als eingefroren und wird durch das Startbild ersetzt.
	 */
	public function test_a_test_render_is_small_without_grain_and_still_moves(): void {
		$file = $this->film( ( new MockSoundDriver() )->real() );

		$this->assertSame( '320,180', trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg( $file ) ) ) );
		$this->assertSame( '12/1', trim( (string) shell_exec( 'ffprobe -v error -select_streams v -show_entries stream=r_frame_rate -of csv=p=0 ' . escapeshellarg( $file ) ) ) );
		$this->assertLessThan( 1.0, $this->grain( $file ), 'A test render needs no grain.' );
		$this->assertGreaterThan( 0.02, $this->change( $file ), 'The picture of a test stands still.' );
	}

	/**
	 * Kein Konto der Seite kann das Rendern abschalten: der Schalter liegt in den Tests.
	 */
	public function test_the_plugin_does_not_know_the_switch(): void {
		$found = array();
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 3 ) . '/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( ! $file instanceof SplFileInfo || 'php' !== $file->getExtension() ) {
				continue;
			}
			$text = (string) file_get_contents( $file->getPathname() );
			if ( str_contains( $text, 'service_material' ) || str_contains( $text, 'like_the_service' ) || str_contains( $text, 'noise=alls' ) ) {
				$found[] = $file->getPathname();
			}
		}
		$this->assertSame( array(), $found, 'Only the tests may name the switch.' );
	}

	/**
	 * One order at the driver, downloaded.
	 *
	 * @param MockSoundDriver $driver Service as the test wants it.
	 */
	private function film( MockSoundDriver $driver ): string {
		$driver->sizes = array( '640x360' );
		$remote        = $driver->submit( $this->order(), 'key' );
		$file          = get_temp_dir() . 'anh-service-' . wp_generate_password( 6, false ) . '.mp4';
		$driver->download( $remote, 'key', $file );
		register_shutdown_function( static fn() => @unlink( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $file;
	}

	/**
	 * An order of a video that starts with a red picture.
	 */
	private function order(): Request {
		return new Request(
			'Eilmeldung. Die Redaktion prüft das gerade.',
			'de',
			'Sendung',
			'Alex',
			'',
			'',
			'',
			'',
			2.0,
			$this->picture()
		);
	}

	/**
	 * A start picture in red.
	 */
	private function picture(): string {
		$file  = get_temp_dir() . 'anh-service-picture-' . wp_generate_password( 6, false ) . '.png';
		$image = imagecreatetruecolor( 640, 360 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 30, 30 ) );
		imagepng( $image, $file );
		register_shutdown_function( static fn() => @unlink( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedFunctions, WordPress.PHP.NoSilencedErrors
		return $file;
	}

	/**
	 * Streuung der Grauwerte in der Mitte eines Bildes: Korn streut, eine Fläche nicht.
	 *
	 * @param string $film Film to look at.
	 */
	private function grain( string $film ): float {
		$bytes = (string) shell_exec( 'ffmpeg -v error -ss 1 -i ' . escapeshellarg( $film ) . ' -frames:v 1 -vf "crop=64:64:iw/2:ih/2,format=gray" -f rawvideo -' );
		$gray  = array_values( (array) unpack( 'C*', $bytes ) );
		$this->assertNotEmpty( $gray, 'Nothing to measure.' );
		$mean = array_sum( $gray ) / count( $gray );
		$sum  = 0.0;
		foreach ( $gray as $value ) {
			$sum += ( $value - $mean ) ** 2;
		}
		return sqrt( $sum / count( $gray ) );
	}

	/**
	 * Wie stark sich ein Bild von einem Sekundenbruchteil zum nächsten ändert, wie Class Quality es
	 * sieht.
	 *
	 * @param string $film Film to look at.
	 */
	private function change( string $film ): float {
		$found = (string) shell_exec( 'ffmpeg -v error -i ' . escapeshellarg( $film ) . ' -vf signalstats,metadata=mode=print:file=- -f null - 2>&1' );
		preg_match_all( '/lavfi\.signalstats\.YDIF=([\d.]+)/', $found, $lines );
		$values = array_map( 'floatval', $lines[1] );
		$this->assertNotEmpty( $values, 'Nothing to measure.' );
		return max( $values );
	}
}

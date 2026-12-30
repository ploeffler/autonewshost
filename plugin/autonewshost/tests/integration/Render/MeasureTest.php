<?php
/**
 * What is measured at clips that are good, and at others with exactly one fault.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Measure;
use Autonewshost\Render\Avatar\Quality;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

/**
 * The clips are drawn here: a face whose mouth opens with the loudness of a tone.
 */
class MeasureTest extends WP_UnitTestCase {

	private const SECONDS = 6.0;
	private const FPS     = 25;
	private const MOUTH   = array(
		'x'      => 0.5,
		'y'      => 0.62,
		'width'  => 0.09,
		'height' => 0.08,
	);

	private string $dir;

	public function set_up(): void {
		parent::set_up();
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->dir = get_temp_dir() . 'anh-measure-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir );
	}

	public function tear_down(): void {
		if ( isset( $this->dir ) ) {
			array_map( 'unlink', (array) glob( $this->dir . '/*' ) );
			rmdir( $this->dir );
		}
		parent::tear_down();
	}

	/** @return float[] How loud the speech is during each frame, 0 to 1. */
	private static function course( int $seed ): array {
		mt_srand( $seed ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the same each time.
		$found = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$level = mt_rand( 0, 3 ) / 3; // phpcs:ignore WordPress.WP.AlternativeFunctions -- as above.
			$found = array_merge( $found, array_fill( 0, mt_rand( 3, 6 ), $level ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- as above.
		}
		return array_slice( $found, 0, (int) ( self::SECONDS * self::FPS ) );
	}

	/** @param float[] $course Result of course(). */
	private function sound( string $name, array $course ): void {
		$data = '';
		foreach ( $course as $level ) {
			$high  = (int) ( 12000 * $level );
			$data .= str_repeat( pack( 'v', $high ) . pack( 'v', ( 0x10000 - $high ) % 0x10000 ), 160 );
		}
		file_put_contents( $this->dir . '/' . $name, 'RIFF' . pack( 'V', 36 + strlen( $data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', strlen( $data ) ) . $data );
	}

	/** A face as PNG, 320 x 180. */
	private static function face( float $open, bool $other = false ): string {
		$image = imagecreatetruecolor( 320, 180 );
		$color = static fn( int $r, int $g, int $b ): int => (int) imagecolorallocate( $image, $r, $g, $b );
		imagefill( $image, 0, 0, $color( 60, 80, 120 ) );
		if ( $other ) {
			imagefilledellipse( $image, 160, 80, 130, 150, $color( 235, 215, 120 ) );
			imagefilledellipse( $image, 160, 95, 70, 120, $color( 120, 80, 60 ) );
			imagefilledrectangle( $image, 125, 70, 195, 90, $color( 15, 15, 15 ) );
		} else {
			imagefilledellipse( $image, 160, 60, 100, 90, $color( 50, 30, 20 ) );
			imagefilledellipse( $image, 160, 92, 84, 110, $color( 225, 185, 160 ) );
			imagefilledellipse( $image, 142, 82, 12, 7, $color( 30, 30, 30 ) );
			imagefilledellipse( $image, 178, 82, 12, 7, $color( 30, 30, 30 ) );
		}
		imagefilledellipse( $image, 160, 112, 28, 6 + (int) round( 14 * $open ), $color( 170, 70, 70 ) );
		if ( $open > 0 ) {
			imagefilledellipse( $image, 160, 112, 22, 2 + (int) round( 12 * $open ), $color( 25, 10, 10 ) );
		}
		ob_start();
		imagepng( $image, null, 1 );
		return (string) ob_get_clean();
	}

	/** Makes clip.mp4, sound.wav and start.png. */
	private function make( string $fault ): void {
		$course = self::course( 7 );
		$mouth  = match ( $fault ) {
			'mouth late'  => array_merge( array_fill( 0, 10, 0.0 ), $course ),
			'mouth early' => array_merge( array_slice( $course, 10 ), array_fill( 0, 10, 0.0 ) ),
			'mouth still' => array_fill( 0, count( $course ), 0.0 ),
			default       => $course,
		};
		$this->sound( 'sound.wav', $course );
		$this->sound( 'track.wav', 'other sound' === $fault ? self::course( 8 ) : $course );
		file_put_contents( $this->dir . '/start.png', self::face( 0.0 ) );
		$frames = '';
		foreach ( array_slice( $mouth, 0, count( $course ) ) as $open ) {
			$frames .= self::face( $open, 'other person' === $fault );
		}
		file_put_contents( $this->dir . '/frames', $frames );
		$filters = array(
			'black'   => "drawbox=c=black:t=fill:enable='between(t,2,3)',",
			'frozen'  => 'loop=loop=60:size=1:start=50,',
			'flicker' => "drawbox=c=white@0.3:t=fill:enable='lt(mod(n,4),2)',",
		);
		( new Process() )->run(
			array(
				...array( ( new Host() )->ffmpeg(), '-y', '-loglevel', 'error', '-f', 'image2pipe', '-c:v', 'png', '-framerate', '25', '-i', 'frames' ),
				...( 'no sound' === $fault ? array() : array( '-i', 'track.wav' ) ),
				...array( '-vf', 'noise=alls=8:allf=t,' . ( $filters[ $fault ] ?? '' ) . 'format=yuv420p', '-t', 'too short' === $fault ? '4.5' : '6', 'clip.mp4' ),
			),
			60,
			$this->dir
		);
	}

	/** @return array<string,float|null> */
	private function measured( ?array $mouth = self::MOUTH ): array {
		$before = count( (array) glob( $this->dir . '/*' ) );
		$values = ( new Measure( new Host(), new Process() ) )->clip( $this->dir, 'clip.mp4', array( 320, 180 ), self::SECONDS, $this->dir . '/sound.wav', $this->dir . '/start.png', $mouth );
		$this->assertCount( $before, (array) glob( $this->dir . '/*' ), 'A helper file was left behind.' );
		return $values;
	}

	/** @return array<string,array{0:string,1:string[],2:string[]}> Fault, features that fail, features that are conspicuous. */
	public static function faults(): array {
		return array(
			'good'         => array( '', array(), array() ),
			'black'        => array( 'black', array( 'black' ), array() ),
			'frozen'       => array( 'frozen', array( 'frozen' ), array() ),
			'flicker'      => array( 'flicker', array( 'flicker' ), array() ),
			'too short'    => array( 'too short', array( 'missing' ), array() ),
			'other sound'  => array( 'other sound', array( 'sound' ), array() ),
			'no sound'     => array( 'no sound', array(), array( 'sound' ) ),
			'mouth late'   => array( 'mouth late', array( 'offset' ), array() ),
			'mouth early'  => array( 'mouth early', array( 'offset' ), array() ),
			'mouth still'  => array( 'mouth still', array(), array( 'lips' ) ),
			'other person' => array( 'other person', array(), array( 'face' ) ),
		);
	}

	/**
	 * @dataProvider faults
	 *
	 * @param string[] $failed      Features.
	 * @param string[] $conspicuous Features.
	 */
	public function test_each_fault_is_found( string $fault, array $failed, array $conspicuous ): void {
		$this->make( $fault );
		$values  = $this->measured();
		$verdict = Quality::judge( $values );
		$this->assertSame( $failed, Quality::failed( $verdict ), (string) wp_json_encode( $values ) );
		foreach ( $conspicuous as $feature ) {
			$this->assertSame( Quality::CONSPICUOUS, $verdict[ $feature ]['result'], $feature . ': ' . wp_json_encode( $values ) );
		}
		if ( '' === $fault ) {
			$this->assertSame( array( Quality::PASSED ), array_values( array_unique( array_column( $verdict, 'result' ) ) ), (string) wp_json_encode( $values ) );
		}
		if ( 'offset' === ( $failed[0] ?? '' ) ) {
			$this->assertEqualsWithDelta( 'mouth late' === $fault ? 0.4 : -0.4, $values['offset'], 0.05 );
		}
	}

	public function test_what_cannot_be_measured_is_not_passed(): void {
		$this->make( '' );
		$verdict = Quality::judge( $this->measured( null ) );
		$this->assertSame( array( Quality::UNCHECKED, Quality::UNCHECKED ), array( $verdict['lips']['result'], $verdict['face']['result'] ) );
		$this->assertSame( Quality::PASSED, $verdict['offset']['result'], 'The sound track tells it.' );

		// A tone without words has no rhythm to compare.
		$this->sound( 'sound.wav', array_fill( 0, 150, 1.0 ) );
		$verdict = Quality::judge( $this->measured() );
		foreach ( array( 'sound', 'offset', 'lips' ) as $feature ) {
			$this->assertSame( Quality::UNCHECKED, $verdict[ $feature ]['result'], $feature );
		}
		$this->assertSame( array_fill_keys( array_keys( Quality::FEATURES ), Quality::UNCHECKED ), array_map( static fn( array $f ): string => $f['result'], Quality::judge( array() ) ) );
		$this->assertSame( array(), Quality::failed( Quality::judge( array() ) ) );

		file_put_contents( $this->dir . '/clip.mp4', 'no video' );
		$this->expectException( Autonewshost\Render\Core\RenderException::class );
		$this->measured();
	}

	public function test_pictures_for_people(): void {
		$this->make( '' );
		$frames = ( new Measure( new Host(), new Process() ) )->frames( $this->dir, 'clip.mp4', self::SECONDS, 'frame', 4 );
		$this->assertCount( 4, $frames );
		foreach ( $frames as $frame ) {
			$this->assertSame( array( 320, 180, IMAGETYPE_JPEG ), array_slice( (array) getimagesize( $this->dir . '/' . $frame ), 0, 3 ) );
		}
	}

	public function test_limits_and_modes(): void {
		$input = array_map(
			static fn( array $feature ): array => array(
				'mode'  => $feature[0],
				'limit' => (string) ( $feature[1] * ( $feature[3] ? 100 : 1 ) ),
			),
			Quality::FEATURES
		);
		$this->assertEquals( Quality::settings(), Quality::read( $input ) );
		foreach ( array( '', 'x', '0', '-1', '101' ) as $limit ) {
			$this->assertNull( Quality::read( array( 'sound' => array( 'limit' => $limit ) ) + $input ), $limit );
		}
		$this->assertNull( Quality::read( array( 'black' => 'x' ) + $input ) );

		$input['black'] = array(
			'mode'  => 'show',
			'limit' => '1,5',
		);
		$input['lips']  = array(
			'mode'  => 'replace',
			'limit' => '40',
		);
		$this->assertTrue( Config::save( false, '', '', 5.0, 0.0, false, array( 'quality' => Quality::read( $input ) ) ) );
		$verdict = Quality::judge(
			array(
				'black'  => 9.0,
				'frozen' => 1.2,
				'offset' => -0.4,
				'lips'   => 0.1,
				'face'   => 0.9,
				'sound'  => -1.0,
			)
		);
		$this->assertSame( 1.5, $verdict['black']['limit'] );
		$this->assertSame( array( 'offset', 'lips' ), Quality::failed( $verdict ) );
		$this->assertSame(
			array(
				'black'   => Quality::CONSPICUOUS, // Only shown.
				'frozen'  => Quality::CONSPICUOUS, // Close to the limit.
				'flicker' => Quality::UNCHECKED,
				'missing' => Quality::UNCHECKED,
				'sound'   => Quality::CONSPICUOUS, // No sound track.
				'offset'  => Quality::FAILED,
				'lips'    => Quality::FAILED,
				'face'    => Quality::PASSED,
			),
			array_map( static fn( array $f ): string => $f['result'], $verdict )
		);
	}
}

<?php
/**
 * Stands in for the picture and video services of the assistant "Create anchor".
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

require_once dirname( __DIR__ ) . '/Fal/FalAnswers.php';
require_once dirname( __DIR__ ) . '/Rest/WritingHelp.php';

/**
 * No request leaves the test. Pictures are drawn, the video is a coloured area with a tone.
 */
trait AnchorAnswers {

	use FalAnswers;
	use WritingHelp;

	protected function connect_services( float $limit = 5.0 ): void {
		$this->connect_fal();
		ImageMaker::save_limits( '1', '2' );
		$this->answers['files/new.png'] = array( 200, self::panels() );
		$this->install_piper( 'de_DE-thorsten-medium' );
		$this->film_with( $limit );
	}

	/** Switches the avatar service on, with the key of the fal connection. */
	protected function film_with( float $limit, float $price = 3.0 ): void {
		$this->assertTrue(
			Config::save(
				true,
				'fal',
				'',
				$limit,
				0.0,
				false,
				array(
					'model'        => FalDriver::HEYGEN,
					'prices'       => array( FalDriver::HEYGEN => $price ),
					'usd_per_1000' => 0.1,
				)
			)
		);
		$base           = 'https://queue.fal.run/x/requests/video';
		$this->answers += array(
			'heygen/avatar-6'         => array(
				200,
				array(
					'status'       => 'IN_QUEUE',
					'status_url'   => "$base/status",
					'response_url' => $base,
					'cancel_url'   => "$base/cancel",
				),
			),
			'x/requests/video/status' => array( 200, array( 'status' => 'COMPLETED' ) ),
			'x/requests/video'        => array( 200, array( 'video' => array( 'url' => 'https://v3b.fal.media/files/v.mp4' ) ) ),
			'files/v.mp4'             => static fn(): array => array( 200, self::footage() ),
			'https://rest.fal.ai/'    => array(
				200,
				array(
					'upload_url' => 'https://v3b.fal.media/files/up?sig=1',
					'file_url'   => 'https://v3b.fal.media/files/up',
				),
			),
		);
		add_filter( 'pre_http_request', array( self::class, 'stream' ), 30, 2 );
	}

	/** Filter `pre_http_request`: writes the body into a file if the caller wants that. */
	public static function stream( $response, $args ) {
		if ( is_array( $response ) && ! empty( $args['stream'] ) ) {
			file_put_contents( $args['filename'], $response['body'] );
		}
		return $response;
	}

	/** Four areas in different colours, 400 by 240 pixels. */
	protected static function panels(): string {
		$image = imagecreatetruecolor( 400, 240 );
		foreach ( array( array( 0, 0, 200, 0, 0 ), array( 200, 0, 0, 200, 0 ), array( 0, 120, 0, 0, 200 ), array( 200, 120, 200, 200, 0 ) ) as list( $x, $y, $r, $g, $b ) ) {
			imagefilledrectangle( $image, $x, $y, $x + 199, $y + 119, imagecolorallocate( $image, $r, $g, $b ) );
		}
		ob_start();
		imagepng( $image );
		return (string) ob_get_clean();
	}

	private static function footage(): string {
		static $film = '';
		if ( '' === $film ) {
			$file = get_temp_dir() . 'anh-film-' . wp_generate_password( 8, false ) . '.mp4';
			( new Process() )->run( array( ( new Host() )->ffmpeg(), '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', 'color=s=320x240:r=5', '-f', 'lavfi', '-i', 'sine', '-t', '2', $file ), 60 );
			$film = (string) file_get_contents( $file );
			unlink( $file );
		}
		return $film;
	}
}

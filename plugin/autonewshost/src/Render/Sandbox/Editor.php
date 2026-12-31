<?php
/**
 * The FFmpeg work of the avatar service in a sandbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Local\Host;

defined( 'ABSPATH' ) || exit;

/**
 * For a server without a suitable FFmpeg: the calls the plugin would run itself are recorded
 * (class Recorder) and run by the script ffmpeg.py in the sandbox of a provider. With an own
 * FFmpeg, or without a driver that is switched on, nothing here is used.
 */
final class Editor {

	private const RESULT   = 'out/result.zip';
	private const PROGRESS = 'out/progress.json';
	private const SCRIPT   = __DIR__ . '/ffmpeg.py';

	/**
	 * The provider that does the work on this server, null if this server does it itself or
	 * nobody can. The result has to be checked here, which takes ZIP and GD.
	 *
	 * @param Host $host Programs of this server.
	 */
	public static function driver( Host $host ): ?Driver {
		if ( $host->features()['video'] || ! class_exists( \ZipArchive::class ) || ! function_exists( 'imagecreatefrompng' ) ) {
			return null;
		}
		foreach ( Drivers::all() as $driver ) {
			if ( $driver->available()->ok ) {
				return $driver;
			}
		}
		return null;
	}

	/**
	 * Whether videos can be put together at all, here or in a sandbox.
	 *
	 * @param Host $host Programs of this server.
	 */
	public static function usable( Host $host ): bool {
		return $host->features()['video'] || null !== self::driver( $host );
	}

	/**
	 * Most one run can cost, in millionths of a US dollar.
	 *
	 * @param Driver $driver Provider.
	 */
	public static function ceiling( Driver $driver ): int {
		return max( 0, $driver->ceiling( new Task( array(), 'true', self::RESULT, 1, 1 ) ) );
	}

	/**
	 * Whether one run fits into the limits, before something is paid that needs it.
	 *
	 * @param Driver $driver  Provider.
	 * @param int    $show    Show, 0 for none.
	 * @param int    $episode Episode, 0 for none.
	 * @throws RenderLimit|RenderException See Limits::check().
	 */
	public static function check( Driver $driver, int $show, int $episode ): void {
		Limits::check( self::ceiling( $driver ), $show, $episode );
	}

	/**
	 * Sends the recorded calls to the sandbox.
	 *
	 * @param Driver   $driver   Provider.
	 * @param Recorder $recorder Calls and their files.
	 * @param string   $output   File the calls write, the video.
	 * @param int      $show     Show, 0 for none.
	 * @param int      $episode  Episode, 0 for none.
	 * @param int      $job      Job in the queue, 0 for none.
	 * @param int      $timeout  Seconds.
	 * @param string   $purpose  Name in the evaluation of costs.
	 * @return array{handle:string,plan:string} Handle of Sandbox and checksum of what was sent.
	 * @throws RenderLimit|RenderException As Sandbox::start().
	 */
	public static function start( Driver $driver, Recorder $recorder, string $output, int $show, int $episode, int $job, int $timeout, string $purpose ): array {
		$plan  = $recorder->plan( $output );
		$files = array(
			array(
				'name' => 'setup/ffmpeg.py',
				'path' => self::SCRIPT,
			),
			array(
				'name' => 'in/plan.json',
				'text' => $plan,
			),
		);
		foreach ( $recorder->assets() as $name => $path ) {
			$files[] = array(
				'name' => 'in/' . $name,
				'path' => $path,
			);
		}
		$task = new Task(
			$files,
			'python3 setup/ffmpeg.py in/plan.json ' . self::RESULT . ' ' . self::PROGRESS,
			self::RESULT,
			min( $driver->max_result_bytes(), Media::max_bytes() ),
			$timeout,
			array(),
			self::PROGRESS,
			$show,
			$episode,
			$job,
			$purpose
		);
		return array(
			'handle' => ( new Sandbox() )->start( $driver, $task ),
			'plan'   => hash( 'sha256', $plan ),
		);
	}
}

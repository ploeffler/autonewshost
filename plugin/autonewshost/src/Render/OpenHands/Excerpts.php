<?php
/**
 * Excerpts of own videos on their way to OpenHands.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.

/**
 * With ffmpeg on this server only the chosen excerpt leaves it, without the sound if that is not
 * wanted. Otherwise the whole file has to go. A job may wait for a free sandbox, and its files
 * are read when it starts, so the excerpts lie in a folder of their own for some days.
 */
final class Excerpts {

	private const KEEP = 7 * DAY_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host = new Host(), private readonly Process $process = new Process() ) {}

	/**
	 * Whether whole files would have to leave this server.
	 */
	public function sends_whole_files(): bool {
		return ! $this->host->features()['video'];
	}

	/**
	 * What leaves this server if OpenHands may make an episode with own videos, for whoever puts
	 * one in.
	 *
	 * @return string "excerpt", "file" or, if OpenHands is not in use, empty.
	 */
	public static function travel(): string {
		$renderer = Renderers::all()[ Renderer::ID ] ?? null;
		if ( ! $renderer || ! $renderer->available()->ok ) {
			return '';
		}
		return ( new self() )->sends_whole_files() ? 'file' : 'excerpt';
	}

	/**
	 * Adds the files of the own videos to a job.json.
	 *
	 * @param array<string,mixed>                       $job     job.json.
	 * @param array<int,array{name:string,path:string}> $files   Files that go with it so far.
	 * @param int                                       $show_id Show.
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Both.
	 * @throws RenderException If a file is gone or cannot be read.
	 */
	public function add( array $job, array $files, int $show_id ): array {
		$sent = array();
		foreach ( (array) ( $job['segments'] ?? array() ) as $number => $segment ) {
			if ( empty( $segment['video'] ) ) {
				continue;
			}
			$video = $segment['video'];
			$file  = OwnVideos::file( $video, $show_id );
			$path  = $file['path'];
			if ( ! $this->sends_whole_files() ) {
				$path         = $this->cut( $file, $video );
				$video['end'] = round( $video['end'] - $video['start'], 3 );

				$video['start'] = 0.0;
			}
			if ( ! isset( $sent[ $path ] ) ) {
				$sent[ $path ] = 'own-video-' . ( count( $sent ) + 1 ) . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
				$files[]       = array(
					'name' => $sent[ $path ],
					'path' => $path,
				);
			}
			$job['segments'][ $number ]['video'] = array(
				'file'  => $sent[ $path ],
				'title' => mb_substr( $video['title'], 0, 300 ),
				'label' => mb_substr( $video['label'], 0, 500 ),
			) + array_intersect_key( $video, array_flip( array( 'start', 'end', 'sound', 'volume', 'fit', 'cues' ) ) );
		}
		return array( $job, $files );
	}

	/**
	 * The excerpt as a file. It is made once.
	 *
	 * @param array<string,mixed> $file  Result of Library::usable().
	 * @param array<string,mixed> $video Settings, see OwnVideos::data().
	 * @return string Path.
	 * @throws RenderException If that fails.
	 */
	private function cut( array $file, array $video ): string {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RenderException( 'The folder of the excerpts cannot be created.' );
		}
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $dir . '/index.html', '' );
		}
		foreach ( (array) glob( $dir . '/*.mp4' ) as $old ) {
			if ( time() - (int) filemtime( $old ) > self::KEEP ) {
				wp_delete_file( $old );
			}
		}
		// Nobody can guess the name.
		$name   = wp_hash( implode( '|', array( $file['hash'], $video['start'], $video['end'], (int) $video['sound'] ) ), 'nonce' );
		$target = $dir . '/' . $name . '.mp4';
		if ( is_file( $target ) ) {
			touch( $target );
			return $target;
		}
		( new Composer( $this->host, $this->process ) )->trim( $dir, $file['path'], $video, $name . '-new.mp4', 900 );
		// Only a complete file gets the final name.
		rename( $dir . '/' . $name . '-new.mp4', $target );
		return $target;
	}

	/**
	 * Folder of the excerpts, below the uploads.
	 */
	public static function dir(): string {
		return wp_upload_dir( null, false )['basedir'] . '/anh-excerpts';
	}
}

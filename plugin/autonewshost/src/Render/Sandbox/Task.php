<?php
/**
 * One order for a sandbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Files go in, one fixed command runs, one file comes out. The layout is that of the other
 * ways: inputs under in/, scripts under setup/, the result and the progress under out/.
 *
 * The command is made by the plugin from fixed parts only, never from text of people or
 * of a model. A driver runs it unchanged.
 */
final class Task {

	private const FILE   = '~^(?:in|setup)/[A-Za-z0-9][A-Za-z0-9._-]*$~D';
	private const OUTPUT = '~^out/[A-Za-z0-9][A-Za-z0-9._-]*$~D';

	/**
	 * Constructor.
	 *
	 * @param array<int,array{name:string,text?:string,path?:string}> $files      Files that go in, each with its content or a local path.
	 * @param string                                                  $command    Shell command.
	 * @param string                                                  $result     File the command writes, under out/.
	 * @param int                                                     $max_bytes  Largest result.
	 * @param int                                                     $timeout    Seconds the command may run.
	 * @param string[]                                                $hosts      The only hosts the command may reach; none if empty.
	 * @param string                                                  $progress   JSON file {percent, message} under out/, empty if none.
	 * @param int                                                     $show_id    Show, 0 for none.
	 * @param int                                                     $episode_id Episode, 0 for none.
	 * @param int                                                     $job_id     Job in the queue, 0 for none.
	 * @param string                                                  $purpose    Name of the costs in the evaluation.
	 * @param string                                                  $model      Model of this way that the order keeps, empty for the one the settings name (Models).
	 * @throws RenderException If a file name leaves the folders or a file has no content.
	 */
	public function __construct(
		public readonly array $files,
		public readonly string $command,
		public readonly string $result,
		public readonly int $max_bytes,
		public readonly int $timeout,
		public readonly array $hosts = array(),
		public readonly string $progress = '',
		public readonly int $show_id = 0,
		public readonly int $episode_id = 0,
		public readonly int $job_id = 0,
		public readonly string $purpose = 'episode',
		public readonly string $model = ''
	) {
		foreach ( $files as $file ) {
			if ( ! preg_match( self::FILE, (string) ( $file['name'] ?? '' ) )
				|| ! ( isset( $file['text'] ) || is_readable( (string) ( $file['path'] ?? '' ) ) ) ) {
				throw new RenderException( 'A file of the sandbox task is missing or has a wrong name.' );
			}
		}
		foreach ( array_filter( array( $result, $progress ) ) as $name ) {
			if ( ! preg_match( self::OUTPUT, $name ) ) {
				throw new RenderException( 'The result of the sandbox task has a wrong name.' );
			}
		}
		if ( '' === $command || '' === $result || $max_bytes < 1 || $timeout < 1 ) {
			throw new RenderException( 'The sandbox task is incomplete.' );
		}
	}
}

<?php
/**
 * Removes clips whose newsroom or story is gone.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Clip\Files;
use Autonewshost\Clip\Record;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Without a source of stories nothing counts as gone.
 */
final class ClipCleanup {

	/**
	 * One run.
	 *
	 * @return int Removed records.
	 */
	public static function run(): int {
		$source = Provider::get();
		$count  = 0;
		foreach ( Record::all() as list( $newsroom, $event ) ) {
			$gone = ! Repository::find( $newsroom ) || ( $source && ! $source->event( $event ) );
			if ( ! $gone ) {
				continue;
			}
			$record = Record::get( $newsroom, $event );
			foreach ( array( $record['folder'] ?? '', $record['media']['folder'] ?? '' ) as $folder ) {
				Files::remove( (string) $folder );
			}
			Record::delete( $newsroom, $event );
			++$count;
		}
		return $count;
	}
}

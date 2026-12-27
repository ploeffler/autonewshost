<?php
/**
 * An episode as the approval sees it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Data\Episodes;
use Autonewshost\Script\Script;

defined( 'ABSPATH' ) || exit;

/**
 * Database row plus the stored script.
 */
final class Episode {

	/**
	 * Constructor.
	 *
	 * @param int               $id          Episode id.
	 * @param int               $show_id     Show.
	 * @param int|null          $planned_at  Planned time.
	 * @param string            $status      See Status.
	 * @param int               $version     Script version.
	 * @param string            $script_hash Hash of that version.
	 * @param Script|null       $script      Stored script.
	 * @param bool              $breaking    Whether it is a breaking news episode.
	 * @param int               $seconds     Estimated length from the selection.
	 * @param array<int,string> $material    Event id => fingerprint of the material the script was written from.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $show_id,
		public readonly ?int $planned_at,
		public readonly string $status,
		public readonly int $version,
		public readonly string $script_hash,
		public readonly ?Script $script = null,
		public readonly bool $breaking = false,
		public readonly int $seconds = 0,
		public readonly array $material = array()
	) {}

	/**
	 * The stored episode.
	 *
	 * @param int $id Episode id.
	 */
	public static function load( int $id ): ?self {
		$row = Episodes::get( $id );
		if ( ! $row ) {
			return null;
		}
		$data = Store::read( $id );
		return new self(
			$row['id'],
			$row['show_id'],
			$row['planned_at'],
			(string) $row['status'],
			$row['version'],
			(string) $row['script_hash'],
			isset( $data['script'] ) ? Script::from_array( $data['script'] ) : null,
			! empty( $data['breaking'] ),
			(int) ( $data['seconds'] ?? 0 ),
			(array) ( $data['material'] ?? array() )
		);
	}
}

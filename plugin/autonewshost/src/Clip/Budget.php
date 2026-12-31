<?php
/**
 * Money of the clips of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Connections\Gate as ConnectionGate;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip as Piece;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Limits;
use Autonewshost\Usage\Budget as Days;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from Schema.

/**
 * What the newsroom spent today on clips, what orders under way may still cost, and the
 * limits of the avatar service and its fal connection, which hold for clips as for episodes.
 * Amounts in millionths of a US dollar.
 */
final class Budget {

	/**
	 * What the clips of a newsroom cost today.
	 *
	 * @param int $newsroom Newsroom.
	 */
	public static function spent( int $newsroom ): int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// Episodes are counted for their show; a record of a newsroom without one is a clip.
				"SELECT SUM(cost_micro) FROM {$table} WHERE call_type = %s AND newsroom_id = %d AND show_id = 0 AND episode_id = 0 AND created_at >= %d",
				AvatarRenderer::CALL,
				$newsroom,
				Days::day_start()
			)
		);
	}

	/**
	 * What orders under way may still cost.
	 *
	 * @param int $newsroom Only this newsroom, 0 for all.
	 * @param int $without  Not this story of that newsroom.
	 */
	public static function reserved( int $newsroom = 0, int $without = 0 ): int {
		$sum = 0;
		foreach ( Record::all() as list( $room, $event ) ) {
			if ( ( $newsroom && $room !== $newsroom ) || ( $without && $event === $without && $room === $newsroom ) ) {
				continue;
			}
			$record = Record::get( $room, $event );
			if ( Record::busy( $record ) ) {
				$sum += max( 0, (int) ( $record['quote']['most'] ?? 0 ) - (int) ( $record['paid'] ?? 0 ) );
			}
		}
		return $sum;
	}

	/**
	 * Why an order of this size does not fit, empty if it does.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $cost     Highest price.
	 * @param int $event    Story whose own reservation does not count.
	 */
	public static function refusal( int $newsroom, int $cost, int $event = 0 ): string {
		$limit = (int) round( Settings::get( $newsroom )['daily_usd'] * 1000000 );
		if ( self::spent( $newsroom ) + self::reserved( $newsroom, $event ) + $cost > $limit ) {
			return __( 'The daily limit of the newsroom for clips would be exceeded.', 'autonewshost' );
		}
		list( $global, $spent ) = Limits::day( 0 );
		if ( $spent + self::reserved() + $cost > $global ) {
			return __( 'The daily limit of the avatar service would be exceeded.', 'autonewshost' );
		}
		$borrowed = Config::borrowed();
		$code     = $borrowed ? ConnectionGate::check( $borrowed, $cost / 1000000 ) : null;
		return null === $code ? '' : ConnectionGate::reason_text( $code, $borrowed );
	}

	/**
	 * Records a cost.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param string $kind     Render\Avatar\Clip::SOUND or VIDEO.
	 * @param int    $cost     Price.
	 * @param int    $job      Job.
	 */
	public static function count( int $newsroom, string $kind, int $cost, int $job ): void {
		$driver = Config::driver();
		$record = array(
			'connection'  => AvatarRenderer::ID . ':' . ( $driver ? $driver->id() : '' ),
			'cost_micro'  => $cost,
			'currency'    => 'USD',
			'newsroom_id' => $newsroom,
			'job_id'      => $job,
		);
		// Under the names the evaluation knows.
		if ( Piece::SOUND === $kind ) {
			Usage::add( AvatarRenderer::CALL, array( 'purpose' => 'speech', ) + $record ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing, NormalizedArrays.Arrays.CommaAfterLast
		} else {
			Usage::add( AvatarRenderer::CALL, array( 'purpose' => 'episode', ) + $record ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing, NormalizedArrays.Arrays.CommaAfterLast
		}
		$borrowed = Config::borrowed();
		if ( $borrowed ) {
			ConnectionUsage::record( $borrowed, $cost / 1000000 );
		}
	}
}
